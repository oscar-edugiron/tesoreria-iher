<?php

namespace App\Models;

use App\Enums\ChargeConceptKind;
use Database\Factories\ChargeConceptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'is_active', 'public_price'])]
class ChargeConcept extends Model
{
    /** @use HasFactory<ChargeConceptFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['kind' => ChargeConceptKind::class, 'is_active' => 'boolean', 'public_price' => 'decimal:2'];
    }

    /**
     * Only the concepts that can be used in new fees.
     *
     * @param  Builder<ChargeConcept>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Conceptos que se pueden vender al público: tipo Otro, activos y con
     * precio de venta al público.
     *
     * @param  Builder<ChargeConcept>  $query
     */
    public function scopeForPublicSale(Builder $query): void
    {
        $query->where('kind', ChargeConceptKind::Other->value)
            ->where('is_active', true)
            ->whereNotNull('public_price');
    }

    /**
     * @return HasMany<Fee, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }
}
