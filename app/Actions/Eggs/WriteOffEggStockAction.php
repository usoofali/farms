<?php

namespace App\Actions\Eggs;

use App\Enums\EggStockMovementType;
use App\Models\EggGrade;
use App\Models\EggStockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WriteOffEggStockAction
{
    /**
     * Record post-collection breakage or stock adjustment in the egg store.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): EggStockMovement
    {
        return DB::transaction(function () use ($data, $actor): EggStockMovement {
            $farmId = (int) $data['farm_id'];
            /** @var EggGrade $grade */
            $grade = EggGrade::query()->whereKey((int) $data['egg_grade_id'])->firstOrFail();

            $crates = (int) ($data['crates'] ?? 0);
            $looseEggs = (int) ($data['loose_eggs'] ?? 0);
            $totalEggs = ($crates * $grade->eggs_per_crate) + $looseEggs;

            if ($totalEggs <= 0) {
                throw ValidationException::withMessages([
                    'crates' => 'Enter at least 1 egg or crate.',
                ]);
            }

            $currentBalance = (int) (EggStockMovement::query()
                ->where('farm_id', $farmId)
                ->where('egg_grade_id', $grade->id)
                ->lockForUpdate()
                ->latest('id')
                ->value('balance_after_eggs') ?? 0);

            if ($totalEggs > $currentBalance) {
                throw ValidationException::withMessages([
                    'crates' => "Cannot remove {$totalEggs} eggs; only {$currentBalance} eggs available in store.",
                ]);
            }

            $type = $data['type'] ?? EggStockMovementType::DamagedWriteoff->value;

            /** @var EggStockMovement $movement */
            $movement = EggStockMovement::query()->create([
                'farm_id' => $farmId,
                'egg_grade_id' => $grade->id,
                'movement_date' => $data['movement_date'],
                'type' => $type,
                'quantity_eggs' => -$totalEggs,
                'balance_after_eggs' => $currentBalance - $totalEggs,
                'reason' => $data['reason'],
                'recorded_by' => $actor->id,
            ]);

            return $movement;
        });
    }
}
