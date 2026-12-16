<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionPlanReadRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionPlanDTO;
use App\Domain\Subscription\ValueObjects\SubscriptionPlanId;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionMapper;
use App\Models\SubscriptionPlan;

final class EloquentSubscriptionPlanReadRepository implements SubscriptionPlanReadRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionMapper $mapper,
    ) {}

    public function findById(SubscriptionPlanId $id): ?SubscriptionPlanDTO
    {
        $plan = SubscriptionPlan::find($id->value);

        return $plan === null ? null : $this->mapper->toPlanDto($plan);
    }
}
