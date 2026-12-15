<?php

/**
 * Admin menu and hooks for Atlas's screens.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/abilities-page.php';
require_once __DIR__ . '/sandbox-page.php';
require_once __DIR__ . '/skills-page.php';
require_once __DIR__ . '/instructions-page.php';
require_once __DIR__ . '/design-page.php';
require_once __DIR__ . '/admin-bar.php';
require_once __DIR__ . '/notices.php';

function register_menus(): void
{
    add_menu_page(__('Atlas', 'atlas'), 'Atlas', 'manage_options', 'atlas', __NAMESPACE__ . '\render_connect_page', 'dashicons-admin-site-alt3', 3);
    add_submenu_page('atlas', __('Connect', 'atlas'), __('Connect', 'atlas'), 'manage_options', 'atlas', __NAMESPACE__ . '\render_connect_page');
    add_submenu_page('atlas', __('Activity', 'atlas'), __('Activity', 'atlas'), 'manage_options', 'atlas-activity', __NAMESPACE__ . '\render_activity_page');
    add_submenu_page('atlas', __('Abilities', 'atlas'), __('Abilities', 'atlas'), 'manage_options', 'atlas-abilities', __NAMESPACE__ . '\render_abilities_page');
    add_submenu_page('atlas', __('Sandbox', 'atlas'), __('Sandbox', 'atlas'), 'manage_options', 'atlas-sandbox', __NAMESPACE__ . '\render_sandbox_page');
    add_submenu_page('atlas', __('Skills', 'atlas'), __('Skills', 'atlas'), 'manage_options', 'atlas-skills', __NAMESPACE__ . '\render_skills_page');
    add_submenu_page('atlas', __('Instructions', 'atlas'), __('Instructions', 'atlas'), 'manage_options', 'atlas-instructions', __NAMESPACE__ . '\render_instructions_page');
    add_submenu_page('atlas', __('Design', 'atlas'), __('Design', 'atlas'), 'manage_options', 'atlas-design', __NAMESPACE__ . '\render_design_page');
}

function boot(): void
{
    add_action('admin_menu', __NAMESPACE__ . '\register_menus');
    add_action('admin_bar_menu', __NAMESPACE__ . '\admin_bar_node', 999);
    add_action('admin_head', __NAMESPACE__ . '\admin_bar_assets');
    add_action('wp_head', __NAMESPACE__ . '\admin_bar_assets');
    add_action('admin_notices', __NAMESPACE__ . '\render_notices');
    add_action('admin_enqueue_scripts', __NAMESPACE__ . '\enqueue_connect_assets');
    register_actions();
}
