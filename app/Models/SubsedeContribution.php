<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Support\Money;
use Database\Factories\SubsedeContributionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Una entrega de dinero de una subsede. Guarda una copia del nombre de la
 * subsede y de quien recibe, y no se edita ni se elimina: lo único posible es
 * anularla (los campos de anulación y el estado no son asignables en masa;
 * solo el flujo de anulación los escribe).
 */
#[Fillable(['number', 'subsede_id', 'subsede_name', 'academic_year_id', 'concept', 'months', 'students_count', 'amount', 'delivered_by', 'received_at', 'received_by', 'received_by_name', 'notes', 'submission_token'])]
class SubsedeContribution extends Model
{
    /** @use HasFactory<SubsedeContributionFactory> */
    use HasFactory;

    /**
     * Campos que la anulación puede escribir.
     *
     * @var list<string>
     */
    private const VOIDING_ATTRIBUTES = ['status', 'voided_at', 'voided_by', 'voided_by_name', 'void_reason', 'updated_at'];

    /**
     * Defensa adicional: una entrega no se elimina y solo puede cambiar al
     * anularse (una sola vez, desde Emitido).
     */
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Las entregas de subsedes no se pueden eliminar; solo se anulan.');
        });

        static::updating(function (SubsedeContribution $contribution): void {
            if ($contribution->getRawOriginal('status') !== ReceiptStatus::Issued->value) {
                throw new LogicException('Una entrega anulada no se puede modificar.');
            }

            $forbidden = array_diff(array_keys($contribution->getDirty()), self::VOIDING_ATTRIBUTES);

            if ($forbidden !== []) {
                throw new LogicException('Una entrega solo puede cambiar al anularse; no se puede modificar: '.implode(', ', $forbidden).'.');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'voided_at' => 'datetime',
            'amount' => 'decimal:2',
            'students_count' => 'integer',
            'concept' => SubsedeContributionConcept::class,
            'status' => ReceiptStatus::class,
        ];
    }

    /**
     * Texto de los meses cubiertos: números 2 a 11 ordenados y sin repetir,
     * separados por coma; null si la lista está vacía.
     *
     * @param  array<int, int|string>  $months
     */
    public static function normalizeMonths(array $months): ?string
    {
        $numbers = array_values(array_unique(array_map('intval', $months)));
        sort($numbers);

        return $numbers === [] ? null : implode(',', $numbers);
    }

    public function isVoided(): bool
    {
        return $this->status === ReceiptStatus::Voided;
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
     * El número con prefijo y ceros a la izquierda, por ejemplo «SUB-000015».
     *
     * @return Attribute<string, never>
     */
    protected function formattedNumber(): Attribute
    {
        return Attribute::get(fn (): string => 'SUB-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT));
    }

    /**
     * Los números de mes cubiertos (2 a 11), vacío si no aplica.
     *
     * @return Attribute<list<int>, never>
     */
    protected function monthNumbers(): Attribute
    {
        return Attribute::get(fn (): array => $this->months === null || $this->months === ''
            ? []
            : array_map('intval', explode(',', $this->months)));
    }

    /**
     * Los nombres de los meses cubiertos, por ejemplo ['febrero', 'mayo'].
     *
     * @return Attribute<list<string>, never>
     */
    protected function monthNames(): Attribute
    {
        return Attribute::get(fn (): array => array_map(
            fn (int $month): string => Charge::MONTH_NAMES[$month] ?? (string) $month,
            $this->month_numbers,
        ));
    }

    /**
     * @return BelongsTo<Subsede, $this>
     */
    public function subsede(): BelongsTo
    {
        return $this->belongsTo(Subsede::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
