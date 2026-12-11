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
        Schema::create('poultry_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_code', 50)->unique();
            $table->foreignId('origin_farm_id')->constrained('farms');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('breed', 100)->nullable();
            $table->date('hatch_date');
            $table->date('arrival_date');
            $table->unsignedInteger('ordered_quantity')->nullable();
            $table->unsignedInteger('initial_quantity');
            $table->unsignedInteger('current_population');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->text('quantity_variance_reason')->nullable();
            $table->date('brooding_start_date');
            $table->date('expected_transfer_date')->nullable();
            $table->string('stage', 30)->default('brooding')->index();
            $table->text('arrival_notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('poultry_batches');
    }
};
