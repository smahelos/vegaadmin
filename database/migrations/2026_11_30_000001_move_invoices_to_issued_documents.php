<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns of the document table as old name => new name.
     */
    private const DOCUMENT_COLUMNS = [
        'invoice_vs' => 'number',
        'invoice_ks' => 'constant_symbol',
        'invoice_ss' => 'specific_symbol',
        'invoice_text' => 'note',
        'payment_amount' => 'total',
        'payment_currency' => 'currency',
        'document_language' => 'language',
    ];

    /**
     * Indexes of the document table by their name without the table prefix; the composite foreign keys use the
     * indexes of the same name.
     */
    private const DOCUMENT_INDEXES = [
        '%s_user_number_unique',
        'idx_%s_user_created',
        'idx_%s_user_issue_date',
        'idx_%s_payment_calc',
        '%s_user_id_index',
        '%s_payment_method_id_index',
        '%s_business_foreign',
        '%s_contact_foreign',
        '%s_bank_account_foreign',
        '%s_user_id_contact_id_index',
        '%s_user_id_customer_name_index',
        'idx_%s_user_payment_status',
        '%s_issued_by_foreign',
    ];

    /**
     * All document types share one table (D-044); only an invoice carries the payment status (D-050, point 18).
     */
    public function up(): void
    {
        $this->dropForeignKeys(
            'invoices',
            'invoice_products',
            'invoice_id',
        );
        DB::statement('ALTER TABLE invoices DROP CHECK invoices_due_in_range');
        Schema::rename('invoices', 'issued_documents');
        Schema::rename('invoice_products', 'issued_document_lines');
        Schema::table(
            'issued_documents',
            function (Blueprint $table): void {
                // Spelled out, because Larastan reads the schema from literal Blueprint calls
                $table->renameColumn('invoice_vs', 'number');
                $table->renameColumn('invoice_ks', 'constant_symbol');
                $table->renameColumn('invoice_ss', 'specific_symbol');
                $table->renameColumn('invoice_text', 'note');
                $table->renameColumn('payment_amount', 'total');
                $table->renameColumn('payment_currency', 'currency');
                $table->renameColumn('document_language', 'language');
                $table->renameIndex('invoices_user_number_unique', 'issued_documents_user_number_unique');
                $table->renameIndex('idx_invoices_user_created', 'idx_issued_documents_user_created');
                $table->renameIndex('idx_invoices_user_issue_date', 'idx_issued_documents_user_issue_date');
                $table->renameIndex('idx_invoices_payment_calc', 'idx_issued_documents_payment_calc');
                $table->renameIndex('invoices_user_id_index', 'issued_documents_user_id_index');
                $table->renameIndex('invoices_payment_method_id_index', 'issued_documents_payment_method_id_index');
                $table->renameIndex('invoices_business_foreign', 'issued_documents_business_foreign');
                $table->renameIndex('invoices_contact_foreign', 'issued_documents_contact_foreign');
                $table->renameIndex('invoices_bank_account_foreign', 'issued_documents_bank_account_foreign');
                $table->renameIndex('invoices_user_id_contact_id_index', 'issued_documents_user_id_contact_id_index');
                $table->renameIndex('invoices_user_id_customer_name_index', 'issued_documents_user_id_customer_name_index');
                $table->renameIndex('idx_invoices_user_payment_status', 'idx_issued_documents_user_payment_status');
                $table->renameIndex('invoices_issued_by_foreign', 'issued_documents_issued_by_foreign');
                // The default fills the existing rows; a new row states its type
                $table->string('type', 30)->default('invoice')->after('user_id');
                $table->string('payment_status', 20)->nullable()->change();
            },
        );
        DB::statement(
            'ALTER TABLE issued_documents ALTER COLUMN type DROP DEFAULT',
        );
        Schema::table(
            'issued_document_lines',
            function (Blueprint $table): void {
                $table->renameColumn('invoice_id', 'document_id');
                $table->renameIndex('idx_invoice_products_invoice_created', 'idx_issued_document_lines_document_created');
                $table->renameIndex('idx_invoice_products_product_created', 'idx_issued_document_lines_product_created');
            },
        );
        Schema::table(
            'vat_lines',
            function (Blueprint $table): void {
                $table->renameColumn('invoice_id', 'document_id');
                $table->renameIndex('vat_lines_invoice_id_foreign', 'vat_lines_document_id_foreign');
            },
        );
        $this->addForeignKeys(
            'issued_documents',
            'issued_document_lines',
            'document_id',
        );
        DB::statement(
            'ALTER TABLE issued_documents ADD CONSTRAINT issued_documents_due_in_range CHECK (due_in BETWEEN 0 AND 365)',
        );
        DB::statement(
            'ALTER TABLE issued_documents ADD CONSTRAINT issued_documents_payment_status_type'
            . " CHECK ((type = 'invoice') = (payment_status IS NOT NULL))",
        );
        $this->createActivityView('issued_documents', "AND i.type = 'invoice'");
    }

    public function down(): void
    {
        // Other types cannot exist without the type column; delete them while their lines still cascade
        $query = DB::table('issued_documents');
        $query->whereNull('payment_status');
        $query->delete();
        DB::statement(
            'ALTER TABLE issued_documents DROP CHECK issued_documents_payment_status_type',
        );
        DB::statement(
            'ALTER TABLE issued_documents DROP CHECK issued_documents_due_in_range',
        );
        $this->dropForeignKeys(
            'issued_documents',
            'issued_document_lines',
            'document_id',
        );
        Schema::table(
            'vat_lines',
            function (Blueprint $table): void {
                $table->renameIndex('vat_lines_document_id_foreign', 'vat_lines_invoice_id_foreign');
                $table->renameColumn('document_id', 'invoice_id');
            },
        );
        Schema::table(
            'issued_document_lines',
            function (Blueprint $table): void {
                $table->renameIndex('idx_issued_document_lines_product_created', 'idx_invoice_products_product_created');
                $table->renameIndex('idx_issued_document_lines_document_created', 'idx_invoice_products_invoice_created');
                $table->renameColumn('document_id', 'invoice_id');
            },
        );
        Schema::table(
            'issued_documents',
            function (Blueprint $table): void {
                $table->string('payment_status', 20)->nullable(false)->change();
                $table->dropColumn('type');
                foreach (self::DOCUMENT_INDEXES as $index) {
                    $table->renameIndex(
                        sprintf($index, 'issued_documents'),
                        sprintf($index, 'invoices'),
                    );
                }
                foreach (self::DOCUMENT_COLUMNS as $old => $new) {
                    $table->renameColumn($new, $old);
                }
            },
        );
        Schema::rename('issued_document_lines', 'invoice_products');
        Schema::rename('issued_documents', 'invoices');
        $this->addForeignKeys(
            'invoices',
            'invoice_products',
            'invoice_id',
        );
        DB::statement(
            'ALTER TABLE invoices ADD CONSTRAINT invoices_due_in_range CHECK (due_in BETWEEN 0 AND 365)',
        );
        $this->createActivityView('invoices', '');
    }

    /**
     * MySQL cannot rename a foreign key, so the keys are dropped before the rename and added again after it.
     */
    private function dropForeignKeys(
        string $documents,
        string $lines,
        string $documentColumn,
    ): void {
        Schema::table(
            $documents,
            function (Blueprint $table) use ($documents): void {
                foreach (
                    [
                        'bank_account',
                        'business',
                        'contact',
                        'issued_by',
                        'payment_method_id',
                        'user_id',
                    ] as $key
                ) {
                    $table->dropForeign($documents . '_' . $key . '_foreign');
                }
            },
        );
        Schema::table(
            $lines,
            function (Blueprint $table) use ($lines, $documentColumn): void {
                $table->dropForeign($lines . '_' . $documentColumn . '_foreign');
                $table->dropForeign($lines . '_product_id_foreign');
            },
        );
        Schema::table(
            'vat_lines',
            function (Blueprint $table) use ($documentColumn): void {
                $table->dropForeign('vat_lines_' . $documentColumn . '_foreign');
            },
        );
    }

    private function addForeignKeys(
        string $documents,
        string $lines,
        string $documentColumn,
    ): void {
        Schema::table(
            $documents,
            function (Blueprint $table) use ($documents): void {
                $table->foreign(['bank_account_id', 'business_id'], $documents . '_bank_account_foreign')
                    ->references(['id', 'business_id'])->on('bank_accounts')->restrictOnDelete();
                $table->foreign(['business_id', 'user_id'], $documents . '_business_foreign')
                    ->references(['id', 'user_id'])->on('businesses')->restrictOnDelete();
                $table->foreign(['contact_id', 'user_id'], $documents . '_contact_foreign')
                    ->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
                $table->foreign('issued_by', $documents . '_issued_by_foreign')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('payment_method_id', $documents . '_payment_method_id_foreign')
                    ->references('id')->on('payment_methods')->restrictOnDelete();
                $table->foreign('user_id', $documents . '_user_id_foreign')
                    ->references('id')->on('users')->restrictOnDelete();
            },
        );
        Schema::table(
            $lines,
            function (Blueprint $table) use ($documents, $lines, $documentColumn): void {
                $table->foreign($documentColumn, $lines . '_' . $documentColumn . '_foreign')
                    ->references('id')->on($documents)->cascadeOnDelete();
                $table->foreign('product_id', $lines . '_product_id_foreign')
                    ->references('id')->on('products')->restrictOnDelete();
            },
        );
        Schema::table(
            'vat_lines',
            function (Blueprint $table) use ($documents, $documentColumn): void {
                $table->foreign($documentColumn, 'vat_lines_' . $documentColumn . '_foreign')
                    ->references('id')->on($documents)->cascadeOnDelete();
            },
        );
    }

    /**
     * Only issued invoices count as activity, dated by when they were issued; the windows count distinct
     * documents, because the joined businesses, contacts and products repeat each row.
     */
    private function createActivityView(string $documents, string $typeCondition): void
    {
        DB::statement(
            <<<SQL
            CREATE OR REPLACE VIEW user_activity_summary AS
            SELECT
                u.id AS user_id,
                u.name AS user_name,
                u.email AS user_email,
                COUNT(DISTINCT i.id) AS total_invoices,
                COUNT(DISTINCT c.id) AS total_businesses,
                COUNT(DISTINCT s.id) AS total_contacts,
                COUNT(DISTINCT p.id) AS total_products,
                MAX(i.issued_at) AS last_invoice_date,
                COUNT(DISTINCT CASE WHEN i.issued_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN i.id END) AS invoices_last_30_days,
                COUNT(DISTINCT CASE WHEN i.issued_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN i.id END) AS invoices_last_7_days
            FROM users u
            LEFT JOIN {$documents} i ON u.id = i.user_id AND i.issued_at IS NOT NULL {$typeCondition}
            LEFT JOIN businesses c ON u.id = c.user_id
            LEFT JOIN contacts s ON u.id = s.user_id
            LEFT JOIN products p ON u.id = p.user_id
            GROUP BY u.id, u.name, u.email
            SQL,
        );
    }
};
