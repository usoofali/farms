<?php

namespace App\Http\Controllers;

use App\Actions\Operations\SubmitDailyPenLogAction;
use App\Enums\AllocationStatus;
use App\Enums\InventoryCategory;
use App\Enums\PenStatus;
use App\Http\Requests\DailyPenLogStoreRequest;
use App\Models\EggGrade;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\Pen;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DailyPenLogController extends Controller
{
    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $activeFarmId = $request->hasSession() && $request->session()->get('active_farm_id') !== null
            ? (int) $request->session()->get('active_farm_id')
            : null;

        $pens = Pen::query()
            ->with([
                'farm:id,code,name',
                'activeAllocations' => fn ($q) => $q
                    ->where('status', AllocationStatus::Active->value)
                    ->where('current_population', '>', 0)
                    ->with('batch:id,batch_code,hatch_date,stage'),
            ])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($activeFarmId !== null && in_array($activeFarmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $activeFarmId))
            ->where('status', PenStatus::Active->value)
            ->orderBy('farm_id')
            ->orderBy('code')
            ->get()
            ->map(static function (Pen $pen): array {
                $allocations = $pen->activeAllocations->map(static fn (FlockAllocation $alloc): array => [
                    'id' => $alloc->id,
                    'batch_id' => $alloc->poultry_batch_id,
                    'batch_code' => $alloc->batch->batch_code,
                    'age_weeks' => $alloc->batch->ageInWeeks(),
                    'age_label' => $alloc->batch->ageLabel(),
                    'stage' => $alloc->batch->stage->label(),
                    'current_population' => $alloc->current_population,
                ])->values()->all();

                return [
                    'id' => $pen->id,
                    'farm_id' => $pen->farm_id,
                    'farm_name' => $pen->farm->name ?? '',
                    'code' => $pen->code,
                    'name' => $pen->name,
                    'current_population' => $pen->current_population,
                    'allocations' => $allocations,
                ];
            })
            ->filter(static fn (array $pen): bool => count($pen['allocations']) > 0)
            ->values();

        $feedItems = InventoryItem::query()
            ->whereIn('farm_id', $accessibleFarmIds)
            ->where('category', InventoryCategory::Feed->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'farm_id', 'name', 'base_unit', 'default_pack_unit', 'pack_weight_kg', 'current_stock']);

        $eggGrades = EggGrade::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'code', 'eggs_per_crate', 'is_saleable']);

        return Inertia::render('operations/DailyPenLog', [
            'pens' => $pens,
            'feedItems' => $feedItems,
            'eggGrades' => $eggGrades,
            'today' => now()->toDateString(),
            'initialUuid' => Str::uuid()->toString(),
        ]);
    }

    public function store(DailyPenLogStoreRequest $request, SubmitDailyPenLogAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pen = Pen::query()->findOrFail($request->integer('pen_id'));
        abort_unless($user->canAccessFarm($pen->farm_id), 403);

        $summary = $action->execute($request->validated(), $user);

        return redirect()
            ->route('daily-log.create')
            ->with('success', sprintf(
                'Daily pen sheet saved (%s eggs, %s dead/removed, %s kg feed).',
                number_format($summary['total_eggs']),
                number_format($summary['mortality_recorded']),
                number_format($summary['feed_kg'], 1),
            ));
    }
}
