<?php

declare(strict_types=1);

final class DesignTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        // Divi is absent in the test site unless a test loads the fake and lets the check through.
        add_filter('atlas_divi_present', '__return_false');
    }

    public function tear_down(): void
    {
        try {
            if (class_exists('ET\Builder\Packages\GlobalData\GlobalData', false)) {
                \ET\Builder\Packages\GlobalData\GlobalData::$colors = [];
            }
        } finally {
            parent::tear_down();
        }
    }

    private function with_divi(): void
    {
        remove_filter('atlas_divi_present', '__return_false');
        if (!class_exists('ET\Builder\Packages\GlobalData\GlobalData', false)) {
            require_once __DIR__ . '/fakes/divi-globaldata.php';
        }
        \ET\Builder\Packages\GlobalData\GlobalData::$colors = [];
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        return [
            'name' => 'Acme',
            'colors' => ['brand' => '#5b5bf0', 'ink' => '#0f1226'],
            'fonts' => ['heading' => 'Inter', 'body' => 'Inter'],
            'font_sizes' => ['16px', '18px'],
            'radii' => ['8px', '20px'],
            'spacing' => ['8px', '16px'],
            'rules' => 'Use brand for buttons.',
        ];
    }

    /** @param array<string, mixed> $attrs */
    private function module(string $name, array $attrs): string
    {
        $attrs['builderVersion'] = '5.0.0';
        return '<!-- wp:divi/' . $name . ' ' . wp_json_encode($attrs, JSON_UNESCAPED_SLASHES) . ' /-->';
    }

    /** @return array<string, mixed> */
    private function font_attrs(array $font): array
    {
        return ['module' => ['decoration' => ['font' => ['font' => ['desktop' => ['value' => $font]]]]]];
    }

    /** @return list<string> */
    private function rules(array $findings): array
    {
        return array_column($findings, 'rule');
    }

    // ---- record ----

    public function test_validate_record_accepts_a_good_record(): void
    {
        $this->assertTrue(\Atlas\Design\validate_record($this->record()));
    }

    public function test_validate_record_rejects_bad_slug_and_non_colour(): void
    {
        $bad = $this->record();
        $bad['colors'] = ['Bad Slug' => '#ffffff'];
        $e = \Atlas\Design\validate_record($bad);
        $this->assertWPError($e);
        $this->assertSame('atlas_design_invalid', $e->get_error_code());
        $this->assertStringContainsString('Bad Slug', $e->get_error_message());

        $bad = $this->record();
        $bad['colors'] = ['brand' => 'red'];
        $e = \Atlas\Design\validate_record($bad);
        $this->assertWPError($e);
        $this->assertStringContainsString('brand', $e->get_error_message());
    }

    public function test_validate_record_rejects_wrong_types(): void
    {
        $bad = $this->record();
        $bad['font_sizes'] = 'big';
        $this->assertWPError(\Atlas\Design\validate_record($bad));
    }

    public function test_save_stores_and_get_returns_the_record(): void
    {
        $this->assertSame('', \Atlas\Design\get()['name']);
        $r = \Atlas\Design\save($this->record());
        $this->assertSame(['saved' => true, 'divi_colors' => []], $r);
        $this->assertSame($this->record(), \Atlas\Design\get());
    }

    public function test_invalid_record_is_not_stored(): void
    {
        $bad = $this->record();
        $bad['colors'] = ['brand' => 'red'];
        $this->assertWPError(\Atlas\Design\save($bad));
        $this->assertSame('', \Atlas\Design\get()['name']);
    }

    public function test_save_writes_only_its_own_divi_colours(): void
    {
        $this->with_divi();
        $store = '\ET\Builder\Packages\GlobalData\GlobalData';
        $primary = ['color' => '#2ea3f2', 'label' => 'Primary', 'status' => 'active'];
        $store::$colors = ['gcid-primary-color' => $primary];

        $r = \Atlas\Design\save($this->record());

        $this->assertSame(['gcid-brand', 'gcid-ink'], $r['divi_colors']);
        $this->assertSame($primary, $store::$colors['gcid-primary-color']);
        $this->assertSame('#5b5bf0', $store::$colors['gcid-brand']['color']);
        $this->assertSame('Atlas brand', $store::$colors['gcid-brand']['label']);
        $this->assertSame('#0f1226', $store::$colors['gcid-ink']['color']);
    }

    public function test_colour_slug_that_collides_with_a_divi_default_replaces_only_that_id(): void
    {
        $this->with_divi();
        $store = '\ET\Builder\Packages\GlobalData\GlobalData';
        $store::$colors = [
            'gcid-primary-color' => ['color' => '#2ea3f2', 'label' => 'Primary'],
            'gcid-secondary-color' => ['color' => '#2ea3f2', 'label' => 'Secondary'],
        ];
        $rec = $this->record();
        $rec['colors'] = ['primary-color' => '#111111'];
        \Atlas\Design\save($rec);
        $this->assertSame('#111111', $store::$colors['gcid-primary-color']['color']);
        $this->assertSame('#2ea3f2', $store::$colors['gcid-secondary-color']['color']);
    }

    public function test_summary(): void
    {
        $rec = $this->record();
        $rec['rules'] = str_repeat('r', 500);
        \Atlas\Design\save($rec);
        $s = \Atlas\Design\summary();
        $this->assertSame('Acme', $s['name']);
        $this->assertSame(['brand', 'ink'], $s['colors']);
        $this->assertSame(['heading' => 'Inter', 'body' => 'Inter'], $s['fonts']);
        $this->assertSame(400, strlen($s['rules_excerpt']));
    }

    // ---- markup checks ----

    public function test_literal_font_colour_is_flagged_with_a_token_suggestion(): void
    {
        \Atlas\Design\save($this->record());
        $f = \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['color' => '#5b5bf1'])));
        $this->assertSame(['literal_color'], $this->rules($f));
        $this->assertStringContainsString("dn_c('brand')", $f[0]['suggestion']);
        $this->assertSame('#5b5bf1', $f[0]['value']);
        $this->assertStringContainsString('color', $f[0]['path']);
    }

    public function test_pcre_failure_is_a_finding_not_a_clean_pass(): void
    {
        $markup = $this->module('heading', $this->font_attrs(['color' => '#5b5bf1']));
        \Atlas\Design\known_global_ids(); // warm the option cache; WordPress itself uses preg_* while loading it
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $f = \Atlas\Design\check_markup($markup);
        } finally {
            ini_set('pcre.jit', (string) $jit);
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
        $this->assertSame(['markup_unparseable'], $this->rules($f));
    }

    public function test_gradient_stops_and_box_shadow_colours_are_ignored(): void
    {
        \Atlas\Design\save($this->record());
        $attrs = ['module' => ['decoration' => [
            'background' => ['desktop' => ['value' => ['gradient' => ['stops' => [['color' => '#00ff00', 'position' => '0']]]]]],
            'boxShadow' => ['desktop' => ['value' => ['color' => 'rgba(0,0,0,0.2)']]],
        ]]];
        $this->assertSame([], \Atlas\Design\check_markup($this->module('group', $attrs)));
    }

    public function test_global_colour_references_are_checked(): void
    {
        \Atlas\Design\save($this->record());
        $ref = static fn(string $id): string => '$variable({"type":"color","value":{"name":"' . $id . '","settings":{}}})$';
        $nope = \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['color' => $ref('gcid-nope')])));
        $this->assertSame(['unknown_global_color'], $this->rules($nope));
        $this->assertSame('gcid-nope', $nope[0]['value']);

        $own = \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['color' => $ref('gcid-brand')])));
        $this->assertSame([], $own);
    }

    public function test_divi_global_colours_count_as_known(): void
    {
        $this->with_divi();
        \ET\Builder\Packages\GlobalData\GlobalData::$colors = ['gcid-site-wide' => ['color' => '#123456']];
        \Atlas\Design\save($this->record());
        $ref = '$variable({"type":"color","value":{"name":"gcid-site-wide","settings":{}}})$';
        $this->assertSame([], \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['color' => $ref]))));
    }

    public function test_unknown_font_is_flagged(): void
    {
        \Atlas\Design\save($this->record());
        $f = \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['family' => 'Comic Sans'])));
        $this->assertSame(['unknown_font'], $this->rules($f));
        $this->assertSame([], \Atlas\Design\check_markup($this->module('heading', $this->font_attrs(['family' => 'Inter']))));
    }

    public function test_off_scale_font_size_is_flagged_and_clamp_is_skipped(): void
    {
        \Atlas\Design\save($this->record());
        $bad = \Atlas\Design\check_markup($this->module('text', $this->font_attrs(['size' => '17px'])));
        $this->assertSame(['off_scale_font_size'], $this->rules($bad));
        $this->assertStringContainsString('16px', $bad[0]['suggestion']);

        $this->assertSame([], \Atlas\Design\check_markup($this->module('text', $this->font_attrs(['size' => 'clamp(16px, 2vw, 24px)']))));
        $this->assertSame([], \Atlas\Design\check_markup($this->module('text', $this->font_attrs(['size' => '18px']))));
    }

    public function test_off_scale_radius_is_flagged(): void
    {
        \Atlas\Design\save($this->record());
        $attrs = ['module' => ['decoration' => ['border' => ['desktop' => ['value' => ['radius' => ['topLeft' => '13px', 'sync' => 'on']]]]]]];
        $f = \Atlas\Design\check_markup($this->module('group', $attrs));
        $this->assertSame(['off_scale_radius'], $this->rules($f));
        $attrs['module']['decoration']['border']['desktop']['value']['radius']['topLeft'] = '20px';
        $this->assertSame([], \Atlas\Design\check_markup($this->module('group', $attrs)));
    }

    public function test_markup_without_findings_is_clean_for_gutenberg_too(): void
    {
        \Atlas\Design\save($this->record());
        $this->assertSame([], \Atlas\Design\check_markup("<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->"));
    }

    // ---- css checks ----

    public function test_css_colour_not_in_the_record_is_flagged(): void
    {
        \Atlas\Design\save($this->record());
        $css = ".a { color: #0F1226; }\n.b { color: #123456; }\n.c { box-shadow: 0 2px 4px rgba(0,0,0,.2); }";
        $f = \Atlas\Design\check_css($css);
        $this->assertSame(['unknown_color'], $this->rules($f));
        $this->assertSame(2, $f[0]['line']);
        $this->assertSame('#123456', $f[0]['value']);
    }

    public function test_css_font_size_radius_and_font_are_checked(): void
    {
        \Atlas\Design\save($this->record());
        $css = ".a { font-size: 17px; border-radius: 13px; font-family: 'Comic Sans', sans-serif; }\n.b { font-size: clamp(16px,2vw,20px); font-family: Inter, sans-serif; border-radius: 8px; }";
        $f = \Atlas\Design\check_css($css);
        $this->assertEqualsCanonicalizing(['off_scale_font_size', 'off_scale_radius', 'unknown_font'], $this->rules($f));
        foreach ($f as $finding) {
            $this->assertSame(1, $finding['line']);
        }
    }

    // ---- abilities ----

    public function test_abilities_are_registered_with_hints(): void
    {
        foreach (['get-design', 'save-design', 'check-design'] as $short) {
            $ability = wp_get_ability('atlas/' . $short);
            $this->assertNotNull($ability, $short);
            $this->assertTrue($ability->get_meta()['mcp']['public']);
            $this->assertNotSame('', $ability->get_meta()['annotations']['instructions']);
        }
        $this->assertTrue(wp_get_ability('atlas/get-design')->get_meta()['annotations']['readonly']);
        $this->assertTrue(wp_get_ability('atlas/check-design')->get_meta()['annotations']['readonly']);
    }

    public function test_save_get_and_check_through_abilities(): void
    {
        $saved = wp_get_ability('atlas/save-design')->execute($this->record());
        $this->assertTrue($saved['saved']);
        $this->assertSame('Acme', wp_get_ability('atlas/get-design')->execute([])['name']);

        $markup = $this->module('heading', $this->font_attrs(['color' => '#ff0000']));
        $r = wp_get_ability('atlas/check-design')->execute(['markup' => $markup]);
        $this->assertFalse($r['ok']);
        $this->assertSame(['literal_color'], $this->rules($r['findings']));

        $css = wp_get_ability('atlas/check-design')->execute(['css' => '.a{color:#0f1226}']);
        $this->assertTrue($css['ok']);
    }

    public function test_check_design_can_read_a_post(): void
    {
        wp_get_ability('atlas/save-design')->execute($this->record());
        $id = self::factory()->post->create(['post_type' => 'page', 'post_content' => $this->module('heading', $this->font_attrs(['color' => '#ff0000']))]);
        $r = wp_get_ability('atlas/check-design')->execute(['post_id' => $id]);
        $this->assertFalse($r['ok']);
        $missing = wp_get_ability('atlas/check-design')->execute(['post_id' => 999999]);
        $this->assertWPError($missing);
        $this->assertSame('atlas_post_not_found', $missing->get_error_code());
    }

    public function test_check_design_needs_exactly_one_input(): void
    {
        $both = wp_get_ability('atlas/check-design')->execute(['markup' => 'x', 'css' => 'y']);
        $this->assertWPError($both);
        $this->assertSame('atlas_design_invalid', $both->get_error_code());
        $none = wp_get_ability('atlas/check-design')->execute([]);
        $this->assertWPError($none);
        $this->assertSame('atlas_design_invalid', $none->get_error_code());
    }

    public function test_save_design_through_ability_refuses_an_invalid_record(): void
    {
        $bad = $this->record();
        $bad['colors'] = ['brand' => 'red'];
        $r = wp_get_ability('atlas/save-design')->execute($bad);
        $this->assertWPError($r);
        $this->assertSame('atlas_design_invalid', $r->get_error_code());
    }
}
