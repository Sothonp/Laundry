<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // EXP-YYYYMMDD-0001
            $table->string('description', 255);
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            // Payment source = which account the money left (KHR cash / USD cash / ABA).
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount', 18, 2);
            $table->decimal('exchange_rate', 18, 4)->default(1);
            $table->decimal('amount_khr', 18, 2);

            $table->dateTime('expensed_at');
            $table->date('expense_date');
            $table->string('status', 10)->default('active'); // active | voided
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['expense_date', 'status']);
            $table->index(['cash_register_id', 'expense_date']);
        });

        // Manual cash in/out that is neither a customer payment nor an expense
        // (e.g. owner withdraws cash, bank deposit, float top-up).
        Schema::create('cash_register_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->string('direction', 3); // in | out
            $table->decimal('amount', 18, 2);
            $table->string('category', 40);
            $table->string('note', 255)->nullable();
            $table->dateTime('occurred_at');
            $table->date('movement_date');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['cash_register_id', 'movement_date']);
        });

        // One row per account per business day once the admin has counted the money.
        Schema::create('cash_register_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->date('business_date');
            $table->decimal('opening_balance', 18, 2);
            $table->decimal('expected_closing', 18, 2);
            $table->decimal('actual_balance', 18, 2);
            $table->decimal('difference', 18, 2); // actual - expected
            $table->string('notes', 255)->nullable();
            $table->foreignId('reconciled_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('reconciled_at');
            $table->timestamps();

            // One count per account per day. Explicit name: the automatic one is 67 characters, over MySQL's 64 limit.
            $table->unique(['cash_register_id', 'business_date'], 'reconciliation_register_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_register_reconciliations');
        Schema::dropIfExists('cash_register_movements');
        Schema::dropIfExists('expenses');
    }
};
