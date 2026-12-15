<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Backups\backup;
use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/delete-file', [
    'label' => __('Delete file', 'atlas'),
    'description' => __('Delete one file inside the WordPress folder. The file is backed up first and can be brought back with atlas/restore-backup. Folders are refused.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'minLength' => 1],
        ],
        'required' => ['path'],
        'additionalProperties' => false,
    ],
    'destructive' => true,
    'idempotent' => true,
    'hint' => '',
    'execute' => static function (array $input): array|\WP_Error {
        $path = resolve((string) $input['path']);
        if (is_wp_error($path)) {
            return $path;
        }
        $protected = refuse_protected($path);
        if (is_wp_error($protected)) {
            return $protected;
        }
        if (!is_file($path)) {
            return new \WP_Error('atlas_not_a_file', sprintf(__('%s is not a file. Atlas only deletes single files.', 'atlas'), $path), ['status' => 400]);
        }

        $backup_id = backup($path, 'delete-file');
        if (is_wp_error($backup_id)) {
            return $backup_id;
        }
        if (!unlink($path)) {
            return new \WP_Error('atlas_delete_failed', sprintf(__('Could not delete %s.', 'atlas'), $path));
        }
        return ['path' => $path, 'backup_id' => $backup_id];
    },
]);
