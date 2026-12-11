<?php

namespace App\Http\Controllers;

use App\Enums\HealthRecordType;
use App\Http\Requests\HealthRecordStoreRequest;
use App\Models\Farm;
use App\Models\HealthRecord;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HealthRecordController extends Controller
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
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $records = HealthRecord::query()
            ->with(['farm:id,code,name', 'batch:id,batch_code', 'pen:id,name', 'recorder:id,name'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->latest('record_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (HealthRecord $row): array => [
                'id' => $row->id,
                'record_date' => $row->record_date->toDateString(),
                'farm_name' => $row->farm->name ?? '—',
                'batch_code' => $row->batch->batch_code ?? '—',
                'pen_name' => $row->pen !== null ? $row->pen->name : 'All Pens',
                'type' => $row->type->value,
                'type_label' => $row->type->label(),
                'title' => $row->title,
                'medication_name' => $row->medication_name,
                'dosage' => $row->dosage,
                'cost' => (float) $row->cost,
                'vet_name' => $row->vet_name,
                'recorded_by' => $row->recorder->name ?? 'System',
            ]);

        return Inertia::render('health/Records', [
            'records' => $records,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'batches' => PoultryBatch::query()->accessibleTo($user)->orderByDesc('id')->get(['id', 'batch_code', 'origin_farm_id']),
            'pens' => Pen::query()->whereIn('farm_id', $accessibleFarmIds)->orderBy('name')->get(['id', 'farm_id', 'name']),
            'types' => array_map(
                static fn (HealthRecordType $t): array => ['value' => $t->value, 'label' => $t->label()],
                HealthRecordType::cases(),
            ),
            'filters' => [
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
            'today' => now()->toDateString(),
        ]);
    }

    public function store(HealthRecordStoreRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $batch = PoultryBatch::query()->findOrFail($request->integer('poultry_batch_id'));
        abort_unless($batch->isAccessibleTo($user), 403);

        HealthRecord::query()->create([
            'farm_id' => $batch->origin_farm_id,
            ...$request->validated(),
            'cost' => $request->input('cost', 0) ?: 0,
            'recorded_by' => $user->id,
        ]);

        return back()->with('success', 'Health & drugs record saved.');
    }
}
