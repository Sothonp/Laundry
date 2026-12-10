<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * The shop's price list (riel). Safe to run repeatedly: a service that already exists is left
 * exactly as it is, so a price an admin has changed under Services & Pricing is never overwritten.
 *
 * Washing: two machine sizes (15 kg and 20 kg), three water temperatures. One unit = one load.
 * Dryer: one unit = one 5-minute cycle, so 20 minutes is quantity 4.
 */
class ServiceSeeder extends Seeder
{
    public const SERVICES = [
        ['code' => 'wash_15_cold', 'name' => 'Wash 15 kg - Cold water', 'price_khr' => 6000],
        ['code' => 'wash_15_warm', 'name' => 'Wash 15 kg - Warm water', 'price_khr' => 7000],
        ['code' => 'wash_15_hot', 'name' => 'Wash 15 kg - Hot water', 'price_khr' => 8000],
        ['code' => 'wash_20_cold', 'name' => 'Wash 20 kg - Cold water', 'price_khr' => 8000],
        ['code' => 'wash_20_warm', 'name' => 'Wash 20 kg - Warm water', 'price_khr' => 9000],
        ['code' => 'wash_20_hot', 'name' => 'Wash 20 kg - Hot water', 'price_khr' => 10000],
        ['code' => 'dry_5min', 'name' => 'Dryer - 5 minutes', 'price_khr' => 1000],
    ];

    public function run(): void
    {
        foreach (self::SERVICES as $i => $service) {
            Service::firstOrCreate(
                ['code' => $service['code']],
                $service + ['sort_order' => $i + 1, 'is_active' => true],
            );
        }
    }
}
