<?php

use App\Enums\FarmStatus;
use App\Enums\WeatherStressLevel;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Services\Weather\WeatherAdvisoryService;
use Illuminate\Support\Facades\Http;

test('open-meteo weather sync computes thi stress levels and upserts 4-day external forecasts', function (): void {
    Farm::factory()->create([
        'code' => 'GUS',
        'name' => 'Gusau Farm',
        'status' => FarmStatus::Active,
        'latitude' => 12.1628,
        'longitude' => 6.6745,
    ]);

    Http::fake([
        'api.open-meteo.com/*' => Http::response([
            'daily' => [
                'time' => [
                    now()->toDateString(),
                    now()->addDay()->toDateString(),
                    now()->addDays(2)->toDateString(),
                    now()->addDays(3)->toDateString(),
                ],
                'temperature_2m_max' => [40.5, 34.5, 29.0, 26.0],
                'temperature_2m_min' => [26.0, 22.0, 21.0, 12.5],
                'relative_humidity_2m_max' => [55.0, 40.0, 85.0, 45.0],
                'precipitation_sum' => [0.0, 2.0, 32.0, 0.0],
                'wind_speed_10m_max' => [18.0, 20.0, 52.0, 14.0],
            ],
        ], 200),
    ]);

    $result = app(WeatherAdvisoryService::class)->refreshForFarms();

    expect($result['updated_farms'])->toBe(1)
        ->and($result['failed_farms'])->toBe(0)
        ->and(FarmWeatherForecast::query()->count())->toBe(4);

    $forecasts = FarmWeatherForecast::query()->orderBy('forecast_date')->get();

    expect($forecasts[0]->stress_level)->toBe(WeatherStressLevel::SevereHeat)
        ->and($forecasts[1]->stress_level)->toBe(WeatherStressLevel::ModerateHeat)
        ->and($forecasts[2]->stress_level)->toBe(WeatherStressLevel::StormRisk)
        ->and($forecasts[3]->stress_level)->toBe(WeatherStressLevel::ColdStress);
});
