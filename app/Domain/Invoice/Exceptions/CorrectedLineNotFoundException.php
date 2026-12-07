<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Exceptions;

use DomainException;

/**
 * A difference line refers to a line outside the current state of the corrected invoice.
 */
final class CorrectedLineNotFoundException extends DomainException {}
