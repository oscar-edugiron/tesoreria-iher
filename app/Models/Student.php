<?php

namespace App\Models;

use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['dni', 'first_names', 'last_names', 'birth_date', 'phone', 'address'])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return HasMany<Receipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /**
     * @return HasMany<DocumentRequest, $this>
     */
    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /**
     * Keep only the digits of a written DNI (for example "0601-1990-01234").
     */
    public static function normalizeDni(string $dni): string
    {
        return preg_replace('/\D/', '', $dni) ?? '';
    }

    /**
     * The DNI with hyphens (0601-1990-01234), or null when there is none.
     */
    protected function formattedDni(): Attribute
    {
        return Attribute::get(function (): ?string {
            $dni = $this->attributes['dni'] ?? null;

            if ($dni === null || strlen($dni) !== 13) {
                return $dni;
            }

            return substr($dni, 0, 4).'-'.substr($dni, 4, 4).'-'.substr($dni, 8);
        });
    }
}
