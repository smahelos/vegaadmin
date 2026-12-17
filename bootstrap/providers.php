<?php

use App\Providers\AnalyticsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\BladeServiceProvider;
use App\Providers\ContentServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\InvoiceServiceProvider;
use App\Providers\PartyServiceProvider;
use App\Providers\PaymentServiceProvider;
use App\Providers\ProductServiceProvider;
use App\Providers\ReceivedDocumentServiceProvider;
use App\Providers\RouteServiceProvider;
use App\Providers\SharedServiceProvider;
use App\Providers\SubscriptionServiceProvider;
use App\Providers\SystemServiceProvider;
use App\Providers\ThirdPartyServiceProvider;
use App\Providers\UIServiceProvider;
use App\Providers\UserServiceProvider;

return [
    // Core Laravel providers
    AppServiceProvider::class,
    EventServiceProvider::class,
    RouteServiceProvider::class,
    BladeServiceProvider::class,

    // Bounded context composition roots (ADR D-042)
    SharedServiceProvider::class,
    AnalyticsServiceProvider::class,
    ContentServiceProvider::class,
    ReceivedDocumentServiceProvider::class,
    InvoiceServiceProvider::class,
    PartyServiceProvider::class,
    PaymentServiceProvider::class,
    ProductServiceProvider::class,
    SubscriptionServiceProvider::class,
    SystemServiceProvider::class,
    UserServiceProvider::class,

    UIServiceProvider::class,               // Presentation layer (UI, Blade, Locale)
    ThirdPartyServiceProvider::class,      // External dependencies
];
