<?php

/**
 * Skills: Markdown playbooks agents load on demand.
 *
 * Built-in skills are folders shipped with Atlas (SKILL.md plus reference files). Site skills are
 * posts of the private type "atlas_skill" holding one Markdown document; a site skill with the
 * same name replaces the built-in, and a disabled site skill hides it.
 */

declare(strict_types=1);

namespace Atlas\Skills;

if (!defined('ABSPATH')) {
    exit();
}

const POST_TYPE = 'atlas_skill';
const NAME_PATTERN = '/^[a-z0-9-]{2,64}$/';
const MAX_FILE_BYTES = 1048576;

add_action('init', __NAMESPACE__ . '\register_post_type');

function register_post_type(): void
{
    if (post_type_exists(POST_TYPE)) {
        return;
    }
    \register_post_type(POST_TYPE, [
        'label' => __('Atlas skills', 'atlas'),
        'public' => false,
        'show_ui' => false,
        'show_in_rest' => false,
        'rewrite' => false,
        'query_var' => false,
        'supports' => ['title', 'editor', 'revisions'],
    ]);
}

/**
 * @return list<string> Folders that hold one sub-folder per built-in skill, each ending in "/".
 */
function builtin_dirs(): array
{
    $dirs = apply_filters('atlas_skill_dirs', [ATLAS_DIR . 'skills/']);
    return array_values(array_filter(array_map('strval', (array) $dirs)));
}

/**
 * @return array{name: string, description: string, body: string}|\WP_Error
 */
function parse(string $markdown): array|\WP_Error
{
    if (preg_match('/\A---[ \t]*\r?\n(.*?)\r?\n---[ \t]*(?:\r?\n|\z)(.*)\z/s', $markdown, $m) !== 1) {
        return invalid(__('A skill starts with a front matter block between --- lines.', 'atlas'));
    }
    $fields = [];
    foreach (preg_split('/\r?\n/', $m[1]) ?: [] as $line) {
        if (preg_match('/^([A-Za-z_-]+):\s*(.*)$/', $line, $kv) === 1) {
            $fields[strtolower($kv[1])] = trim($kv[2], " \t\"'");
        }
    }
    $name = $fields['name'] ?? '';
    $description = $fields['description'] ?? '';
    if (preg_match(NAME_PATTERN, $name) !== 1) {
        return invalid(__('The skill name must be 2-64 characters: lowercase letters, digits and dashes.', 'atlas'));
    }
    if ($description === '') {
        return invalid(__('The skill needs a description in its front matter.', 'atlas'));
    }
    return ['name' => $name, 'description' => $description, 'body' => $m[2]];
}

function invalid(string $message): \WP_Error
{
    return new \WP_Error('atlas_skill_invalid', $message, ['status' => 400]);
}

/**
 * @return array<string, array{name: string, description: string, folder: string}>
 */
function builtin_skills(): array
{
    $found = [];
    foreach (builtin_dirs() as $dir) {
        foreach (glob(rtrim($dir, '/\\') . '/*/SKILL.md') ?: [] as $file) {
            $parsed = parse((string) file_get_contents($file));
            if (is_wp_error($parsed) || isset($found[$parsed['name']])) {
                continue;
            }
            $found[$parsed['name']] = [
                'name' => $parsed['name'],
                'description' => $parsed['description'],
                'folder' => wp_normalize_path(dirname($file)),
            ];
        }
    }
    return $found;
}

/**
 * @return array<string, array{name: string, description: string, enabled: bool, post_id: int, body: string}>
 */
function site_skills(): array
{
    register_post_type();
    $posts = get_posts([
        'post_type' => POST_TYPE,
        'post_status' => ['publish', 'draft'],
        'numberposts' => -1,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    $found = [];
    foreach ($posts as $post) {
        $parsed = parse($post->post_content);
        if (is_wp_error($parsed)) {
            continue;
        }
        $found[$post->post_name] = [
            'name' => $post->post_name,
            'description' => $parsed['description'],
            'enabled' => $post->post_status === 'publish',
            'post_id' => (int) $post->ID,
            'body' => $parsed['body'],
        ];
    }
    return $found;
}

/**
 * @return list<string> Paths of a built-in skill's files relative to its folder, without SKILL.md.
 */
function folder_files(string $folder): array
{
    $files = [];
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if (!$item->isFile()) {
            continue;
        }
        $relative = ltrim(substr(wp_normalize_path($item->getPathname()), strlen(wp_normalize_path($folder))), '/');
        if ($relative !== 'SKILL.md') {
            $files[] = $relative;
        }
    }
    sort($files);
    return $files;
}

/**
 * @return list<array{name: string, description: string, source: string, enabled: bool, files: list<string>}>
 */
function all(): array
{
    $list = [];
    foreach (builtin_skills() as $name => $skill) {
        $list[$name] = [
            'name' => $name,
            'description' => $skill['description'],
            'source' => 'builtin',
            'enabled' => true,
            'files' => folder_files($skill['folder']),
        ];
    }
    foreach (site_skills() as $name => $skill) {
        $list[$name] = [
            'name' => $name,
            'description' => $skill['description'],
            'source' => 'site',
            'enabled' => $skill['enabled'],
            'files' => [],
        ];
    }
    ksort($list);
    return array_values($list);
}

/**
 * @return array<string, mixed>|\WP_Error
 */
function get(string $name, ?string $file = null): array|\WP_Error
{
    $not_found = new \WP_Error('atlas_skill_not_found', sprintf(__('No enabled skill named "%s". Call atlas/skill-list to see them.', 'atlas'), $name), ['status' => 404]);

    $site = site_skills()[$name] ?? null;
    if ($site !== null) {
        if (!$site['enabled']) {
            return $not_found;
        }
        if ($file !== null) {
            return path_invalid();
        }
        return ['name' => $name, 'description' => $site['description'], 'source' => 'site', 'body' => $site['body'], 'files' => []];
    }

    $builtin = builtin_skills()[$name] ?? null;
    if ($builtin === null) {
        return $not_found;
    }
    if ($file === null) {
        $parsed = parse((string) file_get_contents($builtin['folder'] . '/SKILL.md'));
        return [
            'name' => $name,
            'description' => $builtin['description'],
            'source' => 'builtin',
            'body' => is_wp_error($parsed) ? '' : $parsed['body'],
            'files' => folder_files($builtin['folder']),
        ];
    }

    $abs = resolve_file($builtin['folder'], $file);
    if ($abs === null) {
        return path_invalid();
    }
    return ['name' => $name, 'file' => $file, 'content' => (string) file_get_contents($abs)];
}

/**
 * The full Markdown source of a skill, enabled or not: the site version when one exists, else the built-in.
 *
 * @return string|\WP_Error
 */
function markdown(string $name): string|\WP_Error
{
    register_post_type();
    $posts = get_posts(['post_type' => POST_TYPE, 'name' => $name, 'post_status' => ['publish', 'draft'], 'numberposts' => 1]);
    if ($posts !== []) {
        return $posts[0]->post_content;
    }
    $builtin = builtin_skills()[$name] ?? null;
    if ($builtin !== null) {
        return (string) file_get_contents($builtin['folder'] . '/SKILL.md');
    }
    return new \WP_Error('atlas_skill_not_found', sprintf(__('No skill named "%s".', 'atlas'), $name), ['status' => 404]);
}

function path_invalid(): \WP_Error
{
    return new \WP_Error('atlas_path_invalid', __('That file is not part of the skill. Use a path listed in the skill\'s files.', 'atlas'), ['status' => 400]);
}

/**
 * Resolve a file inside a skill folder, or null when it is missing or leaves the folder.
 */
function resolve_file(string $folder, string $file): ?string
{
    if ($file === '' || str_contains($file, "\0") || str_contains($file, '\\') || str_starts_with($file, '/') || preg_match('/^[A-Za-z]:/', $file) === 1) {
        return null;
    }
    $base = realpath($folder);
    $target = realpath($folder . '/' . $file);
    if ($base === false || $target === false || !is_file($target) || filesize($target) > MAX_FILE_BYTES) {
        return null;
    }
    $base = wp_normalize_path($base) . '/';
    return str_starts_with(wp_normalize_path($target), $base) ? $target : null;
}

/**
 * @return array{name: string, source: string, created: bool}|\WP_Error
 */
function save(string $markdown, bool $enabled = true): array|\WP_Error
{
    $parsed = parse($markdown);
    if (is_wp_error($parsed)) {
        return $parsed;
    }
    $name = $parsed['name'];
    $existing = site_skills()[$name] ?? null;
    $post = [
        'post_type' => POST_TYPE,
        'post_name' => $name,
        'post_title' => $name,
        'post_content' => wp_slash($markdown),
        'post_status' => $enabled ? 'publish' : 'draft',
    ];
    if ($existing !== null) {
        $post['ID'] = $existing['post_id'];
    }

    // Markdown must be stored as written; the content filters would strip parts of it.
    $id = \Atlas\Blocks\without_kses(static fn() => $existing !== null ? wp_update_post($post, true) : wp_insert_post($post, true));
    if (is_wp_error($id)) {
        return $id;
    }
    return ['name' => $name, 'source' => 'site', 'created' => $existing === null];
}

/**
 * @return true|\WP_Error
 */
function delete(string $name): bool|\WP_Error
{
    $site = site_skills()[$name] ?? null;
    if ($site !== null) {
        wp_delete_post($site['post_id'], true);
        return true;
    }
    if (isset(builtin_skills()[$name])) {
        return new \WP_Error('atlas_skill_builtin', __('Built-in skills cannot be deleted. Save a site skill with the same name to override it, or disable it.', 'atlas'), ['status' => 400]);
    }
    return new \WP_Error('atlas_skill_not_found', sprintf(__('No skill named "%s".', 'atlas'), $name), ['status' => 404]);
}
