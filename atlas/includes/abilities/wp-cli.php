<?php

/**
 * Finding and running WP-CLI for the atlas/run-wp-cli ability.
 *
 * Commands run through proc_open() with an argument array, so no shell ever
 * interprets the agent's arguments.
 */

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

const WP_CLI_OUTPUT_CAP = 1048576;

/**
 * Absolute path of the WP-CLI executable, or null when WP-CLI cannot run on this server.
 * Sites can point Atlas at a custom location with the atlas_wp_cli_command filter.
 */
function wp_cli_command(): ?string
{
    return wp_cli_cache();
}

function wp_cli_command_reset(): void
{
    wp_cli_cache(true);
}

function wp_cli_cache(bool $reset = false): ?string
{
    static $resolved = false;
    static $value = null;
    if ($reset) {
        $resolved = false;
        $value = null;
        return null;
    }
    if (!$resolved) {
        $value = find_wp_cli();
        $resolved = true;
    }
    return $value;
}

function find_wp_cli(): ?string
{
    $filtered = apply_filters('atlas_wp_cli_command', null);
    if (is_string($filtered) && $filtered !== '') {
        return $filtered;
    }
    if (!function_exists('proc_open')) {
        return null;
    }

    $candidates = ['/usr/local/bin/wp', '/usr/bin/wp'];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
        if ($dir !== '') {
            $candidates[] = rtrim($dir, '/') . '/wp';
        }
    }
    foreach ($candidates as $candidate) {
        if (@is_file($candidate) && @is_executable($candidate)) {
            return $candidate;
        }
    }
    return null;
}

/**
 * @param list<string> $args
 * @return array{exit_code: int, stdout: string, stderr: string, timed_out: bool}|\WP_Error
 */
function run_wp_cli(array $args, int $timeout): array|\WP_Error
{
    $wp = wp_cli_command();
    if ($wp === null) {
        return new \WP_Error('atlas_wp_cli_unavailable', __('WP-CLI is not available on this server.', 'atlas'), ['status' => 501]);
    }

    $command = array_merge([$wp], array_map('strval', $args), ['--path=' . ABSPATH, '--url=' . home_url()]);
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ABSPATH);
    if (!is_resource($process)) {
        return new \WP_Error('atlas_wp_cli_failed', __('Could not start WP-CLI.', 'atlas'));
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $exit_code = -1;
    $timed_out = false;
    $deadline = microtime(true) + $timeout;

    while (true) {
        $read = [$pipes[1], $pipes[2]];
        $write = null;
        $except = null;
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            $timed_out = true;
            proc_terminate($process);
            break;
        }
        if (@stream_select($read, $write, $except, 0, (int) min(200000, $remaining * 1000000)) !== false) {
            foreach ($read as $stream) {
                $chunk = (string) fread($stream, 65536);
                if ($stream === $pipes[1]) {
                    $stdout = substr($stdout . $chunk, 0, WP_CLI_OUTPUT_CAP);
                } else {
                    $stderr = substr($stderr . $chunk, 0, WP_CLI_OUTPUT_CAP);
                }
            }
        }
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exit_code = (int) $status['exitcode'];
            $stdout = substr($stdout . (string) stream_get_contents($pipes[1]), 0, WP_CLI_OUTPUT_CAP);
            $stderr = substr($stderr . (string) stream_get_contents($pipes[2]), 0, WP_CLI_OUTPUT_CAP);
            break;
        }
    }

    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return ['exit_code' => $exit_code, 'stdout' => $stdout, 'stderr' => $stderr, 'timed_out' => $timed_out];
}
