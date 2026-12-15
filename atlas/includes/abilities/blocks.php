<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

const WRITE_STATUSES = ['draft', 'publish', 'private', 'pending'];

function post_not_found(): \WP_Error
{
    return new \WP_Error('atlas_post_not_found', __('No post with that id.', 'atlas'), ['status' => 404]);
}

/**
 * @param list<array<string, mixed>> $blocks Output of parse_blocks().
 * @return list<array{name: string, attrs: array<string, mixed>, innerBlocks: list<array<string, mixed>>}>
 */
function block_tree(array $blocks): array
{
    $tree = [];
    foreach ($blocks as $block) {
        if ($block['blockName'] === null) {
            continue;
        }
        $tree[] = [
            'name' => $block['blockName'],
            'attrs' => $block['attrs'],
            'innerBlocks' => block_tree($block['innerBlocks']),
        ];
    }
    return $tree;
}

/**
 * Save validated block markup into a new or existing post.
 *
 * @param array<string, mixed> $input
 * @return array{post_id: int, url: string, builder: string, revision_id: int|null, created: bool}|\WP_Error
 */
function write_block_content(array $input): array|\WP_Error
{
    $markup = (string) ($input['markup'] ?? '');
    $report = \Atlas\Blocks\validate($markup);
    if (!$report['valid']) {
        return \Atlas\Blocks\as_error($report);
    }
    if ($report['builder'] === 'divi5' && !\Atlas\Divi\available()) {
        return \Atlas\Divi\missing();
    }

    // The input schema limits status to WRITE_STATUSES before this runs.
    // New posts default to draft; an update without status keeps the post's current status.
    $status = isset($input['status']) ? (string) $input['status'] : null;

    $existing = null;
    if (isset($input['post_id'])) {
        $existing = get_post((int) $input['post_id']);
        if (!$existing || $existing->post_type === 'revision') {
            return post_not_found();
        }
        $expected = (string) ($input['expected_modified'] ?? '');
        if ($expected !== '' && $expected !== $existing->post_modified_gmt) {
            return new \WP_Error(
                'atlas_content_changed',
                __('The post was edited after you read it. Read it again with atlas/blocks-get-content and merge your change.', 'atlas'),
                ['status' => 409, 'modified_gmt' => $existing->post_modified_gmt],
            );
        }
        $post_type = $existing->post_type;
    } else {
        $post_type = (string) ($input['post_type'] ?? 'page');
    }
    // New and existing posts alike: only types that hold block content (not attachments, orders, menu items).
    if (!post_type_exists($post_type) || !post_type_supports($post_type, 'editor') || in_array($post_type, ['attachment', 'revision', 'nav_menu_item', \Atlas\Skills\POST_TYPE, 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles'], true)) {
        return new \WP_Error('atlas_post_type_invalid', sprintf(__('"%s" is not a post type that holds block content.', 'atlas'), $post_type), ['status' => 400]);
    }

    $post = ['post_content' => wp_slash($markup)];
    if ($status !== null || !$existing) {
        $post['post_status'] = $status ?? 'draft';
    }
    if (isset($input['title'])) {
        $post['post_title'] = wp_slash((string) $input['title']);
    }
    if ($existing) {
        $post['ID'] = $existing->ID;
    } else {
        $post['post_type'] = $post_type;
    }

    // Block markup must be stored exactly as validated; the content filters would rewrite it.
    $id = \Atlas\Blocks\without_kses(static fn() => $existing ? wp_update_post($post, true) : wp_insert_post($post, true));
    if (is_wp_error($id)) {
        return $id;
    }

    if ($report['builder'] === 'divi5') {
        update_post_meta($id, '_et_pb_use_builder', 'on');
        update_post_meta($id, '_et_pb_use_divi_5', 'on');
        update_post_meta($id, '_et_pb_built_for_post_type', $post_type);
        if (class_exists('ET_Core_PageResource') && method_exists('ET_Core_PageResource', 'remove_static_resources')) {
            \ET_Core_PageResource::remove_static_resources('all', 'all');
        }
    }

    // WordPress stores a revision of the NEW content on update. The agent needs the one holding the
    // content it replaced, so it can roll back: find it, or store it when it is missing.
    $revision_id = null;
    if ($existing && wp_revisions_enabled($existing)) {
        foreach (wp_get_post_revisions($id, ['orderby' => 'ID', 'order' => 'DESC']) as $revision) {
            if ($revision->post_content === $existing->post_content) {
                $revision_id = (int) $revision->ID;
                break;
            }
        }
        if ($revision_id === null) {
            $stored = _wp_put_post_revision($existing);
            $revision_id = is_int($stored) ? $stored : null;
        }
    }

    return [
        'post_id' => (int) $id,
        'url' => (string) get_permalink($id),
        'builder' => $report['builder'],
        'revision_id' => $revision_id,
        'created' => $existing === null,
    ];
}

define('atlas/blocks-list-types', [
    'label' => __('List block types', 'atlas'),
    'description' => __('List registered block types (name, title, category, dynamic). Pass "search" to filter by part of a name or title, or "name" to get one block type with its attributes.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'search' => ['type' => 'string'],
            'name' => ['type' => 'string', 'description' => 'Exact block name, for example core/heading.'],
        ],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Prefer dynamic blocks: they cannot become invalid in the editor.',
    'execute' => static function (array $input): array|\WP_Error {
        $registry = \WP_Block_Type_Registry::get_instance();
        $describe = static fn(\WP_Block_Type $t): array => [
            'name' => $t->name,
            'title' => (string) $t->title,
            'category' => (string) $t->category,
            'dynamic' => $t->is_dynamic(),
        ];

        $name = (string) ($input['name'] ?? '');
        if ($name !== '') {
            $type = $registry->get_registered($name);
            if (!$type) {
                return new \WP_Error('atlas_block_not_found', sprintf(__('No block type named "%s".', 'atlas'), $name), ['status' => 404]);
            }
            return ['type' => $describe($type) + ['attributes' => $type->attributes ?? []]];
        }

        $search = strtolower((string) ($input['search'] ?? ''));
        $types = [];
        foreach ($registry->get_all_registered() as $type) {
            if ($search === '' || str_contains(strtolower($type->name . ' ' . $type->title), $search)) {
                $types[] = $describe($type);
            }
        }
        return ['types' => $types];
    },
]);

define('atlas/blocks-get-content', [
    'label' => __('Read page content', 'atlas'),
    'description' => __('Read a post or page as block markup (format "markup") or as a block tree (format "tree"). Returns title, post type, status, builder (divi5, gutenberg or classic) and modified_gmt.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'post_id' => ['type' => 'integer'],
            'format' => ['type' => 'string', 'enum' => ['markup', 'tree'], 'default' => 'markup'],
        ],
        'required' => ['post_id'],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Read before writing and pass modified_gmt back as expected_modified.',
    'execute' => static function (array $input): array|\WP_Error {
        $post = get_post((int) ($input['post_id'] ?? 0));
        if (!$post || $post->post_type === 'revision') {
            return post_not_found();
        }
        $result = [
            'post_id' => (int) $post->ID,
            'title' => $post->post_title,
            'post_type' => $post->post_type,
            'status' => $post->post_status,
            'modified_gmt' => $post->post_modified_gmt,
            'builder' => \Atlas\Blocks\builder_of($post->post_content),
        ];
        if (($input['format'] ?? 'markup') === 'tree') {
            $result['tree'] = block_tree(parse_blocks($post->post_content));
        } else {
            $result['markup'] = $post->post_content;
        }
        return $result;
    },
]);

define('atlas/blocks-write-content', [
    'label' => __('Write page content', 'atlas'),
    'description' => __('Create or update a post or page from block markup (Gutenberg or Divi 5). The markup is validated first (JSON, balance, registered blocks, Divi structure) and refused with the problems listed if wrong. Pass post_id to update; pass expected_modified to refuse the write if someone edited the page since you read it. New pages are drafts unless status is given.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'post_id' => ['type' => 'integer', 'description' => 'Existing post to update. Omit to create.'],
            'title' => ['type' => 'string'],
            'post_type' => ['type' => 'string', 'default' => 'page'],
            'status' => ['type' => 'string', 'enum' => WRITE_STATUSES, 'description' => 'New posts default to draft; an update keeps the current status.'],
            'markup' => ['type' => 'string'],
            'expected_modified' => ['type' => 'string', 'description' => 'modified_gmt from atlas/blocks-get-content.'],
        ],
        'required' => ['markup'],
        'additionalProperties' => false,
    ],
    'hint' => 'Divi pages: build with dn.php (ATLAS_DN), check with atlas/check-design first. The result has revision_id to roll back to.',
    'execute' => static function (array $input): array|\WP_Error {
        return write_block_content($input);
    },
]);
