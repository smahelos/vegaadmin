<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\Services\GatewayRegistry;
use App\Domain\Subscription\Services\SubscriptionPaymentService;
use App\Infrastructure\Gateways\Subscription\GoPayGateway;
use App\Providers\SubscriptionServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SubscriptionServiceProviderFeatureTest extends TestCase
{
    #[Test]
    public function provider_is_registered_in_application(): void
    {
        $this->assertArrayHasKey(SubscriptionServiceProvider::class, $this->app->getLoadedProviders());
    }

    #[Test]
    public function provider_binds_the_subscription_payment_service_and_one_gateway_registry(): void
    {
        $this->assertInstanceOf(
            SubscriptionPaymentService::class,
            $this->app->make(SubscriptionPaymentServiceInterface::class),
        );
        $this->assertInstanceOf(
            GatewayRegistry::class,
            $this->app->make(GatewayRegistryInterface::class),
        );
        $this->assertSame(
            $this->app->make(GatewayRegistryInterface::class),
            $this->app->make(GatewayRegistryInterface::class),
        );
        $this->assertSame(
            $this->app->make(GoPayGateway::class),
            $this->app->make(GoPayGateway::class),
        );
    }
}
