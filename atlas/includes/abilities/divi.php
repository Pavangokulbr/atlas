<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

const DIVI_AREA_SCHEMA = ['type' => 'string', 'enum' => ['header', 'body', 'footer']];

define('atlas/divi-list-layouts', [
    'label' => __('List Divi Theme Builder layouts', 'atlas'),
    'description' => __('List Divi Theme Builder templates (with the header, body and footer layout each uses, and where it applies) and the layouts themselves (area, last modified, which templates use them). Pass area to list only one kind of layout.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => ['area' => DIVI_AREA_SCHEMA],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Start here before changing a header, footer or page body template.',
    'execute' => static function (array $input): array|\WP_Error {
        if (!\Atlas\Divi\available()) {
            return \Atlas\Divi\missing();
        }
        $area = isset($input['area']) ? (string) $input['area'] : null;
        return ['templates' => \Atlas\Divi\templates(), 'layouts' => \Atlas\Divi\layouts($area)];
    },
]);

define('atlas/divi-get-layout', [
    'label' => __('Read a Divi layout', 'atlas'),
    'description' => __('Read one Theme Builder layout (header, body or footer) as Divi block markup.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => ['id' => ['type' => 'integer']],
        'required' => ['id'],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Copy the markup you want to keep when building a replacement layout.',
    'execute' => static function (array $input): array|\WP_Error {
        if (!\Atlas\Divi\available()) {
            return \Atlas\Divi\missing();
        }
        $post = get_post((int) ($input['id'] ?? 0));
        $area = \Atlas\Divi\area_of($post);
        if ($area === null) {
            return new \WP_Error('atlas_divi_not_layout', __('That post is not a Theme Builder header, body or footer layout.', 'atlas'), ['status' => 400]);
        }
        return [
            'id' => (int) $post->ID,
            'title' => $post->post_title,
            'area' => $area,
            'markup' => $post->post_content,
            'modified_gmt' => $post->post_modified_gmt,
        ];
    },
]);

define('atlas/divi-create-layout', [
    'label' => __('Create a Divi layout', 'atlas'),
    'description' => __('Create a new Theme Builder layout (header, body or footer) from Divi block markup. The markup is validated first. It never edits an existing layout and does not make the layout live: use atlas/divi-assign-layout for that.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'area' => DIVI_AREA_SCHEMA,
            'title' => ['type' => 'string'],
            'markup' => ['type' => 'string'],
        ],
        'required' => ['area', 'title', 'markup'],
        'additionalProperties' => false,
    ],
    'hint' => 'Build the new layout, check it with atlas/check-design, then assign it. The old layout stays untouched.',
    'execute' => static function (array $input): array|\WP_Error {
        if (!\Atlas\Divi\available()) {
            return \Atlas\Divi\missing();
        }
        $area = (string) ($input['area'] ?? '');
        $type = \Atlas\Divi\AREAS[$area] ?? null;
        if ($type === null || !post_type_exists($type)) {
            return new \WP_Error('atlas_divi_missing', __('That layout area is not available on this site.', 'atlas'), ['status' => 400]);
        }
        $markup = (string) ($input['markup'] ?? '');
        $report = \Atlas\Blocks\validate($markup);
        if (!$report['valid']) {
            return \Atlas\Blocks\as_error($report);
        }

        $id = \Atlas\Blocks\without_kses(static fn() => wp_insert_post([
            'post_type' => $type,
            'post_status' => 'publish',
            'post_title' => wp_slash((string) ($input['title'] ?? '')),
            'post_content' => wp_slash($markup),
        ], true));
        if (is_wp_error($id)) {
            return $id;
        }
        update_post_meta($id, '_et_pb_use_builder', 'on');
        update_post_meta($id, '_et_pb_use_divi_5', 'on');
        update_post_meta($id, '_et_pb_built_for_post_type', 'page');
        return ['id' => (int) $id, 'area' => $area];
    },
]);

define('atlas/divi-assign-layout', [
    'label' => __('Assign a Divi layout to a template', 'atlas'),
    'description' => __('Make a template use the given layout for its header, body or footer. Refuses a layout of another area and a template id that is not a template. Returns the layout it replaced.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'template_id' => ['type' => 'integer'],
            'area' => DIVI_AREA_SCHEMA,
            'layout_id' => ['type' => 'integer'],
        ],
        'required' => ['template_id', 'area', 'layout_id'],
        'additionalProperties' => false,
    ],
    'idempotent' => true,
    'hint' => 'Create a new layout and switch to it; keep previous_layout_id for rollback (assign it back to undo).',
    'execute' => static function (array $input): array|\WP_Error {
        if (!\Atlas\Divi\available()) {
            return \Atlas\Divi\missing();
        }
        $template = get_post((int) ($input['template_id'] ?? 0));
        if (!$template || $template->post_type !== \Atlas\Divi\TEMPLATE_TYPE) {
            return new \WP_Error('atlas_divi_not_template', __('That id is not a Divi Theme Builder template. Use an id from atlas/divi-list-layouts.', 'atlas'), ['status' => 400]);
        }
        $area = (string) ($input['area'] ?? '');
        $layout = get_post((int) ($input['layout_id'] ?? 0));
        $layout_area = \Atlas\Divi\area_of($layout);
        if ($layout_area === null) {
            return new \WP_Error('atlas_divi_not_layout', __('That id is not a Theme Builder layout.', 'atlas'), ['status' => 400]);
        }
        if ($layout_area !== $area) {
            return new \WP_Error('atlas_divi_wrong_area', sprintf(__('That layout is a %1$s layout and cannot be used for the %2$s.', 'atlas'), $layout_area, $area), ['status' => 400]);
        }

        $meta_key = '_et_' . $area . '_layout_id';
        $previous = (int) get_post_meta($template->ID, $meta_key, true);
        update_post_meta($template->ID, $meta_key, (int) $layout->ID);
        \Atlas\Divi\clear_static_css();
        return [
            'template_id' => (int) $template->ID,
            'area' => $area,
            'layout_id' => (int) $layout->ID,
            'previous_layout_id' => $previous,
        ];
    },
]);
