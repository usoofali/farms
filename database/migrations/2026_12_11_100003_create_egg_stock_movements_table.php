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
        Schema::create('egg_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('egg_grade_id')->constrained('egg_grades');
            $table->date('movement_date')->index();
            $table->string('type', 40)->index();
            $table->integer('quantity_eggs');
            $table->integer('balance_after_eggs');
            $table->string('reference_type', 150)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();

            $table->index(['farm_id', 'egg_grade_id', 'id'], 'egg_stock_farm_grade_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('egg_stock_movements');
    }
};
