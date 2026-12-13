<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\StorePublicSaleRequest;
use App\Models\ChargeConcept;
use App\Services\PublicSaleRegistrar;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class PublicSaleController extends Controller
{
    public function create(): View
    {
        return view('public-sales.create', [
            'concepts' => ChargeConcept::query()->forPublicSale()->orderBy('name')->orderBy('id')->get()
                ->map(fn (ChargeConcept $concept): array => [
                    'id' => $concept->getKey(),
                    'name' => $concept->name,
                    'price' => Money::format($concept->public_price),
                ]),
            'maxLines' => PublicSaleRegistrar::MAX_LINES,
            'paymentMethods' => PaymentMethod::cases(),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StorePublicSaleRequest $request, PublicSaleRegistrar $registrar): RedirectResponse
    {
        $receipt = $registrar->register(
            $request->quantities(),
            $request->validated('buyer_name'),
            PaymentMethod::from($request->validated('payment_method')),
            $request->validated('payment_reference'),
            $request->validated('submission_token'),
            $request->user(),
        );

        $message = $receipt->wasRecentlyCreated
            ? "Venta registrada. Recibo n.º {$receipt->number}."
            : "Esta venta ya estaba registrada. Recibo n.º {$receipt->number}.";

        return redirect()->route('receipts.show', $receipt)->with('status', $message);
    }
}
