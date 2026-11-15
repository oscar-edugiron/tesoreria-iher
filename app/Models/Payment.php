<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Una línea de un recibo, aplicada a un cargo. Nunca se edita ni se elimina.
 */
#[Fillable(['receipt_id', 'charge_id', 'description', 'amount'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * Defensa adicional: un pago nunca se actualiza ni se elimina.
     */
    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Los pagos no se pueden actualizar.');
        });

        static::deleting(function (): never {
            throw new LogicException('Los pagos no se pueden eliminar.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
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
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }
}
