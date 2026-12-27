<?php

namespace PagekitStudio\Tests;

use PagekitStudio\Data\PatchOutcome;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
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
}
