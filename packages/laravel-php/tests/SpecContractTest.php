<?php

namespace PagekitStudio\Tests;

use PagekitStudio\Data\PatchOutcome;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Themes\ThemeManifest;
use PHPUnit\Framework\TestCase;

final class SpecContractTest extends TestCase
{
    private function fixture(string $name): array
    {
        $path = dirname(__DIR__, 3)."/spec/fixtures/{$name}";
        $raw = file_get_contents($path);
        $this->assertNotFalse($raw, "Failed to read fixture {$name}");

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    public function test_patch_engine_roundtrips_spec_fixture(): void
    {
        $fixture = $this->fixture('patch-ops.roundtrip.json');
        $engine = new PatchEngine;

        $outcome = $engine->apply($fixture['base_page'], $fixture['ops']);

        $this->assertInstanceOf(PatchOutcome::class, $outcome);
        $this->assertSame($fixture['expected_order'], $outcome->content['order']);
        $this->assertSame(
            $fixture['expected_heading'],
            $outcome->content['sections']['hero_1']['settings']['heading'],
        );
        $this->assertSame(
            $fixture['expected_block_disabled'],
            $outcome->content['sections']['hero_1']['blocks']['group_1']['blocks']['cta_1']['disabled'],
        );
        $this->assertSame(
            'Get started',
            $outcome->content['sections']['hero_1']['blocks']['group_1']['blocks']['cta_1']['settings']['label'],
        );

        // Inverse ops restore the original empty page
        $reverted = $engine->apply($outcome->content, $outcome->inverseOps);
        $this->assertSame($fixture['base_page'], $reverted->content);
    }

    public function test_rich_text_sanitizer_blocks_spec_security_payloads(): void
    {
        $fixture = $this->fixture('security.sanitization.json');
        $sanitizer = new RichTextSanitizer(new UrlSettingValidator);

        foreach ($fixture['html_payloads'] as $case) {
            $cleaned = $sanitizer->sanitize($case['input']);

            foreach ($case['must_not_contain'] as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $cleaned);
            }
        }
    }

    public function test_theme_manifest_schema_and_fixtures_match_contract(): void
    {
        $schemaPath = dirname(__DIR__, 3).'/spec/theme.schema.json';
        $schemaRaw = file_get_contents($schemaPath);
        $this->assertNotFalse($schemaRaw);

        /** @var array<string, mixed> $schema */
        $schema = json_decode($schemaRaw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('https://pagekit-studio.dev/spec/theme.schema.json', $schema['$id'] ?? null);

        $valid = $this->fixture('theme.valid.json');
        $this->assertSame([], ThemeManifest::validate($valid));

        $manifest = ThemeManifest::fromArray($valid);
        $this->assertSame('Bricknet', $manifest->name);
        $this->assertSame('--theme-', $manifest->tokens->prefix());
        $this->assertSame('snippets/theme-styles', $manifest->tokensDerive);
        $this->assertSame('link', $manifest->assetDelivery);
        $this->assertCount(1, $manifest->assetStyles);
        $this->assertCount(1, $manifest->assetScripts);
        $this->assertTrue($manifest->lintTokenPrefix);
        $this->assertFalse($manifest->lintInlineScripts);

        $invalid = $this->fixture('theme.invalid.json');

        foreach ($invalid['cases'] as $case) {
            $issues = ThemeManifest::validate($case['manifest']);
            $rules = array_map(static fn ($issue): string => $issue->rule, $issues);

            foreach ($case['expected_rules'] as $expectedRule) {
                $this->assertContains(
                    $expectedRule,
                    $rules,
                    "Expected theme.invalid.json case '{$case['name']}' to report rule '{$expectedRule}'.",
                );
            }
        }
    }
}
