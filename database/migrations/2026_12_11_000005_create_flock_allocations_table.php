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
        Schema::create('flock_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('production_cycle_id')->constrained('production_cycles')->cascadeOnDelete();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->unsignedInteger('initial_quantity');
            $table->unsignedInteger('current_population');
            $table->date('allocated_at');
            $table->string('status', 30)->default('active')->index();
            $table->timestamps();

            $table->index(['farm_id', 'pen_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flock_allocations');
    }
};
