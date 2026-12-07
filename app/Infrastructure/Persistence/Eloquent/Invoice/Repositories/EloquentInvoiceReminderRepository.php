<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Repositories;

use App\Domain\Invoice\Contracts\InvoiceReminderReadRepositoryInterface;
use App\Domain\Invoice\DTO\ReminderInvoiceDTO;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentReminderInvoiceMapper;
use App\Infrastructure\Persistence\Eloquent\Invoice\Queries\CorrectionTotalsQuery;
use App\Models\IssuedDocument;

final class EloquentInvoiceReminderRepository implements InvoiceReminderReadRepositoryInterface
{
    public function findById(InvoiceId $id, AllOwnersScope $scope): ?ReminderInvoiceDTO
    {
        $query = IssuedDocument::query();
        $query->where('type', DocumentType::INVOICE->value);
        // A draft has no due date and is never sent to the customer
        $query->whereNotNull('issued_at');
        CorrectionTotalsQuery::join($query, $scope);
        $invoice = $query->find($id->value);

        return $invoice === null ? null : EloquentReminderInvoiceMapper::toDTO($invoice);
    }

    public function unpaidForReminders(AllOwnersScope $scope): iterable
    {
        $statuses = array_map(static fn (InvoiceStatus $status): string => $status->value, InvoiceStatus::unpaid());
        $query = IssuedDocument::query();
        $query->where('type', DocumentType::INVOICE->value);
        $query->whereNotNull('issued_at');
        $query->whereIn('payment_status', $statuses);
        CorrectionTotalsQuery::join($query, $scope);
        $invoices = $query->lazyById();

        foreach ($invoices as $invoice) {
            yield EloquentReminderInvoiceMapper::toDTO($invoice);
        }
    }
}
