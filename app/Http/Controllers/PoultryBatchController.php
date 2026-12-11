<?php

namespace App\Http\Controllers;

use App\Actions\Flock\CloseProductionCycleAction;
use App\Actions\Flock\DisposeFlockAction;
use App\Actions\Flock\RegisterBatchAction;
use App\Actions\Flock\TransferBatchAction;
use App\Enums\ApprovalStatus;
use App\Enums\BatchStage;
use App\Enums\DisposalMethod;
use App\Enums\MortalityType;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Http\Requests\BatchStoreRequest;
use App\Http\Requests\BatchTransferRequest;
use App\Http\Requests\BatchUpdateStageRequest;
use App\Http\Requests\BroodingLogStoreRequest;
use App\Http\Requests\CycleCloseRequest;
use App\Http\Requests\FlockDisposalStoreRequest;
use App\Models\ApprovalRequest;
use App\Models\BroodingLog;
use App\Models\Customer;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\ProductionCycle;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PoultryBatchController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $search = $request->string('search')->trim()->toString();
        $stage = $request->string('stage')->trim()->toString();
        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $batches = PoultryBatch::query()
            ->accessibleTo($user)
            ->with(['originFarm:id,code,name', 'supplier:id,name'])
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), function ($q) use ($farmId): void {
                $q->where(function ($sub) use ($farmId): void {
                    $sub->where('origin_farm_id', $farmId)
                        ->orWhereHas('activeAllocations', fn ($a) => $a->where('farm_id', $farmId));
                });
            })
            ->when($stage !== '', fn ($q) => $q->where('stage', $stage))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('batch_code', 'like', "%{$search}%")
                        ->orWhere('breed', 'like', "%{$search}%");
                });
            })
            ->latest('arrival_date')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static function (PoultryBatch $batch): array {
                $survival = $batch->initial_quantity > 0
                    ? round(($batch->current_population / $batch->initial_quantity) * 100, 1)
                    : 0.0;

                return [
                    'id' => $batch->id,
                    'batch_code' => $batch->batch_code,
                    'origin_farm_name' => $batch->originFarm->name ?? '—',
                    'origin_farm_code' => $batch->originFarm->code ?? '—',
                    'supplier_name' => $batch->supplier->name ?? '—',
                    'breed' => $batch->breed ?? '—',
                    'arrival_date' => $batch->arrival_date->toDateString(),
                    'age_weeks' => $batch->ageInWeeks(),
                    'age_label' => $batch->ageLabel(),
                    'initial_quantity' => $batch->initial_quantity,
                    'current_population' => $batch->current_population,
                    'survival_pct' => $survival,
                    'stage' => $batch->stage->value,
                    'stage_label' => $batch->stage->label(),
                ];
            });

        return Inertia::render('batches/Index', [
            'batches' => $batches,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'stages' => array_map(
                static fn (BatchStage $s): array => ['value' => $s->value, 'label' => $s->label()],
                BatchStage::cases(),
            ),
            'filters' => [
                'search' => $search,
                'stage' => $stage,
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $pens = Pen::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('status', PenStatus::Active->value)
            ->with('farm:id,code,name')
            ->orderBy('farm_id')
            ->orderBy('code')
            ->get()
            ->map(static fn (Pen $pen): array => [
                'id' => $pen->id,
                'farm_id' => $pen->farm_id,
                'code' => $pen->code,
                'name' => $pen->name,
                'type' => $pen->type->value,
                'capacity' => $pen->capacity,
                'current_population' => $pen->current_population,
                'available_capacity' => $pen->availableCapacity(),
            ]);

        return Inertia::render('batches/Create', [
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'pens' => $pens,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stages' => array_map(
                static fn (BatchStage $s): array => ['value' => $s->value, 'label' => $s->label()],
                [BatchStage::Brooding, BatchStage::Growing, BatchStage::Laying],
            ),
            'defaultFarmId' => $request->hasSession() ? $request->session()->get('active_farm_id') : null,
        ]);
    }

    public function store(BatchStoreRequest $request, RegisterBatchAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($request->integer('origin_farm_id')), 403);

        $batch = $action->execute($request->validated(), $user);

        return redirect()
            ->route('batches.show', $batch)
            ->with('success', "Batch \"{$batch->batch_code}\" registered with {$batch->initial_quantity} birds.");
    }

    public function show(Request $request, PoultryBatch $batch): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($batch->isAccessibleTo($user), 403);

        $batch->load([
            'originFarm:id,code,name',
            'supplier:id,name',
            'recorder:id,name',
            'cycles.closer:id,name',
            'allocations.farm:id,code,name',
            'allocations.pen:id,code,name,capacity,current_population',
            'transfers.fromFarm:id,code,name',
            'transfers.fromPen:id,code,name',
            'transfers.toFarm:id,code,name',
            'transfers.toPen:id,code,name',
            'transfers.recorder:id,name',
            'broodingLogs.recorder:id,name',
            'mortalityRecords.farm:id,code,name',
            'mortalityRecords.pen:id,code,name',
            'mortalityRecords.recorder:id,name',
            'disposals.farm:id,code,name',
            'disposals.pen:id,code,name',
            'disposals.customer:id,name',
            'disposals.recorder:id,name',
        ]);

        $naturalDeaths = $batch->mortalityRecords
            ->where('type', MortalityType::Mortality)
            ->sum('quantity');
        $culledTotal = $batch->mortalityRecords
            ->where('type', MortalityType::Culling)
            ->sum('quantity');
        $disposedTotal = $batch->disposals->sum('quantity');

        $accessibleFarmIds = $user->accessibleFarmIds();
        $availablePens = Pen::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('status', PenStatus::Active->value)
            ->with(['farm:id,code,name', 'activeAllocations:id,pen_id,poultry_batch_id'])
            ->orderBy('farm_id')
            ->orderBy('code')
            ->get()
            ->map(static function (Pen $pen) use ($batch): array {
                $hasOtherBatches = $pen->activeAllocations
                    ->contains(static fn (FlockAllocation $a): bool => $a->poultry_batch_id !== $batch->id);

                return [
                    'id' => $pen->id,
                    'farm_id' => $pen->farm_id,
                    'farm_name' => $pen->farm->name ?? '',
                    'code' => $pen->code,
                    'name' => $pen->name,
                    'capacity' => $pen->capacity,
                    'current_population' => $pen->current_population,
                    'available_capacity' => $pen->availableCapacity(),
                    'has_other_batches' => $hasOtherBatches,
                ];
            });

        $activeCycle = $batch->cycles->first();

        return Inertia::render('batches/Show', [
            'batch' => [
                'id' => $batch->id,
                'batch_code' => $batch->batch_code,
                'origin_farm_name' => $batch->originFarm->name ?? '—',
                'supplier_name' => $batch->supplier->name ?? '—',
                'breed' => $batch->breed ?? '—',
                'hatch_date' => $batch->hatch_date->toDateString(),
                'arrival_date' => $batch->arrival_date->toDateString(),
                'brooding_start_date' => $batch->brooding_start_date->toDateString(),
                'expected_transfer_date' => $batch->expected_transfer_date?->toDateString(),
                'age_weeks' => $batch->ageInWeeks(),
                'age_label' => $batch->ageLabel(),
                'ordered_quantity' => $batch->ordered_quantity,
                'initial_quantity' => $batch->initial_quantity,
                'current_population' => $batch->current_population,
                'unit_cost' => $batch->unit_cost,
                'total_cost' => $batch->total_cost,
                'quantity_variance_reason' => $batch->quantity_variance_reason,
                'arrival_notes' => $batch->arrival_notes,
                'stage' => $batch->stage->value,
                'stage_label' => $batch->stage->label(),
                'recorded_by' => $batch->recorder->name ?? 'System',
                'survival_rate_pct' => $batch->initial_quantity > 0
                    ? round(($batch->current_population / $batch->initial_quantity) * 100, 1)
                    : 0.0,
                'cumulative_mortality_rate_pct' => $batch->initial_quantity > 0
                    ? round(($naturalDeaths / $batch->initial_quantity) * 100, 1)
                    : 0.0,
                'natural_deaths' => $naturalDeaths,
                'culled_total' => $culledTotal,
                'disposed_total' => $disposedTotal,
            ],
            'activeCycle' => $activeCycle !== null ? [
                'id' => $activeCycle->id,
                'cycle_code' => $activeCycle->cycle_code,
                'status' => $activeCycle->status->value,
                'start_date' => $activeCycle->start_date->toDateString(),
                'laying_start_date' => $activeCycle->laying_start_date?->toDateString(),
                'end_date' => $activeCycle->end_date?->toDateString(),
                'closed_at' => $activeCycle->closed_at?->toDateTimeString(),
                'closed_by_name' => $activeCycle->closer?->name,
                'closure_notes' => $activeCycle->closure_notes,
            ] : null,
            'allocations' => $batch->allocations->map(static fn (FlockAllocation $a): array => [
                'id' => $a->id,
                'farm_id' => $a->farm_id,
                'farm_name' => $a->farm->name ?? '',
                'pen_id' => $a->pen_id,
                'pen_name' => $a->pen !== null ? "{$a->pen->name} ({$a->pen->code})" : 'Farm Brooding (Unassigned Pen)',
                'initial_quantity' => $a->initial_quantity,
                'current_population' => $a->current_population,
                'allocated_at' => $a->allocated_at->toDateString(),
                'status' => $a->status->value,
            ])->values(),
            'transfers' => $batch->transfers->sortByDesc('id')->values()->map(static fn ($t): array => [
                'id' => $t->id,
                'transfer_date' => $t->transfer_date->toDateString(),
                'from_location' => ($t->fromFarm->code ?? '').' · '.($t->fromPen !== null ? $t->fromPen->name : 'Brooding'),
                'to_location' => ($t->toFarm->code ?? '').' · '.($t->toPen->name ?? ''),
                'quantity' => $t->quantity,
                'capacity_override' => $t->capacity_override,
                'override_reason' => $t->override_reason,
                'recorded_by' => $t->recorder->name ?? 'System',
            ]),
            'broodingLogs' => $batch->broodingLogs->sortByDesc('log_date')->values()->map(static fn (BroodingLog $log): array => [
                'id' => $log->id,
                'log_date' => $log->log_date->toDateString(),
                'observation' => $log->observation,
                'temperature_notes' => $log->temperature_notes,
                'recorded_by' => $log->recorder->name ?? 'System',
            ]),
            'mortalityRecords' => $batch->mortalityRecords->sortByDesc('record_date')->values()->map(static fn ($m): array => [
                'id' => $m->id,
                'record_date' => $m->record_date->toDateString(),
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'quantity' => $m->quantity,
                'location' => ($m->farm->code ?? '').' · '.($m->pen !== null ? $m->pen->name : 'Brooding'),
                'reason' => $m->reason,
                'recorded_by' => $m->recorder->name ?? 'System',
            ]),
            'disposals' => $batch->disposals->sortByDesc('disposal_date')->values()->map(static fn ($d): array => [
                'id' => $d->id,
                'disposal_date' => $d->disposal_date->toDateString(),
                'method' => $d->method->value,
                'method_label' => $d->method->label(),
                'quantity' => $d->quantity,
                'total_amount' => $d->total_amount,
                'customer_name' => $d->customer?->name,
                'reason' => $d->reason,
                'recorded_by' => $d->recorder->name ?? 'System',
            ]),
            'availablePens' => $availablePens,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stages' => array_map(
                static fn (BatchStage $s): array => ['value' => $s->value, 'label' => $s->label()],
                [BatchStage::Brooding, BatchStage::Growing, BatchStage::Laying, BatchStage::Declining],
            ),
            'disposalMethods' => array_map(
                static fn (DisposalMethod $m): array => ['value' => $m->value, 'label' => $m->label()],
                DisposalMethod::cases(),
            ),
        ]);
    }

    public function updateStage(BatchUpdateStageRequest $request, PoultryBatch $batch): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($batch->isAccessibleTo($user), 403);

        $validated = $request->validated();
        $batch->update(['stage' => $validated['stage']]);

        if ($validated['stage'] === BatchStage::Laying->value && ! empty($validated['laying_start_date'])) {
            $batch->cycles()->latest('id')->first()?->update([
                'laying_start_date' => $validated['laying_start_date'],
            ]);
        }

        return back()->with('success', "Batch stage updated to {$batch->stage->label()}.");
    }

    public function storeBroodingLog(BroodingLogStoreRequest $request, PoultryBatch $batch): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($batch->isAccessibleTo($user), 403);

        BroodingLog::query()->create([
            'poultry_batch_id' => $batch->id,
            ...$request->validated(),
            'recorded_by' => $user->id,
        ]);

        return back()->with('success', 'Brooding observation logged.');
    }

    public function transfer(BatchTransferRequest $request, PoultryBatch $batch, TransferBatchAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($batch->isAccessibleTo($user), 403);

        $toPen = Pen::query()->findOrFail($request->integer('to_pen_id'));
        abort_unless($user->canAccessFarm($toPen->farm_id), 403);

        $validated = $request->validated();

        if (! empty($validated['capacity_override']) && ! $user->can(PermissionName::PensOverrideCapacity->value)) {
            ApprovalRequest::query()->create([
                'farm_id' => $toPen->farm_id,
                'action_type' => 'pen_capacity_override',
                'approvable_type' => PoultryBatch::class,
                'approvable_id' => $batch->id,
                'payload' => $validated,
                'reason' => (string) ($validated['override_reason'] ?? 'Pen capacity override requested'),
                'status' => ApprovalStatus::Pending,
                'requested_by' => $user->id,
            ]);

            return back()->with('warning', 'Transfer exceeds pen capacity. Submitted to the Approval Queue for Manager review.');
        }

        $action->execute($batch, $validated, $user);

        return back()->with('success', 'Birds transferred and pen capacities updated.');
    }

    public function dispose(FlockDisposalStoreRequest $request, PoultryBatch $batch, DisposeFlockAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($batch->isAccessibleTo($user), 403);

        $allocation = FlockAllocation::query()->findOrFail($request->integer('flock_allocation_id'));
        abort_unless($allocation->poultry_batch_id === $batch->id && $user->canAccessFarm($allocation->farm_id), 403);

        $action->execute($request->validated(), $user);

        return back()->with('success', 'Flock disposal recorded and population updated.');
    }

    public function closeCycle(CycleCloseRequest $request, ProductionCycle $cycle, CloseProductionCycleAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($cycle->batch->isAccessibleTo($user), 403);

        $action->execute($cycle, $request->validated(), $user);

        return back()->with('success', "Production cycle \"{$cycle->cycle_code}\" closed.");
    }
}
