<?php

namespace App\Support\Install;

/** Updates KEY=value pairs in the .env file, quoting values safely. */
final class EnvWriter
{
    /** @param array<string, string|int|bool|null> $values */
    public static function set(string $path, array $values): void
    {
        $content = is_file($path) ? (string) file_get_contents($path) : '';
        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new \InvalidArgumentException('Invalid env key '.$key);
            }
            $line = $key.'='.self::format($value);
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content) ? preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1) : rtrim($content)."\n".$line."\n";
        }
        file_put_contents($path, $content, LOCK_EX);
    }

    private static function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $value = (string) $value;
        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@,+-]+$/', $value)) {
            return $value;
        }
        // Newlines are not allowed in values; quote and escape everything else.
        $value = str_replace(["\r", "\n"], '', $value);

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
