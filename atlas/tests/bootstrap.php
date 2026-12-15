<?php

declare(strict_types=1);

// PHPUnit bootstrap for Atlas. Runs inside the wp-env tests-cli container.

require_once dirname(__DIR__) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');
define('WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php');

$atlas_wp_tests_dir = getenv('WP_PHPUNIT__DIR');
if (!is_string($atlas_wp_tests_dir) || $atlas_wp_tests_dir === '') {
    $atlas_wp_tests_dir = dirname(__DIR__) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $atlas_wp_tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function (): void {
    // Start every run with an empty test-site sandbox, so files left by an aborted run are not loaded.
    $sandbox = WP_CONTENT_DIR . '/atlas-sandbox/';
    foreach (is_dir($sandbox) ? (scandir($sandbox) ?: []) : [] as $name) {
        if (is_file($sandbox . $name) && !in_array($name, ['index.php', '.htaccess'], true)) {
            unlink($sandbox . $name);
        }
    }

    $main = dirname(__DIR__) . '/atlas.php';
    if (file_exists($main)) {
        require $main;
    }
});

require $atlas_wp_tests_dir . '/includes/bootstrap.php';

/**
 * Delete a directory tree created by a test. Test helper only.
 */
function atlas_test_rmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
