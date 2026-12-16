<?php

namespace App\Domain\Subscription\Contracts;

use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;

interface SubscriptionPaymentDtoWriteRepositoryInterface
{
    public function create(SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO;

    public function updateById(int $paymentId, SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO;
}
