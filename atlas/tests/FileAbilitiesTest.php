<?php

declare(strict_types=1);

use function Atlas\Backups\list_backups;
use function Atlas\Backups\root;

final class FileAbilitiesTest extends WP_UnitTestCase
{
    private const DIR = 'wp-content/atlas-ft';

    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        wp_mkdir_p(ABSPATH . self::DIR);
        global $wpdb;
        $wpdb->query('DELETE FROM ' . \Atlas\Audit\table_name());
    }

    public function tear_down(): void
    {
        try {
            atlas_test_rmdir(ABSPATH . self::DIR);
            atlas_test_rmdir(root());
        } finally {
            parent::tear_down();
        }
    }

    private function run_ability(string $name, array $input): mixed
    {
        $ability = wp_get_ability($name);
        $this->assertNotNull($ability, "$name is not registered");
        return $ability->execute($input);
    }

    private function put(string $name, string $content): string
    {
        file_put_contents(ABSPATH . self::DIR . '/' . $name, $content);
        return self::DIR . '/' . $name;
    }

    public function test_read_file_returns_text_and_base64_for_binary(): void
    {
        $text = $this->run_ability('atlas/read-file', ['path' => $this->put('t.txt', 'hello')]);
        $this->assertSame(['hello', 'utf-8', 5, false], [$text['content'], $text['encoding'], $text['size'], $text['truncated']]);
        $bin = $this->run_ability('atlas/read-file', ['path' => $this->put('b.bin', "\x00\xff")]);
        $this->assertSame(['base64', base64_encode("\x00\xff")], [$bin['encoding'], $bin['content']]);
    }

    public function test_read_file_offset_and_limit_set_truncated(): void
    {
        $r = $this->run_ability('atlas/read-file', ['path' => $this->put('ten.txt', '0123456789'), 'offset' => 2, 'limit' => 4]);
        $this->assertSame(['2345', 4, true], [$r['content'], $r['bytes_read'], $r['truncated']]);
        $all = $this->run_ability('atlas/read-file', ['path' => self::DIR . '/ten.txt', 'limit' => -1]);
        $this->assertSame(['0123456789', false], [$all['content'], $all['truncated']]);
    }

    public function test_read_file_outside_root_reports_code_in_message(): void
    {
        $r = $this->run_ability('atlas/read-file', ['path' => '../../etc/passwd']);
        $this->assertWPError($r);
        $this->assertSame('atlas_path_outside_root', $r->get_error_code());
        $this->assertStringStartsWith('atlas_path_outside_root: ', $r->get_error_message());
    }

    public function test_list_directory_lists_entries_sorted(): void
    {
        $this->put('b.txt', 'b');
        $this->put('a.txt', 'aa');
        wp_mkdir_p(ABSPATH . self::DIR . '/sub');
        $r = $this->run_ability('atlas/list-directory', ['path' => self::DIR]);
        $this->assertSame(['a.txt', 'b.txt', 'sub'], array_column($r['entries'], 'name'));
        $this->assertSame(['file', 2], [$r['entries'][0]['type'], $r['entries'][0]['size']]);
        $this->assertSame('dir', $r['entries'][2]['type']);
        $this->assertFalse($r['truncated']);
    }

    public function test_write_file_creates_then_backs_up_previous_version(): void
    {
        $path = self::DIR . '/new/w.txt';
        $first = $this->run_ability('atlas/write-file', ['path' => $path, 'content' => 'v1']);
        $this->assertNull($first['backup_id']);
        $this->assertSame(2, $first['bytes']);
        $second = $this->run_ability('atlas/write-file', ['path' => $path, 'content' => 'v2']);
        $this->assertNotNull($second['backup_id']);
        $this->assertSame('v1', file_get_contents(root() . $second['backup_id']));
        $this->assertSame('v2', file_get_contents(ABSPATH . $path));
    }

    public function test_write_file_decodes_base64(): void
    {
        $this->run_ability('atlas/write-file', ['path' => self::DIR . '/b64.bin', 'content' => base64_encode("\x01\x02"), 'encoding' => 'base64']);
        $this->assertSame("\x01\x02", file_get_contents(ABSPATH . self::DIR . '/b64.bin'));
    }

    public function test_write_file_refuses_php_that_does_not_parse(): void
    {
        $r = $this->run_ability('atlas/write-file', ['path' => self::DIR . '/bad.php', 'content' => "<?php echo 1\n}"]);
        $this->assertSame('atlas_php_parse_error', $r->get_error_code());
        $this->assertFileDoesNotExist(ABSPATH . self::DIR . '/bad.php');
    }

    public function test_edit_file_not_found_leaves_file_and_writes_no_backup(): void
    {
        $path = $this->put('e.txt', 'a b a');
        $before = count(list_backups());
        $r = $this->run_ability('atlas/edit-file', ['path' => $path, 'old_string' => 'zzz', 'new_string' => 'y']);
        $this->assertSame('atlas_edit_not_found', $r->get_error_code());
        $this->assertSame('a b a', file_get_contents(ABSPATH . $path));
        $this->assertSame($before, count(list_backups()));
    }

    public function test_edit_file_ambiguous_without_replace_all(): void
    {
        $path = $this->put('e.txt', 'a b a');
        $r = $this->run_ability('atlas/edit-file', ['path' => $path, 'old_string' => 'a', 'new_string' => 'y']);
        $this->assertSame('atlas_edit_ambiguous', $r->get_error_code());
        $this->assertStringContainsString('2', $r->get_error_message());
        $this->assertSame('a b a', file_get_contents(ABSPATH . $path));
        $this->assertCount(0, list_backups());
    }

    public function test_edit_file_single_and_replace_all(): void
    {
        $path = $this->put('e.txt', 'a b a');
        $one = $this->run_ability('atlas/edit-file', ['path' => $path, 'old_string' => 'b', 'new_string' => 'c']);
        $this->assertSame(1, $one['replacements']);
        $this->assertNotNull($one['backup_id']);
        $all = $this->run_ability('atlas/edit-file', ['path' => $path, 'old_string' => 'a', 'new_string' => 'z', 'replace_all' => true]);
        $this->assertSame(2, $all['replacements']);
        $this->assertSame('z c z', file_get_contents(ABSPATH . $path));
    }

    public function test_edit_file_refuses_php_result_that_does_not_parse(): void
    {
        $path = $this->put('ok.php', '<?php echo 1;');
        $r = $this->run_ability('atlas/edit-file', ['path' => $path, 'old_string' => ';', 'new_string' => '']);
        $this->assertSame('atlas_php_parse_error', $r->get_error_code());
        $this->assertSame('<?php echo 1;', file_get_contents(ABSPATH . $path));
    }

    public function test_delete_file_refuses_folders_and_backs_up_files(): void
    {
        $this->assertSame('atlas_not_a_file', $this->run_ability('atlas/delete-file', ['path' => self::DIR])->get_error_code());
        $path = $this->put('d.txt', 'keep me');
        $r = $this->run_ability('atlas/delete-file', ['path' => $path]);
        $this->assertFileDoesNotExist(ABSPATH . $path);
        $this->assertSame('keep me', file_get_contents(root() . $r['backup_id']));
    }

    public function test_restore_backup_lists_then_restores(): void
    {
        $path = $this->put('r.txt', 'v1');
        $this->run_ability('atlas/write-file', ['path' => $path, 'content' => 'v2']);
        $list = $this->run_ability('atlas/restore-backup', ['path' => $path]);
        $this->assertCount(1, $list['backups']);
        $r = $this->run_ability('atlas/restore-backup', ['id' => $list['backups'][0]['id']]);
        $this->assertSame('v1', file_get_contents(ABSPATH . $path));
        $this->assertNotNull($r['backup_of_current']);
    }

    public function test_delete_and_write_refuse_when_backup_fails(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores folder permissions');
        }
        $path = $this->put('precious.txt', 'keep');
        \Atlas\Backups\ensure_root();
        chmod(root(), 0500);
        try {
            $d = $this->run_ability('atlas/delete-file', ['path' => $path]);
            $this->assertSame('atlas_backup_failed', $d->get_error_code());
            $this->assertSame('keep', file_get_contents(ABSPATH . $path));
            $w = $this->run_ability('atlas/write-file', ['path' => $path, 'content' => 'new']);
            $this->assertSame('atlas_backup_failed', $w->get_error_code());
            $this->assertSame('keep', file_get_contents(ABSPATH . $path));
        } finally {
            chmod(root(), 0755);
        }
    }

    public function test_writes_leave_no_temporary_files(): void
    {
        $this->run_ability('atlas/write-file', ['path' => self::DIR . '/atomic.txt', 'content' => 'one']);
        $this->run_ability('atlas/edit-file', ['path' => self::DIR . '/atomic.txt', 'old_string' => 'one', 'new_string' => 'two']);
        $this->assertSame('two', file_get_contents(ABSPATH . self::DIR . '/atomic.txt'));
        $this->assertSame(['atomic.txt'], array_values(array_diff(scandir(ABSPATH . self::DIR), ['.', '..'])));
    }

    public function test_writes_inside_backup_root_are_refused(): void
    {
        \Atlas\Backups\ensure_root();
        $r = $this->run_ability('atlas/write-file', ['path' => 'wp-content/atlas-backups/x.txt', 'content' => 'x']);
        $this->assertSame('atlas_path_protected', $r->get_error_code());
    }

    public function test_every_call_is_audited(): void
    {
        $this->run_ability('atlas/read-file', ['path' => $this->put('t.txt', 'x')]);
        $this->assertSame('atlas/read-file', \Atlas\Audit\query()['rows'][0]['ability']);
    }

    public function test_switched_off_atlas_refuses_abilities(): void
    {
        \Atlas\Settings\disable();
        // Core reports a refused permission check as incorrect usage and returns the WP_Error.
        $this->setExpectedIncorrectUsage('WP_Ability::execute');
        $r = $this->run_ability('atlas/read-file', ['path' => $this->put('t.txt', 'x')]);
        $this->assertWPError($r);
    }

    public function test_abilities_are_public_for_mcp_with_annotations(): void
    {
        $meta = wp_get_ability('atlas/read-file')->get_meta();
        $this->assertTrue($meta['mcp']['public']);
        $this->assertTrue($meta['annotations']['readonly']);
        $this->assertTrue(wp_get_ability('atlas/delete-file')->get_meta()['annotations']['destructive']);
    }
}
