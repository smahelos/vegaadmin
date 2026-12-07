<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Queries;

use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RevenueQuery
{
    /** Revenue is the tax base: the payment amount without the VAT of its lines; a non-payer's invoice has none */
    public const BASE = 'issued_documents.total - COALESCE(invoice_vat.vat, 0)';

    /**
     * Issued invoices with the sum of their VAT joined as `invoice_vat.vat`; a draft is no revenue.
     *
     * @return Builder<IssuedDocument>
     */
    public static function issued(): Builder
    {
        $vat = DB::table('vat_lines');
        $vat->select('document_id');
        $vat->selectRaw('SUM(vat) AS vat');
        $vat->groupBy('document_id');

        $query = IssuedDocument::query();
        $query->whereNotNull('issued_documents.issued_at');
        $query->leftJoinSub(
            $vat,
            'invoice_vat',
            'invoice_vat.document_id',
            '=',
            'issued_documents.id',
        );

        return $query;
    }
}
