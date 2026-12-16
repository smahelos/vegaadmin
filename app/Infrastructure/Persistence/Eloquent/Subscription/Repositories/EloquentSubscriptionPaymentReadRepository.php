<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Models\SubscriptionPayment;

class EloquentSubscriptionPaymentReadRepository
{
    public function findByGatewayPaymentIdForUpdate(string $gateway, ?string $gatewayPaymentId): ?SubscriptionPayment
    {
        if (!$gatewayPaymentId) {
            return null;
        }

        // Both columns, so the lock uses the (gateway, gateway_payment_id) index instead of locking the whole table
        $query = SubscriptionPayment::where('gateway', $gateway);
        $query->where('gateway_payment_id', $gatewayPaymentId);
        $query->lockForUpdate();

        return $query->first();
    }

    public function findPendingBySubscription(int $subscriptionId): array
    {
        $query = SubscriptionPayment::where('subscription_id', $subscriptionId);
        $query->whereIn('status', ['pending', 'processing']);
        $payments = $query->get();

        return $payments->all();
    }
}
