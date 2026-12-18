<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Consolidate legacy size-based egg grades into Fresh Eggs + Cracked / Damaged.
     */
    public function up(): void
    {
        if (! DB::table('egg_grades')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();

            $upsertGrade = static function (string $code, array $attributes) use ($now): int {
                $existingId = DB::table('egg_grades')->where('code', $code)->value('id');

                if ($existingId !== null) {
                    DB::table('egg_grades')
                        ->where('id', $existingId)
                        ->update(array_merge($attributes, ['updated_at' => $now]));

                    return (int) $existingId;
                }

                return (int) DB::table('egg_grades')->insertGetId(array_merge($attributes, [
                    'code' => $code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            };

            $freshId = $upsertGrade('FRESH', [
                'name' => 'Fresh Eggs',
                'eggs_per_crate' => 30,
                'default_crate_price' => 4500.00,
                'default_egg_weight_g' => 60.00,
                'is_saleable' => true,
                'sort_order' => 1,
                'is_active' => true,
            ]);

            $upsertGrade('CRACKED', [
                'name' => 'Cracked / Damaged',
                'eggs_per_crate' => 30,
                'default_crate_price' => 2000.00,
                'default_egg_weight_g' => 55.00,
                'is_saleable' => false,
                'sort_order' => 2,
                'is_active' => true,
            ]);

            /** @var list<int> $legacyIds */
            $legacyIds = DB::table('egg_grades')
                ->whereIn('code', ['JUMBO', 'LARGE', 'MEDIUM', 'SMALL', 'PULLET'])
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            if ($legacyIds === []) {
                return;
            }

            $actorId = DB::table('users')->orderBy('id')->value('id');
            $today = $now->toDateString();

            if ($actorId !== null) {
                $farmIds = DB::table('farms')->pluck('id');

                foreach ($farmIds as $rawFarmId) {
                    $farmId = (int) $rawFarmId;
                    $totalRollover = 0;

                    foreach ($legacyIds as $legacyId) {
                        $balance = (int) (DB::table('egg_stock_movements')
                            ->where('farm_id', $farmId)
                            ->where('egg_grade_id', $legacyId)
                            ->orderByDesc('id')
                            ->value('balance_after_eggs') ?? 0);

                        if ($balance <= 0) {
                            continue;
                        }

                        $totalRollover += $balance;

                        DB::table('egg_stock_movements')->insert([
                            'farm_id' => $farmId,
                            'egg_grade_id' => $legacyId,
                            'movement_date' => $today,
                            'type' => 'adjustment',
                            'quantity_eggs' => -$balance,
                            'balance_after_eggs' => 0,
                            'reason' => 'Consolidated legacy egg size stock into Fresh Eggs',
                            'recorded_by' => (int) $actorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    if ($totalRollover > 0) {
                        $currentFresh = (int) (DB::table('egg_stock_movements')
                            ->where('farm_id', $farmId)
                            ->where('egg_grade_id', $freshId)
                            ->orderByDesc('id')
                            ->value('balance_after_eggs') ?? 0);

                        DB::table('egg_stock_movements')->insert([
                            'farm_id' => $farmId,
                            'egg_grade_id' => $freshId,
                            'movement_date' => $today,
                            'type' => 'adjustment',
                            'quantity_eggs' => $totalRollover,
                            'balance_after_eggs' => $currentFresh + $totalRollover,
                            'reason' => 'Consolidated legacy egg size stock into Fresh Eggs',
                            'recorded_by' => (int) $actorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            DB::table('egg_bookings')
                ->whereIn('status', ['queued', 'partially_fulfilled'])
                ->whereIn('egg_grade_id', $legacyIds)
                ->update([
                    'egg_grade_id' => $freshId,
                    'updated_at' => $now,
                ]);

            DB::table('egg_grades')
                ->whereIn('id', $legacyIds)
                ->update([
                    'is_active' => false,
                    'updated_at' => $now,
                ]);
        });
    }

    /**
     * Non-reversible data consolidation.
     */
    public function down(): void
    {
        //
    }
};
