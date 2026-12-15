<?php

declare(strict_types=1);

final class InstructionsTest extends WP_UnitTestCase
{
    public function test_team_instructions_round_trip_and_strip_tags(): void
    {
        $this->assertSame('', \Atlas\Instructions\get_team());
        \Atlas\Instructions\set_team("Always use British spelling.\n<script>alert(1)</script>Ask before deleting.");
        $team = \Atlas\Instructions\get_team();
        $this->assertStringContainsString('Always use British spelling.', $team);
        $this->assertStringContainsString('Ask before deleting.', $team);
        $this->assertStringNotContainsString('<script>', $team);
    }

    public function test_for_agent_has_base_and_team_text(): void
    {
        $this->assertStringNotContainsString('Team instructions:', \Atlas\Instructions\for_agent());
        \Atlas\Instructions\set_team('Never touch the footer.');
        $text = \Atlas\Instructions\for_agent();
        $this->assertStringContainsString('atlas-sandbox', $text);
        $this->assertStringContainsString("Team instructions:\nNever touch the footer.", $text);
    }

    public function test_base_text_carries_the_sandbox_hook_and_content_copy_rules(): void
    {
        $text = \Atlas\Instructions\for_agent();
        $this->assertStringContainsString('plugins_loaded', $text);
        $this->assertStringContainsString('post_content', $text);
    }

    public function test_initialize_result_array_gets_instructions(): void
    {
        $r = \Atlas\Instructions\add_to_initialize(['protocolVersion' => 'x']);
        $this->assertSame('x', $r['protocolVersion']);
        $this->assertStringContainsString('atlas/agent-context', $r['instructions']);
        $this->assertStringContainsString('atlas-sandbox', $r['instructions']);
    }

    public function test_initialize_result_object_gets_instructions(): void
    {
        $o = new stdClass();
        $o->protocolVersion = 'x';
        $r = \Atlas\Instructions\add_to_initialize($o);
        $this->assertSame('x', $r->protocolVersion);
        $this->assertStringContainsString('atlas/agent-context', $r->instructions);
    }

    public function test_record_result_is_rebuilt_through_the_schema_not_mutated(): void
    {
        $record = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['protocolVersion' => 'x'];
            }
        };
        $schema = new class {
            public function fromArray(string $class, array $data): array
            {
                return $data;
            }
        };
        $r = \Atlas\Instructions\add_to_initialize($record, null, $schema);
        $this->assertSame('x', $r['protocolVersion']);
        $this->assertStringContainsString('atlas/agent-context', $r['instructions']);
    }

    public function test_record_result_without_a_schema_passes_through_unchanged(): void
    {
        $record = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return [];
            }
        };
        $this->assertSame($record, \Atlas\Instructions\add_to_initialize($record));
    }

    public function test_other_result_types_pass_through(): void
    {
        $this->assertSame('plain', \Atlas\Instructions\add_to_initialize('plain'));
    }

    public function test_agent_context_uses_the_same_text(): void
    {
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        \Atlas\Instructions\set_team('Team rule X.');
        $r = wp_get_ability('atlas/agent-context')->execute([]);
        $this->assertSame(\Atlas\Instructions\for_agent(), $r['instructions']);
    }
}
