<?php

declare(strict_types=1);

use function Atlas\Abilities\wp_cli_command;
use function Atlas\Abilities\wp_cli_command_reset;

final class CodeAbilitiesTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    public function tear_down(): void
    {
        try {
            wp_cli_command_reset();
        } finally {
            parent::tear_down();
        }
    }

    private function php(string $code): mixed
    {
        return wp_get_ability('atlas/execute-php')->execute(['code' => $code]);
    }

    public function test_execute_php_returns_output_and_value(): void
    {
        $r = $this->php('<?php echo "hi"; return get_option("blogname");');
        $this->assertSame(['hi', get_option('blogname'), null], [$r['output'], $r['return'], $r['error']]);
    }

    public function test_execute_php_works_without_open_tag(): void
    {
        $this->assertSame(4, $this->php('return 2 + 2;')['return']);
    }

    public function test_execute_php_returns_objects_as_text(): void
    {
        $r = $this->php('return new ArrayObject([1]);');
        $this->assertIsString($r['return']);
        $this->assertStringContainsString('ArrayObject', $r['return']);
    }

    public function test_execute_php_reports_thrown_error_without_failing_request(): void
    {
        $r = $this->php('echo "before"; throw new Exception("x");');
        $this->assertSame('x', $r['error']['message']);
        $this->assertSame('Exception', $r['error']['type']);
        $this->assertSame('before', $r['output']);
    }

    public function test_execute_php_parse_error_runs_nothing(): void
    {
        $r = $this->php('update_option("atlas_t", 1); echo');
        $this->assertWPError($r);
        $this->assertSame('atlas_php_parse_error', $r->get_error_code());
        $this->assertFalse(get_option('atlas_t'));
    }

    public function test_execute_php_is_marked_destructive_and_logs_full_code(): void
    {
        $this->assertTrue(wp_get_ability('atlas/execute-php')->get_meta()['annotations']['destructive']);
        $code = 'return "' . str_repeat('x', 3000) . '";';
        $this->php($code);
        $row = \Atlas\Audit\query(['ability' => 'atlas/execute-php'])['rows'][0];
        $this->assertStringContainsString(str_repeat('x', 3000), $row['input']);
    }

    public function test_wp_cli_command_respects_filter(): void
    {
        add_filter('atlas_wp_cli_command', static fn() => '/opt/wp');
        wp_cli_command_reset();
        $this->assertSame('/opt/wp', wp_cli_command());
    }

    public function test_run_wp_cli_returns_version(): void
    {
        if (wp_cli_command() === null) {
            $this->markTestSkipped('WP-CLI not available in this container.');
        }
        $r = wp_get_ability('atlas/run-wp-cli')->execute(['args' => ['core', 'version']]);
        $this->assertSame(0, $r['exit_code'], $r['stderr'] ?? '');
        $this->assertSame(get_bloginfo('version'), trim($r['stdout']));
        $this->assertFalse($r['timed_out']);
    }

    public function test_run_wp_cli_arguments_are_not_shell_interpreted(): void
    {
        if (wp_cli_command() === null) {
            $this->markTestSkipped('WP-CLI not available in this container.');
        }
        $marker = sys_get_temp_dir() . '/atlas-shell-' . wp_generate_password(6, false);
        wp_get_ability('atlas/run-wp-cli')->execute(['args' => ['eval', 'echo 1;', "; touch $marker"]]);
        $this->assertFileDoesNotExist($marker);
    }
}
