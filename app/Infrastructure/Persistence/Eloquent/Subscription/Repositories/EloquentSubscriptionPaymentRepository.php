<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionPaymentReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionPaymentMapper;
use App\Models\SubscriptionPayment;

final class EloquentSubscriptionPaymentRepository implements
    SubscriptionPaymentReadRepositoryInterface,
    SubscriptionPaymentWriteRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionPaymentMapper $mapper,
    ) {}

    public function findByGatewayPaymentIdForUpdate(string $gateway, ?string $gatewayPaymentId): ?SubscriptionPaymentDTO
    {
        if (!$gatewayPaymentId) {
            return null;
        }

        // Both columns, so the lock uses the (gateway, gateway_payment_id) index instead of locking the whole table
        $paymentQuery = SubscriptionPayment::where('gateway', $gateway);
        $paymentQuery->where('gateway_payment_id', $gatewayPaymentId);
        $paymentQuery->lockForUpdate();
        $payment = $paymentQuery->first();

        return $payment === null ? null : $this->mapper->toDto($payment);
    }

    public function findPendingBySubscription(int $subscriptionId): array
    {
        $paymentQuery = SubscriptionPayment::where('subscription_id', $subscriptionId);
        $paymentQuery->whereIn('status', ['pending', 'processing']);
        $payments = $paymentQuery->get();

        return array_map(
            fn (SubscriptionPayment $payment): SubscriptionPaymentDTO => $this->mapper->toDto($payment),
            $payments->all(),
        );
    }

    public function create(SubscriptionPaymentWriteData $data): SubscriptionPaymentDTO
    {
        $payment = SubscriptionPayment::create($data->toModelAttributes());

        return $this->mapper->toDto($payment);
    }

    public function updateById(int $paymentId, SubscriptionPaymentWriteData $data): SubscriptionPaymentDTO
    {
        $paymentQuery = SubscriptionPayment::query();
        $payment = $paymentQuery->findOrFail($paymentId);
        $attributes = $data->toModelAttributes();
        if ($attributes !== []) {
            $payment->fill($attributes);
            $payment->save();
        }

        return $this->mapper->toDto($payment);
    }
}
