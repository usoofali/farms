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
        Schema::create('production_cycles', function (Blueprint $table): void {
            $table->id();
            $table->string('cycle_code', 60)->unique();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('laying_start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->text('closure_notes')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_cycles');
    }
};
