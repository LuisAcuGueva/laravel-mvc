<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Se puede ejecutar varias veces. Deja cada rol de config/access.php con exactamente
 * los permisos que allí figuran; los roles que no estén en el archivo no se tocan.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $permissions = config('access.permissions');

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // DatabaseSeeder usa WithoutModelEvents: la caché no se invalida sola.
        $registrar->forgetCachedPermissions();

        foreach (config('access.roles') as $name => $allowed) {
            Role::findOrCreate($name, 'web')->syncPermissions($allowed === '*' ? $permissions : $allowed);
        }

        $registrar->forgetCachedPermissions();
    }
}
