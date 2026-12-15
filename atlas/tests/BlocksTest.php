<?php

declare(strict_types=1);

final class BlocksTest extends WP_UnitTestCase
{
    private const V = '{"builderVersion":"5.0.0"}';

    private function page(string $inner): string
    {
        return "<!-- wp:divi/placeholder -->\n" . $inner . "\n<!-- /wp:divi/placeholder -->";
    }

    private function wrap(string $name, string $inner): string
    {
        return "<!-- wp:$name " . self::V . " -->\n$inner\n<!-- /wp:$name -->";
    }

    private function leaf(string $name, string $attrs = self::V): string
    {
        return "<!-- wp:$name $attrs /-->";
    }

    private function ok(string $m): array
    {
        return \Atlas\Blocks\validate($m);
    }

    private function problems_text(array $r): string
    {
        return implode('; ', $r['problems']);
    }

    public function test_valid_divi_page_passes(): void
    {
        $m = $this->page($this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text')))));
        $r = $this->ok($m);
        $this->assertTrue($r['valid'], $this->problems_text($r));
        $this->assertSame('divi5', $r['builder']);
        $this->assertSame(5, $r['blocks']);
    }

    public function test_pcre_failure_fails_closed(): void
    {
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $r = $this->ok("<!-- wp:paragraph {\"a\":1} -->\n<p>" . str_repeat('x', 500) . "</p>\n<!-- /wp:paragraph -->");
        } finally {
            ini_set('pcre.jit', (string) $jit);
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('too large or complex', $this->problems_text($r));
    }

    public function test_row_directly_in_placeholder_is_refused(): void
    {
        $r = $this->ok($this->page($this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text')))));
        $this->assertFalse($r['valid']);
        $this->assertMatchesRegularExpression('#divi/row.*divi/placeholder#', $this->problems_text($r));
    }

    public function test_module_directly_in_row_is_refused(): void
    {
        $r = $this->ok($this->page($this->wrap('divi/section', $this->wrap('divi/row', $this->leaf('divi/text')))));
        $this->assertFalse($r['valid']);
        $this->assertMatchesRegularExpression('#divi/text.*divi/row#', $this->problems_text($r));
    }

    public function test_section_inside_column_is_refused(): void
    {
        $inner = $this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text'))));
        $r = $this->ok($this->page($this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $inner)))));
        $this->assertFalse($r['valid']);
        $this->assertMatchesRegularExpression('#divi/section.*divi/column#', $this->problems_text($r));
    }

    public function test_divi_blocks_without_placeholder_are_refused(): void
    {
        $r = $this->ok($this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text')))));
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('divi/placeholder', $this->problems_text($r));
    }

    public function test_bad_json_is_reported_with_block_name(): void
    {
        $m = $this->page($this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text', '{"a":}')))));
        $r = $this->ok($m);
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('bad JSON in divi/text', $this->problems_text($r));
    }

    public function test_unbalanced_blocks_are_reported(): void
    {
        $r = $this->ok("<!-- wp:core/group -->\n<!-- wp:core/paragraph -->\n<p>x</p>\n<!-- /wp:core/paragraph -->");
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('core/group', $this->problems_text($r));
    }

    public function test_unregistered_block_is_refused_but_placeholder_is_not(): void
    {
        $r = $this->ok("<!-- wp:acme/nope -->\n<p>x</p>\n<!-- /wp:acme/nope -->");
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('acme/nope', $this->problems_text($r));
        // The placeholder is not a registered type, but it must never be reported as one.
        $page = $this->ok($this->page($this->wrap('divi/section', $this->wrap('divi/row', $this->wrap('divi/column', $this->leaf('divi/text'))))));
        $this->assertStringNotContainsString('divi/placeholder is not', $this->problems_text($page));
    }

    public function test_core_block_unregistered_server_side_is_accepted_when_shipped_with_wordpress(): void
    {
        // Divi 5 unregisters core/heading on the server while the editor still handles it.
        $registry = WP_Block_Type_Registry::get_instance();
        $heading = $registry->get_registered('core/heading');
        $this->assertNotNull($heading, 'core/heading should be registered by default');
        $registry->unregister('core/heading');
        try {
            $m = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->";
            $r = $this->ok($m);
            $this->assertTrue($r['valid'], $this->problems_text($r));
        } finally {
            if (!$registry->is_registered('core/heading')) {
                $registry->register($heading);
            }
        }
    }

    public function test_made_up_core_block_is_still_refused(): void
    {
        $r = $this->ok("<!-- wp:core/not-a-block -->\n<p>x</p>\n<!-- /wp:core/not-a-block -->");
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('core/not-a-block is not a registered block type', $this->problems_text($r));
    }

    public function test_stray_text_between_blocks_is_refused(): void
    {
        $r = $this->ok("<!-- wp:core/paragraph -->\n<p>a</p>\n<!-- /wp:core/paragraph -->\nstray words\n<!-- wp:core/paragraph -->\n<p>b</p>\n<!-- /wp:core/paragraph -->");
        $this->assertFalse($r['valid']);
        $this->assertStringContainsString('text between blocks', $this->problems_text($r));
    }

    public function test_valid_gutenberg_markup_passes(): void
    {
        $m = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Body</p>\n<!-- /wp:paragraph -->";
        $r = $this->ok($m);
        $this->assertTrue($r['valid'], $this->problems_text($r));
        $this->assertSame('gutenberg', $r['builder']);
        $this->assertSame(2, $r['blocks']);
    }

    public function test_builder_of_plain_html_is_classic(): void
    {
        $this->assertSame('classic', \Atlas\Blocks\builder_of('<p>just html</p>'));
        $this->assertSame('divi5', \Atlas\Blocks\builder_of('<!-- wp:divi/placeholder --><!-- /wp:divi/placeholder -->'));
        $this->assertSame('gutenberg', \Atlas\Blocks\builder_of('<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->'));
    }

    public function test_as_error_lists_problems(): void
    {
        $report = ['valid' => false, 'problems' => ['one', 'two'], 'blocks' => 0, 'builder' => 'classic'];
        $e = \Atlas\Blocks\as_error($report);
        $this->assertWPError($e);
        $this->assertSame('atlas_invalid_markup', $e->get_error_code());
        $this->assertStringContainsString('one', $e->get_error_message());
        $this->assertSame(['status' => 400, 'problems' => ['one', 'two']], $e->get_error_data());
    }
}
