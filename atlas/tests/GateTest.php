<?php

declare(strict_types=1);

use function Atlas\Gate\check;
use function Atlas\Gate\permission_callback;

final class GateTest extends WP_UnitTestCase
{
    private function as_role(string $role): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
    }

    public function test_disabled_returns_atlas_disabled_with_where_to_fix(): void
    {
        $this->as_role('administrator');
        \Atlas\Settings\disable();
        $r = check();
        $this->assertWPError($r);
        $this->assertSame('atlas_disabled', $r->get_error_code());
        $this->assertStringContainsString('Atlas > Connect', $r->get_error_message());
        $this->assertSame(403, $r->get_error_data()['status']);
    }

    public function test_switching_off_mid_session_refuses_next_call(): void
    {
        $this->as_role('administrator');
        \Atlas\Settings\enable();
        $this->assertTrue(permission_callback());
        \Atlas\Settings\disable();
        $this->assertSame('atlas_disabled', permission_callback()->get_error_code());
    }

    public function test_editor_is_forbidden(): void
    {
        \Atlas\Settings\enable();
        $this->as_role('editor');
        $this->assertSame('atlas_forbidden', check()->get_error_code());
    }

    public function test_admin_passes_when_enabled(): void
    {
        \Atlas\Settings\enable();
        $this->as_role('administrator');
        $this->assertTrue(check());
    }

    public function test_multisite_requires_super_admin(): void
    {
        // A subsite administrator must not get server-wide PHP and file access on a network.
        $this->assertFalse(\Atlas\Gate\user_allowed(true, false, true));
        $this->assertTrue(\Atlas\Gate\user_allowed(true, true, true));
        $this->assertTrue(\Atlas\Gate\user_allowed(false, false, true));
        $this->assertFalse(\Atlas\Gate\user_allowed(false, false, false));
    }

    public function test_tripped_domain_lock_refuses(): void
    {
        $this->as_role('administrator');
        \Atlas\Settings\enable();
        update_option('home', 'https://moved.test');
        $this->assertSame('atlas_disabled', check()->get_error_code());
    }
}
