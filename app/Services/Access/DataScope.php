<?php

namespace App\Services\Access;

/** Record-visibility scopes attached to a permission grant. */
final class DataScope
{
    public const OWN = 'own';

    public const TEAM = 'team';

    public const DEPARTMENT = 'department';

    public const BRANCH = 'branch';

    public const ALL = 'all';

    /** Ordered narrowest → widest. */
    public const ORDER = [self::OWN, self::TEAM, self::DEPARTMENT, self::BRANCH, self::ALL];

    public static function rank(string $scope): int
    {
        $i = array_search($scope, self::ORDER, true);

        return $i === false ? -1 : $i;
    }

    public static function isValid(string $scope): bool
    {
        return in_array($scope, self::ORDER, true);
    }
}
