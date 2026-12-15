<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Enums;

/**
 * Type of a received document, stored in `received_documents.type` (D-051, point 5).
 */
enum ReceivedDocumentType: string
{
    case RECEIVED_INVOICE = 'received_invoice';
    case RECEIPT = 'receipt';
    case OTHER_EXPENSE = 'other_expense';
}
