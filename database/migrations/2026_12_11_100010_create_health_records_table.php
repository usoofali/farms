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
        Schema::create('health_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->foreignId('flock_allocation_id')->nullable()->constrained('flock_allocations')->nullOnDelete();
            $table->date('record_date')->index();
            $table->string('type', 40)->index();
            $table->string('title', 180);
            $table->string('medication_name', 150)->nullable();
            $table->string('dosage', 100)->nullable();
            $table->decimal('cost', 12, 2)->default(0);
            $table->string('vet_name', 150)->nullable();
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
        Schema::dropIfExists('health_records');
    }
};
