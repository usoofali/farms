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
        Schema::create('egg_grades', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('code', 30)->unique();
            $table->unsignedInteger('eggs_per_crate')->default(30);
            $table->decimal('default_crate_price', 12, 2)->default(0);
            $table->decimal('default_egg_weight_g', 6, 2)->nullable();
            $table->boolean('is_saleable')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('egg_grades');
    }
};
