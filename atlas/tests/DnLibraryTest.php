<?php

declare(strict_types=1);

final class DnLibraryTest extends WP_UnitTestCase
{
    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();
        require_once ATLAS_DN;
    }

    public function test_library_defines_the_builder_functions(): void
    {
        foreach (['dn_section', 'dn_page', 'dn_c', 'dn_wrap', 'dn_validate'] as $fn) {
            $this->assertTrue(function_exists($fn), $fn);
        }
    }

    public function test_global_colour_reference(): void
    {
        $this->assertSame('$variable({"type":"color","value":{"name":"gcid-brand","settings":{}}})$', dn_c('brand'));
    }

    public function test_validate_uses_the_atlas_validator(): void
    {
        $bad = dn_wrap(dn_m('row', [], dn_m('column', [], dn_m('text'))));
        $problems = dn_validate($bad);
        $this->assertNotEmpty($problems);
        $this->assertStringContainsString('divi/row', implode('; ', $problems));
    }

    public function test_validate_accepts_a_correct_page(): void
    {
        $good = dn_wrap(dn_m('section', [], dn_m('row', [], dn_m('column', [], dn_m('text')))));
        $this->assertSame([], dn_validate($good));
    }

    public function test_page_refuses_bad_markup_before_saving(): void
    {
        $bad = dn_wrap(dn_m('row', [], dn_m('column', [], dn_m('text'))));
        try {
            dn_page('Bad page', 'atlas-bad-page', $bad);
            $this->fail('dn_page should have thrown');
        } catch (Exception $e) {
            $this->assertStringContainsString('divi/row', $e->getMessage());
        }
        $this->assertNull(get_page_by_path('atlas-bad-page'));
    }
}
