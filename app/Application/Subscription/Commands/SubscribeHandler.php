<?php

declare(strict_types=1);

namespace App\Application\Subscription\Commands;

use App\Application\Subscription\DTO\SubscriptionPaymentResultDTO;
use App\Domain\Subscription\Contracts\SubscriptionDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\Contracts\SubscriptionPlanReadRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\Enums\SubscriptionStatus;
use App\Domain\Subscription\Exceptions\ActiveSubscriptionExistsException;
use App\Domain\Subscription\Exceptions\SubscriptionPlanNotFoundException;
use App\Domain\Subscription\ValueObjects\SubscriptionId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;

final class SubscribeHandler
{
    public function __construct(
        private readonly SubscriptionPlanReadRepositoryInterface $plans,
        private readonly SubscriptionDtoReadRepositoryInterface $subscriptions,
        private readonly SubscriptionDtoWriteRepositoryInterface $subscriptionWriter,
        private readonly SubscriptionPaymentServiceInterface $payments,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    /**
     * @throws ActiveSubscriptionExistsException
     * @throws SubscriptionPlanNotFoundException
     */
    public function handle(Subscribe $command, WriteScope $scope): SubscriptionPaymentResultDTO
    {
        $plan = $this->plans->findById($command->planId)
            ?? throw new SubscriptionPlanNotFoundException($command->planId->value);
        $subscription = $this->transactions->transaction(
            function () use ($command, $scope, $plan): SubscriptionDTO {
                if ($this->subscriptions->findActive($scope->read) !== null) {
                    throw new ActiveSubscriptionExistsException;
                }

                return $this->subscriptionWriter->create(
                    $scope,
                    new SubscriptionWriteData(
                        $command->planId,
                        SubscriptionStatus::PENDING,
                        $plan->amount,
                    ),
                );
            },
        );

        $payment = $this->payments->processSubscriptionPayment(
            $subscription->id,
            $command->gateway,
            [
                'return_url' => $command->returnUrl,
                'notify_url' => $command->notifyUrl,
                'lang' => $command->language,
            ],
        );
        $result = SubscriptionPaymentResultDTO::fromArray($payment);
        if (!$result->success) {
            // shortcut: a stored payment row blocks the delete (SubscriptionInUseException), TECH_DEBT step 19 "A refused subscription payment ends with a 500"
            $this->transactions->transaction(
                fn () => $this->subscriptionWriter->delete(
                    SubscriptionId::fromInt($subscription->id),
                    $scope,
                ),
            );
        }

        return $result;
    }
}
