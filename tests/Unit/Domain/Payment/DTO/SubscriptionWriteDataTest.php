<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Payment\DTO;

use App\Domain\Payment\DTO\SubscriptionWriteData;
use App\Domain\Payment\Enums\SubscriptionStatus;
use App\Domain\Payment\ValueObjects\SubscriptionPlanId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubscriptionWriteDataTest extends TestCase
{
    #[Test]
    public function refuses_a_negative_amount(): void
    {
        $this->expectException(NegativeAmountException::class);
        new SubscriptionWriteData(
            SubscriptionPlanId::fromInt(1),
            SubscriptionStatus::ACTIVE,
            Money::fromString('-1', Currency::CZK),
        );
    }
}
