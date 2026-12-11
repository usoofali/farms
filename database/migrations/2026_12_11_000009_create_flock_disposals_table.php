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
        Schema::create('flock_disposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('pen_id')->nullable()->constrained('pens')->nullOnDelete();
            $table->foreignId('poultry_batch_id')->constrained('poultry_batches')->cascadeOnDelete();
            $table->foreignId('flock_allocation_id')->constrained('flock_allocations')->cascadeOnDelete();
            $table->date('disposal_date');
            $table->string('method', 40)->index();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->decimal('total_amount', 14, 2)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->text('reason');
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flock_disposals');
    }
};
