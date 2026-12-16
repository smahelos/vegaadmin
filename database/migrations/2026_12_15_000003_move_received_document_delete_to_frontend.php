<?php

declare(strict_types=1);

use App\Infrastructure\Authorization\Services\PermissionCatalogSync;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const NAME = 'received_document.delete';

    /**
     * The owner deletes a received document from its frontend detail and the admin no longer deletes (PRD received
     * documents, sections 6 and 7): the backpack permission goes away and the sync creates the web one with the
     * catalog's grants of the frontend roles.
     */
    public function up(): void
    {
        $query = Permission::query();
        $query->where('guard_name', 'backpack');
        $query->where('name', self::NAME);
        $query->delete();

        $catalogSync = app(PermissionCatalogSync::class);
        $catalogSync->sync();
    }

    /**
     * Restores the admin permission; the web one is deleted with its grants, as the previous catalog had none.
     */
    public function down(): void
    {
        $query = Permission::query();
        $query->where('guard_name', 'web');
        $query->where('name', self::NAME);
        $query->delete();

        $roleQuery = Role::query();
        $roleQuery->where('guard_name', 'backpack');
        $roleQuery->where('name', 'admin');
        $admin = $roleQuery->first();
        $permission = Permission::findOrCreate(self::NAME, 'backpack');
        $admin?->givePermissionTo($permission);

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }
};
