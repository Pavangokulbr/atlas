<?php

declare(strict_types=1);

final class SmokeTest extends WP_UnitTestCase
{
    public function test_plugin_constants_are_defined(): void
    {
        $this->assertSame('0.3.2', ATLAS_VERSION);
        $this->assertSame(30, ATLAS_MAX_EXECUTION_TIME);
    }

    public function test_abilities_api_is_available(): void
    {
        $this->assertTrue(function_exists('wp_register_ability'));
    }
}
