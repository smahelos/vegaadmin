<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Queries;

use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class CorrectionTotalsQuery
{
    /** An invoice selected by `join()` whose case totals zero after at least one issued corrective document */
    public const FULLY_CORRECTED = 'COALESCE(case_corrections.corrections_count, 0) > 0'
        . ' AND issued_documents.total + COALESCE(case_corrections.corrections_total, 0) = 0';

    /**
     * Selects the invoices with `corrections_total` and `corrections_count` of their issued corrective documents;
     * a draft corrective document does not count. An owner's scope sums only that owner's corrective documents.
     *
     * @param  Builder<IssuedDocument>  $query
     */
    public static function join(Builder $query, ReadScope|AllOwnersScope $scope): void
    {
        $corrections = DB::table('corrective_documents');
        $corrections->join(
            'issued_documents as correction',
            'correction.id',
            '=',
            'corrective_documents.document_id',
        );
        $corrections->whereNotNull('correction.issued_at');
        if ($scope instanceof ReadScope) {
            $corrections->where('correction.user_id', $scope->owner->value);
        }
        $corrections->select('corrective_documents.invoice_id');
        $corrections->selectRaw('SUM(correction.total) AS corrections_total');
        $corrections->selectRaw('COUNT(*) AS corrections_count');
        $corrections->groupBy('corrective_documents.invoice_id');

        $query->leftJoinSub(
            $corrections,
            'case_corrections',
            'case_corrections.invoice_id',
            '=',
            'issued_documents.id',
        );
        $query->select('issued_documents.*');
        $query->addSelect(
            'case_corrections.corrections_total',
            'case_corrections.corrections_count',
        );
    }
}
