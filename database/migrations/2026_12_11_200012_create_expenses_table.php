<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('expense_category_id')->constrained('expense_categories');
            $table->foreignId('poultry_batch_id')->nullable()->constrained('poultry_batches')->nullOnDelete();
            $table->date('expense_date')->index();
            $table->string('description', 255);
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 40)->default('cash');
            $table->string('vendor_name', 150)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
