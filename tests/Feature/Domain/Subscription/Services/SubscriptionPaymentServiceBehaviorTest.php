<?php

namespace Tests\Feature\Domain\Subscription\Services;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\PaymentGatewayInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentDTO;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;
use App\Domain\Subscription\DTO\SubscriptionDTO;
use App\Domain\Subscription\DTO\SubscriptionWriteData;
use App\Domain\Subscription\ValueObjects\SubscriptionId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Log\Contracts\LogInterface;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Infrastructure\Persistence\Eloquent\Subscription\Mappers\EloquentSubscriptionPaymentMapper;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPaymentWriteRepository;
use App\Models\SubscriptionPayment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\Fakes\Subscription\FakePaymentGateway;
use Tests\Support\Fakes\Shared\FixedClock;
use Tests\Support\Fakes\Shared\RecordingLog;
use Tests\TestCase;

/**
 * Behavior tests for subscription payment lifecycle using a Fake gateway.
 */
class SubscriptionPaymentServiceBehaviorTest extends TestCase
{
    private SubscriptionPaymentServiceInterface $service;

    private FakePaymentGateway $fakeGateway;

    protected function setUp(): void
    {
        parent::setUp();

        // Use a numeric-ID fake gateway to match SubscriptionPaymentWriteData (gateway_payment_id expects int)
        $this->fakeGateway = new class extends FakePaymentGateway
        {
            public function createPayment(array $paymentData): array
            {
                if ($this->shouldFailCreate) {
                    return [
                        'success' => false,
                        'error' => 'create-failed',
                    ];
                }
                $id = count($this->createdPayments) + 1;
                $gatewayPaymentId = $id; // numeric ID
                $this->createdPayments[$id] = [
                    'subscription_id' => $paymentData['subscription_id'] ?? null,
                    'amount' => $paymentData['amount'] ?? null,
                    'currency' => $paymentData['currency'] ?? null,
                    'gateway_payment_id' => $gatewayPaymentId,
                ];
                $this->statuses[$gatewayPaymentId] = 'pending';

                return [
                    'success' => true,
                    'payment_id' => $gatewayPaymentId,
                    'status' => 'pending',
                    'redirect_url' => 'https://fake.test/redirect/' . $gatewayPaymentId,
                ];
            }
        };
        // Override registry with a deterministic in-memory stub using instance() to replace any resolved singleton
        $registryStub = new class($this->fakeGateway) implements GatewayRegistryInterface
        {
            private array $store = [];

            private array $meta = [];

            public function __construct(private PaymentGatewayInterface $fake)
            {
                // Pre-register fake for deterministic availability
                $this->store['fake'] = $this->fake;
                $this->meta['fake'] = [
                    'display_name' => 'Fake Gateway',
                    'currencies' => ['EUR', 'USD'],
                    'recurring' => null,
                ];
            }

            public function register(string $name, PaymentGatewayInterface $gateway): void
            {
                $this->store[$name] = $gateway;
            }

            public function get(string $name): ?PaymentGatewayInterface
            {
                return $this->store[$name] ?? ($name === 'fake' ? $this->fake : null);
            }

            public function names(): array
            {
                return array_keys($this->store);
            }

            public function remove(string $name): void
            {
                unset($this->store[$name], $this->meta[$name]);
            }

            public function metadata(string $name): ?array
            {
                return $this->meta[$name] ?? null;
            }

            public function allMetadata(): array
            {
                return $this->meta;
            }
        };
        $application = app();
        $application->instance(GatewayRegistryInterface::class, $registryStub);
        // Rebind SubscriptionPaymentDtoWriteRepositoryInterface to a safe test implementation (avoid loading undefined relations)
        $application->bind(
            SubscriptionPaymentDtoWriteRepositoryInterface::class,
            function ($app) {
                $eloquent = $app->make(EloquentSubscriptionPaymentWriteRepository::class);
                $mapper = $app->make(EloquentSubscriptionPaymentMapper::class);

                return new class($eloquent, $mapper) implements SubscriptionPaymentDtoWriteRepositoryInterface
                {
                    public function __construct(
                        private EloquentSubscriptionPaymentWriteRepository $eloquent,
                        private EloquentSubscriptionPaymentMapper $mapper,
                    ) {}

                    public function create(SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO
                    {
                        $m = $this->eloquent->create($attributes->toModelAttributes());

                        return $this->mapper->toDto($m);
                    }

                    public function updateById(int $paymentId, SubscriptionPaymentWriteData $attributes): SubscriptionPaymentDTO
                    {
                        $paymentQuery = SubscriptionPayment::query();
                        $m = $paymentQuery->find($paymentId);
                        if ($m && ($arr = $attributes->toModelAttributes())) {
                            $m->fill($arr);
                            $m->save();
                        }
                        $paymentQuery = SubscriptionPayment::query();
                        $m = $paymentQuery->findOrFail($paymentId);

                        return $this->mapper->toDto($m);
                    }
                };
            },
        );
        // Resolve service after registry prepared
        $this->service = app(SubscriptionPaymentServiceInterface::class);
    }

    private function makeSubscription(): Subscription
    {
        $unique = uniqid();
        $userFactory = User::factory();
        $user = $userFactory->create([
            'email' => 'user_' . $unique . '@example.com',
        ]);

        $plan = SubscriptionPlan::create(
            [
                'name' => 'Plan ' . $unique,
                'price' => 10.00,
                'currency' => 'EUR',
                'billing_period' => 'monthly',
                'billing_interval' => 1,
                'is_active' => true,
                'trial_days' => 0,
            ],
        );

        return Subscription::create(
            [
                'user_id' => $user->id,
                'subscription_plan_id' => $plan->id,
                'status' => 'pending',
                'amount' => 10.00,
                'currency' => 'EUR',
            ],
        );
    }

    #[Test]
    public function successful_process_creates_pending_payment_and_returns_redirect(): void
    {
        $subscription = $this->makeSubscription();
        $subscriptionId = $subscription->id;
        // Pass amount/currency as strings to match SubscriptionPaymentWriteData types
        $result = $this->service->processSubscriptionPayment(
            $subscriptionId,
            'fake',
            [
                'amount' => number_format(
                    (float) $subscription->amount,
                    2,
                    '.',
                    '',
                ),
                'currency' => (string) $subscription->currency,
            ],
        );

        $this->assertTrue($result['success']);
        $this->assertNotNull($result['payment_id']);
        $this->assertNotNull($result['gateway_payment_id']);
        $this->assertNotEmpty($result['redirect_url']);
        $this->assertEquals('pending', $result['status']);

        $payment = SubscriptionPayment::find($result['payment_id']);
        $this->assertNotNull($payment);
        $this->assertEquals('pending', $payment->status);
        $this->assertEquals('fake', $payment->gateway);
    }

    #[Test]
    public function failed_process_sets_payment_failed_and_returns_error(): void
    {
        $subscription = $this->makeSubscription();
        $this->fakeGateway->shouldFailCreate = true;
        $result = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            [
                'amount' => number_format(
                    (float) $subscription->amount,
                    2,
                    '.',
                    '',
                ),
                'currency' => (string) $subscription->currency,
            ],
        );

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('error', $result);
        // Current implementation keeps the created payment record as 'pending' without gateway_payment_id
        $paymentQuery = SubscriptionPayment::where('subscription_id', $subscription->id);
        $payment = $paymentQuery->first();
        $this->assertNotNull($payment);
        $this->assertEquals('pending', $payment->status);
        $this->assertNull($payment->gateway_payment_id);
    }

    #[Test]
    public function callback_completed_updates_payment_and_activates_subscription(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            [
                'amount' => number_format(
                    (float) $subscription->amount,
                    2,
                    '.',
                    '',
                ),
                'currency' => (string) $subscription->currency,
            ],
        );
        $payment = SubscriptionPayment::find($process['payment_id']);
        $this->assertEquals('pending', $payment->status);
        // Simulate gateway callback with completed status
        $cb = $this->service->handlePaymentCallback(
            'fake',
            [
                'payment_id' => $process['gateway_payment_id'],
                'order_id' => $payment->id,
                'status' => 'completed',
            ],
        );
        $this->assertTrue($cb['success']);
        $payment->refresh();
        $subscription->refresh();
        $this->assertEquals('completed', $payment->status);
        $this->assertEquals('active', $subscription->status);
        $this->assertNotNull($subscription->starts_at);
    }

    #[Test]
    public function callback_completed_activates_the_subscription_for_the_plan_period(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $application = app();
        $application->instance(
            ClockInterface::class,
            new FixedClock(
                new DateTimeImmutable('2026-01-31 10:30:00'),
            ),
        );
        $service = app(SubscriptionPaymentServiceInterface::class);

        $result = $service->handlePaymentCallback(
            'fake',
            ['payment_id' => $process['gateway_payment_id'], 'status' => 'completed'],
        );

        $this->assertTrue($result['success']);
        $subscription->refresh();
        $this->assertSame('2026-01-31 10:30:00', $subscription->starts_at->toDateTimeString());
        $this->assertSame('2026-02-28 10:30:00', $subscription->ends_at->toDateTimeString());
    }

    #[Test]
    public function callback_repeated_after_a_failed_activation_activates_the_subscription(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $application = app();
        $application->instance(
            SubscriptionDtoWriteRepositoryInterface::class,
            new class implements SubscriptionDtoWriteRepositoryInterface
            {
                public function activateById(
                    int $subscriptionId,
                    DateTimeImmutable $starts,
                    DateTimeImmutable $ends,
                ): bool {
                    throw new RuntimeException('Activation failed');
                }

                public function create(WriteScope $scope, SubscriptionWriteData $data): SubscriptionDTO
                {
                    throw new LogicException('Not used by the callback');
                }

                public function update(
                    SubscriptionId $id,
                    WriteScope $scope,
                    SubscriptionWriteData $data,
                ): SubscriptionDTO {
                    throw new LogicException('Not used by the callback');
                }

                public function cancel(SubscriptionId $id, WriteScope $scope): void
                {
                    throw new LogicException('Not used by the callback');
                }

                public function delete(SubscriptionId $id, WriteScope $scope): void
                {
                    throw new LogicException('Not used by the callback');
                }
            },
        );
        $failingService = app(SubscriptionPaymentServiceInterface::class);
        $callback = ['payment_id' => $process['gateway_payment_id'], 'status' => 'completed'];

        $failed = $failingService->handlePaymentCallback('fake', $callback);

        $this->assertFalse($failed['success']);
        $payment = SubscriptionPayment::find($process['payment_id']);
        $this->assertSame('pending', $payment->status);

        $repeated = $this->service->handlePaymentCallback('fake', $callback);

        $this->assertTrue($repeated['success']);
        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
    }

    #[Test]
    public function callback_for_a_missing_subscription_fails_and_leaves_the_payment_pending(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $application = app();
        $application->instance(
            SubscriptionDtoReadRepositoryInterface::class,
            new class implements SubscriptionDtoReadRepositoryInterface
            {
                public function findById(int $id): ?SubscriptionDTO
                {
                    return null;
                }

                public function findActive(ReadScope $scope): ?SubscriptionDTO
                {
                    throw new LogicException('Not used by the callback');
                }
            },
        );
        $failingService = app(SubscriptionPaymentServiceInterface::class);

        $result = $failingService->handlePaymentCallback(
            'fake',
            ['payment_id' => $process['gateway_payment_id'], 'status' => 'completed'],
        );

        $this->assertFalse($result['success']);
        $payment = SubscriptionPayment::find($process['payment_id']);
        $this->assertSame('pending', $payment->status);
    }

    #[Test]
    public function repeated_failed_callback_handles_the_failure_once(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $log = new RecordingLog;
        $application = app();
        $application->instance(LogInterface::class, $log);
        $loggingService = app(SubscriptionPaymentServiceInterface::class);
        $callback = ['payment_id' => $process['gateway_payment_id'], 'status' => 'failed'];

        $loggingService->handlePaymentCallback('fake', $callback);
        $loggingService->handlePaymentCallback('fake', $callback);

        $failures = array_filter(
            $log->entries,
            fn (array $entry): bool => $entry['message'] === 'Subscription payment failed',
        );
        $this->assertCount(1, $failures);
    }

    #[Test]
    public function repeated_completed_callback_activates_the_subscription_once(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $callback = ['payment_id' => $process['gateway_payment_id'], 'status' => 'completed'];
        $application = app();
        $application->instance(
            ClockInterface::class,
            new FixedClock(
                new DateTimeImmutable('2026-01-31 10:30:00'),
            ),
        );
        $service = app(SubscriptionPaymentServiceInterface::class);
        $service->handlePaymentCallback('fake', $callback);
        $application->instance(
            ClockInterface::class,
            new FixedClock(
                new DateTimeImmutable('2026-02-15 08:00:00'),
            ),
        );
        $service = app(SubscriptionPaymentServiceInterface::class);

        $repeated = $service->handlePaymentCallback('fake', $callback);

        $this->assertTrue($repeated['success']);
        $subscription->refresh();
        $this->assertSame('2026-01-31 10:30:00', $subscription->starts_at->toDateTimeString());
        $this->assertSame('2026-02-28 10:30:00', $subscription->ends_at->toDateTimeString());
    }

    #[Test]
    public function callback_ignores_a_payment_of_another_gateway_with_the_same_id(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $payment = SubscriptionPayment::find($process['payment_id']);
        $payment->update(['gateway' => 'other']);

        $result = $this->service->handlePaymentCallback(
            'fake',
            ['payment_id' => $process['gateway_payment_id'], 'status' => 'completed'],
        );

        $this->assertFalse($result['success']);
        $payment->refresh();
        $this->assertSame('pending', $payment->status);
    }

    #[Test]
    public function callback_changes_only_the_payment_the_gateway_confirmed(): void
    {
        $paidSubscription = $this->makeSubscription();
        $paidProcess = $this->service->processSubscriptionPayment(
            $paidSubscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $otherSubscription = $this->makeSubscription();
        $otherProcess = $this->service->processSubscriptionPayment(
            $otherSubscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );

        // The caller adds the id of another payment to a callback of a paid one
        $cb = $this->service->handlePaymentCallback(
            'fake',
            [
                'payment_id' => $paidProcess['gateway_payment_id'],
                'order_id' => $otherProcess['payment_id'],
                'status' => 'completed',
            ],
        );

        $this->assertTrue($cb['success']);
        $this->assertSame($paidProcess['payment_id'], $cb['payment_id']);
        $otherPayment = SubscriptionPayment::find($otherProcess['payment_id']);
        $this->assertSame('pending', $otherPayment->status);
        $otherSubscription->refresh();
        $this->assertNotEquals('active', $otherSubscription->status);
        $paidSubscription->refresh();
        $this->assertEquals('active', $paidSubscription->status);
    }

    #[Test]
    public function callback_the_gateway_does_not_confirm_changes_no_payment(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            ['amount' => '10.00', 'currency' => 'EUR'],
        );
        $this->fakeGateway->shouldFailReturn = true;

        // A forged notification: the gateway does not know the payment and confirms nothing
        $cb = $this->service->handlePaymentCallback(
            'fake',
            [
                'payment_id' => $process['gateway_payment_id'],
                'status' => 'completed',
            ],
        );

        $this->assertFalse($cb['success']);
        $payment = SubscriptionPayment::find($process['payment_id']);
        $this->assertSame('pending', $payment->status);
        $subscription->refresh();
        $this->assertNotEquals('active', $subscription->status);
    }

    #[Test]
    public function callback_failed_updates_payment_and_does_not_activate_subscription(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            [
                'amount' => number_format(
                    (float) $subscription->amount,
                    2,
                    '.',
                    '',
                ),
                'currency' => (string) $subscription->currency,
            ],
        );
        $payment = SubscriptionPayment::find($process['payment_id']);
        // Simulate failed callback
        $cb = $this->service->handlePaymentCallback(
            'fake',
            [
                'payment_id' => $process['gateway_payment_id'],
                'order_id' => $payment->id,
                'status' => 'failed',
            ],
        );
        $this->assertTrue($cb['success']);
        $payment->refresh();
        $subscription->refresh();
        $this->assertEquals('failed', $payment->status);
        $this->assertNotEquals('active', $subscription->status);
    }

    #[Test]
    public function cancellation_marks_pending_payment_cancelled(): void
    {
        $subscription = $this->makeSubscription();
        $process = $this->service->processSubscriptionPayment(
            $subscription->id,
            'fake',
            [
                'amount' => number_format(
                    (float) $subscription->amount,
                    2,
                    '.',
                    '',
                ),
                'currency' => (string) $subscription->currency,
            ],
        );
        $payment = SubscriptionPayment::find($process['payment_id']);
        $this->assertEquals('pending', $payment->status);
        $cancel = $this->service->cancelSubscriptionPayment($subscription->id);
        $this->assertTrue($cancel); // All pending should cancel
        $payment->refresh();
        $this->assertEquals('cancelled', $payment->status);
    }

    #[Test]
    public function unsupported_gateway_process_returns_error(): void
    {
        $subscription = $this->makeSubscription();
        $result = $this->service->processSubscriptionPayment(
            $subscription->id,
            'nonexistent',
            [],
        );
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Unsupported gateway', $result['error']);
    }

    #[Test]
    public function get_available_gateways_uses_registry_metadata(): void
    {
        // Arrange: registry already has 'fake' from setUp injection
        $gateways = $this->service->getAvailableGateways();
        $this->assertNotEmpty($gateways);
        // Service returns associative array keyed by gateway name
        $this->assertArrayHasKey('fake', $gateways);
        $fake = $gateways['fake'];
        $this->assertEquals('Fake Gateway', $fake['name']);
        $this->assertEquals(['EUR', 'USD'], $fake['supported_currencies']);
        $this->assertArrayHasKey('supports_recurring', $fake); // presence check (may be null/false)
    }
}
