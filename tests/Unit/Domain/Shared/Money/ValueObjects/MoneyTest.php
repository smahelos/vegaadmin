<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared\Money\ValueObjects;

use App\Domain\Shared\Money\Contracts\CurrencyExchangeServiceInterface;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[Test]
    public function can_create_from_string(): void
    {
        $m = Money::fromString('0010.5000', Currency::EUR);
        $this->assertSame('10.5', $m->amount);
        $this->assertSame(Currency::EUR, $m->currency);
    }

    #[Test]
    public function negative_amount_is_normalized_and_negative_zero_is_zero(): void
    {
        $negative = Money::fromString('-005.50', Currency::USD);
        $zero = Money::fromString('-0.00', Currency::USD);

        $this->assertSame('-5.5', $negative->amount);
        $this->assertTrue($negative->isNegative());
        $this->assertSame('0', $zero->amount);
        $this->assertFalse($zero->isNegative());
    }

    #[Test]
    public function only_an_amount_above_zero_is_positive(): void
    {
        $positive = Money::fromString('0.01', Currency::CZK);
        $zero = Money::fromString('0.00', Currency::CZK);
        $negative = Money::fromString('-3', Currency::CZK);

        $this->assertTrue($positive->isPositive());
        $this->assertFalse($zero->isPositive());
        $this->assertFalse($negative->isPositive());
    }

    #[Test]
    public function only_an_amount_without_a_nonzero_digit_is_zero(): void
    {
        $zero = Money::fromString('0.00', Currency::CZK);
        $sum = Money::fromString('-0.01', Currency::CZK);
        $sum = $sum->add(
            Money::fromString('0.01', Currency::CZK),
        );
        $negative = Money::fromString('-0.01', Currency::CZK);

        $this->assertTrue($zero->isZero());
        $this->assertTrue($sum->isZero());
        $this->assertFalse($negative->isZero());
    }

    #[Test]
    public function invalid_string_amount_format_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromString('10,50', Currency::USD);
    }

    #[Test]
    public function add_two_money_same_currency(): void
    {
        $a = Money::fromString('10.50', Currency::EUR);
        $b = Money::fromString('2.005', Currency::EUR);
        $sum = $a->add($b);
        $this->assertSame('12.505', $sum->amount);
    }

    #[Test]
    public function subtract_two_money_same_currency(): void
    {
        $a = Money::fromString('15.750', Currency::EUR);
        $b = Money::fromString('0.75', Currency::EUR);
        $diff = $a->subtract($b);
        $this->assertSame('15', $diff->amount);
    }

    #[Test]
    public function subtract_below_zero_gives_a_negative_amount(): void
    {
        $a = Money::fromString('1.00', Currency::USD);
        $b = Money::fromString('2.50', Currency::USD);
        $difference = $a->subtract($b);

        $this->assertSame('-1.5', $difference->amount);
    }

    #[Test]
    public function add_follows_the_signs(): void
    {
        foreach (
            [
                [
                    '-1.5',
                    '-2.25',
                    '-3.75',
                ],
                [
                    '-5',
                    '2.5',
                    '-2.5',
                ],
                [
                    '5',
                    '-2.5',
                    '2.5',
                ],
                [
                    '2.5',
                    '-2.5',
                    '0',
                ],
                [
                    '-2.5',
                    '5',
                    '2.5',
                ],
            ] as [$a, $b, $expected]
        ) {
            $first = Money::fromString($a, Currency::CZK);
            $second = Money::fromString($b, Currency::CZK);

            $this->assertSame(
                $expected,
                $first->add($second)->amount,
                $a . ' + ' . $b,
            );
        }
    }

    #[Test]
    public function rounding_of_a_negative_amount_mirrors_the_positive_one(): void
    {
        $negative = Money::fromString('-2.345', Currency::CZK);
        $positive = Money::fromString('2.345', Currency::CZK);

        $this->assertSame(
            '-2.35',
            $negative->divideRounding(1, 2)->amount,
        );
        $this->assertSame(
            '2.35',
            $positive->divideRounding(1, 2)->amount,
        );
        $this->assertSame(
            '-2.34',
            $negative->divideRounding(
                1,
                2,
                Money::ROUND_BANKERS,
            )->amount,
        );
        $this->assertSame(
            '-1.1725',
            $negative->divide(2, 3)->amount,
        );
        $almostZero = Money::fromString('-0.004', Currency::CZK);
        $this->assertSame(
            '0',
            $almostZero->divideRounding(1, 2)->amount,
        );
    }

    #[Test]
    public function currency_mismatch_throws_on_add(): void
    {
        $a = Money::fromString('5', Currency::USD);
        $b = Money::fromString('5', Currency::EUR);
        $this->expectException(InvalidArgumentException::class);
        $a->add($b);
    }

    #[Test]
    public function arithmetic_normalizes_trailing_zeros(): void
    {
        $a = Money::fromString('10.5000', Currency::CZK);
        $b = Money::fromString('0.5000', Currency::CZK);
        $sum = $a->add($b); // 11.0 -> normalized to 11
        $this->assertSame('11', $sum->amount);

        $diff = $sum->subtract(
            Money::fromString('0.50', Currency::CZK),
        ); // 10.5
        $this->assertSame('10.5', $diff->amount);
    }

    #[Test]
    public function equals_checks_currency_and_amount(): void
    {
        $a = Money::fromString('10.50', Currency::USD);
        $b = Money::fromString('10.5', Currency::USD);
        $c = Money::fromString('10.50', Currency::EUR);
        $this->assertTrue(
            $a->equals($b),
        );
        $this->assertFalse(
            $a->equals($c),
        );
    }

    #[Test]
    public function multiply_by_integer_factor(): void
    {
        $m = Money::fromString('2.05', Currency::EUR);
        $result = $m->multiply(3); // 6.15
        $this->assertSame('6.15', $result->amount);
    }

    #[Test]
    public function multiply_by_zero_returns_zero(): void
    {
        $m = Money::fromString('99.99', Currency::USD);
        $result = $m->multiply(0);
        $this->assertSame('0', $result->amount);
    }

    #[Test]
    public function multiply_by_a_negative_factor_flips_the_sign(): void
    {
        $m = Money::fromString('1.25', Currency::USD);
        $negative = Money::fromString('-1.25', Currency::USD);

        $this->assertSame(
            '-2.5',
            $m->multiply(-2)->amount,
        );
        $this->assertSame(
            '2.5',
            $negative->multiply(-2)->amount,
        );
    }

    #[Test]
    public function divide_by_positive_integer(): void
    {
        $m = Money::fromString('10', Currency::USD);
        $result = $m->divide(4, 4); // 2.5
        $this->assertSame('2.5', $result->amount);
    }

    #[Test]
    public function divide_with_fraction_extension(): void
    {
        $m = Money::fromString('1', Currency::USD);
        $result = $m->divide(3, 6); // 0.333333
        $this->assertSame('0.333333', $result->amount);
    }

    #[Test]
    public function divide_invalid_divisor_throws(): void
    {
        $m = Money::fromString('5', Currency::USD);
        $this->expectException(InvalidArgumentException::class);
        $m->divide(0);
    }

    #[Test]
    public function divide_invalid_scale_throws(): void
    {
        $m = Money::fromString('5', Currency::USD);
        $this->expectException(InvalidArgumentException::class);
        $m->divide(2, 10); // scale > 8
    }

    // Rounding strategy tests ------------------------------------------------

    #[Test]
    public function divide_rounding_half_up_simple(): void
    {
        $m = Money::fromString('1', Currency::USD);
        $r = $m->divideRounding(
            2,
            2,
            Money::ROUND_HALF_UP,
        ); // 0.50 -> normalized 0.5
        $this->assertSame('0.5', $r->amount);
    }

    #[Test]
    public function divide_rounding_half_up_tie_rounds_up(): void
    {
        $m = Money::fromString('1', Currency::USD); // 1 / 8 = 0.125 -> 0.13 HALF_UP
        $r = $m->divideRounding(
            8,
            2,
            Money::ROUND_HALF_UP,
        );
        $this->assertSame('0.13', $r->amount);
    }

    #[Test]
    public function divide_rounding_bankers_tie_even_stays(): void
    {
        $m = Money::fromString('1', Currency::USD); // 1 / 8 = 0.125 -> 0.12 BANKERS (2 is even)
        $r = $m->divideRounding(
            8,
            2,
            Money::ROUND_BANKERS,
        );
        $this->assertSame('0.12', $r->amount);
    }

    #[Test]
    public function divide_rounding_bankers_tie_odd_rounds_up(): void
    {
        $m = Money::fromString('135', Currency::USD); // 135 / 1000 = 0.135 -> 0.14 (3 odd)
        $r = $m->divideRounding(
            1000,
            2,
            Money::ROUND_BANKERS,
        );
        $this->assertSame('0.14', $r->amount);
    }

    #[Test]
    public function divide_rounding_scale_zero_half_up_vs_bankers_even(): void
    {
        $m = Money::fromString('5', Currency::USD); // 5 / 2 = 2.5
        $halfUp = $m->divideRounding(
            2,
            0,
            Money::ROUND_HALF_UP,
        ); // -> 3
        $bankers = $m->divideRounding(
            2,
            0,
            Money::ROUND_BANKERS,
        ); // 2 even -> 2
        $this->assertSame('3', $halfUp->amount);
        $this->assertSame('2', $bankers->amount);
    }

    #[Test]
    public function divide_rounding_scale_zero_bankers_odd_rounds_up(): void
    {
        $m = Money::fromString('15', Currency::USD); // 15 / 2 = 7.5 (7 odd)->8
        $bankers = $m->divideRounding(
            2,
            0,
            Money::ROUND_BANKERS,
        );
        $this->assertSame('8', $bankers->amount);
    }

    #[Test]
    public function divide_rounding_exact_half_with_leading_zeros(): void
    {
        $m = Money::fromString('1', Currency::USD); // 1 / 200 = 0.005 -> HALF_UP 0.01, BANKERS 0
        $halfUp = $m->divideRounding(
            200,
            2,
            Money::ROUND_HALF_UP,
        );
        $bankers = $m->divideRounding(
            200,
            2,
            Money::ROUND_BANKERS,
        );
        $this->assertSame('0.01', $halfUp->amount);
        $this->assertSame('0', $bankers->amount);
    }

    #[Test]
    public function multiply_by_decimal_quantity_keeps_the_cents(): void
    {
        $money = Money::fromString('249.30', Currency::CZK);
        $line = $money->multiplyBy('1.5');

        $this->assertSame('373.95', $line->amount);
        $this->assertSame(Currency::CZK, $line->currency);
    }

    #[Test]
    public function multiply_by_tax_share_rounds_half_up_to_cents(): void
    {
        // 0.25 * 0.21 = 0.0525 -> 0.05; 0.10 * 0.21 = 0.021 -> 0.02; 0.50 * 0.21 = 0.105 -> 0.11
        $money = Money::fromString('0.25', Currency::CZK);
        $money = $money->multiplyBy('0.21');
        $this->assertSame(
            '0.05',
            $money->amount,
        );
        $money = Money::fromString('0.10', Currency::CZK);
        $money = $money->multiplyBy('0.21');
        $this->assertSame(
            '0.02',
            $money->amount,
        );
        $money = Money::fromString('0.50', Currency::CZK);
        $money = $money->multiplyBy('0.21');
        $this->assertSame(
            '0.11',
            $money->amount,
        );
    }

    #[Test]
    public function multiply_by_zero_is_zero(): void
    {
        $money = Money::fromString('100', Currency::EUR);
        $money = $money->multiplyBy('0');
        $this->assertSame(
            '0',
            $money->amount,
        );
        $money = Money::fromString('0', Currency::EUR);
        $money = $money->multiplyBy('1.5');
        $this->assertSame(
            '0',
            $money->amount,
        );
    }

    #[Test]
    public function multiply_by_a_signed_decimal_factor_rounds_symmetrically(): void
    {
        $price = Money::fromString('10.01', Currency::CZK);
        $negativePrice = Money::fromString('-10.01', Currency::CZK);

        $this->assertSame(
            '-15.02',
            $price->multiplyBy('-1.5')->amount,
        );
        $this->assertSame(
            '15.02',
            $negativePrice->multiplyBy('-1.5')->amount,
        );
        $this->assertSame(
            '-2.1',
            $negativePrice->multiplyBy('0.21')->amount,
        );
    }

    #[Test]
    public function multiply_by_rejects_a_malformed_factor(): void
    {
        foreach (
            [
                '--1',
                '1,5',
                '',
                '1e3',
            ] as $factor
        ) {
            try {
                $money = Money::fromString('10', Currency::CZK);
                $money->multiplyBy($factor);
                $this->fail('Accepted factor ' . $factor);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function convert_same_currency_returns_self_amount(): void
    {
        $m = Money::fromString('10.50', Currency::EUR);
        $copy = $m->convertTo(
            Currency::EUR,
            $this->exchangeAt(null),
        );
        $this->assertTrue(
            $m->equals($copy),
        );
    }

    #[Test]
    public function convert_uses_exchange_rate_half_up(): void
    {
        $m = Money::fromString('10', Currency::EUR);
        $exchange = $this->exchangeAt(1.2345);
        $converted = $m->convertTo(
            Currency::USD,
            $exchange,
            2,
            Money::ROUND_HALF_UP,
        );
        $this->assertSame('12.35', $converted->amount); // 10 * 1.2345 = 12.345 -> 12.35
    }

    #[Test]
    public function convert_uses_exchange_rate_bankers(): void
    {
        $m = Money::fromString('10', Currency::EUR);
        $exchange = $this->exchangeAt(1.2355);
        $converted = $m->convertTo(
            Currency::USD,
            $exchange,
            2,
            Money::ROUND_BANKERS,
        );
        // 12.355 bankers -> 12.36 because previous kept digit is 5 (odd)
        $this->assertSame('12.36', $converted->amount);
    }

    #[Test]
    public function convert_invalid_rate_throws(): void
    {
        $m = Money::fromString('5', Currency::EUR);
        $exchange = $this->exchangeAt(null);
        $this->expectException(InvalidArgumentException::class);
        $m->convertTo(Currency::USD, $exchange);
    }

    #[Test]
    public function convert_scale_zero(): void
    {
        $m = Money::fromString('2', Currency::EUR);
        $exchange = $this->exchangeAt(1.75);
        $converted = $m->convertTo(
            Currency::USD,
            $exchange,
            0,
            Money::ROUND_HALF_UP,
        );
        $this->assertSame('4', $converted->amount);
    }

    #[Test]
    public function convert_zero_amount_with_rate_below_eight_decimals_returns_zero(): void
    {
        $m = Money::fromString('0', Currency::EUR);
        $exchange = $this->exchangeAt(0.000000001);
        $converted = $m->convertTo(Currency::USD, $exchange);
        $this->assertSame(
            '0',
            $converted->amount,
        );
    }

    #[Test]
    public function convert_amount_with_rate_below_eight_decimals_throws(): void
    {
        $m = Money::fromString('5', Currency::EUR);
        $exchange = $this->exchangeAt(0.000000001);
        $this->expectException(InvalidArgumentException::class);
        $m->convertTo(Currency::USD, $exchange);
    }

    private function exchangeAt(?float $rate): CurrencyExchangeServiceInterface
    {
        return new class($rate) implements CurrencyExchangeServiceInterface
        {
            public function __construct(private readonly ?float $rate) {}

            public function getExchangeRate(string $fromCurrency, string $toCurrency): ?float
            {
                return $this->rate;
            }

            public function getExchangeRates(string $baseCurrency = 'USD'): array
            {
                return [];
            }

            public function convert(
                float $amount,
                string $fromCurrency,
                string $toCurrency,
            ): ?float {
                return $this->rate === null ? null : $amount * $this->rate;
            }
        };
    }
}
