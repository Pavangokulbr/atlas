<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Backups\backup;
use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/write-file', [
    'label' => __('Write file', 'atlas'),
    'description' => __('Create or overwrite a file inside the WordPress folder. The previous version is backed up first (see atlas/restore-backup). PHP files are syntax-checked and not written if they do not parse.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'minLength' => 1],
            'content' => ['type' => 'string'],
            'encoding' => ['type' => 'string', 'enum' => ['utf-8', 'base64'], 'default' => 'utf-8'],
            'create_dirs' => ['type' => 'boolean', 'default' => true],
        ],
        'required' => ['path', 'content'],
        'additionalProperties' => false,
    ],
    'idempotent' => true,
    'hint' => 'New PHP features go in wp-content/atlas-sandbox/<name>.php. After writing one, call atlas/agent-context and check sandbox.safe_mode.',
    'execute' => static function (array $input): array|\WP_Error {
        $path = resolve((string) $input['path'], false);
        if (is_wp_error($path)) {
            return $path;
        }
        $protected = refuse_protected($path);
        if (is_wp_error($protected)) {
            return $protected;
        }
        if (is_dir($path)) {
            return new \WP_Error('atlas_not_a_file', sprintf(__('%s is a folder.', 'atlas'), $path), ['status' => 400]);
        }

        $content = (string) $input['content'];
        if (($input['encoding'] ?? 'utf-8') === 'base64') {
            $decoded = base64_decode($content, true);
            if ($decoded === false) {
                return new \WP_Error('atlas_invalid_base64', __('The content is not valid base64.', 'atlas'), ['status' => 400]);
            }
            $content = $decoded;
        }

        $lint = lint_if_php($path, $content);
        if (is_wp_error($lint)) {
            return $lint;
        }

        $parent = dirname($path);
        if (!is_dir($parent)) {
            if (!($input['create_dirs'] ?? true)) {
                return new \WP_Error('atlas_parent_missing', sprintf(__('The folder %s does not exist.', 'atlas'), $parent), ['status' => 400]);
            }
            wp_mkdir_p($parent);
        }

        $backup_id = backup($path, 'write-file');
        if (is_wp_error($backup_id)) {
            return $backup_id;
        }
        $written = \Atlas\Files\write_atomic($path, $content);
        if (is_wp_error($written)) {
            return $written;
        }

        return ['path' => $path, 'bytes' => strlen($content), 'backup_id' => $backup_id];
    },
]);
