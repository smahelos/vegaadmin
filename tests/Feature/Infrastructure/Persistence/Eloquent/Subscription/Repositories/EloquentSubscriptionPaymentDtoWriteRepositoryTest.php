<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Persistence\Eloquent\Subscription\Repositories;

use App\Domain\Subscription\Contracts\SubscriptionPaymentDtoWriteRepositoryInterface;
use App\Domain\Subscription\DTO\SubscriptionPaymentWriteData;
use App\Models\SubscriptionPayment;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EloquentSubscriptionPaymentDtoWriteRepositoryTest extends TestCase
{
    #[Test]
    public function updates_payment_and_returns_its_dto(): void
    {
        $paymentFactory = SubscriptionPayment::factory();
        $payment = $paymentFactory->create([
            'status' => 'pending',
            'gateway_data' => null,
        ]);

        $paymentRepository = $this->app->make(SubscriptionPaymentDtoWriteRepositoryInterface::class);
        $dto = $paymentRepository->updateById(
            $payment->id,
            new SubscriptionPaymentWriteData(status: 'processing'),
        );

        $this->assertSame($payment->id, $dto->id);
        $this->assertSame('processing', $dto->status);
        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'processing',
        ]);
    }
}
