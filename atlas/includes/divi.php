<?php

/**
 * Divi Theme Builder data: templates, their header/body/footer layouts and which template uses which.
 * Templates are posts of "et_template"; layouts are posts of et_header_layout, et_body_layout and
 * et_footer_layout. A template points at its layouts with the meta _et_{area}_layout_id.
 */

declare(strict_types=1);

namespace Atlas\Divi;

if (!defined('ABSPATH')) {
    exit();
}

const TEMPLATE_TYPE = 'et_template';
const AREAS = ['header' => 'et_header_layout', 'body' => 'et_body_layout', 'footer' => 'et_footer_layout'];

function available(): bool
{
    return post_type_exists(TEMPLATE_TYPE);
}

function missing(): \WP_Error
{
    return new \WP_Error('atlas_divi_missing', __('The Divi Theme Builder is not available on this site.', 'atlas'), ['status' => 400]);
}

/**
 * @return list<\WP_Post>
 */
function posts_of(string|array $type): array
{
    return get_posts([
        'post_type' => $type,
        'post_status' => ['publish', 'draft', 'private', 'pending'],
        'numberposts' => -1,
        'orderby' => 'ID',
        'order' => 'ASC',
    ]);
}

/**
 * @return list<array{id: int, title: string, enabled: bool, use_on: list<string>, header: int, body: int, footer: int}>
 */
function templates(): array
{
    if (!available()) {
        return [];
    }
    $list = [];
    foreach (posts_of(TEMPLATE_TYPE) as $post) {
        $list[] = [
            'id' => (int) $post->ID,
            'title' => $post->post_title,
            'enabled' => get_post_meta($post->ID, '_et_enabled', true) === '1',
            'use_on' => array_values(array_map('strval', get_post_meta($post->ID, '_et_use_on', false))),
            'header' => (int) get_post_meta($post->ID, '_et_header_layout_id', true),
            'body' => (int) get_post_meta($post->ID, '_et_body_layout_id', true),
            'footer' => (int) get_post_meta($post->ID, '_et_footer_layout_id', true),
        ];
    }
    return $list;
}

/**
 * @return list<array{id: int, title: string, area: string, modified_gmt: string, used_by: list<int>}>
 */
function layouts(?string $area = null): array
{
    if (!available()) {
        return [];
    }
    $types = $area !== null && isset(AREAS[$area]) ? [$area => AREAS[$area]] : AREAS;
    $templates = templates();
    $list = [];
    foreach ($types as $name => $type) {
        foreach (posts_of($type) as $post) {
            $used_by = [];
            foreach ($templates as $template) {
                if ($template[$name] === (int) $post->ID) {
                    $used_by[] = $template['id'];
                }
            }
            $list[] = [
                'id' => (int) $post->ID,
                'title' => $post->post_title,
                'area' => $name,
                'modified_gmt' => $post->post_modified_gmt,
                'used_by' => $used_by,
            ];
        }
    }
    return $list;
}

/**
 * The area name of a layout post, or null when the post is not a Theme Builder layout.
 */
function area_of(?\WP_Post $post): ?string
{
    if (!$post) {
        return null;
    }
    $area = array_search($post->post_type, AREAS, true);
    return $area === false ? null : (string) $area;
}

function clear_static_css(): void
{
    if (class_exists('ET_Core_PageResource') && method_exists('ET_Core_PageResource', 'remove_static_resources')) {
        \ET_Core_PageResource::remove_static_resources('all', 'all');
    }
}
