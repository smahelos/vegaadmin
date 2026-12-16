<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\Enums\SubscriptionStatus;
use App\Domain\Subscription\Exceptions\SubscriptionInUseException;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;
use App\Domain\Subscription\ValueObjects\SubscriptionId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionMapper;
use App\Models\Subscription;
use DateTimeImmutable;

final class EloquentSubscriptionRepository implements SubscriptionReadRepositoryInterface, SubscriptionWriteRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionMapper $mapper,
    ) {}

    public function findById(int $id): ?SubscriptionDTO
    {
        // The activation after a paid notification reads the plan's billing period.
        $subscriptionQuery = Subscription::with('subscriptionPlan');
        $subscription = $subscriptionQuery->find($id);

        return $subscription === null ? null : $this->mapper->toDto($subscription);
    }

    public function findActive(ReadScope $scope): ?SubscriptionDTO
    {
        $subscriptionQuery = Subscription::with('subscriptionPlan');
        $subscriptionQuery->where('user_id', $scope->owner->value);
        $subscriptionQuery->where('status', SubscriptionStatus::ACTIVE->value);
        $subscription = $subscriptionQuery->first();

        return $subscription === null ? null : $this->mapper->toDto($subscription);
    }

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
                'status' => SubscriptionStatus::ACTIVE->value,
                'starts_at' => $starts,
                'ends_at' => $ends,
            ],
        );
    }

    public function create(WriteScope $scope, SubscriptionWriteData $data): SubscriptionDTO
    {
        $subscription = new Subscription;
        $subscription->user_id = $scope->owner->value;
        $subscription->fill(
            $this->mapper->toAttributes($data),
        );
        $subscription->save();

        return $this->mapper->toDto($subscription);
    }

    public function update(
        SubscriptionId $id,
        WriteScope $scope,
        SubscriptionWriteData $data,
    ): SubscriptionDTO {
        $subscription = $this->owned($id, $scope);
        $subscription->fill(
            $this->mapper->toAttributes($data),
        );
        $subscription->save();

        return $this->mapper->toDto($subscription);
    }

    public function cancel(SubscriptionId $id, WriteScope $scope): void
    {
        $subscription = $this->owned($id, $scope);
        $subscription->status = SubscriptionStatus::CANCELLED->value;
        $subscription->save();
    }

    public function delete(SubscriptionId $id, WriteScope $scope): void
    {
        $subscription = $this->owned($id, $scope);
        $payments = $subscription->payments();
        if ($payments->exists()) {
            throw new SubscriptionInUseException($id->value);
        }

        $subscription->delete();
    }

    private function owned(SubscriptionId $id, WriteScope $scope): Subscription
    {
        $subscriptionQuery = Subscription::query();
        $subscriptionQuery->where('user_id', $scope->owner->value);

        return $subscriptionQuery->find($id->value)
            ?? throw new SubscriptionNotFoundException($id->value);
    }
}
