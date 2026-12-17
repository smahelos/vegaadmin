<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPlanReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionWriteRepositoryInterface;
use App\Domain\Subscription\Services\GatewayRegistry;
use App\Domain\Subscription\Services\SubscriptionPaymentService;
use App\Infrastructure\Gateways\Subscription\GoPayGateway;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPaymentRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPlanRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Composition root of the Subscription (plans, subscriptions, their gateway payments) bounded context.
 *
 * Wires the context's Domain, Infrastructure and Application layers in one place (ADR D-042).
 */
final class SubscriptionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubscriptionPaymentServiceInterface::class, SubscriptionPaymentService::class);
        $this->app->singleton(GatewayRegistryInterface::class, GatewayRegistry::class);
        $this->app->singleton(GoPayGateway::class);

        $this->app->bind(SubscriptionPaymentReadRepositoryInterface::class, EloquentSubscriptionPaymentRepository::class);
        $this->app->bind(SubscriptionPaymentWriteRepositoryInterface::class, EloquentSubscriptionPaymentRepository::class);
        $this->app->bind(SubscriptionReadRepositoryInterface::class, EloquentSubscriptionRepository::class);
        $this->app->bind(SubscriptionWriteRepositoryInterface::class, EloquentSubscriptionRepository::class);
        $this->app->bind(SubscriptionPlanReadRepositoryInterface::class, EloquentSubscriptionPlanRepository::class);
    }
}
