<?php

namespace App\Console\Commands;

use App\Services\Weather\WeatherAdvisoryService;
use Illuminate\Console\Command;

class FetchFarmWeatherForecastsCommand extends Command
{
    protected $signature = 'farms:fetch-weather';

    protected $description = 'Fetch 4-day external Open-Meteo weather forecasts for all active farms.';

    public function handle(WeatherAdvisoryService $service): int
    {
        $result = $service->refreshForFarms();

        $this->info("Weather refreshed for {$result['updated_farms']} farm(s); {$result['failed_farms']} failed.");

        return self::SUCCESS;
    }
}
