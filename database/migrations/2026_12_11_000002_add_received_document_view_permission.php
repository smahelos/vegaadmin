<?php

declare(strict_types=1);

use App\Infrastructure\Authorization\Services\PermissionCatalogSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Grant the frontend roles received_document.view on the web guard, so owners download their attachments.
     */
    public function up(): void
    {
        $catalogSync = app(PermissionCatalogSync::class);
        $catalogSync->sync();
    }

    /**
     * The permission may already be granted to users and roles, so it is kept.
     */
    public function down(): void {}
};
