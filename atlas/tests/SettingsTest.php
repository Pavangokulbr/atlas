<?php

declare(strict_types=1);

use function Atlas\Settings\check_domain_lock;
use function Atlas\Settings\current_host;
use function Atlas\Settings\disable;
use function Atlas\Settings\enable;
use function Atlas\Settings\is_enabled;
use function Atlas\Settings\locked_host;
use function Atlas\Settings\tripped_host;

final class SettingsTest extends WP_UnitTestCase
{
    public function test_enable_records_current_host(): void
    {
        enable();
        $this->assertTrue(is_enabled());
        $this->assertSame(current_host(), locked_host());
    }

    public function test_disable_turns_atlas_off(): void
    {
        enable();
        disable();
        $this->assertFalse(is_enabled());
    }

    public function test_current_host_includes_port_and_is_lowercase(): void
    {
        update_option('home', 'http://Example.TEST:8888');
        $this->assertSame('example.test:8888', current_host());
    }

    public function test_same_host_keeps_atlas_on(): void
    {
        enable();
        $this->assertTrue(check_domain_lock());
        $this->assertTrue(is_enabled());
    }

    public function test_www_change_trips_lock(): void
    {
        update_option('home', 'https://site.test');
        enable();
        update_option('home', 'https://www.site.test');
        $this->assertFalse(check_domain_lock());
        $this->assertFalse(is_enabled());
        $this->assertSame('site.test', tripped_host());
    }

    public function test_port_change_trips_lock(): void
    {
        update_option('home', 'http://localhost:8888');
        enable();
        update_option('home', 'http://localhost:9999');
        $this->assertFalse(check_domain_lock());
        $this->assertSame('localhost:8888', tripped_host());
    }

    public function test_enable_clears_tripped_flag(): void
    {
        update_option('atlas_domain_lock_tripped', 'old.test');
        enable();
        $this->assertSame('', tripped_host());
    }

    public function test_search_replace_of_the_domain_does_not_defeat_the_lock(): void
    {
        // A clone followed by `wp search-replace site.test staging.site.test` rewrites option text too.
        update_option('home', 'https://site.test');
        enable();
        update_option('home', 'https://staging.site.test');
        update_option('atlas_locked_host', 'staging.site.test');
        $this->assertFalse(check_domain_lock());
        $this->assertFalse(is_enabled());
    }

    public function test_enabled_without_locked_host_locks_to_current_host(): void
    {
        // Switched on outside Atlas's own toggle, e.g. `wp option update atlas_enabled 1`.
        update_option('home', 'http://localhost:8888');
        update_option('atlas_enabled', '1');
        delete_option('atlas_locked_host');
        delete_option('atlas_locked_host_hash');
        $this->assertTrue(check_domain_lock());
        $this->assertTrue(is_enabled());
        $this->assertSame('localhost:8888', locked_host());
        $this->assertSame('', tripped_host());
    }

    public function test_check_when_disabled_does_nothing(): void
    {
        disable();
        update_option('atlas_locked_host', 'other.test');
        $this->assertTrue(check_domain_lock());
        $this->assertSame('', tripped_host());
    }
}
