<?php

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferBetweenAccountsAction
{
    /**
     * Move money between two cash/bank accounts atomically using deterministic lock order.
     *
     * @param  array<string, mixed>  $data
     * @return array{out: FinancialTransaction, in: FinancialTransaction}
     */
    public function execute(FinancialAccount $from, FinancialAccount $to, array $data, User $actor): array
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages([
                'to_account_id' => 'Choose a different receiving account.',
            ]);
        }

        return DB::transaction(function () use ($from, $to, $data, $actor): array {
            $firstId = min($from->id, $to->id);
            $secondId = max($from->id, $to->id);

            $lockedFirst = FinancialAccount::query()->whereKey($firstId)->lockForUpdate()->firstOrFail();
            $lockedSecond = FinancialAccount::query()->whereKey($secondId)->lockForUpdate()->firstOrFail();

            $lockedFrom = $lockedFirst->id === $from->id ? $lockedFirst : $lockedSecond;
            $lockedTo = $lockedFirst->id === $to->id ? $lockedFirst : $lockedSecond;

            if (! $lockedFrom->is_active || ! $lockedTo->is_active) {
                throw ValidationException::withMessages([
                    'from_account_id' => 'Both accounts must be active to transfer funds.',
                ]);
            }

            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Transfer amount must be greater than zero.',
                ]);
            }

            $fromBalance = (float) $lockedFrom->current_balance;
            if ($amount > $fromBalance) {
                throw ValidationException::withMessages([
                    'amount' => "Not enough balance in {$lockedFrom->name} (available: ₦".number_format($fromBalance, 2).').',
                ]);
            }

            $newFromBalance = round($fromBalance - $amount, 2);
            $newToBalance = round((float) $lockedTo->current_balance + $amount, 2);

            $baseRef = sprintf('TRF-%s-%04d', now()->format('Ymd'), random_int(1000, 9999));
            while (FinancialTransaction::query()->where('reference', "{$baseRef}-OUT")->exists()) {
                $baseRef = sprintf('TRF-%s-%04d', now()->format('Ymd'), random_int(1000, 9999));
            }

            $txDate = $data['transaction_date'] ?? now()->toDateString();
            $notes = ! empty($data['description'])
                ? (string) $data['description']
                : "Transfer from {$lockedFrom->name} to {$lockedTo->name}";

            /** @var FinancialTransaction $outTx */
            $outTx = FinancialTransaction::query()->create([
                'financial_account_id' => $lockedFrom->id,
                'farm_id' => $lockedFrom->farm_id,
                'reference' => "{$baseRef}-OUT",
                'transaction_date' => $txDate,
                'type' => FinancialTransactionType::TransferOut,
                'amount' => $amount,
                'balance_after' => $newFromBalance,
                'category' => 'internal_transfer',
                'description' => $notes,
                'related_type' => FinancialAccount::class,
                'related_id' => $lockedTo->id,
                'recorded_by' => $actor->id,
            ]);

            /** @var FinancialTransaction $inTx */
            $inTx = FinancialTransaction::query()->create([
                'financial_account_id' => $lockedTo->id,
                'farm_id' => $lockedTo->farm_id,
                'reference' => "{$baseRef}-IN",
                'transaction_date' => $txDate,
                'type' => FinancialTransactionType::TransferIn,
                'amount' => $amount,
                'balance_after' => $newToBalance,
                'category' => 'internal_transfer',
                'description' => $notes,
                'related_type' => FinancialAccount::class,
                'related_id' => $lockedFrom->id,
                'recorded_by' => $actor->id,
            ]);

            $lockedFrom->update(['current_balance' => $newFromBalance]);
            $lockedTo->update(['current_balance' => $newToBalance]);

            return ['out' => $outTx, 'in' => $inTx];
        });
    }
}
