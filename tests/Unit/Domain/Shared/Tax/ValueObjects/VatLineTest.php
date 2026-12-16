<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared\Tax\ValueObjects;

use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class VatLineTest extends TestCase
{
    #[Test]
    public function a_receipt_total_is_split_into_base_and_vat_of_its_rate(): void
    {
        $line = VatLine::fromReceiptTotal(
            '21.00',
            $this->czk('121.00'),
        );

        $this->assertSame('21', $line->rate);
        $this->assertTrue(
            $line->base->equals(
                $this->czk('100.00'),
            ),
        );
        $this->assertTrue(
            $line->vat->equals(
                $this->czk('21.00'),
            ),
        );
    }

    #[Test]
    public function the_vat_of_a_receipt_is_rounded_once_half_up(): void
    {
        // 0.14 × 12 / 112 is exactly 0.015
        $line = VatLine::fromReceiptTotal(
            '12',
            $this->czk('0.14'),
        );

        $this->assertTrue(
            $line->vat->equals(
                $this->czk('0.02'),
            ),
        );
        $this->assertTrue(
            $line->base->equals(
                $this->czk('0.12'),
            ),
        );
    }

    #[Test]
    public function the_base_and_vat_of_a_receipt_add_up_to_its_total(): void
    {
        $total = $this->czk('999.99');

        $line = VatLine::fromReceiptTotal('10.5', $total);

        // 999.99 × 1050 / 11050 = 95.021…
        $this->assertTrue(
            $line->vat->equals(
                $this->czk('95.02'),
            ),
        );
        $lineTotal = $line->total();
        $this->assertTrue(
            $lineTotal->equals($total),
        );
    }

    #[Test]
    public function a_receipt_at_rate_zero_has_no_vat(): void
    {
        $line = VatLine::fromReceiptTotal(
            '0',
            $this->czk('50.00'),
        );

        $this->assertTrue($line->vat->isZero());
        $this->assertTrue(
            $line->base->equals(
                $this->czk('50.00'),
            ),
        );
    }

    #[Test]
    public function a_receipt_rate_with_more_than_two_decimal_places_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VatLine::fromReceiptTotal(
            '10.125',
            $this->czk('100.00'),
        );
    }

    private function czk(string $amount): Money
    {
        return Money::fromString($amount, Currency::CZK);
    }
}
