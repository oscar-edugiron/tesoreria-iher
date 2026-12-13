<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Only institutional catalogs are seeded: roles and permissions, the official
     * subsedes, and the grades and careers (only on a fresh install). Accounts are created with
     * `php artisan iher:create-initial-admin` and the user administration screens.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(SubsedesSeeder::class);
        $this->call(GradesAndCareersSeeder::class);
    }
}
