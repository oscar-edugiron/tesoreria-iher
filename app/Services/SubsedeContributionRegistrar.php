<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Models\AcademicYear;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ValueError;

/**
 * Registra una entrega de dinero de una subsede: valida la subsede activa y el
 * año, toma el siguiente número correlativo (SUB-000001) y guarda la entrega,
 * todo en una sola transacción. No toca cargos, pagos ni recibos.
 */
class SubsedeContributionRegistrar
{
    private const MAX_AMOUNT = '99999999.99';

    private const TOKEN_MESSAGE = 'No se pudo registrar la entrega. Vuelva a cargar el formulario e intente de nuevo.';

    /**
     * Devuelve la entrega registrada. Si el token ya tenía una entrega (doble
     * clic o reenvío del formulario) devuelve esa entrega sin crear nada
     * (`wasRecentlyCreated` es false).
     *
     * @param  array<int, int|string>  $months  Números de mes 2 a 11; vacío salvo en el aporte de mensualidad.
     * @param  string  $amount  Cadena decimal con hasta dos decimales.
     *
     * @throws ValidationException
     */
    public function register(Subsede $subsede, AcademicYear $year, SubsedeContributionConcept $concept, array $months, int $studentsCount, string $amount, string $deliveredBy, ?string $notes, string $submissionToken, User $receiver): SubsedeContribution
    {
        try {
            // Hasta 3 intentos: un interbloqueo revierte y repite la transacción;
            // una ValidationException no se reintenta.
            return DB::transaction(fn (): SubsedeContribution => $this->registerWithinTransaction($subsede, $year, $concept, $months, $studentsCount, $amount, $deliveredBy, $notes, $submissionToken, $receiver), 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Otro envío con el mismo token ganó la carrera: ya hay entrega.
            $existing = SubsedeContribution::query()->where('submission_token', $submissionToken)->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->existingContribution($subsede, $existing);
        }
    }

    /**
     * @param  array<int, int|string>  $months
     */
    private function registerWithinTransaction(Subsede $subsede, AcademicYear $year, SubsedeContributionConcept $concept, array $months, int $studentsCount, string $amount, string $deliveredBy, ?string $notes, string $submissionToken, User $receiver): SubsedeContribution
    {
        // 1. La subsede se bloquea para que una desactivación simultánea no se cruce.
        $lockedSubsede = Subsede::query()->lockForUpdate()->find($subsede->getKey());

        // 2. Reenvío del mismo formulario: se devuelve la entrega ya registrada.
        $existing = SubsedeContribution::query()->where('submission_token', $submissionToken)->first();

        if ($existing !== null) {
            return $this->existingContribution($subsede, $existing);
        }

        // 3. Validación con los datos bloqueados.
        if ($lockedSubsede === null || ! $lockedSubsede->is_active) {
            throw ValidationException::withMessages(['subsede_id' => 'Seleccione una subsede activa.']);
        }

        if (! AcademicYear::query()->whereKey($year->getKey())->exists()) {
            throw ValidationException::withMessages(['academic_year_id' => 'El año académico seleccionado no existe.']);
        }

        $this->validateMonths($concept, $months);
        $this->validateAmountAndCount($amount, $studentsCount);

        // 4. Número correlativo: la fila única del contador se bloquea y, al
        // estar en esta transacción, una reversión no consume número.
        $counter = DB::table('subsede_contribution_counters')->where('id', 1)->lockForUpdate()->first();

        if ($counter === null) {
            throw ValidationException::withMessages(['subsede_id' => 'No se pudo obtener el número de la entrega. Contacte al administrador.']);
        }

        $number = (int) $counter->last_number + 1;
        DB::table('subsede_contribution_counters')->where('id', 1)->update(['last_number' => $number, 'updated_at' => now()]);

        // 5. Entrega con copia del nombre de la subsede y de quien recibe.
        $contribution = new SubsedeContribution([
            'number' => $number,
            'subsede_id' => $lockedSubsede->getKey(),
            'subsede_name' => $lockedSubsede->name,
            'academic_year_id' => $year->getKey(),
            'concept' => $concept,
            'months' => $concept->requiresMonths() ? SubsedeContribution::normalizeMonths($months) : null,
            'students_count' => $studentsCount,
            'amount' => bcadd($amount, '0', 2),
            'delivered_by' => $deliveredBy,
            'received_at' => now(),
            'received_by' => $receiver->getKey(),
            'received_by_name' => $receiver->name,
            'notes' => $notes,
            'submission_token' => $submissionToken,
        ]);
        $contribution->status = ReceiptStatus::Issued;
        $contribution->save();

        return $contribution;
    }

    /**
     * @param  array<int, int|string>  $months
     */
    private function validateMonths(SubsedeContributionConcept $concept, array $months): void
    {
        if (! $concept->requiresMonths()) {
            if ($months !== []) {
                throw ValidationException::withMessages(['months' => 'Solo el aporte de mensualidad lleva meses.']);
            }

            return;
        }

        if ($months === []) {
            throw ValidationException::withMessages(['months' => 'Seleccione al menos un mes.']);
        }

        foreach ($months as $month) {
            if (filter_var($month, FILTER_VALIDATE_INT) === false || (int) $month < 2 || (int) $month > 11) {
                throw ValidationException::withMessages(['months' => 'Los meses deben estar entre febrero y noviembre.']);
            }
        }
    }

    private function validateAmountAndCount(string $amount, int $studentsCount): void
    {
        try {
            $valid = bccomp($amount, '0.00', 2) > 0 && bccomp($amount, self::MAX_AMOUNT, 2) <= 0;
        } catch (ValueError) {
            $valid = false;
        }

        if (! $valid) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero y no superar L 99,999,999.99.']);
        }

        if ($studentsCount < 1 || $studentsCount > 100000) {
            throw ValidationException::withMessages(['students_count' => 'La cantidad de estudiantes debe estar entre 1 y 100,000.']);
        }
    }

    private function existingContribution(Subsede $subsede, SubsedeContribution $existing): SubsedeContribution
    {
        if ($existing->subsede_id !== $subsede->getKey()) {
            throw ValidationException::withMessages(['submission_token' => self::TOKEN_MESSAGE]);
        }

        return $existing;
    }
}
