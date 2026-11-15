<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Receipt;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class RouteParameterConstraintTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function malformedUrls(): array
    {
        return [
            'receipt with letters' => ['/receipts/1abc'],
            'receipt void form with letters' => ['/receipts/1abc/void'],
            'student with letters' => ['/students/1abc'],
            'student account overflowing id' => ['/students/99999999999999999999/account'],
            'charge void overflowing id' => ['/charges/99999999999999999999/void'],
            'enrollment with letters' => ['/enrollments/2x/edit'],
            'fee with letters' => ['/fees/3y/edit'],
            'charge concept with letters' => ['/charge-concepts/4z/edit'],
            'academic year with letters' => ['/academic-years/5w/edit'],
            'user with letters' => ['/users/6v/edit'],
            'negative id' => ['/receipts/-1'],
        ];
    }

    #[DataProvider('malformedUrls')]
    public function test_malformed_ids_give_404(string $url): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get($url)->assertNotFound();
    }

    public function test_an_existing_id_followed_by_letters_is_not_resolved_by_mysql_casting(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $receipt = Receipt::factory()->create();
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->get("/students/{$student->id}")->assertOk();
        $this->actingAs($admin)->get("/students/{$student->id}abc")->assertNotFound();
        $this->actingAs($admin)->get("/students/{$student->id}abc/account")->assertNotFound();
        $this->actingAs($admin)->get("/receipts/{$receipt->id}abc")->assertNotFound();
        $this->actingAs($admin)->get("/receipts/{$receipt->id}.5")->assertNotFound();
        $this->actingAs($admin)->get("/charges/{$charge->id}abc/void")->assertNotFound();
        $this->actingAs($admin)->get("/enrollments/{$student->id}abc/edit")->assertNotFound();
        $this->actingAs($admin)->get("/users/{$admin->id}abc/edit")->assertNotFound();
        $this->actingAs($admin)->get("/users/{$admin->id}/edit")->assertOk();
    }

    public function test_valid_ids_still_resolve(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $receipt = Receipt::factory()->create();

        $this->actingAs($admin)->get("/students/{$student->id}")->assertOk();
        $this->actingAs($admin)->get("/receipts/{$receipt->id}")->assertOk();
        $this->actingAs($admin)->get('/receipts/999999')->assertNotFound();
    }
}
