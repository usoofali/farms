<?php

namespace App\Http\Controllers;

use App\Actions\Eggs\CreateEggBookingAction;
use App\Actions\Eggs\FulfillEggBookingAction;
use App\Actions\Eggs\ReorderEggBookingQueueAction;
use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\FarmStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Http\Requests\EggBookingFulfillRequest;
use App\Http\Requests\EggBookingReorderRequest;
use App\Http\Requests\EggBookingStoreRequest;
use App\Models\Customer;
use App\Models\EggBooking;
use App\Models\EggBookingDeposit;
use App\Models\EggGrade;
use App\Models\Farm;
use App\Models\User;
use App\Notifications\CustomerBookingNotification;
use App\Notifications\SystemEventNotification;
use App\Services\EggBookingForecastService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EggBookingController extends Controller
{
    public function index(Request $request, EggBookingForecastService $forecastService): Response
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

        $statusFilter = $request->filled('status') ? (string) $request->string('status') : null;
        $search = trim((string) $request->string('search'));
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $openQueue = EggBooking::query()
            ->with(['farm:id,code,name', 'customer:id,name,phone', 'grade:id,name,default_crate_price', 'deposits'])
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where(static function ($q) use ($accessibleFarmIds): void {
                $q->where('fulfillment_scope', BookingScope::Pooled->value)
                    ->orWhereIn('farm_id', $accessibleFarmIds);
            })
            ->orderBy('queue_position')
            ->orderBy('id')
            ->get()
            ->map(fn (EggBooking $booking): array => $this->formatBooking($booking));

        $bookings = EggBooking::query()
            ->with(['farm:id,code,name', 'customer:id,name,phone', 'grade:id,name,default_crate_price', 'deposits'])
            ->where(static function ($q) use ($scopedFarmIds): void {
                $q->where('fulfillment_scope', BookingScope::Pooled->value)
                    ->orWhereIn('farm_id', $scopedFarmIds);
            })
            ->when($statusFilter !== null, static fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('booking_reference', 'like', "%{$search}%")
                        ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByRaw("CASE WHEN status IN ('queued', 'partially_fulfilled') THEN 0 ELSE 1 END")
            ->orderBy('queue_position')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (EggBooking $booking): array => $this->formatBooking($booking));

        $grades = EggGrade::query()
            ->where('is_active', true)
            ->where('is_saleable', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'eggs_per_crate', 'default_crate_price']);

        /** @var list<int> $gradeIds */
        $gradeIds = array_values($grades->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        $currentSaleableCrates = $forecastService->currentSaleableStockCrates($scopedFarmIds, $gradeIds);
        $totalReservedCrates = (int) EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where(static function ($q) use ($scopedFarmIds): void {
                $q->where('fulfillment_scope', BookingScope::Pooled->value)
                    ->orWhereIn('farm_id', $scopedFarmIds);
            })
            ->sum('crates_remaining');

        $atRiskCount = EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where('is_at_risk', true)
            ->count();

        return Inertia::render('bookings/Index', [
            'openQueue' => $openQueue,
            'bookings' => $bookings,
            'filters' => [
                'farm_id' => $farmId,
                'status' => $statusFilter,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'summary' => [
                'open_bookings_count' => $openQueue->count(),
                'total_reserved_crates' => $totalReservedCrates,
                'current_saleable_crates' => round($currentSaleableCrates, 1),
                'at_risk_count' => $atRiskCount,
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->where('status', FarmStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'customers' => Customer::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'customer_type']),
            'grades' => $grades,
            'scopes' => array_map(
                static fn (BookingScope $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                BookingScope::cases(),
            ),
            'statuses' => array_map(
                static fn (BookingStatus $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                BookingStatus::cases(),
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

    public function simulate(Request $request, EggBookingForecastService $forecastService): JsonResponse
    {
        $validated = $request->validate([
            'fulfillment_scope' => ['required', Rule::enum(BookingScope::class)],
            'farm_id' => ['nullable', 'integer', 'exists:farms,id'],
            'egg_grade_id' => ['nullable', 'integer', 'exists:egg_grades,id'],
            'crates_ordered' => ['required', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $scope = BookingScope::from((string) $validated['fulfillment_scope']);
        if ($scope === BookingScope::Pooled && ! $user->hasAllFarmsAccess()) {
            abort(403, 'You do not have access to pooled multi-farm bookings.');
        }

        $farmId = $scope === BookingScope::SingleFarm && ! empty($validated['farm_id'])
            ? (int) $validated['farm_id']
            : null;

        if ($farmId !== null && ! in_array($farmId, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $estimate = $forecastService->simulateOrder(
            farmId: $farmId,
            scope: $scope,
            eggGradeId: ! empty($validated['egg_grade_id']) ? (int) $validated['egg_grade_id'] : null,
            cratesOrdered: (int) $validated['crates_ordered'],
        );

        return response()->json($estimate);
    }

    public function store(EggBookingStoreRequest $request, CreateEggBookingAction $action): RedirectResponse
    {
        $validated = $request->validated();
        /** @var User $user */
        $user = $request->user();

        $scope = BookingScope::from((string) ($validated['fulfillment_scope'] ?? BookingScope::SingleFarm->value));
        if ($scope === BookingScope::Pooled && ! $user->hasAllFarmsAccess()) {
            abort(403, 'You do not have access to pooled multi-farm bookings.');
        }

        if (
            $scope === BookingScope::SingleFarm
            && ! empty($validated['farm_id'])
            && ! in_array((int) $validated['farm_id'], $user->accessibleFarmIds(), true)
        ) {
            abort(403, 'You do not have access to the selected farm.');
        }

        if (($validated['promised_date'] ?? '') === '') {
            unset($validated['promised_date']);
        }

        $booking = $action->execute($validated, $user);

        return redirect()->back()->with('success', "Booking {$booking->booking_reference} added to queue (ready around {$booking->safe_promised_date->toDateString()}).");
    }

    public function fulfill(EggBookingFulfillRequest $request, EggBooking $eggBooking, FulfillEggBookingAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeBookingAccess($user, $eggBooking);

        if ($request->filled('farm_id')) {
            abort_unless($user->canAccessFarm($request->integer('farm_id')), 403);
        }

        $sale = $action->execute($eggBooking, $request->validated(), $user);

        return redirect()->back()->with('success', "Pickup recorded on invoice {$sale->invoice_number}.");
    }

    public function reorder(EggBookingReorderRequest $request, ReorderEggBookingQueueAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        /** @var list<int> $orderedIds */
        $orderedIds = array_map(static fn (mixed $id): int => (int) $id, $validated['ordered_ids']);

        $bookings = EggBooking::query()->whereIn('id', $orderedIds)->get(['id', 'farm_id', 'fulfillment_scope']);
        foreach ($bookings as $booking) {
            $this->authorizeBookingAccess($user, $booking);
        }

        $action->execute($orderedIds, $user, $validated['reason'] ?? null);

        return redirect()->back()->with('success', 'Booking queue order updated and ready dates recalculated.');
    }

    public function cancel(
        Request $request,
        EggBooking $eggBooking,
        EggBookingForecastService $forecastService,
        FarmNotificationService $notifier,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeBookingAccess($user, $eggBooking);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $cancelled = DB::transaction(function () use ($eggBooking, $validated, $user, $forecastService): bool {
            /** @var EggBooking $locked */
            $locked = EggBooking::query()->whereKey($eggBooking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [BookingStatus::Queued, BookingStatus::PartiallyFulfilled], true)) {
                return false;
            }

            $refundCredit = $locked->availableDepositCredit();
            if ($refundCredit > 0) {
                EggBookingDeposit::query()->create([
                    'egg_booking_id' => $locked->id,
                    'type' => BookingDepositType::Refund,
                    'amount' => $refundCredit,
                    'method' => PaymentMethod::Cash,
                    'notes' => ! empty($validated['reason'])
                        ? "Booking cancelled: {$validated['reason']}"
                        : 'Booking cancelled and deposit released',
                    'recorded_by' => $user->id,
                ]);
            }

            $cancelNote = ! empty($validated['reason']) ? "Cancelled: {$validated['reason']}" : null;
            $locked->update([
                'status' => BookingStatus::Cancelled,
                'crates_remaining' => 0,
                'is_at_risk' => false,
                'notes' => trim(($locked->notes ?? '').($cancelNote ? "\n{$cancelNote}" : '')) ?: null,
            ]);

            $forecastService->recalculateQueue();

            return true;
        });

        if ($cancelled) {
            $eggBooking->loadMissing(['customer:id,name,email', 'farm:id,name']);
            $farmLabel = $eggBooking->farm->name ?? 'All Farms (Pooled)';
            $reasonText = ! empty($validated['reason']) ? " Reason: {$validated['reason']}" : '';

            $notifier->notifyFarmUsers(
                farmId: $eggBooking->farm_id,
                permission: PermissionName::BookingsView->value,
                notification: new SystemEventNotification(
                    category: 'Booking Cancelled',
                    title: "Booking {$eggBooking->booking_reference} cancelled",
                    message: "{$user->name} cancelled {$eggBooking->customer->name}'s egg booking.{$reasonText}",
                    actionUrl: '/bookings',
                    actionLabel: 'View Bookings',
                    farmName: $farmLabel,
                    severity: 'warning',
                ),
                excludeUserId: $user->id,
            );

            $notifier->notifyCustomerEmail(
                $eggBooking->customer->email,
                new CustomerBookingNotification(
                    subjectLine: "Egg Booking Cancelled ({$eggBooking->booking_reference})",
                    customerName: $eggBooking->customer->name,
                    headline: "Your egg booking {$eggBooking->booking_reference} has been cancelled.",
                    bodyLine: "If you paid any unused deposit, please contact {$farmLabel} for your refund or next order.",
                    extraLine: ! empty($validated['reason']) ? "Note: {$validated['reason']}" : null,
                ),
            );
        }

        return redirect()->back()->with('success', "Booking {$eggBooking->booking_reference} cancelled.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formatBooking(EggBooking $booking): array
    {
        $depositBalance = 0.0;
        foreach ($booking->deposits as $dep) {
            if ($dep->type === BookingDepositType::Deposit) {
                $depositBalance += (float) $dep->amount;
            } else {
                $depositBalance -= (float) $dep->amount;
            }
        }

        return [
            'id' => $booking->id,
            'booking_reference' => $booking->booking_reference,
            'fulfillment_scope' => $booking->fulfillment_scope->value,
            'fulfillment_scope_label' => $booking->fulfillment_scope->label(),
            'farm_id' => $booking->farm_id,
            'farm_name' => $booking->farm !== null ? $booking->farm->name : 'All Farms (Pooled)',
            'customer_id' => $booking->customer_id,
            'customer_name' => $booking->customer->name,
            'customer_phone' => $booking->customer->phone,
            'egg_grade_id' => $booking->egg_grade_id,
            'grade_name' => $booking->grade !== null ? $booking->grade->name : 'Fresh Eggs',
            'default_crate_price' => $booking->agreed_crate_price !== null
                ? (float) $booking->agreed_crate_price
                : ($booking->grade !== null ? (float) $booking->grade->default_crate_price : null),
            'crates_ordered' => $booking->crates_ordered,
            'crates_fulfilled' => $booking->crates_fulfilled,
            'crates_remaining' => $booking->crates_remaining,
            'queue_position' => $booking->queue_position,
            'projected_ready_date' => $booking->projected_ready_date->toDateString(),
            'safe_promised_date' => $booking->safe_promised_date->toDateString(),
            'promised_date' => $booking->promised_date->toDateString(),
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'is_at_risk' => $booking->is_at_risk,
            'deposit_credit' => max(0.0, round($depositBalance, 2)),
            'notes' => $booking->notes,
        ];
    }

    private function authorizeBookingAccess(User $user, EggBooking $booking): void
    {
        if ($booking->farm_id === null || $booking->fulfillment_scope === BookingScope::Pooled) {
            abort_unless($user->hasAllFarmsAccess(), 403, 'You do not have access to pooled multi-farm bookings.');

            return;
        }

        abort_unless($user->canAccessFarm($booking->farm_id), 403, 'You do not have access to this farm.');
    }
}
