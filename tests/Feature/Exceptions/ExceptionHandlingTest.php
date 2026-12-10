<?php

declare(strict_types=1);

namespace Tests\Feature\Exceptions;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsParties;
use Tests\TestCase;

/**
 * How ExceptionHandling answers exceptions that reach the delivery layer; Livewire updates are HTTP requests
 * through the same handler.
 */
final class ExceptionHandlingTest extends TestCase
{
    use BuildsParties;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function recordRoutes(): iterable
    {
        yield 'business' => ['frontend.businesses.show', 'business'];
        yield 'contact' => ['frontend.contacts.show', 'contact'];
        yield 'invoice' => ['frontend.invoice.show', 'id'];
        yield 'corrective document' => ['frontend.corrective-documents.show', 'document'];
        yield 'product' => ['frontend.product.show', 'id'];
        yield 'subscription plan' => ['subscriptions.show', 'plan'];
    }

    #[Test]
    #[DataProvider('recordRoutes')]
    public function a_zero_id_in_the_url_is_not_found(string $route, string $parameter): void
    {
        $this->actingAs($this->frontendUser());

        $httpResponse = $this->get(
            route($route, ['locale' => 'cs', $parameter => 0]),
        );

        $httpResponse->assertNotFound();
    }
}
