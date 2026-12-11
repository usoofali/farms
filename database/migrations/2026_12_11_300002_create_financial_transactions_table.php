<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('farm_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 64)->unique();
            $table->date('transaction_date');
            $table->string('type', 32);
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('category', 64);
            $table->string('description', 255);
            $table->string('related_type', 120)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();

            $table->index(['financial_account_id', 'transaction_date'], 'fin_tx_acct_date_idx');
            $table->index(['related_type', 'related_id'], 'fin_tx_related_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
