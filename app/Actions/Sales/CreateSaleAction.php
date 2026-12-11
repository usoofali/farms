<?php

namespace App\Actions\Sales;

use App\Enums\EggStockMovementType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PermissionName;
use App\Enums\SaleProductType;
use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\EggGrade;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\EggBookingForecastService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSaleAction
{
    public function __construct(
        private EggBookingForecastService $forecastService,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Record a customer sale, deduct egg stock with booking-reservation protection, and record payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): Sale
    {
        /** @var Sale $sale */
        $sale = DB::transaction(function () use ($data, $actor): Sale {
            /** @var Farm $farm */
            $farm = Farm::query()->findOrFail((int) $data['farm_id']);
            /** @var Customer $customer */
            $customer = Customer::query()->findOrFail((int) $data['customer_id']);

            $isBookingFulfillment = ! empty($data['egg_booking_id']);
            $wantsReservationOverride = ! empty($data['reservation_override']);
            $overrideReason = ! empty($data['reservation_override_reason'])
                ? (string) $data['reservation_override_reason']
                : null;

            /** @var list<array<string, mixed>> $items */
            $items = $data['items'];

            $subtotal = 0.0;
            $preparedLines = [];
            $eggCratesRequestedTotal = 0.0;
            $reservationUsed = false;

            foreach ($items as $line) {
                $productType = SaleProductType::from((string) $line['product_type']);
                $qty = (float) $line['quantity'];
                $unitPrice = (float) $line['unit_price'];
                $lineTotal = round($qty * $unitPrice, 2);
                $subtotal += $lineTotal;

                $quantityEggs = null;
                $eggGradeId = ! empty($line['egg_grade_id']) ? (int) $line['egg_grade_id'] : null;

                if ($productType === SaleProductType::Eggs && $eggGradeId !== null) {
                    /** @var EggGrade $grade */
                    $grade = EggGrade::query()->findOrFail($eggGradeId);
                    $unit = (string) ($line['unit'] ?? 'crate');
                    $quantityEggs = $unit === 'piece'
                        ? (int) round($qty)
                        : (int) round($qty * $grade->eggs_per_crate);

                    $currentEggs = (int) (EggStockMovement::query()
                        ->where('farm_id', $farm->id)
                        ->where('egg_grade_id', $grade->id)
                        ->lockForUpdate()
                        ->latest('id')
                        ->value('balance_after_eggs') ?? 0);

                    if ($quantityEggs > $currentEggs) {
                        throw ValidationException::withMessages([
                            'items' => "Not enough {$grade->name} eggs in {$farm->name} store ({$currentEggs} eggs available).",
                        ]);
                    }

                    if (! $isBookingFulfillment && $grade->is_saleable) {
                        $reservedGradeCrates = $this->forecastService->reservedCratesForFarmGrade($farm->id, $grade->id);
                        $availableAfterSaleCrates = ($currentEggs - $quantityEggs) / max(1, $grade->eggs_per_crate);

                        if ($reservedGradeCrates > 0 && $availableAfterSaleCrates < $reservedGradeCrates) {
                            $this->assertReservationOverride($actor, $wantsReservationOverride, $overrideReason, $grade->name);
                            $reservationUsed = true;
                        }

                        $eggCratesRequestedTotal += $quantityEggs / max(1, $grade->eggs_per_crate);
                    }
                }

                $preparedLines[] = [
                    'product_type' => $productType,
                    'egg_grade_id' => $eggGradeId,
                    'poultry_batch_id' => ! empty($line['poultry_batch_id']) ? (int) $line['poultry_batch_id'] : null,
                    'description' => (string) $line['description'],
                    'unit' => (string) ($line['unit'] ?? 'crate'),
                    'quantity' => $qty,
                    'quantity_eggs' => $quantityEggs,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            if (! $isBookingFulfillment && $eggCratesRequestedTotal > 0) {
                /** @var list<int> $saleableIds */
                $saleableIds = array_values(EggGrade::query()->where('is_saleable', true)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
                $totalSaleableCrates = $this->forecastService->currentSaleableStockCrates([$farm->id], $saleableIds);
                $totalFarmReserved = $this->forecastService->totalReservedCratesOnFarm($farm->id);

                if ($totalFarmReserved > 0 && ($totalSaleableCrates - $eggCratesRequestedTotal) < $totalFarmReserved) {
                    $this->assertReservationOverride($actor, $wantsReservationOverride, $overrideReason, 'saleable');
                    $reservationUsed = true;
                }
            }

            $discount = round((float) ($data['discount_amount'] ?? 0), 2);
            $totalAmount = max(0.0, round($subtotal - $discount, 2));
            $amountPaid = min($totalAmount, max(0.0, round((float) ($data['amount_paid'] ?? 0), 2)));
            $balanceDue = round($totalAmount - $amountPaid, 2);

            $paymentStatus = match (true) {
                $balanceDue <= 0 => PaymentStatus::Paid,
                $amountPaid > 0 => PaymentStatus::Partial,
                default => PaymentStatus::Unpaid,
            };

            $invoiceNumber = sprintf(
                'INV-%s-%s-%04d',
                strtoupper($farm->code),
                now()->format('Ymd'),
                Sale::query()->count() + 1,
            );

            while (Sale::query()->where('invoice_number', $invoiceNumber)->exists()) {
                $invoiceNumber = sprintf('INV-%s-%s-%04d', strtoupper($farm->code), now()->format('Ymd'), random_int(1000, 9999));
            }

            /** @var Sale $sale */
            $sale = Sale::query()->create([
                'invoice_number' => $invoiceNumber,
                'farm_id' => $farm->id,
                'customer_id' => $customer->id,
                'egg_booking_id' => $isBookingFulfillment ? (int) $data['egg_booking_id'] : null,
                'sale_date' => $data['sale_date'],
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $totalAmount,
                'amount_paid' => $amountPaid,
                'balance_due' => $balanceDue,
                'payment_status' => $paymentStatus,
                'status' => SaleStatus::Completed,
                'reservation_override' => $reservationUsed,
                'reservation_override_reason' => $reservationUsed ? $overrideReason : null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            foreach ($preparedLines as $line) {
                /** @var SaleItem $saleItem */
                $saleItem = SaleItem::query()->create([
                    'sale_id' => $sale->id,
                    ...$line,
                ]);

                if ($line['product_type'] === SaleProductType::Eggs && $line['egg_grade_id'] !== null && $line['quantity_eggs'] !== null) {
                    $prevBalance = (int) (EggStockMovement::query()
                        ->where('farm_id', $farm->id)
                        ->where('egg_grade_id', $line['egg_grade_id'])
                        ->lockForUpdate()
                        ->latest('id')
                        ->value('balance_after_eggs') ?? 0);

                    EggStockMovement::query()->create([
                        'farm_id' => $farm->id,
                        'egg_grade_id' => $line['egg_grade_id'],
                        'movement_date' => $data['sale_date'],
                        'type' => EggStockMovementType::SaleOut,
                        'quantity_eggs' => -$line['quantity_eggs'],
                        'balance_after_eggs' => $prevBalance - $line['quantity_eggs'],
                        'reference_type' => Sale::class,
                        'reference_id' => $sale->id,
                        'reason' => "Sale {$invoiceNumber}",
                        'recorded_by' => $actor->id,
                    ]);
                }
            }

            if ($amountPaid > 0) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'payment_date' => $data['sale_date'],
                    'amount' => $amountPaid,
                    'method' => $data['payment_method'] ?? PaymentMethod::Cash->value,
                    'reference' => $data['payment_reference'] ?? null,
                    'notes' => 'Payment at sale',
                    'recorded_by' => $actor->id,
                ]);
            }

            if (! $isBookingFulfillment && $eggCratesRequestedTotal > 0) {
                $this->forecastService->recalculateQueue();
            }

            return $sale->fresh(['items', 'payments', 'customer', 'farm']) ?? $sale;
        });

        if ($sale->reservation_override) {
            $reason = $sale->reservation_override_reason ?? 'No reason provided';

            $this->notifier->notifyFarmUsers(
                farmId: $sale->farm_id,
                permission: PermissionName::BookingsOverrideReservation->value,
                notification: new SystemEventNotification(
                    category: 'Reserved Egg Override',
                    title: "Reserved booking eggs sold on {$sale->invoice_number}",
                    message: "{$actor->name} sold eggs reserved for waiting customers to {$sale->customer->name}. Reason: {$reason}",
                    actionUrl: "/sales/{$sale->id}",
                    actionLabel: 'Inspect Sale',
                    farmName: $sale->farm->name,
                    severity: 'warning',
                ),
                excludeUserId: $actor->id,
            );
        }

        return $sale;
    }

    protected function assertReservationOverride(
        User $actor,
        bool $wantsOverride,
        ?string $reason,
        string $gradeLabel,
    ): void {
        if (! $wantsOverride || ! $actor->can(PermissionName::BookingsOverrideReservation->value)) {
            throw ValidationException::withMessages([
                'items' => "These {$gradeLabel} eggs are reserved for waiting customer bookings. Ask a Manager to override reservation or fulfill a booking instead.",
            ]);
        }

        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([
                'reservation_override_reason' => 'Please enter a reason for selling reserved booking eggs.',
            ]);
        }
    }
}
