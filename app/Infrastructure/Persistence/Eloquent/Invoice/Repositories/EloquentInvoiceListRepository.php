<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Repositories;

use App\Domain\Invoice\Contracts\InvoiceListReadRepositoryInterface;
use App\Domain\Invoice\DTO\InvoiceSearch;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceListStatus;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentInvoiceListMapper;
use App\Infrastructure\Persistence\Eloquent\Invoice\Queries\CorrectionTotalsQuery;
use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;

final class EloquentInvoiceListRepository implements InvoiceListReadRepositoryInterface
{
    public function search(
        ReadScope $scope,
        InvoiceSearch $search,
        PageRequest $page,
    ): PaginatedResult {
        $query = IssuedDocument::query();
        $query->where('type', DocumentType::INVOICE->value);
        $query->with('paymentMethod');
        $query->where('user_id', $scope->owner->value);
        CorrectionTotalsQuery::join($query, $scope);
        if ($search->term !== '') {
            $query->where(
                static function (Builder $query) use ($search): void {
                    $query->where(
                        'number',
                        'like',
                        '%' . $search->term . '%',
                    );
                    $query->orWhere(
                        'customer_name',
                        'like',
                        '%' . $search->term . '%',
                    );
                },
            );
        }
        if ($search->status !== null) {
            // A draft stores a pending status, but has no payment status until it is issued
            $query->whereNotNull('issued_at');
            // "Fully corrected" replaces the payment status, as the list shows it
            if ($search->status === InvoiceListStatus::FULLY_CORRECTED) {
                $query->whereRaw(CorrectionTotalsQuery::FULLY_CORRECTED);
            } else {
                $query->where('payment_status', $search->status->value);
                $query->whereRaw('NOT (' . CorrectionTotalsQuery::FULLY_CORRECTED . ')');
            }
        }
        if ($search->businessId !== null) {
            $query->where('business_id', $search->businessId->value);
        }
        if ($search->contactId !== null) {
            $query->where('contact_id', $search->contactId->value);
        }

        $sortable = in_array(
            $search->sort,
            [
                'created_at',
                'number',
                'customer_name',
                'total',
                'payment_method_id',
                'payment_status',
                'due_date',
            ],
            true,
        );
        if ($sortable) {
            $sort = $search->sort;
        } else {
            $sort = 'created_at';
        }
        $direction = $search->ascending ? 'asc' : 'desc';
        if ($sort === 'due_date') {
            $query->orderByRaw('DATE_ADD(issue_date, INTERVAL due_in DAY) ' . $direction);
        } else {
            $query->orderBy($sort, $direction);
        }
        $query->orderBy('id', $direction);
        $result = $query->paginate(
            $page->perPage(),
            ['*'],
            'page',
            $page->page(),
        );

        $invoices = $result->getCollection();
        $invoices = $invoices->map(
            EloquentInvoiceListMapper::toDTO(...),
        );

        return new PaginatedResult(
            $invoices->all(),
            $result->total(),
            $result->perPage(),
            $result->currentPage(),
        );
    }

    public function businessFilters(ReadScope $scope): array
    {
        $query = Business::query();
        $query->where('user_id', $scope->owner->value);
        $query->orderBy('name');
        $query->orderBy('id');
        $businesses = $query->get([
            'id',
            'name',
            'archived_at',
        ]);
        $businesses = $businesses->map(
            EloquentInvoiceListMapper::businessFilter(...),
        );

        return $businesses->all();
    }

    public function contactFilters(ReadScope $scope): array
    {
        $query = Contact::query();
        $query->where('user_id', $scope->owner->value);
        $query->orderBy('name');
        $query->orderBy('id');
        $contacts = $query->get([
            'id',
            'name',
            'archived_at',
        ]);
        $contacts = $contacts->map(
            EloquentInvoiceListMapper::contactFilter(...),
        );

        return $contacts->all();
    }
}
