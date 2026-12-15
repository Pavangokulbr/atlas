<?php

/**
 * Path resolution for file abilities.
 *
 * Every path an agent passes is resolved to an absolute path inside the WordPress
 * root (ABSPATH) or the content directory. Paths that leave those roots, through
 * "..", absolute paths or symlinks, are refused.
 */

declare(strict_types=1);

namespace Atlas\Paths;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * @return list<string> Absolute roots with forward slashes and a trailing slash.
 */
function allowed_roots(): array
{
    $roots = [];
    foreach ([ABSPATH, WP_CONTENT_DIR] as $dir) {
        $real = realpath($dir);
        if ($real !== false) {
            $roots[] = trailingslashit(wp_normalize_path($real));
        }
    }
    return array_values(array_unique($roots));
}

/**
 * Resolve an agent-supplied path to an absolute path inside the allowed roots.
 *
 * @param string $path       Relative paths resolve from ABSPATH.
 * @param bool   $must_exist When false, the target may be missing but its nearest existing parent must be inside a root.
 * @return string|\WP_Error
 */
function resolve(string $path, bool $must_exist = true): string|\WP_Error
{
    if ($path === '' || str_contains($path, "\0")) {
        return new \WP_Error('atlas_path_invalid', __('The path is empty or contains invalid characters.', 'atlas'), ['status' => 400]);
    }

    $path = str_replace('\\', '/', $path);
    if (!str_starts_with($path, '/')) {
        $path = wp_normalize_path(ABSPATH) . $path;
    }

    $resolved = resolve_existing_prefix(normalize_lexically($path));

    $inside = false;
    foreach (allowed_roots() as $root) {
        if (str_starts_with($resolved . '/', $root)) {
            $inside = true;
            break;
        }
    }
    if (!$inside) {
        return new \WP_Error(
            'atlas_path_outside_root',
            sprintf(__('The path %s is outside the WordPress folder. Atlas only works inside it.', 'atlas'), $resolved),
            ['status' => 403],
        );
    }

    if ($must_exist && !file_exists($resolved)) {
        return new \WP_Error('atlas_path_not_found', sprintf(__('Nothing exists at %s.', 'atlas'), $resolved), ['status' => 404]);
    }

    return $resolved;
}

/**
 * Path relative to ABSPATH, with forward slashes. Paths outside ABSPATH are returned unchanged.
 */
function relative(string $abs): string
{
    $abs = wp_normalize_path($abs);
    $base = trailingslashit(wp_normalize_path(ABSPATH));
    return str_starts_with($abs, $base) ? substr($abs, strlen($base)) : $abs;
}

/**
 * Collapse "." and ".." segments without touching the filesystem.
 */
function normalize_lexically(string $abs): string
{
    $stack = [];
    foreach (explode('/', $abs) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            array_pop($stack);
            continue;
        }
        $stack[] = $segment;
    }
    return '/' . implode('/', $stack);
}

/**
 * Resolve symlinks in the longest existing prefix of the path and keep the missing tail as written.
 * A dangling symlink on the way is followed to where it points, so a write through it cannot
 * land outside the roots unnoticed.
 */
function resolve_existing_prefix(string $abs, int $depth = 0): string
{
    if ($depth > 20) {
        // Symlink loop: return a path that is outside every root, so resolve() refuses it.
        return '/atlas-symlink-loop';
    }
    $tail = [];
    $current = $abs;
    while (($real = realpath($current)) === false) {
        if (is_link($current)) {
            $target = readlink($current);
            if ($target !== false) {
                $target = str_starts_with($target, '/') ? $target : dirname($current) . '/' . $target;
                $rest = $tail === [] ? '' : '/' . implode('/', array_reverse($tail));
                return resolve_existing_prefix(normalize_lexically($target . $rest), $depth + 1);
            }
        }
        $tail[] = basename($current);
        $parent = dirname($current);
        if ($parent === $current) {
            break;
        }
        $current = $parent;
    }

    $base = $real === false ? $current : wp_normalize_path($real);
    if ($tail === []) {
        return $base;
    }
    return rtrim($base, '/') . '/' . implode('/', array_reverse($tail));
}
