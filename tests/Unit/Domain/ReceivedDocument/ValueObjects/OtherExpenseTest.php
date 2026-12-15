<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OtherExpenseTest extends TestCase
{
    #[Test]
    public function the_lines_add_up_to_the_total(): void
    {
        $expense = new OtherExpense(
            new DateTimeImmutable('2026-01-15'),
            $this->czk('150.00'),
            [
                $this->line(
                    null,
                    $this->czk('100.00'),
                ),
                $this->line(
                    null,
                    $this->czk('50.00'),
                ),
            ],
        );

        $this->assertCount(2, $expense->lines);
    }

    #[Test]
    public function lines_that_do_not_add_up_to_the_total_are_refused(): void
    {
        $this->expectException(LinesDoNotMatchTotalException::class);

        new OtherExpense(
            new DateTimeImmutable('2026-01-15'),
            $this->czk('150.00'),
            [$this->line(
                null,
                $this->czk('100.00'),
            )],
        );
    }

    #[Test]
    public function a_line_with_a_rate_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new OtherExpense(
            new DateTimeImmutable('2026-01-15'),
            $this->czk('100.00'),
            [$this->line(
                '21',
                $this->czk('100.00'),
            )],
        );
    }

    #[Test]
    public function a_negative_amount_is_refused(): void
    {
        $this->expectException(NegativeAmountException::class);

        $this->line(
            null,
            $this->czk('-1.00'),
        );
    }

    private function line(?string $rate, Money $amount): ReceivedDocumentLine
    {
        return new ReceivedDocumentLine(
            'Parking',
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
