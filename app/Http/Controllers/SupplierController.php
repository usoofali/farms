<?php

namespace App\Http\Controllers;

use App\Enums\SupplierCategory;
use App\Http\Requests\SupplierStoreRequest;
use App\Http\Requests\SupplierUpdateRequest;
use App\Models\Procurement;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $category = $request->filled('category') ? (string) $request->string('category') : null;
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $suppliers = Supplier::query()
            ->withSum('procurements as total_purchased', 'total_amount')
            ->withSum('procurements as outstanding_payables', 'balance_due')
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($category !== null, static fn ($q) => $q->where('category', $category))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'category' => $supplier->category->value,
                'category_label' => $supplier->category->label(),
                'is_active' => $supplier->is_active,
                'notes' => $supplier->notes,
                'total_purchased' => round((float) ($supplier->total_purchased ?? 0), 2),
                'outstanding_payables' => round((float) ($supplier->outstanding_payables ?? 0), 2),
            ]);

        return Inertia::render('suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => [
                'search' => $search,
                'category' => $category,
                'per_page' => $perPage,
            ],
            'categories' => array_map(
                static fn (SupplierCategory $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ],
                SupplierCategory::cases(),
            ),
            'summary' => [
                'total_suppliers' => Supplier::query()->count(),
                'active_suppliers' => Supplier::query()->where('is_active', true)->count(),
                'total_owed_to_suppliers' => round((float) Procurement::query()->sum('balance_due'), 2),
            ],
        ]);
    }

    public function store(SupplierStoreRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Supplier::query()->create([
            ...$validated,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Supplier added.');
    }

    public function update(SupplierUpdateRequest $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validated();

        $supplier->update([
            ...$validated,
            'is_active' => (bool) ($validated['is_active'] ?? $supplier->is_active),
        ]);

        return redirect()->back()->with('success', 'Supplier details updated.');
    }
}
