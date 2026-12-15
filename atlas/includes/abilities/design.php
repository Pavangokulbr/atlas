<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/get-design', [
    'label' => __('Get the design system', 'atlas'),
    'description' => __('Return this site\'s design record: colours (also Divi global colours gcid-<slug>), fonts, font size, radius and spacing scales, and written design rules.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Use these tokens for every colour, font and size you write. In Divi use dn_c(slug) for colours.',
    'execute' => static function (array $input): array {
        return \Atlas\Design\get();
    },
]);

define('atlas/save-design', [
    'label' => __('Save the design system', 'atlas'),
    'description' => __('Replace the site design record. Colours are also written as Divi global colours named gcid-<slug>; other global colours are left untouched. Returns the Divi ids written.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string'],
            'colors' => ['type' => 'object', 'description' => 'slug => "#rrggbb" or rgba(...). Slugs: lowercase letters, digits, dashes.', 'additionalProperties' => ['type' => 'string']],
            'fonts' => ['type' => 'object', 'description' => 'role => font family, for example {"heading":"Inter","body":"Inter"}.', 'additionalProperties' => ['type' => 'string']],
            'font_sizes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Allowed px sizes, for example ["16px","18px","24px"].'],
            'radii' => ['type' => 'array', 'items' => ['type' => 'string']],
            'spacing' => ['type' => 'array', 'items' => ['type' => 'string']],
            'rules' => ['type' => 'string', 'description' => 'Plain-language design rules for agents.'],
        ],
        'additionalProperties' => false,
    ],
    'idempotent' => true,
    'hint' => 'This replaces the whole record: read atlas/get-design first and send the full record back with your changes.',
    'execute' => static function (array $input): array|\WP_Error {
        return \Atlas\Design\save($input);
    },
]);

define('atlas/check-design', [
    'label' => __('Check against the design system', 'atlas'),
    'description' => __('Compare Divi block markup, CSS text or a saved post with the design record. Reports literal colours, unknown global colours, fonts outside the record and font sizes or radii off the scale, each with a suggestion. Give exactly one of markup, css or post_id.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'markup' => ['type' => 'string'],
            'css' => ['type' => 'string'],
            'post_id' => ['type' => 'integer'],
        ],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Run before writing a page and fix every finding; zero literal_color findings is the goal.',
    'execute' => static function (array $input): array|\WP_Error {
        $given = array_filter(['markup', 'css', 'post_id'], static fn(string $k): bool => isset($input[$k]) && $input[$k] !== '' && $input[$k] !== 0);
        if (count($given) !== 1) {
            return new \WP_Error('atlas_design_invalid', __('Give exactly one of markup, css or post_id.', 'atlas'), ['status' => 400]);
        }
        if (isset($input['css'])) {
            $findings = \Atlas\Design\check_css((string) $input['css']);
        } elseif (isset($input['post_id'])) {
            $post = get_post((int) $input['post_id']);
            if (!$post) {
                return new \WP_Error('atlas_post_not_found', __('No post with that id.', 'atlas'), ['status' => 404]);
            }
            $findings = \Atlas\Design\check_markup($post->post_content);
        } else {
            $findings = \Atlas\Design\check_markup((string) $input['markup']);
        }
        return ['ok' => $findings === [], 'findings' => $findings];
    },
]);
