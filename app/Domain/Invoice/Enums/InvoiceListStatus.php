<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Enums;

/**
 * The status the invoice list shows and filters by: the payment status, which "fully corrected" replaces
 * (PRD issued documents, section 5).
 */
enum InvoiceListStatus: string
{
    case PAID = 'paid';
    case PENDING = 'pending';
    case FULLY_CORRECTED = 'fully_corrected';
}
