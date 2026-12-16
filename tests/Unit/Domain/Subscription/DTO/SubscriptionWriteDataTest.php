<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Subscription\DTO;

use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\Enums\SubscriptionStatus;
use App\Domain\Subscription\ValueObjects\SubscriptionPlanId;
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
