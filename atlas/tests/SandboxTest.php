<?php

declare(strict_types=1);

use function Atlas\Sandbox\clear_safe_mode;
use function Atlas\Sandbox\crash_info;
use function Atlas\Sandbox\crash_marker;
use function Atlas\Sandbox\dir;
use function Atlas\Sandbox\disable;
use function Atlas\Sandbox\enable;
use function Atlas\Sandbox\files;
use function Atlas\Sandbox\handle_shutdown;
use function Atlas\Sandbox\is_safe_mode;
use function Atlas\Sandbox\load;
use function Atlas\Sandbox\load_file;
use function Atlas\Sandbox\prepare_dir;

final class SandboxTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        prepare_dir();
    }

    public function tear_down(): void
    {
        try {
            foreach (scandir(dir()) ?: [] as $name) {
                if (is_file(dir() . $name) && !in_array($name, ['index.php', '.htaccess'], true)) {
                    unlink(dir() . $name);
                }
            }
        } finally {
            parent::tear_down();
        }
    }

    public function test_output_printed_by_a_sandbox_file_is_discarded(): void
    {
        file_put_contents(dir() . 'printer.php', '<?php echo "LEAK";');
        ob_start();
        load_file(dir() . 'printer.php');
        $this->assertSame('', ob_get_clean());
        $this->assertFalse(is_safe_mode());
    }

    public function test_a_file_that_leaves_a_buffer_open_does_not_eat_outer_output(): void
    {
        file_put_contents(dir() . 'opener.php', '<?php ob_start(); echo "inner";');
        ob_start();
        echo 'outer-before;';
        load_file(dir() . 'opener.php');
        echo 'outer-after';
        $this->assertSame('outer-before;outer-after', ob_get_clean());
    }

    public function test_throwing_file_arms_safe_mode_and_names_the_file(): void
    {
        file_put_contents(dir() . 'thrower.php', '<?php throw new Exception("nope");');
        load_file(dir() . 'thrower.php');
        $this->assertTrue(is_safe_mode());
        $info = crash_info();
        $this->assertStringEndsWith('thrower.php', $info['file']);
        $this->assertSame('nope', $info['message']);
    }

    public function test_fatal_during_load_arms_safe_mode_via_shutdown_handler(): void
    {
        handle_shutdown(dir() . 'fatal.php', ['type' => E_ERROR, 'message' => 'Cannot redeclare x()', 'file' => 'fatal.php', 'line' => 3]);
        $this->assertTrue(is_safe_mode());
        $this->assertSame('Cannot redeclare x()', crash_info()['message']);
        $this->assertStringEndsWith('fatal.php', crash_info()['file']);
    }

    public function test_runtime_fatal_in_a_sandbox_file_arms_safe_mode(): void
    {
        // Loaded fine, then fataled later in the request (for example inside an init hook).
        handle_shutdown(null, ['type' => E_ERROR, 'message' => 'Call to undefined function nope()', 'file' => dir() . 'runtime.php', 'line' => 4]);
        $this->assertTrue(is_safe_mode());
        $this->assertSame('runtime.php', crash_info()['file']);
    }

    public function test_uncaught_exception_from_a_sandbox_file_arms_safe_mode(): void
    {
        $message = 'Uncaught Exception: boom in ' . dir() . 'thrower2.php:7' . "\nStack trace:\n#0 {main}";
        handle_shutdown(null, ['type' => E_ERROR, 'message' => $message, 'file' => '/var/www/html/wp-includes/class-wp-hook.php', 'line' => 324]);
        $this->assertTrue(is_safe_mode());
        $this->assertSame('thrower2.php', crash_info()['file']);
    }

    public function test_missing_file_at_load_is_skipped_without_safe_mode(): void
    {
        // Deleted or disabled between listing and loading.
        load_file(dir() . 'gone-' . getmypid() . '.php');
        $this->assertFalse(is_safe_mode());
    }

    public function test_disabling_an_already_disabled_file_succeeds(): void
    {
        file_put_contents(dir() . 'twice.php.disabled', '<?php');
        $this->assertTrue(disable('twice.php'));
    }

    public function test_shutdown_after_loading_finished_does_nothing(): void
    {
        handle_shutdown(null, ['type' => E_ERROR, 'message' => 'elsewhere', 'file' => 'x', 'line' => 1]);
        $this->assertFalse(is_safe_mode());
    }

    public function test_exit_during_load_arms_safe_mode_with_plain_message(): void
    {
        // PHP stopped while a sandbox file was loading, but the last error is not fatal: exit() or die().
        handle_shutdown(dir() . 'exiter.php', ['type' => E_WARNING, 'message' => 'just a warning', 'file' => 'x', 'line' => 1]);
        $this->assertTrue(is_safe_mode());
        $this->assertStringContainsString('stopped PHP while loading', crash_info()['message']);
    }

    public function test_safe_mode_skips_all_files(): void
    {
        file_put_contents(crash_marker(), '{}');
        file_put_contents(dir() . 'marker.php', '<?php define("ATLAS_TEST_LOADED", true);');
        load();
        $this->assertFalse(defined('ATLAS_TEST_LOADED'));
    }

    public function test_load_runs_enabled_files_only(): void
    {
        file_put_contents(dir() . 'on.php', '<?php $GLOBALS["atlas_test_on"] = true;');
        file_put_contents(dir() . 'off.php.disabled', '<?php $GLOBALS["atlas_test_off"] = true;');
        load();
        $this->assertTrue($GLOBALS['atlas_test_on'] ?? false);
        $this->assertFalse($GLOBALS['atlas_test_off'] ?? false);
    }

    public function test_clear_safe_mode_removes_marker(): void
    {
        file_put_contents(crash_marker(), '{}');
        clear_safe_mode();
        $this->assertFalse(is_safe_mode());
    }

    public function test_disable_renames_and_enable_restores(): void
    {
        file_put_contents(dir() . 'a.php', '<?php');
        $this->assertTrue(disable('a.php'));
        $this->assertFileExists(dir() . 'a.php.disabled');
        $this->assertSame([['name' => 'a.php', 'enabled' => false]], files());
        $this->assertTrue(enable('a.php'));
        $this->assertFileExists(dir() . 'a.php');
        $this->assertSame([['name' => 'a.php', 'enabled' => true]], files());
    }

    public function test_disable_missing_file_is_an_error(): void
    {
        $this->assertSame('atlas_sandbox_file_not_found', disable('nope.php')->get_error_code());
    }

    public function test_sandbox_folder_blocks_web_access(): void
    {
        $this->assertStringContainsString('Require all denied', file_get_contents(dir() . '.htaccess'));
    }

    public function test_sandbox_ability_refuses_paths(): void
    {
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $r = wp_get_ability('atlas/disable-sandbox-file')->execute(['name' => '../x.php']);
        $this->assertSame('atlas_path_invalid', $r->get_error_code());
    }

    public function test_sandbox_abilities_toggle_a_file(): void
    {
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        file_put_contents(dir() . 'b.php', '<?php');
        $this->assertSame(['name' => 'b.php', 'enabled' => false], wp_get_ability('atlas/disable-sandbox-file')->execute(['name' => 'b.php']));
        $this->assertSame(['name' => 'b.php', 'enabled' => true], wp_get_ability('atlas/enable-sandbox-file')->execute(['name' => 'b.php']));
    }
}
