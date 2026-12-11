<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\DispatchInventoryTransferAction;
use App\Actions\Inventory\ReceiveInventoryTransferAction;
use App\Http\Requests\InventoryTransferDispatchRequest;
use App\Http\Requests\InventoryTransferReceiveRequest;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryTransferController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $transfers = InventoryTransfer::query()
            ->with(['fromFarm:id,code,name', 'toFarm:id,code,name', 'dispatcher:id,name', 'receiver:id,name', 'items.sourceItem:id,name,base_unit'])
            ->where(function ($q) use ($accessibleFarmIds): void {
                $q->whereIn('from_farm_id', $accessibleFarmIds)
                    ->orWhereIn('to_farm_id', $accessibleFarmIds);
            })
            ->latest('transfer_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (InventoryTransfer $transfer): array => [
                'id' => $transfer->id,
                'transfer_reference' => $transfer->transfer_reference,
                'from_farm_id' => $transfer->from_farm_id,
                'from_farm_name' => $transfer->fromFarm->name ?? '—',
                'to_farm_id' => $transfer->to_farm_id,
                'to_farm_name' => $transfer->toFarm->name ?? '—',
                'transfer_date' => $transfer->transfer_date->toDateString(),
                'status' => $transfer->status->value,
                'status_label' => $transfer->status->label(),
                'dispatched_by' => $transfer->dispatcher->name ?? 'System',
                'received_by' => $transfer->receiver?->name,
                'notes' => $transfer->notes,
                'discrepancy_notes' => $transfer->discrepancy_notes,
                'items' => $transfer->items->map(static fn ($line): array => [
                    'id' => $line->id,
                    'item_name' => $line->sourceItem->name ?? '—',
                    'base_unit' => $line->sourceItem->base_unit ?? 'kg',
                    'quantity_dispatched_base' => (float) $line->quantity_dispatched_base,
                    'quantity_received_base' => (float) $line->quantity_received_base,
                    'discrepancy_reason' => $line->discrepancy_reason,
                ])->values()->all(),
            ]);

        $items = InventoryItem::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('is_active', true)
            ->where('current_stock', '>', 0)
            ->orderBy('name')
            ->get(['id', 'farm_id', 'name', 'base_unit', 'default_pack_unit', 'current_stock']);

        return Inertia::render('inventory/Transfers', [
            'transfers' => $transfers,
            'accessibleFarms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'allFarms' => Farm::query()->orderBy('name')->get(['id', 'code', 'name']),
            'items' => $items,
            'today' => now()->toDateString(),
        ]);
    }

    public function dispatch(InventoryTransferDispatchRequest $request, DispatchInventoryTransferAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($request->integer('from_farm_id')), 403);

        $transfer = $action->execute($request->validated(), $user);

        return back()->with('success', "Stock transfer {$transfer->transfer_reference} sent.");
    }

    public function receive(InventoryTransferReceiveRequest $request, InventoryTransfer $inventoryTransfer, ReceiveInventoryTransferAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($inventoryTransfer->to_farm_id), 403);

        $action->execute($inventoryTransfer, $request->validated(), $user);

        return back()->with('success', "Stock transfer {$inventoryTransfer->transfer_reference} received.");
    }
}
