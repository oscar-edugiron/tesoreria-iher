<?php

namespace Tests\Feature;

use App\Enums\DocumentRequestStatus;
use App\Enums\PaymentMethod;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\DocumentRequestRegistrar;
use App\Services\FinancialReports;
use App\Services\PaymentRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class DocumentRequestTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private function certificate(string $price = '150.00', string $name = 'Certificado de estudios'): ChargeConcept
    {
        return ChargeConcept::factory()->forDocumentRequest($price)->create(['name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(ChargeConcept $concept, array $extra = []): array
    {
        return $extra + [
            'charge_concept_id' => $concept->id,
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function newPerson(array $extra = []): array
    {
        return $extra + ['first_names' => 'Juan Carlos', 'last_names' => 'Mejía Rápalo'];
    }

    private function nothingWasCreated(): void
    {
        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame(0, Charge::query()->count());
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, DocumentRequest::query()->count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    /**
     * @return array<int, mixed>
     */
    private function moneySnapshot(): array
    {
        return [
            Charge::query()->orderBy('id')->get(['id', 'amount', 'voided_at'])->toArray(),
            Payment::query()->orderBy('id')->get(['id', 'charge_id', 'receipt_id', 'amount'])->toArray(),
            Receipt::query()->orderBy('id')->get(['id', 'total', 'status', 'voided_at'])->toArray(),
        ];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('document-requests.index'))->assertRedirect('/login');
        $this->get(route('document-requests.create'))->assertRedirect('/login');
        $this->post(route('document-requests.store'), [])->assertRedirect('/login');
    }

    public function test_every_action_is_forbidden_without_its_permission_also_for_director_and_cashier(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $concept = $this->certificate();
        $request = DocumentRequest::factory()->create();
        $users = [
            User::factory()->create()->assignRole('Directora'),
            User::factory()->create()->assignRole('Cajero'),
            $this->userWith(['receipts.view', 'students.view', 'sales.create']),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('document-requests.index'))->assertForbidden();
            $this->actingAs($user)->get(route('document-requests.create'))->assertForbidden();
            $this->actingAs($user)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()))->assertForbidden();
            $this->actingAs($user)->get(route('document-requests.show', $request))->assertForbidden();
            $this->actingAs($user)->patch(route('document-requests.verify', $request))->assertForbidden();
            $this->actingAs($user)->patch(route('document-requests.reject', $request), ['rejection_reason' => 'x'])->assertForbidden();
            $this->actingAs($user)->patch(route('document-requests.deliver', $request))->assertForbidden();
        }

        $this->assertSame(0, Student::query()->where('first_names', 'Juan Carlos')->count());
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->fresh()->status);
    }

    public function test_each_permission_opens_only_its_own_actions(): void
    {
        $request = DocumentRequest::factory()->create();
        $viewer = $this->userWith(['document-requests.view']);
        $creator = $this->userWith(['document-requests.create']);
        $verifier = $this->userWith(['document-requests.verify']);

        $this->actingAs($viewer)->get(route('document-requests.index'))->assertOk();
        $this->actingAs($viewer)->get(route('document-requests.show', $request))->assertOk();
        $this->actingAs($viewer)->get(route('document-requests.create'))->assertForbidden();
        $this->actingAs($viewer)->patch(route('document-requests.verify', $request))->assertForbidden();

        $this->actingAs($creator)->get(route('document-requests.create'))->assertOk();
        $this->actingAs($creator)->get(route('document-requests.index'))->assertForbidden();

        $this->actingAs($verifier)->patch(route('document-requests.verify', $request))->assertRedirect();
        $this->actingAs($verifier)->get(route('document-requests.index'))->assertForbidden();
    }

    public function test_only_the_administrator_role_receives_the_document_request_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['document-requests.view', 'document-requests.create', 'document-requests.verify'] as $permission) {
            $this->assertTrue(User::factory()->create()->assignRole('Administrador')->can($permission));
            $this->assertFalse(User::factory()->create()->assignRole('Directora')->can($permission));
            $this->assertFalse(User::factory()->create()->assignRole('Cajero')->can($permission));
        }
    }

    public function test_a_request_for_a_person_without_a_record_creates_the_person_charge_receipt_and_pending_request(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate('150.00');

        $response = $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson([
            'dni' => '0601-1985-01234',
            'phone' => '9999-0000',
            'declared_year' => '2003',
            'declared_grade' => '  Tercer curso ',
            'declared_career' => 'Bachillerato en Ciencias',
            'notes' => 'Para trámite en el extranjero',
            'payer_name' => 'María Rápalo',
            'payer_dni' => '0601-1960-00111',
            'payment_reference' => 'REF-9',
        ])));

        $documentRequest = DocumentRequest::query()->firstOrFail();
        $response->assertRedirect(route('document-requests.show', $documentRequest));

        $person = Student::query()->firstOrFail();
        $this->assertSame('Juan Carlos', $person->first_names);
        $this->assertSame('Mejía Rápalo', $person->last_names);
        $this->assertSame('0601198501234', $person->dni);
        $this->assertSame('9999-0000', $person->phone);
        $this->assertSame(0, Enrollment::query()->count());

        $charge = Charge::query()->firstOrFail();
        $this->assertSame($person->id, $charge->student_id);
        $this->assertNull($charge->enrollment_id);
        $this->assertSame(1, $charge->quantity);
        $this->assertSame('150.00', $charge->unit_price);
        $this->assertSame('150.00', $charge->amount);
        $this->assertSame($concept->id, $charge->charge_concept_id);
        $this->assertSame('0.00', $charge->pendingTotal());

        $receipt = Receipt::query()->firstOrFail();
        $this->assertSame($person->id, $receipt->student_id);
        $this->assertSame('Juan Carlos Mejía Rápalo', $receipt->student_name);
        $this->assertSame('0601198501234', $receipt->student_dni);
        $this->assertSame('María Rápalo', $receipt->payer_name);
        $this->assertSame('150.00', $receipt->total);
        $this->assertSame(1, $receipt->number);
        $this->assertSame('REF-9', $receipt->payment_reference);
        $this->assertSame($admin->id, $receipt->received_by);
        $this->assertSame(1, Payment::query()->count());

        $this->assertSame($person->id, $documentRequest->student_id);
        $this->assertSame($charge->id, $documentRequest->charge_id);
        $this->assertSame($receipt->id, $documentRequest->receipt_id);
        $this->assertSame($concept->id, $documentRequest->charge_concept_id);
        $this->assertSame(DocumentRequestStatus::PendingVerification, $documentRequest->status);
        $this->assertSame(2003, $documentRequest->declared_year);
        $this->assertSame('Tercer curso', $documentRequest->declared_grade);
        $this->assertSame('Bachillerato en Ciencias', $documentRequest->declared_career);
        $this->assertSame('Para trámite en el extranjero', $documentRequest->notes);
        $this->assertSame('María Rápalo', $documentRequest->payer_name);
        $this->assertSame('0601196000111', $documentRequest->payer_dni);
        $this->assertSame($admin->id, $documentRequest->created_by);
        $this->assertNull($documentRequest->verified_at);

        $this->actingAs($admin)->get(route('document-requests.show', $documentRequest))
            ->assertOk()
            ->assertSee('Certificado de estudios')
            ->assertSee('declarado, sin verificar')
            ->assertSee('Bachillerato en Ciencias')
            ->assertSee('Pendiente de verificación')
            ->assertSee(route('receipts.show', $receipt), false);

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()->assertSee('Pagado por')->assertSee('María Rápalo');
    }

    public function test_searching_by_dni_finds_an_existing_student_and_the_request_uses_that_record(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $student = $scenario['student'];
        $concept = $this->certificate();
        DocumentRequest::factory()->create(['student_id' => $student->id]);

        $this->actingAs($admin)->get(route('document-requests.create', ['search' => $student->dni]))
            ->assertOk()
            ->assertSee($student->first_names)
            ->assertSee('2027 · Primero')
            ->assertSee(DocumentRequest::query()->firstOrFail()->chargeConcept->name)
            ->assertSee(route('document-requests.create', ['student_id' => $student->id]), false);

        $formatted = substr($student->dni, 0, 4).'-'.substr($student->dni, 4, 4).'-'.substr($student->dni, 8);
        $this->actingAs($admin)->get(route('document-requests.create', ['search' => $formatted]))->assertOk()->assertSee($student->first_names);

        $this->actingAs($admin)->get(route('document-requests.create', ['student_id' => $student->id]))
            ->assertOk()->assertSee('name="student_id"', false)->assertSee('Certificado de estudios');

        $before = Student::query()->count();
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, ['student_id' => $student->id]))->assertRedirect();

        $this->assertSame($before, Student::query()->count());
        $latest = DocumentRequest::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame($student->id, $latest->student_id);
        $this->assertSame($student->id, $latest->receipt->student_id);
        $this->assertSame($student->first_names.' '.$student->last_names, $latest->receipt->student_name);
        $this->assertSame($student->dni, $latest->receipt->student_dni);
        $this->assertSame(1, Enrollment::query()->count());
        $this->assertSame(0, Charge::query()->where('student_id', $student->id)->whereNotNull('enrollment_id')->count());
    }

    public function test_the_search_with_no_results_offers_to_register_a_new_person(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('document-requests.create', ['search' => 'Nadie Existe']))
            ->assertOk()->assertSee('No se encontró a nadie')->assertSee(route('document-requests.create', ['new' => 1]), false);
        $this->actingAs($admin)->get(route('document-requests.create', ['new' => 1]))
            ->assertOk()->assertSee('name="first_names"', false)->assertSee('name="submission_token"', false);
    }

    public function test_a_repeated_dni_never_creates_another_person(): void
    {
        $admin = $this->administrator();
        $existing = Student::factory()->create(['dni' => '0601198501234']);
        $concept = $this->certificate();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['dni' => '0601-1985-01234'])))
            ->assertSessionHasErrors('dni');

        $this->assertSame(1, Student::query()->count());
        $this->assertSame($existing->id, Student::query()->firstOrFail()->id);
        $this->nothingWasCreated();
    }

    public function test_the_service_rejects_a_repeated_dni_without_creating_anything(): void
    {
        $user = $this->administrator();
        Student::factory()->create(['dni' => '0601198501234']);
        $concept = $this->certificate();

        try {
            app(DocumentRequestRegistrar::class)->register(null, ['first_names' => 'Otro', 'last_names' => 'Nombre', 'dni' => '0601198501234'], $concept, [], null, null, PaymentMethod::Cash, null, (string) Str::uuid(), $user);
            $this->fail('Debía rechazar el DNI repetido.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('dni', $exception->errors());
        }

        $this->assertSame(1, Student::query()->count());
        $this->nothingWasCreated();
    }

    public function test_the_same_names_require_confirming_that_it_is_a_different_person(): void
    {
        $admin = $this->administrator();
        $twin = Student::factory()->create(['first_names' => 'Juan Carlos', 'last_names' => 'Mejía Rápalo']);
        $concept = $this->certificate();

        $this->actingAs($admin)->from(route('document-requests.create', ['new' => 1]))
            ->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()))
            ->assertSessionHasErrors('confirm_different');

        $this->assertSame(1, Student::query()->count());
        $this->nothingWasCreated();

        $this->actingAs($admin)->withSession(['_old_input' => $this->newPerson()])->get(route('document-requests.create', ['new' => 1]))
            ->assertOk()->assertSee('Es una persona diferente')->assertSee(route('document-requests.create', ['student_id' => $twin->id]), false);

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['confirm_different' => '1'])))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Student::query()->count());
        $this->assertSame(1, DocumentRequest::query()->count());
    }

    public function test_the_price_sent_by_the_form_is_ignored(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate('150.00');

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson([
            'unit_price' => '1.00', 'amount' => '1.00', 'total' => '1.00', 'public_price' => '1.00',
        ])))->assertRedirect();

        $this->assertSame('150.00', Charge::query()->firstOrFail()->amount);
        $this->assertSame('150.00', Receipt::query()->firstOrFail()->total);
        $this->assertSame('150.00', $concept->fresh()->public_price);
    }

    public function test_a_concept_that_cannot_be_charged_is_rejected_without_creating_anything(): void
    {
        $admin = $this->administrator();
        $concepts = [
            ChargeConcept::factory()->other()->create(['name' => 'Sin precio']),
            ChargeConcept::factory()->forDocumentRequest('10.00')->inactive()->create(['name' => 'Inactivo']),
            ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']),
        ];

        foreach ($concepts as $concept) {
            $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()))
                ->assertSessionHasErrors('charge_concept_id');
        }

        $this->assertSame(0, Student::query()->count());
        $this->nothingWasCreated();
    }

    public function test_a_price_changed_later_does_not_alter_issued_requests(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate('150.00');
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));

        $concept->update(['public_price' => '300.00']);

        $this->assertSame('150.00', Receipt::query()->firstOrFail()->total);
        $this->assertSame('150.00', Charge::query()->firstOrFail()->amount);
    }

    public function test_submitting_twice_with_the_same_token_returns_the_same_request_without_duplicates(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();
        $payload = $this->payload($concept, $this->newPerson(['dni' => '0601198501234']));

        $this->actingAs($admin)->post(route('document-requests.store'), $payload)->assertRedirect();
        $first = DocumentRequest::query()->firstOrFail();

        $this->actingAs($admin)->post(route('document-requests.store'), $payload)
            ->assertRedirect(route('document-requests.show', $first))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'ya estaba registrada'));

        $this->assertSame(1, Student::query()->count());
        $this->assertSame(1, Charge::query()->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, DocumentRequest::query()->count());
        $this->assertSame(1, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_the_service_returns_the_existing_request_for_a_repeated_token(): void
    {
        $user = $this->administrator();
        $concept = $this->certificate();
        $token = (string) Str::uuid();
        $registrar = app(DocumentRequestRegistrar::class);
        $person = ['first_names' => 'Ana', 'last_names' => 'Reyes'];

        $first = $registrar->register(null, $person, $concept, [], null, null, PaymentMethod::Cash, null, $token, $user);
        $second = $registrar->register(null, $person, $concept, [], null, null, PaymentMethod::Cash, null, $token, $user);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Student::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_a_token_already_used_by_a_student_receipt_is_rejected(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();
        $receipt = Receipt::factory()->create();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['submission_token' => $receipt->submission_token])))
            ->assertSessionHasErrors('submission_token');

        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(0, DocumentRequest::query()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'sin nombres' => [['first_names' => ''], 'first_names'],
            'sin apellidos' => [['last_names' => ''], 'last_names'],
            'dni corto' => [['dni' => '123'], 'dni'],
            'año antes de 1950' => [['declared_year' => '1949'], 'declared_year'],
            'año futuro' => [['declared_year' => '2999'], 'declared_year'],
            'año no numérico' => [['declared_year' => 'abc'], 'declared_year'],
            'observaciones largas' => [['notes' => str_repeat('a', 501)], 'notes'],
            'dni del pagador corto' => [['payer_dni' => '12'], 'payer_dni'],
            'forma de pago inválida' => [['payment_method' => 'Cheque'], 'payment_method'],
            'token inválido' => [['submission_token' => 'no-es-uuid'], 'submission_token'],
            'persona inexistente' => [['student_id' => '99999'], 'student_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_data_is_rejected_and_nothing_is_created(array $override, string $errorKey): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $override + $this->newPerson()))
            ->assertSessionHasErrors($errorKey);

        $this->assertSame(0, Student::query()->count());
        $this->nothingWasCreated();
    }

    public function test_the_current_year_is_accepted_as_the_declared_year(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['declared_year' => (string) now()->year])))
            ->assertSessionHasNoErrors();

        $this->assertSame(now()->year, DocumentRequest::query()->firstOrFail()->declared_year);
    }

    public function test_database_rejects_an_invalid_status_and_declared_year(): void
    {
        $request = DocumentRequest::factory()->create();

        foreach ([['status' => 'Otro'], ['declared_year' => 1949], ['declared_year' => 2101]] as $columns) {
            try {
                DB::table('document_requests')->where('id', $request->id)->update($columns);
                $this->fail('La base debía rechazar '.json_encode($columns));
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_requests_are_never_deleted_and_a_charge_has_a_single_request(): void
    {
        $request = DocumentRequest::factory()->create();

        try {
            $request->delete();
            $this->fail('No se debe poder eliminar una solicitud.');
        } catch (LogicException) {
            $this->assertSame(1, DocumentRequest::query()->count());
        }

        try {
            DocumentRequest::factory()->create(['student_id' => $request->student_id, 'charge_id' => $request->charge_id, 'receipt_id' => $request->receipt_id, 'charge_concept_id' => $request->charge_concept_id]);
            $this->fail('Un cargo solo puede tener una solicitud.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, DocumentRequest::query()->count());
        }
    }

    public function test_verifying_moves_a_pending_request_to_verified_without_touching_the_money(): void
    {
        $admin = $this->administrator();
        $verifier = User::factory()->create()->assignRole('Administrador');
        $request = DocumentRequest::factory()->create();
        $money = $this->moneySnapshot();

        $this->actingAs($verifier)->patch(route('document-requests.verify', $request))->assertRedirect(route('document-requests.show', $request));

        $request = $request->fresh();
        $this->assertSame(DocumentRequestStatus::Verified, $request->status);
        $this->assertSame($verifier->id, $request->verified_by);
        $this->assertNotNull($request->verified_at);
        $this->assertNull($request->verified_enrollment_id);
        $this->assertSame($money, $this->moneySnapshot());

        $this->actingAs($admin)->patch(route('document-requests.verify', $request))->assertSessionHasErrors('status');
        $this->actingAs($admin)->patch(route('document-requests.reject', $request), ['rejection_reason' => 'Tarde'])->assertSessionHasErrors('status');
        $this->assertSame(DocumentRequestStatus::Verified, $request->fresh()->status);
    }

    public function test_verifying_can_link_a_real_enrollment_of_the_same_student(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $request = DocumentRequest::factory()->create(['student_id' => $scenario['student']->id]);

        $this->actingAs($admin)->get(route('document-requests.show', $request))->assertOk()->assertSee('2027 · Primero');
        $this->actingAs($admin)->patch(route('document-requests.verify', $request), ['enrollment_id' => $scenario['enrollment']->id])->assertRedirect();

        $this->assertSame($scenario['enrollment']->id, $request->fresh()->verified_enrollment_id);
        $this->actingAs($admin)->get(route('document-requests.show', $request))->assertOk()->assertSee('Matrícula de respaldo');
    }

    public function test_an_enrollment_of_another_student_is_never_linked(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $request = DocumentRequest::factory()->create();

        $this->actingAs($admin)->patch(route('document-requests.verify', $request), ['enrollment_id' => $scenario['enrollment']->id])
            ->assertSessionHasErrors('enrollment_id');
        $this->actingAs($admin)->patch(route('document-requests.verify', $request), ['enrollment_id' => '99999'])
            ->assertSessionHasErrors('enrollment_id');

        $request = $request->fresh();
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->status);
        $this->assertNull($request->verified_enrollment_id);
    }

    public function test_rejecting_requires_a_reason_and_only_works_from_pending(): void
    {
        $admin = $this->administrator();
        $request = DocumentRequest::factory()->create();
        $money = $this->moneySnapshot();

        $this->actingAs($admin)->patch(route('document-requests.reject', $request), ['rejection_reason' => '   '])->assertSessionHasErrors('rejection_reason');
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->fresh()->status);

        $this->actingAs($admin)->patch(route('document-requests.reject', $request), ['rejection_reason' => ' No hay registro '])->assertRedirect();

        $request = $request->fresh();
        $this->assertSame(DocumentRequestStatus::Rejected, $request->status);
        $this->assertSame('No hay registro', $request->rejection_reason);
        $this->assertSame($admin->id, $request->verified_by);
        $this->assertSame($money, $this->moneySnapshot());

        $this->actingAs($admin)->patch(route('document-requests.verify', $request))->assertSessionHasErrors('status');
        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))->assertSessionHasErrors('status');
        $this->assertSame(DocumentRequestStatus::Rejected, $request->fresh()->status);
    }

    public function test_delivering_only_works_from_verified(): void
    {
        $admin = $this->administrator();
        $request = DocumentRequest::factory()->create();
        $money = $this->moneySnapshot();

        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))->assertSessionHasErrors('status');
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->fresh()->status);

        $this->actingAs($admin)->patch(route('document-requests.verify', $request));
        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))->assertRedirect();

        $request = $request->fresh();
        $this->assertSame(DocumentRequestStatus::Delivered, $request->status);
        $this->assertSame($admin->id, $request->delivered_by);
        $this->assertNotNull($request->delivered_at);
        $this->assertSame($money, $this->moneySnapshot());

        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))->assertSessionHasErrors('status');
        $this->actingAs($admin)->patch(route('document-requests.verify', $request))->assertSessionHasErrors('status');
    }

    public function test_the_list_searches_by_name_dni_and_receipt_number_and_filters_by_status(): void
    {
        $admin = $this->administrator();
        $ana = Student::factory()->create(['first_names' => 'Ana', 'last_names' => 'Zelaya', 'dni' => '0601199001111']);
        $luis = Student::factory()->create(['first_names' => 'Luis', 'last_names' => 'Pineda', 'dni' => '0601199002222']);
        DocumentRequest::factory()->create(['student_id' => $ana->id]);
        $luisRequest = DocumentRequest::factory()->verified()->create(['student_id' => $luis->id]);

        $this->actingAs($admin)->get(route('document-requests.index'))->assertOk()->assertSee('Zelaya')->assertSee('Pineda');
        $this->actingAs($admin)->get(route('document-requests.index', ['search' => 'Zelaya']))->assertOk()->assertSee('Zelaya')->assertDontSee('Pineda');
        $this->actingAs($admin)->get(route('document-requests.index', ['search' => '0601-1990-02222']))->assertOk()->assertSee('Pineda')->assertDontSee('Zelaya');
        $this->actingAs($admin)->get(route('document-requests.index', ['search' => (string) $luisRequest->receipt->number]))->assertOk()->assertSee('Pineda')->assertDontSee('Zelaya');
        $this->actingAs($admin)->get(route('document-requests.index', ['status' => 'Verificada']))->assertOk()->assertSee('Pineda')->assertDontSee('Zelaya');
        $this->actingAs($admin)->get(route('document-requests.index', ['status' => 'Pendiente de verificación']))->assertOk()->assertSee('Zelaya')->assertDontSee('Pineda');
        $this->actingAs($admin)->get(route('document-requests.index', ['status' => 'Inventado']))->assertSessionHasErrors('status');
    }

    public function test_the_list_is_paginated(): void
    {
        $admin = $this->administrator();
        DocumentRequest::factory()->count(21)->create();

        $this->actingAs($admin)->get(route('document-requests.index'))->assertOk()->assertSee('Mostrando 1 a 20 de 21')->assertSee('Siguiente');
    }

    public function test_the_receipts_list_offers_the_certifications_button_only_with_the_permission(): void
    {
        $admin = $this->administrator();
        $viewer = $this->userWith(['receipts.view']);

        $this->actingAs($admin)->get(route('receipts.index'))->assertOk()->assertSee(route('document-requests.index'), false);
        $this->actingAs($viewer)->get(route('receipts.index'))->assertOk()->assertDontSee(route('document-requests.index'), false);
    }

    public function test_the_student_record_lists_document_requests_and_a_student_without_enrollments_renders_well(): void
    {
        $admin = $this->administrator();
        $person = Student::factory()->create();
        $request = DocumentRequest::factory()->create(['student_id' => $person->id]);
        $viewer = $this->userWith(['students.view', 'enrollments.view']);

        $this->actingAs($admin)->get(route('students.show', $person))
            ->assertOk()
            ->assertSee('Solicitudes de documentos')
            ->assertSee('Sin matrículas registradas')
            ->assertSee($request->chargeConcept->name)
            ->assertSee('Pendiente de verificación');
        $this->actingAs($admin)->get(route('students.index', ['search' => $person->last_names]))->assertOk()->assertSee('Sin matrícula');
        $this->actingAs($viewer)->get(route('students.show', $person))->assertOk()->assertDontSee('Solicitudes de documentos');
    }

    public function test_the_certification_charge_appears_in_the_persons_account_statement_without_an_enrollment(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate('150.00', 'Constancia de notas');
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));
        $person = Student::query()->firstOrFail();

        $this->actingAs($admin)->get(route('students.account', $person))->assertOk()->assertSee('Constancia de notas')->assertSee('L 150.00');
    }

    public function test_income_reports_and_the_dashboard_include_certifications_and_a_paid_certification_owes_nothing(): void
    {
        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $concept = $this->certificate('150.00', 'Certificado de estudios');

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));

        $reports = app(FinancialReports::class);
        $day = Carbon::parse('2027-03-15');
        $month = [Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31')];

        $daily = $reports->dailyIncome($day);
        $this->assertSame('150.00', $daily['total']);
        $this->assertSame('Juan Carlos Mejía Rápalo', $daily['receipts'][0]['student']);
        $this->assertStringContainsString('Certificado de estudios', $daily['receipts'][0]['concepts']);
        $this->assertSame('150.00', $reports->periodIncome(...$month)['total']);
        $this->assertSame(['Certificado de estudios'], array_column($reports->conceptIncome(...$month)['rows'], 'name'));
        $this->assertSame('150.00', app(DashboardSummary::class)->collectedToday());
        $this->assertSame('150.00', app(DashboardSummary::class)->collectedThisMonth());
        // Cobrada, la certificación no deja saldo.
        $this->assertSame('0.00', app(DashboardSummary::class)->outstandingBalance());

        $this->actingAs($admin)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk()->assertSee('Certificado de estudios');
        $this->actingAs($admin)->get(route('reports.pending', ['year' => $scenario['year']->id]))->assertOk()->assertDontSee('Certificado de estudios');
    }

    public function test_a_certification_with_a_voided_receipt_counts_as_outstanding_but_a_voided_sale_does_not(): void
    {
        // Regla actual del panel: outstandingBalance() suma los cargos vigentes
        // con estudiante menos lo pagado en recibos emitidos. El cargo de una
        // certificación tiene estudiante (la persona), así que al anular su
        // recibo queda como saldo pendiente de la persona. Los cargos de
        // consumidor final (sin estudiante) nunca cuentan, y al anular la venta
        // sus cargos se anulan.
        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
        $admin = $this->administrator();
        $concept = $this->certificate('150.00', 'Certificado de estudios');
        $shirt = ChargeConcept::factory()->forSale('75.00')->create(['name' => 'Camisa']);
        $summary = app(DashboardSummary::class);

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));
        $this->actingAs($admin)->post(route('public-sales.store'), [
            'lines' => [['charge_concept_id' => $shirt->id, 'quantity' => 2]],
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $request = DocumentRequest::query()->firstOrFail();
        $person = $request->student;
        $sale = Receipt::query()->whereNull('student_id')->firstOrFail();
        $this->assertSame('0.00', $summary->outstandingBalance());

        $this->actingAs($admin)->patch(route('receipts.void', $request->receipt), ['void_reason' => 'Cobro duplicado'])->assertRedirect();
        $this->actingAs($admin)->patch(route('receipts.void', $sale), ['void_reason' => 'Error de digitación'])->assertRedirect();

        $this->assertSame('150.00', $summary->outstandingBalance());
        $this->assertSame('150.00', $request->charge->fresh()->pendingTotal());
        $this->actingAs($admin)->get(route('students.account', $person))->assertOk()->assertSee('Certificado de estudios')->assertSee('L 150.00');

        $saleCharges = Charge::query()->whereNull('student_id')->get();
        $this->assertCount(1, $saleCharges);
        $this->assertTrue($saleCharges->first()->isVoided());
        $this->assertSame('0.00', $saleCharges->first()->pendingTotal());
    }

    public function test_delivering_requires_the_certification_to_be_paid(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));
        $request = DocumentRequest::query()->firstOrFail();

        $this->actingAs($admin)->patch(route('receipts.void', $request->receipt), ['void_reason' => 'Cobro duplicado'])->assertRedirect();

        // Verificar sigue permitido sin estar pagada.
        $this->actingAs($admin)->patch(route('document-requests.verify', $request))->assertRedirect();
        $this->assertSame(DocumentRequestStatus::Verified, $request->fresh()->status);

        $this->actingAs($admin)->get(route('document-requests.show', $request))
            ->assertOk()
            ->assertSee('Pendiente: L 150.00')
            ->assertSee('el cobro del documento está pendiente')
            ->assertDontSee('Marcar como entregada');

        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))
            ->assertSessionHasErrors(['status' => 'No se puede entregar: el cobro del documento está pendiente.']);
        $this->assertSame(DocumentRequestStatus::Verified, $request->fresh()->status);
        $this->assertNull($request->fresh()->delivered_at);

        // Se paga después desde el cobro de la persona: la ficha lo refleja y ya se entrega.
        app(PaymentRegistrar::class)->register($request->student, [$request->charge_id => '150.00'], PaymentMethod::from('Efectivo'), null, (string) Str::uuid(), $admin);

        $this->actingAs($admin)->get(route('document-requests.show', $request))
            ->assertOk()
            ->assertSee('Pagado: L 150.00')
            ->assertSee('Pendiente: L 0.00')
            ->assertSee('Marcar como entregada');
        $this->actingAs($admin)->patch(route('document-requests.deliver', $request))->assertRedirect();
        $this->assertSame(DocumentRequestStatus::Delivered, $request->fresh()->status);
    }

    public function test_the_same_names_are_detected_when_the_form_has_inner_double_spaces(): void
    {
        $admin = $this->administrator();
        $twin = Student::factory()->create(['first_names' => 'Ana María', 'last_names' => 'Pérez']);
        $this->certificate();

        $this->actingAs($admin)->withSession(['_old_input' => ['first_names' => ' Ana  María ', 'last_names' => 'Pérez']])
            ->get(route('document-requests.create', ['new' => 1]))
            ->assertOk()->assertSee('Es una persona diferente')->assertSee(route('document-requests.create', ['student_id' => $twin->id]), false);
    }

    public function test_a_token_used_by_a_certification_receipt_is_rejected_by_the_student_payment(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));
        $request = DocumentRequest::query()->firstOrFail();
        $receiptCount = Receipt::query()->count();

        try {
            app(PaymentRegistrar::class)->register($request->student, [$request->charge_id => '10.00'], PaymentMethod::from('Efectivo'), null, $request->receipt->submission_token, $admin);
            $this->fail('Se esperaba un error de submission_token.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('submission_token', $e->errors());
        }

        $this->assertSame($receiptCount, Receipt::query()->count());
    }

    public function test_voiding_the_certification_receipt_leaves_the_charge_pending_and_the_request_untouched(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();
        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));
        $request = DocumentRequest::query()->firstOrFail();
        $person = Student::query()->firstOrFail();

        $this->actingAs($admin)->patch(route('receipts.void', $request->receipt), ['void_reason' => 'Cobro duplicado'])->assertRedirect();

        $charge = $request->charge->fresh();
        $this->assertFalse($charge->isVoided());
        $this->assertSame('150.00', $charge->pendingTotal());
        $this->assertSame($person->id, $charge->student_id);
        $this->assertTrue($request->receipt->fresh()->isVoided());
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->fresh()->status);

        $this->actingAs($admin)->get(route('document-requests.show', $request))
            ->assertOk()->assertSee('Anulado')->assertSee('Cobro duplicado')->assertSee('quedó pendiente');
        $this->actingAs($admin)->get(route('students.account', $person))->assertOk()->assertSee('L 150.00');
    }

    public function test_a_request_creates_no_enrollments_and_no_other_charges(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()));

        $this->assertSame(0, Enrollment::query()->count());
        $this->assertSame(1, Charge::query()->count());
        $this->assertSame(1, Student::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_without_view_permission_the_creator_is_redirected_to_the_receipt_or_back_to_the_form(): void
    {
        $concept = $this->certificate();
        $withReceipts = $this->userWith(['document-requests.create', 'receipts.view']);
        $onlyCreate = $this->userWith(['document-requests.create']);

        $this->actingAs($withReceipts)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson()))
            ->assertRedirect(route('receipts.show', Receipt::query()->firstOrFail()));

        $this->actingAs($onlyCreate)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['first_names' => 'Otra', 'last_names' => 'Persona'])))
            ->assertRedirect(route('document-requests.create'));
    }

    public function test_delivering_now_leaves_the_request_verified_and_delivered_by_the_user(): void
    {
        $admin = $this->administrator();
        $concept = $this->certificate();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($concept, $this->newPerson(['deliver_now' => '1'])))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'registrada, verificada y entregada'));

        $request = DocumentRequest::query()->firstOrFail();
        $this->assertSame(DocumentRequestStatus::Delivered, $request->status);
        $this->assertSame($admin->id, $request->verified_by);
        $this->assertSame($admin->id, $request->delivered_by);
        $this->assertNotNull($request->verified_at);
        $this->assertNotNull($request->delivered_at);
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame('150.00', Receipt::query()->firstOrFail()->total);
    }

    public function test_without_the_checkbox_the_request_stays_pending(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post(route('document-requests.store'), $this->payload($this->certificate(), $this->newPerson(['deliver_now' => '0'])))->assertSessionHasNoErrors();

        $request = DocumentRequest::query()->firstOrFail();
        $this->assertSame(DocumentRequestStatus::PendingVerification, $request->status);
        $this->assertNull($request->verified_by);
        $this->assertNull($request->delivered_by);
    }

    public function test_delivering_now_without_the_verify_permission_is_rejected_and_nothing_is_created(): void
    {
        $creator = $this->userWith(['document-requests.create']);

        $this->actingAs($creator)->post(route('document-requests.store'), $this->payload($this->certificate(), $this->newPerson(['deliver_now' => '1'])))
            ->assertSessionHasErrors(['deliver_now' => 'No tiene permiso para verificar y entregar solicitudes.']);

        $this->assertSame(0, Student::query()->count());
        $this->nothingWasCreated();
    }

    public function test_the_deliver_now_checkbox_is_only_shown_with_the_verify_permission(): void
    {
        $this->certificate();
        $creator = $this->userWith(['document-requests.create']);
        $verifier = $this->userWith(['document-requests.create', 'document-requests.verify']);

        $this->actingAs($creator)->get(route('document-requests.create', ['new' => 1]))->assertOk()->assertDontSee('name="deliver_now"', false);
        $this->actingAs($verifier)->get(route('document-requests.create', ['new' => 1]))->assertOk()
            ->assertSee('name="deliver_now"', false)->assertSee('Ya verifiqué los antecedentes; entregar ahora');
    }

    public function test_submitting_twice_with_deliver_now_does_not_duplicate_nor_fail(): void
    {
        $admin = $this->administrator();
        $payload = $this->payload($this->certificate(), $this->newPerson(['dni' => '0601198501234', 'deliver_now' => '1']));

        $this->actingAs($admin)->post(route('document-requests.store'), $payload)->assertSessionHasNoErrors();
        $first = DocumentRequest::query()->firstOrFail();

        $this->actingAs($admin)->post(route('document-requests.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('document-requests.show', $first))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'ya estaba registrada'));

        $this->assertSame(1, DocumentRequest::query()->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, Charge::query()->count());
        $this->assertSame(DocumentRequestStatus::Delivered, $first->fresh()->status);
    }
}
