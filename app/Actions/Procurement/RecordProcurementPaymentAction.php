<?php

namespace App\Actions\Procurement;

use App\Enums\PaymentStatus;
use App\Models\Procurement;
use App\Models\ProcurementPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordProcurementPaymentAction
{
    /**
     * Record a follow-up installment payment to a supplier for an open procurement bill.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Procurement $procurement, array $data, User $actor): ProcurementPayment
    {
        return DB::transaction(function () use ($procurement, $data, $actor): ProcurementPayment {
            /** @var Procurement $locked */
            $locked = Procurement::query()->whereKey($procurement->id)->lockForUpdate()->firstOrFail();

            $amount = round((float) $data['amount'], 2);
            $balanceDue = (float) $locked->balance_due;

            if ($amount <= 0 || $amount > $balanceDue) {
                throw ValidationException::withMessages([
                    'amount' => "Payment must be between ₦0.01 and ₦{$balanceDue}.",
                ]);
            }

            /** @var ProcurementPayment $payment */
            $payment = ProcurementPayment::query()->create([
                'procurement_id' => $locked->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            $newPaid = round((float) $locked->amount_paid + $amount, 2);
            $newBalance = max(0.0, round((float) $locked->total_amount - $newPaid, 2));

            $locked->update([
                'amount_paid' => $newPaid,
                'balance_due' => $newBalance,
                'payment_status' => $newBalance <= 0 ? PaymentStatus::Paid : PaymentStatus::Partial,
            ]);

            return $payment;
        });
    }
}
