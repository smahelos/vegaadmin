<?php

declare(strict_types=1);

namespace App\Application\Subscription\Queries;

use App\Domain\Subscription\Contracts\SubscriptionDtoReadRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class FindActiveSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionDtoReadRepositoryInterface $subscriptions,
    ) {}

    public function handle(FindActiveSubscription $query, ReadScope $scope): ?SubscriptionDTO
    {
        return $this->subscriptions->findActive($scope);
    }
}
