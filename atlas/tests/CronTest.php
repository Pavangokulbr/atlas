<?php

declare(strict_types=1);

use function Atlas\Cron\run_daily;
use function Atlas\Cron\schedule;
use function Atlas\Cron\unschedule;

final class CronTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        global $wpdb;
        // Inside the test transaction, so it is rolled back with everything else.
        $wpdb->query('DELETE FROM ' . \Atlas\Audit\table_name());
    }

    public function tear_down(): void
    {
        try {
            atlas_test_rmdir(\Atlas\Backups\root());
        } finally {
            parent::tear_down();
        }
    }

    public function test_schedule_and_unschedule_daily_event(): void
    {
        unschedule();
        schedule();
        $this->assertNotFalse(wp_next_scheduled('atlas_daily'));
        $this->assertSame('daily', wp_get_schedule('atlas_daily'));
        unschedule();
        $this->assertFalse(wp_next_scheduled('atlas_daily'));
    }

    public function test_run_daily_prunes_audit_and_backups(): void
    {
        global $wpdb;
        \Atlas\Audit\record('atlas/x', [], 'ok', null, 1);
        $wpdb->query('UPDATE ' . \Atlas\Audit\table_name() . ' SET created_at = UTC_TIMESTAMP() - INTERVAL 91 DAY');
        wp_mkdir_p(\Atlas\Backups\root() . '2000-01-01');

        run_daily();

        $this->assertSame(0, \Atlas\Audit\query()['total']);
        $this->assertDirectoryDoesNotExist(\Atlas\Backups\root() . '2000-01-01');
    }
}
