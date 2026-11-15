<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /**
     * @return array<string, array{string|int|float|null, string}>
     */
    public static function amounts(): array
    {
        return [
            'cero entero' => [0, 'L 0.00'],
            'cero cadena' => ['0', 'L 0.00'],
            'cero decimal' => ['0.00', 'L 0.00'],
            'nulo' => [null, 'L 0.00'],
            'centavos' => ['0.05', 'L 0.05'],
            'un decimal' => ['1250.5', 'L 1,250.50'],
            'sin decimales' => ['1250', 'L 1,250.00'],
            'dos decimales' => ['1250.00', 'L 1,250.00'],
            'miles' => ['999.99', 'L 999.99'],
            'millones' => ['1234567.89', 'L 1,234,567.89'],
            'máximo' => ['99999999.99', 'L 99,999,999.99'],
            'entero' => [3500, 'L 3,500.00'],
            'flotante' => [1250.5, 'L 1,250.50'],
            'redondeo' => ['10.005', 'L 10.01'],
            'negativo' => ['-1250.5', 'L -1,250.50'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_it_formats_amounts_as_lempiras(string|int|float|null $amount, string $expected): void
    {
        $this->assertSame($expected, Money::format($amount));
    }
}
