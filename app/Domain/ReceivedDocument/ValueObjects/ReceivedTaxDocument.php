<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchVatSummaryException;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * What a received invoice and a receipt share (D-051, points 5, 7 and 8): the supplier's number, the dates, both VAT
 * payer flags and either the VAT summary as the document states it or only a total. It has VAT when both flags are
 * set; the VAT summary is the source of truth and the total is its sum.
 */
final readonly class ReceivedTaxDocument
{
    /**
     * @param  list<VatLine>  $vatLines  one per rate, empty without VAT
     * @param  list<ReceivedDocumentLine>  $lines
     */
    private function __construct(
        public string $number,
        public DateTimeImmutable $issueDate,
        public DateTimeImmutable $taxPointDate,
        public bool $customerVatPayer,
        public bool $supplierVatPayer,
        public ?DateTimeImmutable $receivedDate,
        public array $vatLines,
        public Money $total,
        public array $lines,
    ) {
        if (trim($number) === '') {
            throw new InvalidArgumentException('A tax document has the supplier\'s document number');
        }
    }

    /**
     * @param  list<VatLine>  $vatLines
     * @param  list<ReceivedDocumentLine>  $lines
     *
     * @throws LinesDoNotMatchVatSummaryException when a line has no rate of the summary or the bases differ
     * @throws NegativeAmountException
     * @throws InvalidArgumentException when there is no VAT line or line, a rate repeats, a currency differs or a VAT has
     *                                  more than two decimal places
     */
    public static function withVat(
        string $number,
        DateTimeImmutable $issueDate,
        DateTimeImmutable $taxPointDate,
        DateTimeImmutable $receivedDate,
        array $vatLines,
        array $lines,
    ): self {
        if ($vatLines === [] || $lines === []) {
            throw new InvalidArgumentException(
                'A document with VAT has a VAT summary and at least one line',
            );
        }
        $first = $vatLines[0];
        $total = Money::fromString('0', $first->base->currency);
        $bases = [];
        foreach ($vatLines as $vatLine) {
            foreach ([$vatLine->base, $vatLine->vat] as $amount) {
                if ($amount->isNegative()) {
                    throw new NegativeAmountException($amount);
                }
            }
            // The base equals the sum of its lines, which the lines check; the VAT is only stated here
            ReceivedDocumentLine::assertStorable($vatLine->vat);
            $rate = VatLine::normalizedRate($vatLine->rate);
            if (isset($bases[$rate])) {
                throw new InvalidArgumentException('The VAT summary has rate ' . $rate . ' twice');
            }
            $total = $total->add($vatLine->total());
            $bases[$rate] = $vatLine->base;
        }

        $sums = [];
        foreach ($lines as $line) {
            if ($line->rate === null || !isset($bases[$line->rate])) {
                throw new LinesDoNotMatchVatSummaryException($line->rate ?? '');
            }
            $sum = $sums[$line->rate] ?? Money::fromString('0', $total->currency);
            $sums[$line->rate] = $sum->add($line->amount);
        }
        foreach ($bases as $rate => $base) {
            $rate = (string) $rate;
            $sum = $sums[$rate] ?? null;
            if ($sum === null || !$sum->equals($base)) {
                throw new LinesDoNotMatchVatSummaryException($rate);
            }
        }

        return new self(
            $number,
            $issueDate,
            $taxPointDate,
            true,
            true,
            $receivedDate,
            $vatLines,
            $total,
            $lines,
        );
    }

    /**
     * @param  list<ReceivedDocumentLine>  $lines
     *
     * @throws LinesDoNotMatchTotalException
     * @throws NegativeAmountException
     * @throws InvalidArgumentException when both flags are set, there is no line or a line has a rate
     */
    public static function withoutVat(
        string $number,
        DateTimeImmutable $issueDate,
        DateTimeImmutable $taxPointDate,
        bool $customerVatPayer,
        bool $supplierVatPayer,
        Money $total,
        array $lines,
    ): self {
        if ($customerVatPayer && $supplierVatPayer) {
            throw new InvalidArgumentException('A document between two VAT payers has a VAT summary');
        }
        if ($total->isNegative()) {
            throw new NegativeAmountException($total);
        }
        ReceivedDocumentLine::assertAddUpTo($lines, $total);

        return new self(
            $number,
            $issueDate,
            $taxPointDate,
            $customerVatPayer,
            $supplierVatPayer,
            null,
            [],
            $total,
            $lines,
        );
    }
}
