<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds configuration and the first admin only. No fake transactions or
     * payments are ever created: every figure in the app comes from real entries.
     */
    public function run(): void
    {
        $this->call([
            ReferenceDataSeeder::class,
            ServiceSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
