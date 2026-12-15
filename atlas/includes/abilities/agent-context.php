<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/agent-context', [
    'label' => __('Site briefing', 'atlas'),
    'description' => __('Call this first in every session. Returns WordPress and PHP versions, theme and page builder, active plugins, cache layers, sandbox state, the skills available (load the ones that match your task with atlas/skill-get), team instructions, the design system summary and Divi Theme Builder templates.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Call first in every session and after each sandbox change.',
    'execute' => static function (array $input): array {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $theme = wp_get_theme();
        $parent = $theme->parent() ?: $theme;
        $is_divi5 = $theme->get_template() === 'Divi' && version_compare((string) $parent->get('Version'), '5.0', '>=');

        $divi = \Atlas\Divi\available();

        $all_plugins = get_plugins();
        $plugins = [];
        foreach ((array) get_option('active_plugins', []) as $file) {
            $plugins[] = [
                'name' => (string) ($all_plugins[$file]['Name'] ?? $file),
                'version' => (string) ($all_plugins[$file]['Version'] ?? ''),
                'file' => (string) $file,
            ];
        }

        return [
            'site' => [
                'name' => get_bloginfo('name'),
                'url' => site_url(),
                'home' => home_url(),
                'wp_version' => get_bloginfo('version'),
                'php_version' => PHP_VERSION,
                'environment_type' => wp_get_environment_type(),
                'multisite' => is_multisite(),
            ],
            'theme' => [
                'name' => (string) $theme->get('Name'),
                'version' => (string) $theme->get('Version'),
                'template' => $theme->get_template(),
                'parent' => $theme->parent() ? (string) $parent->get('Name') : null,
            ],
            'builders' => ['divi5' => $is_divi5, 'gutenberg' => true],
            'plugins' => $plugins,
            'caches' => [
                'litespeed' => defined('LSCWP_V'),
                'divi_static_css' => class_exists('ET_Core_PageResource'),
                'object_cache' => (bool) wp_using_ext_object_cache(),
            ],
            'sandbox' => [
                'safe_mode' => \Atlas\Sandbox\is_safe_mode(),
                'crash' => \Atlas\Sandbox\crash_info(),
                'files' => \Atlas\Sandbox\files(),
            ],
            'atlas' => [
                'version' => ATLAS_VERSION,
                'wp_cli_available' => wp_cli_command() !== null,
            ],
            'instructions' => \Atlas\Instructions\for_agent(),
            'skills' => array_map(
                static fn(array $s): array => ['name' => $s['name'], 'description' => $s['description'], 'source' => $s['source']],
                array_values(array_filter(\Atlas\Skills\all(), static fn(array $s): bool => $s['enabled'])),
            ),
            'design' => \Atlas\Design\summary(),
            'divi' => $divi ? ['templates' => \Atlas\Divi\templates()] : null,
            'libraries' => $divi || $is_divi5 ? ['divi' => ATLAS_DN] : null,
        ];
    },
]);
