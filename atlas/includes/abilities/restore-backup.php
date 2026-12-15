<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Backups\list_backups;
use function Atlas\Backups\restore;
use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/restore-backup', [
    'label' => __('Restore backup', 'atlas'),
    'description' => __('Without id: list Atlas backups, newest first, optionally only those of one path. With id: put that backup back in place; the current file is backed up first.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'id' => ['type' => 'string', 'description' => 'Backup id from a previous listing or from write-file, edit-file or delete-file.'],
            'path' => ['type' => 'string', 'description' => 'List only backups of this file.'],
        ],
        'additionalProperties' => false,
    ],
    'hint' => '',
    'execute' => static function (array $input): array|\WP_Error {
        if (!empty($input['id'])) {
            return restore((string) $input['id']);
        }

        $filter = null;
        if (!empty($input['path'])) {
            $filter = resolve((string) $input['path'], false);
            if (is_wp_error($filter)) {
                return $filter;
            }
        }
        return ['backups' => list_backups($filter)];
    },
]);
