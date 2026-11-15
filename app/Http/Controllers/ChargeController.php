<?php

namespace App\Http\Controllers;

use App\Enums\ChargeConceptKind;
use App\Http\Requests\StoreOtherChargeRequest;
use App\Http\Requests\VoidChargeRequest;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\EnrollmentChargeGenerator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);
    }

    public function storeOther(StoreOtherChargeRequest $request, Student $student): RedirectResponse
    {
        $student->charges()->create([
            'charge_concept_id' => (int) $request->validated('charge_concept_id'),
            'description' => $request->validated('description'),
            'amount' => bcadd((string) $request->validated('amount'), '0', 2),
            'created_by' => $request->user()->getKey(),
        ]);

        return redirect()->route('students.account', $student)->with('status', 'Cobro registrado correctamente.');
    }

    public function voidForm(Charge $charge): View|RedirectResponse
    {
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
        DB::transaction(function () use ($request, $charge): void {
            $locked = Charge::query()->lockForUpdate()->findOrFail($charge->getKey());

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['charge' => self::ALREADY_VOIDED_MESSAGE])
                    ->redirectTo(route('students.account', $charge->student_id));
            }

            if ($locked->hasActivePayments()) {
                throw ValidationException::withMessages(['charge' => self::HAS_PAYMENTS_MESSAGE])
                    ->redirectTo(route('students.account', $charge->student_id));
            }

            $locked->forceFill([
                'voided_at' => now(),
                'voided_by' => $request->user()->getKey(),
                'void_reason' => $request->validated('void_reason'),
            ])->save();
        });

        return $this->backToAccount($charge->student_id)->with('status', 'Cargo anulado correctamente.');
    }

    public function account(Student $student): View
    {
        $charges = $student->charges()
            ->with(['enrollment.academicYear', 'chargeConcept', 'voider'])
            ->get();

        $rows = $charges
            ->whereNull('voided_at')
            // Año de matrícula descendente (sin matrícula al final); después tipo, mes e id ascendentes.
            ->sort(fn (Charge $a, Charge $b): int => [$this->yearOf($b), $this->kindOrder($a->chargeConcept->kind), $a->month ?? 0, $a->id]
                <=> [$this->yearOf($a), $this->kindOrder($b->chargeConcept->kind), $b->month ?? 0, $b->id])
            ->values()
            ->map(fn (Charge $charge): array => [
                'charge' => $charge,
                'year' => $charge->enrollment?->academicYear->year,
            ]);

        $total = '0.00';

        foreach ($rows as $row) {
            $total = bcadd($total, $row['charge']->amount, 2);
        }

        return view('students.account', [
            'student' => $student,
            'rows' => $rows,
            'formattedTotal' => Money::format($total),
            'voidedCharges' => $charges->whereNotNull('voided_at')->sortBy([['voided_at', 'desc'], ['id', 'desc']])->values(),
        ]);
    }

    private function yearOf(Charge $charge): int
    {
        return $charge->enrollment?->academicYear->year ?? 0;
    }

    private function kindOrder(ChargeConceptKind $kind): int
    {
        return match ($kind) {
            ChargeConceptKind::Enrollment => 0,
            ChargeConceptKind::Books => 1,
            ChargeConceptKind::Monthly => 2,
            ChargeConceptKind::Other => 3,
        };
    }

    private function backToAccount(int $studentId): RedirectResponse
    {
        return redirect()->route('students.account', $studentId);
    }
}
