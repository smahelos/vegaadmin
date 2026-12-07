<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Mappers;

use App\Domain\Invoice\DTO\ReminderInvoiceDTO;
use App\Domain\Invoice\ValueObjects\InvoiceDueDate;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\IssuedDocument;

final class EloquentReminderInvoiceMapper
{
    /** An invoice read with `CorrectionTotalsQuery::join()` */
    public static function toDTO(IssuedDocument $invoice): ReminderInvoiceDTO
    {
        $parties = EloquentDocumentPartiesMapper::toDocumentParties($invoice);

        return new ReminderInvoiceDTO(
            InvoiceId::fromInt($invoice->id),
            EloquentBusinessCaseMapper::toBusinessCase($invoice),
            $invoice->number,
            InvoiceDueDate::fromIssueDateAndDays($invoice->issue_date->toDateTimeImmutable(), $invoice->due_in),
            $parties->supplier,
            $parties->customer,
        );
    }
}
