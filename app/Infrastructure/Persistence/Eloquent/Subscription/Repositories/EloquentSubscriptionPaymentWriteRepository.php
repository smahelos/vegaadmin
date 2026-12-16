<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Models\SubscriptionPayment;

class EloquentSubscriptionPaymentWriteRepository
{
    public function create(array $attributes): SubscriptionPayment
    {
        return SubscriptionPayment::create($attributes);
    }

    public function updateById(int $id, array $data): ?SubscriptionPayment
    {
        $query = SubscriptionPayment::query();
        $model = $query->find($id);
        if (!$model) {
            return null;
        }
        if (!empty($data)) {
            $model->fill($data);
            $model->save();
        }

        return $model;
    }
}
