<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = ['users.view', 'users.create', 'users.update', 'users.deactivate', 'dashboard.view', 'students.view', 'students.create', 'students.update', 'catalogs.manage', 'enrollments.view', 'enrollments.create', 'enrollments.update', 'fees.manage', 'charges.view', 'charges.create', 'charges.void', 'payments.create', 'receipts.view', 'receipts.void', 'reports.view', 'reports.income', 'reports.export', 'reports.filter-cashier', 'academic-results.manage', 'enrollment-transition.prepare', 'enrollment-transition.confirm', 'subsedes.manage', 'subsede-contributions.view', 'subsede-contributions.create', 'subsede-contributions.void', 'sales.create', 'document-requests.view', 'document-requests.create', 'document-requests.verify'];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate('Administrador', 'web')->givePermissionTo($permissions);
        Role::findOrCreate('Directora', 'web')->givePermissionTo('dashboard.view');
        Role::findOrCreate('Cajero', 'web')->givePermissionTo('dashboard.view');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
