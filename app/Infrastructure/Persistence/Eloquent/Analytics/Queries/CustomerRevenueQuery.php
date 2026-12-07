<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Analytics\Queries;

use App\Models\IssuedDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class CustomerRevenueQuery
{
    /**
     * The name of a linked customer comes from the contact, including archived contacts. A one-off
     * customer's registration identity wins over its display name; unnamed identities group by name.
     *
     * @param  Builder<IssuedDocument>  $invoices  built on RevenueQuery::issued()
     * @return Builder<IssuedDocument>
     */
    public static function group(Builder $invoices): Builder
    {
        $identity = "CASE WHEN issued_documents.contact_id IS NOT NULL THEN NULL WHEN NULLIF(issued_documents.customer_company_number, '') IS NOT NULL THEN issued_documents.customer_company_number ELSE issued_documents.customer_name END";
        $country = "CASE WHEN issued_documents.contact_id IS NULL AND NULLIF(issued_documents.customer_company_number, '') IS NOT NULL THEN issued_documents.customer_registration_country ELSE NULL END";
        $kind = "CASE WHEN issued_documents.contact_id IS NOT NULL THEN 'contact' WHEN NULLIF(issued_documents.customer_company_number, '') IS NOT NULL THEN 'registration' ELSE 'name' END";

        $invoices->leftJoin(
            'contacts',
            function (JoinClause $join): void {
                $join->on(
                    'contacts.id',
                    '=',
                    'issued_documents.contact_id',
                );
                $join->on(
                    'contacts.user_id',
                    '=',
                    'issued_documents.user_id',
                );
            },
        );
        $invoices->select('issued_documents.contact_id');
        $invoices->selectRaw(
            'COALESCE(MAX(contacts.name), MIN(issued_documents.customer_name)) as customer_name',
        );
        $invoices->selectRaw('SUM(' . RevenueQuery::BASE . ') as total');
        $invoices->groupBy('issued_documents.contact_id');
        $invoices->groupByRaw($kind);
        $invoices->groupByRaw($identity);
        $invoices->groupByRaw($country);

        return $invoices;
    }
}
