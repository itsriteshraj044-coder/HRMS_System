<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

class CrossTenantWrite extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("Attempted to write a [{$model}] record belonging to a different tenant than the active context.");
    }
}
