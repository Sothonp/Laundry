<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\CashRegister;
use App\Models\ExchangeRate;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Services\BusinessSettings;
use Illuminate\Database\Seeder;

/**
 * Static configuration the app cannot run without. Safe to run repeatedly:
 * it never overwrites anything an admin has since changed (prices, rate, profile).
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $today = now()->toDateString();

        // The three separate money accounts. Starting balances are 0 until the admin sets them.
        $registers = [
            ['code' => 'khr_cash', 'name' => 'KHR Cash Register', 'currency' => 'KHR', 'type' => 'cash', 'sort_order' => 1],
            ['code' => 'usd_cash', 'name' => 'USD Cash Register', 'currency' => 'USD', 'type' => 'cash', 'sort_order' => 2],
            ['code' => 'aba_khr', 'name' => 'ABA Account (KHR)', 'currency' => 'KHR', 'type' => 'digital', 'sort_order' => 3],
        ];
        foreach ($registers as $r) {
            CashRegister::firstOrCreate(['code' => $r['code']], $r + ['initial_balance' => 0, 'initial_date' => $today]);
        }

        $methods = [
            ['code' => PaymentMethod::KHR_CASH, 'name' => 'KHR Cash', 'currency' => 'KHR', 'register' => 'khr_cash', 'sort_order' => 1],
            ['code' => PaymentMethod::USD_CASH, 'name' => 'USD Cash', 'currency' => 'USD', 'register' => 'usd_cash', 'sort_order' => 2],
            ['code' => PaymentMethod::ABA_KHQR, 'name' => 'ABA KHQR', 'currency' => 'KHR', 'register' => 'aba_khr', 'sort_order' => 3],
        ];
        foreach ($methods as $m) {
            PaymentMethod::firstOrCreate(['code' => $m['code']], [
                'name' => $m['name'],
                'currency' => $m['currency'],
                'cash_register_id' => CashRegister::where('code', $m['register'])->value('id'),
                'provider' => 'manual', // Phase 1: ABA KHQR is recorded by hand. No bank connection.
                'requires_reference' => false,
                'is_active' => true,
                'sort_order' => $m['sort_order'],
            ]);
        }

        $categories = [
            'Electricity', 'Water', 'Detergent and washing supplies', 'Employee salaries',
            'Equipment maintenance', 'Rent', 'Transportation', 'Other expenses',
        ];
        foreach ($categories as $i => $name) {
            ExpenseCategory::firstOrCreate(['name' => $name], ['sort_order' => $i + 1, 'is_active' => true]);
        }

        // Opening exchange rate; the admin changes it under Settings.
        if (! ExchangeRate::exists()) {
            ExchangeRate::create([
                'usd_to_khr' => '4000.0000',
                'effective_at' => now(),
                'note' => 'Initial rate',
            ]);
        }

        $settings = app(BusinessSettings::class);
        foreach (BusinessSettings::DEFAULTS as $key => $value) {
            if (BusinessSetting::where('key', $key)->doesntExist()) {
                $settings->set($key, $value);
            }
        }
    }
}
