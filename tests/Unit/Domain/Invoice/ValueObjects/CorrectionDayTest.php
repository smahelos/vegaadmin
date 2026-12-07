<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Invoice\ValueObjects;

use App\Domain\Invoice\ValueObjects\CorrectionDay;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CorrectionDayTest extends TestCase
{
    #[Test]
    public function a_payer_delivers_the_corrective_tax_document_within_fifteen_days(): void
    {
        $day = new CorrectionDay(
            new DateTimeImmutable('2026-02-20'),
        );

        $deadline = $day->deliveryDeadline();

        $this->assertSame(
            '2026-03-07',
            $deadline->format('Y-m-d'),
        );
    }
}
