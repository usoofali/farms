<?php

namespace App\Actions\Sales;

use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordSalePaymentAction
{
    /**
     * Record a full or partial payment against an existing sale invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Sale $sale, array $data, User $actor): SalePayment
    {
        return DB::transaction(function () use ($sale, $data, $actor): SalePayment {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($lockedSale->status === SaleStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'amount' => 'Cannot record payment on a cancelled invoice.',
                ]);
            }

            $amount = round((float) $data['amount'], 2);
            $balanceDue = (float) $lockedSale->balance_due;

            if ($amount <= 0 || $amount > $balanceDue) {
                throw ValidationException::withMessages([
                    'amount' => "Payment must be between ₦0.01 and ₦{$balanceDue}.",
                ]);
            }

            /** @var SalePayment $payment */
            $payment = SalePayment::query()->create([
                'sale_id' => $lockedSale->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            $newPaid = round((float) $lockedSale->amount_paid + $amount, 2);
            $newBalance = max(0.0, round((float) $lockedSale->total_amount - $newPaid, 2));

            $lockedSale->update([
                'amount_paid' => $newPaid,
                'balance_due' => $newBalance,
                'payment_status' => $newBalance <= 0 ? PaymentStatus::Paid : PaymentStatus::Partial,
            ]);

            return $payment;
        });
    }
}
