<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Emite recibos: toma el correlativo bloqueando la fila única de
 * `receipt_counters`, crea el recibo con sus líneas y resuelve el doble envío
 * por `submission_token`. Lo comparten el cobro a estudiantes y la venta a
 * consumidor final; las validaciones propias de cada uno quedan en su servicio.
 */
class ReceiptIssuer
{
    public const MAX_TOTAL = '99999999.99';

    /**
     * Ejecuta el trabajo en una transacción (hasta 3 intentos: un interbloqueo
     * revierte y repite; una ValidationException no se reintenta). Si otro
     * envío con el mismo token ganó la carrera de unicidad, devuelve lo que
     * resuelva `$onExisting` con ese recibo.
     *
     * @param  Closure(): Receipt  $work
     * @param  Closure(Receipt): Receipt  $onExisting
     *
     * @throws ValidationException
     */
    public function transaction(string $submissionToken, Closure $work, Closure $onExisting): Receipt
    {
        try {
            return DB::transaction($work, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->findByToken($submissionToken);

            if ($existing === null) {
                throw $exception;
            }

            return $onExisting($existing);
        }
    }

    public function findByToken(string $submissionToken): ?Receipt
    {
        return Receipt::query()->where('submission_token', $submissionToken)->first();
    }

    /**
     * Emite el recibo con el siguiente correlativo. Debe llamarse dentro de una
     * transacción: una reversión no consume número.
     *
     * @param  array{student_id: ?int, student_name: string, student_dni: ?string, payer_name?: ?string}  $person
     * @param  array<int, array{description: string, amount: string}>  $lines  id del cargo => línea
     *
     * @throws ValidationException
     */
    public function issue(array $person, string $total, PaymentMethod $method, ?string $reference, string $submissionToken, User $receiver, array $lines): Receipt
    {
        $counter = DB::table('receipt_counters')->where('id', 1)->lockForUpdate()->first();

        if ($counter === null) {
            throw ValidationException::withMessages(['lines' => 'No se pudo obtener el número de recibo. Contacte al administrador.']);
        }

        $number = (int) $counter->last_number + 1;
        DB::table('receipt_counters')->where('id', 1)->update(['last_number' => $number, 'updated_at' => now()]);

        $receipt = new Receipt([
            'number' => $number,
            'student_id' => $person['student_id'],
            'student_name' => $person['student_name'],
            'student_dni' => $person['student_dni'],
            'payer_name' => $person['payer_name'] ?? null,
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

        foreach ($lines as $chargeId => $line) {
            Payment::query()->create([
                'receipt_id' => $receipt->getKey(),
                'charge_id' => $chargeId,
                'description' => $line['description'],
                'amount' => $line['amount'],
            ]);
        }

        return $receipt;
    }
}
