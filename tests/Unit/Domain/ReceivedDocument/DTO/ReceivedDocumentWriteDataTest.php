<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ReceivedDocument\DTO;

use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReceivedDocumentWriteDataTest extends TestCase
{
    #[Test]
    public function refuses_a_negative_amount_or_tax(): void
    {
        foreach (
            [
                ['-1', '0'],
                ['1', '-0.21'],
            ] as [$amount, $tax]
        ) {
            try {
                $this->receivedDocument($amount, $tax);
                $this->fail('Accepted amount ' . $amount . ' with tax ' . $tax);
            } catch (NegativeAmountException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function receivedDocument(string $amount, string $tax): ReceivedDocumentWriteData
    {
        return new ReceivedDocumentWriteData(
            BusinessId::fromInt(1),
            null,
            null,
            new DocumentPartyDTO(
                'Supplier',
                null,
                null,
                null,
                null,
                null,
            ),
            null,
            new DateTimeImmutable('2026-01-15'),
            Money::fromString($amount, Currency::CZK),
            ReceivedDocumentCategoryId::fromInt(1),
            null,
            null,
            null,
            Money::fromString($tax, Currency::CZK),
            false,
            null,
        );
    }
}
