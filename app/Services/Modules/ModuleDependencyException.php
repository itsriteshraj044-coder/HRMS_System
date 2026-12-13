<?php

namespace App\Services\Modules;

use DomainException;

class ModuleDependencyException extends DomainException
{
    public static function unknown(string $key): self
    {
        return new self(__('modules.errors.unknown', ['module' => $key]));
    }

    public static function core(string $key): self
    {
        return new self(__('modules.errors.core', ['module' => $key]));
    }

    public static function missing(string $key, string $dependency): self
    {
        return new self(__('modules.errors.missing', ['module' => $key, 'dependency' => $dependency]));
    }

    public static function requiredBy(string $key, string $dependant): self
    {
        return new self(__('modules.errors.required_by', ['module' => $key, 'dependant' => $dependant]));
    }

    /** @param list<string> $chain */
    public static function circular(array $chain): self
    {
        return new self(__('modules.errors.circular', ['chain' => implode(' → ', $chain)]));
    }
}
