<?php

namespace PagekitStudio\Laravel\Documents;

use PagekitStudio\Laravel\Data\PatchOutcome;
use Illuminate\Support\Str;
use PagekitStudio\Laravel\Exceptions\DocumentPatchException;

class PatchEngine
{
    /**
     * Atomically apply a list of patch operations to a Document Schema v2.0 array
     * and compute inverse operations for undo/redo.
     *
     * @param  array<string, mixed>  $document
     * @param  array<int, array<string, mixed>>  $ops
     */
    public function apply(array $document, array $ops): PatchOutcome
    {
        $working = $document;
        $applied = [];
        $inverses = [];

        foreach ($ops as $index => $op) {
            if (! is_string($op['op'] ?? null)) {
                throw new DocumentPatchException("Operation at index {$index} is missing a valid 'op' field.");
            }

            $opName = $op['op'];

            $inverse = match ($opName) {
                'add_section' => $this->applyAddSection($working, $op),
                'add_block' => $this->applyAddBlock($working, $op),
                'set' => $this->applySet($working, $op),
                'move' => $this->applyMove($working, $op),
                'remove' => $this->applyRemove($working, $op),
                'toggle_disabled' => $this->applyToggleDisabled($working, $op),
                'replace_all' => $this->applyReplaceAll($working, $op),
                default => throw new DocumentPatchException("Unsupported patch operation '{$opName}' at index {$index}."),
            };

            $applied[] = $op;
            array_unshift($inverses, $inverse);
        }

        return new PatchOutcome(
            content: $working,
            appliedOps: $applied,
            inverseOps: $inverses,
        );
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyAddSection(array &$doc, array $op): array
    {
        $type = $op['type'] ?? null;

        if (! is_string($type) || trim($type) === '') {
            throw new DocumentPatchException('add_section requires a non-empty string type.');
        }

        $sections = is_array($doc['sections'] ?? null) ? $doc['sections'] : [];
        $order = is_array($doc['order'] ?? null) ? array_values($doc['order']) : [];

        $id = is_string($op['id'] ?? null) && $op['id'] !== ''
            ? $op['id']
            : $this->generateUniqueId($type, array_keys($sections));

        if (preg_match(DocumentSchema::NODE_ID_PATTERN, $id) !== 1) {
            throw new DocumentPatchException("Invalid section ID '{$id}'.");
        }

        if (array_key_exists($id, $sections)) {
            throw new DocumentPatchException("Section ID '{$id}' already exists.");
        }

        $section = [
            'type' => $type,
            'settings' => is_array($op['settings'] ?? null) ? $op['settings'] : [],
        ];

        if (array_key_exists('disabled', $op)) {
            $section['disabled'] = (bool) $op['disabled'];
        }

        if (is_array($op['blocks'] ?? null)) {
            $section['blocks'] = $op['blocks'];
            $section['block_order'] = is_array($op['block_order'] ?? null)
                ? array_values($op['block_order'])
                : array_keys($op['blocks']);
        }

        $sections[$id] = $section;
        $order = $this->insertIntoOrder($order, $id, $op);

        $doc['sections'] = $sections;
        $doc['order'] = $order;

        return [
            'op' => 'remove',
            'section' => $id,
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyAddBlock(array &$doc, array $op): array
    {
        $sectionId = $op['section'] ?? null;
        $type = $op['type'] ?? null;

        if (! is_string($sectionId) || ! isset($doc['sections'][$sectionId]) || ! is_array($doc['sections'][$sectionId])) {
            throw new DocumentPatchException("Target section '{$sectionId}' not found for add_block.");
        }

        if (! is_string($type) || trim($type) === '') {
            throw new DocumentPatchException('add_block requires a non-empty string type.');
        }

        $section = $doc['sections'][$sectionId];
        $blocks = is_array($section['blocks'] ?? null) ? $section['blocks'] : [];
        $blockOrder = is_array($section['block_order'] ?? null) ? array_values($section['block_order']) : [];

        $id = is_string($op['id'] ?? null) && $op['id'] !== ''
            ? $op['id']
            : $this->generateUniqueId($type, array_keys($blocks));

        if (preg_match(DocumentSchema::NODE_ID_PATTERN, $id) !== 1) {
            throw new DocumentPatchException("Invalid block ID '{$id}'.");
        }

        if (array_key_exists($id, $blocks)) {
            throw new DocumentPatchException("Block ID '{$id}' already exists in section '{$sectionId}'.");
        }

        $block = [
            'type' => $type,
            'settings' => is_array($op['settings'] ?? null) ? $op['settings'] : [],
        ];

        if (array_key_exists('disabled', $op)) {
            $block['disabled'] = (bool) $op['disabled'];
        }

        $blocks[$id] = $block;
        $blockOrder = $this->insertIntoOrder($blockOrder, $id, $op);

        $section['blocks'] = $blocks;
        $section['block_order'] = $blockOrder;
        $doc['sections'][$sectionId] = $section;

        return [
            'op' => 'remove',
            'section' => $sectionId,
            'block' => $id,
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applySet(array &$doc, array $op): array
    {
        $path = $op['path'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, '/')) {
            throw new DocumentPatchException('set requires a JSON Pointer path starting with "/".');
        }

        if (! array_key_exists('value', $op)) {
            throw new DocumentPatchException('set requires a value field.');
        }

        $segments = array_map(
            static fn (string $seg): string => str_replace(['~1', '~0'], ['/', '~'], $seg),
            explode('/', ltrim($path, '/')),
        );

        if ($segments[0] === '') {
            throw new DocumentPatchException("Invalid set path '{$path}'.");
        }

        $cursor = &$doc;
        $lastIndex = count($segments) - 1;

        for ($i = 0; $i < $lastIndex; $i++) {
            $segment = $segments[$i];

            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                throw new DocumentPatchException("Path '{$path}' does not resolve at segment '{$segment}'.");
            }

            $cursor = &$cursor[$segment];
        }

        if (! is_array($cursor)) {
            throw new DocumentPatchException("Cannot set property on non-array target at '{$path}'.");
        }

        $leaf = $segments[$lastIndex];
        $hadPrevious = array_key_exists($leaf, $cursor);
        $previousValue = $hadPrevious ? $cursor[$leaf] : null;

        if ($op['value'] === null && array_key_exists('unset_on_null', $op) && $op['unset_on_null'] === true) {
            unset($cursor[$leaf]);
        } else {
            $cursor[$leaf] = $op['value'];
        }

        return [
            'op' => 'set',
            'path' => $path,
            'value' => $previousValue,
            'unset_on_null' => ! $hadPrevious,
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyMove(array &$doc, array $op): array
    {
        $sectionId = $op['section'] ?? null;

        if (! is_string($sectionId) || ! isset($doc['sections'][$sectionId])) {
            throw new DocumentPatchException("Section '{$sectionId}' not found for move.");
        }

        if (is_string($op['block'] ?? null)) {
            $blockId = $op['block'];
            $blockOrder = is_array($doc['sections'][$sectionId]['block_order'] ?? null)
                ? array_values($doc['sections'][$sectionId]['block_order'])
                : [];
            $oldIndex = array_search($blockId, $blockOrder, true);

            if ($oldIndex === false) {
                throw new DocumentPatchException("Block '{$blockId}' not found in section '{$sectionId}'.");
            }

            $without = array_values(array_filter($blockOrder, static fn (string $id): bool => $id !== $blockId));
            $doc['sections'][$sectionId]['block_order'] = $this->insertIntoOrder($without, $blockId, $op);

            return [
                'op' => 'move',
                'section' => $sectionId,
                'block' => $blockId,
                'index' => (int) $oldIndex,
            ];
        }

        $order = is_array($doc['order'] ?? null) ? array_values($doc['order']) : [];
        $oldIndex = array_search($sectionId, $order, true);

        if ($oldIndex === false) {
            throw new DocumentPatchException("Section '{$sectionId}' not found in order.");
        }

        $without = array_values(array_filter($order, static fn (string $id): bool => $id !== $sectionId));
        $doc['order'] = $this->insertIntoOrder($without, $sectionId, $op);

        return [
            'op' => 'move',
            'section' => $sectionId,
            'index' => (int) $oldIndex,
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyRemove(array &$doc, array $op): array
    {
        $sectionId = $op['section'] ?? null;

        if (! is_string($sectionId) || ! isset($doc['sections'][$sectionId]) || ! is_array($doc['sections'][$sectionId])) {
            throw new DocumentPatchException("Section '{$sectionId}' not found for remove.");
        }

        if (is_string($op['block'] ?? null)) {
            $blockId = $op['block'];
            $blocks = is_array($doc['sections'][$sectionId]['blocks'] ?? null) ? $doc['sections'][$sectionId]['blocks'] : [];
            $blockOrder = is_array($doc['sections'][$sectionId]['block_order'] ?? null) ? array_values($doc['sections'][$sectionId]['block_order']) : [];

            if (! array_key_exists($blockId, $blocks)) {
                throw new DocumentPatchException("Block '{$blockId}' not found in section '{$sectionId}'.");
            }

            $oldIndex = array_search($blockId, $blockOrder, true);
            $removedBlock = $blocks[$blockId];

            unset($blocks[$blockId]);
            $blockOrder = array_values(array_filter($blockOrder, static fn (string $id): bool => $id !== $blockId));

            $doc['sections'][$sectionId]['blocks'] = $blocks;
            $doc['sections'][$sectionId]['block_order'] = $blockOrder;

            $inverse = [
                'op' => 'add_block',
                'section' => $sectionId,
                'id' => $blockId,
                'type' => $removedBlock['type'],
                'settings' => $removedBlock['settings'] ?? [],
                'index' => is_int($oldIndex) ? $oldIndex : count($blockOrder),
            ];

            if (array_key_exists('disabled', $removedBlock)) {
                $inverse['disabled'] = (bool) $removedBlock['disabled'];
            }

            return $inverse;
        }

        $order = is_array($doc['order'] ?? null) ? array_values($doc['order']) : [];
        $oldIndex = array_search($sectionId, $order, true);
        $removedSection = $doc['sections'][$sectionId];

        unset($doc['sections'][$sectionId]);
        $doc['order'] = array_values(array_filter($order, static fn (string $id): bool => $id !== $sectionId));

        $inverse = [
            'op' => 'add_section',
            'id' => $sectionId,
            'type' => $removedSection['type'],
            'settings' => $removedSection['settings'] ?? [],
            'index' => is_int($oldIndex) ? $oldIndex : count($doc['order']),
        ];

        if (array_key_exists('disabled', $removedSection)) {
            $inverse['disabled'] = (bool) $removedSection['disabled'];
        }

        if (is_array($removedSection['blocks'] ?? null)) {
            $inverse['blocks'] = $removedSection['blocks'];
            $inverse['block_order'] = $removedSection['block_order'] ?? array_keys($removedSection['blocks']);
        }

        return $inverse;
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyToggleDisabled(array &$doc, array $op): array
    {
        $sectionId = $op['section'] ?? null;

        if (! is_string($sectionId) || ! isset($doc['sections'][$sectionId]) || ! is_array($doc['sections'][$sectionId])) {
            throw new DocumentPatchException("Section '{$sectionId}' not found for toggle_disabled.");
        }

        if (! array_key_exists('disabled', $op) || ! is_bool($op['disabled'])) {
            throw new DocumentPatchException('toggle_disabled requires a boolean disabled flag.');
        }

        if (is_string($op['block'] ?? null)) {
            $blockId = $op['block'];

            if (! isset($doc['sections'][$sectionId]['blocks'][$blockId])) {
                throw new DocumentPatchException("Block '{$blockId}' not found in section '{$sectionId}'.");
            }

            $previous = (bool) ($doc['sections'][$sectionId]['blocks'][$blockId]['disabled'] ?? false);
            $doc['sections'][$sectionId]['blocks'][$blockId]['disabled'] = $op['disabled'];

            return [
                'op' => 'toggle_disabled',
                'section' => $sectionId,
                'block' => $blockId,
                'disabled' => $previous,
            ];
        }

        $previous = (bool) ($doc['sections'][$sectionId]['disabled'] ?? false);
        $doc['sections'][$sectionId]['disabled'] = $op['disabled'];

        return [
            'op' => 'toggle_disabled',
            'section' => $sectionId,
            'disabled' => $previous,
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function applyReplaceAll(array &$doc, array $op): array
    {
        if (! is_array($op['document'] ?? null)) {
            throw new DocumentPatchException('replace_all requires a document object.');
        }

        $previous = $doc;
        $nextDoc = [];

        foreach ($op['document'] as $key => $value) {
            $nextDoc[(string) $key] = $value;
        }

        $doc = $nextDoc;

        return [
            'op' => 'replace_all',
            'document' => $previous,
        ];
    }

    /**
     * Insert an ID into an order list using after, before, index, or append semantics.
     *
     * @param  array<int, string>  $order
     * @param  array<string, mixed>  $op
     * @return array<int, string>
     */
    private function insertIntoOrder(array $order, string $id, array $op): array
    {
        if (isset($op['after']) && is_string($op['after'])) {
            $pos = array_search($op['after'], $order, true);

            if ($pos === false) {
                throw new DocumentPatchException("Anchor ID '{$op['after']}' not found for 'after'.");
            }

            array_splice($order, (int) $pos + 1, 0, [$id]);

            return $order;
        }

        if (isset($op['before']) && is_string($op['before'])) {
            $pos = array_search($op['before'], $order, true);

            if ($pos === false) {
                throw new DocumentPatchException("Anchor ID '{$op['before']}' not found for 'before'.");
            }

            array_splice($order, (int) $pos, 0, [$id]);

            return $order;
        }

        if (isset($op['index']) && is_int($op['index'])) {
            $clamped = max(0, min($op['index'], count($order)));
            array_splice($order, $clamped, 0, [$id]);

            return $order;
        }

        $order[] = $id;

        return $order;
    }

    /**
     * Generate a short, stable alphanumeric ID unique within the given keys.
     *
     * @param  array<int, int|string>  $existingKeys
     */
    private function generateUniqueId(string $prefix, array $existingKeys): string
    {
        $slug = Str::slug($prefix, '_');
        $base = $slug !== '' ? substr($slug, 0, 24) : 'node';
        $counter = 1;

        while (in_array("{$base}_{$counter}", $existingKeys, true)) {
            $counter++;
        }

        return "{$base}_{$counter}";
    }
}
