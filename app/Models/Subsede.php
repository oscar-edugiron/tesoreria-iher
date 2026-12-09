<?php

namespace App\Models;

use Database\Factories\SubsedeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Subsede del departamento cuyo tesorero entrega dinero a la sede. Se
 * desactiva, no se borra.
 */
#[Fillable(['name', 'municipality', 'treasurer_name', 'phone', 'is_active'])]
class Subsede extends Model
{
    /** @use HasFactory<SubsedeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Solo las subsedes que pueden recibir entregas nuevas.
     *
     * @param  Builder<Subsede>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return HasMany<SubsedeContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(SubsedeContribution::class);
    }
}
