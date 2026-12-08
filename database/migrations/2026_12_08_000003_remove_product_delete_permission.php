<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The roles that held product.delete by the catalog of the previous version, per guard.
     *
     * @var array<string, list<string>>
     */
    private const GRANTS = [
        'backpack' => ['admin'],
        'web' => [
            'frontend_user',
            'frontend_user_plus',
        ],
    ];

    /**
     * Products are archived, never deleted (D-050, point 20). Deleting a permission removes its grants to roles
     * and users.
     */
    public function up(): void
    {
        $query = Permission::query();
        $query->where('name', 'product.delete');
        $query->delete();

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::GRANTS as $guard => $roleNames) {
            $permission = Permission::findOrCreate('product.delete', $guard);
            foreach ($roleNames as $roleName) {
                $role = Role::findOrCreate($roleName, $guard);
                $role->givePermissionTo($permission);
            }
        }

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }
};
