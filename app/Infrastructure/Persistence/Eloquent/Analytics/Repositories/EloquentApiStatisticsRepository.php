<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Repositories;

use App\Application\Analytics\Contracts\ApiStatisticsRepository;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Infrastructure\Persistence\Eloquent\Analytics\Queries\CustomerRevenueQuery;
use App\Infrastructure\Persistence\Eloquent\Analytics\Queries\RevenueQuery;
use App\Models\IssuedDocument;
use App\Models\ReceivedDocument;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class EloquentApiStatisticsRepository implements ApiStatisticsRepository
{
    /** Status bucket of unpaid invoices past their due date; overdue is derived, not stored */
    private const OVERDUE = 'overdue';

    private const FULLY_CORRECTED = 'fully_corrected';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    public function monthlyRevenue(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): array {
        $query = $this->invoices(
            $scope,
            $from,
            $to,
            $contactIds,
        );
        $query->select(
            DB::raw(
                'DATE_FORMAT(issued_documents.tax_point_date, "%Y-%m") as month',
            ),
            DB::raw('SUM(' . RevenueQuery::BASE . ') as total'),
        );
        // A corrective document is paid with its invoice: the invoice carries the payment of the whole case
        RevenueQuery::withCaseInvoice($query);
        $query->selectRaw(
            'SUM(CASE WHEN ' . RevenueQuery::CASE_STATUS . ' = ? THEN ' . RevenueQuery::BASE . ' ELSE 0 END) as paid',
            [InvoiceStatus::PAID->value],
        );
        $query->groupBy('month');
        $query->orderBy('month');

        return $this->rows($query);
    }

    public function customerRevenue(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): array {
        $query = $this->invoices(
            $scope,
            $from,
            $to,
            $contactIds,
        );
        $query = CustomerRevenueQuery::group($query);
        $query->orderByDesc('total');
        $query->limit(10);

        return $this->rows($query);
    }

    public function revenue(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): array {
        $query = $this->invoices(
            $scope,
            $from,
            $to,
            $contactIds,
        );
        $query->select(
            DB::raw(
                'DATE_FORMAT(issued_documents.tax_point_date, "%Y-%m") as month',
            ),
            DB::raw('SUM(' . RevenueQuery::BASE . ') as amount'),
            DB::raw('"revenue" as type'),
        );
        $query->groupBy('month');

        return $this->rows($query);
    }

    public function expenses(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
    ): array {
        // The month of the DUZP, of the date for an other expense (docs/design/DESIGN_RECEIVED_DOCUMENTS.md)
        $date = 'COALESCE(received_documents.tax_point_date, received_documents.expense_date)';
        // A document with VAT counts its base from the VAT summary, a document without VAT has no VAT lines
        $vat = DB::table('received_vat_lines');
        $vat->select('document_id');
        $vat->selectRaw('SUM(base) AS base');
        $vat->groupBy('document_id');

        $query = ReceivedDocument::query();
        $query->leftJoinSub(
            $vat,
            'received_vat',
            'received_vat.document_id',
            '=',
            'received_documents.id',
        );
        $query->where('received_documents.user_id', $scope->owner->value);
        $query->whereRaw(
            $date . ' >= ?',
            [$from->format('Y-m-d')],
        );
        $query->when(
            $to !== null,
            fn (Builder $query) => $query->whereRaw(
                $date . ' <= ?',
                [$to?->format('Y-m-d')],
            ),
        );
        $query->select(
            DB::raw('DATE_FORMAT(' . $date . ', "%Y-%m") as month'),
            DB::raw(
                'SUM(COALESCE(received_vat.base, received_documents.total)) as amount',
            ),
            DB::raw('"expense" as type'),
        );
        $query->groupBy('month');

        return $this->rows($query);
    }

    public function invoiceStatus(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): array {
        $query = $this->invoices(
            $scope,
            $from,
            $to,
            $contactIds,
        );
        $query->where('issued_documents.type', DocumentType::INVOICE->value);
        RevenueQuery::withCorrections($query, $scope);
        $today = $this->clock->today();
        $unpaid = array_map(static fn (InvoiceStatus $status): string => $status->value, InvoiceStatus::unpaid());
        $placeholders = implode(
            ', ',
            array_fill(
                0,
                count($unpaid),
                '?',
            ),
        );
        $query->selectRaw(
            'CASE WHEN ' . RevenueQuery::FULLY_CORRECTED . ' THEN ? WHEN issued_documents.payment_status IN (' . $placeholders . ') AND ' . RevenueQuery::AMOUNT_OWED . ' > 0 AND DATE_ADD(issued_documents.issue_date, INTERVAL issued_documents.due_in DAY) < ? THEN ? ELSE issued_documents.payment_status END as status',
            [
                self::FULLY_CORRECTED,
                ...$unpaid,
                $today->format('Y-m-d'),
                self::OVERDUE,
            ],
        );
        $query->selectRaw('COUNT(*) as count');
        $query->groupBy('status');

        return $this->rows($query);
    }

    public function paymentMethods(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): array {
        $query = $this->invoices(
            $scope,
            $from,
            $to,
            $contactIds,
        );
        $query->where('issued_documents.type', DocumentType::INVOICE->value);
        $query->select(
            'payment_methods.slug as method',
            'payment_methods.name as method_name',
            DB::raw('SUM(' . RevenueQuery::BASE . ') as total'),
            DB::raw('COUNT(*) as count'),
        );
        $query->leftJoin(
            'payment_methods',
            'issued_documents.payment_method_id',
            '=',
            'payment_methods.id',
        );
        $query->whereNotNull('issued_documents.payment_method_id');
        $query->groupBy('method', 'method_name');
        $query->orderBy('total', 'desc');

        return $this->rows($query);
    }

    /**
     * Issued invoices of the user with their tax point in the date range, optionally of the given customers only.
     *
     * @param  list<ContactId>  $contactIds
     * @return Builder<IssuedDocument>
     */
    private function invoices(
        ReadScope $scope,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): Builder {
        $query = RevenueQuery::issued();
        $query->where('issued_documents.user_id', $scope->owner->value);
        $query->where(
            'issued_documents.tax_point_date',
            '>=',
            $from->format('Y-m-d'),
        );
        $query->when(
            $to !== null,
            fn (Builder $query) => $query->where(
                'issued_documents.tax_point_date',
                '<=',
                $to?->format('Y-m-d'),
            ),
        );
        $query->when(
            $contactIds !== [],
            fn (Builder $query) => $query->whereIn(
                'issued_documents.contact_id',
                array_map(static fn (ContactId $id): int => $id->value, $contactIds),
            ),
        );

        return $query;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query): array
    {
        $baseQuery = $query->toBase();
        $rows = $baseQuery->get();

        return array_values(
            array_map(
                static fn (object $row): array => (array) $row,
                $rows->all(),
            ),
        );
    }
}
