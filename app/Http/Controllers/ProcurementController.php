<?php

namespace App\Http\Controllers;

use App\Actions\Procurement\CreateProcurementAction;
use App\Actions\Procurement\RecordProcurementPaymentAction;
use App\Enums\FarmStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Requests\ProcurementPaymentStoreRequest;
use App\Http\Requests\ProcurementStoreRequest;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\Procurement;
use App\Models\ProcurementItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProcurementController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);

        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $paymentStatus = $request->filled('payment_status') ? (string) $request->string('payment_status') : null;
        $search = trim((string) $request->string('search'));
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $procurements = Procurement::query()
            ->with(['farm:id,code,name', 'supplier:id,name,phone', 'items', 'payments.recorder:id,name'])
            ->whereIn('farm_id', $scopedFarmIds)
            ->when($paymentStatus !== null, static fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('reference', 'like', "%{$search}%")
                        ->orWhere('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', static fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('purchase_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Procurement $p): array => [
                'id' => $p->id,
                'reference' => $p->reference,
                'purchase_date' => $p->purchase_date->toDateString(),
                'invoice_number' => $p->invoice_number,
                'farm_name' => $p->farm->name,
                'supplier_name' => $p->supplier->name,
                'items_summary' => $p->items->map(static fn (ProcurementItem $i): string => "{$i->description} ({$i->input_quantity} {$i->input_unit})")->implode(', '),
                'total_amount' => (float) $p->total_amount,
                'amount_paid' => (float) $p->amount_paid,
                'balance_due' => (float) $p->balance_due,
                'payment_status' => $p->payment_status->value,
                'payment_status_label' => $p->payment_status->label(),
                'payments' => $p->payments->map(static fn ($pay): array => [
                    'id' => $pay->id,
                    'payment_date' => $pay->payment_date->toDateString(),
                    'amount' => (float) $pay->amount,
                    'method' => $pay->method->label(),
                    'reference' => $pay->reference,
                ])->values(),
            ]);

        $summaryQuery = Procurement::query()->whereIn('farm_id', $scopedFarmIds);

        return Inertia::render('procurements/Index', [
            'procurements' => $procurements,
            'filters' => [
                'farm_id' => $farmId,
                'payment_status' => $paymentStatus,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'summary' => [
                'total_purchases' => round((float) (clone $summaryQuery)->sum('total_amount'), 2),
                'total_paid' => round((float) (clone $summaryQuery)->sum('amount_paid'), 2),
                'total_owed' => round((float) (clone $summaryQuery)->sum('balance_due'), 2),
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->where('status', FarmStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'suppliers' => Supplier::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'category']),
            'inventoryItems' => InventoryItem::query()
                ->whereIn('farm_id', $accessibleFarmIds)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'farm_id', 'name', 'sku', 'category', 'base_unit', 'default_pack_unit', 'pack_weight_kg', 'unit_cost']),
            'paymentMethods' => array_map(
                static fn (PaymentMethod $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentMethod::cases(),
            ),
            'paymentStatuses' => array_map(
                static fn (PaymentStatus $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentStatus::cases(),
            ),
        ]);
    }

    public function store(ProcurementStoreRequest $request, CreateProcurementAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (! in_array((int) $validated['farm_id'], $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $procurement = $action->execute($validated, $user);

        return redirect()->back()->with('success', "Purchase {$procurement->reference} saved and stock updated.");
    }

    public function recordPayment(
        ProcurementPaymentStoreRequest $request,
        Procurement $procurement,
        RecordProcurementPaymentAction $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($procurement->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $action->execute($procurement, $request->validated(), $user);

        return redirect()->back()->with('success', 'Supplier payment recorded.');
    }
}
