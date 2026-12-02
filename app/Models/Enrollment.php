<?php

namespace App\Models;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
     * Egresado: aprobado en un grado marcado como último. No se guarda.
     */
    public function isGraduated(): bool
    {
        return $this->academic_result === AcademicResult::Approved && $this->grade->is_final;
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
