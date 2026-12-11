<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * New name of each permission on every guard that has it. Renaming the row keeps every grant, so the catalog is
     * not synced here.
     */
    private const PERMISSIONS = [
        'expense.create' => 'received_document.create',
        'expense.delete' => 'received_document.delete',
        'expense.update' => 'received_document.update',
        'expense.view' => 'received_document.view',
    ];

    /**
     * Expenses become received documents in the code, the tables, the permissions and the entity limit (D-051,
     * point 1); no behaviour changes.
     */
    public function up(): void
    {
        $this->dropForeignKeys('expenses');
        DB::statement(
            'ALTER TABLE expenses DROP CHECK expenses_bank_account_contact',
        );
        Schema::rename('expense_categories', 'received_document_categories');
        Schema::rename('expenses', 'received_documents');
        Schema::table(
            'received_document_categories',
            function (Blueprint $table): void {
                $table->renameIndex('expense_categories_slug_unique', 'received_document_categories_slug_unique');
            },
        );
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                // Spelled out, because Larastan reads the schema from literal Blueprint calls
                $table->renameColumn('expense_date', 'date');
                $table->renameIndex('expenses_category_id_foreign', 'received_documents_category_id_foreign');
                $table->renameIndex('expenses_payment_method_id_foreign', 'received_documents_payment_method_id_foreign');
                $table->renameIndex('expenses_status_id_foreign', 'received_documents_status_id_foreign');
                $table->renameIndex('expenses_business_foreign', 'received_documents_business_foreign');
                $table->renameIndex('expenses_contact_foreign', 'received_documents_contact_foreign');
                $table->renameIndex('expenses_bank_account_foreign', 'received_documents_bank_account_foreign');
                $table->renameIndex('expenses_user_id_contact_id_index', 'received_documents_user_id_contact_id_index');
                $table->renameIndex('idx_expenses_user_created', 'idx_received_documents_user_created');
            },
        );
        $this->addForeignKeys('received_documents', 'received_document_categories');
        DB::statement(
            'ALTER TABLE received_documents ADD CONSTRAINT received_documents_bank_account_contact'
            . ' CHECK (bank_account_id IS NULL OR contact_id IS NOT NULL)',
        );
        Schema::table(
            'role_limits',
            function (Blueprint $table): void {
                $table->renameColumn('expenses', 'received_documents');
            },
        );
        $this->renamePermissions(self::PERMISSIONS);
    }

    public function down(): void
    {
        $this->renamePermissions(
            array_flip(self::PERMISSIONS),
        );
        Schema::table(
            'role_limits',
            function (Blueprint $table): void {
                $table->renameColumn('received_documents', 'expenses');
            },
        );
        DB::statement(
            'ALTER TABLE received_documents DROP CHECK received_documents_bank_account_contact',
        );
        $this->dropForeignKeys('received_documents');
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->renameColumn('date', 'expense_date');
                $table->renameIndex('received_documents_category_id_foreign', 'expenses_category_id_foreign');
                $table->renameIndex('received_documents_payment_method_id_foreign', 'expenses_payment_method_id_foreign');
                $table->renameIndex('received_documents_status_id_foreign', 'expenses_status_id_foreign');
                $table->renameIndex('received_documents_business_foreign', 'expenses_business_foreign');
                $table->renameIndex('received_documents_contact_foreign', 'expenses_contact_foreign');
                $table->renameIndex('received_documents_bank_account_foreign', 'expenses_bank_account_foreign');
                $table->renameIndex('received_documents_user_id_contact_id_index', 'expenses_user_id_contact_id_index');
                $table->renameIndex('idx_received_documents_user_created', 'idx_expenses_user_created');
            },
        );
        Schema::table(
            'received_document_categories',
            function (Blueprint $table): void {
                $table->renameIndex('received_document_categories_slug_unique', 'expense_categories_slug_unique');
            },
        );
        Schema::rename('received_documents', 'expenses');
        Schema::rename('received_document_categories', 'expense_categories');
        $this->addForeignKeys('expenses', 'expense_categories');
        DB::statement(
            'ALTER TABLE expenses ADD CONSTRAINT expenses_bank_account_contact'
            . ' CHECK (bank_account_id IS NULL OR contact_id IS NOT NULL)',
        );
    }

    /**
     * MySQL cannot rename a foreign key, so the keys are dropped before the rename and added again after it.
     */
    private function dropForeignKeys(string $documents): void
    {
        Schema::table(
            $documents,
            function (Blueprint $table) use ($documents): void {
                foreach (
                    [
                        'bank_account',
                        'business',
                        'category_id',
                        'contact',
                        'payment_method_id',
                        'status_id',
                        'user_id',
                    ] as $key
                ) {
                    $table->dropForeign($documents . '_' . $key . '_foreign');
                }
            },
        );
    }

    private function addForeignKeys(
        string $documents,
        string $categories,
    ): void {
        Schema::table(
            $documents,
            function (Blueprint $table) use ($documents, $categories): void {
                $table->foreign(['bank_account_id', 'contact_id'], $documents . '_bank_account_foreign')
                    ->references(['id', 'contact_id'])->on('bank_accounts')->restrictOnDelete();
                $table->foreign(['business_id', 'user_id'], $documents . '_business_foreign')
                    ->references(['id', 'user_id'])->on('businesses')->restrictOnDelete();
                $table->foreign('category_id', $documents . '_category_id_foreign')
                    ->references('id')->on($categories)->restrictOnDelete();
                $table->foreign(['contact_id', 'user_id'], $documents . '_contact_foreign')
                    ->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
                $table->foreign('payment_method_id', $documents . '_payment_method_id_foreign')
                    ->references('id')->on('payment_methods')->restrictOnDelete();
                $table->foreign('status_id', $documents . '_status_id_foreign')
                    ->references('id')->on('statuses')->restrictOnDelete();
                $table->foreign('user_id', $documents . '_user_id_foreign')
                    ->references('id')->on('users')->restrictOnDelete();
            },
        );
    }

    /**
     * @param  array<string, string>  $renames
     */
    private function renamePermissions(array $renames): void
    {
        DB::transaction(
            function () use ($renames): void {
                foreach ($renames as $from => $to) {
                    $permissionQuery = Permission::where('name', $from);
                    $permissionQuery->update(['name' => $to]);
                }
            },
        );

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
    }
};
