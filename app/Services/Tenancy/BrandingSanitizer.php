<?php

namespace App\Services\Tenancy;

use InvalidArgumentException;

/**
 * Whitelists branding input. Branding can never carry executable content:
 * colours must be #RRGGBB, text is stored as plain text (escaped on output),
 * URLs must be http(s), and terminology keys are restricted to known terms.
 * Image paths are set only by the upload service, never from raw input.
 */
class BrandingSanitizer
{
    public const COLOR_FIELDS = ['primary_color', 'secondary_color', 'accent_color', 'sidebar_color'];

    public const TEXT_FIELDS = [
        'product_name' => 120, 'login_heading' => 160, 'welcome_message' => 500,
        'footer_text' => 500, 'copyright_text' => 200, 'support_phone' => 32,
    ];

    public const URL_FIELDS = ['support_url'];

    public const EMAIL_FIELDS = ['support_email'];

    public const TERMS = ['employee', 'employees', 'department', 'departments', 'branch', 'branches', 'designation', 'designations', 'manager', 'team'];

    public const SOCIAL_NETWORKS = ['linkedin', 'x', 'facebook', 'instagram', 'youtube', 'website'];

    /** @param array<string,mixed> $input */
    public function sanitize(array $input): array
    {
        $out = [];

        foreach (self::COLOR_FIELDS as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $out[$field] = $this->color($input[$field], $field);
            }
        }

        foreach (self::TEXT_FIELDS as $field => $max) {
            if (array_key_exists($field, $input)) {
                $out[$field] = $this->text($input[$field], $max);
            }
        }

        foreach (self::URL_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $out[$field] = $this->url($input[$field], $field);
            }
        }

        foreach (self::EMAIL_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $v = $input[$field];
                if ($v !== null && $v !== '' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException("Invalid email for [{$field}].");
                }
                $out[$field] = $v ?: null;
            }
        }

        if (array_key_exists('show_powered_by', $input)) {
            $out['show_powered_by'] = (bool) $input['show_powered_by'];
        }

        if (isset($input['terminology']) && is_array($input['terminology'])) {
            $out['terminology'] = [];
            foreach ($input['terminology'] as $term => $label) {
                if (in_array($term, self::TERMS, true) && is_string($label) && trim($label) !== '') {
                    $out['terminology'][$term] = $this->text($label, 40);
                }
            }
        }

        if (isset($input['social_links']) && is_array($input['social_links'])) {
            $out['social_links'] = [];
            foreach ($input['social_links'] as $network => $url) {
                if (in_array($network, self::SOCIAL_NETWORKS, true) && $url) {
                    $out['social_links'][$network] = $this->url($url, "social_links.{$network}");
                }
            }
        }

        return $out;
    }

    public function color(mixed $value, string $field = 'color'): string
    {
        if (! is_string($value) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            throw new InvalidArgumentException("Invalid colour for [{$field}]; expected #RRGGBB.");
        }

        return strtoupper($value);
    }

    private function text(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = trim(strip_tags((string) $value));
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean) ?? '';

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }

    private function url(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = trim((string) $value);
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        if (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException("Invalid URL for [{$field}].");
        }

        return $value;
    }
}
