<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Models\Subscription;

class EloquentSubscriptionReadRepository
{
    public function findById(int $id): ?Subscription
    {
        // The activation after a paid notification reads the plan's billing period.
        $subscriptionQuery = Subscription::with('subscriptionPlan');

        return $subscriptionQuery->find($id);
    }
}
