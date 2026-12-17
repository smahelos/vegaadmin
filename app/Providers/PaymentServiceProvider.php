<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Payment\Contracts\BankDtoRepository;
use App\Domain\Payment\Contracts\PaymentMethodDtoReadRepositoryInterface;
use App\Domain\Payment\Contracts\PaymentMethodDtoWriteRepositoryInterface;
use App\Domain\Payment\Contracts\QrCodeRendererInterface;
use App\Domain\Payment\Contracts\QrPaymentServiceInterface;
use App\Domain\Payment\Services\QrPaymentService;
use App\Infrastructure\Persistence\Eloquent\Payment\Repositories\EloquentBankDtoRepository;
use App\Infrastructure\Persistence\Eloquent\Payment\Repositories\EloquentPaymentMethodDtoRepository;
use App\Infrastructure\Renderers\Qr\SimpleQrCodeRenderer;
use Illuminate\Support\ServiceProvider;

/**
 * Composition root of the Payment (QR payments, payment methods, banks) bounded context.
 *
 * Wires the context's Domain, Infrastructure and Application layers in one place (ADR D-042).
 */
final class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(QrPaymentServiceInterface::class, QrPaymentService::class);
        $this->app->bind(QrCodeRendererInterface::class, SimpleQrCodeRenderer::class);

        $this->app->bind(PaymentMethodDtoReadRepositoryInterface::class, EloquentPaymentMethodDtoRepository::class);
        $this->app->bind(PaymentMethodDtoWriteRepositoryInterface::class, EloquentPaymentMethodDtoRepository::class);
        $this->app->bind(BankDtoRepository::class, EloquentBankDtoRepository::class);
    }
}
