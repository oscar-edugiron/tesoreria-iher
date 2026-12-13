<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use App\Support\Money;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Algo que un estudiante debe. Nunca se edita ni se elimina: un cargo
 * registrado por error se anula (los campos de anulación no son asignables en
 * masa; solo el flujo de anulación los escribe).
 */
#[Fillable(['student_id', 'enrollment_id', 'charge_concept_id', 'month', 'description', 'amount', 'quantity', 'unit_price', 'created_by', 'submission_token'])]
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
     * Campos que la anulación puede escribir.
     *
     * @var list<string>
     */
    private const VOIDING_ATTRIBUTES = ['voided_at', 'voided_by', 'void_reason', 'updated_at'];

    /**
     * Defensa adicional: un cargo no se elimina y solo puede cambiar al
     * anularse (una sola vez).
     */
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Los cargos no se pueden eliminar; solo se anulan.');
        });

        static::updating(function (Charge $charge): void {
            if ($charge->getRawOriginal('voided_at') !== null) {
                throw new LogicException('Un cargo anulado no se puede modificar.');
            }

            $forbidden = array_diff(array_keys($charge->getDirty()), self::VOIDING_ATTRIBUTES);

            if ($forbidden !== []) {
                throw new LogicException('Un cargo solo puede cambiar al anularse; no se puede modificar: '.implode(', ', $forbidden).'.');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'unit_price' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * Cargo de una venta a consumidor final: no tiene estudiante.
     */
    public function isFinalConsumer(): bool
    {
        return $this->student_id === null;
    }

    /**
     * Indica si el cargo tiene pagos vigentes (en recibos emitidos, no
     * anulados). La anulación de cargos lo consulta para rechazar la
     * anulación de un cargo con pagos.
     */
    public function hasActivePayments(): bool
    {
        return $this->activePayments()->exists();
    }

    /**
     * Igual que hasActivePayments() pero con lectura bloqueada, para usarla
     * dentro de una transacción (anulación del cargo): una lectura normal
     * usaría la instantánea de la transacción y podría ignorar un pago o una
     * anulación de recibo confirmados después de tomarla.
     */
    public function hasActivePaymentsLocked(): bool
    {
        return DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->where('payments.charge_id', $this->getKey())
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->lockForUpdate()
            ->value('payments.id') !== null;
    }

    /**
     * Los pagos del cargo que pertenecen a recibos emitidos.
     *
     * @return HasMany<Payment, $this>
     */
    public function activePayments(): HasMany
    {
        return $this->payments()->whereHas('receipt', fn (Builder $receipts) => $receipts->where('status', ReceiptStatus::Issued->value));
    }

    /**
     * Agrega `paid_amount`: la suma de los pagos en recibos emitidos, con una
     * sola consulta agregada para todos los cargos.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeWithPaidAmount(Builder $query): void
    {
        $query->withSum(
            ['payments as paid_amount' => fn (Builder $payments) => $payments->whereHas('receipt', fn (Builder $receipts) => $receipts->where('status', ReceiptStatus::Issued->value))],
            'amount',
        );
    }

    /**
     * Lo pagado del cargo (suma de sus pagos en recibos emitidos) como cadena
     * decimal. Usa `paid_amount` si el cargo se cargó con withPaidAmount().
     */
    public function paidTotal(): string
    {
        $paid = array_key_exists('paid_amount', $this->attributes)
            ? $this->attributes['paid_amount']
            : $this->activePayments()->sum('amount');

        return bcadd((string) ($paid ?? '0'), '0', 2);
    }

    /**
     * Lo pendiente: monto menos lo pagado. Un cargo anulado no tiene pendiente.
     */
    public function pendingTotal(): string
    {
        if ($this->isVoided()) {
            return '0.00';
        }

        return bcsub($this->amount, $this->paidTotal(), 2);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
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
     * Nulo en las ventas a consumidor final.
     *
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
