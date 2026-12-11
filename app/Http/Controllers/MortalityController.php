<?php

namespace App\Http\Controllers;

use App\Actions\Flock\RecordMortalityAction;
use App\Enums\AllocationStatus;
use App\Enums\MortalityType;
use App\Http\Requests\MortalityStoreRequest;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\MortalityRecord;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MortalityController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $type = $request->string('type')->trim()->toString();
        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $records = MortalityRecord::query()
            ->with(['farm:id,code,name', 'pen:id,code,name', 'batch:id,batch_code', 'recorder:id,name'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->latest('record_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (MortalityRecord $record): array => [
                'id' => $record->id,
                'record_date' => $record->record_date->toDateString(),
                'batch_id' => $record->poultry_batch_id,
                'batch_code' => $record->batch->batch_code ?? '—',
                'farm_name' => $record->farm->name ?? '—',
                'pen_name' => $record->pen !== null ? "{$record->pen->name} ({$record->pen->code})" : 'Brooding',
                'type' => $record->type->value,
                'type_label' => $record->type->label(),
                'quantity' => $record->quantity,
                'reason' => $record->reason,
                'recorded_by' => $record->recorder->name ?? 'System',
            ]);

        $activeAllocations = FlockAllocation::query()
            ->with(['batch:id,batch_code', 'farm:id,code,name', 'pen:id,code,name'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('status', AllocationStatus::Active->value)
            ->where('current_population', '>', 0)
            ->orderByDesc('id')
            ->get()
            ->map(static fn (FlockAllocation $a): array => [
                'id' => $a->id,
                'label' => sprintf(
                    '%s — %s · %s (%s birds)',
                    $a->batch->batch_code ?? '',
                    $a->farm->code ?? '',
                    $a->pen !== null ? $a->pen->name : 'Brooding',
                    number_format($a->current_population),
                ),
                'current_population' => $a->current_population,
            ]);

        return Inertia::render('mortality/Index', [
            'records' => $records,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'activeAllocations' => $activeAllocations,
            'types' => array_map(
                static fn (MortalityType $t): array => ['value' => $t->value, 'label' => $t->label()],
                MortalityType::cases(),
            ),
            'filters' => [
                'type' => $type,
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(MortalityStoreRequest $request, RecordMortalityAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $allocation = FlockAllocation::query()->findOrFail($request->integer('flock_allocation_id'));
        abort_unless($user->canAccessFarm($allocation->farm_id), 403);

        $action->execute($request->validated(), $user);

        return back()->with('success', 'Mortality/culling record saved and flock population updated.');
    }
}
