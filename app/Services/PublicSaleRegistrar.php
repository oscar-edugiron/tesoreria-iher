<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Enums\ChargeConceptPublicUse;
use App\Enums\PaymentMethod;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Registra una venta a consumidor final: por cada línea crea un cargo sin
 * estudiante ni matrícula al precio vigente del concepto (bloqueado; nunca el
 * del formulario) y emite el recibo que lo paga completo, todo en una sola
 * transacción.
 */
class PublicSaleRegistrar
{
    public const MAX_LINES = 10;

    public const MAX_QUANTITY = 999;

    public const DEFAULT_NAME = 'Consumidor final';

    private const NOT_SELLABLE_MESSAGE = 'Seleccione conceptos que se puedan vender al público.';

    private const TOKEN_MESSAGE = 'No se pudo registrar la venta. Vuelva a cargar el formulario e intente de nuevo.';

    public function __construct(private ReceiptIssuer $issuer) {}

    /**
     * Devuelve el recibo emitido. Si el token ya tenía recibo (doble clic o
     * reenvío del formulario) devuelve ese recibo sin crear nada
     * (`wasRecentlyCreated` es false).
     *
     * @param  array<int, int>  $quantities  id del concepto => cantidad (1 a 999)
     *
     * @throws ValidationException
     */
    public function register(array $quantities, ?string $buyerName, PaymentMethod $method, ?string $reference, string $submissionToken, User $receiver): Receipt
    {
        return $this->issuer->transaction(
            $submissionToken,
            fn (): Receipt => $this->registerWithinTransaction($quantities, $buyerName, $method, $reference, $submissionToken, $receiver),
            fn (Receipt $existing): Receipt => $this->existingReceipt($existing),
        );
    }

    /**
     * @param  array<int, int>  $quantities
     */
    private function registerWithinTransaction(array $quantities, ?string $buyerName, PaymentMethod $method, ?string $reference, string $submissionToken, User $receiver): Receipt
    {
        if ($quantities === [] || count($quantities) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => 'Agregue entre 1 y '.self::MAX_LINES.' líneas a la venta.']);
        }

        ksort($quantities);

        // Los conceptos se bloquean (en orden de id) antes de leer el precio:
        // así el precio usado es el vigente y no cambia durante la venta.
        $concepts = ChargeConcept::query()->whereIn('id', array_keys($quantities))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $existing = $this->issuer->findByToken($submissionToken);

        if ($existing !== null) {
            return $this->existingReceipt($existing);
        }

        $planned = [];
        $total = '0.00';

        foreach ($quantities as $conceptId => $quantity) {
            $concept = $concepts->get($conceptId);

            if ($concept === null
                || $concept->kind !== ChargeConceptKind::Other
                || ! $concept->is_active
                || $concept->public_use !== ChargeConceptPublicUse::Sale
                || $concept->public_price === null
                || bccomp($concept->public_price, '0', 2) <= 0) {
                throw ValidationException::withMessages(['lines' => self::NOT_SELLABLE_MESSAGE]);
            }

            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw ValidationException::withMessages(['lines' => 'La cantidad debe estar entre 1 y '.self::MAX_QUANTITY.'.']);
            }

            $amount = bcmul($concept->public_price, (string) $quantity, 2);

            if (bccomp($amount, ReceiptIssuer::MAX_TOTAL, 2) > 0) {
                throw ValidationException::withMessages(['lines' => 'El total del recibo supera el máximo permitido.']);
            }

            $total = bcadd($total, $amount, 2);
            $planned[$conceptId] = ['concept' => $concept, 'quantity' => $quantity, 'amount' => $amount];
        }

        if (bccomp($total, ReceiptIssuer::MAX_TOTAL, 2) > 0) {
            throw ValidationException::withMessages(['lines' => 'El total del recibo supera el máximo permitido.']);
        }

        $lines = [];

        foreach ($planned as $line) {
            $charge = Charge::query()->create([
                'student_id' => null,
                'enrollment_id' => null,
                'charge_concept_id' => $line['concept']->getKey(),
                'description' => $line['concept']->name.' × '.$line['quantity'],
                'amount' => $line['amount'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['concept']->public_price,
                'created_by' => $receiver->getKey(),
            ]);

            $lines[$charge->getKey()] = ['description' => $charge->description, 'amount' => $line['amount']];
        }

        $buyerName = $buyerName === null ? '' : trim($buyerName);

        return $this->issuer->issue([
            'student_id' => null,
            'student_name' => $buyerName === '' ? self::DEFAULT_NAME : $buyerName,
            'student_dni' => null,
        ], $total, $method, $reference, $submissionToken, $receiver, $lines);
    }

    private function existingReceipt(Receipt $existing): Receipt
    {
        if (! $existing->isFinalConsumer()) {
            throw ValidationException::withMessages(['submission_token' => self::TOKEN_MESSAGE]);
        }

        return $existing;
    }
}
