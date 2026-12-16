<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Models\Subscription;
use DateTimeImmutable;

class EloquentSubscriptionWriteRepository
{
    public function activateById(
        int $subscriptionId,
        DateTimeImmutable $starts,
        DateTimeImmutable $ends,
    ): bool {
        $subscription = Subscription::find($subscriptionId);
        if (!$subscription) {
            return false;
        }

        return $subscription->update(
            [
                'status' => 'active',
                'starts_at' => $starts,
                'ends_at' => $ends,
            ],
        );
    }
}
