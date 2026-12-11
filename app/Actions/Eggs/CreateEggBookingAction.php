<?php

namespace App\Actions\Eggs;

use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Models\EggBooking;
use App\Models\EggBookingDeposit;
use App\Models\Farm;
use App\Models\User;
use App\Notifications\CustomerBookingNotification;
use App\Notifications\SystemEventNotification;
use App\Services\EggBookingForecastService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;

class CreateEggBookingAction
{
    public function __construct(
        private EggBookingForecastService $forecastService,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Place a customer egg booking into the FIFO queue with optional advance deposit.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): EggBooking
    {
        /** @var EggBooking $booking */
        $booking = DB::transaction(function () use ($data, $actor): EggBooking {
            $scope = BookingScope::from((string) ($data['fulfillment_scope'] ?? BookingScope::SingleFarm->value));
            $farmId = $scope === BookingScope::SingleFarm && ! empty($data['farm_id'])
                ? (int) $data['farm_id']
                : null;
            $eggGradeId = ! empty($data['egg_grade_id']) ? (int) $data['egg_grade_id'] : null;
            $cratesOrdered = (int) $data['crates_ordered'];

            $estimate = $this->forecastService->simulateOrder(
                farmId: $farmId,
                scope: $scope,
                eggGradeId: $eggGradeId,
                cratesOrdered: $cratesOrdered,
            );

            $farmCode = 'ALL';
            if ($farmId !== null) {
                $farmCode = strtoupper(Farm::query()->findOrFail($farmId)->code);
            }

            $reference = sprintf(
                'BK-%s-%s-%03d',
                $farmCode,
                now()->format('Ymd'),
                EggBooking::query()->count() + 1,
            );

            while (EggBooking::query()->where('booking_reference', $reference)->exists()) {
                $reference = sprintf('BK-%s-%s-%04d', $farmCode, now()->format('Ymd'), random_int(1000, 9999));
            }

            $nextPos = ((int) (EggBooking::query()
                ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
                ->max('queue_position') ?? 0)) + 1;

            /** @var EggBooking $booking */
            $booking = EggBooking::query()->create([
                'booking_reference' => $reference,
                'farm_id' => $farmId,
                'fulfillment_scope' => $scope,
                'customer_id' => (int) $data['customer_id'],
                'egg_grade_id' => $eggGradeId,
                'crates_ordered' => $cratesOrdered,
                'crates_fulfilled' => 0,
                'crates_remaining' => $cratesOrdered,
                'agreed_crate_price' => isset($data['agreed_crate_price']) && $data['agreed_crate_price'] !== ''
                    ? (float) $data['agreed_crate_price']
                    : null,
                'queue_position' => $nextPos,
                'projected_ready_date' => $estimate['projected_ready_date'],
                'safe_promised_date' => $estimate['safe_promised_date'],
                'promised_date' => $data['promised_date'] ?? $estimate['safe_promised_date'],
                'status' => BookingStatus::Queued,
                'is_at_risk' => false,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            $depositAmount = isset($data['deposit_amount']) ? (float) $data['deposit_amount'] : 0.0;
            if ($depositAmount > 0) {
                EggBookingDeposit::query()->create([
                    'egg_booking_id' => $booking->id,
                    'type' => BookingDepositType::Deposit,
                    'amount' => $depositAmount,
                    'method' => $data['deposit_method'] ?? PaymentMethod::Cash->value,
                    'reference' => $data['deposit_reference'] ?? null,
                    'notes' => 'Advance deposit at booking',
                    'recorded_by' => $actor->id,
                ]);
            }

            $this->forecastService->recalculateQueue();

            return $booking->fresh(['customer', 'farm', 'grade', 'deposits']) ?? $booking;
        });

        $farmLabel = $booking->farm !== null ? $booking->farm->name : 'All Farms (Pooled)';
        $gradeLabel = $booking->grade !== null ? $booking->grade->name : 'Any Good Eggs';
        $promised = $booking->promised_date->toDateString();

        $this->notifier->notifyFarmUsers(
            farmId: $booking->farm_id,
            permission: PermissionName::BookingsView->value,
            notification: new SystemEventNotification(
                category: 'New Egg Booking',
                title: "New booking {$booking->booking_reference}: {$booking->crates_ordered} crates",
                message: "{$booking->customer->name} booked {$booking->crates_ordered} crates ({$gradeLabel}) at queue #{$booking->queue_position}. Promised pickup date: {$promised}.",
                actionUrl: '/bookings',
                actionLabel: 'Open Booking Queue',
                farmName: $farmLabel,
                severity: 'info',
            ),
            excludeUserId: $actor->id,
        );

        $this->notifier->notifyCustomerEmail(
            $booking->customer->email,
            new CustomerBookingNotification(
                subjectLine: "Egg Booking Confirmed ({$booking->booking_reference})",
                customerName: $booking->customer->name,
                headline: "Your egg booking {$booking->booking_reference} has been saved.",
                bodyLine: "Order: {$booking->crates_ordered} crates ({$gradeLabel}) from {$farmLabel}. Expected pickup date: {$promised}.",
                extraLine: 'We will notify you once your eggs are ready for pickup.',
            ),
        );

        return $booking;
    }
}
