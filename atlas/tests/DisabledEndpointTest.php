<?php

declare(strict_types=1);

/**
 * While Atlas is off the adapter is not loaded, but /mcp/atlas still answers, so an agent
 * whose session is open learns why its calls stopped working (review focus 5).
 */
final class DisabledEndpointTest extends WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        \Atlas\Settings\disable();
        $GLOBALS['wp_rest_server'] = null;
        rest_get_server();
    }

    public function tear_down(): void
    {
        try {
            $GLOBALS['wp_rest_server'] = null;
        } finally {
            parent::tear_down();
        }
    }

    private function post(): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/mcp/atlas');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/list']));
        return rest_get_server()->dispatch($request);
    }

    public function test_admin_gets_atlas_disabled_as_json_rpc_error(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $r = $this->post();
        $this->assertSame(403, $r->get_status());
        $data = $r->get_data();
        $this->assertSame('2.0', $data['jsonrpc']);
        $this->assertSame(7, $data['id']);
        $this->assertStringContainsString('atlas_disabled', $data['error']['message']);
        $this->assertStringContainsString('Atlas > Connect', $data['error']['message']);
    }

    public function test_anonymous_request_gets_401(): void
    {
        wp_set_current_user(0);
        $this->assertSame(401, $this->post()->get_status());
    }
}
