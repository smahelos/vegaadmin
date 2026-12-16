<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\Exceptions\SubscriptionInUseException;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;

final class DeleteSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionWriteRepositoryInterface $subscriptionWriter,
    ) {}

    /**
     * @throws SubscriptionInUseException
     * @throws SubscriptionNotFoundException
     */
    public function handle(DeleteSubscription $command, WriteScope $scope): void
    {
        $this->subscriptionWriter->delete($command->id, $scope);
    }
}
