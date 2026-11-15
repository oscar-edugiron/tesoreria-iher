<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Receipt;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class AccountVoidLinkTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_the_void_link_only_appears_on_charges_without_active_payments(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $unpaid = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
        $partlyPaid = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
        $paid = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
        $afterVoidedReceipt = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
        Receipt::factory()->paying([[$partlyPaid, '40.00'], [$paid, '100.00']])->create();
        Receipt::factory()->voided()->paying([[$afterVoidedReceipt, '100.00']])->create();

        $content = $this->actingAs($admin)->get(route('students.account', $student))->assertOk()->getContent();

        $this->assertStringContainsString(route('charges.void.form', $unpaid), $content);
        $this->assertStringContainsString(route('charges.void.form', $afterVoidedReceipt), $content);
        $this->assertStringNotContainsString(route('charges.void.form', $partlyPaid), $content);
        $this->assertStringNotContainsString(route('charges.void.form', $paid), $content);
    }
}
