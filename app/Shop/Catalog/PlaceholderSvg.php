<?php

namespace App\Shop\Catalog;

/**
 * Renders simple SVG placeholder images for catalog items.
 *
 * Images are generated on the fly instead of being stored in the media
 * library: no binary assets in the repository, no rasterising (Imagick in
 * the container has no SVG delegate) and nothing to persist on Cloud Run.
 */
class PlaceholderSvg
{
    public const WIDTH = 800;

    public const HEIGHT = 800;

    /**
     * Category handle => icon name.
     *
     * @var array<string, string>
     */
    private const ICONS = [
        'familienspiele' => 'dice',
        'strategiespiele' => 'castle',
        'kartenspiele' => 'cards',
        'kinderspiele' => 'blocks',
        'raetsel-und-spielbuecher' => 'book',
    ];

    public function render(string $title, string $subtitle, string $color, string $categoryHandle): string
    {
        $color = $this->sanitizeColor($color);
        $icon = $this->icon(self::ICONS[$categoryHandle] ?? 'dice');
        $titleLines = $this->wrap($title, 22);

        $titleSvg = '';
        foreach ($titleLines as $index => $line) {
            $y = 560 + $index * 58;
            $titleSvg .= sprintf(
                '<text x="400" y="%d" text-anchor="middle" font-size="48" font-weight="700" fill="#ffffff">%s</text>',
                $y,
                $this->escape($line),
            );
        }

        $subtitleY = 560 + count($titleLines) * 58 + 20;
        $width = self::WIDTH;
        $height = self::HEIGHT;
        $label = $this->escape($title);
        $subtitle = $this->escape($subtitle);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 800 800" role="img" aria-label="{$label}">
<rect width="800" height="800" fill="{$color}"/>
<rect x="40" y="40" width="720" height="720" rx="32" fill="none" stroke="#ffffff" stroke-opacity="0.35" stroke-width="4"/>
<g transform="translate(400 300)" fill="none" stroke="#ffffff" stroke-width="14" stroke-linejoin="round" stroke-linecap="round">{$icon}</g>
<g font-family="system-ui, -apple-system, 'Segoe UI', sans-serif">{$titleSvg}
<text x="400" y="{$subtitleY}" text-anchor="middle" font-size="28" fill="#ffffff" fill-opacity="0.8">{$subtitle}</text>
</g>
</svg>
SVG;
    }

    private function icon(string $name): string
    {
        return match ($name) {
            'castle' => '<path d="M-120 140 V-60 H-80 V-110 H-40 V-60 H40 V-110 H80 V-60 H120 V140 Z"/><path d="M-30 140 V60 A30 30 0 0 1 30 60 V140"/>',
            'cards' => '<rect x="-140" y="-120" width="150" height="220" rx="16" transform="rotate(-12)"/><rect x="-10" y="-120" width="150" height="220" rx="16" transform="rotate(10)"/>',
            'blocks' => '<rect x="-130" y="20" width="110" height="110" rx="10"/><rect x="20" y="20" width="110" height="110" rx="10"/><rect x="-55" y="-110" width="110" height="110" rx="10"/>',
            'book' => '<path d="M0 -90 C-50 -120 -110 -120 -150 -100 V120 C-110 100 -50 100 0 130 C50 100 110 100 150 120 V-100 C110 -120 50 -120 0 -90 Z"/><path d="M0 -90 V130"/>',
            default => '<rect x="-120" y="-120" width="240" height="240" rx="36"/><circle cx="-60" cy="-60" r="14" fill="#ffffff"/><circle cx="0" cy="0" r="14" fill="#ffffff"/><circle cx="60" cy="60" r="14" fill="#ffffff"/>',
        };
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $width): array
    {
        $lines = explode("\n", wordwrap($text, $width, "\n", true));

        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            $lines[2] = rtrim(mb_substr($lines[2], 0, $width - 1)).'…';
        }

        return $lines;
    }

    private function sanitizeColor(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#555555';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
