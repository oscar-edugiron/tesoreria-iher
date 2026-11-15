<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Models\Charge;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Los cargos vigentes de un estudiante, con lo pagado de cada uno, en el
 * orden del estado de cuenta. Lo comparten el estado de cuenta y el
 * formulario de cobro para que ambos listen igual.
 */
class AccountStatement
{
    /**
     * Cargos no anulados con `paid_amount` cargado (una sola consulta
     * agregada, sin N+1): año de matrícula descendente (sin matrícula al
     * final); después tipo, mes e id ascendentes.
     *
     * @return Collection<int, Charge>
     */
    public function activeCharges(Student $student): Collection
    {
        return $student->charges()
            ->notVoided()
            ->withPaidAmount()
            ->with(['enrollment.academicYear', 'chargeConcept'])
            ->get()
            ->sort(fn (Charge $a, Charge $b): int => [$this->yearOf($b), $this->kindOrder($a->chargeConcept->kind), $a->month ?? 0, $a->id]
                <=> [$this->yearOf($a), $this->kindOrder($b->chargeConcept->kind), $b->month ?? 0, $b->id])
            ->values();
    }

    public function yearOf(Charge $charge): int
    {
        return $charge->enrollment?->academicYear->year ?? 0;
    }

    private function kindOrder(ChargeConceptKind $kind): int
    {
        return match ($kind) {
            ChargeConceptKind::Enrollment => 0,
            ChargeConceptKind::Books => 1,
            ChargeConceptKind::Monthly => 2,
            ChargeConceptKind::Other => 3,
        };
    }
}
