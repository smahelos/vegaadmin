<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Products are archived instead of deleted; archiving replaces the active flag, and the default flag nothing read
 * goes away (D-050, point 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'products',
            function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable()->after('image');
            },
        );
        // An inactive product becomes an archived one, so it stays out of the capacity and the picker
        $products = DB::table('products');
        $products->where('is_active', false);
        $products->update(['archived_at' => now()]);

        Schema::table(
            'products',
            function (Blueprint $table): void {
                $table->dropIndex('idx_products_user_name');
                $table->index(
                    [
                        'user_id',
                        'archived_at',
                        'name',
                    ],
                    'idx_products_user_archived_name',
                );
                $table->dropColumn(
                    [
                        'is_default',
                        'is_active',
                    ],
                );
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'products',
            function (Blueprint $table): void {
                $table->boolean('is_default')->default(false)->after('description');
                $table->boolean('is_active')->default(true)->after('is_default');
            },
        );
        $products = DB::table('products');
        $products->whereNotNull('archived_at');
        $products->update(['is_active' => false]);

        Schema::table(
            'products',
            function (Blueprint $table): void {
                $table->dropIndex('idx_products_user_archived_name');
                $table->index(['user_id', 'name'], 'idx_products_user_name');
                $table->dropColumn('archived_at');
            },
        );
    }
};
