<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\ReceiptAboveLimitException;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReceiptTest extends TestCase
{
    #[Test]
    public function a_receipt_of_exactly_10_000_czk_is_accepted(): void
    {
        $receipt = new Receipt(
            $this->document(
                Money::fromString('10000.00', Currency::CZK),
            ),
        );

        $this->assertSame('10000', $receipt->document->total->amount);
    }

    #[Test]
    public function a_receipt_above_10_000_czk_is_refused(): void
    {
        $this->expectException(ReceiptAboveLimitException::class);

        new Receipt(
            $this->document(
                Money::fromString('10000.01', Currency::CZK),
            ),
        );
    }

    #[Test]
    public function the_limit_applies_to_czk_only(): void
    {
        $receipt = new Receipt(
            $this->document(
                Money::fromString('20000.00', Currency::EUR),
            ),
        );

        $this->assertSame(Currency::EUR, $receipt->document->total->currency);
    }

    private function document(Money $total): ReceivedTaxDocument
    {
        return ReceivedTaxDocument::withoutVat(
            'UC-1',
            new DateTimeImmutable('2026-02-02'),
            new DateTimeImmutable('2026-02-02'),
            false,
            false,
            $total,
            [
                new ReceivedDocumentLine(
                    'Fuel',
                    ReceivedDocumentCategoryId::fromInt(1),
                    false,
                    null,
                    $total,
                ),
            ],
        );
    }
}
