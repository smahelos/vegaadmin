<?php

namespace App\Domain\Subscription\Contracts;

use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;

/**
 * Read-only operations for Payment aggregate.
 */
interface SubscriptionPaymentDtoReadRepositoryInterface
{
    public function findByGatewayPaymentIdForUpdate(string $gateway, ?string $gatewayPaymentId): ?SubscriptionPaymentDTO;

    /** @return array<int,SubscriptionPaymentDTO> */
    public function findPendingBySubscription(int $subscriptionId): array;
}
