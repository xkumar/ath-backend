<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);
        $this->call(HomepageSeeder::class);
        $this->call(MenuSeeder::class);
        $this->call(FormSeeder::class);
        $this->call(SiteSettingsSeeder::class);
        $this->call(PackingListSeeder::class);

        if (! app()->isProduction()) {
            $this->call(TestDataSeeder::class);
        }
    }
}
