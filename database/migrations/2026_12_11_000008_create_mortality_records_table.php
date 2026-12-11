<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mortality_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('flock_allocation_id')->constrained('flock_allocations')->cascadeOnDelete();
            $table->date('record_date')->index();
            $table->string('type', 30)->default('mortality')->index();
            $table->unsignedInteger('quantity');
            $table->string('reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->uuid('daily_log_uuid')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mortality_records');
    }
};
