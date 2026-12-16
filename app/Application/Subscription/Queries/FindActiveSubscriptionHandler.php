<?php

declare(strict_types=1);

namespace App\Application\Subscription\Queries;

use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Subscription\Contracts\SubscriptionReadRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;

final class FindActiveSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionReadRepositoryInterface $subscriptions,
    ) {}

    public function handle(FindActiveSubscription $query, ReadScope $scope): ?SubscriptionDTO
    {
        return $this->subscriptions->findActive($scope);
    }
}
