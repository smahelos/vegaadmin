<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Exceptions;

use DomainException;

/**
 * A correction of the invoice was issued since the form read its current state, so the entered quantities no
 * longer start from what the user saw.
 */
final class CurrentStateChangedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(
            'The current state of the invoice changed since the correction form read it',
        );
    }
}
