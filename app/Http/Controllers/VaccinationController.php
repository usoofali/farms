<?php

namespace App\Http\Controllers;

use App\Actions\Health\CompleteVaccinationAction;
use App\Enums\InventoryCategory;
use App\Enums\VaccinationStatus;
use App\Http\Requests\VaccinationCompleteRequest;
use App\Http\Requests\VaccinationScheduleStoreRequest;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VaccinationController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $status = $request->string('status')->trim()->toString();
        $farmId = $request->filled('farm_id')
            ? $request->integer('farm_id')
            : ($request->hasSession() && $request->session()->get('active_farm_id') !== null
                ? (int) $request->session()->get('active_farm_id')
                : null);
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $records = VaccinationRecord::query()
            ->with(['farm:id,code,name', 'batch:id,batch_code,current_population'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderBy('scheduled_date')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static function (VaccinationRecord $record): array {
                $isOverdue = $record->status === VaccinationStatus::Scheduled
                    && $record->scheduled_date->lt(now()->startOfDay());

                return [
                    'id' => $record->id,
                    'farm_id' => $record->farm_id,
                    'farm_name' => $record->farm->name ?? '—',
                    'batch_id' => $record->poultry_batch_id,
                    'batch_code' => $record->batch->batch_code ?? '—',
                    'batch_population' => $record->batch->current_population ?? 0,
                    'vaccine_name' => $record->vaccine_name,
                    'scheduled_date' => $record->scheduled_date->toDateString(),
                    'administered_date' => $record->administered_date?->toDateString(),
                    'status' => $isOverdue ? VaccinationStatus::Overdue->value : $record->status->value,
                    'status_label' => $isOverdue ? VaccinationStatus::Overdue->label() : $record->status->label(),
                    'birds_vaccinated' => $record->birds_vaccinated,
                    'administered_by' => $record->administered_by,
                ];
            });

        $vaccineItems = InventoryItem::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('category', InventoryCategory::Vaccine->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'farm_id', 'name', 'base_unit', 'current_stock']);

        return Inertia::render('health/Vaccinations', [
            'records' => $records,
            'schedules' => VaccinationSchedule::query()->orderBy('target_age_days')->get(),
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'vaccineItems' => $vaccineItems,
            'statuses' => array_map(
                static fn (VaccinationStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                VaccinationStatus::cases(),
            ),
            'filters' => [
                'status' => $status,
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
            'today' => now()->toDateString(),
        ]);
    }

    public function storeSchedule(VaccinationScheduleStoreRequest $request): RedirectResponse
    {
        VaccinationSchedule::query()->create([
            ...$request->validated(),
            'is_active' => true,
        ]);

        return back()->with('success', 'Vaccine schedule template added.');
    }

    public function complete(VaccinationCompleteRequest $request, VaccinationRecord $vaccinationRecord, CompleteVaccinationAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($vaccinationRecord->farm_id), 403);

        $action->execute($vaccinationRecord, $request->validated(), $user);

        return back()->with('success', 'Vaccination marked as done.');
    }
}
