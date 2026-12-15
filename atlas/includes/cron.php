<?php

/**
 * Daily cleanup: audit entries older than 90 days, backups older than 30 days.
 */

declare(strict_types=1);

namespace Atlas\Cron;

if (!defined('ABSPATH')) {
    exit();
}

const HOOK = 'atlas_daily';

function schedule(): void
{
    if (!wp_next_scheduled(HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', HOOK);
    }
}

function unschedule(): void
{
    wp_clear_scheduled_hook(HOOK);
}

function run_daily(): void
{
    \Atlas\Audit\prune(90);
    \Atlas\Backups\prune(30);
}
