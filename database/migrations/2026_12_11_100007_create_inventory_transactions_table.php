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
        Schema::create('inventory_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->decimal('input_quantity', 12, 3);
            $table->string('input_unit', 30);
            $table->decimal('quantity_base', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->date('transaction_date')->index();
            $table->foreignId('poultry_batch_id')->nullable()->constrained('poultry_batches')->nullOnDelete();
            $table->foreignId('flock_allocation_id')->nullable()->constrained('flock_allocations')->nullOnDelete();
            $table->foreignId('pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->foreignId('inventory_transfer_id')->nullable()->constrained('inventory_transfers')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('daily_log_uuid')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};
