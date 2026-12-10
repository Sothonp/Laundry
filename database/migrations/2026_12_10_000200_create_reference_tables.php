<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->nullable();
            $table->string('phone', 30)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('name_km', 120)->nullable();
            $table->decimal('price_khr', 18, 2);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // The three separate money accounts: KHR cash drawer, USD cash drawer, ABA (KHR).
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 80);
            $table->char('currency', 3);
            $table->string('type', 10); // cash | digital
            $table->decimal('initial_balance', 18, 2)->default(0);
            $table->date('initial_date')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 80);
            $table->char('currency', 3);
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            // 'manual' today. 'aba_payway' once Phase 2 is implemented; see config/payments.php.
            $table->string('provider', 30)->default('manual');
            $table->boolean('requires_reference')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Append-only history of the business exchange rate (KHR per 1 USD).
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('usd_to_khr', 18, 4);
            $table->dateTime('effective_at')->index();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Gap-free-per-day sequence numbers for LND-/PAY-/EXP- codes.
        Schema::create('daily_counters', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['daily_counters', 'business_settings', 'expense_categories', 'exchange_rates', 'payment_methods', 'cash_registers', 'services', 'customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
