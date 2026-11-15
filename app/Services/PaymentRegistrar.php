<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un cobro: valida contra los cargos bloqueados, toma el siguiente
 * número correlativo y emite el recibo con sus líneas, todo en una sola
 * transacción.
 */
class PaymentRegistrar
{
    private const INVALID_CHARGES_MESSAGE = 'Seleccione cargos válidos.';

    private const MAX_TOTAL = '99999999.99';

    private const TOKEN_MESSAGE = 'No se pudo registrar el pago. Vuelva a cargar el formulario e intente de nuevo.';

    /**
     * Devuelve el recibo emitido. Si el token ya tenía recibo (doble clic o
     * reenvío del formulario) devuelve ese recibo sin crear nada
     * (`wasRecentlyCreated` es false).
     *
     * @param  array<int, string>  $amounts  id del cargo => monto a pagar (cadena decimal)
     *
     * @throws ValidationException
     */
    public function register(Student $student, array $amounts, PaymentMethod $method, ?string $reference, string $submissionToken, User $receiver): Receipt
    {
        try {
            // Hasta 3 intentos: un interbloqueo revierte y repite la transacción;
            // una ValidationException no se reintenta.
            return DB::transaction(fn (): Receipt => $this->registerWithinTransaction($student, $amounts, $method, $reference, $submissionToken, $receiver), 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Otro envío con el mismo token ganó la carrera: ya hay recibo.
            $existing = Receipt::query()->where('submission_token', $submissionToken)->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->existingReceipt($student, $existing);
        }
    }

    /**
     * @param  array<int, string>  $amounts
     */
    private function registerWithinTransaction(Student $student, array $amounts, PaymentMethod $method, ?string $reference, string $submissionToken, User $receiver): Receipt
    {
        if ($amounts === []) {
            throw ValidationException::withMessages(['lines' => 'Seleccione al menos un cargo.']);
        }

        ksort($amounts);

        // 1. Se bloquean los cargos (en orden de id) ANTES de cualquier lectura
        // consistente: así la instantánea de la transacción se toma después de
        // que termine cualquier cobro concurrente de esos cargos y lo pagado se
        // lee ya actualizado.
        $charges = Charge::query()->whereIn('id', array_keys($amounts))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        // 2. Reenvío del mismo formulario: se devuelve el recibo ya emitido.
        $existing = Receipt::query()->where('submission_token', $submissionToken)->first();

        if ($existing !== null) {
            return $this->existingReceipt($student, $existing);
        }

        // 3. Validación con los datos bloqueados y lo pendiente recalculado.
        $paidByCharge = $this->paidByCharge($charges->keys()->all());
        $errors = [];

        foreach ($amounts as $chargeId => $amount) {
            $charge = $charges->get($chargeId);

            if ($charge === null || $charge->student_id !== $student->getKey() || $charge->isVoided()) {
                throw ValidationException::withMessages(['lines' => self::INVALID_CHARGES_MESSAGE]);
            }

            $pending = bcsub($charge->amount, $paidByCharge[$chargeId] ?? '0.00', 2);

            if (bccomp($amount, $pending, 2) > 0) {
                $errors["lines.{$chargeId}.amount"] = 'El monto no puede superar lo pendiente ('.Money::format($pending).').';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, $amount, 2);
        }

        if (bccomp($total, self::MAX_TOTAL, 2) > 0) {
            throw ValidationException::withMessages(['lines' => 'El total del recibo supera el máximo permitido.']);
        }

        // 4. Número correlativo: la fila única del contador se bloquea y, al
        // estar en esta transacción, una reversión no consume número.
        $counter = DB::table('receipt_counters')->where('id', 1)->lockForUpdate()->first();

        if ($counter === null) {
            throw ValidationException::withMessages(['lines' => 'No se pudo obtener el número de recibo. Contacte al administrador.']);
        }

        $number = (int) $counter->last_number + 1;
        DB::table('receipt_counters')->where('id', 1)->update(['last_number' => $number, 'updated_at' => now()]);

        // 5. Recibo con copia del nombre y DNI, y una línea por cargo.
        $receipt = new Receipt([
            'number' => $number,
            'student_id' => $student->getKey(),
            'student_name' => $student->first_names.' '.$student->last_names,
            'student_dni' => $student->dni,
            'issued_at' => now(),
            'total' => $total,
            'payment_method' => $method,
            'payment_reference' => $reference,
            'received_by' => $receiver->getKey(),
            'received_by_name' => $receiver->name,
            'submission_token' => $submissionToken,
        ]);
        $receipt->status = ReceiptStatus::Issued;
        $receipt->save();

        foreach ($amounts as $chargeId => $amount) {
            Payment::query()->create([
                'receipt_id' => $receipt->getKey(),
                'charge_id' => $chargeId,
                'description' => $charges->get($chargeId)->description,
                'amount' => $amount,
            ]);
        }

        return $receipt;
    }

    private function existingReceipt(Student $student, Receipt $existing): Receipt
    {
        if ($existing->student_id !== $student->getKey()) {
            throw ValidationException::withMessages(['submission_token' => self::TOKEN_MESSAGE]);
        }

        return $existing;
    }

    /**
     * Lo pagado de cada cargo en recibos emitidos, en una sola consulta.
     *
     * Es una lectura con bloqueo (el estado del recibo se lee en la misma
     * consulta con un join): una lectura normal usaría la instantánea de la
     * transacción y podría ignorar un pago o una anulación confirmados después
     * de tomarla.
     *
     * @param  list<int>  $chargeIds
     * @return array<int, string>
     */
    private function paidByCharge(array $chargeIds): array
    {
        return DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->whereIn('payments.charge_id', $chargeIds)
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->groupBy('payments.charge_id')
            ->selectRaw('payments.charge_id, SUM(payments.amount) as paid')
            ->lockForUpdate()
            ->pluck('paid', 'charge_id')
            ->map(fn ($paid): string => bcadd((string) $paid, '0', 2))
            ->all();
    }
}
