<?php

declare(strict_types=1);

use App\Infrastructure\Authorization\Services\PermissionCatalogSync;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Each permission whose holders also need the new ones: archiving and restoring take the place of deleting a
     * product, and the admin's product category screen checks product_category.* instead of product.*.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const SUCCESSORS = [
        'backpack' => [
            'product.delete' => [
                'product.archive',
                'product.restore',
                'product_category.delete',
            ],
            'product.view' => ['product_category.view'],
            'product.create' => ['product_category.create'],
            'product.update' => ['product_category.update'],
        ],
        'web' => [
            'product.delete' => [
                'product.archive',
                'product.restore',
            ],
        ],
    ];

    /**
     * Creates the new permissions with the catalog's grants, and gives them to every other role and user holding
     * the permission they take over. Additive: permissions granted through PermissionManager stay.
     */
    public function up(): void
    {
        $catalogSync = app(PermissionCatalogSync::class);
        $catalogSync->sync();

        DB::transaction(
            function (): void {
                foreach (self::SUCCESSORS as $guard => $successors) {
                    foreach ($successors as $held => $new) {
                        $permissionQuery = Permission::where('name', $held);
                        $permissionQuery->where('guard_name', $guard);
                        $permission = $permissionQuery->first();
                        if ($permission === null) {
                            continue;
                        }

                        // Models, not names: a user resolves a name in its default guard, not the permission's
                        $successorQuery = Permission::whereIn('name', $new);
                        $successorQuery->where('guard_name', $guard);
                        $granted = $successorQuery->get();
                        foreach ($permission->roles as $role) {
                            $role->givePermissionTo($granted);
                        }
                        foreach ($permission->users as $user) {
                            // Spatie names the holder class only in config; every guard authenticates App\Models\User
                            if (!$user instanceof User) {
                                throw new LogicException('A permission holder is not a user');
                            }
                            $user->givePermissionTo($granted);
                        }
                    }
                }
            },
        );

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }

    /**
     * Permissions may already be granted to users and roles, so they are kept.
     */
    public function down(): void {}
};
