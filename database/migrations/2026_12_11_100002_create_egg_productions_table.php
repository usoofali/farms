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
        Schema::create('egg_productions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('pen_id')->constrained('pens');
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('flock_allocation_id')->constrained('flock_allocations')->cascadeOnDelete();
            $table->date('production_date')->index();
            $table->foreignId('egg_grade_id')->constrained('egg_grades');
            $table->unsignedInteger('quantity_eggs');
            $table->decimal('measured_egg_mass_kg', 10, 3)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->uuid('daily_log_uuid')->nullable()->index();
            $table->timestamps();

            $table->unique(['flock_allocation_id', 'production_date', 'egg_grade_id'], 'egg_prod_alloc_date_grade_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('egg_productions');
    }
};
