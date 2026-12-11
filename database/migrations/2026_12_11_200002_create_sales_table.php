<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 50)->unique();
            $table->foreignId('farm_id')->constrained('farms');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('egg_booking_id')->nullable()->constrained('egg_bookings')->nullOnDelete();
            $table->date('sale_date')->index();
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->decimal('balance_due', 14, 2);
            $table->string('payment_status', 30)->default('unpaid')->index();
            $table->string('status', 30)->default('completed')->index();
            $table->boolean('reservation_override')->default(false);
            $table->text('reservation_override_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
