<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;

final class CreateSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionWriteRepositoryInterface $subscriptionWriter,
    ) {}

    public function handle(CreateSubscription $command, WriteScope $scope): SubscriptionDTO
    {
        return $this->subscriptionWriter->create($scope, $command->data);
    }
}
