<?php

namespace App\Http\Controllers;

use App\Actions\Eggs\WriteOffEggStockAction;
use App\Enums\EggStockMovementType;
use App\Http\Requests\EggWriteOffRequest;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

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
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $productionsQuery = DB::table('egg_productions')
            ->join('egg_grades', 'egg_grades.id', '=', 'egg_productions.egg_grade_id')
            ->selectRaw('
                MIN(egg_productions.id) as id,
                egg_productions.production_date,
                egg_productions.farm_id,
                egg_productions.pen_id,
                egg_productions.poultry_batch_id,
                MAX(egg_productions.recorded_by) as recorded_by,
                SUM(CASE WHEN egg_grades.is_saleable = 1 THEN egg_productions.quantity_eggs ELSE 0 END) as fresh_eggs,
                SUM(CASE WHEN egg_grades.is_saleable = 0 THEN egg_productions.quantity_eggs ELSE 0 END) as cracked_eggs,
                SUM(egg_productions.quantity_eggs) as total_eggs
            ')
            ->groupBy(
                'egg_productions.production_date',
                'egg_productions.farm_id',
                'egg_productions.pen_id',
                'egg_productions.poultry_batch_id',
            )
            ->orderByDesc('egg_productions.production_date')
            ->orderByDesc('id');

        if ($scopedFarmIds === []) {
            $productionsQuery->whereRaw('1 = 0');
        } else {
            $productionsQuery->whereIn('egg_productions.farm_id', $scopedFarmIds);
        }

        $paginator = $productionsQuery->paginate($perPage)->withQueryString();
        $rows = $paginator->getCollection();

        $farmIds = $rows->pluck('farm_id')->unique()->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $penIds = $rows->pluck('pen_id')->unique()->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $batchIds = $rows->pluck('poultry_batch_id')->unique()->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $userIds = $rows->pluck('recorded_by')->unique()->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();

        $farmNames = $farmIds === [] ? [] : Farm::query()->whereIn('id', $farmIds)->pluck('name', 'id')->all();
        $penNames = $penIds === [] ? [] : Pen::query()->whereIn('id', $penIds)->pluck('name', 'id')->all();
        $batchCodes = $batchIds === [] ? [] : PoultryBatch::query()->whereIn('id', $batchIds)->pluck('batch_code', 'id')->all();
        $userNames = $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();

        $productions = $paginator->through(static function (stdClass $row) use ($farmNames, $penNames, $batchCodes, $userNames): array {
            $freshEggs = (int) $row->fresh_eggs;
            $crackedEggs = (int) $row->cracked_eggs;
            $totalEggs = (int) $row->total_eggs;

            return [
                'id' => (int) $row->id,
                'production_date' => substr((string) $row->production_date, 0, 10),
                'farm_name' => $farmNames[(int) $row->farm_id] ?? '—',
                'pen_name' => $penNames[(int) $row->pen_id] ?? '—',
                'batch_code' => $batchCodes[(int) $row->poultry_batch_id] ?? '—',
                'fresh_eggs' => $freshEggs,
                'fresh_crates' => intdiv($freshEggs, 30),
                'fresh_loose' => $freshEggs % 30,
                'cracked_eggs' => $crackedEggs,
                'total_eggs' => $totalEggs,
                'recorded_by' => $userNames[(int) $row->recorded_by] ?? 'System',
            ];
        });

        $grades = EggGrade::query()->where('is_active', true)->orderBy('sort_order')->get();

        $freshTotalEggs = 0;
        $crackedTotalEggs = 0;

        foreach ($grades as $grade) {
            $gradeBalance = 0;
            foreach ($scopedFarmIds as $fId) {
                $latest = EggStockMovement::query()
                    ->where('farm_id', $fId)
                    ->where('egg_grade_id', $grade->id)
                    ->latest('id')
                    ->value('balance_after_eggs');
                $gradeBalance += (int) ($latest ?? 0);
            }

            if ($grade->is_saleable) {
                $freshTotalEggs += $gradeBalance;
            } else {
                $crackedTotalEggs += $gradeBalance;
            }
        }

        $todayTotalEggs = $scopedFarmIds === []
            ? 0
            : (int) EggProduction::query()
                ->whereIn('farm_id', $scopedFarmIds)
                ->whereDate('production_date', now()->toDateString())
                ->sum('quantity_eggs');

        $stockSummary = [
            'fresh_eggs' => $freshTotalEggs,
            'fresh_crates' => intdiv($freshTotalEggs, 30),
            'fresh_loose' => $freshTotalEggs % 30,
            'cracked_eggs' => $crackedTotalEggs,
            'cracked_crates' => intdiv($crackedTotalEggs, 30),
            'cracked_loose' => $crackedTotalEggs % 30,
            'today_eggs' => $todayTotalEggs,
            'today_crates' => intdiv($todayTotalEggs, 30),
            'today_loose' => $todayTotalEggs % 30,
        ];

        return Inertia::render('eggs/Index', [
            'productions' => $productions,
            'stockSummary' => $stockSummary,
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
