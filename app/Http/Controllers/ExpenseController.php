<?php

namespace App\Http\Controllers;

use App\Enums\FarmStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\ExpenseStoreRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Farm;
use App\Models\PoultryBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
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

        $categoryId = $request->filled('expense_category_id') ? $request->integer('expense_category_id') : null;
        $search = trim((string) $request->string('search'));
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $expenses = Expense::query()
            ->with(['farm:id,code,name', 'category:id,name', 'batch:id,batch_code', 'recorder:id,name'])
            ->whereIn('farm_id', $scopedFarmIds)
            ->when($categoryId !== null, static fn ($q) => $q->where('expense_category_id', $categoryId))
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('description', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%");
                });
            })
            ->latest('expense_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Expense $expense): array => [
                'id' => $expense->id,
                'reference' => $expense->reference,
                'expense_date' => $expense->expense_date->toDateString(),
                'farm_name' => $expense->farm->name,
                'category_name' => $expense->category->name,
                'batch_code' => $expense->batch?->batch_code,
                'description' => $expense->description,
                'vendor_name' => $expense->vendor_name,
                'amount' => (float) $expense->amount,
                'payment_method' => $expense->payment_method->label(),
                'recorded_by' => $expense->recorder->name,
            ]);

        $monthStart = now()->startOfMonth()->toDateString();

        return Inertia::render('finance/Expenses', [
            'expenses' => $expenses,
            'filters' => [
                'farm_id' => $farmId,
                'expense_category_id' => $categoryId,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'summary' => [
                'total_this_month' => round((float) Expense::query()
                    ->whereIn('farm_id', $scopedFarmIds)
                    ->whereDate('expense_date', '>=', $monthStart)
                    ->sum('amount'), 2),
                'total_all_time' => round((float) Expense::query()
                    ->whereIn('farm_id', $scopedFarmIds)
                    ->sum('amount'), 2),
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->where('status', FarmStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'batches' => PoultryBatch::query()
                ->accessibleTo($user)
                ->where('current_population', '>', 0)
                ->orderBy('batch_code')
                ->get(['id', 'batch_code', 'origin_farm_id']),
            'paymentMethods' => array_map(
                static fn (PaymentMethod $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                PaymentMethod::cases(),
            ),
        ]);
    }

    public function store(ExpenseStoreRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        /** @var Farm $farm */
        $farm = Farm::query()->findOrFail((int) $validated['farm_id']);
        if (! in_array($farm->id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $reference = sprintf(
            'EXP-%s-%s-%04d',
            strtoupper($farm->code),
            now()->format('Ymd'),
            Expense::query()->count() + 1,
        );

        while (Expense::query()->where('reference', $reference)->exists()) {
            $reference = sprintf('EXP-%s-%s-%04d', strtoupper($farm->code), now()->format('Ymd'), random_int(1000, 9999));
        }

        Expense::query()->create([
            'reference' => $reference,
            'farm_id' => $farm->id,
            'expense_category_id' => (int) $validated['expense_category_id'],
            'poultry_batch_id' => ! empty($validated['poultry_batch_id']) ? (int) $validated['poultry_batch_id'] : null,
            'expense_date' => $validated['expense_date'],
            'description' => $validated['description'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'vendor_name' => $validated['vendor_name'] ?? null,
            'recorded_by' => $user->id,
        ]);

        return redirect()->back()->with('success', "Expense {$reference} saved.");
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! in_array($expense->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this farm.');
        }

        $ref = $expense->reference;
        $expense->delete();

        return redirect()->back()->with('success', "Expense {$ref} removed.");
    }
}
