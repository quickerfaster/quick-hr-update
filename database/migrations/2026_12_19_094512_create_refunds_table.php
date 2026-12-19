<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create refunds table for billing_admin refund workflow.
     *
     * Refunds above config('tenancy.refund_approval_threshold') require
     * super_admin approval (dual control for large financial operations).
     */
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->string('status')->default('pending_approval'); // pending_approval, approved, rejected, processed
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->string('paystack_refund_code')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
