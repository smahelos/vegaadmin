<?php

declare(strict_types=1);

namespace App\Application\Invoice\Presenters;

use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Domain\Invoice\ValueObjects\BusinessCase;

final class InvoiceStatusPresenter
{
    /**
     * Tailwind colour name of the status, which views combine into classes (`bg-green-100`); null is a draft.
     * A fully corrected invoice has nothing left to pay.
     */
    public function color(?InvoiceStatus $status, ?BusinessCase $businessCase): string
    {
        if ($businessCase?->isFullyCorrected() === true) {
            return 'gray';
        }

        return match ($status) {
            null => 'gray',
            InvoiceStatus::PAID => 'green',
            InvoiceStatus::PENDING => 'yellow',
        };
    }

    /** Translation key of the status shown for an invoice: "Fully corrected" replaces the payment status; null is a draft */
    public function key(?InvoiceStatus $status, ?BusinessCase $businessCase): string
    {
        if ($businessCase?->isFullyCorrected() === true) {
            return 'invoices.statuses.fully_corrected';
        }
        if ($status === null) {
            return 'invoices.statuses.draft';
        }

        return 'invoices.statuses.' . $status->value;
    }
}
