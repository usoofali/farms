<?php

namespace App\Console\Commands;

use App\Services\FlockPopulationService;
use Illuminate\Console\Command;

class ReconcileFlockPopulationsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'farms:reconcile-populations';

    /**
     * @var string
     */
    protected $description = 'Reconcile cached batch and pen populations against authoritative active flock allocations.';

    public function handle(FlockPopulationService $populationService): int
    {
        $result = $populationService->reconcileAll();

        $this->info(sprintf(
            'Population reconciliation complete. Batches corrected: %d, Pens corrected: %d.',
            $result['batches_fixed'],
            $result['pens_fixed'],
        ));

        return self::SUCCESS;
    }
}
