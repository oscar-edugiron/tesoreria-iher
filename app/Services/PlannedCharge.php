<?php

namespace App\Services;

use App\Support\Money;

/**
 * Un cargo que la generación crearía (o que ya existe) para una matrícula.
 */
final readonly class PlannedCharge
{
    /**
     * @param  string  $amount  Cadena decimal con dos decimales.
     * @param  bool  $exists  Ya existe un cargo (vigente o anulado) con esta combinación.
     */
    public function __construct(
        public int $chargeConceptId,
        public ?int $month,
        public string $description,
        public string $amount,
        public bool $exists,
    ) {}

    public function formattedAmount(): string
    {
        return Money::format($this->amount);
    }
}
