<?php

namespace App\Services\Access;

/**
 * Resolves role-template grant patterns against a permission catalogue.
 *
 * Patterns: exact key, "*" (everything), "prefix.*", "*.suffix",
 * and "!pattern" to exclude previously matched keys.
 */
class PermissionMatcher
{
    /**
     * @param  list<array{0:string,1:?string}>  $grants
     * @param  iterable<string>  $catalogueKeys
     * @return array<string,string> permission key => scope
     */
    public function resolve(array $grants, iterable $catalogueKeys): array
    {
        $keys = is_array($catalogueKeys) ? $catalogueKeys : iterator_to_array($catalogueKeys, false);
        $resolved = [];

        foreach ($grants as [$pattern, $scope]) {
            $exclude = str_starts_with($pattern, '!');
            $regex = $this->toRegex($exclude ? substr($pattern, 1) : $pattern);

            foreach ($keys as $key) {
                if (! preg_match($regex, $key)) {
                    continue;
                }
                if ($exclude) {
                    unset($resolved[$key]);
                } else {
                    // A broader scope granted later never narrows an earlier, wider grant.
                    $resolved[$key] = $this->widest($resolved[$key] ?? null, $scope ?? 'all');
                }
            }
        }

        ksort($resolved);

        return $resolved;
    }

    public function matches(string $pattern, string $key): bool
    {
        return (bool) preg_match($this->toRegex($pattern), $key);
    }

    private function toRegex(string $pattern): string
    {
        return '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/';
    }

    private function widest(?string $a, string $b): string
    {
        if ($a === null) {
            return $b;
        }

        return DataScope::rank($a) >= DataScope::rank($b) ? $a : $b;
    }
}
