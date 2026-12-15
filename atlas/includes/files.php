<?php

/**
 * Atomic file writes.
 *
 * Content goes to a temporary file in the same folder, which is then renamed over the target,
 * so a request that includes the file at the same moment never sees half of it.
 */

declare(strict_types=1);

namespace Atlas\Files;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * @return true|\WP_Error
 */
function write_atomic(string $path, string $content): bool|\WP_Error
{
    $tmp = dirname($path) . '/.' . basename($path) . '.atlas-tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $content) === false) {
        @unlink($tmp);
        return new \WP_Error('atlas_write_failed', sprintf(__('Could not write %s.', 'atlas'), $path));
    }
    if (file_exists($path)) {
        @chmod($tmp, fileperms($path) & 0777);
    }
    if (!rename($tmp, $path)) {
        @unlink($tmp);
        return new \WP_Error('atlas_write_failed', sprintf(__('Could not write %s.', 'atlas'), $path));
    }
    if (str_ends_with(strtolower($path), '.php') && function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    return true;
}
