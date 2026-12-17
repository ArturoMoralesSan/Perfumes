<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            MenuSeeder::class,
            PaymentMethodSeeder::class,
            PerfumeCatalogSeeder::class,
            AromaSeeder::class,
            FragranceInventorySeeder::class,
            UserSeeder::class,
        ]);
    }
}
