<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The supplier's VAT payer flag of a received document is prefilled from its contact (D-051, point 8); a contact is a
 * non-payer until the user sets it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'contacts',
            function (Blueprint $table): void {
                $table->boolean('is_vat_payer')->default(false)->after('contact_person');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'contacts',
            function (Blueprint $table): void {
                $table->dropColumn('is_vat_payer');
            },
        );
    }
};
