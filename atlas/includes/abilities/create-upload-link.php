<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/create-upload-link', [
    'label' => __('Create upload link', 'atlas'),
    'description' => __('Create a one-time, short-lived URL for uploading a local file (an image, a PDF, a font) into the Media Library. POST the file as multipart field "file", for example with the returned curl command. The link works once and expires after expires_minutes (at most 60).', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'filename' => ['type' => 'string', 'minLength' => 1, 'description' => 'File name to store in the Media Library, for example hero.webp.'],
            'expires_minutes' => ['type' => 'integer', 'minimum' => 1, 'default' => 15],
        ],
        'required' => ['filename'],
        'additionalProperties' => false,
    ],
    'hint' => 'Run the curl_example from the machine where the file is.',
    'execute' => static function (array $input): array|\WP_Error {
        $filename = (string) $input['filename'];
        if (preg_match('#[/\\\\\0]#', $filename) || sanitize_file_name($filename) === '') {
            return new \WP_Error('atlas_upload_bad_filename', __('Give a plain file name without folders, for example hero.webp.', 'atlas'), ['status' => 400]);
        }
        $minutes = max(1, min(60, (int) ($input['expires_minutes'] ?? 15)));
        $token = bin2hex(random_bytes(16));
        $expires = time() + $minutes * MINUTE_IN_SECONDS;

        set_transient(\Atlas\Upload\TRANSIENT_PREFIX . $token, [
            'user_id' => get_current_user_id(),
            'filename' => sanitize_file_name($filename),
        ], $minutes * MINUTE_IN_SECONDS);

        $url = rest_url(\Atlas\Upload\ROUTE_NAMESPACE . '/upload/' . $token);
        return [
            'url' => $url,
            'method' => 'POST',
            'field' => 'file',
            'expires_at' => gmdate('c', $expires),
            'curl_example' => sprintf('curl -X POST -F "file=@<local path to %s>" %s', $filename, $url),
        ];
    },
]);
