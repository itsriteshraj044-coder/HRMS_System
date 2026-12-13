<?php

namespace App\Support\Theme;

use App\Models\TenantBranding;

/**
 * Converts validated branding colours into CSS custom properties.
 * Every value is re-validated on output, so a tampered DB row can never
 * inject CSS/HTML through the <style> block.
 */
class ThemePalette
{
    public const DEFAULTS = [
        'primary' => '#4F46E5',
        'secondary' => '#0EA5E9',
        'accent' => '#F59E0B',
        'sidebar' => '#0F172A',
    ];

    /** @return array<string,string> CSS variable name => value */
    public static function variables(?TenantBranding $branding): array
    {
        $colors = [
            'primary' => self::safe($branding?->primary_color, self::DEFAULTS['primary']),
            'secondary' => self::safe($branding?->secondary_color, self::DEFAULTS['secondary']),
            'accent' => self::safe($branding?->accent_color, self::DEFAULTS['accent']),
            'sidebar' => self::safe($branding?->sidebar_color, self::DEFAULTS['sidebar']),
        ];

        $vars = [];
        foreach ($colors as $name => $hex) {
            $vars["--brand-{$name}"] = $hex;
            $vars["--brand-{$name}-rgb"] = implode(' ', self::rgb($hex));
            $vars["--brand-{$name}-contrast"] = self::contrastText($hex);
        }

        return $vars;
    }

    public static function css(?TenantBranding $branding): string
    {
        $lines = [];
        foreach (self::variables($branding) as $k => $v) {
            $lines[] = "{$k}:{$v}";
        }

        return ':root{'.implode(';', $lines).'}';
    }

    public static function safe(?string $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : $fallback;
    }

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** Readable text colour (WCAG relative luminance) for a background. */
    public static function contrastText(string $hex): string
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // Contrast vs white = 1.05/(L+0.05); vs near-black (#0F172A ≈ 0.0089) = (L+0.05)/0.0589.
        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.0589) ? '#FFFFFF' : '#0F172A';
    }
}
