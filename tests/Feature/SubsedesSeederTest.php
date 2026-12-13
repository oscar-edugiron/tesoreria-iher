<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SubsedesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class SubsedesSeederTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * La lista institucional sin el «Cuatro Esquinas» repetido.
     *
     * @var list<string>
     */
    private const OFFICIAL = [
        'Aguacate de Linaca', 'Agua Fría', 'San Ramón', 'El Triunfo', 'Las Lajas', 'El Peñon',
        'Matapalos', 'Concepción de María', 'Altamira', 'San Juan', 'San Benito Viejo', 'Orocuina',
        'Cuatro Esquinas', 'Trapiche', 'La Joya', 'El Cedrito', 'El Tejar',
    ];

    public function test_it_registers_the_seventeen_official_subsedes_active_and_without_invented_data(): void
    {
        $this->seed(SubsedesSeeder::class);

        $this->assertSame(17, Subsede::count());
        $this->assertEqualsCanonicalizing(self::OFFICIAL, Subsede::pluck('name')->all());
        $this->assertSame(17, Subsede::where('is_active', true)->whereNull('municipality')->whereNull('treasurer_name')->whereNull('phone')->count());
        $this->assertSame(1, Subsede::where('name', 'Cuatro Esquinas')->count());
    }

    public function test_running_it_twice_does_not_duplicate(): void
    {
        $this->seed(SubsedesSeeder::class);
        $this->seed(SubsedesSeeder::class);

        $this->assertSame(17, Subsede::count());
    }

    public function test_names_keep_their_accents_and_characters(): void
    {
        $this->seed(SubsedesSeeder::class);

        foreach (['Agua Fría', 'San Ramón', 'El Peñon', 'Concepción de María'] as $name) {
            $this->assertSame($name, DB::table('subsedes')->whereRaw('BINARY name = ?', [$name])->value('name'));
        }
    }

    public function test_existing_subsedes_and_their_deliveries_stay_untouched(): void
    {
        $triunfo = Subsede::factory()->create(['name' => 'El Triunfo', 'municipality' => 'El Triunfo', 'treasurer_name' => 'Ana Pérez', 'phone' => '9999-0000', 'is_active' => false]);
        $other = Subsede::factory()->create(['name' => 'Marcovia', 'municipality' => 'Marcovia']);
        $lowercase = Subsede::factory()->create(['name' => 'la joya']);
        SubsedeContribution::factory()->create(['subsede_id' => $triunfo->id]);
        $rows = fn (): array => DB::table('subsedes')->whereIn('id', [$triunfo->id, $other->id, $lowercase->id])->orderBy('id')->get()->all();
        $before = $rows();
        $contributions = DB::table('subsede_contributions')->get()->all();

        $this->seed(SubsedesSeeder::class);

        $this->assertEquals($before, $rows());
        $this->assertEquals($contributions, DB::table('subsede_contributions')->get()->all());
        $this->assertSame(1, Subsede::where('name', 'El Triunfo')->count());
        $this->assertSame(1, Subsede::where('name', 'La Joya')->count());
        $this->assertSame(17 + 1, Subsede::count());
    }

    public function test_it_does_not_touch_enrollments_charges_or_payments(): void
    {
        $scenario = $this->billingScenario();
        Payment::factory()->create();
        $tables = ['students', 'enrollments', 'charges', 'payments', 'receipts', 'fees'];
        $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])->all();
        $before = $snapshot();

        $this->seed(SubsedesSeeder::class);

        $this->assertEquals($before, $snapshot());
        $this->assertInstanceOf(Enrollment::class, $scenario['enrollment']);
    }

    public function test_the_database_seeder_loads_them_with_the_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(17, Subsede::count());
        $this->assertTrue(DB::table('roles')->where('name', 'Administrador')->exists());
    }

    public function test_the_delivery_form_and_filter_list_the_seeded_subsedes_from_the_database(): void
    {
        $this->seed(SubsedesSeeder::class);
        Subsede::where('name', 'Trapiche')->update(['is_active' => false]);
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('subsede-contributions.create'))->assertOk()
            ->assertSee('Concepción de María')
            ->assertSee('Aguacate de Linaca')
            ->assertDontSee('Trapiche');

        $this->actingAs($admin)->get(route('subsede-contributions.index'))->assertOk()
            ->assertSee('Concepción de María')
            ->assertSee('Trapiche');
    }

    public function test_the_seeded_subsedes_keep_the_spatie_permissions(): void
    {
        $this->seed(SubsedesSeeder::class);

        $this->actingAs($this->userWith(['dashboard.view']))->get(route('subsede-contributions.create'))->assertForbidden();
        $this->actingAs($this->userWith(['dashboard.view']))->get(route('subsedes.index'))->assertForbidden();
        $this->actingAs($this->userWith(['subsede-contributions.view', 'subsede-contributions.create']))->get(route('subsede-contributions.create'))->assertOk()->assertSee('El Tejar');
    }
}
