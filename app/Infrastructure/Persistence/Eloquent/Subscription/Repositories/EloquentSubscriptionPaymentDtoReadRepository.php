<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoReadRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionPaymentMapper;

class EloquentSubscriptionPaymentDtoReadRepository implements SubscriptionPaymentDtoReadRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionPaymentReadRepository $paymentReadRepository,
        private readonly EloquentSubscriptionPaymentMapper $mapper,
    ) {}

    public function findByGatewayPaymentIdForUpdate(string $gateway, ?string $gatewayPaymentId): ?SubscriptionPaymentDTO
    {
        if (!$gatewayPaymentId) {
            return null;
        }
        $payment = $this->paymentReadRepository->findByGatewayPaymentIdForUpdate($gateway, $gatewayPaymentId);

        return $payment ? $this->mapper->toDto($payment) : null;
    }

    public function findPendingBySubscription(int $subscriptionId): array
    {
        $payment = $this->paymentReadRepository->findPendingBySubscription($subscriptionId);

        return array_map(
            fn ($p) => $this->mapper->toDto($p),
            $payment,
        );
    }
}
