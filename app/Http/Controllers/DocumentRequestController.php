<?php

namespace App\Http\Controllers;

use App\Enums\DocumentRequestStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\DocumentRequestListRequest;
use App\Http\Requests\RejectDocumentRequestRequest;
use App\Http\Requests\SearchDocumentRequestPersonRequest;
use App\Http\Requests\StoreDocumentRequestRequest;
use App\Http\Requests\VerifyDocumentRequestRequest;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\DocumentRequestRegistrar;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DocumentRequestController extends Controller
{
    public function index(DocumentRequestListRequest $request): View
    {
        $search = $request->searchTerm();
        $status = $request->statusFilter();

        $requests = DocumentRequest::query()
            ->with(['student', 'chargeConcept', 'receipt'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('document-requests.index', [
            'requests' => $requests,
            'search' => $search,
            'status' => $status,
            'statuses' => DocumentRequestStatus::cases(),
        ]);
    }

    /**
     * Paso 1: buscar a la persona por DNI o nombre. Con `student_id` o `new`
     * muestra el formulario de la solicitud (persona existente o nueva).
     */
    public function create(SearchDocumentRequestPersonRequest $request): View
    {
        $search = $request->validated('search') ?? '';
        $studentId = $request->validated('student_id');
        $creatingNewPerson = $request->boolean('new');

        $person = null;

        if ($studentId !== null) {
            $person = Student::query()->with(['enrollments.academicYear', 'enrollments.grade', 'documentRequests.chargeConcept'])->find($studentId);
            abort_if($person === null, 404);
        }

        $found = collect();

        if ($person === null && ! $creatingNewPerson && $search !== '') {
            $found = Student::query()
                ->with(['enrollments.academicYear', 'enrollments.grade', 'documentRequests.chargeConcept'])
                ->tap(fn (Builder $query) => $this->applyPersonSearch($query, $search))
                ->orderBy('last_names')->orderBy('first_names')->orderBy('id')
                ->limit(20)
                ->get();
        }

        $sameNames = $creatingNewPerson && $person === null
            ? StoreDocumentRequestRequest::samePersonsFor(self::collapseSpaces(old('first_names')), self::collapseSpaces(old('last_names')))
            : collect();

        return view('document-requests.create', [
            'search' => $search,
            'searched' => $search !== '',
            'found' => $found,
            'person' => $person,
            'creatingNewPerson' => $creatingNewPerson && $person === null,
            'sameNames' => $sameNames,
            'concepts' => ChargeConcept::query()->forDocumentRequest()->orderBy('name')->orderBy('id')->get()
                ->map(fn (ChargeConcept $concept): array => [
                    'id' => $concept->getKey(),
                    'name' => $concept->name,
                    'price' => Money::format($concept->public_price),
                ]),
            'paymentMethods' => PaymentMethod::cases(),
            'submissionToken' => (string) Str::uuid(),
            'maxYear' => now()->year,
            'canViewEnrollments' => $request->user()->can('enrollments.view'),
            'canVerify' => $request->user()->can('document-requests.verify'),
        ]);
    }

    /**
     * Igual que la validación: recorta y colapsa los espacios internos.
     */
    private static function collapseSpaces(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public function store(StoreDocumentRequestRequest $request, DocumentRequestRegistrar $registrar): RedirectResponse
    {
        $data = $request->validated();
        $person = isset($data['student_id']) ? Student::query()->findOrFail($data['student_id']) : null;

        $documentRequest = $registrar->register(
            $person,
            $person === null ? [
                'first_names' => $data['first_names'],
                'last_names' => $data['last_names'],
                'dni' => $data['dni'] ?? null,
                'phone' => $data['phone'] ?? null,
            ] : null,
            ChargeConcept::query()->findOrFail($data['charge_concept_id']),
            [
                'year' => isset($data['declared_year']) ? (int) $data['declared_year'] : null,
                'grade' => $data['declared_grade'] ?? null,
                'career' => $data['declared_career'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            $data['payer_name'] ?? null,
            $data['payer_dni'] ?? null,
            PaymentMethod::from($data['payment_method']),
            $data['payment_reference'] ?? null,
            $data['submission_token'],
            $request->user(),
            $request->boolean('deliver_now'),
        );

        $number = $documentRequest->receipt->number;
        $message = $documentRequest->wasRecentlyCreated
            ? ($request->boolean('deliver_now') ? "Solicitud registrada, verificada y entregada. Recibo n.º {$number}." : "Solicitud registrada. Recibo n.º {$number}.")
            : "Esta solicitud ya estaba registrada. Recibo n.º {$number}.";

        // Quien puede ver solicitudes va a la ficha (con el botón del recibo);
        // si no, al recibo o, en último caso, de vuelta al formulario.
        if ($request->user()->can('document-requests.view')) {
            return redirect()->route('document-requests.show', $documentRequest)->with('status', $message);
        }

        if ($request->user()->can('receipts.view')) {
            return redirect()->route('receipts.show', $documentRequest->receipt)->with('status', $message);
        }

        return redirect()->route('document-requests.create')->with('status', $message);
    }

    public function show(Request $request, DocumentRequest $documentRequest): View
    {
        $documentRequest->load([
            'student', 'chargeConcept', 'receipt',
            'verifiedEnrollment.academicYear', 'verifiedEnrollment.grade',
            'creator', 'verifier', 'deliverer',
        ]);

        return view('document-requests.show', [
            'documentRequest' => $documentRequest,
            'charge' => Charge::query()->withPaidAmount()->findOrFail($documentRequest->charge_id),
            'enrollments' => $documentRequest->student->enrollments()->with(['academicYear', 'grade', 'career'])->get()
                ->sortByDesc(fn (Enrollment $enrollment): int => $enrollment->academicYear->year)->values(),
        ]);
    }

    public function verify(VerifyDocumentRequestRequest $request, DocumentRequest $documentRequest, DocumentRequestRegistrar $registrar): RedirectResponse
    {
        $enrollmentId = $request->validated('enrollment_id');
        $registrar->verify($documentRequest, $request->user(), $enrollmentId === null ? null : Enrollment::query()->findOrFail($enrollmentId));

        return redirect()->route('document-requests.show', $documentRequest)->with('status', 'Solicitud verificada.');
    }

    public function reject(RejectDocumentRequestRequest $request, DocumentRequest $documentRequest, DocumentRequestRegistrar $registrar): RedirectResponse
    {
        $registrar->reject($documentRequest, $request->user(), $request->validated('rejection_reason'));

        return redirect()->route('document-requests.show', $documentRequest)->with('status', 'Solicitud rechazada.');
    }

    public function deliver(Request $request, DocumentRequest $documentRequest, DocumentRequestRegistrar $registrar): RedirectResponse
    {
        $registrar->deliver($documentRequest, $request->user());

        return redirect()->route('document-requests.show', $documentRequest)->with('status', 'Solicitud marcada como entregada.');
    }

    /**
     * Nombre, DNI o número de recibo.
     *
     * @param  Builder<DocumentRequest>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $digits = preg_match('/^[\d\s-]+$/', $search) === 1 ? Student::normalizeDni($search) : '';

        $query->where(function (Builder $query) use ($search, $digits): void {
            $query->whereHas('student', fn (Builder $students) => $this->applyPersonSearch($students, $search));

            if ($digits !== '' && strlen($digits) <= 9) {
                $query->orWhereHas('receipt', fn (Builder $receipts) => $receipts->where('number', (int) $digits));
            }
        });
    }

    /**
     * @param  Builder<Student>  $query
     */
    private function applyPersonSearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '\\%_').'%';
        $digits = preg_match('/^[\d\s-]+$/', $search) === 1 ? Student::normalizeDni($search) : '';

        $query->where(function (Builder $query) use ($like, $digits): void {
            $query->where('first_names', 'like', $like)
                ->orWhere('last_names', 'like', $like)
                ->orWhereRaw("concat(first_names, ' ', last_names) like ?", [$like])
                ->orWhereRaw("concat(last_names, ' ', first_names) like ?", [$like]);

            if ($digits !== '') {
                $query->orWhere('dni', 'like', '%'.$digits.'%');
            }
        });
    }
}
