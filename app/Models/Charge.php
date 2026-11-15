<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Algo que un estudiante debe. Nunca se edita ni se elimina: un cargo
 * registrado por error se anula (los campos de anulación no son asignables en
 * masa; solo el flujo de anulación los escribe).
 */
#[Fillable(['student_id', 'enrollment_id', 'charge_concept_id', 'month', 'description', 'amount', 'created_by'])]
class Charge extends Model
{
    /** @use HasFactory<ChargeFactory> */
    use HasFactory;

    /**
     * Nombres de los meses cobrables (febrero a noviembre).
     *
     * @var array<int, string>
     */
    public const MONTH_NAMES = [
        2 => 'febrero',
        3 => 'marzo',
        4 => 'abril',
        5 => 'mayo',
        6 => 'junio',
        7 => 'julio',
        8 => 'agosto',
        9 => 'septiembre',
        10 => 'octubre',
        11 => 'noviembre',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * Indica si el cargo tiene pagos vigentes (en recibos no anulados).
     *
     * Por ahora los pagos no existen, así que siempre devuelve false. La
     * parte 4C debe implementarlo; la anulación de cargos ya lo consulta para
     * rechazar la anulación de un cargo con pagos.
     */
    public function hasActivePayments(): bool
    {
        return false;
    }

    /**
     * El monto con formato de lempiras, por ejemplo «L 1,250.00».
     *
     * @return Attribute<string, never>
     */
    protected function formattedAmount(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->amount));
    }

    /**
     * Only the charges that have not been voided.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeNotVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<ChargeConcept, $this>
     */
    public function chargeConcept(): BelongsTo
    {
        return $this->belongsTo(ChargeConcept::class);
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
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
