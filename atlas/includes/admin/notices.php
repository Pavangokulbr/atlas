<?php

/**
 * Admin notices: domain lock tripped, and Application Passwords unavailable while Atlas is on.
 * The sandbox safe-mode notice lives in sandbox.php.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Keep a message for the current user's next admin screen (a save handler redirects right after it runs).
 */
function queue_notice(string $type, string $message): void
{
    $key = 'atlas_notice_' . get_current_user_id();
    $queue = get_transient($key);
    $queue = is_array($queue) ? $queue : [];
    $queue[] = ['type' => $type === 'error' ? 'error' : 'success', 'message' => $message];
    set_transient($key, $queue, 5 * MINUTE_IN_SECONDS);
}

function render_queued_notices(): void
{
    $key = 'atlas_notice_' . get_current_user_id();
    $queue = get_transient($key);
    if (!is_array($queue)) {
        return;
    }
    delete_transient($key);
    foreach ($queue as $notice) {
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($notice['type']), esc_html($notice['message']));
    }
}

function render_notices(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    render_queued_notices();

    $tripped = \Atlas\Settings\tripped_host();
    if ($tripped !== '') {
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html(sprintf(
                __('Atlas was switched off because this site\'s address changed from %1$s to %2$s. Switch it on again under Atlas > Connect if this is intended.', 'atlas'),
                $tripped,
                \Atlas\Settings\current_host(),
            )),
        );
    }

    if (\Atlas\Settings\is_enabled()) {
        $passwords = application_passwords_status();
        if (!$passwords['available']) {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html('Atlas: ' . $passwords['reason']));
        }
    }
}
