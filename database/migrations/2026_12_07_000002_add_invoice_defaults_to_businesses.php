<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The default currency and the QR payment switch of a business; issuing copies the switch to the document
 * (D-050, points 5 and 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'businesses',
            function (Blueprint $table): void {
                $table->string('currency', 3)->default('CZK')->after('document_language');
                $table->boolean('is_qr_payment')->default(true)->after('currency');
            },
        );
        Schema::table(
            'issued_documents',
            function (Blueprint $table): void {
                $table->boolean('is_qr_payment')->nullable()->after('register_entry');
            },
        );
        // Documents issued before the switch printed the QR payment
        $documents = DB::table('issued_documents');
        $documents->whereNotNull('issued_at')->update(['is_qr_payment' => true]);
    }

    public function down(): void
    {
        Schema::table(
            'issued_documents',
            function (Blueprint $table): void {
                $table->dropColumn('is_qr_payment');
            },
        );
        Schema::table(
            'businesses',
            function (Blueprint $table): void {
                $table->dropColumn(
                    [
                        'currency',
                        'is_qr_payment',
                    ],
                );
            },
        );
    }
};
