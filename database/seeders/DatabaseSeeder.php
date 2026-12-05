<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The admin account always; the demo data only in a local environment.
     * (No WithoutModelEvents: the HasCode trait needs the `creating` event.)
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
