<?php

namespace App\Actions\Eggs;

use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\RecordSalePaymentAction;
use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\SaleProductType;
use App\Models\EggBooking;
use App\Models\EggBookingDeposit;
use App\Models\EggBookingFulfillment;
use App\Models\EggGrade;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\CustomerBookingNotification;
use App\Notifications\SystemEventNotification;
use App\Services\EggBookingForecastService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FulfillEggBookingAction
{
    public function __construct(
        private CreateSaleAction $createSale,
        private RecordSalePaymentAction $recordPayment,
        private EggBookingForecastService $forecastService,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Fulfill all or part of a queued egg booking by creating a linked Sale and applying deposit credit.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(EggBooking $booking, array $data, User $actor): Sale
    {
        /** @var Sale $sale */
        $sale = DB::transaction(function () use ($booking, $data, $actor): Sale {
            /** @var EggBooking $lockedBooking */
            $lockedBooking = EggBooking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedBooking->status, [BookingStatus::Queued, BookingStatus::PartiallyFulfilled], true)) {
                throw ValidationException::withMessages([
                    'booking' => 'Only open bookings can be fulfilled.',
                ]);
            }

            $cratesToFulfill = (int) $data['crates_to_fulfill'];
            if ($cratesToFulfill <= 0 || $cratesToFulfill > $lockedBooking->crates_remaining) {
                throw ValidationException::withMessages([
                    'crates_to_fulfill' => "Pickup crates must be between 1 and {$lockedBooking->crates_remaining}.",
                ]);
            }

            $farmId = $lockedBooking->fulfillment_scope === BookingScope::SingleFarm && $lockedBooking->farm_id !== null
                ? $lockedBooking->farm_id
                : (int) ($data['farm_id'] ?? 0);

            if ($farmId <= 0) {
                throw ValidationException::withMessages([
                    'farm_id' => 'Please select which farm is fulfilling this pickup.',
                ]);
            }

            $eggGradeId = $lockedBooking->egg_grade_id ?? (int) ($data['egg_grade_id'] ?? 0);
            if ($eggGradeId <= 0) {
                throw ValidationException::withMessages([
                    'egg_grade_id' => 'Please select the egg type being picked up.',
                ]);
            }

            /** @var EggGrade $grade */
            $grade = EggGrade::query()->findOrFail($eggGradeId);
            $unitPrice = isset($data['unit_price']) && $data['unit_price'] !== ''
                ? (float) $data['unit_price']
                : (float) ($lockedBooking->agreed_crate_price ?? $grade->default_crate_price);

            $sale = $this->createSale->execute([
                'farm_id' => $farmId,
                'customer_id' => $lockedBooking->customer_id,
                'egg_booking_id' => $lockedBooking->id,
                'sale_date' => $data['fulfillment_date'] ?? now()->toDateString(),
                'discount_amount' => (float) ($data['discount_amount'] ?? 0),
                'notes' => "Booking {$lockedBooking->booking_reference} pickup",
                'items' => [
                    [
                        'product_type' => SaleProductType::Eggs->value,
                        'egg_grade_id' => $grade->id,
                        'description' => "{$grade->name} Eggs (Crate)",
                        'unit' => 'crate',
                        'quantity' => $cratesToFulfill,
                        'unit_price' => $unitPrice,
                    ],
                ],
                'amount_paid' => (float) ($data['amount_paid'] ?? 0),
                'payment_method' => $data['payment_method'] ?? PaymentMethod::Cash->value,
                'payment_reference' => $data['payment_reference'] ?? null,
            ], $actor);

            // Auto-apply available advance deposit credit to the newly created invoice balance
            $availableCredit = $lockedBooking->availableDepositCredit();
            $remainingBalance = (float) $sale->fresh()->balance_due;

            if ($availableCredit > 0 && $remainingBalance > 0) {
                $applyAmount = min($availableCredit, $remainingBalance);

                $this->recordPayment->execute($sale, [
                    'payment_date' => $data['fulfillment_date'] ?? now()->toDateString(),
                    'amount' => $applyAmount,
                    'method' => PaymentMethod::Cash->value,
                    'reference' => "DEP-{$lockedBooking->booking_reference}",
                    'notes' => 'Advance booking deposit applied',
                ], $actor);

                EggBookingDeposit::query()->create([
                    'egg_booking_id' => $lockedBooking->id,
                    'sale_id' => $sale->id,
                    'type' => BookingDepositType::AppliedToSale,
                    'amount' => $applyAmount,
                    'method' => PaymentMethod::Cash,
                    'reference' => $sale->invoice_number,
                    'notes' => 'Applied automatically on pickup',
                    'recorded_by' => $actor->id,
                ]);
            }

            EggBookingFulfillment::query()->create([
                'egg_booking_id' => $lockedBooking->id,
                'sale_id' => $sale->id,
                'farm_id' => $farmId,
                'egg_grade_id' => $grade->id,
                'crates_fulfilled' => $cratesToFulfill,
                'eggs_fulfilled' => $cratesToFulfill * $grade->eggs_per_crate,
                'fulfilled_at' => now(),
            ]);

            $newFulfilled = $lockedBooking->crates_fulfilled + $cratesToFulfill;
            $newRemaining = $lockedBooking->crates_remaining - $cratesToFulfill;

            $lockedBooking->update([
                'crates_fulfilled' => $newFulfilled,
                'crates_remaining' => $newRemaining,
                'status' => $newRemaining === 0 ? BookingStatus::Fulfilled : BookingStatus::PartiallyFulfilled,
            ]);

            $this->forecastService->recalculateQueue();

            return $sale->fresh(['items', 'payments', 'customer', 'farm']) ?? $sale;
        });

        $updatedBooking = $booking->fresh();
        $remaining = $updatedBooking !== null ? $updatedBooking->crates_remaining : 0;
        $cratesPicked = (int) $data['crates_to_fulfill'];

        $this->notifier->notifyFarmUsers(
            farmId: $sale->farm_id,
            permission: PermissionName::BookingsView->value,
            notification: new SystemEventNotification(
                category: 'Booking Pickup',
                title: "Booking {$booking->booking_reference} pickup recorded",
                message: "{$sale->customer->name} collected {$cratesPicked} crate(s) on invoice {$sale->invoice_number}. {$remaining} crate(s) left.",
                actionUrl: "/sales/{$sale->id}",
                actionLabel: 'View Invoice',
                farmName: $sale->farm->name,
                severity: 'info',
            ),
            excludeUserId: $actor->id,
        );

        $this->notifier->notifyCustomerEmail(
            $sale->customer->email,
            new CustomerBookingNotification(
                subjectLine: "Egg Pickup Receipt ({$sale->invoice_number})",
                customerName: $sale->customer->name,
                headline: "Pickup recorded for booking {$booking->booking_reference}.",
                bodyLine: "Crates collected: {$cratesPicked}. Invoice: {$sale->invoice_number}. Total: ₦".number_format((float) $sale->total_amount, 2).'. Balance owed: ₦'.number_format((float) $sale->balance_due, 2).'.',
                extraLine: $remaining > 0 ? "Remaining crates on your booking: {$remaining}." : 'Your booking is now complete.',
            ),
        );

        return $sale;
    }
}
