<?php

declare(strict_types=1);

namespace App\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveLineDTO;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\DTO\CurrentInvoiceLineDTO;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\Exceptions\CorrectedLineNotFoundException;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Shared\Money\ValueObjects\Money;

/**
 * An invoice's lines plus the difference lines of all its issued corrective documents (PRD issued documents, 4.3).
 * A difference line refers to an invoice line or to a line an earlier corrective document added; the quantity of
 * such a line never crosses zero, so a line is at most cancelled and an added discount at most taken back.
 */
final readonly class InvoiceCurrentState
{
    /**
     * @param  array<int, CurrentInvoiceLineDTO>  $lines  By line id, invoice lines first
     */
    private function __construct(
        private array $lines,
        public Money $total,
    ) {}

    /**
     * @param  list<CorrectiveDocumentDTO>  $corrections  Of this invoice; drafts do not count
     */
    public static function of(InvoiceDTO $invoice, array $corrections): self
    {
        $issued = [];
        foreach ($corrections as $correction) {
            if ($correction->issue !== null) {
                $issued[] = $correction;
            }
        }

        $lines = [];
        foreach ($invoice->items as $item) {
            $lines[$item->id->value] = new CurrentInvoiceLineDTO(
                $item,
                Quantity::fromString($item->quantity),
            );
        }
        $total = $invoice->totalAmount;
        $differences = [];
        // Added lines first: a later correction may refer to a line an earlier one added
        foreach ($issued as $correction) {
            $total = $total->add($correction->totalAmount);
            foreach ($correction->lines as $line) {
                $differences[] = $line;
                if ($line->correctedLineId === null) {
                    $lines[$line->line->id->value] = new CurrentInvoiceLineDTO(
                        $line->line,
                        Quantity::fromString($line->line->quantity),
                    );
                }
            }
        }
        $state = new self($lines, $total);

        // All at once: drafts are issued in any order, so the order of the documents is not the order of issuing
        return $state->applied($differences);
    }

    /** @return list<CurrentInvoiceLineDTO> */
    public function lines(): array
    {
        return array_values($this->lines);
    }

    /** Every line is cancelled: the corrections took back the whole invoice. */
    public function isCancelled(): bool
    {
        foreach ($this->lines as $line) {
            if (!$line->isCancelled()) {
                return false;
            }
        }

        return $this->lines !== [];
    }

    /**
     * The state has exactly these quantities, as quantitiesAfter() gave them: no correction was issued since.
     *
     * @param  array<int, string>  $quantities  The quantity by line id
     */
    public function hasQuantities(array $quantities): bool
    {
        $current = $this->quantitiesAfter([]);
        ksort($current);
        ksort($quantities);

        return $current === $quantities;
    }

    /**
     * The quantity of each line after the difference lines of a draft, by line id. Unlike applied(), it allows a
     * quantity below zero, which a correction issued since the draft was saved can cause: the draft still opens as
     * saved and saving it reports the line.
     *
     * @param  list<CorrectiveLineDTO>  $differences
     * @return array<int, string>
     */
    public function quantitiesAfter(array $differences): array
    {
        $quantities = [];
        foreach ($this->lines as $lineId => $line) {
            $quantities[$lineId] = $line->quantity;
        }
        foreach ($differences as $difference) {
            $lineId = $difference->correctedLineId?->value;
            if ($lineId !== null && isset($quantities[$lineId])) {
                $quantities[$lineId] = $quantities[$lineId]->add(
                    Quantity::fromString($difference->line->quantity),
                );
            }
        }
        $decimals = [];
        foreach ($quantities as $lineId => $quantity) {
            $decimals[$lineId] = $quantity->decimal();
        }

        return $decimals;
    }

    /**
     * The difference lines that bring the lines to the given quantities; an unchanged quantity needs none.
     *
     * @param  array<int, string>  $quantities  The new quantity by line id
     * @return list<CorrectiveLineWriteData>
     *
     * @throws CorrectedLineNotFoundException
     * @throws CorrectionBelowZeroException
     */
    public function differences(array $quantities): array
    {
        $differences = [];
        foreach ($quantities as $lineId => $quantity) {
            $current = $this->lines[$lineId] ?? throw new CorrectedLineNotFoundException(
                'Line ' . $lineId . ' is not in the current state of the invoice',
            );
            $difference = Quantity::fromString($quantity);
            $difference = $difference->subtract($current->quantity);
            if (!$difference->isZero()) {
                $differences[] = CorrectiveLineWriteData::changing($current->line, $difference);
            }
        }
        $this->applied($differences);

        return $differences;
    }

    /**
     * The state after the difference lines of one more corrective document, or of all issued ones. Only the
     * resulting quantities must not cross zero.
     *
     * @param  list<CorrectiveLineDTO|CorrectiveLineWriteData>  $differences
     *
     * @throws CorrectedLineNotFoundException
     * @throws CorrectionBelowZeroException
     */
    public function applied(array $differences): self
    {
        $lines = $this->lines;
        $changedIds = [];
        foreach ($differences as $difference) {
            if ($difference instanceof CorrectiveLineDTO) {
                $lineId = $difference->correctedLineId;
                $quantity = $difference->line->quantity;
            } else {
                $lineId = $difference->correctedLineId;
                $quantity = $difference->quantity;
            }
            if ($lineId === null) {
                continue;
            }
            $current = $lines[$lineId->value] ?? throw new CorrectedLineNotFoundException(
                'Line ' . $lineId->value . ' is not in the current state of the invoice',
            );
            $changed = $current->quantity->add(
                Quantity::fromString($quantity),
            );
            $lines[$lineId->value] = new CurrentInvoiceLineDTO($current->line, $changed);
            $changedIds[$lineId->value] = $lineId;
        }
        foreach ($changedIds as $lineId) {
            $line = $lines[$lineId->value];
            $original = Quantity::fromString($line->line->quantity);
            if ($original->isNegative() ? $line->quantity->thousandths > 0 : $line->quantity->isNegative()) {
                throw new CorrectionBelowZeroException($lineId);
            }
        }

        return new self($lines, $this->total);
    }
}
