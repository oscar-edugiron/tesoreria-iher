<?php

namespace Database\Seeders;

use App\Models\Subsede;
use Illuminate\Database\Seeder;

/**
 * Subsedes oficiales entregadas por la encargada de tesorería (especificación
 * 11, «Subsedes institucionales precargadas»). Solo crea las que faltan, con
 * el nombre y activas: nunca modifica, desactiva ni elimina una existente.
 */
class SubsedesSeeder extends Seeder
{
    /**
     * Nombres tal como los entregó la institución. «Cuatro Esquinas» venía dos
     * veces y se registra una sola hasta confirmarlo (pendiente S5).
     *
     * @var list<string>
     */
    public const NAMES = [
        'Aguacate de Linaca',
        'Agua Fría',
        'San Ramón',
        'El Triunfo',
        'Las Lajas',
        'El Peñon',
        'Matapalos',
        'Concepción de María',
        'Altamira',
        'San Juan',
        'San Benito Viejo',
        'Orocuina',
        'Cuatro Esquinas',
        'Trapiche',
        'La Joya',
        'El Cedrito',
        'El Tejar',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::NAMES as $name) {
            Subsede::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
