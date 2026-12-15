<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

$atlas_sandbox_schema = [
    'type' => 'object',
    'properties' => [
        'name' => ['type' => 'string', 'minLength' => 1, 'description' => 'File name in wp-content/atlas-sandbox/, for example my-feature.php.'],
    ],
    'required' => ['name'],
    'additionalProperties' => false,
];

define('atlas/disable-sandbox-file', [
    'label' => __('Disable sandbox file', 'atlas'),
    'description' => __('Stop one sandbox plugin from loading without deleting it.', 'atlas'),
    'category' => 'atlas-code',
    'input_schema' => $atlas_sandbox_schema,
    'idempotent' => true,
    'hint' => '',
    'execute' => static function (array $input): array|\WP_Error {
        $name = (string) $input['name'];
        $r = \Atlas\Sandbox\disable($name);
        return is_wp_error($r) ? $r : ['name' => $name, 'enabled' => false];
    },
]);

define('atlas/enable-sandbox-file', [
    'label' => __('Enable sandbox file', 'atlas'),
    'description' => __('Load a disabled sandbox plugin again from the next request.', 'atlas'),
    'category' => 'atlas-code',
    'input_schema' => $atlas_sandbox_schema,
    'idempotent' => true,
    'hint' => 'After enabling, call atlas/agent-context and check sandbox.safe_mode.',
    'execute' => static function (array $input): array|\WP_Error {
        $name = (string) $input['name'];
        $r = \Atlas\Sandbox\enable($name);
        return is_wp_error($r) ? $r : ['name' => $name, 'enabled' => true];
    },
]);

unset($atlas_sandbox_schema);
