<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('egg_bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('booking_reference', 50)->unique();
            $table->foreignId('farm_id')->nullable()->constrained('farms')->nullOnDelete();
            $table->string('fulfillment_scope', 30)->default('single_farm')->index();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('egg_grade_id')->nullable()->constrained('egg_grades')->nullOnDelete();
            $table->unsignedInteger('crates_ordered');
            $table->unsignedInteger('crates_fulfilled')->default(0);
            $table->unsignedInteger('crates_remaining');
            $table->decimal('agreed_crate_price', 12, 2)->nullable();
            $table->unsignedInteger('queue_position')->index();
            $table->date('projected_ready_date');
            $table->date('safe_promised_date');
            $table->date('promised_date');
            $table->string('status', 30)->default('queued')->index();
            $table->boolean('is_at_risk')->default(false)->index();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('egg_bookings');
    }
};
