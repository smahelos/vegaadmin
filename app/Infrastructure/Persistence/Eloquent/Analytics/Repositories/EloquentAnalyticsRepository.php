<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Repositories;

use App\Domain\Analytics\Contracts\AnalyticsReadRepositoryInterface;
use App\Domain\Analytics\DTO\PlatformStatisticsDTO;
use App\Domain\Analytics\DTO\UserActivityStatisticsDTO;
use App\Domain\Analytics\DTO\UserStatisticsDTO;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\Persistence\Eloquent\Analytics\Mappers\EloquentAnalyticsMapper;
use App\Infrastructure\Persistence\Eloquent\Analytics\Queries\CustomerRevenueQuery;
use App\Infrastructure\Persistence\Eloquent\Analytics\Queries\RevenueQuery;
use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserActivitySummary;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentAnalyticsRepository implements AnalyticsReadRepositoryInterface
{
    public function getUserStats(ReadScope $scope): UserStatisticsDTO
    {
        $query = RevenueQuery::issued();
        $query->where('issued_documents.user_id', $scope->owner->value);
        // Revenue includes every document type (D-050), the count only invoices
        $revenue = $query->sum(
            DB::raw(RevenueQuery::BASE),
        );
        $query->where('issued_documents.type', DocumentType::INVOICE->value);
        $invoices = $query->count();
        $query = Contact::where('user_id', $scope->owner->value);
        $contacts = $query->count();
        $query = Business::where('user_id', $scope->owner->value);
        $businesses = $query->count();

        return new UserStatisticsDTO(
            $invoices,
            $contacts,
            $businesses,
            Money::fromString(
                (string) $revenue,
                Currency::CZK,
            ),
        );
    }

    public function getCustomersWithTotals(ReadScope $scope): array
    {
        $query = RevenueQuery::issued();
        $query->where('issued_documents.user_id', $scope->owner->value);
        $query = CustomerRevenueQuery::group($query);
        $query->orderByDesc('total');
        $baseQuery = $query->toBase();
        $rows = $baseQuery->get();
        $customers = $rows->map(
            fn (object $row) => EloquentAnalyticsMapper::customer(
                $row->contact_id === null ? null : (int) $row->contact_id,
                (string) $row->customer_name,
                (string) $row->total,
            ),
        );
        $customers = $customers->all();

        // The dashboard filter also offers contacts that do not yet have invoices.
        $query = Contact::where('user_id', $scope->owner->value);
        $contactIds = $rows->pluck('contact_id');
        $contactIds = $contactIds->filter();
        $query->whereNotIn(
            'id',
            $contactIds->all(),
        );
        $query->orderBy('name');
        $contacts = $query->get();
        foreach ($contacts as $contact) {
            $customers[] = EloquentAnalyticsMapper::customer(
                $contact->id,
                $contact->name,
                '0',
            );
        }

        return $customers;
    }

    public function getPlatformStatistics(
        AllOwnersScope $scope,
        DateTimeImmutable $recentSince,
        DateTimeImmutable $monthStart,
    ): PlatformStatisticsDTO {
        $query = IssuedDocument::whereNotNull('issued_at');
        $query->where('type', DocumentType::INVOICE->value);
        $invoices = $query->count();
        $query = Contact::whereNull('archived_at');
        $contacts = $query->count();
        $query = Business::whereNull('archived_at');
        $businesses = $query->count();
        $users = User::count();
        $query = IssuedDocument::where(
            'issued_at',
            '>=',
            $recentSince,
        );
        $query->where('type', DocumentType::INVOICE->value);
        $recentInvoices = $query->count();
        $query = Contact::whereNull('archived_at');
        $query->where(
            'created_at',
            '>=',
            $recentSince,
        );
        $recentContacts = $query->count();
        $query = Subscription::where('status', 'active');
        $activeSubscriptions = $query->count();

        return new PlatformStatisticsDTO(
            $invoices,
            $contacts,
            $businesses,
            $users,
            $recentInvoices,
            $recentContacts,
            $activeSubscriptions,
            $this->revenueByCurrency(null),
            $this->revenueByCurrency($monthStart),
        );
    }

    public function getUserActivity(AllOwnersScope $scope, int $mostActiveLimit): UserActivityStatisticsDTO
    {
        $users = UserActivitySummary::count();
        $query = UserActivitySummary::where(
            'invoices_last_30_days',
            '>',
            0,
        );
        $activeUsers = $query->count();
        $query = UserActivitySummary::where(
            'invoices_last_30_days',
            '>=',
            20,
        );
        $highActivityUsers = $query->count();
        $query = UserActivitySummary::where('invoices_last_30_days', 0);
        $inactiveUsers = $query->count();
        $query = UserActivitySummary::where(
            'invoices_last_30_days',
            '>',
            0,
        );
        $query->orderByDesc('invoices_last_30_days');
        $query->limit($mostActiveLimit);
        $summaries = $query->get();
        $mostActive = $summaries->map(
            fn (UserActivitySummary $summary) => EloquentAnalyticsMapper::userActivity($summary),
        );

        return new UserActivityStatisticsDTO(
            $users,
            $activeUsers,
            $highActivityUsers,
            $inactiveUsers,
            array_values(
                $mostActive->all(),
            ),
        );
    }

    /**
     * @return list<Money> one sum per currency, ordered by its code
     */
    private function revenueByCurrency(?DateTimeImmutable $since): array
    {
        $query = RevenueQuery::issued();
        if ($since !== null) {
            $query->where(
                'issued_documents.tax_point_date',
                '>=',
                $since->format('Y-m-d'),
            );
        }
        $query->select('issued_documents.currency');
        $query->selectRaw('SUM(' . RevenueQuery::BASE . ') AS total');
        $query->groupBy('issued_documents.currency');
        $query->orderBy('issued_documents.currency');
        $baseQuery = $query->toBase();
        $rows = $baseQuery->get();
        $revenue = [];
        foreach ($rows as $row) {
            $revenue[] = Money::fromString(
                (string) $row->total,
                Currency::from((string) $row->currency),
            );
        }

        return $revenue;
    }
}
