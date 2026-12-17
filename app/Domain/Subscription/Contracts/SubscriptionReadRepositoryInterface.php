<?php

declare(strict_types=1);

namespace App\Domain\Subscription\Contracts;

use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Subscription\DTO\SubscriptionDTO;

/**
 * Read-only operations for Subscription aggregate.
 */
interface SubscriptionReadRepositoryInterface
{
    public function findById(int $id): ?SubscriptionDTO;

    /** The owner's active subscription with its plan. */
    public function findActive(ReadScope $scope): ?SubscriptionDTO;
}
