<?php

declare(strict_types=1);

namespace Tests\Support\Fakes\Payment;

use App\Domain\Payment\Contracts\QrPaymentServiceInterface;
use App\Domain\Payment\DTO\QrPaymentDTO;

/** Keeps the payload of the last QR payment and returns a fixed image. */
final class CapturingQrPaymentService implements QrPaymentServiceInterface
{
    public const IMAGE = 'data:image/png;base64,Y29ycmVjdGlvbg==';

    public ?QrPaymentDTO $payload = null;

    public function generateQrCodeBase64(QrPaymentDTO $payload): ?string
    {
        $this->payload = $payload;

        return self::IMAGE;
    }
}
