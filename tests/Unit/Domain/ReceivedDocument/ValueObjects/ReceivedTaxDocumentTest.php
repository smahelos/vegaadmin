<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchVatSummaryException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReceivedTaxDocumentTest extends TestCase
{
    #[Test]
    public function with_vat_totals_the_bases_and_vats_of_every_rate(): void
    {
        $document = $this->withVat(
            [
                new VatLine(
                    '21',
                    $this->czk('1000.00'),
                    $this->czk('210.00'),
                ),
                new VatLine(
                    '12',
                    $this->czk('500.00'),
                    $this->czk('60.00'),
                ),
            ],
            [
                $this->line(
                    '21',
                    $this->czk('600.00'),
                ),
                $this->line(
                    '21',
                    $this->czk('400.00'),
                ),
                $this->line(
                    '12',
                    $this->czk('500.00'),
                ),
            ],
        );

        $this->assertSame('1770', $document->total->amount);
        $this->assertTrue($document->customerVatPayer);
        $this->assertTrue($document->supplierVatPayer);
    }

    #[Test]
    public function with_vat_refuses_lines_that_do_not_add_up_to_the_base_of_their_rate(): void
    {
        $this->expectException(LinesDoNotMatchVatSummaryException::class);

        $this->withVat(
            [new VatLine(
                '21',
                $this->czk('1000.00'),
                $this->czk('210.00'),
            )],
            [$this->line(
                '21',
                $this->czk('999.99'),
            )],
        );
    }

    #[Test]
    public function with_vat_refuses_a_line_whose_rate_the_summary_does_not_have(): void
    {
        $this->expectException(LinesDoNotMatchVatSummaryException::class);

        $this->withVat(
            [new VatLine(
                '21',
                $this->czk('100.00'),
                $this->czk('21.00'),
            )],
            [
                $this->line(
                    '21',
                    $this->czk('100.00'),
                ),
                $this->line(
                    '12',
                    $this->czk('50.00'),
                ),
            ],
        );
    }

    #[Test]
    public function with_vat_refuses_a_rate_twice_however_it_is_written(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withVat(
            [
                new VatLine(
                    '21',
                    $this->czk('100.00'),
                    $this->czk('21.00'),
                ),
                new VatLine(
                    '21.00',
                    $this->czk('100.00'),
                    $this->czk('21.00'),
                ),
            ],
            [$this->line(
                '21',
                $this->czk('200.00'),
            )],
        );
    }

    #[Test]
    public function a_line_refuses_an_amount_its_column_would_round(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->line(
            null,
            $this->czk('100.004'),
        );
    }

    #[Test]
    public function a_line_refuses_a_rate_its_column_would_round(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->line(
            '10.121',
            $this->czk('100.00'),
        );
    }

    #[Test]
    public function with_vat_refuses_a_vat_its_column_would_round(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withVat(
            [new VatLine(
                '21',
                $this->czk('100.00'),
                $this->czk('21.005'),
            )],
            [$this->line(
                '21',
                $this->czk('100.00'),
            )],
        );
    }

    #[Test]
    public function with_vat_refuses_a_line_in_another_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withVat(
            [new VatLine(
                '21',
                $this->czk('100.00'),
                $this->czk('21.00'),
            )],
            [$this->line(
                '21',
                Money::fromString('100.00', Currency::EUR),
            )],
        );
    }

    /** @return array<string, array{bool, bool}> */
    public static function flagsWithoutVat(): array
    {
        return [
            'neither is a payer' => [false, false],
            'only the customer is a payer' => [true, false],
            'only the supplier is a payer' => [false, true],
        ];
    }

    #[Test]
    #[DataProvider('flagsWithoutVat')]
    public function without_vat_keeps_the_flags_and_the_total_without_a_summary(bool $customer, bool $supplier): void
    {
        $total = $this->czk('250.00');

        $document = ReceivedTaxDocument::withoutVat(
            'UC-1',
            new DateTimeImmutable('2026-02-02'),
            new DateTimeImmutable('2026-02-02'),
            $customer,
            $supplier,
            $total,
            [$this->line(null, $total)],
        );

        $this->assertSame($customer, $document->customerVatPayer);
        $this->assertSame($supplier, $document->supplierVatPayer);
        $this->assertSame([], $document->vatLines);
        $this->assertNull($document->receivedDate);
        $this->assertTrue(
            $document->total->equals($total),
        );
    }

    #[Test]
    public function without_vat_refuses_two_vat_payers(): void
    {
        $total = $this->czk('250.00');

        $this->expectException(InvalidArgumentException::class);

        ReceivedTaxDocument::withoutVat(
            'UC-1',
            new DateTimeImmutable('2026-02-02'),
            new DateTimeImmutable('2026-02-02'),
            true,
            true,
            $total,
            [$this->line(null, $total)],
        );
    }

    #[Test]
    public function without_vat_refuses_lines_that_do_not_add_up_to_the_total(): void
    {
        $this->expectException(LinesDoNotMatchTotalException::class);

        ReceivedTaxDocument::withoutVat(
            'UC-1',
            new DateTimeImmutable('2026-02-02'),
            new DateTimeImmutable('2026-02-02'),
            false,
            false,
            $this->czk('250.00'),
            [$this->line(
                null,
                $this->czk('249.00'),
            )],
        );
    }

    /**
     * @param  list<VatLine>  $vatLines
     * @param  list<ReceivedDocumentLine>  $lines
     */
    private function withVat(array $vatLines, array $lines): ReceivedTaxDocument
    {
        return ReceivedTaxDocument::withVat(
            'FV-1',
            new DateTimeImmutable('2026-01-03'),
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-05'),
            $vatLines,
            $lines,
        );
    }

    private function line(?string $rate, Money $amount): ReceivedDocumentLine
    {
        return new ReceivedDocumentLine(
            'Office supplies',
            ReceivedDocumentCategoryId::fromInt(1),
            false,
            $rate,
            $amount,
        );
    }

    private function czk(string $amount): Money
    {
        return Money::fromString($amount, Currency::CZK);
    }
}
