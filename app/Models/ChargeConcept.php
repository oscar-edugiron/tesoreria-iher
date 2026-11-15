<?php

namespace App\Models;

use App\Enums\ChargeConceptKind;
use Database\Factories\ChargeConceptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'is_active'])]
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
        return ['kind' => ChargeConceptKind::class, 'is_active' => 'boolean'];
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
     * @return HasMany<Fee, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }
}
