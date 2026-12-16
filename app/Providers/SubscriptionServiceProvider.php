<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoReadRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoWriteRepositoryInterface;
use App\Domain\Subscription\Contracts\SubscriptionPaymentServiceInterface;
use App\Domain\Subscription\Contracts\SubscriptionPlanReadRepositoryInterface;
use App\Domain\Subscription\Services\GatewayRegistry;
use App\Domain\Subscription\Services\SubscriptionPaymentService;
use App\Infrastructure\Gateways\Subscription\GoPayGateway;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionDtoReadRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionDtoWriteRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPaymentDtoReadRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPaymentDtoWriteRepository;
use App\Infrastructure\Persistence\Eloquent\Subscription\Repositories\EloquentSubscriptionPlanReadRepository;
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

        $this->app->bind(SubscriptionPaymentDtoReadRepositoryInterface::class, EloquentSubscriptionPaymentDtoReadRepository::class);
        $this->app->bind(SubscriptionPaymentDtoWriteRepositoryInterface::class, EloquentSubscriptionPaymentDtoWriteRepository::class);
        $this->app->bind(SubscriptionDtoReadRepositoryInterface::class, EloquentSubscriptionDtoReadRepository::class);
        $this->app->bind(SubscriptionDtoWriteRepositoryInterface::class, EloquentSubscriptionDtoWriteRepository::class);
        $this->app->bind(SubscriptionPlanReadRepositoryInterface::class, EloquentSubscriptionPlanReadRepository::class);
    }
}
