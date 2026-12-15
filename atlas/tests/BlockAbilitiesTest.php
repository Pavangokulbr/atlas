<?php

declare(strict_types=1);

final class BlockAbilitiesTest extends WP_UnitTestCase
{
    private const GUTENBERG = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hello</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Body</p>\n<!-- /wp:paragraph -->";

    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    private function run_ability(string $name, array $input): mixed
    {
        return wp_get_ability('atlas/' . $name)->execute($input);
    }

    private function divi_markup(): string
    {
        $v = '{"builderVersion":"5.0.0"}';
        return "<!-- wp:divi/placeholder -->\n<!-- wp:divi/section $v -->\n<!-- wp:divi/row $v -->\n<!-- wp:divi/column $v -->\n<!-- wp:divi/text $v /-->\n<!-- /wp:divi/column -->\n<!-- /wp:divi/row -->\n<!-- /wp:divi/section -->\n<!-- /wp:divi/placeholder -->";
    }

    // ---- list types ----

    public function test_list_types_marks_dynamic_blocks(): void
    {
        $types = array_column($this->run_ability('blocks-list-types', [])['types'], null, 'name');
        $this->assertFalse($types['core/paragraph']['dynamic']);
        $this->assertTrue($types['core/latest-posts']['dynamic']);
        $this->assertArrayHasKey('title', $types['core/paragraph']);
        $this->assertArrayHasKey('category', $types['core/paragraph']);
    }

    public function test_list_types_filters_by_substring(): void
    {
        $names = array_column($this->run_ability('blocks-list-types', ['search' => 'latest-posts'])['types'], 'name');
        $this->assertContains('core/latest-posts', $names);
        $this->assertNotContains('core/paragraph', $names);
    }

    public function test_list_types_with_name_returns_attributes(): void
    {
        $type = $this->run_ability('blocks-list-types', ['name' => 'core/heading'])['type'];
        $this->assertSame('core/heading', $type['name']);
        $this->assertArrayHasKey('level', $type['attributes']);
        $missing = $this->run_ability('blocks-list-types', ['name' => 'acme/nope']);
        $this->assertWPError($missing);
        $this->assertSame('atlas_block_not_found', $missing->get_error_code());
    }

    // ---- get content ----

    public function test_get_content_returns_markup_builder_and_modified(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page', 'post_title' => 'T', 'post_content' => self::GUTENBERG]);
        $r = $this->run_ability('blocks-get-content', ['post_id' => $id]);
        $this->assertSame(self::GUTENBERG, $r['markup']);
        $this->assertSame('gutenberg', $r['builder']);
        $this->assertSame('page', $r['post_type']);
        $this->assertSame(get_post($id)->post_modified_gmt, $r['modified_gmt']);
        $this->assertSame('T', $r['title']);
    }

    public function test_get_content_tree_format(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page', 'post_content' => self::GUTENBERG]);
        $tree = $this->run_ability('blocks-get-content', ['post_id' => $id, 'format' => 'tree'])['tree'];
        $this->assertSame(['core/heading', 'core/paragraph'], array_column($tree, 'name'));
        $this->assertSame([], $tree[0]['innerBlocks']);
        $this->assertArrayHasKey('attrs', $tree[0]);
    }

    public function test_get_content_of_missing_post_is_refused(): void
    {
        $r = $this->run_ability('blocks-get-content', ['post_id' => 999999]);
        $this->assertWPError($r);
        $this->assertSame('atlas_post_not_found', $r->get_error_code());
    }

    // ---- write content ----

    public function test_write_creates_a_draft_page(): void
    {
        $r = $this->run_ability('blocks-write-content', ['title' => 'New page', 'markup' => self::GUTENBERG]);
        $this->assertTrue($r['created']);
        $this->assertSame('gutenberg', $r['builder']);
        $this->assertNull($r['revision_id']);
        $post = get_post($r['post_id']);
        $this->assertSame('draft', $post->post_status);
        $this->assertSame('page', $post->post_type);
        $this->assertSame('New page', $post->post_title);
        $this->assertSame(self::GUTENBERG, $post->post_content);
        $this->assertNotSame('', $r['url']);
    }

    public function test_write_updates_and_returns_a_revision_with_the_earlier_content(): void
    {
        $first = $this->run_ability('blocks-write-content', ['title' => 'P', 'markup' => self::GUTENBERG]);
        $second = "<!-- wp:paragraph -->\n<p>Changed</p>\n<!-- /wp:paragraph -->";
        $r = $this->run_ability('blocks-write-content', ['post_id' => $first['post_id'], 'markup' => $second]);
        $this->assertFalse($r['created']);
        $this->assertIsInt($r['revision_id']);
        $this->assertSame(self::GUTENBERG, get_post($r['revision_id'])->post_content);
        $this->assertSame($second, get_post($first['post_id'])->post_content);
    }

    public function test_invalid_markup_is_refused_and_page_unchanged(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page', 'post_content' => self::GUTENBERG]);
        $r = $this->run_ability('blocks-write-content', ['post_id' => $id, 'markup' => "<!-- wp:core/group -->\n<p>x</p>"]);
        $this->assertWPError($r);
        $this->assertSame('atlas_invalid_markup', $r->get_error_code());
        $this->assertSame(self::GUTENBERG, get_post($id)->post_content);
    }

    public function test_stale_expected_modified_is_refused_and_page_unchanged(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page', 'post_content' => self::GUTENBERG]);
        $read = $this->run_ability('blocks-get-content', ['post_id' => $id]);
        // A person edits the page after the agent read it.
        global $wpdb;
        $wpdb->update($wpdb->posts, ['post_modified_gmt' => '2031-01-01 00:00:00'], ['ID' => $id]);
        clean_post_cache($id);

        $new = "<!-- wp:paragraph -->\n<p>Agent text</p>\n<!-- /wp:paragraph -->";
        $r = $this->run_ability('blocks-write-content', ['post_id' => $id, 'markup' => $new, 'expected_modified' => $read['modified_gmt']]);
        $this->assertWPError($r);
        $this->assertSame('atlas_content_changed', $r->get_error_code());
        $this->assertSame(409, $r->get_error_data()['status']);
        $this->assertSame(self::GUTENBERG, get_post($id)->post_content);

        $ok = $this->run_ability('blocks-write-content', ['post_id' => $id, 'markup' => $new, 'expected_modified' => '2031-01-01 00:00:00']);
        $this->assertNotWPError($ok);
        $this->assertSame($new, get_post($id)->post_content);
    }

    public function test_divi_markup_without_divi_is_refused_before_writing(): void
    {
        $this->assertFalse(\Atlas\Divi\available());
        $r = $this->run_ability('blocks-write-content', ['title' => 'Divi absent page', 'markup' => $this->divi_markup()]);
        $this->assertWPError($r);
        $this->assertSame('atlas_divi_missing', $r->get_error_code());
        $this->assertSame([], get_posts(['post_type' => 'page', 'post_status' => 'any', 'title' => 'Divi absent page']));
    }

    public function test_divi_markup_sets_the_divi_meta(): void
    {
        // Divi counts as present when its Theme Builder post type exists.
        register_post_type('et_template', ['public' => false]);
        try {
            $r = $this->run_ability('blocks-write-content', ['title' => 'Divi page', 'markup' => $this->divi_markup()]);
        } finally {
            unregister_post_type('et_template');
        }
        $this->assertNotWPError($r);
        $this->assertSame('divi5', $r['builder']);
        $this->assertSame('on', get_post_meta($r['post_id'], '_et_pb_use_builder', true));
        $this->assertSame('on', get_post_meta($r['post_id'], '_et_pb_use_divi_5', true));
        $this->assertSame('page', get_post_meta($r['post_id'], '_et_pb_built_for_post_type', true));
    }

    public function test_gutenberg_markup_does_not_set_divi_meta(): void
    {
        $r = $this->run_ability('blocks-write-content', ['title' => 'G', 'markup' => self::GUTENBERG]);
        $this->assertSame('', get_post_meta($r['post_id'], '_et_pb_use_builder', true));
    }

    public function test_write_to_missing_post_is_refused(): void
    {
        $r = $this->run_ability('blocks-write-content', ['post_id' => 999999, 'markup' => self::GUTENBERG]);
        $this->assertWPError($r);
        $this->assertSame('atlas_post_not_found', $r->get_error_code());
    }

    public function test_status_and_post_type_are_checked(): void
    {
        $bad_status = $this->run_ability('blocks-write-content', ['title' => 'x', 'markup' => self::GUTENBERG, 'status' => 'trash']);
        $this->assertWPError($bad_status);
        // The input schema's enum refuses it before Atlas code runs.
        $this->assertSame('ability_invalid_input', $bad_status->get_error_code());
        $bad_type = $this->run_ability('blocks-write-content', ['title' => 'x', 'markup' => self::GUTENBERG, 'post_type' => 'nope']);
        $this->assertWPError($bad_type);
        $this->assertSame('atlas_post_type_invalid', $bad_type->get_error_code());
        $published = $this->run_ability('blocks-write-content', ['title' => 'Live', 'markup' => self::GUTENBERG, 'status' => 'publish']);
        $this->assertSame('publish', get_post($published['post_id'])->post_status);
    }

    public function test_existing_post_of_a_type_without_block_content_is_refused(): void
    {
        // Updating by id must not turn an attachment (or an order, menu item...) into a page body.
        $id = wp_insert_post(['post_type' => 'attachment', 'post_title' => 'file', 'post_content' => 'keep me', 'post_status' => 'inherit']);
        $r = $this->run_ability('blocks-write-content', ['post_id' => $id, 'markup' => self::GUTENBERG]);
        $this->assertWPError($r);
        $this->assertSame('atlas_post_type_invalid', $r->get_error_code());
        $this->assertSame('keep me', get_post($id)->post_content);
    }

    public function test_update_without_status_keeps_the_post_status(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_content' => self::GUTENBERG]);
        $r = $this->run_ability('blocks-write-content', ['post_id' => $id, 'markup' => "<!-- wp:paragraph -->\n<p>New</p>\n<!-- /wp:paragraph -->"]);
        $this->assertNotWPError($r);
        $this->assertSame('publish', get_post($id)->post_status);
    }

    public function test_protected_post_types_are_refused(): void
    {
        $skill = wp_insert_post(['post_type' => \Atlas\Skills\POST_TYPE, 'post_title' => 'my-skill', 'post_content' => 'keep me', 'post_status' => 'publish']);
        $r = $this->run_ability('blocks-write-content', ['post_id' => $skill, 'markup' => self::GUTENBERG]);
        $this->assertWPError($r);
        $this->assertSame('atlas_post_type_invalid', $r->get_error_code());
        $this->assertSame('keep me', get_post($skill)->post_content);
        foreach (['wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles'] as $type) {
            $r = $this->run_ability('blocks-write-content', ['title' => 'x', 'post_type' => $type, 'markup' => self::GUTENBERG]);
            $this->assertWPError($r, $type);
            $this->assertSame('atlas_post_type_invalid', $r->get_error_code(), $type);
        }
    }

    public function test_kses_state_is_restored_after_a_write(): void
    {
        kses_remove_filters();
        $this->run_ability('blocks-write-content', ['title' => 'K', 'markup' => self::GUTENBERG]);
        $this->assertFalse(has_filter('content_save_pre', 'wp_filter_post_kses'));
        kses_init_filters();
        $this->run_ability('blocks-write-content', ['title' => 'K2', 'markup' => self::GUTENBERG]);
        $this->assertNotFalse(has_filter('content_save_pre', 'wp_filter_post_kses'));
    }

    public function test_abilities_are_registered_with_hints(): void
    {
        foreach (['blocks-list-types', 'blocks-get-content', 'blocks-write-content'] as $short) {
            $meta = wp_get_ability('atlas/' . $short)->get_meta();
            $this->assertTrue($meta['mcp']['public'], $short);
            $this->assertNotSame('', $meta['annotations']['instructions'], $short);
        }
        $this->assertTrue(wp_get_ability('atlas/blocks-get-content')->get_meta()['annotations']['readonly']);
        $this->assertStringContainsString('expected_modified', wp_get_ability('atlas/blocks-get-content')->get_meta()['annotations']['instructions']);
        $this->assertStringContainsString('check-design', wp_get_ability('atlas/blocks-write-content')->get_meta()['annotations']['instructions']);
    }
}
