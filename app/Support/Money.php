<?php

namespace App\Support;

use InvalidArgumentException;

class Money
{
    /**
     * Da formato de lempiras: «L 1,250.00». Opera sobre la cadena decimal con
     * bcmath, sin pasar por coma flotante (los flotantes se convierten a texto
     * con dos decimales antes de formatear).
     */
    public static function format(string|int|float|null $amount): string
    {
        $text = match (true) {
            $amount === null => '0',
            is_float($amount) => sprintf('%.2F', $amount),
            default => trim((string) $amount),
        };

        if (preg_match('/^-?\d+(\.\d+)?$/', $text) !== 1) {
            throw new InvalidArgumentException('El monto no es un número decimal válido.');
        }

        $isNegative = str_starts_with($text, '-');
        $rounded = bcadd(ltrim($text, '-'), '0.005', 2);
        [$integer, $decimals] = explode('.', $rounded);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer);

        return 'L '.($isNegative && bccomp($rounded, '0', 2) !== 0 ? '-' : '').$grouped.'.'.$decimals;
    }

    /**
     * Igual que {@see format()} pero sin el símbolo: «1,250.00». Para tablas
     * compactas con la moneda indicada aparte.
     */
    public static function formatPlain(string|int|float|null $amount): string
    {
        return substr(self::format($amount), 2);
    }
}
