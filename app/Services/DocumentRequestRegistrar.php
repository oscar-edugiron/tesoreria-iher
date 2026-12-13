<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Enums\ChargeConceptPublicUse;
use App\Enums\DocumentRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra la solicitud de un documento (certificación) con su cobro y cambia
 * su estado. El registro es una sola transacción: la persona (si es nueva), el
 * cargo sin matrícula al precio vigente del concepto (bloqueado; nunca el del
 * formulario), el recibo emitido con ReceiptIssuer y la solicitud Pendiente.
 * Verificar, rechazar y entregar nunca tocan cargos, pagos ni recibos; entregar
 * exige que el cargo esté pagado.
 */
class DocumentRequestRegistrar
{
    private const NOT_AVAILABLE_MESSAGE = 'Seleccione un tipo de documento que tenga precio y esté activo.';

    private const TOKEN_MESSAGE = 'No se pudo registrar la solicitud. Vuelva a cargar el formulario e intente de nuevo.';

    private const UNPAID_MESSAGE = 'No se puede entregar: el cobro del documento está pendiente.';

    private const DUPLICATE_DNI_MESSAGE = 'Ya existe una persona registrada con este DNI.';

    public function __construct(private ReceiptIssuer $issuer) {}

    /**
     * Devuelve la solicitud registrada. Si el token ya tenía recibo (doble
     * clic o reenvío) devuelve la solicitud de ese recibo sin crear nada
     * (`wasRecentlyCreated` es false).
     *
     * @param  array{first_names: string, last_names: string, dni?: ?string, phone?: ?string}|null  $newPerson  datos de la persona nueva, si no se elige una existente
     * @param  array{year?: ?int, grade?: ?string, career?: ?string, notes?: ?string}  $declared  datos declarados, sin verificar
     * @param  bool  $deliverNow  si quien registra ya verificó los antecedentes, la solicitud queda Verificada y Entregada en la misma transacción
     *
     * @throws ValidationException
     */
    public function register(?Student $existing, ?array $newPerson, ChargeConcept $concept, array $declared, ?string $payerName, ?string $payerDni, PaymentMethod $method, ?string $reference, string $token, User $user, bool $deliverNow = false): DocumentRequest
    {
        $created = null;

        $receipt = $this->issuer->transaction(
            $token,
            function () use (&$created, $existing, $newPerson, $concept, $declared, $payerName, $payerDni, $method, $reference, $token, $user, $deliverNow): Receipt {
                $found = $this->issuer->findByToken($token);

                if ($found !== null) {
                    $this->requestOf($found);

                    return $found;
                }

                $created = $this->registerWithinTransaction($existing, $newPerson, $concept, $declared, $payerName, $payerDni, $method, $reference, $token, $user, $deliverNow);

                return $created->receipt;
            },
            function (Receipt $found): Receipt {
                $this->requestOf($found);

                return $found;
            },
        );

        return $created ?? $this->requestOf($receipt);
    }

    /**
     * @param  array{first_names: string, last_names: string, dni?: ?string, phone?: ?string}|null  $newPerson
     * @param  array{year?: ?int, grade?: ?string, career?: ?string, notes?: ?string}  $declared
     */
    private function registerWithinTransaction(?Student $existing, ?array $newPerson, ChargeConcept $concept, array $declared, ?string $payerName, ?string $payerDni, PaymentMethod $method, ?string $reference, string $token, User $user, bool $deliverNow): DocumentRequest
    {
        if (($existing === null) === ($newPerson === null)) {
            throw ValidationException::withMessages(['student_id' => 'Elija una persona existente o registre una nueva.']);
        }

        // El concepto se bloquea antes de leer el precio: el precio usado es
        // el vigente y no cambia durante el cobro.
        $locked = ChargeConcept::query()->whereKey($concept->getKey())->lockForUpdate()->first();

        if ($locked === null
            || $locked->kind !== ChargeConceptKind::Other
            || ! $locked->is_active
            || $locked->public_use !== ChargeConceptPublicUse::DocumentRequest
            || $locked->public_price === null
            || bccomp($locked->public_price, '0', 2) <= 0) {
            throw ValidationException::withMessages(['charge_concept_id' => self::NOT_AVAILABLE_MESSAGE]);
        }

        $price = $locked->public_price;

        if (bccomp($price, ReceiptIssuer::MAX_TOTAL, 2) > 0) {
            throw ValidationException::withMessages(['charge_concept_id' => self::NOT_AVAILABLE_MESSAGE]);
        }

        $person = $existing !== null
            ? Student::query()->whereKey($existing->getKey())->lockForUpdate()->firstOr(fn () => throw ValidationException::withMessages(['student_id' => 'La persona elegida ya no existe.']))
            : $this->createPerson($newPerson);

        $charge = Charge::query()->create([
            'student_id' => $person->getKey(),
            'enrollment_id' => null,
            'charge_concept_id' => $locked->getKey(),
            'description' => $locked->name,
            'amount' => $price,
            'quantity' => 1,
            'unit_price' => $price,
            'created_by' => $user->getKey(),
        ]);

        $payerName = $this->blankToNull($payerName);

        $receipt = $this->issuer->issue([
            'student_id' => $person->getKey(),
            'student_name' => $person->first_names.' '.$person->last_names,
            'student_dni' => $person->dni,
            'payer_name' => $payerName,
        ], $price, $method, $reference, $token, $user, [
            $charge->getKey() => ['description' => $charge->description, 'amount' => $price],
        ]);

        $request = new DocumentRequest([
            'student_id' => $person->getKey(),
            'charge_concept_id' => $locked->getKey(),
            'charge_id' => $charge->getKey(),
            'receipt_id' => $receipt->getKey(),
            'declared_year' => $declared['year'] ?? null,
            'declared_grade' => $this->blankToNull($declared['grade'] ?? null),
            'declared_career' => $this->blankToNull($declared['career'] ?? null),
            'notes' => $this->blankToNull($declared['notes'] ?? null),
            'payer_name' => $payerName,
            'payer_dni' => $this->blankToNull($payerDni),
            'created_by' => $user->getKey(),
        ]);
        $request->status = DocumentRequestStatus::PendingVerification;
        $request->save();

        if ($deliverNow) {
            // El cargo ya está pagado por el recibo recién emitido.
            $this->markVerified($request, $user, null);
            $this->markDelivered($request, $user);
        }

        return $request;
    }

    /**
     * Solo nombres, apellidos, DNI y teléfono: nunca una matrícula.
     *
     * @param  array{first_names: string, last_names: string, dni?: ?string, phone?: ?string}  $data
     *
     * @throws ValidationException
     */
    private function createPerson(array $data): Student
    {
        $dni = $this->blankToNull($data['dni'] ?? null);

        if ($dni !== null && Student::query()->where('dni', $dni)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['dni' => self::DUPLICATE_DNI_MESSAGE]);
        }

        try {
            return Student::query()->create([
                'first_names' => $data['first_names'],
                'last_names' => $data['last_names'],
                'dni' => $dni,
                'phone' => $this->blankToNull($data['phone'] ?? null),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['dni' => self::DUPLICATE_DNI_MESSAGE]);
        }
    }

    /**
     * Pendiente -> Verificada. Puede enlazar una matrícula real del mismo
     * estudiante como respaldo.
     *
     * @throws ValidationException
     */
    public function verify(DocumentRequest $request, User $user, ?Enrollment $enrollment = null): DocumentRequest
    {
        return DB::transaction(function () use ($request, $user, $enrollment): DocumentRequest {
            $locked = $this->lock($request);

            return $this->markVerified($locked, $user, $enrollment);
        }, 3);
    }

    /**
     * Pendiente -> Rechazada, con motivo.
     *
     * @throws ValidationException
     */
    public function reject(DocumentRequest $request, User $user, string $reason): DocumentRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'El motivo es obligatorio.']);
        }

        return DB::transaction(function () use ($request, $user, $reason): DocumentRequest {
            $locked = $this->lock($request);
            $this->requireStatus($locked, DocumentRequestStatus::PendingVerification, 'Solo se puede rechazar una solicitud pendiente de verificación.');

            $locked->forceFill([
                'status' => DocumentRequestStatus::Rejected,
                'rejection_reason' => $reason,
                'verified_at' => now(),
                'verified_by' => $user->getKey(),
            ])->save();

            return $locked;
        }, 3);
    }

    /**
     * Verificada -> Entregada.
     *
     * @throws ValidationException
     */
    public function deliver(DocumentRequest $request, User $user): DocumentRequest
    {
        return DB::transaction(function () use ($request, $user): DocumentRequest {
            $locked = $this->lock($request);

            return $this->markDelivered($locked, $user);
        }, 3);
    }

    /**
     * Pendiente -> Verificada sobre una solicitud ya bloqueada (o recién creada).
     *
     * @throws ValidationException
     */
    private function markVerified(DocumentRequest $locked, User $user, ?Enrollment $enrollment): DocumentRequest
    {
        $this->requireStatus($locked, DocumentRequestStatus::PendingVerification, 'Solo se puede verificar una solicitud pendiente de verificación.');

        if ($enrollment !== null && $enrollment->student_id !== $locked->student_id) {
            throw ValidationException::withMessages(['enrollment_id' => 'La matrícula no pertenece a esta persona.']);
        }

        $locked->forceFill([
            'status' => DocumentRequestStatus::Verified,
            'verified_enrollment_id' => $enrollment?->getKey(),
            'verified_at' => now(),
            'verified_by' => $user->getKey(),
        ])->save();

        return $locked;
    }

    /**
     * Verificada -> Entregada sobre una solicitud ya bloqueada (o recién
     * creada); exige el cobro al día.
     *
     * @throws ValidationException
     */
    private function markDelivered(DocumentRequest $locked, User $user): DocumentRequest
    {
        $this->requireStatus($locked, DocumentRequestStatus::Verified, 'Solo se puede entregar una solicitud verificada.');
        $this->requirePaid($locked);

        $locked->forceFill([
            'status' => DocumentRequestStatus::Delivered,
            'delivered_at' => now(),
            'delivered_by' => $user->getKey(),
        ])->save();

        return $locked;
    }

    /**
     * El cobro debe estar vigente: si el recibo se anuló y el cargo sigue
     * pendiente, no se entrega. Lo pagado se lee con bloqueo (dentro de la
     * transacción una lectura normal usaría la instantánea).
     *
     * @throws ValidationException
     */
    private function requirePaid(DocumentRequest $request): void
    {
        $charge = Charge::query()->whereKey($request->charge_id)->lockForUpdate()->firstOrFail();

        $paid = (string) DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->where('payments.charge_id', $charge->getKey())
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->lockForUpdate()
            ->sum('payments.amount');

        if ($charge->isVoided() || bccomp(bcsub($charge->amount, bcadd($paid, '0', 2), 2), '0', 2) > 0) {
            throw ValidationException::withMessages(['status' => self::UNPAID_MESSAGE]);
        }
    }

    private function lock(DocumentRequest $request): DocumentRequest
    {
        return DocumentRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function requireStatus(DocumentRequest $request, DocumentRequestStatus $expected, string $message): void
    {
        if ($request->status !== $expected) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /**
     * La solicitud del recibo; un token usado por un recibo que no es de una
     * certificación se rechaza.
     *
     * @throws ValidationException
     */
    private function requestOf(Receipt $receipt): DocumentRequest
    {
        $request = DocumentRequest::query()->where('receipt_id', $receipt->getKey())->first();

        if ($request === null) {
            throw ValidationException::withMessages(['submission_token' => self::TOKEN_MESSAGE]);
        }

        return $request;
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
