<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Enums;

use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;

/**
 * Type of a received document, stored in `received_documents.type` (D-051, point 5).
 */
enum ReceivedDocumentType: string
{
    case RECEIVED_INVOICE = 'received_invoice';
    case RECEIPT = 'receipt';
    case OTHER_EXPENSE = 'other_expense';

    /** The type follows from the class of the document. */
    public static function of(ReceivedInvoice|Receipt|OtherExpense $document): self
    {
        return match (true) {
            $document instanceof ReceivedInvoice => self::RECEIVED_INVOICE,
            $document instanceof Receipt => self::RECEIPT,
            $document instanceof OtherExpense => self::OTHER_EXPENSE,
        };
    }
}
