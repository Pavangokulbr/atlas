<?php

declare(strict_types=1);

namespace Atlas\Abilities;

use function Atlas\Backups\backup;
use function Atlas\Paths\resolve;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/edit-file', [
    'label' => __('Edit file', 'atlas'),
    'description' => __('Replace an exact string in a file. old_string must occur exactly once unless replace_all is true. The file is backed up first; PHP results are syntax-checked and not saved if they do not parse.', 'atlas'),
    'category' => 'atlas-files',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'minLength' => 1],
            'old_string' => ['type' => 'string', 'minLength' => 1],
            'new_string' => ['type' => 'string'],
            'replace_all' => ['type' => 'boolean', 'default' => false],
        ],
        'required' => ['path', 'old_string', 'new_string'],
        'additionalProperties' => false,
    ],
    'hint' => 'Read the file first and copy old_string exactly, including whitespace.',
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
            return new \WP_Error('atlas_not_a_file', sprintf(__('%s is not a file.', 'atlas'), $path), ['status' => 400]);
        }

        $old = (string) $input['old_string'];
        $new = (string) $input['new_string'];
        $replace_all = (bool) ($input['replace_all'] ?? false);
        $content = (string) file_get_contents($path);
        $count = substr_count($content, $old);

        if ($count === 0) {
            return new \WP_Error('atlas_edit_not_found', __('old_string was not found in the file. Nothing was changed.', 'atlas'), ['status' => 400]);
        }
        if ($count > 1 && !$replace_all) {
            return new \WP_Error(
                'atlas_edit_ambiguous',
                sprintf(__('old_string occurs %d times. Add surrounding text to make it unique, or set replace_all. Nothing was changed.', 'atlas'), $count),
                ['status' => 400],
            );
        }

        $updated = $replace_all
            ? str_replace($old, $new, $content)
            : substr_replace($content, $new, (int) strpos($content, $old), strlen($old));

        $lint = lint_if_php($path, $updated);
        if (is_wp_error($lint)) {
            return $lint;
        }

        $backup_id = backup($path, 'edit-file');
        if (is_wp_error($backup_id)) {
            return $backup_id;
        }
        $written = \Atlas\Files\write_atomic($path, $updated);
        if (is_wp_error($written)) {
            return $written;
        }

        return ['path' => $path, 'replacements' => $replace_all ? $count : 1, 'backup_id' => $backup_id];
    },
]);
