<?php

namespace PagekitStudio\Liquid\Drops;

use Closure;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Settings\Types\ListSettingType;
use PagekitStudio\Support\Color\ColorMath;
use PagekitStudio\Themes\TokenNamespace;

class ThemeDrop extends Drop
{
    /** @var array<string, mixed> */
    public readonly array $settings;

    /** @var array<string, mixed> */
    public readonly array $palette;

    /** @var list<array{key: string, hex: string, rgb: string}> */
    public readonly array $palette_entries;

    public readonly ?ColorDrop $text_color;

    public readonly string $token_prefix;

    /** @var array<string, string> */
    private readonly array $rawPaletteMap;

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $settingsSchema
     * @param  (Closure(string, array<string, string>): list<array<string, mixed>>)|null  $resolveListSource
     */
    public function __construct(
        public readonly string $id,
        public readonly string $version,
        public readonly string $digest,
        array $settings = [],
        array $settingsSchema = [],
        ?TokenNamespace $tokens = null,
        ?Closure $resolveListSource = null,
    ) {
        $namespace = $tokens ?? TokenNamespace::default();
        $this->token_prefix = $namespace->prefix();

        $rawPalette = $this->discoverPalette($settings, $settingsSchema);
        $this->rawPaletteMap = $rawPalette;
        $this->settings = $this->hydrateSettings($settings, $settingsSchema, $rawPalette, $namespace, $resolveListSource);

        $paletteMap = [];
        $entries = [];
        $lightestHex = null;
        $lightestBrightness = -1.0;
        $darkestHex = null;
        $darkestBrightness = 256.0;

        foreach ($rawPalette as $key => $hex) {
            $drop = ColorDrop::fromValue(['palette' => $key], $rawPalette, $namespace);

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

        if ($lightestHex !== null) {
            $lightestDrop = ColorDrop::fromValue($lightestHex, $rawPalette, $namespace);
            $paletteMap['lightest'] = $lightestDrop;

            if ($lightestDrop !== null) {
                $entries[] = ['key' => 'lightest', 'hex' => $lightestDrop->hex, 'rgb' => $lightestDrop->rgb];
            }
        }

        if ($darkestHex !== null) {
            $darkestDrop = ColorDrop::fromValue($darkestHex, $rawPalette, $namespace);
            $paletteMap['darkest'] = $darkestDrop;

            if ($darkestDrop !== null) {
                $entries[] = ['key' => 'darkest', 'hex' => $darkestDrop->hex, 'rgb' => $darkestDrop->rgb];
            }
        }

        $this->palette = $paletteMap;
        $this->palette_entries = $entries;
        $this->text_color = $this->discoverTextColor($settings, $settingsSchema, $rawPalette, $namespace);
    }

    /**
     * Return the raw `key => #hex` palette map discovered from the theme's settings.
     *
     * @return array<string, string>
     */
    public function rawPalette(): array
    {
        return $this->rawPaletteMap;
    }

    /**
     * Discover the theme's color palette by setting type (`color_palette`) rather than a hardcoded setting ID.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $settingsSchema
     * @return array<string, string>
     */
    private function discoverPalette(array $settings, array $settingsSchema): array
    {
        foreach ($this->iterateSettings($settingsSchema) as [$setting]) {
            if (($setting['type'] ?? null) !== 'color_palette') {
                continue;
            }

            $id = is_string($setting['id'] ?? null) ? $setting['id'] : null;

            if ($id !== null && is_array($settings[$id] ?? null)) {
                return $this->filterHexMap($settings[$id]);
            }

            if (is_array($setting['default'] ?? null)) {
                return $this->filterHexMap($setting['default']);
            }
        }

        // Fallback when constructed without a schema (e.g. unit tests): inspect for a palette map value.
        if ($settingsSchema === []) {
            foreach ($settings as $value) {
                if (is_array($value) && $value !== [] && ! array_is_list($value) && ! array_key_exists('palette', $value)) {
                    $filtered = $this->filterHexMap($value);

                    if ($filtered !== []) {
                        return $filtered;
                    }
                }
            }
        }

        return [];
    }

    /**
     * Discover the theme's default text color from schema metadata (`role: "text_color"` or
     * the first `palette_color` inside a typography group), falling back to the palette's
     * `foreground` entry when defined.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, string>  $rawPalette
     */
    private function discoverTextColor(
        array $settings,
        array $settingsSchema,
        array $rawPalette,
        TokenNamespace $namespace,
    ): ?ColorDrop {
        $roleMatch = null;
        $typographyMatch = null;

        foreach ($this->iterateSettings($settingsSchema) as [$setting, $groupId]) {
            if (($setting['type'] ?? null) !== 'palette_color') {
                continue;
            }

            $id = is_string($setting['id'] ?? null) ? $setting['id'] : null;

            if ($id === null) {
                continue;
            }

            $value = $settings[$id] ?? $setting['default'] ?? null;

            if (($setting['role'] ?? null) === 'text_color') {
                $roleMatch = $value;
                break;
            }

            if ($typographyMatch === null && $groupId === 'typography') {
                $typographyMatch = $value;
            }
        }

        $candidate = $roleMatch ?? $typographyMatch;

        if ($candidate !== null) {
            $drop = ColorDrop::fromValue($candidate, $rawPalette, $namespace);

            if ($drop !== null) {
                return $drop;
            }
        }

        if (isset($rawPalette['foreground'])) {
            return ColorDrop::fromValue(['palette' => 'foreground'], $rawPalette, $namespace);
        }

        return null;
    }

    /**
     * Hydrate palette colors and bound lists for Liquid access through theme.settings.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, string>  $rawPalette
     * @param  (Closure(string, array<string, string>): list<array<string, mixed>>)|null  $resolveListSource
     * @return array<string, mixed>
     */
    private function hydrateSettings(
        array $settings,
        array $settingsSchema,
        array $rawPalette,
        TokenNamespace $namespace,
        ?Closure $resolveListSource,
    ): array {
        foreach ($this->iterateSettings($settingsSchema) as [$setting]) {
            $id = $setting['id'] ?? null;
            $type = $setting['type'] ?? null;

            if (! is_string($id) || ! isset($settings[$id]) || $settings[$id] === '') {
                continue;
            }

            if ($type === 'list' && $resolveListSource !== null && is_array($settings[$id]) && ListSettingType::isDynamicSourceRef($settings[$id])) {
                $source = $settings[$id]['$source'];
                $source = is_string($source) ? trim($source) : '';
                $settings[$id] = $source !== '' ? $resolveListSource($source, $rawPalette) : [];
            }

            if ($type !== 'palette_color') {
                continue;
            }

            $drop = ColorDrop::fromValue($settings[$id], $rawPalette, $namespace);

            if ($drop !== null) {
                $settings[$id] = $drop;
            }
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settingsSchema
     * @return iterable<array{0: array<string, mixed>, 1: ?string}>
     */
    private function iterateSettings(array $settingsSchema): iterable
    {
        $groups = is_array($settingsSchema['groups'] ?? null)
            ? $settingsSchema['groups']
            : [$settingsSchema];

        foreach ($groups as $group) {
            if (! is_array($group) || ! is_array($group['settings'] ?? null)) {
                continue;
            }

            $groupId = is_string($group['id'] ?? null) ? $group['id'] : null;

            foreach ($group['settings'] as $setting) {
                if (is_array($setting)) {
                    yield [$setting, $groupId];
                }
            }
        }
    }

    /**
     * @param  array<mixed, mixed>  $map
     * @return array<string, string>
     */
    private function filterHexMap(array $map): array
    {
        $out = [];

        foreach ($map as $key => $hex) {
            if (is_string($key) && is_string($hex) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $hex) === 1) {
                $out[$key] = $hex;
            }
        }

        return $out;
    }
}
