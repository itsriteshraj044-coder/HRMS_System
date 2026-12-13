<?php

namespace App\Support\Dashboard;

use App\Models\User;
use App\Models\UserPreference;
use Closure;
use Illuminate\Http\Request;

/**
 * Tenant dashboard widget registry. Each module registers a resolver that
 * returns ['view' => …, 'data' => [...]] for the current user, or null when
 * the widget should not show (module off, no permission, nothing to show).
 * Members can hide, reorder (drag and drop) and resize widgets (stored as
 * a user preference); a workspace admin can publish a default layout that
 * applies to members who have not customised theirs.
 */
final class Widgets
{
    /** @var array<string,array{0:int,1:Closure(Request):?array}> */
    private static array $widgets = [];

    public static function register(string $key, Closure $resolver, int $order = 100): void
    {
        self::$widgets[$key] = [$order, $resolver];
    }

    /** @return array<string,array{0:int,1:Closure}> */
    public static function registered(): array
    {
        return self::$widgets;
    }

    public const SIZES = ['normal', 'wide', 'full'];

    /** @return array{order:list<string>, hidden:list<string>, sizes:array<string,string>, source:string} */
    public static function layout(?User $user): array
    {
        $value = $user ? UserPreference::query()->where('user_id', $user->id)->where('key', 'dashboard.layout')->value('value') : null;
        $source = 'user';
        if ($value === null) {
            $value = self::workspaceDefault();
            $source = $value ? 'workspace' : 'none';
        }

        return self::normalise((array) $value) + ['source' => $source];
    }

    /** @return array{order:list<string>, hidden:list<string>, sizes:array<string,string>} */
    public static function normalise(array $value): array
    {
        $sizes = array_filter((array) ($value['sizes'] ?? []), fn ($s, $k) => is_string($k) && in_array($s, self::SIZES, true), ARRAY_FILTER_USE_BOTH);

        return ['order' => array_values((array) ($value['order'] ?? [])), 'hidden' => array_values((array) ($value['hidden'] ?? [])), 'sizes' => $sizes];
    }

    public static function workspaceDefault(): ?array
    {
        if (! app(\App\Support\Tenancy\TenantContext::class)->check()) {
            return null;
        }
        $v = \App\Models\TenantSetting::query()->where('group', 'dashboard')->where('key', 'default_layout')->value('value');

        return $v ? (array) $v : null;
    }

    /** Keys in the member's preferred order; new widgets keep their default position at the end. */
    public static function ordered(array $keys, array $order): array
    {
        $known = array_values(array_intersect($order, $keys));

        return array_values(array_merge($known, array_diff($keys, $known)));
    }

    /** @return list<array{key:string,view:string,data:array}> */
    public static function resolve(Request $request, bool $applyLayout = true): array
    {
        $items = self::$widgets;
        uasort($items, fn ($a, $b) => $a[0] <=> $b[0]);
        $out = [];
        foreach ($items as $key => [, $resolver]) {
            $w = $resolver($request);
            if ($w !== null) {
                $out[$key] = ['key' => $key, 'view' => $w['view'], 'data' => $w['data'] ?? [], 'size' => 'normal'];
            }
        }
        if (! $applyLayout) {
            return array_values($out);
        }
        $layout = self::layout($request->user());
        $result = [];
        foreach (self::ordered(array_keys($out), $layout['order']) as $key) {
            if (! in_array($key, $layout['hidden'], true)) {
                $result[] = ['size' => $layout['sizes'][$key] ?? 'normal'] + $out[$key];
            }
        }

        return $result;
    }
}
