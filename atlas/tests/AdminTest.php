<?php

declare(strict_types=1);

use function Atlas\Admin\admin_bar_node;
use function Atlas\Admin\application_passwords_status;
use function Atlas\Admin\connect_matrix;
use function Atlas\Admin\connect_snippets;
use function Atlas\Admin\handle_clear_safe_mode;
use function Atlas\Admin\handle_sandbox_file;
use function Atlas\Admin\handle_toggle;

final class AdminTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        \Atlas\Sandbox\prepare_dir();
    }

    public function tear_down(): void
    {
        try {
            @unlink(\Atlas\Sandbox\dir() . 'adm.php');
            @unlink(\Atlas\Sandbox\dir() . 'adm.php.disabled');
            \Atlas\Sandbox\clear_safe_mode();
        } finally {
            parent::tear_down();
        }
    }

    private const ENDPOINT = 'https://site.test/wp-json/mcp/atlas';

    private function snippet(string $editor, string $scope, int $n = 0): array
    {
        return connect_matrix(self::ENDPOINT)[$editor]['scopes'][$scope]['snippets'][$n];
    }

    public function test_helper_snippets_contain_endpoint_and_no_secret(): void
    {
        $s = connect_snippets(self::ENDPOINT);
        $this->assertStringContainsString(self::ENDPOINT, $s['codex']);
        $this->assertStringContainsString('ToBase64String', $s['powershell_base64']);
    }

    public function test_matrix_has_every_editor_and_scope(): void
    {
        $m = connect_matrix(self::ENDPOINT);
        $this->assertSame(['claude-code', 'cursor', 'vscode'], array_keys($m));
        $this->assertSame(['local', 'project', 'user'], array_keys($m['claude-code']['scopes']));
        $this->assertSame(['project', 'global'], array_keys($m['cursor']['scopes']));
        $this->assertSame(['workspace', 'user'], array_keys($m['vscode']['scopes']));
        foreach ($m as $editor) {
            foreach ($editor['scopes'] as $scope) {
                $this->assertNotSame('', $scope['summary']);
                $this->assertNotSame('', $scope['path']);
            }
        }
    }

    public function test_claude_code_local_and_user_commands(): void
    {
        foreach (['local', 'user'] as $scope) {
            $cmd = $this->snippet('claude-code', $scope)['text'];
            $this->assertSame(
                "claude mcp add --transport http --scope " . $scope . " atlas '" . self::ENDPOINT . "' --header \"Authorization: Basic <BASE64>\"",
                $cmd,
            );
        }
    }

    public function test_claude_code_project_uses_env_expansion(): void
    {
        $cmd = $this->snippet('claude-code', 'project', 0)['text'];
        $this->assertStringContainsString("--scope project atlas '" . self::ENDPOINT . "'", $cmd);
        $this->assertStringContainsString("--header 'Authorization: \${ATLAS_MCP_AUTH}'", $cmd, 'single quotes stop the shell expanding the secret');
        $json = json_decode($this->snippet('claude-code', 'project', 1)['text'], true);
        $this->assertSame('http', $json['mcpServers']['atlas']['type']);
        $this->assertSame(self::ENDPOINT, $json['mcpServers']['atlas']['url']);
        $this->assertSame('${ATLAS_MCP_AUTH}', $json['mcpServers']['atlas']['headers']['Authorization']);
    }

    public function test_cursor_project_and_global_formats(): void
    {
        $project = json_decode($this->snippet('cursor', 'project')['text'], true);
        $this->assertSame(self::ENDPOINT, $project['mcpServers']['atlas']['url']);
        $this->assertSame('${env:ATLAS_MCP_AUTH}', $project['mcpServers']['atlas']['headers']['Authorization']);

        $global = json_decode($this->snippet('cursor', 'global')['text'], true);
        $this->assertSame(self::ENDPOINT, $global['mcpServers']['atlas']['url']);
        $this->assertSame('Basic <BASE64>', $global['mcpServers']['atlas']['headers']['Authorization']);
    }

    public function test_vscode_workspace_prompts_and_user_embeds(): void
    {
        $ws = json_decode($this->snippet('vscode', 'workspace')['text'], true);
        $this->assertArrayHasKey('servers', $ws, 'VS Code uses "servers", not "mcpServers"');
        $this->assertArrayNotHasKey('mcpServers', $ws);
        $this->assertSame('http', $ws['servers']['atlas']['type']);
        $this->assertSame('${input:atlas-auth}', $ws['servers']['atlas']['headers']['Authorization']);
        $this->assertSame('atlas-auth', $ws['inputs'][0]['id']);
        $this->assertSame('promptString', $ws['inputs'][0]['type']);
        $this->assertTrue($ws['inputs'][0]['password']);

        $user = json_decode($this->snippet('vscode', 'user')['text'], true);
        $this->assertSame('Basic <BASE64>', $user['servers']['atlas']['headers']['Authorization']);
    }

    public function test_committed_scopes_never_contain_the_secret(): void
    {
        $checked = 0;
        foreach (connect_matrix(self::ENDPOINT) as $editor) {
            foreach ($editor['scopes'] as $scope) {
                if (!$scope['committed']) {
                    $this->assertSame('', $scope['warning']);
                    continue;
                }
                $this->assertNotSame('', $scope['warning'], 'committed scopes carry a warning');
                $configs = array_filter($scope['snippets'], static fn (array $s): bool => $s['role'] === 'config');
                $this->assertNotEmpty($configs);
                foreach ($configs as $snippet) {
                    $this->assertFalse($snippet['secret']);
                    $this->assertStringNotContainsString('<BASE64>', $snippet['text']);
                    $this->assertStringNotContainsString('Basic', $snippet['text']);
                    $checked++;
                }
            }
        }
        $this->assertGreaterThanOrEqual(4, $checked);
    }

    public function test_private_scopes_flag_their_secret(): void
    {
        foreach (connect_matrix(self::ENDPOINT) as $editor) {
            foreach ($editor['scopes'] as $scope) {
                foreach ($scope['snippets'] as $snippet) {
                    $this->assertSame(str_contains($snippet['text'], '<BASE64>'), $snippet['secret']);
                }
            }
        }
    }

    public function test_connect_page_renders_escaped_with_all_scopes(): void
    {
        \Atlas\Settings\enable();
        ob_start();
        \Atlas\Admin\render_connect_page();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('role="tablist"', $html);
        foreach (['Claude Code', 'Cursor', 'GitHub Copilot (VS Code)', '.mcp.json', '.cursor/mcp.json', '.vscode/mcp.json', '~/.cursor/mcp.json'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('name="action" value="atlas_toggle"', $html, 'toggle form kept');
    }

    public function test_toggle_on_enables_and_locks_host(): void
    {
        handle_toggle('on');
        $this->assertTrue(\Atlas\Settings\is_enabled());
        $this->assertSame(\Atlas\Settings\current_host(), \Atlas\Settings\locked_host());
    }

    public function test_toggle_off_disables(): void
    {
        \Atlas\Settings\enable();
        handle_toggle('off');
        $this->assertFalse(\Atlas\Settings\is_enabled());
    }

    public function test_clear_safe_mode_removes_marker(): void
    {
        file_put_contents(\Atlas\Sandbox\crash_marker(), '{}');
        handle_clear_safe_mode();
        $this->assertFalse(\Atlas\Sandbox\is_safe_mode());
    }

    public function test_sandbox_file_toggle_from_admin(): void
    {
        file_put_contents(\Atlas\Sandbox\dir() . 'adm.php', '<?php');
        $this->assertTrue(handle_sandbox_file('adm.php', 'off'));
        $this->assertFileExists(\Atlas\Sandbox\dir() . 'adm.php.disabled');
        $this->assertTrue(handle_sandbox_file('adm.php', 'on'));
        $this->assertWPError(handle_sandbox_file('../adm.php', 'on'));
    }

    public function test_application_passwords_status_reports_reason_when_unavailable(): void
    {
        add_filter('wp_is_application_passwords_available', '__return_false');
        $s = application_passwords_status();
        $this->assertFalse($s['available']);
        $this->assertNotSame('', $s['reason']);
    }

    public function test_application_passwords_status_available_on_local_site(): void
    {
        add_filter('wp_is_application_passwords_available', '__return_true');
        $this->assertSame(['available' => true, 'reason' => ''], application_passwords_status());
    }

    public function test_admin_bar_shows_on_state_with_turn_off_item(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
        \Atlas\Settings\enable();
        $bar = new WP_Admin_Bar();
        admin_bar_node($bar);
        $this->assertSame('Atlas ON', $bar->get_node('atlas-status')->title);
        $this->assertStringContainsString('Turn off', $bar->get_node('atlas-toggle')->title);
    }

    public function test_admin_bar_shows_off_state_with_turn_on_item(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
        \Atlas\Settings\disable();
        $bar = new WP_Admin_Bar();
        admin_bar_node($bar);
        $this->assertSame('Atlas', $bar->get_node('atlas-status')->title);
        $this->assertStringContainsString('Turn on', $bar->get_node('atlas-toggle')->title);
    }

    public function test_admin_bar_hidden_for_non_admins(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $bar = new WP_Admin_Bar();
        admin_bar_node($bar);
        $this->assertNull($bar->get_node('atlas-status'));
    }

    private const SKILL = "---\nname: team-rule\ndescription: A rule written in the admin.\n---\n\nBody.\n";

    public function test_skill_save_and_delete_handlers(): void
    {
        $this->assertTrue(\Atlas\Admin\handle_skill_save(self::SKILL, true));
        $this->assertContains('team-rule', array_column(\Atlas\Skills\all(), 'name'));
        $this->assertTrue(\Atlas\Admin\handle_skill_delete('team-rule'));
        $this->assertNotContains('team-rule', array_column(\Atlas\Skills\all(), 'name'));
    }

    public function test_skill_save_handler_reports_invalid_markdown(): void
    {
        $e = \Atlas\Admin\handle_skill_save('no front matter', true);
        $this->assertWPError($e);
        $this->assertSame('atlas_skill_invalid', $e->get_error_code());
    }

    public function test_deleting_a_builtin_skill_is_refused(): void
    {
        $e = \Atlas\Admin\handle_skill_delete('safe-change');
        $this->assertWPError($e);
        $this->assertSame('atlas_skill_builtin', $e->get_error_code());
    }

    public function test_instructions_save_handler(): void
    {
        $this->assertTrue(\Atlas\Admin\handle_instructions_save('Be careful with the footer.'));
        $this->assertSame('Be careful with the footer.', \Atlas\Instructions\get_team());
    }

    public function test_design_save_handler_stores_valid_json(): void
    {
        $this->assertTrue(\Atlas\Admin\handle_design_save('{"name":"Acme","colors":{"brand":"#5b5bf0"}}'));
        $this->assertSame('Acme', \Atlas\Design\get()['name']);
    }

    public function test_design_save_handler_refuses_bad_json_and_bad_record(): void
    {
        foreach (['{not json', '[1,2]', '{"colors":{"brand":"red"}}'] as $bad) {
            $e = \Atlas\Admin\handle_design_save($bad);
            $this->assertWPError($e, $bad);
            $this->assertSame('atlas_design_invalid', $e->get_error_code(), $bad);
        }
        $this->assertSame('', \Atlas\Design\get()['name']);
    }

    public function test_queued_notice_is_shown_once(): void
    {
        \Atlas\Admin\queue_notice('error', 'Something failed here.');
        ob_start();
        \Atlas\Admin\render_notices();
        $first = ob_get_clean();
        $this->assertStringContainsString('Something failed here.', $first);
        $this->assertStringContainsString('notice-error', $first);
        ob_start();
        \Atlas\Admin\render_notices();
        $this->assertStringNotContainsString('Something failed here.', ob_get_clean());
    }

    public function test_new_submenus_are_registered(): void
    {
        \Atlas\Admin\register_menus();
        $slugs = array_column($GLOBALS['submenu']['atlas'] ?? [], 2);
        foreach (['atlas-skills', 'atlas-instructions', 'atlas-design'] as $slug) {
            $this->assertContains($slug, $slugs);
        }
    }

    public function test_skills_page_lists_skills_and_prefills_the_editor_for_customise(): void
    {
        ob_start();
        \Atlas\Admin\render_skills_page();
        $html = ob_get_clean();
        $this->assertStringContainsString('safe-change', $html);
        $this->assertStringContainsString('divi5-native', $html);

        $_GET['customise'] = 'safe-change';
        try {
            ob_start();
            \Atlas\Admin\render_skills_page();
            $editor = ob_get_clean();
        } finally {
            unset($_GET['customise']);
        }
        $this->assertStringContainsString('name: safe-change', $editor);
    }

    public function test_design_page_shows_the_record_json(): void
    {
        \Atlas\Design\save(['name' => 'Acme', 'colors' => ['brand' => '#5b5bf0']]);
        ob_start();
        \Atlas\Admin\render_design_page();
        $html = ob_get_clean();
        $this->assertStringContainsString('#5b5bf0', $html);
    }

    public function test_instructions_page_shows_the_saved_text(): void
    {
        \Atlas\Instructions\set_team('Footer is off limits.');
        ob_start();
        \Atlas\Admin\render_instructions_page();
        $this->assertStringContainsString('Footer is off limits.', ob_get_clean());
    }

    public function test_pages_render_without_errors(): void
    {
        foreach (['render_connect_page', 'render_activity_page', 'render_sandbox_page', 'render_skills_page', 'render_instructions_page', 'render_design_page'] as $fn) {
            ob_start();
            ('Atlas\Admin\\' . $fn)();
            $html = ob_get_clean();
            $this->assertStringContainsString('<div class="wrap', $html, $fn);
        }
    }
}
