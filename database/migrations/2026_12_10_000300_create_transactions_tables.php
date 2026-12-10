<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // LND-YYYYMMDD-0001
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();

            // Set by the system in Asia/Phnom_Penh; never typed by staff.
            $table->dateTime('transacted_at');
            $table->date('transaction_date')->index();

            // Orders are priced in KHR.
            $table->decimal('subtotal_khr', 18, 2);
            $table->decimal('additional_charge_khr', 18, 2)->default(0);
            $table->decimal('discount_khr', 18, 2)->default(0);
            $table->decimal('total_khr', 18, 2);

            // Cached sum of credited_khr over received payments; recomputed inside the same DB transaction.
            $table->decimal('paid_khr', 18, 2)->default(0);
            $table->string('payment_status', 10)->default('unpaid')->index();
            $table->string('status', 12)->default('active')->index(); // active | cancelled

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['transaction_date', 'status']);
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('service_name', 120); // snapshot, so price/name changes never rewrite history
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price_khr', 18, 2);
            $table->decimal('subtotal_khr', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_items');
        Schema::dropIfExists('transactions');
    }
};
