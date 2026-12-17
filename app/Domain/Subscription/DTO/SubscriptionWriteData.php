<?php

declare(strict_types=1);

namespace App\Domain\Subscription\DTO;

use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Subscription\Enums\SubscriptionStatus;
use App\Domain\Subscription\ValueObjects\SubscriptionPlanId;
use DateTimeImmutable;

final readonly class SubscriptionWriteData
{
    public function __construct(
        public SubscriptionPlanId $planId,
        public SubscriptionStatus $status,
        public Money $amount,
        public ?DateTimeImmutable $starts = null,
        public ?DateTimeImmutable $ends = null,
        public ?DateTimeImmutable $trialEnds = null,
        public ?DateTimeImmutable $nextBilling = null,
        public ?string $metadata = null,
    ) {
        if ($amount->isNegative()) {
            throw new NegativeAmountException($amount);
        }
    }
}
