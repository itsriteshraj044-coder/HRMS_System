<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint as BaseBlueprint;

/**
 * MySQL/MariaDB reject identifiers longer than 64 characters, and Laravel's automatic index/foreign key names
 * (table_column1_column2_type) easily exceed that on composite indexes. Long automatic names are shortened to a
 * 64-character name ending in a hash of the full name: deterministic, so dropIndex()/dropForeign() with the
 * same columns resolve to the same name. Names of 64 characters or less are unchanged.
 */
class Blueprint extends BaseBlueprint
{
    public const MAX_IDENTIFIER = 64;

    protected function createIndexName($type, array $columns)
    {
        return self::shorten(parent::createIndexName($type, $columns));
    }

    public static function shorten(string $name): string
    {
        if (strlen($name) <= self::MAX_IDENTIFIER) {
            return $name;
        }

        return substr($name, 0, self::MAX_IDENTIFIER - 9).'_'.substr(md5($name), 0, 8);
    }
}
