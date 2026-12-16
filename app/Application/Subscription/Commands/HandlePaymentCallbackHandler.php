<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Application\Subscription\DTO\SubscriptionPaymentResultDTO;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;

final class HandlePaymentCallbackHandler
{
    public function __construct(
        private readonly SubscriptionPaymentServiceInterface $payments,
    ) {}

    public function handle(HandlePaymentCallback $command): SubscriptionPaymentResultDTO
    {
        $result = $this->payments->handlePaymentCallback(
            $command->gateway,
            ['id' => $command->paymentId],
        );

        return SubscriptionPaymentResultDTO::fromArray($result);
    }
}
