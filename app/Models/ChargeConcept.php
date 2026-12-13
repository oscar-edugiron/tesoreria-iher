<?php

namespace App\Models;

use App\Enums\ChargeConceptKind;
use App\Enums\ChargeConceptPublicUse;
use Database\Factories\ChargeConceptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'is_active', 'public_price', 'public_use'])]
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
        return ['kind' => ChargeConceptKind::class, 'is_active' => 'boolean', 'public_price' => 'decimal:2', 'public_use' => ChargeConceptPublicUse::class];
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
     * Conceptos que se pueden vender al público: tipo Otro, activos, con
     * precio de venta al público y de uso «Venta al público».
     *
     * @param  Builder<ChargeConcept>  $query
     */
    public function scopeForPublicSale(Builder $query): void
    {
        $query->where('kind', ChargeConceptKind::Other->value)
            ->where('is_active', true)
            ->whereNotNull('public_price')
            ->where('public_use', ChargeConceptPublicUse::Sale->value);
    }

    /**
     * Conceptos que se cobran como certificación: tipo Otro, activos, con
     * precio y de uso «Certificaciones».
     *
     * @param  Builder<ChargeConcept>  $query
     */
    public function scopeForDocumentRequest(Builder $query): void
    {
        $query->where('kind', ChargeConceptKind::Other->value)
            ->where('is_active', true)
            ->whereNotNull('public_price')
            ->where('public_use', ChargeConceptPublicUse::DocumentRequest->value);
    }

    /**
     * @return HasMany<Fee, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }
}
