<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/read-file', [
    'label' => __('Read file', 'atlas'),
    'description' => __('Read a file inside the WordPress folder. Relative paths start at the WordPress root. Text comes back as UTF-8; binary or non-UTF-8 content comes back as base64. Use offset and limit (bytes) for large files; limit -1 reads the whole file.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'minLength' => 1, 'description' => 'File path, relative to the WordPress root or absolute.'],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            'limit' => ['type' => 'integer', 'minimum' => -1, 'default' => 1048576],
        ],
        'required' => ['path'],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Agent-written plugins live in wp-content/atlas-sandbox/.',
    'execute' => static function (array $input): array|\WP_Error {
        $path = resolve((string) $input['path']);
        if (is_wp_error($path)) {
            return $path;
        }
        if (!is_file($path)) {
            return new \WP_Error('atlas_not_a_file', sprintf(__('%s is not a file.', 'atlas'), $path), ['status' => 400]);
        }

        $size = (int) filesize($path);
        $offset = (int) ($input['offset'] ?? 0);
        $limit = (int) ($input['limit'] ?? 1048576);
        $length = $limit === -1 ? max(0, $size - $offset) : $limit;

        $content = $length === 0 ? '' : (string) file_get_contents($path, false, null, $offset, $length);
        $bytes_read = strlen($content);
        $is_text = mb_check_encoding($content, 'UTF-8') && !str_contains($content, "\0");
        $mime = function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream';

        return [
            'path' => $path,
            'content' => $is_text ? $content : base64_encode($content),
            'encoding' => $is_text ? 'utf-8' : 'base64',
            'size' => $size,
            'bytes_read' => $bytes_read,
            'truncated' => $offset + $bytes_read < $size,
            'mime_type' => $mime,
        ];
    },
]);
