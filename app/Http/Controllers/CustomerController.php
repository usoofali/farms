<?php

namespace App\Http\Controllers;

use App\Enums\CustomerType;
use App\Enums\SaleStatus;
use App\Http\Requests\CustomerStoreRequest;
use App\Http\Requests\CustomerUpdateRequest;
use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $type = $request->filled('customer_type') ? (string) $request->string('customer_type') : null;
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $customers = Customer::query()
            ->withCount([
                'eggBookings as open_bookings_count' => static function ($q): void {
                    $q->whereIn('status', ['queued', 'partially_fulfilled']);
                },
            ])
            ->withSum([
                'sales as total_sales_amount' => static function ($q): void {
                    $q->where('status', '!=', SaleStatus::Cancelled->value);
                },
            ], 'total_amount')
            ->withSum([
                'sales as outstanding_balance' => static function ($q): void {
                    $q->where('status', '!=', SaleStatus::Cancelled->value);
                },
            ], 'balance_due')
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($type !== null, static fn ($q) => $q->where('customer_type', $type))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'customer_type' => $customer->customer_type->value,
                'customer_type_label' => $customer->customer_type->label(),
                'credit_limit' => $customer->credit_limit !== null ? (float) $customer->credit_limit : null,
                'is_active' => $customer->is_active,
                'notes' => $customer->notes,
                'open_bookings_count' => (int) ($customer->open_bookings_count ?? 0),
                'total_sales_amount' => round((float) ($customer->total_sales_amount ?? 0), 2),
                'outstanding_balance' => round((float) ($customer->outstanding_balance ?? 0), 2),
            ]);

        return Inertia::render('customers/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => $search,
                'customer_type' => $type,
                'per_page' => $perPage,
            ],
            'customerTypes' => array_map(
                static fn (CustomerType $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                CustomerType::cases(),
            ),
            'summary' => [
                'total_customers' => Customer::query()->count(),
                'active_customers' => Customer::query()->where('is_active', true)->count(),
                'total_owed' => round((float) Sale::query()->where('status', '!=', SaleStatus::Cancelled->value)->sum('balance_due'), 2),
            ],
        ]);
    }

    public function store(CustomerStoreRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Customer::query()->create([
            ...$validated,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Customer added.');
    }

    public function update(CustomerUpdateRequest $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validated();

        $customer->update([
            ...$validated,
            'is_active' => (bool) ($validated['is_active'] ?? $customer->is_active),
        ]);

        return redirect()->back()->with('success', 'Customer details updated.');
    }
}
