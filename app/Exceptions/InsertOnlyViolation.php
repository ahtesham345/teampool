<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

final class InsertOnlyViolation extends LogicException
{
}
