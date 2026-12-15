<?php

/**
 * Sandbox for agent-written PHP plugins: wp-content/atlas-sandbox/*.php.
 *
 * Every enabled file loads on every request, whether Atlas is switched on or not,
 * because these files are site features. Each file loads inside its own output
 * buffer. If a file throws, fatals or stops PHP while loading, Atlas writes a
 * ".crashed" marker and skips all sandbox files from then on (safe mode) until an
 * administrator clears it. Disabled files are renamed to "<name>.php.disabled".
 */

declare(strict_types=1);

namespace Atlas\Sandbox;

if (!defined('ABSPATH')) {
    exit();
}

const FATAL_TYPES = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

function dir(): string
{
    return trailingslashit(wp_normalize_path(WP_CONTENT_DIR)) . 'atlas-sandbox/';
}

function crash_marker(): string
{
    return dir() . '.crashed';
}

/**
 * Create the sandbox folder and block web access to it.
 */
function prepare_dir(): void
{
    $dir = dir();
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    if (!file_exists($dir . '.htaccess')) {
        @file_put_contents($dir . '.htaccess', "Require all denied\nDeny from all\n");
    }
    if (!file_exists($dir . 'index.php')) {
        @file_put_contents($dir . 'index.php', "<?php\n// Silence is golden.\n");
    }
}

function is_safe_mode(): bool
{
    return file_exists(crash_marker());
}

/**
 * @return array{file: string, message: string, line: int, time: string}|null
 */
function crash_info(): ?array
{
    if (!is_safe_mode()) {
        return null;
    }
    $data = json_decode((string) @file_get_contents(crash_marker()), true);
    $data = is_array($data) ? $data : [];
    return [
        'file' => (string) ($data['file'] ?? ''),
        'message' => (string) ($data['message'] ?? ''),
        'line' => (int) ($data['line'] ?? 0),
        'time' => (string) ($data['time'] ?? ''),
    ];
}

function clear_safe_mode(): void
{
    if (is_safe_mode()) {
        unlink(crash_marker());
    }
}

function write_crash_marker(string $sandbox_file, string $message, int $line): void
{
    @file_put_contents(crash_marker(), (string) wp_json_encode([
        'file' => basename($sandbox_file),
        'message' => $message,
        'line' => $line,
        'time' => gmdate('c'),
    ]), LOCK_EX);
}

/**
 * @return list<array{name: string, enabled: bool}> Sorted by name.
 */
function files(): array
{
    $out = [];
    foreach (glob(dir() . '*.php') ?: [] as $file) {
        if (basename($file) !== 'index.php') {
            $out[basename($file)] = ['name' => basename($file), 'enabled' => true];
        }
    }
    foreach (glob(dir() . '*.php.disabled') ?: [] as $file) {
        $name = substr(basename($file), 0, -strlen('.disabled'));
        $out[$name] = ['name' => $name, 'enabled' => false];
    }
    ksort($out, SORT_STRING);
    return array_values($out);
}

/**
 * @return true|\WP_Error
 */
function disable(string $name): bool|\WP_Error
{
    $valid = validate_name($name);
    if (is_wp_error($valid)) {
        return $valid;
    }
    if (!is_file(dir() . $name)) {
        return is_file(dir() . $name . '.disabled') ? true : not_found($name);
    }
    return rename(dir() . $name, dir() . $name . '.disabled') ? true : new \WP_Error('atlas_sandbox_rename_failed', sprintf(__('Could not disable %s.', 'atlas'), $name));
}

/**
 * @return true|\WP_Error
 */
function enable(string $name): bool|\WP_Error
{
    $valid = validate_name($name);
    if (is_wp_error($valid)) {
        return $valid;
    }
    if (is_file(dir() . $name)) {
        return true;
    }
    if (!is_file(dir() . $name . '.disabled')) {
        return not_found($name);
    }
    return rename(dir() . $name . '.disabled', dir() . $name) ? true : new \WP_Error('atlas_sandbox_rename_failed', sprintf(__('Could not enable %s.', 'atlas'), $name));
}

/**
 * @return true|\WP_Error
 */
function validate_name(string $name): bool|\WP_Error
{
    if ($name === '' || $name === 'index.php' || preg_match('#[/\\\\\0]#', $name) || !str_ends_with($name, '.php')) {
        return new \WP_Error('atlas_path_invalid', __('Give a sandbox file name such as my-feature.php, without folders.', 'atlas'), ['status' => 400]);
    }
    return true;
}

function not_found(string $name): \WP_Error
{
    return new \WP_Error('atlas_sandbox_file_not_found', sprintf(__('There is no sandbox file named %s.', 'atlas'), $name), ['status' => 404]);
}

/**
 * Load every enabled sandbox file, unless safe mode is on.
 */
function load(): void
{
    // WordPress includes plugins once in a probe before activating one; a stray exit() there would block activation.
    if (defined('WP_SANDBOX_SCRAPING') && WP_SANDBOX_SCRAPING) {
        return;
    }
    if (!is_dir(dir()) || is_safe_mode()) {
        return;
    }

    $enabled = array_values(array_filter(files(), static fn(array $f): bool => $f['enabled']));
    if ($enabled === []) {
        return;
    }

    $current = null;
    register_shutdown_function(static function () use (&$current): void {
        handle_shutdown($current, error_get_last());
    });

    foreach ($enabled as $file) {
        $current = dir() . $file['name'];
        load_file($current);
    }
    $current = null;
}

/**
 * Require one sandbox file in its own scope and output buffer. Throws become a crash marker.
 */
function load_file(string $file): void
{
    // The file may have been disabled or deleted since the folder was listed.
    if (!is_file($file)) {
        return;
    }
    $level = ob_get_level();
    ob_start();

    try {
        (static function (string $atlas_sandbox_file): void {
            include_once $atlas_sandbox_file;
        })($file);
    } catch (\Throwable $e) {
        write_crash_marker($file, $e->getMessage(), $e->getLine());
    }

    // Close only the buffers opened since this call started, so WordPress's own buffers survive.
    $printed = '';
    while (ob_get_level() > $level) {
        $printed = (string) ob_get_clean() . $printed;
    }
    if ($printed !== '' && defined('WP_DEBUG') && WP_DEBUG) {
        error_log(sprintf('Atlas sandbox: discarded output printed while loading %s', basename($file)));
    }
}

/**
 * Shutdown handler. $current_file is non-null only when PHP stopped while a sandbox file was loading.
 * After loading, a fatal error raised from a sandbox file (for example inside one of its hooks) also
 * arms safe mode, so a broken feature cannot keep every request, including Atlas's own, failing.
 *
 * @param array{type: int, message: string, file: string, line: int}|null $last_error
 */
function handle_shutdown(?string $current_file, ?array $last_error): void
{
    if ($current_file === null) {
        if ($last_error === null || !($last_error['type'] & FATAL_TYPES)) {
            return;
        }
        $culprit = sandbox_file_from_error($last_error);
        if ($culprit !== null) {
            $first_line = strtok($last_error['message'], "\n");
            write_crash_marker($culprit, $first_line === false ? $last_error['message'] : $first_line, (int) $last_error['line']);
        }
        return;
    }
    if ($last_error !== null && ($last_error['type'] & FATAL_TYPES)) {
        write_crash_marker($current_file, $last_error['message'], (int) $last_error['line']);
        return;
    }
    write_crash_marker($current_file, 'The sandbox file stopped PHP while loading (exit or die).', 0);
}

/**
 * The sandbox file a fatal error came from: the error's own file, or a sandbox path named in an
 * uncaught exception's message. Null when the error has nothing to do with the sandbox.
 *
 * @param array{type: int, message: string, file: string, line: int} $error
 */
function sandbox_file_from_error(array $error): ?string
{
    $dir = dir();
    $file = wp_normalize_path((string) $error['file']);
    if (str_starts_with($file, $dir)) {
        return $file;
    }
    if (preg_match('#' . preg_quote($dir, '#') . '([^/\s:()]+\.php)#', (string) $error['message'], $m)) {
        return $dir . $m[1];
    }
    return null;
}

function render_safe_mode_notice(): void
{
    if (!is_safe_mode() || !current_user_can('manage_options')) {
        return;
    }
    $info = crash_info();
    printf(
        '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p><a href="%3$s">%4$s</a></p></div>',
        esc_html__('Atlas sandbox is in safe mode.', 'atlas'),
        esc_html(sprintf(
            __('%1$s failed while loading: %2$s. No sandbox files are loading until safe mode is cleared.', 'atlas'),
            $info['file'] ?? '',
            $info['message'] ?? '',
        )),
        esc_url(admin_url('admin.php?page=atlas-sandbox')),
        esc_html__('Open Atlas > Sandbox', 'atlas'),
    );
}
