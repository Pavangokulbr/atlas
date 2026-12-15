<?php

declare(strict_types=1);

use function Atlas\Lint\check_php;

final class LintTest extends WP_UnitTestCase
{
    public function test_valid_php_passes(): void
    {
        $this->assertTrue(check_php('<?php echo 1;'));
    }

    public function test_parse_error_reports_line(): void
    {
        $r = check_php("<?php\n\necho 1\n");
        $this->assertWPError($r);
        $this->assertSame('atlas_php_parse_error', $r->get_error_code());
        $this->assertMatchesRegularExpression('/line \d+/', $r->get_error_message());
    }

    public function test_html_without_php_passes(): void
    {
        $this->assertTrue(check_php('<p>Hello</p>'));
    }
}
