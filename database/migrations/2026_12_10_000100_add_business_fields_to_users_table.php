<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('employee')->after('password')->index();
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('phone', 30)->nullable()->after('is_active');
            // Employees may only record expenses when an admin grants this.
            $table->boolean('can_record_expenses')->default(false)->after('phone');
            $table->timestamp('last_login_at')->nullable()->after('can_record_expenses');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active', 'phone', 'can_record_expenses', 'last_login_at']);
        });
    }
};
