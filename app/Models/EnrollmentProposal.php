<?php

namespace App\Models;

use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use Database\Factories\EnrollmentProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Propuesta de matrícula para el año siguiente, nacida de una matrícula de
 * origen. Nunca se elimina: se descarta o se confirma. Los campos de
 * confirmación y el enlace a la matrícula creada no son asignables en masa.
 */
#[Fillable(['source_enrollment_id', 'student_id', 'target_academic_year_id', 'grade_id', 'career_id', 'shift_id', 'section_id', 'decision', 'status', 'notes', 'created_by', 'updated_by'])]
class EnrollmentProposal extends Model
{
    /** @use HasFactory<EnrollmentProposalFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'Propuesta',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'decision' => ProposalDecision::class,
            'status' => ProposalStatus::class,
            'confirmed_at' => 'datetime',
            'manually_set' => 'boolean',
        ];
    }

    public function isProposed(): bool
    {
        return $this->status === ProposalStatus::Proposed;
    }

    public function isConfirmed(): bool
    {
        return $this->status === ProposalStatus::Confirmed;
    }

    public function isDiscarded(): bool
    {
        return $this->status === ProposalStatus::Discarded;
    }

    /**
     * @return BelongsTo<Prematricula, $this>
     */
    public function sourceEnrollment(): BelongsTo
    {
        return $this->belongsTo(Prematricula::class, 'source_enrollment_id');
    }

    /**
     * @return BelongsTo<Prematricula, $this>
     */
    public function createdEnrollment(): BelongsTo
    {
        return $this->belongsTo(Prematricula::class, 'created_enrollment_id');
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
    public function targetAcademicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'target_academic_year_id');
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
