<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserInitialsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'two words' => ['Oskar Giron', 'OG'],
            'more than two words use only the first two' => ['María Fernanda López Cruz', 'MF'],
            'single word' => ['Administrador', 'A'],
            'lowercase is uppercased' => ['ana pérez', 'AP'],
            'accented initial' => ['Álvaro Núñez', 'ÁN'],
            'eñe initial' => ['ñandú ñoño', 'ÑÑ'],
            'extra spaces around and between words' => ['  Luis    Mejía  ', 'LM'],
            'tabs and new lines count as spaces' => ["Luis\t\nMejía", 'LM'],
            'empty name' => ['', ''],
            'only spaces' => ['   ', ''],
        ];
    }

    #[DataProvider('names')]
    public function test_initials_are_the_first_letters_of_the_first_two_words(string $name, string $expected): void
    {
        $this->assertSame($expected, (new User(['name' => $name]))->initials);
    }
}
