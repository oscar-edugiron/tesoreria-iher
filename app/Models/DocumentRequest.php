<?php

namespace App\Models;

use App\Enums\DocumentRequestStatus;
use Database\Factories\DocumentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Solicitud de un documento (certificación) de una persona del registro de
 * estudiantes, con su cargo y su recibo. Los datos declarados son lo que dice
 * la persona, sin verificar. Nunca se elimina; el estado y los campos de
 * verificación, rechazo y entrega no son asignables en masa: solo
 * DocumentRequestRegistrar los escribe.
 */
#[Fillable(['student_id', 'charge_concept_id', 'charge_id', 'receipt_id', 'declared_year', 'declared_grade', 'declared_career', 'notes', 'payer_name', 'payer_dni', 'created_by'])]
class DocumentRequest extends Model
{
    /** @use HasFactory<DocumentRequestFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Las solicitudes de documentos no se pueden eliminar.');
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentRequestStatus::class,
            'declared_year' => 'integer',
            'verified_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<ChargeConcept, $this>
     */
    public function chargeConcept(): BelongsTo
    {
        return $this->belongsTo(ChargeConcept::class);
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function verifiedEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'verified_enrollment_id');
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
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }
}
