<?php

namespace App\Http\Controllers;

use App\Actions\Eggs\WriteOffEggStockAction;
use App\Enums\EggStockMovementType;
use App\Http\Requests\EggWriteOffRequest;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EggProductionController extends Controller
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
        $gradeId = $request->filled('egg_grade_id') ? $request->integer('egg_grade_id') : null;
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $productions = EggProduction::query()
            ->with(['farm:id,code,name', 'pen:id,code,name', 'batch:id,batch_code', 'grade:id,name,eggs_per_crate,is_saleable', 'recorder:id,name'])
            ->whereIn('farm_id', $scopedFarmIds)
            ->when($gradeId !== null, fn ($q) => $q->where('egg_grade_id', $gradeId))
            ->latest('production_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static function (EggProduction $row): array {
                $perCrate = max(1, $row->grade->eggs_per_crate);
                $crates = intdiv($row->quantity_eggs, $perCrate);
                $loose = $row->quantity_eggs % $perCrate;

                return [
                    'id' => $row->id,
                    'production_date' => $row->production_date->toDateString(),
                    'farm_name' => $row->farm->name ?? '—',
                    'pen_name' => $row->pen->name ?? '—',
                    'batch_code' => $row->batch->batch_code ?? '—',
                    'grade_name' => $row->grade->name ?? '—',
                    'is_saleable' => $row->grade->is_saleable ?? true,
                    'quantity_eggs' => $row->quantity_eggs,
                    'crates' => $crates,
                    'loose_eggs' => $loose,
                    'recorded_by' => $row->recorder->name ?? 'System',
                ];
            });

        $grades = EggGrade::query()->where('is_active', true)->orderBy('sort_order')->get();

        $stockByGrade = [];
        foreach ($grades as $grade) {
            $totalEggs = 0;
            foreach ($scopedFarmIds as $fId) {
                $latest = EggStockMovement::query()
                    ->where('farm_id', $fId)
                    ->where('egg_grade_id', $grade->id)
                    ->latest('id')
                    ->value('balance_after_eggs');
                $totalEggs += (int) ($latest ?? 0);
            }

            $stockByGrade[] = [
                'egg_grade_id' => $grade->id,
                'name' => $grade->name,
                'is_saleable' => $grade->is_saleable,
                'eggs_per_crate' => $grade->eggs_per_crate,
                'total_eggs' => $totalEggs,
                'crates' => intdiv($totalEggs, max(1, $grade->eggs_per_crate)),
                'loose_eggs' => $totalEggs % max(1, $grade->eggs_per_crate),
            ];
        }

        return Inertia::render('eggs/Index', [
            'productions' => $productions,
            'stockByGrade' => $stockByGrade,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'grades' => $grades->map(static fn (EggGrade $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'eggs_per_crate' => $g->eggs_per_crate,
            ]),
            'writeOffTypes' => [
                ['value' => EggStockMovementType::DamagedWriteoff->value, 'label' => 'Broken / Damaged in Store'],
                ['value' => EggStockMovementType::Adjustment->value, 'label' => 'Stock Count Correction'],
            ],
            'filters' => [
                'farm_id' => $farmId,
                'egg_grade_id' => $gradeId,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function writeOff(EggWriteOffRequest $request, WriteOffEggStockAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($request->integer('farm_id')), 403);

        $action->execute($request->validated(), $user);

        return back()->with('success', 'Egg store stock updated.');
    }
}
