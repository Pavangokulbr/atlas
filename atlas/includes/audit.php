<?php

/**
 * Audit log: one row per Atlas ability call.
 *
 * Every ability's execute callback is wrapped by wrap(), so the log does not depend
 * on individual abilities remembering to write to it.
 */

declare(strict_types=1);

namespace Atlas\Audit;

if (!defined('ABSPATH')) {
    exit();
}

const DB_VERSION = '1';
const INPUT_LIMIT = 2000;

function table_name(): string
{
    global $wpdb;
    return $wpdb->prefix . 'atlas_audit';
}

function install(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table = table_name();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        created_at datetime NOT NULL,
        user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        ability varchar(191) NOT NULL,
        input longtext NOT NULL,
        status varchar(10) NOT NULL,
        error text NULL,
        duration_ms int(10) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY created_at (created_at),
        KEY ability (ability)
    ) {$charset};");

    update_option('atlas_db_version', DB_VERSION);
}

function maybe_install(): void
{
    if (get_option('atlas_db_version') !== DB_VERSION) {
        install();
    }
}

function record(string $ability, mixed $input, string $status, ?string $error, int $duration_ms): void
{
    finish(start($ability, $input), $status, $error, $duration_ms);
}

/**
 * Write a "running" row before an ability runs, so even a call that ends the request
 * (exit, fatal error, time limit) leaves a trace.
 *
 * @return int Row id.
 */
function start(string $ability, mixed $input): int
{
    global $wpdb;
    $wpdb->insert(table_name(), [
        'created_at' => gmdate('Y-m-d H:i:s'),
        'user_id' => get_current_user_id(),
        'ability' => $ability,
        'input' => summarize_input($ability, $input),
        'status' => 'running',
        'error' => null,
        'duration_ms' => 0,
    ]);
    return (int) $wpdb->insert_id;
}

function finish(int $id, string $status, ?string $error, int $duration_ms): void
{
    global $wpdb;
    $wpdb->update(
        table_name(),
        ['status' => $status, 'error' => $error, 'duration_ms' => max(0, $duration_ms)],
        ['id' => $id],
    );
}

/**
 * Shutdown handler: mark a call that never returned as an error, with the fatal message when there is one.
 *
 * @param array{type: int, message: string, file: string, line: int}|null $last_error
 */
function finish_if_unfinished(int $id, int $start_ns, ?array $last_error): void
{
    global $wpdb;
    $message = __('The call did not finish (exit, fatal error or time limit).', 'atlas');
    if ($last_error !== null && ($last_error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
        $message .= ' ' . $last_error['message'];
    }
    $wpdb->query($wpdb->prepare(
        'UPDATE ' . table_name() . " SET status = 'error', error = %s, duration_ms = %d WHERE id = %d AND status = 'running'",
        $message,
        max(0, (int) ((hrtime(true) - $start_ns) / 1_000_000)),
        $id,
    ));
}

/**
 * JSON copy of the input for the log. Truncated to 2000 characters, except for
 * execute-php, whose full code is kept so every change made with PHP can be traced.
 */
function summarize_input(string $ability, mixed $input): string
{
    $json = (string) wp_json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($ability === 'atlas/execute-php') {
        return $json;
    }
    return mb_substr($json, 0, INPUT_LIMIT);
}

/**
 * Wrap an ability's execute callback so every call is timed and logged.
 * A thrown exception becomes a WP_Error with code atlas_exception.
 */
function wrap(string $ability, callable $callback): \Closure
{
    return static function (mixed $input = null) use ($ability, $callback): mixed {
        $start = hrtime(true);
        $id = start($ability, $input);
        $state = new \stdClass();
        $state->done = false;
        register_shutdown_function(static function () use ($id, $start, $state): void {
            if (!$state->done) {
                finish_if_unfinished($id, $start, error_get_last());
            }
        });

        try {
            $result = $callback($input);
        } catch (\Throwable $e) {
            $result = new \WP_Error('atlas_exception', $e->getMessage());
        }
        $state->done = true;
        $duration_ms = (int) ((hrtime(true) - $start) / 1_000_000);

        if (is_wp_error($result)) {
            finish($id, 'error', $result->get_error_message(), $duration_ms);
        } else {
            finish($id, 'ok', null, $duration_ms);
        }
        return $result;
    };
}

/**
 * @param array{per_page?: int, page?: int, ability?: ?string, status?: ?string} $args
 * @return array{rows: list<array<string, string>>, total: int}
 */
function query(array $args = []): array
{
    global $wpdb;
    $per_page = max(1, (int) ($args['per_page'] ?? 50));
    $page = max(1, (int) ($args['page'] ?? 1));

    $where = ['1=1'];
    $params = [];
    if (!empty($args['ability'])) {
        $where[] = 'ability = %s';
        $params[] = (string) $args['ability'];
    }
    if (!empty($args['status'])) {
        $where[] = 'status = %s';
        $params[] = (string) $args['status'];
    }
    $where_sql = implode(' AND ', $where);
    $table = table_name();

    $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
    $total = (int) $wpdb->get_var($params === [] ? $count_sql : $wpdb->prepare($count_sql, $params));

    $rows_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results($wpdb->prepare($rows_sql, [...$params, $per_page, ($page - 1) * $per_page]), ARRAY_A);

    return ['rows' => $rows ?: [], 'total' => $total];
}

function prune(int $days = 90): int
{
    global $wpdb;
    $table = table_name();
    return (int) $wpdb->query($wpdb->prepare(
        "DELETE FROM {$table} WHERE created_at < UTC_TIMESTAMP() - INTERVAL %d DAY",
        $days,
    ));
}
