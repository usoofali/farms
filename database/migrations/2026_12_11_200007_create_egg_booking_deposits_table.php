<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('egg_booking_deposits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('egg_booking_id')->constrained('egg_bookings')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('type', 30)->default('deposit')->index();
            $table->decimal('amount', 14, 2);
            $table->string('method', 40);
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('egg_booking_deposits');
    }
};
