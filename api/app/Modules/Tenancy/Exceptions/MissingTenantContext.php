<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use LogicException;

/** A tenant-owned table was touched with no tenant set. Always a programming error. */
final class MissingTenantContext extends LogicException {}
