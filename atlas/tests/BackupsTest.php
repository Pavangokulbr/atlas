<?php

declare(strict_types=1);

use function Atlas\Backups\backup;
use function Atlas\Backups\ensure_root;
use function Atlas\Backups\list_backups;
use function Atlas\Backups\prune;
use function Atlas\Backups\restore;
use function Atlas\Backups\root;

final class BackupsTest extends WP_UnitTestCase
{
    private string $file;

    public function set_up(): void
    {
        parent::set_up();
        $this->file = wp_normalize_path(WP_CONTENT_DIR) . '/atlas-bk-test.txt';
        file_put_contents($this->file, 'v1');
    }

    public function tear_down(): void
    {
        try {
            @unlink($this->file);
            atlas_test_rmdir(root());
        } finally {
            parent::tear_down();
        }
    }

    public function test_backup_copies_file_and_records_original(): void
    {
        $id = backup($this->file, 'write-file');
        $this->assertMatchesRegularExpression('#^\d{4}-\d{2}-\d{2}/wp-content/atlas-bk-test\.txt\.\d{6}-[0-9a-f]{6}\.bak$#', $id);
        $this->assertSame('v1', file_get_contents(root() . $id));
        $entry = list_backups($this->file)[0];
        $this->assertSame($this->file, wp_normalize_path($entry['original']));
        $this->assertSame('write-file', $entry['reason']);
        $this->assertSame($id, $entry['id']);
    }

    public function test_backup_of_missing_file_returns_null(): void
    {
        $this->assertNull(backup(WP_CONTENT_DIR . '/nope.txt', 'x'));
    }

    public function test_list_is_newest_first_and_filtered(): void
    {
        $first = backup($this->file, 'a');
        sleep(1);
        $second = backup($this->file, 'b');
        $other = WP_CONTENT_DIR . '/atlas-bk-other.txt';
        file_put_contents($other, 'o');
        backup($other, 'c');
        unlink($other);

        $ids = array_column(list_backups($this->file), 'id');
        $this->assertSame([$second, $first], $ids);
        $this->assertCount(3, list_backups());
    }

    public function test_restore_puts_old_content_back_and_backs_up_current(): void
    {
        $id = backup($this->file, 'x');
        file_put_contents($this->file, 'v2');
        $r = restore($id);
        $this->assertSame('v1', file_get_contents($this->file));
        $this->assertNotNull($r['backup_of_current']);
        $this->assertSame('v2', file_get_contents(root() . $r['backup_of_current']));
    }

    public function test_restore_recreates_deleted_file(): void
    {
        $id = backup($this->file, 'x');
        unlink($this->file);
        $r = restore($id);
        $this->assertSame('v1', file_get_contents($this->file));
        $this->assertNull($r['backup_of_current']);
    }

    /** @dataProvider bad_ids */
    public function test_restore_refuses_ids_outside_backup_root(string $id): void
    {
        $this->assertWPError(restore($id));
    }

    public static function bad_ids(): array
    {
        return [['../../wp-config.php'], ['/etc/passwd'], ['2026-01-01/missing.txt.120000-abcdef.bak'], ['']];
    }

    public function test_root_blocks_web_access(): void
    {
        ensure_root();
        $this->assertStringContainsString('Require all denied', file_get_contents(root() . '.htaccess'));
        $this->assertFileExists(root() . 'index.php');
    }

    public function test_prune_removes_old_date_folders_only(): void
    {
        backup($this->file, 'x');
        wp_mkdir_p(root() . '2000-01-01');
        file_put_contents(root() . '2000-01-01/old.bak', 'old');
        $this->assertSame(1, prune(30));
        $this->assertDirectoryDoesNotExist(root() . '2000-01-01');
        $this->assertCount(1, list_backups());
    }
}
