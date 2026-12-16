<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;

final class CancelSubscriptionHandler
{
    public function __construct(
        private readonly SubscriptionWriteRepositoryInterface $subscriptionWriter,
        private readonly SubscriptionPaymentServiceInterface $payments,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    /**
     * @throws SubscriptionNotFoundException
     */
    public function handle(CancelSubscription $command, WriteScope $scope): void
    {
        $this->transactions->transaction(
            fn () => $this->subscriptionWriter->cancel($command->id, $scope),
        );
        $this->payments->cancelSubscriptionPayment($command->id->value);
    }
}
