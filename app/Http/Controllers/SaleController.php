<?php

namespace App\Http\Controllers;

use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\ProcessSaleReturnAction;
use App\Actions\Sales\RecordSalePaymentAction;
use App\Enums\FarmStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PermissionName;
use App\Enums\SaleProductType;
use App\Enums\SaleReturnCondition;
use App\Enums\SaleStatus;
use App\Http\Requests\SalePaymentStoreRequest;
use App\Http\Requests\SaleReturnStoreRequest;
use App\Http\Requests\SaleStoreRequest;
use App\Models\Customer;
use App\Models\EggGrade;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\PoultryBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\EggBookingForecastService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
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

        $sales = Sale::query()
            ->with(['farm:id,code,name', 'customer:id,name', 'booking:id,booking_reference'])
            ->whereIn('farm_id', $scopedFarmIds)
            ->when($paymentStatus !== null, static fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('sale_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Sale $sale): array => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sale_date' => $sale->sale_date->toDateString(),
                'farm_name' => $sale->farm->name,
                'customer_name' => $sale->customer->name,
                'booking_reference' => $sale->booking?->booking_reference,
                'total_amount' => (float) $sale->total_amount,
                'amount_paid' => (float) $sale->amount_paid,
                'balance_due' => (float) $sale->balance_due,
                'payment_status' => $sale->payment_status->value,
                'payment_status_label' => $sale->payment_status->label(),
                'status' => $sale->status->value,
                'status_label' => $sale->status->label(),
                'reservation_override' => $sale->reservation_override,
            ]);

        $summaryQuery = Sale::query()
            ->whereIn('farm_id', $scopedFarmIds)
            ->where('status', '!=', SaleStatus::Cancelled->value);

        return Inertia::render('sales/Index', [
            'sales' => $sales,
            'filters' => [
                'farm_id' => $farmId,
                'payment_status' => $paymentStatus,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'summary' => [
                'total_sales' => round((float) (clone $summaryQuery)->sum('total_amount'), 2),
                'total_collected' => round((float) (clone $summaryQuery)->sum('amount_paid'), 2),
                'total_owed' => round((float) (clone $summaryQuery)->sum('balance_due'), 2),
                'unpaid_count' => (clone $summaryQuery)->where('balance_due', '>', 0)->count(),
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->where('status', FarmStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'paymentStatuses' => array_map(
                static fn (PaymentStatus $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentStatus::cases(),
            ),
        ]);
    }

    public function create(Request $request, EggBookingForecastService $forecastService): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $farms = Farm::query()
            ->whereIn('id', $accessibleFarmIds)
            ->where('status', FarmStatus::Active->value)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $grades = EggGrade::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'eggs_per_crate', 'is_saleable', 'default_crate_price']);

        $gradeOptions = $grades->map(static function (EggGrade $grade): array {
            $perCrate = max(1, $grade->eggs_per_crate);
            $cratePrice = (float) $grade->default_crate_price;

            return [
                'id' => $grade->id,
                'name' => $grade->name,
                'eggs_per_crate' => $grade->eggs_per_crate,
                'is_saleable' => $grade->is_saleable,
                'default_crate_price' => number_format($cratePrice, 2, '.', ''),
                'default_piece_price' => number_format(round($cratePrice / $perCrate, 2), 2, '.', ''),
            ];
        })->values();

        $stockMatrix = [];
        foreach ($farms as $farm) {
            foreach ($grades as $grade) {
                $eggsInStore = (int) (EggStockMovement::query()
                    ->where('farm_id', $farm->id)
                    ->where('egg_grade_id', $grade->id)
                    ->latest('id')
                    ->value('balance_after_eggs') ?? 0);

                $cratesInStore = round($eggsInStore / max(1, $grade->eggs_per_crate), 1);
                $reservedCrates = $grade->is_saleable
                    ? $forecastService->reservedCratesForFarmGrade($farm->id, $grade->id)
                    : 0;

                $stockMatrix["{$farm->id}-{$grade->id}"] = [
                    'eggs' => $eggsInStore,
                    'crates' => $cratesInStore,
                    'reserved_crates' => $reservedCrates,
                    'free_crates' => max(0.0, round($cratesInStore - $reservedCrates, 1)),
                ];
            }
        }

        $customers = Customer::query()
            ->withSum([
                'sales as outstanding_balance' => static function ($q): void {
                    $q->where('status', '!=', SaleStatus::Cancelled->value);
                },
            ], 'balance_due')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'customer_type', 'credit_limit'])
            ->map(static fn (Customer $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'credit_limit' => $c->credit_limit !== null ? (float) $c->credit_limit : null,
                'outstanding_balance' => round((float) ($c->outstanding_balance ?? 0), 2),
            ]);

        $batches = PoultryBatch::query()
            ->accessibleTo($user)
            ->where('current_population', '>', 0)
            ->orderBy('batch_code')
            ->get(['id', 'batch_code', 'origin_farm_id', 'stage']);

        return Inertia::render('sales/Create', [
            'farms' => $farms,
            'defaultFarmId' => $request->hasSession() ? $request->session()->get('active_farm_id') : ($farms->first()?->id),
            'customers' => $customers,
            'grades' => $gradeOptions,
            'stockMatrix' => $stockMatrix,
            'batches' => $batches,
            'canOverrideReservation' => $user->hasPermissionTo(PermissionName::BookingsOverrideReservation->value),
            'productTypes' => array_map(
                static fn (SaleProductType $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                SaleProductType::cases(),
            ),
            'paymentMethods' => array_map(
                static fn (PaymentMethod $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentMethod::cases(),
            ),
        ]);
    }

    public function store(SaleStoreRequest $request, CreateSaleAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (! in_array((int) $validated['farm_id'], $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $sale = $action->execute($validated, $user);

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', "Sale {$sale->invoice_number} recorded.");
    }

    public function show(Request $request, Sale $sale): Response
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($sale->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $sale->load([
            'farm:id,code,name,location',
            'customer:id,name,phone,email,address',
            'booking:id,booking_reference',
            'recorder:id,name',
            'items.grade:id,name,eggs_per_crate',
            'items.batch:id,batch_code',
            'items.returns',
            'payments.recorder:id,name',
            'returns.saleItem:id,description,unit',
            'returns.recorder:id,name',
        ]);

        return Inertia::render('sales/Show', [
            'sale' => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sale_date' => $sale->sale_date->toDateString(),
                'farm' => [
                    'id' => $sale->farm->id,
                    'name' => $sale->farm->name,
                    'code' => $sale->farm->code,
                    'location' => $sale->farm->location,
                ],
                'customer' => [
                    'id' => $sale->customer->id,
                    'name' => $sale->customer->name,
                    'phone' => $sale->customer->phone,
                    'email' => $sale->customer->email,
                    'address' => $sale->customer->address,
                ],
                'booking_reference' => $sale->booking?->booking_reference,
                'subtotal' => (float) $sale->subtotal,
                'discount_amount' => (float) $sale->discount_amount,
                'total_amount' => (float) $sale->total_amount,
                'amount_paid' => (float) $sale->amount_paid,
                'balance_due' => (float) $sale->balance_due,
                'payment_status' => $sale->payment_status->value,
                'payment_status_label' => $sale->payment_status->label(),
                'status' => $sale->status->value,
                'status_label' => $sale->status->label(),
                'reservation_override' => $sale->reservation_override,
                'reservation_override_reason' => $sale->reservation_override_reason,
                'notes' => $sale->notes,
                'recorded_by' => $sale->recorder->name,
                'items' => $sale->items->map(static function (SaleItem $item): array {
                    $returned = (float) $item->returns->sum('quantity');

                    return [
                        'id' => $item->id,
                        'product_type' => $item->product_type->value,
                        'product_type_label' => $item->product_type->label(),
                        'grade_name' => $item->grade?->name,
                        'batch_code' => $item->batch?->batch_code,
                        'description' => $item->description,
                        'unit' => $item->unit,
                        'quantity' => (float) $item->quantity,
                        'returned_quantity' => $returned,
                        'returnable_quantity' => max(0.0, round((float) $item->quantity - $returned, 2)),
                        'unit_price' => (float) $item->unit_price,
                        'line_total' => (float) $item->line_total,
                    ];
                })->values(),
                'payments' => $sale->payments->map(static fn (SalePayment $p): array => [
                    'id' => $p->id,
                    'payment_date' => $p->payment_date->toDateString(),
                    'amount' => (float) $p->amount,
                    'method' => $p->method->label(),
                    'reference' => $p->reference,
                    'notes' => $p->notes,
                    'recorded_by' => $p->recorder->name,
                ])->values(),
                'returns' => $sale->returns->map(static fn (SaleReturn $r): array => [
                    'id' => $r->id,
                    'return_date' => $r->return_date->toDateString(),
                    'item_description' => $r->saleItem->description,
                    'unit' => $r->saleItem->unit,
                    'quantity' => (float) $r->quantity,
                    'condition_label' => $r->condition->label(),
                    'refund_amount' => (float) $r->refund_amount,
                    'reason' => $r->reason,
                    'recorded_by' => $r->recorder->name,
                ])->values(),
            ],
            'paymentMethods' => array_map(
                static fn (PaymentMethod $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentMethod::cases(),
            ),
            'returnConditions' => array_map(
                static fn (SaleReturnCondition $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                SaleReturnCondition::cases(),
            ),
        ]);
    }

    public function recordPayment(SalePaymentStoreRequest $request, Sale $sale, RecordSalePaymentAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($sale->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $action->execute($sale, $request->validated(), $user);

        return redirect()->back()->with('success', 'Payment recorded.');
    }

    public function processReturn(SaleReturnStoreRequest $request, Sale $sale, ProcessSaleReturnAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($sale->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $action->execute($sale, $request->validated(), $user);

        return redirect()->back()->with('success', 'Customer return recorded.');
    }

    public function pdf(Request $request, Sale $sale): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($sale->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $sale->load([
            'farm:id,code,name,location',
            'customer:id,name,phone,email,address',
            'items',
            'payments',
        ]);

        $logoPath = public_path('logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;

        $pdf = Pdf::loadView('pdf.sale-invoice', [
            'sale' => $sale,
            'logoDataUri' => $logoDataUri,
        ]);

        $filename = "{$sale->invoice_number}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }
}
