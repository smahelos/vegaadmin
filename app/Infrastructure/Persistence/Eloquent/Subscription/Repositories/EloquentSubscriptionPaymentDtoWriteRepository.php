<?php

namespace App\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionPaymentMapper;

class EloquentSubscriptionPaymentDtoWriteRepository implements SubscriptionPaymentDtoWriteRepositoryInterface
{
    public function __construct(
        private readonly EloquentSubscriptionPaymentWriteRepository $paymentWriteRepository,
        private readonly EloquentSubscriptionPaymentMapper $mapper,
    ) {}

    public function create(SubscriptionPaymentWriteData $data): SubscriptionPaymentDTO
    {
        $attributes = $data->toModelAttributes();

        return $this->mapper->toDto(
            $this->paymentWriteRepository->create($attributes),
        );
    }

    public function updateById(int $paymentId, SubscriptionPaymentWriteData $data): SubscriptionPaymentDTO
    {
        $attributes = $data->toModelAttributes();
        $m = $this->paymentWriteRepository->updateById($paymentId, $attributes);

        return $m ? $this->mapper->toDto($m) : null;
    }
}
