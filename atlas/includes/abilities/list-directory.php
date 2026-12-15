<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

const LIST_LIMIT = 1000;

define('atlas/list-directory', [
    'label' => __('List folder', 'atlas'),
    'description' => __('List the files and folders in a folder inside the WordPress folder, sorted by name, at most 1000 entries.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'default' => '.', 'description' => 'Folder path, relative to the WordPress root or absolute.'],
        ],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => '',
    'execute' => static function (array $input): array|\WP_Error {
        $path = resolve((string) ($input['path'] ?? '.'));
        if (is_wp_error($path)) {
            return $path;
        }
        if (!is_dir($path)) {
            return new \WP_Error('atlas_not_a_directory', sprintf(__('%s is not a folder.', 'atlas'), $path), ['status' => 400]);
        }

        $names = array_values(array_diff(scandir($path) ?: [], ['.', '..']));
        sort($names, SORT_STRING);
        $truncated = count($names) > LIST_LIMIT;

        $entries = [];
        foreach (array_slice($names, 0, LIST_LIMIT) as $name) {
            $full = $path . '/' . $name;
            $type = is_link($full) ? 'link' : (is_dir($full) ? 'dir' : 'file');
            $entries[] = [
                'name' => $name,
                'type' => $type,
                'size' => $type === 'file' ? (int) filesize($full) : 0,
                'modified' => gmdate('c', (int) @filemtime($full)),
            ];
        }

        return ['path' => $path, 'entries' => $entries, 'truncated' => $truncated];
    },
]);
