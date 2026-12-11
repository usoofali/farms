<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('product_type', 40)->default('eggs')->index();
            $table->foreignId('egg_grade_id')->nullable()->constrained('egg_grades')->nullOnDelete();
            $table->foreignId('poultry_batch_id')->nullable()->constrained('poultry_batches')->nullOnDelete();
            $table->string('description', 180);
            $table->string('unit', 30)->default('crate');
            $table->decimal('quantity', 10, 2);
            $table->unsignedInteger('quantity_eggs')->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
