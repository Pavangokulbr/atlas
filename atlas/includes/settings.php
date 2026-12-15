<?php

/**
 * Kill switch and domain lock.
 *
 * Atlas is off until an administrator switches it on. Switching it on records the
 * site's host (with port). If the site later answers on a different host, for
 * example a staging clone or a www change, Atlas switches itself off.
 */

declare(strict_types=1);

namespace Atlas\Settings;

if (!defined('ABSPATH')) {
    exit();
}

const OPTION_ENABLED = 'atlas_enabled';
const OPTION_LOCKED_HOST = 'atlas_locked_host';
const OPTION_TRIPPED = 'atlas_domain_lock_tripped';
// The lock compares a hash, because a clone's search-replace of the domain also rewrites plain option text.
const OPTION_LOCKED_HASH = 'atlas_locked_host_hash';

function host_hash(string $host): string
{
    return hash('sha256', 'atlas-domain-lock|' . $host);
}

function lock_to(string $host): void
{
    update_option(OPTION_LOCKED_HOST, $host);
    update_option(OPTION_LOCKED_HASH, host_hash($host));
}

function is_enabled(): bool
{
    return get_option(OPTION_ENABLED) === '1';
}

function enable(): void
{
    update_option(OPTION_ENABLED, '1');
    lock_to(current_host());
    delete_option(OPTION_TRIPPED);
}

function disable(): void
{
    delete_option(OPTION_ENABLED);
}

/**
 * The site's host as clients reach it: lowercase, with ":port" when a port is set.
 */
function current_host(): string
{
    $parts = wp_parse_url(home_url());
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (isset($parts['port'])) {
        $host .= ':' . (int) $parts['port'];
    }
    return $host;
}

function locked_host(): string
{
    return (string) get_option(OPTION_LOCKED_HOST, '');
}

/**
 * The host Atlas was locked to when the lock last tripped, or an empty string.
 */
function tripped_host(): string
{
    return (string) get_option(OPTION_TRIPPED, '');
}

/**
 * Switch Atlas off when the site's host no longer matches the locked host.
 *
 * @return bool False when the lock tripped on this call.
 */
function check_domain_lock(): bool
{
    if (!is_enabled()) {
        return true;
    }

    $locked = locked_host();
    $hash = (string) get_option(OPTION_LOCKED_HASH, '');
    if ($hash === '' && $locked === '') {
        // Switched on without Atlas's own toggle (for example through WP-CLI): lock to this host now.
        lock_to(current_host());
        return true;
    }
    if ($hash === '') {
        // Locked before the hash existed: adopt the recorded host.
        $hash = host_hash($locked);
        update_option(OPTION_LOCKED_HASH, $hash);
    }
    if (hash_equals($hash, host_hash(current_host()))) {
        return true;
    }

    update_option(OPTION_TRIPPED, $locked);
    disable();
    return false;
}
