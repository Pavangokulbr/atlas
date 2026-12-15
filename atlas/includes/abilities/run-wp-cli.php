<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/run-wp-cli', [
    'label' => __('Run WP-CLI', 'atlas'),
    'description' => __('Run one WP-CLI command on this site. Pass the command as a list of arguments without "wp", for example ["plugin", "list", "--format=json"]. Atlas adds --path and --url. Arguments are not passed through a shell.', 'atlas'),
    'category' => 'atlas-code',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'args' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1],
            'timeout' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 300, 'default' => 60],
        ],
        'required' => ['args'],
        'additionalProperties' => false,
    ],
    'destructive' => true,
    'hint' => 'Prefer --format=json for machine-readable output.',
    'execute' => static function (array $input): array|\WP_Error {
        $timeout = max(1, min(300, (int) ($input['timeout'] ?? 60)));
        return run_wp_cli(array_values((array) $input['args']), $timeout);
    },
]);
