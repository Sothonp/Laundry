<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // PAY-YYYYMMDD-0001
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();

            // What the customer handed over, in its ORIGINAL currency. Never converted in place.
            $table->char('currency', 3);
            $table->decimal('amount', 18, 2);
            // KHR per 1 unit of `currency`, frozen at payment time (1 for KHR). Later rate changes never touch it.
            $table->decimal('exchange_rate', 18, 4)->default(1);
            $table->decimal('amount_khr', 18, 2);
            // Riel handed back to the customer as change (cash only); leaves the KHR drawer.
            $table->decimal('change_khr', 18, 2)->default(0);
            // amount_khr - change_khr: the portion applied against the order total.
            $table->decimal('credited_khr', 18, 2);

            $table->string('status', 12)->index();
            $table->string('provider', 30)->default('manual');
            // Free text for staff (e.g. last digits of the ABA transaction ID) or a provider reference (Phase 2).
            $table->string('reference', 100)->nullable()->index();

            // Actual payment received moment: this, not the order date, decides which day's income it is.
            $table->dateTime('paid_at');
            $table->date('paid_date');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();

            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();

            // A refund is an outflow on its own date; the original payment stays on its original date.
            $table->dateTime('refunded_at')->nullable();
            $table->date('refunded_date')->nullable();
            $table->decimal('refunded_amount', 18, 2)->nullable(); // original currency
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_reason', 255)->nullable();

            $table->timestamps();

            $table->index(['paid_date', 'status']);
            $table->index(['payment_method_id', 'paid_date']);
            $table->index('refunded_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
