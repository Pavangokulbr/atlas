<?php

declare(strict_types=1);

use function Atlas\Mcp\default_protocol_version_header;
use function Atlas\Mcp\endpoint_url;
use function Atlas\Mcp\normalize_empty_properties;
use function Atlas\Mcp\server_config;
use function Atlas\Mcp\unwrap_failure;

final class McpTest extends WP_UnitTestCase
{
    public function test_server_config_renames_default_server(): void
    {
        $c = server_config(['server_id' => 'mcp-adapter-default-server', 'tools' => ['a']]);
        $this->assertSame(
            ['atlas', 'mcp', 'atlas', 'Atlas', ATLAS_VERSION],
            [$c['server_id'], $c['server_route_namespace'], $c['server_route'], $c['server_name'], $c['server_version']],
        );
        $this->assertSame(['a'], $c['tools']);
        $this->assertStringContainsString('atlas/agent-context', $c['server_description']);
    }

    public function test_server_serves_tools_only_whatever_other_plugins_register(): void
    {
        $c = server_config(['resources' => ['x/res'], 'prompts' => ['x/prompt']]);
        $this->assertSame([], $c['resources']);
        $this->assertSame([], $c['prompts']);
    }

    public function test_unwrap_failure_turns_inner_failure_into_error_with_detail(): void
    {
        $r = unwrap_failure(
            ['success' => true, 'data' => ['success' => false, 'error' => 'Bad path', 'hint' => 'use relative']],
            [],
            'mcp-adapter-execute-ability',
        );
        $this->assertFalse($r['success']);
        $this->assertStringContainsString("Bad path\n\nStructured detail (JSON):\n{\"hint\":\"use relative\"}", $r['error']);
    }

    public function test_unwrap_failure_without_detail_keeps_message(): void
    {
        $r = unwrap_failure(['success' => true, 'data' => ['success' => false, 'error' => 'Nope']], [], 'mcp-adapter-execute-ability');
        $this->assertSame(['success' => false, 'error' => 'Nope'], $r);
    }

    public function test_unwrap_failure_leaves_other_tools_alone(): void
    {
        $in = ['success' => true, 'data' => ['success' => false, 'error' => 'x']];
        $this->assertSame($in, unwrap_failure($in, [], 'some-other-tool'));
    }

    public function test_unwrap_failure_leaves_successes_alone(): void
    {
        $in = ['success' => true, 'data' => ['path' => 'a']];
        $this->assertSame($in, unwrap_failure($in, [], 'mcp-adapter-execute-ability'));
    }

    public function test_empty_properties_become_objects_recursively(): void
    {
        $s = normalize_empty_properties(['type' => 'object', 'properties' => ['a' => ['type' => 'object', 'properties' => []]]]);
        $this->assertSame('{"type":"object","properties":{"a":{"type":"object","properties":{}}}}', wp_json_encode($s));
    }

    private function mcp_request(string $route, string $method, ?string $header = null): WP_REST_Request
    {
        $r = new WP_REST_Request('POST', $route);
        $r->set_body((string) wp_json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => $method]));
        if ($header !== null) {
            $r->set_header('mcp-protocol-version', $header);
        }
        return $r;
    }

    public function test_missing_protocol_header_is_filled_in_after_initialize(): void
    {
        $r = $this->mcp_request('/mcp/atlas', 'tools/list');
        default_protocol_version_header(null, rest_get_server(), $r);
        $this->assertSame('2025-11-25', $r->get_header('mcp-protocol-version'));
    }

    public function test_protocol_header_is_left_alone_when_present_on_initialize_or_other_routes(): void
    {
        $sent = $this->mcp_request('/mcp/atlas', 'tools/list', '2025-06-18');
        default_protocol_version_header(null, rest_get_server(), $sent);
        $this->assertSame('2025-06-18', $sent->get_header('mcp-protocol-version'));

        $init = $this->mcp_request('/mcp/atlas', 'initialize');
        default_protocol_version_header(null, rest_get_server(), $init);
        $this->assertNull($init->get_header('mcp-protocol-version'));

        $other = $this->mcp_request('/wp/v2/posts', 'tools/list');
        default_protocol_version_header(null, rest_get_server(), $other);
        $this->assertNull($other->get_header('mcp-protocol-version'));
    }

    public function test_endpoint_url_points_at_atlas_route(): void
    {
        $this->assertStringEndsWith('mcp/atlas', untrailingslashit(endpoint_url()));
    }
}
