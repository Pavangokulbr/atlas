<?php

/**
 * Plugin Name: Atlas
 * Plugin URI: https://github.com/Pavangokulbr/atlas
 * Description: Senior WordPress manager for coding agents over MCP. Safe file, PHP and WP-CLI tools with backups and an audit log.
 * Author: Pavan Gokul
 * Author URI: https://github.com/Pavangokulbr
 * Version: 0.3.2
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Text Domain: atlas
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

define('ATLAS_VERSION', '0.3.2');
define('ATLAS_FILE', __FILE__);
define('ATLAS_DIR', plugin_dir_path(__FILE__));
define('ATLAS_URL', plugin_dir_url(__FILE__));
define('ATLAS_MAX_EXECUTION_TIME', 30);
// Bundled Divi 5 builder library; skills tell agents to load it with require_once ATLAS_DN.
define('ATLAS_DN', ATLAS_DIR . 'lib/divi/dn.php');

// Atlas needs the core Abilities API (WordPress 6.9) and PHP 8.1 language features.
$atlas_wp_version = (string) ($GLOBALS['wp_version'] ?? '0');
if (version_compare($atlas_wp_version, '6.9', '<') || version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('Atlas needs WordPress 6.9 or later and PHP 8.1 or later. It is not running on this site.', 'atlas')
            . '</p></div>';
    });
    return;
}

// Every Atlas source file, in load order. Later files may use functions from earlier ones.
$atlas_includes = [
    'settings.php',
    'gate.php',
    'paths.php',
    'files.php',
    'audit.php',
    'hub.php',
    'mcp.php',
    'backups.php',
    'lint.php',
    'blocks.php',
    'skills.php',
    'instructions.php',
    'design.php',
    'divi.php',
    'cron.php',
    'abilities/register.php',
    'sandbox.php',
    'upload-route.php',
    'admin/menu.php',
];

foreach ($atlas_includes as $atlas_include) {
    require_once ATLAS_DIR . 'includes/' . $atlas_include;
}

register_activation_hook(ATLAS_FILE, 'Atlas\Audit\install');
\Atlas\Audit\maybe_install();

register_activation_hook(ATLAS_FILE, 'Atlas\Cron\schedule');
register_deactivation_hook(ATLAS_FILE, 'Atlas\Cron\unschedule');
add_action('init', 'Atlas\Cron\schedule');
add_action(\Atlas\Cron\HOOK, 'Atlas\Cron\run_daily');

// A site that now answers on a different host switches Atlas off before anything else runs.
\Atlas\Settings\check_domain_lock();

// Abilities are always registered; their shared permission gate refuses them while Atlas is off.
// The Abilities Hub applies its choices to every ability as it is registered, Atlas's and other plugins'.
add_filter('wp_register_ability_args', 'Atlas\Hub\filter_args', 10, 2);
add_action('wp_abilities_api_categories_init', 'Atlas\Abilities\register_categories');
add_action('wp_abilities_api_init', 'Atlas\Abilities\register_all');
add_action('rest_api_init', 'Atlas\Upload\register_route');
add_action('rest_api_init', 'Atlas\Mcp\register_disabled_route');
\Atlas\Admin\boot();

// The MCP endpoint exists only while Atlas is switched on.
if (\Atlas\Settings\is_enabled()) {
    \Atlas\Mcp\boot();
}

// Sandbox plugins are site features: they load on every request, even while Atlas is switched off.
add_action('admin_notices', 'Atlas\Sandbox\render_safe_mode_notice');
\Atlas\Sandbox\prepare_dir();
\Atlas\Sandbox\load();
