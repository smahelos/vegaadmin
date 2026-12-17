<?php

declare(strict_types=1);

namespace App\Domain\Subscription\Contracts;

use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;

interface SubscriptionPaymentReadRepositoryInterface
{
    public function findByGatewayPaymentIdForUpdate(string $gateway, ?string $gatewayPaymentId): ?SubscriptionPaymentDTO;

    /** @return array<int,SubscriptionPaymentDTO> */
    public function findPendingBySubscription(int $subscriptionId): array;
}
