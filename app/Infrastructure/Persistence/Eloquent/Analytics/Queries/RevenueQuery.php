<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Queries;

use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RevenueQuery
{
    /** Revenue is the tax base: the payment amount without the VAT of its lines; a non-payer's invoice has none */
    public const BASE = 'issued_documents.total - COALESCE(invoice_vat.vat, 0)';

    /** The amount owed of an invoice joined by `withCorrections()`: its total plus its issued corrective documents */
    public const AMOUNT_OWED = 'issued_documents.total + COALESCE(case_corrections.total, 0)';

    /** An invoice joined by `withCorrections()` whose case totals zero after at least one issued corrective document */
    public const FULLY_CORRECTED = 'case_corrections.documents > 0 AND ' . self::AMOUNT_OWED . ' = 0';

    /** The payment status of a document joined by `withCaseInvoice()`: a corrective document has its invoice's */
    public const CASE_STATUS = 'COALESCE(case_invoice.payment_status, issued_documents.payment_status)';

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

    /**
     * Joins the sum of the issued corrective documents of each invoice as `case_corrections.total`
     * and their number as `case_corrections.documents`, summing only the owner's corrective documents.
     *
     * @param  Builder<IssuedDocument>  $query
     */
    public static function withCorrections(Builder $query, ReadScope $scope): void
    {
        $corrections = DB::table('corrective_documents');
        $corrections->join(
            'issued_documents as correction',
            'correction.id',
            '=',
            'corrective_documents.document_id',
        );
        $corrections->whereNotNull('correction.issued_at');
        $corrections->where('correction.user_id', $scope->owner->value);
        $corrections->select('corrective_documents.invoice_id');
        $corrections->selectRaw('SUM(correction.total) AS total');
        $corrections->selectRaw('COUNT(*) AS documents');
        $corrections->groupBy('corrective_documents.invoice_id');
        $query->leftJoinSub(
            $corrections,
            'case_corrections',
            'case_corrections.invoice_id',
            '=',
            'issued_documents.id',
        );
    }

    /**
     * Joins the corrected invoice of a corrective document as `case_invoice`; an invoice joins none.
     *
     * @param  Builder<IssuedDocument>  $query
     */
    public static function withCaseInvoice(Builder $query): void
    {
        $query->leftJoin(
            'corrective_documents as case_link',
            'case_link.document_id',
            '=',
            'issued_documents.id',
        );
        $query->leftJoin(
            'issued_documents as case_invoice',
            'case_invoice.id',
            '=',
            'case_link.invoice_id',
        );
    }
}
