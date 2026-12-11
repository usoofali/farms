<?php

namespace App\Console\Commands;

use App\Services\AlertEvaluationService;
use Illuminate\Console\Command;

class EvaluateOperationalAlertsCommand extends Command
{
    protected $signature = 'farms:evaluate-alerts';

    protected $description = 'Evaluate farm operational, lifecycle, booking, and weather alerts.';

    public function handle(AlertEvaluationService $service): int
    {
        $result = $service->evaluateAll();

        $this->info("Created {$result['created']} alert(s); dispatched {$result['notifications_sent']} notification(s).");

        return self::SUCCESS;
    }
}
