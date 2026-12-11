<?php

namespace App\Actions\Health;

use App\Enums\VaccinationStatus;
use App\Models\PoultryBatch;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;

class GenerateBatchVaccinationScheduleAction
{
    /**
     * Create upcoming vaccination tasks for a newly registered batch from active schedule templates.
     */
    public function execute(PoultryBatch $batch): void
    {
        $schedules = VaccinationSchedule::query()
            ->where('is_active', true)
            ->orderBy('target_age_days')
            ->get();

        foreach ($schedules as $schedule) {
            $scheduledDate = $batch->hatch_date->addDays($schedule->target_age_days);

            if ($scheduledDate->lt($batch->arrival_date)) {
                continue;
            }

            VaccinationRecord::query()->create([
                'farm_id' => $batch->origin_farm_id,
                'poultry_batch_id' => $batch->id,
                'vaccination_schedule_id' => $schedule->id,
                'vaccine_name' => $schedule->vaccine_name,
                'scheduled_date' => $scheduledDate->toDateString(),
                'status' => VaccinationStatus::Scheduled,
            ]);
        }
    }
}
