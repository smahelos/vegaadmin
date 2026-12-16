<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;

final class UpdateSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionWriteRepositoryInterface $subscriptionWriter,
    ) {}

    /**
     * @throws SubscriptionNotFoundException
     */
    public function handle(UpdateSubscription $command, WriteScope $scope): SubscriptionDTO
    {
        return $this->subscriptionWriter->update(
            $command->id,
            $scope,
            $command->data,
        );
    }
}
