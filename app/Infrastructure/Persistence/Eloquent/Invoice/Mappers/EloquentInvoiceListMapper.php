<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Mappers;

use App\Domain\Invoice\DTO\InvoiceListDTO;
use App\Domain\Invoice\DTO\InvoicePartyFilterDTO;
use App\Domain\Invoice\ValueObjects\InvoiceDueDate;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;

final class EloquentInvoiceListMapper
{
    /** An invoice read with `CorrectionTotalsQuery::join()` */
    public static function toDTO(IssuedDocument $invoice): InvoiceListDTO
    {
        if ($invoice->issue_date === null || $invoice->due_in === null) {
            $dueDate = null;
        } else {
            $dueDate = InvoiceDueDate::fromIssueDateAndDays($invoice->issue_date->toDateTimeImmutable(), $invoice->due_in);
        }
        $businessCase = null;
        if ($invoice->issued_at !== null) {
            $businessCase = EloquentBusinessCaseMapper::toBusinessCase($invoice);
        }

        return new InvoiceListDTO(
            id: InvoiceId::fromInt($invoice->id),
            contactId: $invoice->contact_id === null ? null : ContactId::fromInt($invoice->contact_id),
            number: $invoice->number,
            customerName: $invoice->customer_name,
            amount: Money::fromString(
                (string) $invoice->total,
                Currency::from($invoice->currency),
            ),
            dueDate: $dueDate,
            status: $invoice->issued_at === null ? null : $invoice->payment_status,
            paymentMethod: PaymentMethodCode::tryFrom($invoice->paymentMethod?->slug ?? ''),
            businessCase: $businessCase,
        );
    }

    public static function businessFilter(Business $business): InvoicePartyFilterDTO
    {
        return new InvoicePartyFilterDTO(
            BusinessId::fromInt($business->id),
            $business->name,
            $business->archived_at !== null,
        );
    }

    public static function contactFilter(Contact $contact): InvoicePartyFilterDTO
    {
        return new InvoicePartyFilterDTO(
            ContactId::fromInt($contact->id),
            $contact->name,
            $contact->archived_at !== null,
        );
    }
}
