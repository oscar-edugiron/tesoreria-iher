<?php

namespace App\Http\Controllers;

use App\Enums\ChargeConceptKind;
use App\Http\Requests\StoreOtherChargeRequest;
use App\Http\Requests\VoidChargeRequest;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\AccountStatement;
use App\Services\EnrollmentChargeGenerator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChargeController extends Controller
{
    private const ALREADY_VOIDED_MESSAGE = 'El cargo ya está anulado.';

    private const HAS_PAYMENTS_MESSAGE = 'No se puede anular un cargo que tiene pagos.';

    public function previewGeneration(Request $request, Enrollment $enrollment, EnrollmentChargeGenerator $generator): View
    {
        $enrollment->load(['student', 'academicYear', 'grade', 'career']);
        $plan = $generator->plan($enrollment);
        $flashed = $request->session()->get('errors')?->get('charges') ?? [];

        return view('charges.generate', [
            'enrollment' => $enrollment,
            'student' => $enrollment->student,
            'plan' => $plan,
            'messages' => array_values(array_unique([...$plan->errors, ...$flashed])),
        ]);
    }

    public function generate(Enrollment $enrollment, EnrollmentChargeGenerator $generator): RedirectResponse
    {
        $preview = route('enrollments.charges.preview', $enrollment);

        try {
            $plan = $generator->generate($enrollment, auth()->user());
        } catch (UniqueConstraintViolationException) {
            return redirect($preview)->withErrors(['charges' => 'Otro usuario generó cargos de esta matrícula al mismo tiempo. No se creó ningún cargo; revise la vista previa e intente de nuevo.']);
        }

        if ($plan->errors !== []) {
            return redirect($preview)->withErrors(['charges' => $plan->errors]);
        }

        $message = match ($plan->created) {
            0 => 'Los cargos de esta matrícula ya estaban generados.',
            1 => 'Se generó 1 cargo.',
            default => 'Se generaron '.$plan->created.' cargos.',
        };

        return redirect()->route('students.account', $enrollment->student_id)->with('status', $message);
    }

    public function createOther(Student $student): View
    {
        return view('charges.create', [
            'student' => $student,
            'chargeConcepts' => ChargeConcept::query()->active()->where('kind', ChargeConceptKind::Other->value)->orderBy('name')->get(),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function storeOther(StoreOtherChargeRequest $request, Student $student): RedirectResponse
    {
        $token = $request->validated('submission_token');
        $alreadyRegistered = fn (): RedirectResponse => $this->alreadyRegistered($student, $token);

        // Reenvío del mismo formulario (doble clic): no se crea otro cargo.
        if (Charge::query()->where('submission_token', $token)->exists()) {
            return $alreadyRegistered();
        }

        try {
            $student->charges()->create([
                'charge_concept_id' => (int) $request->validated('charge_concept_id'),
                'description' => $request->validated('description'),
                'amount' => bcadd((string) $request->validated('amount'), '0', 2),
                'created_by' => $request->user()->getKey(),
                'submission_token' => $token,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // Otro envío con el mismo token ganó la carrera.
            if (! Charge::query()->where('submission_token', $token)->exists()) {
                throw $exception;
            }

            return $alreadyRegistered();
        }

        return redirect()->route('students.account', $student)->with('status', 'Cobro registrado correctamente.');
    }

    private function alreadyRegistered(Student $student, string $token): RedirectResponse
    {
        $existing = Charge::query()->where('submission_token', $token)->first();

        if ($existing === null || $existing->student_id !== $student->getKey()) {
            throw ValidationException::withMessages(['submission_token' => 'No se pudo registrar el cobro. Vuelva a cargar el formulario e intente de nuevo.']);
        }

        return redirect()->route('students.account', $student)->with('status', 'Este cobro ya estaba registrado.');
    }

    public function voidForm(Charge $charge): View|RedirectResponse
    {
        abort_if($charge->isFinalConsumer(), 404);

        if ($charge->isVoided()) {
            return $this->backToAccount($charge->student_id)->withErrors(['charge' => self::ALREADY_VOIDED_MESSAGE]);
        }

        if ($charge->hasActivePayments()) {
            return $this->backToAccount($charge->student_id)->withErrors(['charge' => self::HAS_PAYMENTS_MESSAGE]);
        }

        $charge->load(['student', 'chargeConcept']);

        return view('charges.void', ['charge' => $charge, 'student' => $charge->student]);
    }

    public function void(VoidChargeRequest $request, Charge $charge): RedirectResponse
    {
        abort_if($charge->isFinalConsumer(), 404);

        DB::transaction(function () use ($request, $charge): void {
            $locked = Charge::query()->lockForUpdate()->findOrFail($charge->getKey());

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['charge' => self::ALREADY_VOIDED_MESSAGE])
                    ->redirectTo(route('students.account', $charge->student_id));
            }

            if ($locked->hasActivePaymentsLocked()) {
                throw ValidationException::withMessages(['charge' => self::HAS_PAYMENTS_MESSAGE])
                    ->redirectTo(route('students.account', $charge->student_id));
            }

            $locked->forceFill([
                'voided_at' => now(),
                'voided_by' => $request->user()->getKey(),
                'void_reason' => $request->validated('void_reason'),
            ])->save();
        }, 3);

        return $this->backToAccount($charge->student_id)->with('status', 'Cargo anulado correctamente.');
    }

    public function account(Request $request, Student $student, AccountStatement $statement): View
    {
        $charged = '0.00';
        $paid = '0.00';
        $rows = $statement->activeCharges($student)->map(function (Charge $charge) use (&$charged, &$paid): array {
            $charged = bcadd($charged, $charge->amount, 2);
            $paid = bcadd($paid, $charge->paidTotal(), 2);

            return [
                'charge' => $charge,
                'year' => $charge->enrollment?->academicYear->year,
                'canVoid' => bccomp($charge->paidTotal(), '0', 2) === 0,
                'formattedPaid' => Money::format($charge->paidTotal()),
                'formattedPending' => Money::format($charge->pendingTotal()),
            ];
        });

        return view('students.account', [
            'student' => $student,
            'rows' => $rows,
            'formattedTotal' => Money::format($charged),
            'formattedPaidTotal' => Money::format($paid),
            'formattedPendingTotal' => Money::format(bcsub($charged, $paid, 2)),
            'voidedCharges' => $student->charges()->whereNotNull('voided_at')->with('voider')->orderByDesc('voided_at')->orderByDesc('id')->get(),
            'receipts' => $request->user()->can('receipts.view')
                ? $student->receipts()->orderByDesc('issued_at')->orderByDesc('id')->get()
                : collect(),
        ]);
    }

    private function backToAccount(int $studentId): RedirectResponse
    {
        return redirect()->route('students.account', $studentId);
    }
}
