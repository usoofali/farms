<?php

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordFinancialTransactionAction
{
    /**
     * Record a cash/bank inflow or outflow inside a row-locked transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(FinancialAccount $account, array $data, User $actor): FinancialTransaction
    {
        return DB::transaction(function () use ($account, $data, $actor): FinancialTransaction {
            /** @var FinancialAccount $locked */
            $locked = FinancialAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_active) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'This account is inactive and cannot record transactions.',
                ]);
            }

            $type = FinancialTransactionType::from((string) $data['type']);
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Amount must be greater than zero.',
                ]);
            }

            $currentBalance = (float) $locked->current_balance;
            $newBalance = $type->isCredit()
                ? round($currentBalance + $amount, 2)
                : round($currentBalance - $amount, 2);

            if ($newBalance < 0) {
                throw ValidationException::withMessages([
                    'amount' => "Not enough balance in {$locked->name} (current balance: ₦".number_format($currentBalance, 2).').',
                ]);
            }

            $reference = sprintf(
                'FIN-%s-%s-%04d',
                strtoupper($locked->code),
                now()->format('Ymd'),
                FinancialTransaction::query()->count() + 1,
            );

            while (FinancialTransaction::query()->where('reference', $reference)->exists()) {
                $reference = sprintf('FIN-%s-%s-%04d', strtoupper($locked->code), now()->format('Ymd'), random_int(1000, 9999));
            }

            /** @var FinancialTransaction $transaction */
            $transaction = FinancialTransaction::query()->create([
                'financial_account_id' => $locked->id,
                'farm_id' => ! empty($data['farm_id']) ? (int) $data['farm_id'] : $locked->farm_id,
                'reference' => $reference,
                'transaction_date' => $data['transaction_date'] ?? now()->toDateString(),
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'category' => (string) ($data['category'] ?? 'general'),
                'description' => (string) $data['description'],
                'related_type' => $data['related_type'] ?? null,
                'related_id' => ! empty($data['related_id']) ? (int) $data['related_id'] : null,
                'recorded_by' => $actor->id,
            ]);

            $locked->update([
                'current_balance' => $newBalance,
            ]);

            return $transaction;
        });
    }
}
