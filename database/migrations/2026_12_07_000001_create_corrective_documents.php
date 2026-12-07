<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Type-specific tables of a corrective document (D-044, D-050 point 15): the corrected invoice and the reason, and
 * for each difference line the line it changes. The composite foreign keys let only a line of a corrective document
 * refer to another line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'issued_document_lines',
            function (Blueprint $table): void {
                $table->unique(['id', 'document_id'], 'issued_document_lines_id_document_unique');
            },
        );

        Schema::create(
            'corrective_documents',
            function (Blueprint $table): void {
                $table->unsignedBigInteger('document_id')->primary();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->string('reason', 255);

                $table->foreign('document_id')->references('id')->on('issued_documents')->cascadeOnDelete();
                $table->foreign('invoice_id')->references('id')->on('issued_documents')->restrictOnDelete();
            },
        );

        Schema::create(
            'corrective_document_lines',
            function (Blueprint $table): void {
                $table->unsignedBigInteger('line_id')->primary();
                $table->unsignedBigInteger('document_id')->index();
                $table->unsignedBigInteger('corrected_line_id')->index();

                $table->foreign(['line_id', 'document_id'], 'corrective_document_lines_line_foreign')
                    ->references(['id', 'document_id'])
                    ->on('issued_document_lines')
                    ->cascadeOnDelete();
                $table->foreign('document_id')
                    ->references('document_id')
                    ->on('corrective_documents')
                    ->cascadeOnDelete();
                $table->foreign('corrected_line_id')
                    ->references('id')
                    ->on('issued_document_lines')
                    ->restrictOnDelete();
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('corrective_document_lines');
        Schema::dropIfExists('corrective_documents');
        Schema::table(
            'issued_document_lines',
            function (Blueprint $table): void {
                $table->dropUnique('issued_document_lines_id_document_unique');
            },
        );
    }
};
