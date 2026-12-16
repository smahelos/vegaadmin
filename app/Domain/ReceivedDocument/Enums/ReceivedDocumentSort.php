<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Enums;

/**
 * What a list of received documents can be ordered by; the value is the sort key in the URL. The date is the DUZP
 * of a tax document and the date of an other expense; the total is left out, because the totals are in different
 * currencies.
 */
enum ReceivedDocumentSort: string
{
    case DATE = 'date';
    case SUPPLIER = 'supplier';
}
