<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Authorization;

use App\Domain\User\Enums\Permission;
use App\Models\Permission as PermissionModel;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\Support\RunsMigrationFile;
use Tests\TestCase;

final class ProductPermissionMigrationTest extends TestCase
{
    use RunsMigrationFile;

    private const MIGRATION = '2026_12_08_000002_add_product_archive_and_category_permissions.php';

    /**
     * The migration reads the holders of product.delete, which the next migration removes.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateDown('2026_12_08_000003_remove_product_delete_permission.php');
    }

    #[Test]
    public function holders_of_product_deletion_can_archive_and_restore(): void
    {
        $role = Role::create(['name' => 'custom_editor', 'guard_name' => 'web']);
        $role->givePermissionTo(
            PermissionModel::findByName('product.delete', 'web'),
        );
        $userFactory = User::factory();
        $holder = $userFactory->create();
        $holder->givePermissionTo(
            PermissionModel::findByName('product.delete', 'backpack'),
        );

        $this->migrateUp(self::MIGRATION);

        $role = Role::findByName('custom_editor', 'web');
        $this->assertTrue(
            $role->hasPermissionTo(Permission::PRODUCT_ARCHIVE->value, 'web'),
        );
        $this->assertTrue(
            $role->hasPermissionTo(Permission::PRODUCT_RESTORE->value, 'web'),
        );
        $this->assertTrue(
            $holder->hasDirectPermission(
                PermissionModel::findByName(Permission::PRODUCT_ARCHIVE->value, 'backpack'),
            ),
        );
    }

    #[Test]
    public function admin_holders_of_a_product_operation_get_the_same_category_operation(): void
    {
        $role = Role::create(['name' => 'catalog_admin', 'guard_name' => 'backpack']);
        $role->givePermissionTo(
            PermissionModel::findByName(Permission::PRODUCT_UPDATE->value, 'backpack'),
        );

        $this->migrateUp(self::MIGRATION);

        $role = Role::findByName('catalog_admin', 'backpack');
        $this->assertTrue(
            $role->hasPermissionTo(Permission::PRODUCT_CATEGORY_UPDATE->value, 'backpack'),
        );
        $this->assertFalse(
            $role->hasPermissionTo(Permission::PRODUCT_CATEGORY_DELETE->value, 'backpack'),
        );
    }
}
