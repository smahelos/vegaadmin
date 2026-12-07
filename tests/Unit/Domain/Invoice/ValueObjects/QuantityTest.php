<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\ValueObjects\Quantity;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function decimals(): iterable
    {
        yield 'integer' => ['2', '2.000'];
        yield 'stored with three decimals' => ['1.500', '1.500'];
        yield 'negative fraction' => ['-0.25', '-0.250'];
        yield 'trailing zeros beyond three decimals' => ['3.12500', '3.125'];
        yield 'zero' => ['0', '0.000'];
    }

    #[Test]
    #[DataProvider('decimals')]
    public function reads_and_writes_a_decimal_with_three_places(string $value, string $decimal): void
    {
        $quantity = Quantity::fromString($value);

        $this->assertSame($decimal, $quantity->decimal());
    }

    #[Test]
    public function adds_and_subtracts_exactly(): void
    {
        $quantity = Quantity::fromString('0.1');
        $quantity = $quantity->add(
            Quantity::fromString('0.2'),
        );
        $quantity = $quantity->subtract(
            Quantity::fromString('0.3'),
        );

        $this->assertTrue($quantity->isZero());
        $this->assertFalse($quantity->isNegative());
    }

    #[Test]
    public function refuses_more_than_three_decimals(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Quantity::fromString('1.0005');
    }

    #[Test]
    public function refuses_more_digits_than_the_column_stores(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Quantity::fromString('12345678');
    }
}
