<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Queries;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RevenueQuery
{
    /** Revenue is the tax base: the payment amount without the VAT of its lines; a non-payer's invoice has none */
    public const BASE = 'invoices.payment_amount - COALESCE(invoice_vat.vat, 0)';

    /**
     * Issued invoices with the sum of their VAT joined as `invoice_vat.vat`; a draft is no revenue.
     *
     * @return Builder<Invoice>
     */
    public static function issued(): Builder
    {
        $vat = DB::table('vat_lines');
        $vat->select('invoice_id');
        $vat->selectRaw('SUM(vat) AS vat');
        $vat->groupBy('invoice_id');

        $query = Invoice::query();
        $query->whereNotNull('invoices.issued_at');
        $query->leftJoinSub(
            $vat,
            'invoice_vat',
            'invoice_vat.invoice_id',
            '=',
            'invoices.id',
        );

        return $query;
    }
}
