<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\RecordInventoryTransactionAction;
use App\Enums\ApprovalStatus;
use App\Enums\FeedStage;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\PermissionName;
use App\Http\Requests\InventoryItemStoreRequest;
use App\Http\Requests\InventoryTransactionStoreRequest;
use App\Models\ApprovalRequest;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $search = $request->string('search')->trim()->toString();
        $category = $request->string('category')->trim()->toString();
        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $items = InventoryItem::query()
            ->with('farm:id,code,name')
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->orderBy('farm_id')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (InventoryItem $item): array => [
                'id' => $item->id,
                'farm_id' => $item->farm_id,
                'farm_name' => $item->farm->name ?? '—',
                'sku' => $item->sku,
                'name' => $item->name,
                'category' => $item->category->value,
                'category_label' => $item->category->label(),
                'feed_stage' => $item->feed_stage?->value,
                'feed_stage_label' => $item->feed_stage?->label(),
                'base_unit' => $item->base_unit,
                'default_pack_unit' => $item->default_pack_unit,
                'pack_weight_kg' => $item->pack_weight_kg,
                'current_stock' => (float) $item->current_stock,
                'reorder_level' => (float) $item->reorder_level,
                'unit_cost' => (float) $item->unit_cost,
                'is_low_stock' => $item->isLowStock(),
            ]);

        $recentTransactions = InventoryTransaction::query()
            ->with(['item:id,name,base_unit', 'farm:id,code,name', 'pen:id,name', 'recorder:id,name'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(static fn (InventoryTransaction $tx): array => [
                'id' => $tx->id,
                'transaction_date' => $tx->transaction_date->toDateString(),
                'item_name' => $tx->item->name ?? '—',
                'base_unit' => $tx->item->base_unit ?? 'kg',
                'type' => $tx->type->value,
                'type_label' => $tx->type->label(),
                'input_quantity' => (float) $tx->input_quantity,
                'input_unit' => $tx->input_unit,
                'quantity_base' => (float) $tx->quantity_base,
                'balance_after' => (float) $tx->balance_after,
                'farm_name' => $tx->farm->name ?? '—',
                'pen_name' => $tx->pen?->name,
                'reason' => $tx->reason,
                'recorded_by' => $tx->recorder->name ?? 'System',
            ]);

        return Inertia::render('inventory/Index', [
            'items' => $items,
            'recentTransactions' => $recentTransactions,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'pens' => Pen::query()->whereIn('farm_id', $accessibleFarmIds)->orderBy('name')->get(['id', 'farm_id', 'name', 'code']),
            'categories' => array_map(
                static fn (InventoryCategory $c): array => ['value' => $c->value, 'label' => $c->label()],
                InventoryCategory::cases(),
            ),
            'feedStages' => array_map(
                static fn (FeedStage $s): array => ['value' => $s->value, 'label' => $s->label()],
                FeedStage::cases(),
            ),
            'filters' => [
                'search' => $search,
                'category' => $category,
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function storeItem(InventoryItemStoreRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($request->integer('farm_id')), 403);

        $item = InventoryItem::query()->create([
            ...$request->validated(),
            'sku' => strtoupper($request->string('sku')->toString()),
            'current_stock' => 0,
            'is_active' => true,
        ]);

        return back()->with('success', "Store item \"{$item->name}\" added.");
    }

    public function recordTransaction(InventoryTransactionStoreRequest $request, RecordInventoryTransactionAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $item = InventoryItem::query()->findOrFail($request->integer('inventory_item_id'));
        abort_unless($user->canAccessFarm($item->farm_id), 403);

        $type = InventoryTransactionType::from($request->string('type')->toString());

        if (in_array($type, [InventoryTransactionType::TransferOut, InventoryTransactionType::TransferIn], true)) {
            abort(403, 'Use the Stock Transfers page for inter-farm transfers.');
        }

        if ($request->filled('pen_id')) {
            $pen = Pen::query()->findOrFail($request->integer('pen_id'));
            abort_unless($pen->farm_id === $item->farm_id, 403);
        }

        if ($request->filled('poultry_batch_id')) {
            $batch = PoultryBatch::query()->findOrFail($request->integer('poultry_batch_id'));
            abort_unless($batch->isAccessibleTo($user), 403);
        }

        $requiredPermission = match ($type) {
            InventoryTransactionType::Receipt, InventoryTransactionType::Return => PermissionName::InventoryReceive->value,
            InventoryTransactionType::Issue, InventoryTransactionType::Consumption => PermissionName::InventoryIssue->value,
            InventoryTransactionType::Adjustment, InventoryTransactionType::Wastage => PermissionName::InventoryAdjust->value,
        };

        if ($request->boolean('allow_negative') && ! $user->can(PermissionName::InventoryAdjust->value)) {
            abort(403, 'Only authorized managers can allow negative stock.');
        }

        if (
            in_array($type, [InventoryTransactionType::Adjustment, InventoryTransactionType::Wastage], true)
            && ! $user->can($requiredPermission)
        ) {
            ApprovalRequest::query()->create([
                'farm_id' => $item->farm_id,
                'action_type' => 'inventory_adjustment',
                'approvable_type' => InventoryItem::class,
                'approvable_id' => $item->id,
                'payload' => $request->validated(),
                'reason' => (string) ($request->validated('reason') ?? 'Stock correction requested'),
                'status' => ApprovalStatus::Pending,
                'requested_by' => $user->id,
            ]);

            return back()->with('warning', 'Stock adjustment sent to Manager for approval.');
        }

        abort_unless($user->can($requiredPermission), 403);

        $action->execute($request->validated(), $user);

        return back()->with('success', 'Store stock updated.');
    }
}
