<?php

declare(strict_types=1);

final class DiviTest extends WP_UnitTestCase
{
    private int $template;
    private int $header;
    private int $body;
    private int $footer;

    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    public function tear_down(): void
    {
        try {
            // Other tests must see a site without the Theme Builder.
            foreach (['et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout'] as $type) {
                if (post_type_exists($type)) {
                    unregister_post_type($type);
                }
            }
        } finally {
            parent::tear_down();
        }
    }

    /** Register the Theme Builder post types the way Divi does, and create one template with three layouts. */
    private function with_theme_builder(): void
    {
        foreach (['et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout'] as $type) {
            if (!post_type_exists($type)) {
                register_post_type($type, ['public' => false, 'supports' => ['title', 'editor']]);
            }
        }
        $this->header = self::factory()->post->create(['post_type' => 'et_header_layout', 'post_title' => 'Main header', 'post_content' => 'h']);
        $this->body = self::factory()->post->create(['post_type' => 'et_body_layout', 'post_title' => 'Main body', 'post_content' => $this->markup()]);
        $this->footer = self::factory()->post->create(['post_type' => 'et_footer_layout', 'post_title' => 'Main footer', 'post_content' => 'f']);
        $this->template = self::factory()->post->create(['post_type' => 'et_template', 'post_title' => 'Default Website Template']);
        update_post_meta($this->template, '_et_enabled', '1');
        add_post_meta($this->template, '_et_use_on', 'singular:post_type:page:all');
        add_post_meta($this->template, '_et_use_on', 'archive:all');
        update_post_meta($this->template, '_et_header_layout_id', $this->header);
        update_post_meta($this->template, '_et_body_layout_id', $this->body);
        update_post_meta($this->template, '_et_footer_layout_id', $this->footer);
    }

    private function markup(): string
    {
        $v = '{"builderVersion":"5.0.0"}';
        return "<!-- wp:divi/placeholder -->\n<!-- wp:divi/section $v -->\n<!-- wp:divi/row $v -->\n<!-- wp:divi/column $v -->\n<!-- wp:divi/text $v /-->\n<!-- /wp:divi/column -->\n<!-- /wp:divi/row -->\n<!-- /wp:divi/section -->\n<!-- /wp:divi/placeholder -->";
    }

    private function run_ability(string $name, array $input = []): mixed
    {
        return wp_get_ability('atlas/' . $name)->execute($input);
    }

    public function test_available_follows_the_template_post_type(): void
    {
        $this->assertFalse(\Atlas\Divi\available());
        $this->with_theme_builder();
        $this->assertTrue(\Atlas\Divi\available());
    }

    public function test_list_shows_template_ids_and_layout_usage(): void
    {
        $this->with_theme_builder();
        $r = $this->run_ability('divi-list-layouts');

        $this->assertCount(1, $r['templates']);
        $t = $r['templates'][0];
        $this->assertSame($this->template, $t['id']);
        $this->assertSame('Default Website Template', $t['title']);
        $this->assertTrue($t['enabled']);
        $this->assertSame(['singular:post_type:page:all', 'archive:all'], $t['use_on']);
        $this->assertSame([$this->header, $this->body, $this->footer], [$t['header'], $t['body'], $t['footer']]);

        $layouts = array_column($r['layouts'], null, 'id');
        $this->assertCount(3, $layouts);
        $this->assertSame('body', $layouts[$this->body]['area']);
        $this->assertSame([$this->template], $layouts[$this->body]['used_by']);
        $this->assertSame('Main body', $layouts[$this->body]['title']);
        $this->assertArrayHasKey('modified_gmt', $layouts[$this->body]);
    }

    public function test_list_can_filter_layouts_by_area(): void
    {
        $this->with_theme_builder();
        $layouts = $this->run_ability('divi-list-layouts', ['area' => 'footer'])['layouts'];
        $this->assertSame([$this->footer], array_column($layouts, 'id'));
    }

    public function test_get_layout_returns_markup(): void
    {
        $this->with_theme_builder();
        $r = $this->run_ability('divi-get-layout', ['id' => $this->body]);
        $this->assertSame($this->markup(), $r['markup']);
        $this->assertSame('body', $r['area']);
        $this->assertSame('Main body', $r['title']);
    }

    public function test_get_layout_of_a_page_is_refused(): void
    {
        $this->with_theme_builder();
        $page = self::factory()->post->create(['post_type' => 'page']);
        $r = $this->run_ability('divi-get-layout', ['id' => $page]);
        $this->assertWPError($r);
        $this->assertSame('atlas_divi_not_layout', $r->get_error_code());
    }

    public function test_create_layout_refuses_invalid_markup(): void
    {
        $this->with_theme_builder();
        $before = count(get_posts(['post_type' => 'et_body_layout', 'numberposts' => -1, 'post_status' => 'any']));
        $bad = "<!-- wp:divi/placeholder -->\n<!-- wp:divi/row {\"builderVersion\":\"5.0.0\"} /-->\n<!-- /wp:divi/placeholder -->";
        $r = $this->run_ability('divi-create-layout', ['area' => 'body', 'title' => 'Bad', 'markup' => $bad]);
        $this->assertWPError($r);
        $this->assertSame('atlas_invalid_markup', $r->get_error_code());
        $this->assertCount($before, get_posts(['post_type' => 'et_body_layout', 'numberposts' => -1, 'post_status' => 'any']));
    }

    public function test_create_layout_makes_a_new_divi_layout_and_keeps_the_old_one(): void
    {
        $this->with_theme_builder();
        $r = $this->run_ability('divi-create-layout', ['area' => 'body', 'title' => 'New body', 'markup' => $this->markup()]);
        $this->assertNotWPError($r);
        $this->assertSame('body', $r['area']);
        $post = get_post($r['id']);
        $this->assertSame('et_body_layout', $post->post_type);
        $this->assertSame('New body', $post->post_title);
        $this->assertSame($this->markup(), $post->post_content);
        $this->assertSame('on', get_post_meta($r['id'], '_et_pb_use_builder', true));
        $this->assertSame('on', get_post_meta($r['id'], '_et_pb_use_divi_5', true));
        $this->assertNotSame($this->body, $r['id']);
        $this->assertSame($this->markup(), get_post($this->body)->post_content);
    }

    public function test_assign_switches_the_body_layout_and_returns_the_previous_one(): void
    {
        $this->with_theme_builder();
        $new = $this->run_ability('divi-create-layout', ['area' => 'body', 'title' => 'New body', 'markup' => $this->markup()])['id'];
        $r = $this->run_ability('divi-assign-layout', ['template_id' => $this->template, 'area' => 'body', 'layout_id' => $new]);
        $this->assertSame(['template_id' => $this->template, 'area' => 'body', 'layout_id' => $new, 'previous_layout_id' => $this->body], $r);
        $this->assertSame((string) $new, get_post_meta($this->template, '_et_body_layout_id', true));
        $this->assertSame((string) $this->header, get_post_meta($this->template, '_et_header_layout_id', true));
    }

    public function test_assign_of_a_wrong_area_layout_changes_nothing(): void
    {
        $this->with_theme_builder();
        $r = $this->run_ability('divi-assign-layout', ['template_id' => $this->template, 'area' => 'body', 'layout_id' => $this->header]);
        $this->assertWPError($r);
        $this->assertSame('atlas_divi_wrong_area', $r->get_error_code());
        $this->assertSame((string) $this->body, get_post_meta($this->template, '_et_body_layout_id', true));
    }

    public function test_assign_to_a_non_template_changes_nothing(): void
    {
        $this->with_theme_builder();
        $page = self::factory()->post->create(['post_type' => 'page']);
        $r = $this->run_ability('divi-assign-layout', ['template_id' => $page, 'area' => 'body', 'layout_id' => $this->body]);
        $this->assertWPError($r);
        $this->assertSame('atlas_divi_not_template', $r->get_error_code());
        $this->assertSame('', get_post_meta($page, '_et_body_layout_id', true));
    }

    public function test_assign_of_a_missing_or_non_layout_post_is_refused(): void
    {
        $this->with_theme_builder();
        $page = self::factory()->post->create(['post_type' => 'page']);
        foreach ([$page, 999999] as $bad) {
            $r = $this->run_ability('divi-assign-layout', ['template_id' => $this->template, 'area' => 'body', 'layout_id' => $bad]);
            $this->assertWPError($r);
            $this->assertSame('atlas_divi_not_layout', $r->get_error_code());
        }
        $this->assertSame((string) $this->body, get_post_meta($this->template, '_et_body_layout_id', true));
    }

    public function test_every_ability_reports_divi_missing_without_the_theme_builder(): void
    {
        $inputs = [
            'divi-list-layouts' => [],
            'divi-get-layout' => ['id' => 1],
            'divi-create-layout' => ['area' => 'body', 'title' => 'x', 'markup' => $this->markup()],
            'divi-assign-layout' => ['template_id' => 1, 'area' => 'body', 'layout_id' => 2],
        ];
        foreach ($inputs as $name => $input) {
            $r = $this->run_ability($name, $input);
            $this->assertWPError($r, $name);
            $this->assertSame('atlas_divi_missing', $r->get_error_code(), $name);
        }
    }

    public function test_abilities_are_registered_with_hints(): void
    {
        foreach (['divi-list-layouts', 'divi-get-layout', 'divi-create-layout', 'divi-assign-layout'] as $short) {
            $meta = wp_get_ability('atlas/' . $short)->get_meta();
            $this->assertTrue($meta['mcp']['public'], $short);
            $this->assertNotSame('', $meta['annotations']['instructions'], $short);
        }
        $this->assertTrue(wp_get_ability('atlas/divi-list-layouts')->get_meta()['annotations']['readonly']);
        $this->assertTrue(wp_get_ability('atlas/divi-get-layout')->get_meta()['annotations']['readonly']);
        $this->assertStringContainsString('previous_layout_id', wp_get_ability('atlas/divi-assign-layout')->get_meta()['annotations']['instructions']);
    }
}
