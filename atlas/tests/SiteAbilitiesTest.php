<?php

declare(strict_types=1);

final class SiteAbilitiesTest extends WP_UnitTestCase
{
    // 1x1 transparent PNG.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private int $admin;

    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        $this->admin = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($this->admin);
        // Rebuild the REST server so routes registered only while Atlas is on are present.
        $GLOBALS['wp_rest_server'] = null;
        rest_get_server();
    }

    public function tear_down(): void
    {
        try {
            $GLOBALS['wp_rest_server'] = null;
        } finally {
            parent::tear_down();
        }
    }

    private function upload(string $url): WP_REST_Response
    {
        $tmp = wp_tempnam('atlas-upload');
        file_put_contents($tmp, base64_decode(self::PNG));
        // Works for both /wp-json/atlas/v1/... and ?rest_route=/atlas/v1/... URLs.
        $this->assertSame(1, preg_match('#/atlas/v1/upload/[a-f0-9]{32}#', rawurldecode($url), $m), "No upload route in $url");
        $request = new WP_REST_Request('POST', $m[0]);
        $request->set_file_params(['file' => ['name' => 'x.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)]]);
        wp_set_current_user(0);
        $response = rest_get_server()->dispatch($request);
        wp_set_current_user($this->admin);
        return $response;
    }

    public function test_agent_context_reports_versions_and_sandbox(): void
    {
        // The test suite loads Atlas directly, so mark it active the way a real site would.
        update_option('active_plugins', ['atlas/atlas.php']);
        $r = wp_get_ability('atlas/agent-context')->execute([]);
        $this->assertSame(get_bloginfo('version'), $r['site']['wp_version']);
        $this->assertSame(PHP_VERSION, $r['site']['php_version']);
        $this->assertFalse($r['builders']['divi5']);
        $this->assertTrue($r['builders']['gutenberg']);
        $this->assertArrayHasKey('safe_mode', $r['sandbox']);
        $this->assertSame(ATLAS_VERSION, $r['atlas']['version']);
        $this->assertContains('atlas/atlas.php', array_column($r['plugins'], 'file'));
        $this->assertStringContainsString('atlas-sandbox', $r['instructions']);
    }

    public function test_agent_context_cache_flags_are_booleans(): void
    {
        // wp_using_ext_object_cache() returns null on sites that never set it (seen on some shared hosts).
        $caches = wp_get_ability('atlas/agent-context')->execute([])['caches'];
        foreach ($caches as $name => $value) {
            $this->assertIsBool($value, $name);
        }
    }

    public function test_agent_context_lists_the_ten_builtin_skills(): void
    {
        $skills = wp_get_ability('atlas/agent-context')->execute([])['skills'];
        $names = array_column($skills, 'name');
        sort($names);
        $this->assertSame(['atlas-design', 'custom-theme-build', 'divi5-native', 'gutenberg-build', 'php-compatibility-check', 'safe-change', 'site-go-live-audit', 'skill-creator', 'verify-before-done', 'woocommerce-store'], $names);
        $this->assertSame(['name', 'description', 'source'], array_keys($skills[0]));
    }

    public function test_agent_context_hides_disabled_skills(): void
    {
        \Atlas\Skills\save("---\nname: safe-change\ndescription: Off.\n---\nx\n", false);
        $names = array_column(wp_get_ability('atlas/agent-context')->execute([])['skills'], 'name');
        $this->assertNotContains('safe-change', $names);
    }

    public function test_agent_context_carries_team_instructions_and_design(): void
    {
        \Atlas\Instructions\set_team('Never touch the footer.');
        \Atlas\Design\save(['name' => 'Acme', 'colors' => ['brand' => '#5b5bf0']]);
        $r = wp_get_ability('atlas/agent-context')->execute([]);
        $this->assertStringContainsString('Never touch the footer.', $r['instructions']);
        $this->assertSame('Acme', $r['design']['name']);
        $this->assertSame(['brand'], $r['design']['colors']);
    }

    public function test_agent_context_has_no_divi_data_without_divi(): void
    {
        $r = wp_get_ability('atlas/agent-context')->execute([]);
        $this->assertNull($r['divi']);
        $this->assertNull($r['libraries']);
    }

    public function test_agent_context_lists_divi_templates_and_library_when_present(): void
    {
        foreach (['et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout'] as $type) {
            register_post_type($type, ['public' => false]);
        }
        try {
            $id = self::factory()->post->create(['post_type' => 'et_template', 'post_title' => 'Default Website Template']);
            $r = wp_get_ability('atlas/agent-context')->execute([]);
            $this->assertSame($id, $r['divi']['templates'][0]['id']);
            $this->assertSame(ATLAS_DN, $r['libraries']['divi']);
        } finally {
            foreach (['et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout'] as $type) {
                unregister_post_type($type);
            }
        }
    }

    public function test_agent_context_is_readonly(): void
    {
        $this->assertTrue(wp_get_ability('atlas/agent-context')->get_meta()['annotations']['readonly']);
    }

    public function test_upload_link_uploads_once(): void
    {
        $link = wp_get_ability('atlas/create-upload-link')->execute(['filename' => 'logo.png']);
        $this->assertMatchesRegularExpression('#/atlas/v1/upload/[a-f0-9]{32}$#', $link['url']);
        $this->assertSame(['POST', 'file'], [$link['method'], $link['field']]);
        $this->assertStringContainsString($link['url'], $link['curl_example']);

        $first = $this->upload($link['url']);
        $this->assertSame(200, $first->get_status(), wp_json_encode($first->get_data()));
        $id = $first->get_data()['attachment_id'];
        $this->assertSame('attachment', get_post_type($id));
        $this->assertSame($this->admin, (int) get_post_field('post_author', $id));
        $this->assertStringEndsWith('logo.png', $first->get_data()['url']);

        $second = $this->upload($link['url']);
        $this->assertSame(404, $second->get_status());
        $this->assertSame('atlas_upload_link_invalid', $second->get_data()['code']);

        wp_delete_attachment($id, true);
    }

    public function test_unknown_token_is_refused(): void
    {
        $r = $this->upload(rest_url('atlas/v1/upload/' . str_repeat('a', 32)));
        $this->assertSame(404, $r->get_status());
    }

    public function test_upload_link_expiry_is_clamped_to_60_minutes(): void
    {
        $link = wp_get_ability('atlas/create-upload-link')->execute(['filename' => 'a.png', 'expires_minutes' => 500]);
        $this->assertLessThanOrEqual(time() + HOUR_IN_SECONDS + 5, strtotime($link['expires_at']));
    }

    public function test_upload_filename_with_folders_is_refused(): void
    {
        $r = wp_get_ability('atlas/create-upload-link')->execute(['filename' => '../evil.php']);
        $this->assertWPError($r);
        $this->assertSame('atlas_upload_bad_filename', $r->get_error_code());
    }

    public function test_purge_cache_always_flushes_object_cache(): void
    {
        $this->assertContains('object_cache', wp_get_ability('atlas/purge-cache')->execute([])['purged']);
    }

    public function test_purge_cache_fires_litespeed_purge_when_present(): void
    {
        $fired = false;
        add_action('litespeed_purge_all', static function () use (&$fired): void {
            $fired = true;
        });
        $r = wp_get_ability('atlas/purge-cache')->execute([]);
        $this->assertTrue($fired);
        $this->assertContains('litespeed', $r['purged']);
    }
}
