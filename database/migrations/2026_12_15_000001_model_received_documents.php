<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Received documents get their types, dates, VAT payer flags, VAT summary and lines (D-051,
 * docs/design/DESIGN_RECEIVED_DOCUMENTS.md); the approval statuses and the payment method go away. Billex is not
 * in production, so the stored received documents are deleted instead of converted.
 */
return new class extends Migration
{
    /** @var array<string, string> CHECK constraints of received_documents by name */
    private const CHECKS = [
        'received_documents_tax_document' => "type = 'other_expense' OR (number IS NOT NULL AND issue_date IS NOT NULL"
            . ' AND tax_point_date IS NOT NULL AND is_customer_vat_payer IS NOT NULL'
            . ' AND is_supplier_vat_payer IS NOT NULL AND expense_date IS NULL)',
        'received_documents_other_expense' => "type <> 'other_expense' OR (expense_date IS NOT NULL AND number IS NULL"
            . ' AND issue_date IS NULL AND tax_point_date IS NULL AND received_date IS NULL AND due_date IS NULL'
            . ' AND is_customer_vat_payer IS NULL AND is_supplier_vat_payer IS NULL)',
        // The date of receipt exactly on a document with VAT, which both flags make
        'received_documents_received_date' => '(received_date IS NOT NULL)'
            . ' = (COALESCE(is_customer_vat_payer, 0) AND COALESCE(is_supplier_vat_payer, 0))',
        'received_documents_due_date' => "due_date IS NULL OR type = 'received_invoice'",
        'received_documents_total' => 'total >= 0',
    ];

    public function up(): void
    {
        $documents = DB::table('received_documents');
        $documents->delete();

        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->dropForeign('received_documents_category_foreign');
                $table->dropIndex('received_documents_category_foreign');
                $table->dropForeign('received_documents_payment_method_id_foreign');
                $table->dropForeign('received_documents_status_id_foreign');
                $table->dropColumn(
                    [
                        'category_id',
                        'payment_method_id',
                        'status_id',
                        'tax_amount',
                        'tax_included',
                    ],
                );
                $table->renameColumn('amount', 'total');
                $table->renameColumn('reference_number', 'reference');
                $table->renameColumn('description', 'note');
                $table->renameColumn('date', 'expense_date');
            },
        );
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->string('type', 30)->after('user_id');
                $table->string('number', 50)->nullable()->after('bank_account_id');
                $table->date('issue_date')->nullable()->after('reference');
                $table->date('tax_point_date')->nullable()->after('issue_date');
                $table->date('expense_date')->nullable()->change();
                $table->date('received_date')->nullable()->after('expense_date');
                $table->date('due_date')->nullable()->after('received_date');
                $table->boolean('is_customer_vat_payer')->nullable()->after('due_date');
                $table->boolean('is_supplier_vat_payer')->nullable()->after('is_customer_vat_payer');
                $table->decimal(
                    'total',
                    18,
                    2,
                )->change();
                // MySQL ignores a key with a NULL part: no company number or no document number is not checked
                $table->unique([
                    'user_id',
                    'supplier_company_number',
                    'number',
                ], 'received_documents_duplicate_unique');
            },
        );
        foreach (self::CHECKS as $name => $rule) {
            DB::statement(
                'ALTER TABLE received_documents ADD CONSTRAINT ' . $name . ' CHECK (' . $rule . ')',
            );
        }

        Schema::create(
            'received_vat_lines',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('document_id')->constrained('received_documents')->cascadeOnDelete();
                $table->decimal(
                    'rate',
                    5,
                    2,
                );
                $table->decimal(
                    'base',
                    18,
                    2,
                );
                $table->decimal(
                    'vat',
                    18,
                    2,
                );
                $table->timestamps();
                $table->unique(['document_id', 'rate']);
            },
        );
        DB::statement(
            'ALTER TABLE received_vat_lines ADD CONSTRAINT received_vat_lines_amounts CHECK (base >= 0 AND vat >= 0)',
        );

        Schema::create(
            'received_document_lines',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('document_id')->constrained('received_documents')->cascadeOnDelete();
                $table->string('description', 255);
                $table->foreignId('category_id')->constrained('received_document_categories')->restrictOnDelete();
                $table->boolean('is_small_asset')->default(false);
                // The base of the rate on a document with VAT, the amount without a rate otherwise
                $table->decimal(
                    'rate',
                    5,
                    2,
                )->nullable();
                $table->decimal(
                    'amount',
                    18,
                    2,
                );
                $table->timestamps();
            },
        );
        DB::statement(
            'ALTER TABLE received_document_lines ADD CONSTRAINT received_document_lines_amount CHECK (amount >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('received_document_lines');
        Schema::dropIfExists('received_vat_lines');
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement('ALTER TABLE received_documents DROP CHECK ' . $name);
        }
        $documents = DB::table('received_documents');
        $documents->delete();

        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->dropUnique('received_documents_duplicate_unique');
                $table->dropColumn(
                    [
                        'type',
                        'number',
                        'issue_date',
                        'tax_point_date',
                        'received_date',
                        'due_date',
                        'is_customer_vat_payer',
                        'is_supplier_vat_payer',
                    ],
                );
                $table->date('expense_date')->nullable(false)->change();
                $table->decimal(
                    'total',
                    15,
                    2,
                )->change();
                $table->renameColumn('total', 'amount');
                $table->renameColumn('reference', 'reference_number');
                $table->renameColumn('note', 'description');
                $table->renameColumn('expense_date', 'date');
            },
        );
        Schema::table(
            'received_documents',
            function (Blueprint $table): void {
                $table->foreignId('category_id')->nullable()->after('bank_account_id');
                $table->foreignId('payment_method_id')->nullable()->after('currency')->constrained()->restrictOnDelete();
                $table->decimal(
                    'tax_amount',
                    10,
                    2,
                )->default(0)->after('attachments');
                $table->boolean('tax_included')->default(true)->after('tax_amount');
                $table->foreignId('status_id')->nullable()->after('tax_included')->constrained('statuses')->restrictOnDelete();
                $table->foreign(['category_id', 'user_id'], 'received_documents_category_foreign')
                    ->references(['id', 'user_id'])
                    ->on('received_document_categories')
                    ->restrictOnDelete();
            },
        );
    }
};
