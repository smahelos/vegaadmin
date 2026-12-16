<?php

declare(strict_types=1);

namespace App\Domain\Subscription\Contracts;

use App\Domain\Subscription\DTO\SubscriptionPlanDTO;
use App\Domain\Subscription\ValueObjects\SubscriptionPlanId;

interface SubscriptionPlanReadRepositoryInterface
{
    public function findById(SubscriptionPlanId $id): ?SubscriptionPlanDTO;
}
