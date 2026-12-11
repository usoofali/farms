<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('farms:backup-db')->dailyAt('02:00');
Schedule::command('farms:fetch-weather')->dailyAt('06:00');
Schedule::command('farms:evaluate-alerts')->twiceDaily(7, 18);
