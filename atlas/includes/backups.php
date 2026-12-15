<?php

/**
 * File backups taken before Atlas changes or deletes a file.
 *
 * Layout: wp-content/atlas-backups/<YYYY-MM-DD>/<path relative to ABSPATH>.<HHMMSS>-<6 hex>.bak
 * with a sidecar "<same>.json" holding the original path, time, user and reason.
 * The backup id is the .bak path relative to the backup root.
 */

declare(strict_types=1);

namespace Atlas\Backups;

use function Atlas\Paths\relative;

if (!defined('ABSPATH')) {
    exit();
}

function root(): string
{
    return trailingslashit(wp_normalize_path(WP_CONTENT_DIR)) . 'atlas-backups/';
}

/**
 * Create the backup folder and block web access to it.
 */
function ensure_root(): void
{
    $root = root();
    wp_mkdir_p($root);
    if (!file_exists($root . '.htaccess')) {
        file_put_contents($root . '.htaccess', "Require all denied\nDeny from all\n");
    }
    if (!file_exists($root . 'index.php')) {
        file_put_contents($root . 'index.php', "<?php\n// Silence is golden.\n");
    }
}

/**
 * Copy a file into the backup folder. Callers must not change the file when this returns a WP_Error.
 *
 * @return string|null|\WP_Error Backup id; null when the file does not exist; WP_Error when the copy failed.
 */
function backup(string $abs_path, string $reason): string|null|\WP_Error
{
    $abs_path = wp_normalize_path($abs_path);
    if (!is_file($abs_path)) {
        return null;
    }
    ensure_root();

    $rel = ltrim(relative($abs_path), '/');
    $id = gmdate('Y-m-d') . '/' . $rel . '.' . gmdate('His') . '-' . bin2hex(random_bytes(3)) . '.bak';
    $target = root() . $id;

    $meta = (string) wp_json_encode([
        'original' => $abs_path,
        'created_at' => gmdate('c'),
        'user_id' => get_current_user_id(),
        'reason' => $reason,
    ]);
    if (!wp_mkdir_p(dirname($target)) || !@copy($abs_path, $target) || @file_put_contents($target . '.json', $meta) === false) {
        @unlink($target);
        @unlink($target . '.json');
        return new \WP_Error(
            'atlas_backup_failed',
            sprintf(__('Could not back up %s, so it was not changed. Check that wp-content/atlas-backups/ is writable and the disk is not full.', 'atlas'), $abs_path),
            ['status' => 500],
        );
    }
    return $id;
}

/**
 * @return list<array{id: string, original: string, created_at: string, size: int, reason: string}> Newest first.
 */
function list_backups(?string $abs_filter = null, int $limit = 50): array
{
    $root = root();
    if (!is_dir($root)) {
        return [];
    }
    $filter = $abs_filter === null ? null : wp_normalize_path($abs_filter);

    $entries = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = wp_normalize_path($file->getPathname());
        if (!str_ends_with($path, '.bak')) {
            continue;
        }
        $meta = read_meta($path);
        if ($meta === null || ($filter !== null && $meta['original'] !== $filter)) {
            continue;
        }
        $entries[] = [
            'id' => substr($path, strlen($root)),
            'original' => $meta['original'],
            'created_at' => $meta['created_at'],
            'size' => (int) filesize($path),
            'reason' => $meta['reason'],
        ];
    }

    usort($entries, static fn(array $a, array $b): int => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);
    return array_slice($entries, 0, max(1, $limit));
}

/**
 * Put a backed-up file back in place. The current file, if any, is backed up first.
 *
 * @return array{restored: string, backup_of_current: ?string}|\WP_Error
 */
function restore(string $id): array|\WP_Error
{
    $path = backup_path($id);
    if ($path === null) {
        return new \WP_Error('atlas_backup_not_found', sprintf(__('No backup with id %s exists.', 'atlas'), $id), ['status' => 404]);
    }
    $meta = read_meta($path);
    if ($meta === null) {
        return new \WP_Error('atlas_backup_not_found', sprintf(__('The backup %s has no record of its original path.', 'atlas'), $id), ['status' => 404]);
    }

    $original = $meta['original'];
    $backup_of_current = backup($original, 'restore');
    if (is_wp_error($backup_of_current)) {
        return $backup_of_current;
    }
    wp_mkdir_p(dirname($original));
    $written = \Atlas\Files\write_atomic($original, (string) file_get_contents($path));
    if (is_wp_error($written)) {
        return $written;
    }
    return ['restored' => $original, 'backup_of_current' => $backup_of_current];
}

/**
 * Delete date folders older than $days.
 *
 * @return int Number of date folders deleted.
 */
function prune(int $days = 30): int
{
    $root = root();
    if (!is_dir($root)) {
        return 0;
    }
    $cutoff = gmdate('Y-m-d', time() - $days * DAY_IN_SECONDS);
    $deleted = 0;
    foreach (glob($root . '*', GLOB_ONLYDIR) ?: [] as $dir) {
        $name = basename($dir);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $name) && $name < $cutoff) {
            delete_tree($dir);
            $deleted++;
        }
    }
    return $deleted;
}

/**
 * Absolute path of a backup id, or null when the id is invalid or leaves the backup root.
 */
function backup_path(string $id): ?string
{
    if ($id === '' || str_contains($id, "\0") || !str_ends_with($id, '.bak')) {
        return null;
    }
    $real = realpath(root() . ltrim($id, '/'));
    if ($real === false) {
        return null;
    }
    $real = wp_normalize_path($real);
    return str_starts_with($real, root()) && is_file($real) ? $real : null;
}

/**
 * @return array{original: string, created_at: string, reason: string}|null
 */
function read_meta(string $bak_path): ?array
{
    $raw = @file_get_contents($bak_path . '.json');
    $meta = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($meta) || !isset($meta['original']) || !is_string($meta['original'])) {
        return null;
    }
    return [
        'original' => wp_normalize_path($meta['original']),
        'created_at' => (string) ($meta['created_at'] ?? ''),
        'reason' => (string) ($meta['reason'] ?? ''),
    ];
}

function delete_tree(string $dir): void
{
    $items = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
