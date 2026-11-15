<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\StorePaymentRequest;
use App\Models\Charge;
use App\Models\Student;
use App\Services\AccountStatement;
use App\Services\PaymentRegistrar;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function create(Student $student, AccountStatement $statement): View
    {
        $rows = $statement->activeCharges($student)
            ->filter(fn (Charge $charge): bool => bccomp($charge->pendingTotal(), '0', 2) > 0)
            ->map(fn (Charge $charge): array => [
                'charge' => $charge,
                'year' => $charge->enrollment?->academicYear->year,
                'pending' => $charge->pendingTotal(),
                'formattedPending' => Money::format($charge->pendingTotal()),
            ])
            ->values();

        return view('payments.create', [
            'student' => $student,
            'rows' => $rows,
            'paymentMethods' => PaymentMethod::cases(),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StorePaymentRequest $request, Student $student, PaymentRegistrar $registrar): RedirectResponse
    {
        $receipt = $registrar->register(
            $student,
            $request->amounts(),
            PaymentMethod::from($request->validated('payment_method')),
            $request->validated('payment_reference'),
            $request->validated('submission_token'),
            $request->user(),
        );

        $message = $receipt->wasRecentlyCreated
            ? "Pago registrado. Recibo n.º {$receipt->number}."
            : "Este pago ya estaba registrado. Recibo n.º {$receipt->number}.";

        return redirect()->route('receipts.show', $receipt)->with('status', $message);
    }
}
