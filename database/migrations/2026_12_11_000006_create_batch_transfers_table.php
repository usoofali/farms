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
        Schema::create('batch_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('from_allocation_id')->constrained('flock_allocations');
            $table->foreignId('to_allocation_id')->constrained('flock_allocations');
            $table->foreignId('from_farm_id')->constrained('farms');
            $table->foreignId('from_pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->foreignId('to_farm_id')->constrained('farms');
            $table->foreignId('to_pen_id')->constrained('pens');
            $table->date('transfer_date');
            $table->unsignedInteger('quantity');
            $table->boolean('capacity_override')->default(false);
            $table->text('override_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batch_transfers');
    }
};
