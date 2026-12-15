<?php

/**
 * Admin actions: switch Atlas on or off, clear sandbox safe mode, enable or disable a sandbox file.
 *
 * Each admin-post handler checks the capability and its nonce, acts, then redirects back.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function handle_toggle(string $target): void
{
    if ($target === 'on') {
        \Atlas\Settings\enable();
    } elseif ($target === 'off') {
        \Atlas\Settings\disable();
    }
}

function handle_clear_safe_mode(): void
{
    \Atlas\Sandbox\clear_safe_mode();
}

/**
 * @return true|\WP_Error
 */
function handle_sandbox_file(string $name, string $target): bool|\WP_Error
{
    return $target === 'on' ? \Atlas\Sandbox\enable($name) : \Atlas\Sandbox\disable($name);
}

/**
 * @return true|\WP_Error
 */
function handle_skill_save(string $markdown, bool $enabled): bool|\WP_Error
{
    $saved = \Atlas\Skills\save($markdown, $enabled);
    return is_wp_error($saved) ? $saved : true;
}

/**
 * @return true|\WP_Error
 */
function handle_skill_delete(string $name): bool|\WP_Error
{
    return \Atlas\Skills\delete($name);
}

/**
 * @return true|\WP_Error
 */
function handle_instructions_save(string $text): bool|\WP_Error
{
    \Atlas\Instructions\set_team($text);
    return true;
}

/**
 * @return true|\WP_Error
 */
function handle_design_save(string $json): bool|\WP_Error
{
    $record = json_decode($json, true);
    if (!is_array($record) || ($record !== [] && array_is_list($record))) {
        return new \WP_Error('atlas_design_invalid', __('The design must be a JSON object, for example {"name":"Acme","colors":{"brand":"#5b5bf0"}}.', 'atlas'));
    }
    $saved = \Atlas\Design\save($record);
    return is_wp_error($saved) ? $saved : true;
}

/**
 * @param list<string> $listed
 * @param list<string> $enabled
 * @return true|\WP_Error
 */
function handle_abilities_save(array $listed, array $enabled): bool|\WP_Error
{
    \Atlas\Hub\save($listed, $enabled);
    return true;
}

function register_actions(): void
{
    add_action('admin_post_atlas_abilities_save', __NAMESPACE__ . '\on_abilities_save');
    add_action('admin_post_atlas_toggle', __NAMESPACE__ . '\on_toggle');
    add_action('admin_post_atlas_clear_safe_mode', __NAMESPACE__ . '\on_clear_safe_mode');
    add_action('admin_post_atlas_sandbox_file', __NAMESPACE__ . '\on_sandbox_file');
    add_action('admin_post_atlas_skill_save', __NAMESPACE__ . '\on_skill_save');
    add_action('admin_post_atlas_skill_delete', __NAMESPACE__ . '\on_skill_delete');
    add_action('admin_post_atlas_instructions_save', __NAMESPACE__ . '\on_instructions_save');
    add_action('admin_post_atlas_design_save', __NAMESPACE__ . '\on_design_save');
}

/**
 * Show the outcome of a handler on the next screen: the error, or the success text.
 *
 * @param true|\WP_Error $result
 */
function report(bool|\WP_Error $result, string $success): void
{
    if (is_wp_error($result)) {
        queue_notice('error', $result->get_error_message());
    } else {
        queue_notice('success', $success);
    }
}

function on_skill_save(): void
{
    guard('atlas_skill_save');
    $markdown = wp_unslash((string) ($_POST['markdown'] ?? ''));
    report(handle_skill_save($markdown, !empty($_POST['enabled'])), __('Skill saved.', 'atlas'));
    wp_safe_redirect(admin_url('admin.php?page=atlas-skills'));
    exit;
}

function on_skill_delete(): void
{
    guard('atlas_skill_delete');
    report(handle_skill_delete(sanitize_key((string) ($_POST['name'] ?? ''))), __('Skill deleted.', 'atlas'));
    wp_safe_redirect(admin_url('admin.php?page=atlas-skills'));
    exit;
}

function on_abilities_save(): void
{
    guard('atlas_abilities_save');
    $names = static fn(string $key): array => array_values(array_filter(
        array_map('sanitize_text_field', array_map('wp_unslash', (array) ($_POST[$key] ?? []))),
        'is_string',
    ));
    report(handle_abilities_save($names('listed'), $names('enabled')), __('Abilities saved.', 'atlas'));
    wp_safe_redirect(admin_url('admin.php?page=atlas-abilities'));
    exit;
}

function on_instructions_save(): void
{
    guard('atlas_instructions_save');
    report(handle_instructions_save(wp_unslash((string) ($_POST['instructions'] ?? ''))), __('Instructions saved.', 'atlas'));
    back();
}

function on_design_save(): void
{
    guard('atlas_design_save');
    report(handle_design_save(wp_unslash((string) ($_POST['design'] ?? ''))), __('Design saved.', 'atlas'));
    back();
}

function on_toggle(): void
{
    guard('atlas_toggle');
    handle_toggle(sanitize_key((string) ($_REQUEST['target'] ?? '')));
    back();
}

function on_clear_safe_mode(): void
{
    guard('atlas_clear_safe_mode');
    handle_clear_safe_mode();
    back();
}

function on_sandbox_file(): void
{
    guard('atlas_sandbox_file');
    $name = sanitize_file_name(wp_unslash((string) ($_REQUEST['name'] ?? '')));
    handle_sandbox_file($name, sanitize_key((string) ($_REQUEST['target'] ?? '')));
    back();
}

function guard(string $action): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to change Atlas.', 'atlas'), 403);
    }
    check_admin_referer($action);
}

function back(): void
{
    wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=atlas'));
    exit;
}

/**
 * Hidden fields and nonce for a form that posts to one of the actions above.
 */
function action_fields(string $action, array $fields = []): string
{
    $html = '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    foreach ($fields as $key => $value) {
        $html .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '">';
    }
    return $html . wp_nonce_field($action, '_wpnonce', true, false);
}
