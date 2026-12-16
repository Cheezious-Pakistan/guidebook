<?php

namespace Cheezious\Guide\Support;

/**
 * The guide's colours as CSS variables, worked out from a few settings.
 *
 * Text drawn in the accent colour is darkened until it is readable on white
 * (4.5:1), and text on accent buttons is white or dark, whichever reads
 * better, so bright brand colours such as yellow stay usable.
 */
class Theme
{
    public function tokens(): array
    {
        $t = (array) config('guide.theme', []);
        $accent = $this->hex($t['accent'] ?? '#2F6B4F');
        $ink = $this->hex($t['ink'] ?? '#1D2A2F');
        $surface = $this->hex($t['surface'] ?? '#FFFFFF');
        $paper = $this->hex($t['paper'] ?? '#F6F7F5');

        return [
            '--guide-accent' => $accent,
            '--guide-accent-strong' => $this->mix($accent, '#000000', .18),
            '--guide-accent-soft' => $this->mix($accent, $surface, .88),
            '--guide-accent-text' => $this->readable($accent, $surface),
            '--guide-on-accent' => $this->contrast('#FFFFFF', $accent) >= 4.5 ? '#FFFFFF' : $this->darkest($ink, $accent),
            '--guide-ink' => $ink,
            '--guide-on-ink' => '#FFFFFF',
            '--guide-muted' => $this->readable($this->hex($t['muted'] ?? '#5B6B70'), $surface),
            '--guide-paper' => $paper,
            '--guide-surface' => $surface,
            '--guide-line' => $this->hex($t['line'] ?? '#DCE1DD'),
            '--guide-hover' => $this->mix($ink, $surface, .94),
            '--guide-mark' => $this->hex($t['mark'] ?? '#C7901E'),
            '--guide-danger' => $this->hex($t['danger'] ?? '#A8382C'),
            '--guide-radius' => max(0, min(24, (int) ($t['radius'] ?? 8))).'px',
            '--guide-focus' => '0 0 0 3px '.$this->rgba($accent, .3),
            '--guide-font' => $this->font($t['font'] ?? 'inherit'),
            '--guide-top' => max(0, (int) config('guide.layout.offset_top', 60)).'px',
            '--guide-gutter' => max(0, (int) config('guide.layout.gutter', 25)).'px',
            '--guide-help-bottom' => max(0, min(400, (int) config('guide.help_button.offset_bottom', 20))).'px',
            '--guide-help-side' => max(0, min(600, (int) config('guide.help_button.offset_side', 20))).'px',
        ];
    }

    public function css(): string
    {
        $lines = array_map(fn ($name, $value) => "    {$name}: {$value};", array_keys($this->tokens()), $this->tokens());

        return ":root {\n".implode("\n", $lines)."\n}\n";
    }

    public function version(): string
    {
        return substr(hash('sha256', $this->css()), 0, 12);
    }

    public function fontUrl(): ?string
    {
        $url = config('guide.theme.font_url');

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    public function contrast(string $a, string $b): float
    {
        [$la, $lb] = [$this->luminance($a), $this->luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** The colour, darkened just enough to read on the background. */
    public function readable(string $color, string $background, float $ratio = 4.5): string
    {
        for ($i = 0; $i <= 20 && $this->contrast($color, $background) < $ratio; $i++) {
            $color = $this->mix($color, '#000000', .08);
        }

        return $color;
    }

    private function darkest(string $ink, string $background): string
    {
        return $this->contrast($ink, $background) >= 4.5 ? $ink : '#000000';
    }

    private function font(mixed $font): string
    {
        if (! is_string($font) || trim($font) === '' || $font === 'inherit') {
            return 'inherit';
        }

        $name = preg_replace('/[^A-Za-z0-9 \-]/', '', $font);

        return "\"{$name}\", system-ui, -apple-system, \"Segoe UI\", sans-serif";
    }

    private function hex(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        if (preg_match('/^#([0-9a-f]{3})$/i', $value, $m)) {
            $value = '#'.$m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
        }

        return preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtoupper($value) : '#2F6B4F';
    }

    /** Mixes $a towards $b by $amount (0 to 1). */
    private function mix(string $a, string $b, float $amount): string
    {
        [$r1, $g1, $b1] = $this->rgb($a);
        [$r2, $g2, $b2] = $this->rgb($b);
        $m = fn ($x, $y) => (int) round($x + ($y - $x) * $amount);

        return sprintf('#%02X%02X%02X', $m($r1, $r2), $m($g1, $g2), $m($b1, $b2));
    }

    private function rgba(string $hex, float $alpha): string
    {
        [$r, $g, $b] = $this->rgb($hex);

        return "rgba({$r}, {$g}, {$b}, {$alpha})";
    }

    /** @return array{0:int,1:int,2:int} */
    private function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    private function luminance(string $hex): float
    {
        $c = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $this->rgb($this->hex($hex)));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
