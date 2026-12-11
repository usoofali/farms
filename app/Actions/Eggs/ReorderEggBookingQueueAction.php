<?php

namespace App\Actions\Eggs;

use App\Enums\BookingStatus;
use App\Enums\PermissionName;
use App\Models\EggBooking;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\AuditLogger;
use App\Services\EggBookingForecastService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;

class ReorderEggBookingQueueAction
{
    public function __construct(
        private EggBookingForecastService $forecastService,
        private AuditLogger $auditLogger,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Reorder active queue positions (audited) and recalculate ready dates.
     *
     * @param  list<int>  $orderedIds
     */
    public function execute(array $orderedIds, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($orderedIds, $actor, $reason): void {
            $position = 1;

            foreach ($orderedIds as $bookingId) {
                $booking = EggBooking::query()
                    ->whereKey((int) $bookingId)
                    ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
                    ->first();

                if ($booking === null) {
                    continue;
                }

                $oldPos = $booking->queue_position;
                if ($oldPos !== $position) {
                    $booking->update(['queue_position' => $position]);

                    $this->auditLogger->log(
                        action: 'reordered',
                        auditable: $booking,
                        oldValues: ['queue_position' => $oldPos],
                        newValues: ['queue_position' => $position],
                        reason: $reason ?? 'Manager priority adjustment',
                        farmId: $booking->farm_id,
                        userId: $actor->id,
                    );
                }

                $position++;
            }

            $this->forecastService->recalculateQueue();
        });

        $why = ! empty($reason) ? " Reason: {$reason}" : '';
        $this->notifier->notifyFarmUsers(
            farmId: null,
            permission: PermissionName::BookingsView->value,
            notification: new SystemEventNotification(
                category: 'Booking Queue Changed',
                title: 'Egg booking queue order updated',
                message: "{$actor->name} changed the customer egg pickup queue order.{$why}",
                actionUrl: '/bookings',
                actionLabel: 'View Queue',
                farmName: 'All Farms',
                severity: 'info',
            ),
            excludeUserId: $actor->id,
        );
    }
}
