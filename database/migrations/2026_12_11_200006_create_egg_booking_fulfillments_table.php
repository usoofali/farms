<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('egg_booking_fulfillments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('egg_booking_id')->constrained('egg_bookings')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('egg_grade_id')->constrained('egg_grades');
            $table->unsignedInteger('crates_fulfilled');
            $table->unsignedInteger('eggs_fulfilled');
            $table->timestamp('fulfilled_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('egg_booking_fulfillments');
    }
};
