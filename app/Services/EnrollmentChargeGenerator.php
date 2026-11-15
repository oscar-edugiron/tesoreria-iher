<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Fee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Calcula y crea los cargos de una matrícula: matrícula, libros y las diez
 * mensualidades (febrero a noviembre), con los montos de las tarifas activas
 * de su año, grado y carrera.
 */
class EnrollmentChargeGenerator
{
    /**
     * Tipos que se generan, en el orden en que se listan.
     *
     * @var list<ChargeConceptKind>
     */
    private const GENERABLE_KINDS = [ChargeConceptKind::Enrollment, ChargeConceptKind::Books, ChargeConceptKind::Monthly];

    /**
     * Calcula qué se generaría sin escribir nada.
     */
    public function plan(Enrollment $enrollment): ChargePlan
    {
        $enrollment->loadMissing(['academicYear', 'grade', 'career']);

        if ($enrollment->isWithdrawn()) {
            return new ChargePlan(['No se pueden generar cargos para una matrícula retirada.'], []);
        }

        $concepts = ChargeConcept::query()
            ->active()
            ->whereIn('kind', array_map(fn (ChargeConceptKind $kind): string => $kind->value, self::GENERABLE_KINDS))
            ->get()
            ->keyBy(fn (ChargeConcept $concept): string => $concept->kind->value);

        if ($concepts->isEmpty()) {
            return new ChargePlan(['No hay conceptos de cobro activos de matrícula, mensualidad o libros para generar cargos.'], []);
        }

        $fees = Fee::query()
            ->active()
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->where('grade_id', $enrollment->grade_id)
            ->when(
                $enrollment->career_id === null,
                fn ($query) => $query->whereNull('career_id'),
                fn ($query) => $query->where('career_id', $enrollment->career_id),
            )
            ->whereIn('charge_concept_id', $concepts->pluck('id'))
            ->get()
            ->keyBy('charge_concept_id');

        $existing = Charge::query()
            ->where('enrollment_id', $enrollment->getKey())
            ->get(['charge_concept_id', 'month', 'amount'])
            ->mapWithKeys(fn (Charge $charge): array => [$charge->charge_concept_id.':'.($charge->month ?? 0) => $charge->amount]);

        $year = $enrollment->academicYear->year;
        $errors = [];
        $items = [];

        foreach (self::GENERABLE_KINDS as $kind) {
            $concept = $concepts->get($kind->value);

            if ($concept === null) {
                continue;
            }

            $fee = $fees->get($concept->getKey());
            $wanted = $this->wantedCharges($kind, $year);
            $keyOf = fn (array $item): string => $concept->getKey().':'.($item['month'] ?? 0);

            // La tarifa solo se exige si falta crear algún cargo de este tipo.
            if ($fee === null && collect($wanted)->contains(fn (array $item): bool => ! $existing->has($keyOf($item)))) {
                $errors[] = 'Falta la tarifa de '.$concept->name.' para '.$year.', '.$enrollment->grade->name.', '.($enrollment->career?->name ?? 'Sin carrera').'.';

                continue;
            }

            foreach ($wanted as $item) {
                $exists = $existing->has($keyOf($item));

                $items[] = new PlannedCharge(
                    $concept->getKey(),
                    $item['month'],
                    $item['description'],
                    $exists ? (string) $existing->get($keyOf($item)) : bcadd((string) $fee?->amount, '0', 2),
                    $exists,
                );
            }
        }

        return new ChargePlan($errors, $items);
    }

    /**
     * Crea los cargos que faltan, dentro de una transacción con bloqueo sobre
     * la matrícula. Si hay errores no se crea nada. Una violación del índice
     * único (otro proceso creó el mismo cargo) deshace todo y se propaga.
     *
     * @throws UniqueConstraintViolationException
     */
    public function generate(Enrollment $enrollment, User $user): ChargePlan
    {
        return DB::transaction(function () use ($enrollment, $user): ChargePlan {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->getKey());
            $plan = $this->plan($locked);

            if (! $plan->canGenerate()) {
                return $plan;
            }

            foreach ($plan->pending() as $item) {
                Charge::create([
                    'student_id' => $locked->student_id,
                    'enrollment_id' => $locked->getKey(),
                    'charge_concept_id' => $item->chargeConceptId,
                    'month' => $item->month,
                    'description' => $item->description,
                    'amount' => $item->amount,
                    'created_by' => $user->getKey(),
                ]);
            }

            return $plan->withCreated(count($plan->pending()));
        }, 3);
    }

    /**
     * @return list<array{month: ?int, description: string}>
     */
    private function wantedCharges(ChargeConceptKind $kind, int $year): array
    {
        if ($kind === ChargeConceptKind::Monthly) {
            return array_map(
                fn (int $month, string $name): array => ['month' => $month, 'description' => 'Mensualidad de '.$name.' '.$year],
                array_keys(Charge::MONTH_NAMES),
                array_values(Charge::MONTH_NAMES),
            );
        }

        $label = $kind === ChargeConceptKind::Enrollment ? 'Matrícula' : 'Libros';

        return [['month' => null, 'description' => $label.' '.$year]];
    }
}
