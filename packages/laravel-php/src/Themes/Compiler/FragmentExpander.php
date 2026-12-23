<?php

namespace PagekitStudio\Laravel\Themes\Compiler;

final class FragmentExpander
{
    /**
     * Expand all `{ "$include": "fragments/<name>", "omit"?: [...], "defaults"?: {...} }` entries
     * inside a settings list, enforcing cycle detection and duplicate setting ID errors.
     *
     * @param  array<int, mixed>  $rawSettings
     * @param  array<string, array<int, mixed>>  $fragments  Map of fragment key (e.g. 'section-appearance') -> raw settings list
     * @param  list<string>  $stack
     * @return list<array<string, mixed>>
     */
    public function expand(
        array $rawSettings,
        array $fragments,
        string $sourceFile,
        array $stack = [],
    ): array {
        $expanded = [];
        $seenIds = [];

        foreach ($rawSettings as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            if (is_string($entry['$include'] ?? null)) {
                $ref = trim($entry['$include']);
                $fragmentKey = $this->normaliseFragmentKey($ref);

                if (in_array($fragmentKey, $stack, true)) {
                    $chain = implode(' -> ', [...$stack, $fragmentKey]);

                    throw new ThemeCompileException(
                        message: "Circular fragment include detected: {$chain}.",
                        sourceFile: $sourceFile,
                        rule: 'fragment_cycle',
                    );
                }

                if (! array_key_exists($fragmentKey, $fragments)) {
                    throw new ThemeCompileException(
                        message: "Referenced fragment '{$ref}' does not exist.",
                        sourceFile: $sourceFile,
                        rule: 'fragment_missing',
                    );
                }

                $omit = is_array($entry['omit'] ?? null)
                    ? array_values(array_filter($entry['omit'], 'is_string'))
                    : [];
                $defaults = is_array($entry['defaults'] ?? null) ? $entry['defaults'] : [];
                $groupOverride = is_string($entry['group'] ?? null) && $entry['group'] !== '' ? $entry['group'] : null;

                $nested = $this->expand(
                    $fragments[$fragmentKey],
                    $fragments,
                    "fragments/{$fragmentKey}.json",
                    [...$stack, $fragmentKey],
                );

                foreach ($nested as $setting) {
                    $id = is_string($setting['id'] ?? null) ? $setting['id'] : null;

                    if ($id !== null && in_array($id, $omit, true)) {
                        continue;
                    }

                    if ($id !== null && array_key_exists($id, $defaults)) {
                        $setting['default'] = $defaults[$id];
                    }

                    if ($groupOverride !== null && ! isset($setting['group'])) {
                        $setting['group'] = $groupOverride;
                    }

                    $this->appendUnique($expanded, $seenIds, $setting, $sourceFile);
                }

                continue;
            }

            $this->appendUnique($expanded, $seenIds, $entry, $sourceFile);
        }

        return $expanded;
    }

    /**
     * @param  list<array<string, mixed>>  $expanded
     * @param  array<string, true>  $seenIds
     * @param  array<string, mixed>  $setting
     */
    private function appendUnique(array &$expanded, array &$seenIds, array $setting, string $sourceFile): void
    {
        $id = is_string($setting['id'] ?? null) && $setting['id'] !== '' ? $setting['id'] : null;
        $type = is_string($setting['type'] ?? null) ? $setting['type'] : '';

        if ($id !== null && ! in_array($type, ['header', 'paragraph'], true)) {
            if (isset($seenIds[$id])) {
                throw new ThemeCompileException(
                    message: "Duplicate setting ID '{$id}' after expanding fragments.",
                    sourceFile: $sourceFile,
                    rule: 'fragment_duplicate_id',
                );
            }
            $seenIds[$id] = true;
        }

        $expanded[] = $setting;
    }

    private function normaliseFragmentKey(string $ref): string
    {
        $clean = ltrim(str_replace('\\', '/', $ref), '/');

        if (str_starts_with($clean, 'fragments/')) {
            $clean = substr($clean, strlen('fragments/'));
        }

        if (str_ends_with($clean, '.json')) {
            $clean = substr($clean, 0, -strlen('.json'));
        }

        return $clean;
    }
}
