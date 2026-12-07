<?php

declare(strict_types=1);

namespace App\Application\Invoice\Presenters;

use App\Domain\Invoice\DTO\InvoiceListDTO;
use App\Domain\Shared\Money\Contracts\MoneyFormatterInterface;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Domain\Shared\Time\Contracts\DateFormatterInterface;

final class InvoiceListPresenter
{
    public function __construct(
        private readonly MoneyFormatterInterface $money,
        private readonly DateFormatterInterface $dates,
        private readonly ClockInterface $clock,
        private readonly InvoiceStatusPresenter $statuses,
    ) {}

    /** Tailwind colour name of the status; a fully corrected invoice has nothing left to pay */
    public function statusColor(InvoiceListDTO $invoice): string
    {
        if ($invoice->businessCase?->isFullyCorrected() === true) {
            return 'gray';
        }

        return $this->statuses->color($invoice->status);
    }

    public function amount(InvoiceListDTO $invoice, string $locale): string
    {
        return $this->money->formatWithCode($invoice->amount, $locale);
    }

    public function dueDate(InvoiceListDTO $invoice, string $locale): string
    {
        return $invoice->dueDate === null ? '—' : $this->dates->formatDate($invoice->dueDate->date(), $locale);
    }

    /** As the reminders: unpaid, past its due date and with an amount owed */
    public function isOverdue(InvoiceListDTO $invoice): bool
    {
        $businessCase = $invoice->businessCase;
        if ($businessCase === null || $invoice->dueDate === null || $invoice->status?->isUnpaid() !== true) {
            return false;
        }
        $amountOwed = $businessCase->amountOwed();

        return $amountOwed->isPositive() && $invoice->dueDate->daysUntil($this->clock->today()) < 0;
    }
}
