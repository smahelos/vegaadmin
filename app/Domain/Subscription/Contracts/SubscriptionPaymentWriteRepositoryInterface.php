<?php

declare(strict_types=1);

namespace App\Domain\Subscription\Contracts;

use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;

interface SubscriptionPaymentWriteRepositoryInterface
{
    public function create(SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO;

    public function updateById(int $paymentId, SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO;
}
