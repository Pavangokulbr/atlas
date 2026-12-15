<?php

/**
 * Registers Atlas's ability categories and abilities with the core Abilities API.
 */

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

require_once __DIR__ . '/define.php';
require_once __DIR__ . '/wp-cli.php';

function register_categories(): void
{
    wp_register_ability_category('atlas-files', [
        'label' => __('Atlas: files', 'atlas'),
        'description' => __('Read, write, edit and delete files inside the WordPress folder, with backups.', 'atlas'),
    ]);
    wp_register_ability_category('atlas-code', [
        'label' => __('Atlas: code', 'atlas'),
        'description' => __('Run PHP and WP-CLI on this site, and manage sandbox plugins.', 'atlas'),
    ]);
    wp_register_ability_category('atlas-knowledge', [
        'label' => __('Atlas: knowledge', 'atlas'),
        'description' => __('Skills, team instructions and the site design system.', 'atlas'),
    ]);
    wp_register_ability_category('atlas-site', [
        'label' => __('Atlas: site', 'atlas'),
        'description' => __('Site briefing, media uploads and cache purging.', 'atlas'),
    ]);
}

/**
 * Each file below calls define() once when required.
 */
function register_all(): void
{
    $files = [
        'read-file.php',
        'list-directory.php',
        'write-file.php',
        'edit-file.php',
        'delete-file.php',
        'restore-backup.php',
        'sandbox-files.php',
        'execute-php.php',
        'agent-context.php',
        'create-upload-link.php',
        'purge-cache.php',
        'skills.php',
        'design.php',
        'blocks.php',
        'divi.php',
    ];
    // run-wp-cli exists only where WP-CLI can actually run, so agents never see an ability that always fails.
    if (wp_cli_command() !== null) {
        $files[] = 'run-wp-cli.php';
    }
    foreach ($files as $file) {
        require_once __DIR__ . '/' . $file;
    }
}
