<?php

namespace Cheezious\Guide\Install;

/**
 * Writes config/guide.php: the package's own config (with all its comments),
 * the values guide:install found filled in, a note next to each saying where
 * it came from, and a summary at the top.
 */
final class ConfigWriter
{
    /**
     * @param  array<string,mixed>  $values  dotted keys: layout.view, theme.accent, screens...
     * @param  array<string,string>  $sources  dotted key => where the value was found
     * @param  array<int,string>  $summary  lines for the note at the top
     */
    public static function render(string $config, array $values, array $sources, array $summary): string
    {
        foreach ($values as $key => $value) {
            $name = substr((string) strrchr('.'.$key, '.'), 1);
            $note = isset($sources[$key]) ? ' // '.self::oneLine($sources[$key]) : '';

            if (is_array($value)) {
                $config = (string) preg_replace_callback(
                    "/^(\s*)'".preg_quote($name, '/')."' => \[\],?[^\n]*$/m",
                    fn ($m) => $m[1]."'{$name}' => ".self::export($value, $m[1]).','.$note,
                    $config,
                    1,
                );

                continue;
            }

            $config = (string) preg_replace_callback(
                "/^(\s*)'".preg_quote($name, '/')."' => (env\('[A-Z0-9_]+', )?(?:[^\n]*?)(\)?),(?:\s*\/\/[^\n]*)?$/m",
                fn ($m) => $m[1]."'{$name}' => ".($m[2] !== '' ? $m[2].self::export($value, $m[1]).')' : self::export($value, $m[1])).','.$note,
                $config,
                1,
            );
        }

        if ($summary) {
            $note = "/*\n| Found by `php artisan guide:install` on ".date('Y-m-d').". Run it again to look again.\n|\n"
                .implode("\n", array_map(fn ($line) => '| '.self::oneLine($line), $summary))."\n*/\n\n";
            $config = (string) preg_replace('/^return \[/m', $note.'return [', $config, 1);
        }

        return $config;
    }

    private static function export(mixed $value, string $indent): string
    {
        if (! is_array($value)) {
            return $value === null ? 'null' : var_export($value, true);
        }

        if ($value === []) {
            return '[]';
        }

        $lines = array_map(
            fn ($k, $v) => $indent.'    '.var_export($k, true).' => '.self::export($v, $indent.'    ').',',
            array_keys($value),
            $value,
        );

        return "[\n".implode("\n", $lines)."\n".$indent.']';
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace(['/\s+/', '/\*\//'], [' ', '* /'], $text));
    }
}
