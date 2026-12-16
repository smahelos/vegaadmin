<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\Enums\SubscriptionStatus;
use App\Domain\Subscription\Exceptions\SubscriptionInUseException;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;
use App\Domain\Subscription\ValueObjects\SubscriptionId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionMapper;
use App\Models\Subscription;
use DateTimeImmutable;

final class EloquentSubscriptionDtoWriteRepository implements SubscriptionDtoWriteRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionWriteRepository $subscriptionWriteRepository,
        private readonly EloquentSubscriptionMapper $mapper,
    ) {}

    public function activateById(
        int $subscriptionId,
        DateTimeImmutable $starts,
        DateTimeImmutable $ends,
    ): bool {
        return $this->subscriptionWriteRepository->activateById(
            $subscriptionId,
            $starts,
            $ends,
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
