<?php

namespace App\Models;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Services\CareerGradeRules;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['student_id', 'academic_year_id', 'grade_id', 'career_id', 'shift_id', 'section_id', 'enrolled_on', 'status', 'withdrawn_on', 'withdrawal_reason'])]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => EnrollmentStatus::Enrolled->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'enrolled_on' => 'date',
            'withdrawn_on' => 'date',
            'status' => EnrollmentStatus::class,
            'academic_result' => AcademicResult::class,
            'result_recorded_at' => 'datetime',
        ];
    }

    public function isEnrolled(): bool
    {
        return $this->status === EnrollmentStatus::Enrolled;
    }

    public function isWithdrawn(): bool
    {
        return $this->status === EnrollmentStatus::Withdrawn;
    }

    /**
     * Estado administrativo derivado, sin columna propia: «Finalizada» es una
     * matrícula «Matriculado» cuyo resultado académico ya fue confirmado
     * (Aprobado o Reprobado); «Vigente», la que sigue sin resultado. No
     * sustituye a `status`, que los conteos por año siguen usando.
     */
    public function isFinished(): bool
    {
        return $this->status === EnrollmentStatus::Enrolled && $this->academic_result !== null;
    }

    /**
     * Matriculado y sin resultado académico confirmado.
     */
    public function isCurrent(): bool
    {
        return $this->status === EnrollmentStatus::Enrolled && $this->academic_result === null;
    }

    /**
     * «Vigente», «Finalizada» o «Retirada». «Finalizada» se deriva del
     * resultado académico confirmado.
     */
    public function administrativeStatusLabel(): string
    {
        return match (true) {
            $this->isWithdrawn() => 'Retirada',
            $this->isFinished() => 'Finalizada',
            default => 'Vigente',
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('status', EnrollmentStatus::Enrolled->value)->whereNull('academic_result');
    }

    /**
     * Egresado según `CareerGradeRules::graduates()` (la carrera termina en su
     * grado o el grado es el último). No se guarda.
     */
    public function isGraduated(): bool
    {
        return app(CareerGradeRules::class)->graduates($this);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function previousEnrollment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_enrollment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resultRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_recorded_by');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<Career, $this>
     */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
