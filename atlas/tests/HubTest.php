<?php

declare(strict_types=1);

use function Atlas\Hub\filter_args;
use function Atlas\Hub\is_enabled;
use function Atlas\Hub\rows;
use function Atlas\Hub\rules;
use function Atlas\Hub\save;

final class HubTest extends WP_UnitTestCase
{
    public function tear_down(): void
    {
        delete_option(\Atlas\Hub\OPTION_RULES);
        parent::tear_down();
    }

    private function args(): array
    {
        return [
            'label' => 'X',
            'description' => 'X',
            'category' => 'site',
            'execute_callback' => static fn($input = null) => ['seen' => $input],
            'permission_callback' => '__return_true',
            'meta' => ['show_in_rest' => true],
        ];
    }

    public function test_defaults_atlas_on_others_off(): void
    {
        $this->assertTrue(is_enabled('atlas/read-file'));
        $this->assertFalse(is_enabled('yoast/get-score'));
    }

    public function test_locked_ability_cannot_be_switched_off(): void
    {
        save(['atlas/agent-context'], []);
        $this->assertTrue(is_enabled('atlas/agent-context'));
        $this->assertArrayNotHasKey('atlas/agent-context', rules());
    }

    public function test_save_stores_only_differences_from_default(): void
    {
        save(['atlas/read-file', 'yoast/get-score', 'woo/list-orders'], ['atlas/read-file', 'yoast/get-score']);
        $this->assertSame(['yoast/get-score' => true], rules());
        save(['atlas/read-file'], []);
        $this->assertSame(['yoast/get-score' => true, 'atlas/read-file' => false], rules());
    }

    public function test_save_ignores_invalid_and_adapter_names(): void
    {
        save(['Bad Name', 'mcp-adapter/execute-ability'], ['Bad Name', 'mcp-adapter/execute-ability']);
        $this->assertSame([], rules());
    }

    public function test_other_plugin_ability_is_untouched_until_enabled(): void
    {
        $args = $this->args();
        $this->assertSame($args, filter_args($args, 'yoast/get-score'));
    }

    public function test_enabled_other_plugin_ability_becomes_public_tool_and_is_audited(): void
    {
        save(['yoast/get-score'], ['yoast/get-score']);
        $out = filter_args($this->args(), 'yoast/get-score');
        $this->assertTrue($out['meta']['mcp']['public']);
        $this->assertSame('tool', $out['meta']['mcp']['type']);
        $this->assertTrue($out['meta']['show_in_rest']);
        $this->assertSame('__return_true', $out['permission_callback']);

        \Atlas\Audit\install();
        $this->assertSame(['seen' => ['a' => 1]], ($out['execute_callback'])(['a' => 1]));
        $this->assertSame('yoast/get-score', \Atlas\Audit\query()['rows'][0]['ability']);
    }

    public function test_enabled_ability_keeps_its_own_mcp_type(): void
    {
        save(['yoast/guide'], ['yoast/guide']);
        $args = $this->args();
        $args['meta']['mcp'] = ['type' => 'resource'];
        $this->assertSame('resource', filter_args($args, 'yoast/guide')['meta']['mcp']['type']);
    }

    public function test_disabled_atlas_ability_is_hidden_from_mcp(): void
    {
        save(['atlas/read-file'], []);
        $this->assertFalse(filter_args($this->args(), 'atlas/read-file')['meta']['mcp']['public']);
    }

    public function test_adapter_abilities_are_never_changed(): void
    {
        $args = $this->args();
        $this->assertSame($args, filter_args($args, 'mcp-adapter/execute-ability'));
    }

    public function test_rows_group_by_prefix_with_atlas_first(): void
    {
        $groups = rows();
        $this->assertSame('atlas', array_key_first($groups));
        $names = array_column($groups['atlas'], 'name');
        $this->assertContains('atlas/agent-context', $names);
        foreach ($groups as $items) {
            foreach ($items as $row) {
                $this->assertStringStartsNotWith('mcp-adapter/', $row['name']);
            }
        }
    }
}
