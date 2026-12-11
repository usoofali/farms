<?php

namespace App\Services\Weather;

use App\Enums\FarmStatus;
use App\Enums\WeatherStressLevel;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class WeatherAdvisoryService
{
    public function __construct(
        private WeatherProviderInterface $provider,
    ) {}

    /**
     * Refresh 4-day external weather forecasts for all active farms (or specific farm IDs).
     *
     * @param  list<int>|null  $farmIds
     * @return array{updated_farms: int, failed_farms: int}
     */
    public function refreshForFarms(?array $farmIds = null): array
    {
        $farms = Farm::query()
            ->where('status', FarmStatus::Active->value)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('id', $farmIds))
            ->get();

        $updated = 0;
        $failed = 0;
        $now = Carbon::now();

        foreach ($farms as $farm) {
            try {
                $days = $this->provider->fetchFourDayForecast(
                    (float) $farm->latitude,
                    (float) $farm->longitude,
                    (string) config('app.timezone', 'Africa/Lagos'),
                );

                foreach ($days as $day) {
                    $thi = $this->calculateThi($day['temp_max_c'], $day['humidity_max_pct']);
                    $stressLevel = $this->classifyStress(
                        tempMaxC: $day['temp_max_c'],
                        tempMinC: $day['temp_min_c'],
                        thi: $thi,
                        precipitationMm: $day['precipitation_mm'],
                        windKmh: $day['wind_speed_max_kmh'],
                    );

                    FarmWeatherForecast::query()->updateOrCreate(
                        [
                            'farm_id' => $farm->id,
                            'forecast_date' => $day['forecast_date'],
                        ],
                        [
                            'temp_max_c' => $day['temp_max_c'],
                            'temp_min_c' => $day['temp_min_c'],
                            'humidity_max_pct' => $day['humidity_max_pct'],
                            'precipitation_mm' => $day['precipitation_mm'],
                            'wind_speed_max_kmh' => $day['wind_speed_max_kmh'],
                            'thi_max' => $thi,
                            'stress_level' => $stressLevel,
                            'advisory_summary' => $this->buildAdvice($stressLevel, $day),
                            'provider' => 'open_meteo',
                            'fetched_at' => $now,
                        ],
                    );
                }

                $updated++;
            } catch (Throwable $e) {
                $failed++;
                Log::warning('Failed refreshing farm weather forecast.', [
                    'farm_id' => $farm->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'updated_farms' => $updated,
            'failed_farms' => $failed,
        ];
    }

    /**
     * Poultry Temperature-Humidity Index (THI = T - (0.55 - 0.0055 * RH) * (T - 14.5)).
     */
    public function calculateThi(float $tempMaxC, float $humidityMaxPct): float
    {
        $rh = max(0.0, min(100.0, $humidityMaxPct));

        return round($tempMaxC - (0.55 - 0.0055 * $rh) * ($tempMaxC - 14.5), 2);
    }

    public function classifyStress(
        float $tempMaxC,
        float $tempMinC,
        float $thi,
        float $precipitationMm,
        float $windKmh,
    ): WeatherStressLevel {
        if ($thi >= 30.0 || $tempMaxC >= 38.0) {
            return WeatherStressLevel::SevereHeat;
        }

        if ($precipitationMm >= 25.0 || $windKmh >= 45.0) {
            return WeatherStressLevel::StormRisk;
        }

        if ($thi >= 27.0 || $tempMaxC >= 34.0) {
            return WeatherStressLevel::ModerateHeat;
        }

        if ($tempMinC <= 14.0) {
            return WeatherStressLevel::ColdStress;
        }

        return WeatherStressLevel::Normal;
    }

    /**
     * @param  array{
     *     forecast_date: string,
     *     temp_max_c: float,
     *     temp_min_c: float,
     *     humidity_max_pct: float,
     *     precipitation_mm: float,
     *     wind_speed_max_kmh: float
     * }  $day
     */
    public function buildAdvice(WeatherStressLevel $level, array $day): string
    {
        return match ($level) {
            WeatherStressLevel::SevereHeat => "Outside forecast shows {$day['temp_max_c']}°C heat. Open all curtains, check cool water drinkers, give vitamin C / electrolytes, and avoid moving birds in afternoon.",
            WeatherStressLevel::ModerateHeat => "Warm day ahead ({$day['temp_max_c']}°C). Keep pens well aired and refill cool water tanks early.",
            WeatherStressLevel::StormRisk => "Strong rain ({$day['precipitation_mm']}mm) or wind ({$day['wind_speed_max_kmh']} km/h) expected. Secure roofs, lower side curtains against rain splash, and check drainage.",
            WeatherStressLevel::ColdStress => "Cool night expected (down to {$day['temp_min_c']}°C). Close side curtains at dusk and watch brooder heaters for young chicks.",
            WeatherStressLevel::Normal => 'Outside forecast looks comfortable for poultry. Keep normal pen checks.',
        };
    }
}
