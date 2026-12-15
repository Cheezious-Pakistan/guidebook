<?php

namespace Cheezious\Guide\Install;

/**
 * Just enough CSS reading to learn an app's look: top-level rules (rules inside
 *
 * @media and other at-rules are left out), custom properties on :root, html
 * and body, and var() lookups. Colours come back as #RRGGBB, or null when they
 * are not a solid colour (gradients, transparency).
 */
final class Css
{
    /** @var array<int,array{selectors:array<int,string>,props:array<string,string>}> */
    private array $rules = [];

    /** @var array<string,string> custom property => raw value, in the order they are defined */
    private array $vars = [];

    public function __construct(string $css)
    {
        $css = $this->topLevel((string) preg_replace('#/\*.*?\*/#s', '', $css));

        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);

        foreach ($matches as [, $selectors, $body]) {
            $selectors = array_values(array_filter(array_map(
                fn ($s) => (string) preg_replace('/\s+/', ' ', trim($s)),
                explode(',', $selectors),
            )));
            $props = $this->declarations($body);
            $this->rules[] = ['selectors' => $selectors, 'props' => $props];

            if (array_intersect($selectors, [':root', 'html', 'body'])) {
                foreach ($props as $name => $value) {
                    if (str_starts_with($name, '--')) {
                        unset($this->vars[$name]);
                        $this->vars[$name] = $value;
                    }
                }
            }
        }
    }

    /** @return array<string,string> */
    public function vars(): array
    {
        return $this->vars;
    }

    /**
     * The value a selector sets for the first of $props it sets (later rules win, as in CSS).
     *
     * @param  array<int,string>  $props
     * @return array{0:string,1:string}|null [resolved value, property]
     */
    public function value(string $selector, array $props): ?array
    {
        foreach ($props as $prop) {
            $found = null;

            foreach ($this->rules as $rule) {
                if (in_array($selector, $rule['selectors'], true) && isset($rule['props'][$prop])) {
                    $found = $rule['props'][$prop];
                }
            }

            if ($found !== null) {
                return [$this->resolve($found), $prop];
            }
        }

        return null;
    }

    /**
     * @param  array<int,string>  $props
     * @return array{0:string,1:string}|null [#RRGGBB, property]
     */
    public function color(string $selector, array $props): ?array
    {
        foreach ($props as $prop) {
            $value = $this->value($selector, [$prop]);

            if ($value && ($hex = self::hex($value[0])) !== null) {
                return [$hex, $prop];
            }
        }

        return null;
    }

    /** var(--x, fallback) replaced by the values they point to. */
    public function resolve(string $value, int $depth = 0): string
    {
        $value = trim((string) preg_replace('/\s*!important\s*$/i', '', $value));

        if ($depth > 10) {
            return $value;
        }

        return (string) preg_replace_callback(
            '/var\(\s*(--[\w-]+)\s*(?:,\s*((?:[^()]|\((?:[^()]|\([^()]*\))*\))*))?\)/',
            fn ($m) => isset($this->vars[$m[1]])
                ? $this->resolve($this->vars[$m[1]], $depth + 1)
                : $this->resolve($m[2] ?? '', $depth + 1),
            $value,
        );
    }

    /** The first solid colour in a value (#hex, rgb(), white, black), as #RRGGBB. */
    public static function hex(string $value): ?string
    {
        $value = strtolower(trim($value));

        if (preg_match('/^(?:linear|radial|conic|repeating)-gradient|^url\(/', $value)) {
            return null;
        }

        if (preg_match('/#([0-9a-f]{3,8})\b/', $value, $m)) {
            $h = $m[1];

            return match (strlen($h)) {
                3 => '#'.strtoupper($h[0].$h[0].$h[1].$h[1].$h[2].$h[2]),
                4 => $h[3] === 'f' ? '#'.strtoupper($h[0].$h[0].$h[1].$h[1].$h[2].$h[2]) : null,
                6 => '#'.strtoupper($h),
                8 => substr($h, 6) === 'ff' ? '#'.strtoupper(substr($h, 0, 6)) : null,
                default => null,
            };
        }

        if (preg_match('/rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:\s*[,\/]\s*([\d.]+%?))?\s*\)/', $value, $m)) {
            $alpha = $m[4] ?? '1';
            $alpha = str_ends_with($alpha, '%') ? (float) $alpha / 100 : (float) $alpha;

            return $alpha >= 1 ? sprintf('#%02X%02X%02X', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3])) : null;
        }

        return match (true) {
            (bool) preg_match('/^white\b/', $value) => '#FFFFFF',
            (bool) preg_match('/^black\b/', $value) => '#000000',
            default => null,
        };
    }

    /** A length in px (px, rem and em at 16px). */
    public static function px(string $value): ?int
    {
        if (trim($value) === '0') {
            return 0;
        }

        return preg_match('/^(-?[\d.]+)(px|rem|em)$/', trim($value), $m)
            ? (int) round((float) $m[1] * ($m[2] === 'px' ? 1 : 16))
            : null;
    }

    /** @return array<string,string> */
    private function declarations(string $body): array
    {
        $props = [];
        $paren = '(?<p>\((?:[^()"\']|"[^"]*"|\'[^\']*\'|(?&p))*\))';
        preg_match_all('/([\w-]+)\s*:\s*((?:[^;"\'()]|"[^"]*"|\'[^\']*\'|'.$paren.')+)/', $body, $m, PREG_SET_ORDER);

        foreach ($m as $decl) {
            $props[strtolower($decl[1])] = trim($decl[2]);
        }

        return $props;
    }

    /** The stylesheet without at-rule blocks (@media, @supports, @keyframes...) and statements (@import). */
    private function topLevel(string $css): string
    {
        $out = '';
        $length = strlen($css);
        $depth = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];

            if ($char === '@' && $depth === 0) {
                // Up to the at-rule's block or its ending ";", skipping quoted text and brackets
                for ($quote = null, $paren = 0; $i < $length; $i++) {
                    $c = $css[$i];

                    if ($quote !== null) {
                        $quote = $c === $quote ? null : $quote;
                    } elseif ($c === '"' || $c === "'") {
                        $quote = $c;
                    } elseif ($c === '(' || $c === ')') {
                        $paren += $c === '(' ? 1 : -1;
                    } elseif ($paren === 0 && ($c === '{' || $c === ';')) {
                        break;
                    }
                }

                if ($i < $length && $css[$i] === '{') {
                    for ($level = 0; $i < $length; $i++) {
                        $level += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);

                        if ($level === 0) {
                            break;
                        }
                    }
                }

                continue;
            }

            // A stray "}" in the app's CSS must not hide the at-rules after it
            $depth = max(0, $depth + ($char === '{' ? 1 : ($char === '}' ? -1 : 0)));
            $out .= $char;
        }

        return $out;
    }
}
