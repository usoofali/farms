<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenMeteoWeatherProvider implements WeatherProviderInterface
{
    /**
     * @return list<array{
     *     forecast_date: string,
     *     temp_max_c: float,
     *     temp_min_c: float,
     *     humidity_max_pct: float,
     *     precipitation_mm: float,
     *     wind_speed_max_kmh: float
     * }>
     */
    public function fetchFourDayForecast(float $latitude, float $longitude, string $timezone = 'Africa/Lagos'): array
    {
        $response = Http::timeout(10)
            ->acceptJson()
            ->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'daily' => 'temperature_2m_max,temperature_2m_min,relative_humidity_2m_max,precipitation_sum,wind_speed_10m_max',
                'forecast_days' => 4,
                'timezone' => $timezone,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Unable to reach Open-Meteo weather service (HTTP '.$response->status().').');
        }

        $daily = $response->json('daily');
        if (! is_array($daily) || empty($daily['time']) || ! is_array($daily['time'])) {
            return [];
        }

        $results = [];
        $times = array_values($daily['time']);

        foreach ($times as $idx => $date) {
            $results[] = [
                'forecast_date' => (string) $date,
                'temp_max_c' => round((float) ($daily['temperature_2m_max'][$idx] ?? 0), 2),
                'temp_min_c' => round((float) ($daily['temperature_2m_min'][$idx] ?? 0), 2),
                'humidity_max_pct' => round((float) ($daily['relative_humidity_2m_max'][$idx] ?? 0), 2),
                'precipitation_mm' => round((float) ($daily['precipitation_sum'][$idx] ?? 0), 2),
                'wind_speed_max_kmh' => round((float) ($daily['wind_speed_10m_max'][$idx] ?? 0), 2),
            ];
        }

        return $results;
    }
}
