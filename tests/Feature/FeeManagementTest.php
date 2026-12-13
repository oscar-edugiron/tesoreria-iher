<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\ChargeConcept;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeeManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DUPLICATE_MESSAGE = 'Ya existe una tarifa para este año, grado, carrera y concepto.';

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * Elementos activos listos para crear una tarifa.
     *
     * @return array{year: AcademicYear, grade: Grade, career: Career, concept: ChargeConcept}
     */
    private function catalogs(): array
    {
        return [
            'year' => AcademicYear::factory()->create(['year' => 2027]),
            'grade' => Grade::factory()->create(['name' => 'Primero']),
            'career' => Career::factory()->create(['name' => 'Bachillerato']),
            'concept' => ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']),
        ];
    }

    /**
     * @param  array{year: AcademicYear, grade: Grade, career: Career, concept: ChargeConcept}  $catalogs
     * @return array<string, mixed>
     */
    private function payload(array $catalogs, string $amount = '1250.00', bool $withCareer = true): array
    {
        return [
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $withCareer ? $catalogs['career']->id : '',
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => $amount,
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private function protectedRoutes(int $id): array
    {
        return [
            ['get', '/fees'],
            ['get', '/fees/create'],
            ['post', '/fees'],
            ['get', "/fees/{$id}/edit"],
            ['put', "/fees/{$id}"],
            ['patch', "/fees/{$id}/deactivate"],
            ['patch', "/fees/{$id}/activate"],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->protectedRoutes(1) as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }
    }

    public function test_users_without_permission_get_forbidden_on_every_route(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $fee = Fee::factory()->create(['amount' => '100.00']);

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            foreach ($this->protectedRoutes($fee->id) as [$method, $uri]) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }
        }

        $this->assertSame(1, Fee::count());
        $this->assertSame('100.00', $fee->fresh()->amount);
        $this->assertTrue($fee->fresh()->is_active);
    }

    public function test_inactive_account_cannot_create_or_edit(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $fee = Fee::factory()->create(['amount' => '100.00']);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post('/fees', $this->payload($catalogs))->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->put("/fees/{$fee->id}", ['amount' => '999.00'])->assertRedirect('/login');
        $this->assertGuest();

        $this->assertSame(1, Fee::count());
        $this->assertSame('100.00', $fee->fresh()->amount);
    }

    public function test_nonexistent_id_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/fees/999/edit')->assertNotFound();
        $this->actingAs($admin)->put('/fees/999', ['amount' => '10'])->assertNotFound();
        $this->actingAs($admin)->patch('/fees/999/deactivate')->assertNotFound();
        $this->actingAs($admin)->patch('/fees/999/activate')->assertNotFound();
    }

    public function test_dashboard_links_appear_only_with_the_permission(): void
    {
        $admin = $this->administrator();
        $cashier = User::factory()->create()->givePermissionTo('dashboard.view');

        $this->actingAs($admin)->get('/panel')->assertOk()
            ->assertSee('Conceptos de cobro')
            ->assertSee('Tarifas')
            ->assertSee(route('charge-concepts.index'), false)
            ->assertSee(route('fees.index'), false);

        $this->actingAs($cashier)->get('/panel')->assertOk()
            ->assertDontSee('Conceptos de cobro')
            ->assertDontSee('Tarifas')
            ->assertDontSee(route('charge-concepts.index'), false)
            ->assertDontSee(route('fees.index'), false);
    }

    public function test_there_is_no_delete_route(): void
    {
        $admin = $this->administrator();
        $fee = Fee::factory()->create();

        $this->actingAs($admin)->delete("/fees/{$fee->id}")->assertStatus(405);
        $this->assertSame(1, Fee::count());
    }

    public function test_index_shows_an_empty_message_and_navigation(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/fees')->assertOk()
            ->assertSee('Tarifas | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('No hay tarifas registradas.')
            ->assertSee(route('fees.create'), false)
            ->assertSee(route('dashboard'), false)
            ->assertSee('Volver al panel');
    }

    public function test_index_shows_every_column_with_the_formatted_amount(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        Fee::factory()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $catalogs['career']->id,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '1250.00',
        ]);
        Fee::factory()->inactive()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => null,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '1234567.50',
        ]);

        $this->actingAs($admin)->get('/fees')->assertOk()
            ->assertSee('2027')
            ->assertSee('Primero')
            ->assertSee('Bachillerato')
            ->assertSee('Sin carrera')
            ->assertSee('Mensualidad')
            ->assertSee('L 1,250.00')
            ->assertSee('L 1,234,567.50')
            ->assertSee('Inactivo')
            ->assertSee('Activo')
            ->assertSee('Reactivar')
            ->assertSee('Desactivar');
    }

    public function test_index_orders_by_year_descending_then_grade_career_and_concept(): void
    {
        $admin = $this->administrator();
        $y2026 = AcademicYear::factory()->create(['year' => 2026]);
        $y2027 = AcademicYear::factory()->create(['year' => 2027]);
        $second = Grade::factory()->create(['name' => 'Alfa segundo', 'sort_order' => 2]);
        $first = Grade::factory()->create(['name' => 'Zeta primero', 'sort_order' => 1]);
        $careerA = Career::factory()->create(['name' => 'Agropecuaria']);
        $careerB = Career::factory()->create(['name' => 'Informática']);
        $libros = ChargeConcept::factory()->books()->create(['name' => 'Libros']);
        $mensual = ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']);

        $make = fn (AcademicYear $y, Grade $g, ?Career $c, ChargeConcept $k, string $amount): Fee => Fee::factory()->create([
            'academic_year_id' => $y->id, 'grade_id' => $g->id, 'career_id' => $c?->id, 'charge_concept_id' => $k->id, 'amount' => $amount,
        ]);

        $make($y2026, $first, null, $mensual, '1.01');
        $make($y2027, $second, null, $mensual, '2.02');
        $make($y2027, $first, $careerB, $mensual, '3.03');
        $make($y2027, $first, $careerA, $mensual, '4.04');
        $make($y2027, $first, $careerA, $libros, '5.05');

        $this->actingAs($admin)->get('/fees')->assertOk()
            ->assertSeeInOrder(['L 5.05', 'L 4.04', 'L 3.03', 'L 2.02', 'L 1.01']);
    }

    public function test_index_filters_by_year_and_grade_and_keeps_them_in_the_selects(): void
    {
        $admin = $this->administrator();
        $y2026 = AcademicYear::factory()->create(['year' => 2026]);
        $y2027 = AcademicYear::factory()->create(['year' => 2027]);
        $g1 = Grade::factory()->create(['name' => 'Primero']);
        $g2 = Grade::factory()->create(['name' => 'Segundo']);
        $concept = ChargeConcept::factory()->monthly()->create();

        $make = fn (AcademicYear $y, Grade $g, string $amount): Fee => Fee::factory()->create([
            'academic_year_id' => $y->id, 'grade_id' => $g->id, 'career_id' => null, 'charge_concept_id' => $concept->id, 'amount' => $amount,
        ]);
        $make($y2026, $g1, '11.11');
        $make($y2027, $g1, '22.22');
        $make($y2027, $g2, '33.33');

        $this->actingAs($admin)->get("/fees?academic_year_id={$y2027->id}")->assertOk()
            ->assertDontSee('L 11.11')->assertSee('L 22.22')->assertSee('L 33.33');
        $this->actingAs($admin)->get("/fees?grade_id={$g1->id}")->assertOk()
            ->assertSee('L 11.11')->assertSee('L 22.22')->assertDontSee('L 33.33');
        $this->actingAs($admin)->get("/fees?academic_year_id={$y2027->id}&grade_id={$g2->id}")->assertOk()
            ->assertDontSee('L 11.11')->assertDontSee('L 22.22')->assertSee('L 33.33')
            ->assertSee("<option value=\"{$y2027->id}\" selected>", false)
            ->assertSee("<option value=\"{$g2->id}\" selected>", false);
        $this->actingAs($admin)->get('/fees?academic_year_id=&grade_id=')->assertOk()
            ->assertSee('L 11.11')->assertSee('L 22.22')->assertSee('L 33.33');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/fees')->get('/fees?academic_year_id=999')
            ->assertSessionHasErrors(['academic_year_id' => 'Seleccione un año académico válido.']);
        $this->actingAs($admin)->from('/fees')->get('/fees?grade_id=abc')
            ->assertSessionHasErrors(['grade_id' => 'Seleccione un grado válido.']);
        $this->actingAs($admin)->from('/fees')->get('/fees?grade_id[]=1')
            ->assertSessionHasErrors('grade_id');
    }

    public function test_pagination_has_twenty_per_page_and_keeps_the_filters(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $otherYear = AcademicYear::factory()->create(['year' => 2026]);
        $concept = ChargeConcept::factory()->other()->create();
        $grades = Grade::factory()->count(21)->create();

        foreach ($grades as $grade) {
            Fee::factory()->create(['academic_year_id' => $year->id, 'grade_id' => $grade->id, 'career_id' => null, 'charge_concept_id' => $concept->id]);
        }
        Fee::factory()->create(['academic_year_id' => $otherYear->id, 'grade_id' => $grades->first()->id, 'career_id' => null, 'charge_concept_id' => $concept->id]);

        $response = $this->actingAs($admin)->get("/fees?academic_year_id={$year->id}")->assertOk();
        $response->assertSee('Página 1 de 2')->assertSee('Siguiente');
        $this->assertSame(20, substr_count($response->getContent(), '<tr data-fee'));
        $response->assertSee("academic_year_id={$year->id}", false)->assertSee('page=2', false);

        $this->actingAs($admin)->get("/fees?academic_year_id={$year->id}&page=2")->assertOk()
            ->assertSee('Página 2 de 2')
            ->assertSee('Anterior');
    }

    public function test_index_does_not_run_a_query_per_row(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->other()->create();
        Fee::factory()->count(3)->create(['charge_concept_id' => $concept->id]);
        $this->actingAs($admin)->get('/fees')->assertOk();

        DB::enableQueryLog();
        $this->actingAs($admin)->get('/fees')->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        Fee::factory()->count(10)->create(['charge_concept_id' => $concept->id]);
        DB::flushQueryLog();
        $this->actingAs($admin)->get('/fees')->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_create_form_lists_only_active_items(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        AcademicYear::factory()->inactive()->create(['year' => 2031]);
        Grade::factory()->inactive()->create(['name' => 'Grado inactivo']);
        Career::factory()->inactive()->create(['name' => 'Carrera inactiva']);
        ChargeConcept::factory()->other()->inactive()->create(['name' => 'Concepto inactivo']);

        $this->actingAs($admin)->get('/fees/create')->assertOk()
            ->assertSee('Crear tarifa | Tesorería IHER')
            ->assertSee('name="academic_year_id"', false)
            ->assertSee('name="grade_id"', false)
            ->assertSee('name="career_id"', false)
            ->assertSee('name="charge_concept_id"', false)
            ->assertSee('name="amount"', false)
            ->assertSee('Sin carrera')
            ->assertSee('2027')
            ->assertSee('Primero')
            ->assertSee('Bachillerato')
            ->assertSee('Mensualidad')
            ->assertDontSee('2031')
            ->assertDontSee('Grado inactivo')
            ->assertDontSee('Carrera inactiva')
            ->assertDontSee('Concepto inactivo')
            ->assertDontSee('class="aviso"', false)
            ->assertSee('Cancelar');
    }

    public function test_create_form_warns_when_a_required_catalog_is_missing(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/fees/create')->assertOk()
            ->assertSee('class="aviso"', false)
            ->assertSee('No hay años académicos activos.')
            ->assertSee('No hay grados activos.')
            ->assertSee('No hay conceptos de cobro activos.')
            ->assertDontSee('name="amount"', false);

        AcademicYear::factory()->create();
        Grade::factory()->create();

        $this->actingAs($admin)->get('/fees/create')->assertOk()
            ->assertSee('class="aviso"', false)
            ->assertDontSee('No hay años académicos activos.')
            ->assertDontSee('No hay grados activos.')
            ->assertSee('No hay conceptos de cobro activos.');

        ChargeConcept::factory()->other()->inactive()->create();

        $this->actingAs($admin)->get('/fees/create')->assertSee('No hay conceptos de cobro activos.');
    }

    public function test_store_with_a_career(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();

        $this->actingAs($admin)->post('/fees', $this->payload($catalogs))
            ->assertRedirect(route('fees.index'))
            ->assertSessionHas('status', 'Tarifa creada correctamente.');

        $this->assertDatabaseHas('fees', [
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $catalogs['career']->id,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '1250.00',
            'is_active' => true,
        ]);
    }

    public function test_store_without_a_career(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();

        $this->actingAs($admin)->post('/fees', $this->payload($catalogs, '300', false))
            ->assertRedirect(route('fees.index'));

        $fee = Fee::sole();
        $this->assertNull($fee->career_id);
        $this->assertSame('300.00', $fee->amount);
    }

    public function test_amounts_are_accepted_and_stored_with_two_decimals(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $concepts = [
            '1250' => ChargeConcept::factory()->other()->create(),
            '1250.5' => ChargeConcept::factory()->other()->create(),
            '1250.50' => ChargeConcept::factory()->other()->create(),
            '0.01' => ChargeConcept::factory()->other()->create(),
            '99999999.99' => ChargeConcept::factory()->other()->create(),
        ];
        $expected = ['1250' => '1250.00', '1250.5' => '1250.50', '1250.50' => '1250.50', '0.01' => '0.01', '99999999.99' => '99999999.99'];

        foreach ($concepts as $sent => $concept) {
            $catalogs['concept'] = $concept;
            $this->actingAs($admin)->post('/fees', $this->payload($catalogs, (string) $sent))->assertSessionHasNoErrors();
            $this->assertSame($expected[$sent], Fee::where('charge_concept_id', $concept->id)->sole()->amount);
        }
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'vacío' => ['', 'El monto es obligatorio.'],
            'texto' => ['abc', 'El monto debe ser un número.'],
            'cero' => ['0', 'El monto debe ser mayor que cero.'],
            'cero decimal' => ['0.00', 'El monto debe ser mayor que cero.'],
            'negativo' => ['-5', 'El monto debe ser mayor que cero.'],
            'tres decimales' => ['1250.555', 'El monto debe tener como máximo 2 decimales.'],
            'milésima' => ['0.001', 'El monto debe tener como máximo 2 decimales.'],
            'sobre el máximo' => ['100000000', 'El monto no puede superar L 99,999,999.99.'],
            'apenas sobre el máximo' => ['100000000.00', 'El monto no puede superar L 99,999,999.99.'],
            'arreglo' => [['1'], 'El monto debe ser un número.'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_amount_is_validated_on_store(mixed $value, string $message): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();

        $this->actingAs($admin)->from('/fees/create')->post('/fees', ['amount' => $value] + $this->payload($catalogs))
            ->assertRedirect('/fees/create')
            ->assertSessionHasErrors(['amount' => $message]);

        $this->assertSame(0, Fee::count());
    }

    #[DataProvider('invalidAmounts')]
    public function test_amount_is_validated_on_update(mixed $value, string $message): void
    {
        $admin = $this->administrator();
        $fee = Fee::factory()->create(['amount' => '100.00']);

        $this->actingAs($admin)->put("/fees/{$fee->id}", ['amount' => $value])
            ->assertSessionHasErrors(['amount' => $message]);

        $this->assertSame('100.00', $fee->fresh()->amount);
    }

    public function test_missing_nonexistent_and_inactive_ids_are_rejected(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $inactiveYear = AcademicYear::factory()->inactive()->create();
        $inactiveGrade = Grade::factory()->inactive()->create();
        $inactiveCareer = Career::factory()->inactive()->create();
        $inactiveConcept = ChargeConcept::factory()->other()->inactive()->create();

        $cases = [
            ['academic_year_id', '', 'Seleccione el año académico.'],
            ['academic_year_id', '9999', 'Seleccione un año académico válido.'],
            ['academic_year_id', (string) $inactiveYear->id, 'Seleccione un año académico válido.'],
            ['academic_year_id', 'abc', 'Seleccione un año académico válido.'],
            ['grade_id', '', 'Seleccione el grado.'],
            ['grade_id', '9999', 'Seleccione un grado válido.'],
            ['grade_id', (string) $inactiveGrade->id, 'Seleccione un grado válido.'],
            ['career_id', '9999', 'Seleccione una carrera válida.'],
            ['career_id', (string) $inactiveCareer->id, 'Seleccione una carrera válida.'],
            ['charge_concept_id', '', 'Seleccione el concepto de cobro.'],
            ['charge_concept_id', '9999', 'Seleccione un concepto de cobro válido.'],
            ['charge_concept_id', (string) $inactiveConcept->id, 'Seleccione un concepto de cobro válido.'],
        ];

        foreach ($cases as [$field, $value, $message]) {
            $this->actingAs($admin)->post('/fees', [$field => $value] + $this->payload($catalogs))
                ->assertSessionHasErrors([$field => $message]);
        }

        $this->assertSame(0, Fee::count());
    }

    public function test_duplicate_combination_is_rejected_with_a_career(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $this->actingAs($admin)->post('/fees', $this->payload($catalogs))->assertSessionHasNoErrors();

        $this->actingAs($admin)->from('/fees/create')->post('/fees', $this->payload($catalogs, '999.00'))
            ->assertRedirect('/fees/create')
            ->assertSessionHasErrors(['charge_concept_id' => self::DUPLICATE_MESSAGE]);

        $this->assertSame(1, Fee::count());
        $this->assertSame('1250.00', Fee::sole()->amount);
    }

    public function test_duplicate_combination_is_rejected_without_a_career(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $this->actingAs($admin)->post('/fees', $this->payload($catalogs, '1250', false))->assertSessionHasNoErrors();

        $this->actingAs($admin)->from('/fees/create')->post('/fees', $this->payload($catalogs, '999', false))
            ->assertRedirect('/fees/create')
            ->assertSessionHasErrors(['charge_concept_id' => self::DUPLICATE_MESSAGE]);

        $this->assertSame(1, Fee::count());
    }

    public function test_same_combination_with_and_without_career_are_different_fees(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();

        $this->actingAs($admin)->post('/fees', $this->payload($catalogs, '1250', false))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/fees', $this->payload($catalogs, '1250', true))->assertSessionHasNoErrors();

        $this->assertSame(2, Fee::count());
    }

    public function test_an_inactive_fee_still_blocks_its_combination(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        Fee::factory()->inactive()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => null,
            'charge_concept_id' => $catalogs['concept']->id,
        ]);

        $this->actingAs($admin)->post('/fees', $this->payload($catalogs, '10', false))
            ->assertSessionHasErrors(['charge_concept_id' => self::DUPLICATE_MESSAGE]);
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();

        $this->actingAs($admin)->followingRedirects()->from('/fees/create')
            ->post('/fees', $this->payload($catalogs, '1250.555'))
            ->assertSee('value="1250.555"', false)
            ->assertSee("<option value=\"{$catalogs['year']->id}\" selected>", false)
            ->assertSee("<option value=\"{$catalogs['grade']->id}\" selected>", false)
            ->assertSee("<option value=\"{$catalogs['career']->id}\" selected>", false)
            ->assertSee("<option value=\"{$catalogs['concept']->id}\" selected>", false)
            ->assertSee('El monto debe tener como máximo 2 decimales.');
    }

    private function insertCompetingFee(int $yearId, int $gradeId, ?int $careerId, int $conceptId): void
    {
        DB::table('fees')->insert([
            'academic_year_id' => $yearId,
            'grade_id' => $gradeId,
            'career_id' => $careerId,
            'charge_concept_id' => $conceptId,
            'amount' => '1.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_store_race_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        Fee::creating(fn (Fee $fee) => $this->insertCompetingFee($fee->academic_year_id, $fee->grade_id, $fee->career_id, $fee->charge_concept_id));

        try {
            $this->actingAs($admin)->from('/fees/create')->post('/fees', $this->payload($catalogs))
                ->assertRedirect('/fees/create')
                ->assertSessionHasErrors(['charge_concept_id' => self::DUPLICATE_MESSAGE])
                ->assertSessionHasInput('amount', '1250.00');

            $this->actingAs($admin)->from('/fees/create')->post('/fees', $this->payload($catalogs, '5', false))
                ->assertSessionHasErrors(['charge_concept_id' => self::DUPLICATE_MESSAGE]);
        } finally {
            Fee::flushEventListeners();
        }

        $this->assertSame(2, Fee::count());
    }

    public function test_the_database_rejects_a_duplicate_without_a_career(): void
    {
        $catalogs = $this->catalogs();
        $this->insertCompetingFee($catalogs['year']->id, $catalogs['grade']->id, null, $catalogs['concept']->id);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertCompetingFee($catalogs['year']->id, $catalogs['grade']->id, null, $catalogs['concept']->id);
    }

    public function test_the_database_rejects_a_duplicate_with_a_career(): void
    {
        $catalogs = $this->catalogs();
        $this->insertCompetingFee($catalogs['year']->id, $catalogs['grade']->id, $catalogs['career']->id, $catalogs['concept']->id);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertCompetingFee($catalogs['year']->id, $catalogs['grade']->id, $catalogs['career']->id, $catalogs['concept']->id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonPositiveAmounts(): array
    {
        return ['cero' => ['0.00'], 'negativo' => ['-1.00']];
    }

    #[DataProvider('nonPositiveAmounts')]
    public function test_the_database_rejects_an_amount_of_zero_or_less(string $amount): void
    {
        $catalogs = $this->catalogs();

        $this->expectException(QueryException::class);

        DB::table('fees')->insert([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => null,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_edit_form_shows_the_combination_as_text_and_only_the_amount_as_a_field(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $fee = Fee::factory()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => null,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '1250.50',
        ]);

        $this->actingAs($admin)->get("/fees/{$fee->id}/edit")->assertOk()
            ->assertSee('Editar tarifa | Tesorería IHER')
            ->assertSee('2027')
            ->assertSee('Primero')
            ->assertSee('Sin carrera')
            ->assertSee('Mensualidad')
            ->assertSee('name="amount"', false)
            ->assertSee('value="1250.50"', false)
            ->assertDontSee('name="academic_year_id"', false)
            ->assertDontSee('name="grade_id"', false)
            ->assertDontSee('name="career_id"', false)
            ->assertDontSee('name="charge_concept_id"', false);
    }

    public function test_update_changes_only_the_amount_and_ignores_submitted_ids(): void
    {
        $admin = $this->administrator();
        $catalogs = $this->catalogs();
        $fee = Fee::factory()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $catalogs['career']->id,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '100.00',
        ]);
        $otherYear = AcademicYear::factory()->create();
        $otherGrade = Grade::factory()->create();
        $otherConcept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->put("/fees/{$fee->id}", [
            'amount' => '1300.5',
            'academic_year_id' => $otherYear->id,
            'grade_id' => $otherGrade->id,
            'career_id' => '',
            'charge_concept_id' => $otherConcept->id,
            'is_active' => '0',
        ])
            ->assertRedirect(route('fees.index'))
            ->assertSessionHas('status', 'Tarifa actualizada correctamente.');

        $fresh = $fee->fresh();
        $this->assertSame('1300.50', $fresh->amount);
        $this->assertSame($catalogs['year']->id, $fresh->academic_year_id);
        $this->assertSame($catalogs['grade']->id, $fresh->grade_id);
        $this->assertSame($catalogs['career']->id, $fresh->career_id);
        $this->assertSame($catalogs['concept']->id, $fresh->charge_concept_id);
        $this->assertTrue($fresh->is_active);
    }

    public function test_deactivate_and_activate(): void
    {
        $admin = $this->administrator();
        $fee = Fee::factory()->create();

        $this->actingAs($admin)->patch("/fees/{$fee->id}/deactivate")
            ->assertRedirect(route('fees.index'))
            ->assertSessionHas('status', 'Tarifa desactivada correctamente.');
        $this->assertFalse($fee->fresh()->is_active);

        $this->actingAs($admin)->patch("/fees/{$fee->id}/activate")
            ->assertRedirect(route('fees.index'))
            ->assertSessionHas('status', 'Tarifa reactivada correctamente.');
        $this->assertTrue($fee->fresh()->is_active);
    }

    public function test_active_scope_returns_only_active_fees(): void
    {
        $active = Fee::factory()->create();
        Fee::factory()->inactive()->create();

        $this->assertSame([$active->id], Fee::active()->pluck('id')->all());
    }

    public function test_model_relations_and_formatted_amount(): void
    {
        $catalogs = $this->catalogs();
        $fee = Fee::factory()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $catalogs['career']->id,
            'charge_concept_id' => $catalogs['concept']->id,
            'amount' => '1250',
        ]);

        $this->assertTrue($fee->academicYear->is($catalogs['year']));
        $this->assertTrue($fee->grade->is($catalogs['grade']));
        $this->assertTrue($fee->career->is($catalogs['career']));
        $this->assertTrue($fee->chargeConcept->is($catalogs['concept']));
        $this->assertSame('1250.00', $fee->fresh()->amount);
        $this->assertSame('L 1,250.00', $fee->fresh()->formatted_amount);
    }

    public function test_a_year_grade_career_or_concept_with_fees_cannot_be_deleted(): void
    {
        $catalogs = $this->catalogs();
        Fee::factory()->create([
            'academic_year_id' => $catalogs['year']->id,
            'grade_id' => $catalogs['grade']->id,
            'career_id' => $catalogs['career']->id,
            'charge_concept_id' => $catalogs['concept']->id,
        ]);

        foreach (['year', 'grade', 'career', 'concept'] as $key) {
            try {
                $catalogs[$key]->delete();
                $this->fail("No debería poder borrarse: {$key}.");
            } catch (QueryException) {
                $this->assertTrue($catalogs[$key]->exists);
            }
        }

        $this->assertSame(1, Fee::count());
        $this->assertSame(1, AcademicYear::count());
    }
}
