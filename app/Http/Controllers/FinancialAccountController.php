<?php

namespace App\Http\Controllers;

use App\Actions\Finance\RecordFinancialTransactionAction;
use App\Actions\Finance\TransferBetweenAccountsAction;
use App\Enums\FarmStatus;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialTransactionType;
use App\Enums\SaleStatus;
use App\Http\Requests\FinancialAccountStoreRequest;
use App\Http\Requests\FinancialTransactionStoreRequest;
use App\Http\Requests\FinancialTransferStoreRequest;
use App\Models\Farm;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Procurement;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FinancialAccountController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();
        $accountFilter = $request->filled('financial_account_id') ? $request->integer('financial_account_id') : null;
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $accounts = FinancialAccount::query()
            ->with('farm:id,code,name')
            ->where(static function ($q) use ($accessibleFarmIds, $user): void {
                if ($user->hasAllFarmsAccess()) {
                    $q->whereNull('farm_id')->orWhereIn('farm_id', $accessibleFarmIds);
                } else {
                    $q->whereIn('farm_id', $accessibleFarmIds);
                }
            })
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->map(static fn (FinancialAccount $acc): array => [
                'id' => $acc->id,
                'farm_id' => $acc->farm_id,
                'farm_name' => $acc->farm !== null ? $acc->farm->name : 'Company Wide',
                'name' => $acc->name,
                'code' => $acc->code,
                'type' => $acc->type->value,
                'type_label' => $acc->type->label(),
                'bank_name' => $acc->bank_name,
                'account_number' => $acc->account_number,
                'current_balance' => (float) $acc->current_balance,
                'is_active' => $acc->is_active,
            ]);

        $accountIds = $accounts->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        $transactions = FinancialTransaction::query()
            ->with(['account:id,name,code', 'farm:id,name', 'recorder:id,name'])
            ->whereIn('financial_account_id', $accountIds)
            ->when($accountFilter !== null, static fn ($q) => $q->where('financial_account_id', $accountFilter))
            ->latest('transaction_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (FinancialTransaction $tx): array => [
                'id' => $tx->id,
                'reference' => $tx->reference,
                'transaction_date' => $tx->transaction_date->toDateString(),
                'account_name' => $tx->account->name,
                'farm_name' => $tx->farm !== null ? $tx->farm->name : 'Company Wide',
                'type' => $tx->type->value,
                'type_label' => $tx->type->label(),
                'is_credit' => $tx->type->isCredit(),
                'amount' => (float) $tx->amount,
                'balance_after' => (float) $tx->balance_after,
                'category' => $tx->category,
                'description' => $tx->description,
                'recorded_by' => $tx->recorder->name,
            ]);

        $totalCashAndBank = round((float) $accounts->sum('current_balance'), 2);
        $receivables = round((float) Sale::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('status', '!=', SaleStatus::Cancelled->value)
            ->sum('balance_due'), 2);
        $payables = round((float) Procurement::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->sum('balance_due'), 2);

        return Inertia::render('finance/Accounts', [
            'accounts' => $accounts,
            'transactions' => $transactions,
            'filters' => [
                'financial_account_id' => $accountFilter,
                'per_page' => $perPage,
            ],
            'summary' => [
                'total_cash_and_bank' => $totalCashAndBank,
                'customer_receivables' => $receivables,
                'supplier_payables' => $payables,
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->where('status', FarmStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'accountTypes' => array_map(
                static fn (FinancialAccountType $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                FinancialAccountType::cases(),
            ),
        ]);
    }

    public function storeAccount(FinancialAccountStoreRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (empty($validated['farm_id'])) {
            abort_unless($user->hasAllFarmsAccess(), 403, 'You do not have access to create company-wide accounts.');
        } elseif (! in_array((int) $validated['farm_id'], $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $opening = round((float) ($validated['opening_balance'] ?? 0), 2);

        DB::transaction(function () use ($validated, $opening, $user): void {
            /** @var FinancialAccount $account */
            $account = FinancialAccount::query()->create([
                'farm_id' => ! empty($validated['farm_id']) ? (int) $validated['farm_id'] : null,
                'name' => $validated['name'],
                'code' => strtoupper((string) $validated['code']),
                'type' => $validated['type'],
                'bank_name' => $validated['bank_name'] ?? null,
                'account_number' => $validated['account_number'] ?? null,
                'opening_balance' => $opening,
                'current_balance' => $opening,
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($opening > 0) {
                FinancialTransaction::query()->create([
                    'financial_account_id' => $account->id,
                    'farm_id' => $account->farm_id,
                    'reference' => sprintf('OPN-%s-%s', strtoupper($account->code), now()->format('YmdHis')),
                    'transaction_date' => now()->toDateString(),
                    'type' => FinancialTransactionType::OpeningBalance,
                    'amount' => $opening,
                    'balance_after' => $opening,
                    'category' => 'opening_balance',
                    'description' => "Starting balance for {$account->name}",
                    'recorded_by' => $user->id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Cash / bank account added.');
    }

    public function recordTransaction(
        FinancialTransactionStoreRequest $request,
        RecordFinancialTransactionAction $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        /** @var FinancialAccount $account */
        $account = FinancialAccount::query()->findOrFail((int) $validated['financial_account_id']);
        if ($account->farm_id === null) {
            abort_unless($user->hasAllFarmsAccess(), 403, 'You do not have access to company-wide accounts.');
        } elseif (! in_array($account->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm account.');
        }

        $tx = $action->execute($account, $validated, $user);

        return redirect()->back()->with('success', "Transaction {$tx->reference} saved.");
    }

    public function transfer(
        FinancialTransferStoreRequest $request,
        TransferBetweenAccountsAction $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        /** @var FinancialAccount $from */
        $from = FinancialAccount::query()->findOrFail((int) $validated['from_account_id']);
        /** @var FinancialAccount $to */
        $to = FinancialAccount::query()->findOrFail((int) $validated['to_account_id']);

        if (
            ($from->farm_id === null && ! $user->hasAllFarmsAccess())
            || ($from->farm_id !== null && ! in_array($from->farm_id, $user->accessibleFarmIds(), true))
            || ($to->farm_id !== null && ! in_array($to->farm_id, $user->accessibleFarmIds(), true))
        ) {
            abort(403, 'You do not have access to one of the selected accounts.');
        }

        $action->execute($from, $to, $validated, $user);

        return redirect()->back()->with('success', 'Moved ₦'.number_format((float) $validated['amount'], 2)." from {$from->name} to {$to->name}.");
    }
}
