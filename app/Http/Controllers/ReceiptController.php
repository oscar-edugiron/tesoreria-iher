<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptStatus;
use App\Http\Requests\VoidReceiptRequest;
use App\Models\Receipt;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    private const ALREADY_VOIDED_MESSAGE = 'El recibo ya está anulado.';

    public function index(Request $request): View
    {
        $data = $request->validate(
            ['search' => ['nullable', 'string', 'max:100']],
            [
                'search.string' => 'La búsqueda debe ser texto.',
                'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            ],
        );

        $search = trim(preg_replace('/\s+/u', ' ', $data['search'] ?? '') ?? '');

        $receipts = Receipt::query()
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('receipts.index', ['receipts' => $receipts, 'search' => $search]);
    }

    public function show(Receipt $receipt): View
    {
        $receipt->load(['payments' => fn ($payments) => $payments->orderBy('id')]);

        return view('receipts.show', ['receipt' => $receipt]);
    }

    public function voidForm(Receipt $receipt): View|RedirectResponse
    {
        if ($receipt->isVoided()) {
            return redirect()->route('receipts.show', $receipt)->withErrors(['receipt' => self::ALREADY_VOIDED_MESSAGE]);
        }

        return view('receipts.void', ['receipt' => $receipt]);
    }

    public function void(VoidReceiptRequest $request, Receipt $receipt): RedirectResponse
    {
        DB::transaction(function () use ($request, $receipt): void {
            $locked = Receipt::query()->lockForUpdate()->findOrFail($receipt->getKey());

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['receipt' => self::ALREADY_VOIDED_MESSAGE])
                    ->redirectTo(route('receipts.show', $receipt));
            }

            $locked->forceFill([
                'status' => ReceiptStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $request->user()->getKey(),
                'voided_by_name' => $request->user()->name,
                'void_reason' => $request->validated('void_reason'),
            ])->save();
        }, 3);

        return redirect()->route('receipts.show', $receipt)->with('status', 'Recibo anulado correctamente.');
    }

    /**
     * Solo dígitos (se aceptan guiones y espacios, como en «0601-1990-01234»,
     * y se descartan): número exacto de recibo o DNI que contenga esos dígitos.
     * Si no: nombre del estudiante tal como quedó en el recibo.
     *
     * @param  Builder<Receipt>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $digits = preg_match('/^[0-9\- ]+$/', $search) === 1 ? preg_replace('/\D/', '', $search) : '';

        if ($digits !== '') {
            $query->where(function (Builder $query) use ($digits): void {
                if (strlen($digits) <= 18) {
                    $query->where('number', (int) $digits);
                }

                $query->orWhere('student_dni', 'like', '%'.$digits.'%');
            });

            return;
        }

        $query->where('student_name', 'like', '%'.addcslashes($search, '\\%_').'%');
    }
}
