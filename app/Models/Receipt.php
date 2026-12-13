<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Support\Money;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Un recibo emitido. Guarda una copia del nombre y el DNI del estudiante y no
 * se edita ni se elimina: lo único posible es anularlo (los campos de
 * anulación y el estado no son asignables en masa; solo el flujo de anulación
 * los escribe).
 */
#[Fillable(['number', 'student_id', 'student_name', 'student_dni', 'payer_name', 'issued_at', 'total', 'payment_method', 'payment_reference', 'received_by', 'received_by_name', 'submission_token'])]
class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    /**
     * Campos que la anulación puede escribir.
     *
     * @var list<string>
     */
    private const VOIDING_ATTRIBUTES = ['status', 'voided_at', 'voided_by', 'voided_by_name', 'void_reason', 'updated_at'];

    /**
     * Defensa adicional: un recibo no se elimina y solo puede cambiar al
     * anularse (una sola vez, desde Emitido).
     */
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Los recibos no se pueden eliminar; solo se anulan.');
        });

        static::updating(function (Receipt $receipt): void {
            if ($receipt->getRawOriginal('status') !== ReceiptStatus::Issued->value) {
                throw new LogicException('Un recibo anulado no se puede modificar.');
            }

            $forbidden = array_diff(array_keys($receipt->getDirty()), self::VOIDING_ATTRIBUTES);

            if ($forbidden !== []) {
                throw new LogicException('Un recibo solo puede cambiar al anularse; no se puede modificar: '.implode(', ', $forbidden).'.');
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
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
            'total' => 'decimal:2',
            'status' => ReceiptStatus::class,
            'payment_method' => PaymentMethod::class,
        ];
    }

    /**
     * Recibo de una venta a consumidor final: no tiene estudiante.
     */
    public function isFinalConsumer(): bool
    {
        return $this->student_id === null;
    }

    public function isVoided(): bool
    {
        return $this->status === ReceiptStatus::Voided;
    }

    /**
     * El total con formato de lempiras, por ejemplo «L 1,250.00».
     *
     * @return Attribute<string, never>
     */
    protected function formattedTotal(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->total));
    }

    /**
     * El número con ceros a la izquierda hasta 6 dígitos, por ejemplo «000015».
     *
     * @return Attribute<string, never>
     */
    protected function formattedNumber(): Attribute
    {
        return Attribute::get(fn (): string => str_pad((string) $this->number, 6, '0', STR_PAD_LEFT));
    }

    /**
     * El DNI copiado con guiones (0601-1990-01234), o null si no tiene.
     *
     * @return Attribute<?string, never>
     */
    protected function formattedStudentDni(): Attribute
    {
        return Attribute::get(function (): ?string {
            $dni = $this->student_dni;

            if ($dni === null || strlen($dni) !== 13) {
                return $dni;
            }

            return substr($dni, 0, 4).'-'.substr($dni, 4, 4).'-'.substr($dni, 8);
        });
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
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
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
