<?php

namespace App\Models;

use Database\Factories\CareerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'is_active', 'final_grade_id'])]
class Career extends Model
{
    /** @use HasFactory<CareerFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'final_grade_id' => 'integer'];
    }

    /**
     * Grados en que se ofrece esta carrera.
     *
     * @return BelongsToMany<Grade, $this>
     */
    public function grades(): BelongsToMany
    {
        return $this->belongsToMany(Grade::class, 'career_grade')->withTimestamps();
    }

    /**
     * Grado en que egresa un aprobado de esta carrera.
     *
     * @return BelongsTo<Grade, $this>
     */
    public function finalGrade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'final_grade_id');
    }

    /**
     * Only the items that can be used in new enrollments.
     *
     * @param  Builder<Career>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
