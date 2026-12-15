<?php

declare(strict_types=1);

use function Atlas\Paths\allowed_roots;
use function Atlas\Paths\relative;
use function Atlas\Paths\resolve;

final class PathsTest extends WP_UnitTestCase
{
    public function test_relative_path_resolves_from_abspath(): void
    {
        $this->assertSame(wp_normalize_path(realpath(ABSPATH . 'wp-load.php')), resolve('wp-load.php'));
    }

    public function test_absolute_path_inside_root_resolves(): void
    {
        $this->assertSame(wp_normalize_path(realpath(ABSPATH . 'wp-load.php')), resolve(ABSPATH . 'wp-load.php'));
    }

    /** @dataProvider escaping_paths */
    public function test_paths_outside_root_are_refused(string $path, string $code): void
    {
        $r = resolve($path, false);
        $this->assertWPError($r);
        $this->assertSame($code, $r->get_error_code());
    }

    public static function escaping_paths(): array
    {
        return [
            'dotdot' => ['../../etc/passwd', 'atlas_path_outside_root'],
            'absolute' => ['/etc/passwd', 'atlas_path_outside_root'],
            'backslash' => ['..\\..\\etc\\passwd', 'atlas_path_outside_root'],
            'nullbyte' => ["wp-load.php\0.txt", 'atlas_path_invalid'],
            'empty' => ['', 'atlas_path_invalid'],
            'dotdot inside missing tail' => ['wp-content/no-such-dir/../../../../etc/passwd', 'atlas_path_outside_root'],
        ];
    }

    public function test_symlink_escaping_root_is_refused(): void
    {
        $link = WP_CONTENT_DIR . '/atlas-test-link';
        @unlink($link);
        symlink('/etc', $link);
        try {
            $this->assertSame('atlas_path_outside_root', resolve('wp-content/atlas-test-link/passwd')->get_error_code());
        } finally {
            unlink($link);
        }
    }

    public function test_dangling_symlink_pointing_outside_root_is_refused(): void
    {
        // The link target does not exist yet, so realpath() cannot follow it; a write would create it outside the root.
        $link = WP_CONTENT_DIR . '/atlas-dangling';
        @unlink($link);
        symlink('/tmp/atlas-no-such-dir-' . getmypid() . '/authorized_keys', $link);
        try {
            $this->assertSame('atlas_path_outside_root', resolve('wp-content/atlas-dangling', false)->get_error_code());
        } finally {
            unlink($link);
        }
    }

    public function test_missing_file_is_not_found_when_required(): void
    {
        $this->assertSame('atlas_path_not_found', resolve('wp-content/atlas-missing.txt')->get_error_code());
    }

    public function test_new_file_in_existing_folder_resolves_when_not_required_to_exist(): void
    {
        $this->assertStringEndsWith('wp-content/new-file.txt', resolve('wp-content/new-file.txt', false));
    }

    public function test_allowed_roots_have_trailing_slash(): void
    {
        foreach (allowed_roots() as $root) {
            $this->assertStringEndsWith('/', $root);
        }
    }

    public function test_relative_strips_abspath(): void
    {
        $this->assertSame('wp-content/x.txt', relative(wp_normalize_path(ABSPATH) . 'wp-content/x.txt'));
    }
}
