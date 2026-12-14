<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categories belong to the user instead of being shared reference data (D-051, point 14). The shared rows go away:
 * Billex is not in production, and every account gets its default set from CreateDefaultReceivedDocumentCategories.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->dropForeign('received_documents_category_id_foreign');
                $table->dropIndex('received_documents_category_id_foreign');
            },
        );
        $documents = DB::table('received_documents');
        $documents->update(['category_id' => null]);
        $categories = DB::table('received_document_categories');
        $categories->delete();

        Schema::table(
            'received_document_categories',
            function (Blueprint $table): void {
                $table->dropUnique('received_document_categories_slug_unique');
                $table->dropColumn(
                    [
                        'slug',
                        'description',
                        'color',
                        'is_active',
                    ],
                );
                $table->foreignId('user_id')->after('id')->constrained()->restrictOnDelete();
                $table->timestamp('archived_at')->nullable()->after('name');
                // The target of the documents' composite key, which keeps a document on its owner's categories
                $table->unique(['id', 'user_id']);
                // Archived categories included, so a name never means two categories of one user
                $table->unique(['user_id', 'name']);
            },
        );
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $foreign = $table->foreign(['category_id', 'user_id'], 'received_documents_category_foreign');
                $foreign->references(['id', 'user_id']);
                $foreign->on('received_document_categories');
                $foreign->restrictOnDelete();
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->dropForeign('received_documents_category_foreign');
                $table->dropIndex('received_documents_category_foreign');
            },
        );
        $documents = DB::table('received_documents');
        $documents->update(['category_id' => null]);
        $categories = DB::table('received_document_categories');
        $categories->delete();

        Schema::table(
            'received_document_categories',
            function (Blueprint $table): void {
                // The foreign key uses the (user_id, name) index, so it goes first
                $table->dropForeign(['user_id']);
                $table->dropUnique(['user_id', 'name']);
                $table->dropUnique(['id', 'user_id']);
                $table->dropColumn(
                    [
                        'user_id',
                        'archived_at',
                    ],
                );
                $table->string('slug')->after('name');
                $table->text('description')->nullable()->after('slug');
                $table->string('color')->nullable()->after('description')->comment('Color code for visual representation');
                $table->boolean('is_active')->default(true)->after('color');
                $table->unique('slug', 'received_document_categories_slug_unique');
            },
        );
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $foreign = $table->foreign('category_id', 'received_documents_category_id_foreign');
                $foreign->references('id');
                $foreign->on('received_document_categories');
                $foreign->restrictOnDelete();
            },
        );
    }
};
