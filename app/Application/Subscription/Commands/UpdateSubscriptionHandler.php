<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

final class UpdateSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionDtoWriteRepositoryInterface $subscriptionWriter,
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
