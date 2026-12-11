<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farm_weather_forecasts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $table->date('forecast_date');
            $table->decimal('temp_max_c', 5, 2);
            $table->decimal('temp_min_c', 5, 2);
            $table->decimal('humidity_max_pct', 5, 2);
            $table->decimal('precipitation_mm', 6, 2)->default(0);
            $table->decimal('wind_speed_max_kmh', 6, 2)->default(0);
            $table->decimal('thi_max', 5, 2);
            $table->string('stress_level', 32);
            $table->text('advisory_summary');
            $table->string('provider', 40)->default('open_meteo');
            $table->timestamp('fetched_at');
            $table->timestamps();

            $table->unique(['farm_id', 'forecast_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_weather_forecasts');
    }
};
