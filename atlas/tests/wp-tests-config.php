<?php

// WordPress test-suite configuration for the wp-env tests-cli container.
// The test suite drops and recreates every table with this prefix, so it must
// only ever point at the throwaway tests database.

define('ABSPATH', '/var/www/html/');

define('DB_NAME', getenv('WORDPRESS_DB_NAME') ?: 'tests-wordpress');
define('DB_USER', getenv('WORDPRESS_DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('WORDPRESS_DB_PASSWORD') ?: 'password');
define('DB_HOST', getenv('WORDPRESS_DB_HOST') ?: 'tests-mysql');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

$table_prefix = 'wptests_';

define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'Atlas Tests');
define('WP_PHP_BINARY', 'php');
define('WP_DEBUG', true);
define('WPLANG', '');
