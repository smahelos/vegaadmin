<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Payment\DTO;

use App\Domain\Payment\DTO\QrPaymentDTO;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QrPaymentDTOTest extends TestCase
{
    #[Test]
    public function refuses_a_negative_amount(): void
    {
        $this->expectException(NegativeAmountException::class);
        new QrPaymentDTO(
            null,
            Money::fromString('-0.01', Currency::CZK),
            null,
        );
    }
}
