<?php

namespace App\Domain\Subscription\Services;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\PaymentGatewayInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;
use App\Domain\Subscription\Exceptions\SubscriptionNotFoundException;
use App\Domain\Subscription\Exceptions\SubscriptionPlanMissingException;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\Shared\Log\Contracts\LogInterface;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Infrastructure\Gateways\Subscription\GoPayGateway;

/**
 * Service for handling subscription payments in Payment domain.
 *
 * Note: Domain method signatures use scalar IDs and arrays. Internally we still
 * operate on Eloquent models returned by repositories. Future iterations can
 * extract read repositories / data mappers to remove these model touches.
 */
class SubscriptionPaymentService implements SubscriptionPaymentServiceInterface
{
    /* @var GatewayRegistryInterface */
    private GatewayRegistryInterface $registry;

    /* @var TransactionBoundaryInterface */
    private TransactionBoundaryInterface $tx;

    /* @var SubscriptionPaymentDtoWriteRepositoryInterface */
    private SubscriptionPaymentDtoWriteRepositoryInterface $paymentsWrite;

    /* @var SubscriptionPaymentDtoReadRepositoryInterface */
    private SubscriptionPaymentDtoReadRepositoryInterface $paymentsRead;

    /* @var SubscriptionDtoWriteRepositoryInterface */
    private SubscriptionDtoWriteRepositoryInterface $subscriptionsWrite;

    /* @var SubscriptionDtoReadRepositoryInterface */
    private SubscriptionDtoReadRepositoryInterface $subscriptionsRead;

    /* @var LogInterface */
    private LogInterface $logger;

    public function __construct(
        GatewayRegistryInterface $registry,
        GoPayGateway $goPayGateway,
        TransactionBoundaryInterface $tx,
        SubscriptionPaymentDtoWriteRepositoryInterface $paymentsWrite,
        SubscriptionPaymentDtoReadRepositoryInterface $paymentsRead,
        SubscriptionDtoWriteRepositoryInterface $subscriptionsWrite,
        SubscriptionDtoReadRepositoryInterface $subscriptionsRead,
        LogInterface $logger,
        private readonly ClockInterface $clock,
    ) {
        // Inject registry (allows test stubs) and register built-in gateways here.
        $this->registry = $registry;
        $this->registry->register('gopay', $goPayGateway);
        $this->tx = $tx;
        $this->paymentsWrite = $paymentsWrite;
        $this->paymentsRead = $paymentsRead;
        $this->subscriptionsWrite = $subscriptionsWrite;
        $this->subscriptionsRead = $subscriptionsRead;
        $this->logger = $logger;
    }

    /**
     * Process subscription payment by subscription ID and provided payload.
     */
    public function processSubscriptionPayment(
        int $subscriptionId,
        string $gateway,
        array $paymentData,
    ): array {
        try {
            return $this->tx->transaction(
                function () use ($subscriptionId, $gateway, $paymentData) {
                    $gatewayInstance = $this->registry->get($gateway);
                    if (!$gatewayInstance) {
                        throw new \InvalidArgumentException("Unsupported gateway: {$gateway}");
                    }

                    // Load subscription
                    $subscription = $this->subscriptionsRead->findById($subscriptionId);
                    if (!$subscription) {
                        return [
                            'success' => false,
                            'error' => 'Subscription not found',
                        ];
                    }

                    // Create payment record
                    $payment = $this->paymentsWrite->create(
                        new SubscriptionPaymentWriteData(
                            subscription_id: $subscriptionId,
                            amount: $paymentData['amount'] ?? (float) ($subscription->amount ?? 0.0),
                            currency: $paymentData['currency'] ?? (string) ($subscription->currency ?? 'CZK'),
                            gateway: $gateway,
                            status: 'pending',
                            gateway_payment_id: null,
                        ),
                    );

                    // Create payment through gateway
                    $payload = array_merge(
                        $paymentData,
                        [
                            'order_id' => $payment->id,
                            'plan_name' => optional($subscription->subscriptionPlan)->name,
                        ],
                    );
                    $result = $gatewayInstance->createPayment($payload);

                    if ($result['success'] ?? false) {
                        $this->paymentsWrite->updateById(
                            $payment->id,
                            new SubscriptionPaymentWriteData(
                                gateway_payment_id: $result['payment_id'] ?? null,
                                status: $result['status'] ?? 'pending',
                            ),
                        );

                        $this->logger->log(
                            'info',
                            'Subscription payment initiated successfully',
                            [
                                'payment_id' => $payment->id,
                                'subscription_id' => $subscriptionId,
                                'gateway' => $gateway,
                                'amount' => $payment->amount,
                            ],
                        );

                        return [
                            'success' => true,
                            'payment_id' => $payment->id,
                            'gateway_payment_id' => $result['payment_id'] ?? null,
                            'subscription_id' => $subscriptionId,
                            'gateway' => $gateway,
                            'redirect_url' => $result['redirect_url'] ?? ($result['payment_url'] ?? null),
                            'status' => $result['status'] ?? 'pending',
                        ];
                    }

                    $this->logger->log(
                        'error',
                        'Subscription payment failed',
                        [
                            'payment_id' => $payment->id,
                            'subscription_id' => $subscriptionId,
                            'gateway' => $gateway,
                            'error' => $result['error'] ?? 'Unknown error',
                        ],
                    );

                    return [
                        'success' => false,
                        'error' => $result['error'] ?? 'Payment processing failed',
                    ];
                },
            );
        } catch (\Exception $e) {
            $this->logger->log(
                'error',
                'Subscription payment processing error',
                [
                    'subscription_id' => $subscriptionId,
                    'gateway' => $gateway,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ],
            );

            return [
                'success' => false,
                'error' => 'Payment processing error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Handle payment callback from gateway.
     */
    public function handlePaymentCallback(string $gateway, array $callbackData): array
    {
        try {
            $gatewayInstance = $this->registry->get($gateway);
            if (!$gatewayInstance) {
                throw new \InvalidArgumentException("Unsupported gateway: {$gateway}");
            }

            // Use the contract method implemented by gateways
            $result = $gatewayInstance->processPaymentReturn($callbackData);

            if (!($result['success'] ?? false)) {
                $this->logger->log(
                    'warning',
                    'Payment callback handling failed',
                    [
                        'gateway' => $gateway,
                        'error' => $result['error'] ?? 'Unknown error',
                        'callback_data' => $callbackData,
                    ],
                );

                return $result;
            }

            // Only the payment the gateway confirmed: an id from the callback request would let a caller apply the
            // state of one payment to another
            $gatewayPaymentId = $result['payment_id'] ?? null;
            $newStatus = $result['status'] ?? 'unknown';

            // One transaction over the locked payment: a repeated notification must not skip a failed activation, and
            // two identical notifications at once must not both find the payment unfinished
            $payment = $this->tx->transaction(
                function () use ($gateway, $gatewayPaymentId, $newStatus): ?SubscriptionPaymentDTO {
                    $payment = $this->paymentsRead->findByGatewayPaymentIdForUpdate(
                        $gateway,
                        (string) $gatewayPaymentId,
                    );
                    if (!$payment) {
                        return null;
                    }

                    $this->paymentsWrite->updateById(
                        $payment->id,
                        new SubscriptionPaymentWriteData(
                            status: $newStatus,
                            gateway_payment_id: $gatewayPaymentId ?: $payment->gateway_payment_id,
                        ),
                    );

                    if ($payment->subscription_id && $newStatus === 'completed' && $payment->status !== 'completed') {
                        $this->activateSubscriptionById((int) $payment->subscription_id);
                    } elseif ($payment->subscription_id && $newStatus === 'failed' && $payment->status !== 'failed') {
                        $this->handleFailedPaymentById((int) $payment->subscription_id);
                    }

                    return $payment;
                },
            );

            if (!$payment) {
                $this->logger->log(
                    'error',
                    'Payment not found for callback',
                    [
                        'gateway' => $gateway,
                        'gateway_payment_id' => $gatewayPaymentId,
                        'callback_data' => $callbackData,
                    ],
                );

                return [
                    'success' => false,
                    'error' => 'Payment not found',
                ];
            }

            $this->logger->log(
                'info',
                'Payment callback processed successfully',
                [
                    'payment_id' => $payment->id,
                    'gateway' => $gateway,
                    'old_status' => $payment->status,
                    'new_status' => $newStatus,
                ],
            );

            return [
                'success' => true,
                'payment_id' => $payment->id,
                'status' => $newStatus,
            ];
        } catch (\Exception $e) {
            $this->logger->log(
                'error',
                'Payment callback processing error',
                [
                    'gateway' => $gateway,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'callback_data' => $callbackData,
                ],
            );

            return [
                'success' => false,
                'error' => 'Callback processing error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Get gateway instance by name.
     */
    public function getGateway(string $gateway): ?PaymentGatewayInterface
    {
        return $this->registry->get($gateway);
    }

    /**
     * Activate subscription after successful payment using ID.
     */
    private function activateSubscriptionById(int $subscriptionId): void
    {
        $subscription = $this->subscriptionsRead->findById($subscriptionId);
        if (!$subscription) {
            throw new SubscriptionNotFoundException($subscriptionId);
        }
        $plan = $subscription->subscriptionPlan;
        if ($plan === null) {
            throw new SubscriptionPlanMissingException($subscriptionId);
        }
        $starts = $this->clock->now();
        $ends = $plan->billingPeriod->end($starts, $plan->billingInterval);
        $this->subscriptionsWrite->activateById(
            $subscriptionId,
            $starts,
            $ends,
        );

        $this->logger->log(
            'info',
            'Subscription activated',
            [
                'subscription_id' => $subscriptionId,
                'plan' => $plan->name,
                'starts_at' => $starts->format(DATE_ATOM),
                'ends_at' => $ends->format(DATE_ATOM),
            ],
        );
    }

    /**
     * Handle failed payment for a subscription ID.
     */
    private function handleFailedPaymentById(int $subscriptionId): void
    {
        // Increment failed payment count or handle according to business logic
        $this->logger->log(
            'warning',
            'Subscription payment failed',
            [
                'subscription_id' => $subscriptionId,
            ],
        );
        // Could implement retry logic, suspension, etc.
    }

    /**
     * Cancel all pending subscription payments.
     */
    public function cancelSubscriptionPayment(int $subscriptionId): bool
    {
        try {
            $pendingPayments = $this->paymentsRead->findPendingBySubscription($subscriptionId);

            $allCancelled = true;

            foreach ($pendingPayments as $payment) {
                $gateway = $this->getGateway($payment->gateway);
                if ($gateway && $payment->gateway_payment_id) {
                    $result = $gateway->cancelPayment($payment->gateway_payment_id);
                    $success = (is_bool($result) && $result === true) || (is_array($result) && (array_key_exists('success', $result) ? (bool) $result['success'] : false));
                    if ($success) {
                        $this->paymentsWrite->updateById(
                            $payment->id,
                            new SubscriptionPaymentWriteData(
                                status: 'cancelled',
                            ),
                        );
                    } else {
                        $allCancelled = false;
                        $error = is_array($result) ? ($result['error'] ?? 'Unknown error') : 'Gateway error';
                        $this->logger->log(
                            'warning',
                            'Failed to cancel payment',
                            [
                                'payment_id' => $payment->id,
                                'error' => $error,
                            ],
                        );
                    }
                } else {
                    // Mark as cancelled if no gateway payment ID
                    $this->paymentsWrite->updateById(
                        $payment->id,
                        new SubscriptionPaymentWriteData(
                            status: 'cancelled',
                        ),
                    );
                }
            }

            if ($allCancelled) {
                $this->logger->log(
                    'info',
                    'All subscription payments cancelled',
                    [
                        'subscription_id' => $subscriptionId,
                        'cancelled_payments' => count($pendingPayments),
                    ],
                );
            }

            return $allCancelled;
        } catch (\Exception $e) {
            $this->logger->log(
                'error',
                'Subscription payment cancellation error',
                [
                    'subscription_id' => $subscriptionId,
                    'error' => $e->getMessage(),
                ],
            );

            return false;
        }
    }

    /**
     * Get available payment gateways metadata.
     */
    public function getAvailableGateways(): array
    {
        $list = [];
        foreach ($this->registry->names() as $name) {
            $meta = method_exists($this->registry, 'metadata') ? $this->registry->metadata($name) : null;
            $gateway = $this->registry->get($name);
            $list[$name] = [
                'name' => $meta['display_name'] ?? ($gateway ? $gateway->getDisplayName() : $name),
                'supported_currencies' => $meta['currencies'] ?? ($gateway ? $gateway->getSupportedCurrencies() : []),
                'supports_recurring' => $meta['recurring'] ?? $this->supportsRecurringPayments($name),
            ];
        }

        return $list;
    }

    public function supportsRecurringPayments(string $gateway): bool
    {
        $gatewayInstance = $this->getGateway($gateway);
        if (!$gatewayInstance) {
            return false;
        }

        return method_exists($gatewayInstance, 'createRecurringPayment') ||
               method_exists($gatewayInstance, 'supportsRecurring');
    }
}
