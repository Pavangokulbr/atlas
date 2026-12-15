<?php

declare(strict_types=1);

use function Atlas\Audit\prune;
use function Atlas\Audit\query;
use function Atlas\Audit\record;
use function Atlas\Audit\summarize_input;
use function Atlas\Audit\table_name;
use function Atlas\Audit\wrap;

final class AuditTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        global $wpdb;
        // Inside the test transaction, so it is rolled back with everything else.
        $wpdb->query('DELETE FROM ' . table_name());
    }

    public function test_table_exists(): void
    {
        global $wpdb;
        $this->assertSame(table_name(), $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', table_name())));
    }

    public function test_wrap_records_ok_call_with_user_and_input(): void
    {
        $user = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user);
        $cb = wrap('atlas/read-file', static fn(array $in) => ['ok' => true]);
        $this->assertSame(['ok' => true], $cb(['path' => 'x']));
        $row = query()['rows'][0];
        $this->assertSame('atlas/read-file', $row['ability']);
        $this->assertSame('ok', $row['status']);
        $this->assertSame($user, (int) $row['user_id']);
        $this->assertSame('{"path":"x"}', $row['input']);
        $this->assertGreaterThanOrEqual(0, (int) $row['duration_ms']);
    }

    public function test_row_exists_as_running_while_the_callback_executes(): void
    {
        $cb = wrap('atlas/execute-php', static fn() => ['seen' => query()['rows'][0]['status'] ?? 'none']);
        $this->assertSame(['seen' => 'running'], $cb(['code' => 'return 1;']));
        $this->assertSame('ok', query()['rows'][0]['status']);
        $this->assertSame(1, query()['total']);
    }

    public function test_call_that_never_finished_is_marked_error_at_shutdown(): void
    {
        // What the shutdown handler does after exit(), a fatal error or a time limit inside an ability.
        $id = \Atlas\Audit\start('atlas/execute-php', ['code' => 'exit;']);
        \Atlas\Audit\finish_if_unfinished($id, hrtime(true), null);
        $row = query()['rows'][0];
        $this->assertSame('error', $row['status']);
        $this->assertStringContainsString('did not finish', $row['error']);
        $this->assertStringContainsString('exit;', $row['input']);
    }

    public function test_unfinished_call_records_the_fatal_message(): void
    {
        $id = \Atlas\Audit\start('atlas/execute-php', []);
        \Atlas\Audit\finish_if_unfinished($id, hrtime(true), ['type' => E_ERROR, 'message' => 'Cannot redeclare x()', 'file' => 'f', 'line' => 1]);
        $this->assertStringContainsString('Cannot redeclare x()', query()['rows'][0]['error']);
    }

    public function test_finished_call_is_not_touched_at_shutdown(): void
    {
        $cb = wrap('atlas/x', static fn() => ['ok' => true]);
        $cb([]);
        $id = (int) query()['rows'][0]['id'];
        \Atlas\Audit\finish_if_unfinished($id, hrtime(true), ['type' => E_ERROR, 'message' => 'late', 'file' => 'f', 'line' => 1]);
        $this->assertSame('ok', query()['rows'][0]['status']);
    }

    public function test_wrap_records_wp_error_as_error(): void
    {
        $cb = wrap('atlas/read-file', static fn() => new WP_Error('x', 'boom'));
        $cb([]);
        $row = query()['rows'][0];
        $this->assertSame(['error', 'boom'], [$row['status'], $row['error']]);
    }

    public function test_wrap_turns_throwable_into_wp_error_and_records_it(): void
    {
        $cb = wrap('atlas/x', static function () {
            throw new RuntimeException('bad');
        });
        $r = $cb([]);
        $this->assertWPError($r);
        $this->assertSame('atlas_exception', $r->get_error_code());
        $this->assertSame('error', query()['rows'][0]['status']);
    }

    public function test_wrap_accepts_null_input(): void
    {
        $cb = wrap('atlas/x', static fn($in = null) => ['got' => $in]);
        $this->assertSame(['got' => null], $cb(null));
        $this->assertSame('null', query()['rows'][0]['input']);
    }

    public function test_input_truncated_to_2000_chars_except_execute_php(): void
    {
        $big = ['content' => str_repeat('a', 5000)];
        $this->assertSame(2000, mb_strlen(summarize_input('atlas/write-file', $big)));
        $code = ['code' => str_repeat('b', 5000)];
        $this->assertGreaterThan(5000, strlen(summarize_input('atlas/execute-php', $code)));
    }

    public function test_query_filters_and_pages_newest_first(): void
    {
        record('atlas/a', [], 'ok', null, 1);
        record('atlas/b', [], 'error', 'e', 1);
        record('atlas/a', [], 'ok', null, 1);
        $all = query();
        $this->assertSame(3, $all['total']);
        $this->assertSame('atlas/a', $all['rows'][0]['ability']);
        $this->assertSame(2, query(['ability' => 'atlas/a'])['total']);
        $this->assertSame(1, query(['status' => 'error'])['total']);
        $this->assertCount(1, query(['per_page' => 1, 'page' => 2])['rows']);
    }

    public function test_prune_deletes_rows_older_than_days(): void
    {
        record('atlas/x', [], 'ok', null, 1);
        global $wpdb;
        $wpdb->query('UPDATE ' . table_name() . ' SET created_at = UTC_TIMESTAMP() - INTERVAL 91 DAY');
        record('atlas/fresh', [], 'ok', null, 1);
        $this->assertSame(1, prune(90));
        $this->assertSame(1, query()['total']);
    }
}
