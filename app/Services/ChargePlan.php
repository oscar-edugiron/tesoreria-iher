<?php

namespace App\Services;

use App\Support\Money;

/**
 * Resultado de calcular qué cargos generar para una matrícula.
 */
final readonly class ChargePlan
{
    /**
     * @param  list<string>  $errors  Motivos por los que no se puede generar; vacío si se puede.
     * @param  list<PlannedCharge>  $items  Todos los cargos de la matrícula, existan o no.
     * @param  int  $created  Cuántos cargos creó la generación que produjo este plan.
     */
    public function __construct(
        public array $errors,
        public array $items,
        public int $created = 0,
    ) {}

    /**
     * Los cargos que todavía no existen.
     *
     * @return list<PlannedCharge>
     */
    public function pending(): array
    {
        return array_values(array_filter($this->items, fn (PlannedCharge $item): bool => ! $item->exists));
    }

    public function hasPending(): bool
    {
        return $this->pending() !== [];
    }

    public function canGenerate(): bool
    {
        return $this->errors === [] && $this->hasPending();
    }

    /**
     * Sin errores y con todos los cargos ya creados.
     */
    public function isUpToDate(): bool
    {
        return $this->errors === [] && $this->items !== [] && ! $this->hasPending();
    }

    public function pendingTotal(): string
    {
        $total = '0.00';

        foreach ($this->pending() as $item) {
            $total = bcadd($total, $item->amount, 2);
        }

        return $total;
    }

    public function formattedPendingTotal(): string
    {
        return Money::format($this->pendingTotal());
    }

    public function withCreated(int $created): self
    {
        return new self($this->errors, $this->items, $created);
    }
}
