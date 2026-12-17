<?php

namespace Tests\Feature\Domain\Subscription\Services;

use App\Domain\Subscription\Contracts\GatewayRegistryInterface;
use App\Domain\Subscription\Services\GatewayRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Fakes\Subscription\FakePaymentGateway;
use Tests\TestCase;

class GatewayRegistryTest extends TestCase
{
    private GatewayRegistryInterface $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new GatewayRegistry;
    }

    #[Test]
    public function register_and_retrieve_gateway(): void
    {
        $fake = new FakePaymentGateway;
        $this->registry->register('fake', $fake);
        $this->assertSame(
            $fake,
            $this->registry->get('fake'),
        );
        $this->assertContains('fake', $this->registry->names());
    }
}
