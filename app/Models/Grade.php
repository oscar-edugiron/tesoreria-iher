<?php

namespace App\Models;

use Database\Factories\GradeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'sort_order', 'is_active', 'next_grade_id', 'is_final', 'requires_career'])]
class Grade extends Model
{
    /** @use HasFactory<GradeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean', 'next_grade_id' => 'integer', 'is_final' => 'boolean', 'requires_career' => 'boolean'];
    }

    /**
     * Grado al que pasa un estudiante aprobado.
     *
     * @return BelongsTo<Grade, $this>
     */
    public function nextGrade(): BelongsTo
    {
        return $this->belongsTo(self::class, 'next_grade_id');
    }

    /**
     * Carreras que se ofrecen en este grado.
     *
     * @return BelongsToMany<Career, $this>
     */
    public function careers(): BelongsToMany
    {
        return $this->belongsToMany(Career::class, 'career_grade')->withTimestamps();
    }

    /**
     * Only the items that can be used in new enrollments.
     *
     * @param  Builder<Grade>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
