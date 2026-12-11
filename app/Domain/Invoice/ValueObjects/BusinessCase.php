<?php

declare(strict_types=1);

namespace App\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Shared\Money\ValueObjects\Money;

/**
 * An issued invoice together with its issued corrective documents (PRD issued documents, terms; D-050, point 18).
 */
final readonly class BusinessCase
{
    /**
     * @param  Money  $correctionsTotal  The sum of the totals of the issued corrective documents
     * @param  int  $corrections  How many corrective documents were issued
     */
    public function __construct(
        public Money $invoiceTotal,
        public Money $correctionsTotal,
        public int $corrections,
    ) {}

    /**
     * @param  list<CorrectiveDocumentDTO>  $corrections  Of the invoice; drafts do not count
     */
    public static function of(Money $invoiceTotal, array $corrections): self
    {
        $correctionsTotal = Money::fromString('0', $invoiceTotal->currency);
        $issued = 0;
        foreach ($corrections as $correction) {
            if ($correction->issue !== null) {
                $correctionsTotal = $correctionsTotal->add($correction->totalAmount);
                $issued++;
            }
        }

        return new self(
            $invoiceTotal,
            $correctionsTotal,
            $issued,
        );
    }

    /** The invoice total plus its corrections; recorded payments come with step 14 of TECH_DEBT */
    public function amountOwed(): Money
    {
        return $this->invoiceTotal->add($this->correctionsTotal);
    }

    /** An invoice of zero that was never corrected is not "fully corrected" */
    public function isFullyCorrected(): bool
    {
        $amountOwed = $this->amountOwed();

        return $this->corrections > 0 && $amountOwed->isZero();
    }
}
