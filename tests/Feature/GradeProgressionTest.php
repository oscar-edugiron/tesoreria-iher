<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class GradeProgressionTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_a_grade_cannot_have_a_next_grade_and_be_final_at_the_same_time_in_the_database(): void
    {
        $next = Grade::factory()->create();
        $grade = Grade::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('grades')->where('id', $grade->id)->update(['next_grade_id' => $next->id, 'is_final' => true]);
    }

    public function test_a_grade_can_have_only_a_next_grade_or_only_the_final_flag(): void
    {
        $next = Grade::factory()->create();
        $withNext = Grade::factory()->create(['next_grade_id' => $next->id]);
        $final = Grade::factory()->create(['is_final' => true]);
        $withoutRule = Grade::factory()->create();

        $this->assertSame($next->id, $withNext->fresh()->next_grade_id);
        $this->assertFalse($withNext->fresh()->is_final);
        $this->assertTrue($final->fresh()->is_final);
        $this->assertNull($final->fresh()->next_grade_id);
        $this->assertFalse($withoutRule->fresh()->is_final);
        $this->assertNull($withoutRule->fresh()->next_grade_id);
        $this->assertTrue($withNext->nextGrade->is($next));
    }

    public function test_the_next_grade_must_exist_in_the_database(): void
    {
        $grade = Grade::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('grades')->where('id', $grade->id)->update(['next_grade_id' => 999999]);
    }

    public function test_the_admin_configures_the_next_grade_when_creating_a_grade(): void
    {
        $admin = $this->administrator();
        $next = Grade::factory()->create(['name' => 'Segundo']);

        $this->actingAs($admin)->post('/catalogs/grades', [
            'name' => 'Primero',
            'sort_order' => 1,
            'next_grade_id' => $next->id,
        ])->assertRedirect(route('catalogs.index', 'grades'));

        $created = Grade::query()->where('name', 'Primero')->firstOrFail();
        $this->assertSame($next->id, $created->next_grade_id);
        $this->assertFalse($created->is_final);
    }

    public function test_the_admin_marks_a_grade_as_final(): void
    {
        $admin = $this->administrator();
        $grade = Grade::factory()->create(['name' => 'Tercero']);

        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", [
            'name' => 'Tercero',
            'sort_order' => 3,
            'next_grade_id' => '',
            'is_final' => '1',
        ])->assertRedirect(route('catalogs.index', 'grades'));

        $this->assertTrue($grade->fresh()->is_final);
        $this->assertNull($grade->fresh()->next_grade_id);
    }

    public function test_update_can_clear_the_progression_rule(): void
    {
        $admin = $this->administrator();
        $next = Grade::factory()->create();
        $grade = Grade::factory()->create(['next_grade_id' => $next->id]);

        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", [
            'name' => $grade->name,
            'sort_order' => 0,
            'next_grade_id' => '',
        ])->assertRedirect(route('catalogs.index', 'grades'));

        $this->assertNull($grade->fresh()->next_grade_id);
        $this->assertFalse($grade->fresh()->is_final);
    }

    public function test_a_grade_cannot_point_to_itself(): void
    {
        $admin = $this->administrator();
        $grade = Grade::factory()->create();

        $this->actingAs($admin)->from("/catalogs/grades/{$grade->id}/edit")->put("/catalogs/grades/{$grade->id}", [
            'name' => $grade->name,
            'sort_order' => 0,
            'next_grade_id' => $grade->id,
        ])->assertRedirect("/catalogs/grades/{$grade->id}/edit")->assertSessionHasErrors('next_grade_id');

        $this->assertNull($grade->fresh()->next_grade_id);
    }

    public function test_a_grade_cannot_have_a_next_grade_and_be_final(): void
    {
        $admin = $this->administrator();
        $next = Grade::factory()->create();
        $grade = Grade::factory()->create();

        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", [
            'name' => $grade->name,
            'sort_order' => 0,
            'next_grade_id' => $next->id,
            'is_final' => '1',
        ])->assertSessionHasErrors('is_final');

        $this->actingAs($admin)->post('/catalogs/grades', [
            'name' => 'Nuevo',
            'sort_order' => 0,
            'next_grade_id' => $next->id,
            'is_final' => '1',
        ])->assertSessionHasErrors('is_final');

        $this->assertFalse($grade->fresh()->is_final);
        $this->assertDatabaseMissing('grades', ['name' => 'Nuevo']);
    }

    public function test_the_next_grade_must_exist(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/grades', [
            'name' => 'Primero',
            'sort_order' => 0,
            'next_grade_id' => 999999,
        ])->assertSessionHasErrors('next_grade_id');

        $this->actingAs($admin)->post('/catalogs/grades', [
            'name' => 'Primero',
            'sort_order' => 0,
            'next_grade_id' => 'abc',
        ])->assertSessionHasErrors('next_grade_id');

        $this->assertDatabaseMissing('grades', ['name' => 'Primero']);
    }

    public function test_the_forms_offer_the_other_active_grades_and_keep_an_inactive_current_next_grade(): void
    {
        $admin = $this->administrator();
        $other = Grade::factory()->create(['name' => 'Grado Activo']);
        $inactive = Grade::factory()->inactive()->create(['name' => 'Grado Inactivo']);
        $unrelatedInactive = Grade::factory()->inactive()->create(['name' => 'Grado Ajeno Inactivo']);
        $grade = Grade::factory()->create(['name' => 'Grado Editado', 'next_grade_id' => $inactive->id]);

        $this->actingAs($admin)->get('/catalogs/grades/create')->assertOk()
            ->assertSee('name="next_grade_id"', false)
            ->assertSee('name="is_final"', false)
            ->assertSee('Grado siguiente')
            ->assertSee('Es el último grado (egresa)')
            ->assertSee('Grado Activo')
            ->assertDontSee('Grado Inactivo');

        $this->actingAs($admin)->get("/catalogs/grades/{$grade->id}/edit")->assertOk()
            ->assertSee('Grado Activo')
            ->assertSee('Grado Inactivo')
            ->assertDontSee('Grado Ajeno Inactivo')
            ->assertDontSee('<option value="'.$grade->id.'"', false)
            ->assertSee('Ninguno');

        $this->assertNotNull($other);
        $this->assertNotNull($unrelatedInactive);
    }

    public function test_the_edit_form_shows_the_current_rule(): void
    {
        $admin = $this->administrator();
        $next = Grade::factory()->create();
        $withNext = Grade::factory()->create(['next_grade_id' => $next->id]);
        $final = Grade::factory()->create(['is_final' => true]);

        $this->actingAs($admin)->get("/catalogs/grades/{$withNext->id}/edit")
            ->assertSee('<option value="'.$next->id.'" selected', false);

        $this->actingAs($admin)->get("/catalogs/grades/{$final->id}/edit")
            ->assertSee('name="is_final" value="1" checked', false);
    }

    public function test_the_grades_list_shows_what_happens_when_the_student_passes(): void
    {
        $admin = $this->administrator();
        $segundo = Grade::factory()->create(['name' => 'Segundo Grado', 'sort_order' => 2, 'is_final' => true]);
        Grade::factory()->create(['name' => 'Primer Grado', 'sort_order' => 1, 'next_grade_id' => $segundo->id]);
        Grade::factory()->create(['name' => 'Grado Suelto', 'sort_order' => 3]);

        $html = $this->actingAs($admin)->get('/catalogs/grades')->assertOk()
            ->assertSee('Al aprobar')
            ->assertSee('Egresa')
            ->assertSee('Sin regla')
            ->getContent();

        $this->assertMatchesRegularExpression('/Primer Grado.*?Segundo Grado.*?Segundo Grado.*?Egresa.*?Grado Suelto.*?Sin regla/s', $html);
    }

    public function test_the_other_catalogs_do_not_show_or_save_the_progression_fields(): void
    {
        $admin = $this->administrator();

        foreach (['careers' => Career::class, 'shifts' => Shift::class, 'sections' => Section::class] as $catalog => $model) {
            $item = $model::factory()->create();

            $this->actingAs($admin)->get("/catalogs/{$catalog}/create")->assertOk()
                ->assertDontSee('next_grade_id', false)
                ->assertDontSee('is_final', false)
                ->assertDontSee('Al aprobar');
            $this->actingAs($admin)->get("/catalogs/{$catalog}/{$item->id}/edit")->assertOk()
                ->assertDontSee('next_grade_id', false);
            $this->actingAs($admin)->get("/catalogs/{$catalog}")->assertOk()
                ->assertDontSee('Al aprobar');

            $this->actingAs($admin)->post("/catalogs/{$catalog}", ['name' => 'Nuevo '.$catalog, 'next_grade_id' => 1, 'is_final' => '1'])
                ->assertRedirect(route('catalogs.index', $catalog));
            $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", ['name' => 'Editado '.$catalog])
                ->assertRedirect(route('catalogs.index', $catalog));
            $this->assertSame('Editado '.$catalog, $item->fresh()->name);
        }
    }
}
