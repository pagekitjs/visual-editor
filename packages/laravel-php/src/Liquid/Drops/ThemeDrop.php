<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;
use PagekitStudio\Laravel\Support\Color\ColorMath;

class ThemeDrop extends Drop
{
    /** @var array<string, mixed> */
    public readonly array $palette;

    /** @var list<array{key: string, hex: string, rgb: string}> */
    public readonly array $palette_entries;

    public readonly ?ColorDrop $text_color;

    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public readonly string $id,
        public readonly string $version,
        public readonly string $digest,
        public readonly array $settings = [],
    ) {
        $rawPalette = is_array($settings['color_palette'] ?? null)
            ? $settings['color_palette']
            : [
                'background' => '#ffffff',
                'foreground' => '#111827',
                'color1' => '#4f46e5',
                'color2' => '#10b981',
            ];

        $paletteMap = [];
        $entries = [];
        $lightestHex = '#ffffff';
        $lightestBrightness = -1.0;
        $darkestHex = '#000000';
        $darkestBrightness = 256.0;

        foreach ($rawPalette as $key => $hex) {
            if (! is_string($key) || ! is_string($hex)) {
                continue;
            }

            $drop = ColorDrop::fromValue(['palette' => $key], $rawPalette);

            if ($drop === null) {
                continue;
            }

            $paletteMap[$key] = $drop;
            $entries[] = ['key' => $key, 'hex' => $drop->hex, 'rgb' => $drop->rgb];
            $b = ColorMath::brightness($hex);

            if ($b > $lightestBrightness) {
                $lightestBrightness = $b;
                $lightestHex = $hex;
            }

            if ($b < $darkestBrightness) {
                $darkestBrightness = $b;
                $darkestHex = $hex;
            }
        }

        $lightestDrop = ColorDrop::fromValue($lightestHex, $rawPalette);
        $darkestDrop = ColorDrop::fromValue($darkestHex, $rawPalette);
        $paletteMap['lightest'] = $lightestDrop;
        $paletteMap['darkest'] = $darkestDrop;

        if ($lightestDrop !== null) {
            $entries[] = ['key' => 'lightest', 'hex' => $lightestDrop->hex, 'rgb' => $lightestDrop->rgb];
        }

        if ($darkestDrop !== null) {
            $entries[] = ['key' => 'darkest', 'hex' => $darkestDrop->hex, 'rgb' => $darkestDrop->rgb];
        }

        $this->palette = $paletteMap;
        $this->palette_entries = $entries;

        $pageTextRaw = $settings['page_text_color'] ?? ['palette' => 'foreground'];
        $this->text_color = ColorDrop::fromValue($pageTextRaw, $rawPalette)
            ?? ColorDrop::fromValue('#111827', $rawPalette);
    }
}
