<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Only institutional catalogs are seeded: roles and permissions, and the
     * official subsedes. Accounts are created with
     * `php artisan iher:create-initial-admin` and the user administration screens.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(SubsedesSeeder::class);
    }
}
