<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\Exceptions\SubscriptionInUseException;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

final class DeleteSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionDtoWriteRepositoryInterface $subscriptionWriter,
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
