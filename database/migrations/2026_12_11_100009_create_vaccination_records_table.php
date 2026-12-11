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
        Schema::create('vaccination_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('vaccination_schedule_id')->nullable()->constrained('vaccination_schedules')->nullOnDelete();
            $table->string('vaccine_name', 150);
            $table->date('scheduled_date')->index();
            $table->date('administered_date')->nullable();
            $table->string('status', 30)->default('scheduled')->index();
            $table->unsignedInteger('birds_vaccinated')->nullable();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->decimal('quantity_used', 12, 3)->nullable();
            $table->string('administered_by', 150)->nullable();
            $table->text('observations')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vaccination_records');
    }
};
