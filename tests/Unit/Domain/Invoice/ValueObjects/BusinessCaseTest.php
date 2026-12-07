<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\ValueObjects\BusinessCase;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BusinessCaseTest extends TestCase
{
    #[Test]
    public function the_amount_owed_adds_the_corrections_to_the_invoice(): void
    {
        $case = new BusinessCase(
            Money::fromString('1210.00', Currency::CZK),
            Money::fromString('-605.00', Currency::CZK),
            2,
        );
        $amountOwed = $case->amountOwed();

        $this->assertSame('605', $amountOwed->amount);
        $this->assertFalse($case->isFullyCorrected());
    }

    #[Test]
    public function an_invoice_corrected_to_zero_is_fully_corrected(): void
    {
        $case = new BusinessCase(
            Money::fromString('100.00', Currency::CZK),
            Money::fromString('-100.00', Currency::CZK),
            1,
        );

        $this->assertTrue($case->isFullyCorrected());
    }

    #[Test]
    public function an_invoice_of_zero_without_a_correction_is_not_fully_corrected(): void
    {
        $case = new BusinessCase(
            Money::fromString('0.00', Currency::CZK),
            Money::fromString('0', Currency::CZK),
            0,
        );

        $this->assertFalse($case->isFullyCorrected());
    }

    #[Test]
    public function a_rounding_remainder_stays_owed(): void
    {
        // Three units at 0.01 CZK with 21 % VAT are 0.04 CZK; three one-unit returns credit 0.01 CZK each
        $case = new BusinessCase(
            Money::fromString('0.04', Currency::CZK),
            Money::fromString('-0.03', Currency::CZK),
            3,
        );
        $amountOwed = $case->amountOwed();

        $this->assertSame('0.01', $amountOwed->amount);
        $this->assertFalse($case->isFullyCorrected());
    }
}
