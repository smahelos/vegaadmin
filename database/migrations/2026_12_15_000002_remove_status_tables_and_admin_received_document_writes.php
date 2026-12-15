<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const REMOVED = [
        'received_document.create',
        'received_document.update',
        'status.create',
        'status.update',
        'status.delete',
        'status.view',
    ];

    /**
     * The admin shows received documents read-only (D-051, point 9), and the expense statuses were the only
     * statuses, so the status tables and their admin screens go away (docs/design/DESIGN_RECEIVED_DOCUMENTS.md).
     * Deleting a permission removes its grants to roles and users; the owners keep their `web` permissions.
     */
    public function up(): void
    {
        Schema::dropIfExists('statuses');
        Schema::dropIfExists('status_categories');

        $query = Permission::query();
        $query->where('guard_name', 'backpack');
        $query->whereIn('name', self::REMOVED);
        $query->delete();

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }

    /**
     * Restores the empty tables and the permissions; the admin role gets them back from the catalog of the
     * previous version and the statuses from its ReferenceDataSeeder.
     */
    public function down(): void
    {
        Schema::create(
            'status_categories',
            function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->timestamps();
            },
        );
        Schema::create(
            'statuses',
            function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->foreignId('category_id')->nullable()->constrained('status_categories')->nullOnDelete();
                $table->string('color')->nullable()->comment('CSS class of the status colour');
                $table->boolean('is_active')->default(true)->comment('Whether the status is active and can be selected');
                $table->timestamps();
            },
        );

        $roleQuery = Role::query();
        $roleQuery->where('guard_name', 'backpack');
        $roleQuery->where('name', 'admin');
        $admin = $roleQuery->first();
        foreach (self::REMOVED as $name) {
            $permission = Permission::findOrCreate($name, 'backpack');
            $admin?->givePermissionTo($permission);
        }

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }
};
