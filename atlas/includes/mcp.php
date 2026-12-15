<?php

/**
 * MCP server wiring on top of WordPress's official mcp-adapter.
 *
 * Atlas renames the adapter's default server to "atlas" (endpoint /wp-json/mcp/atlas),
 * restricts it to administrators, and smooths two rough edges for MCP clients:
 * nested failures are surfaced as errors, and empty schema properties are sent as {}.
 * See docs/superpowers/notes/adapter-api.md for the adapter facts this relies on.
 */

declare(strict_types=1);

namespace Atlas\Mcp;

if (!defined('ABSPATH')) {
    exit();
}

const CAPABILITY_FILTERS = [
    'mcp_adapter_default_transport_permission_user_capability',
    'mcp_adapter_discover_abilities_capability',
    'mcp_adapter_get_ability_info_capability',
    'mcp_adapter_execute_ability_capability',
];

/**
 * Load the bundled adapter and register Atlas's filters. Called only while Atlas is switched on,
 * so a switched-off site has no MCP endpoint at all.
 */
function boot(): void
{
    $autoload = ATLAS_DIR . 'vendor/autoload_packages.php';
    if (!file_exists($autoload)) {
        add_action('admin_notices', __NAMESPACE__ . '\render_missing_vendor_notice');
        return;
    }
    require_once $autoload;
    if (!class_exists(\WP\MCP\Plugin::class)) {
        add_action('admin_notices', __NAMESPACE__ . '\render_missing_vendor_notice');
        return;
    }

    add_filter('mcp_adapter_default_server_config', __NAMESPACE__ . '\server_config');
    foreach (CAPABILITY_FILTERS as $filter) {
        add_filter($filter, static fn(): string => 'manage_options');
    }

    // Coding agents often leave sessions open; keep enough so active ones are not evicted.
    add_filter('mcp_adapter_session_max_per_user', static fn(): int => 128);
    add_filter('mcp_adapter_session_inactivity_timeout', static fn(): int => 4 * HOUR_IN_SECONDS);

    // Tell every connecting agent how to work here (base rules plus the team's instructions).
    add_filter('mcp_adapter_initialize_response', 'Atlas\Instructions\add_to_initialize', 10, 3);

    add_filter('mcp_adapter_tool_call_result', __NAMESPACE__ . '\unwrap_failure', 10, 3);
    add_filter('rest_pre_echo_response', __NAMESPACE__ . '\fix_tools_list_response');
    add_filter('rest_pre_dispatch', __NAMESPACE__ . '\default_protocol_version_header', 10, 3);

    // Same boot call as the adapter's own plugin file; it defines WP_MCP_VERSION.
    \WP\MCP\Plugin::instance();
}

/**
 * While Atlas is off the adapter is not loaded. This stand-in route at the same address tells a
 * connected agent why its calls stopped, instead of a bare "no route" 404.
 */
function register_disabled_route(): void
{
    if (\Atlas\Settings\is_enabled()) {
        return;
    }
    register_rest_route('mcp', '/atlas', [
        'methods' => \WP_REST_Server::ALLMETHODS,
        'callback' => __NAMESPACE__ . '\disabled_response',
        'permission_callback' => '__return_true',
        'show_in_index' => false,
    ]);
}

function disabled_response(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
{
    if (!is_user_logged_in()) {
        return new \WP_Error('rest_not_logged_in', __('You are not currently logged in.', 'atlas'), ['status' => 401]);
    }
    $gate = \Atlas\Gate\check();
    $error = is_wp_error($gate)
        ? $gate
        : new \WP_Error('atlas_disabled', __('Atlas is switched off on this site. An administrator can switch it on under Atlas > Connect.', 'atlas'));

    $body = json_decode((string) $request->get_body(), true);
    return new \WP_REST_Response([
        'jsonrpc' => '2.0',
        'id' => is_array($body) && array_key_exists('id', $body) ? $body['id'] : null,
        'error' => ['code' => -32000, 'message' => $error->get_error_code() . ': ' . $error->get_error_message()],
    ], 403);
}

function render_missing_vendor_notice(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="notice notice-error"><p>'
        . esc_html__('Atlas is missing its bundled libraries, so AI agents cannot connect. Reinstall Atlas from the release ZIP.', 'atlas')
        . '</p></div>';
}

/** The revision the adapter negotiates with every current client. */
const DEFAULT_PROTOCOL_VERSION = '2025-11-25';

/**
 * The adapter rejects any request after `initialize` that has no MCP-Protocol-Version header
 * (400 "header is required for a 2025-11-25 session"). Some clients, and some proxies in front of
 * the site, drop that header. Fill it in when it is missing so those clients still connect.
 * A header that is present is never changed, so a wrong version is still reported by the adapter.
 *
 * @param mixed $result Pre-dispatch result; returned unchanged.
 * @return mixed
 */
function default_protocol_version_header(mixed $result, \WP_REST_Server $server, \WP_REST_Request $request): mixed
{
    if ($request->get_method() !== 'POST' || untrailingslashit($request->get_route()) !== '/mcp/atlas') {
        return $result;
    }
    $header = $request->get_header('mcp-protocol-version');
    if (is_string($header) && $header !== '') {
        return $result;
    }
    $body = json_decode((string) $request->get_body(), true);
    if (!is_array($body) || ($body['method'] ?? null) === 'initialize') {
        return $result;
    }
    $request->set_header('mcp-protocol-version', DEFAULT_PROTOCOL_VERSION);
    return $result;
}

function endpoint_url(): string
{
    return rest_url('mcp/atlas');
}

/**
 * @param array<string, mixed> $config The adapter's default server configuration.
 * @return array<string, mixed>
 */
function server_config(array $config): array
{
    $config['server_id'] = 'atlas';
    $config['server_route_namespace'] = 'mcp';
    $config['server_route'] = 'atlas';
    $config['server_name'] = 'Atlas';
    $config['server_version'] = ATLAS_VERSION;
    $config['server_description'] = 'Atlas: senior WordPress manager for this site. Call the atlas/agent-context ability first in every session.';
    // Atlas serves tools only. By default the adapter also auto-registers every other plugin's public
    // resource and prompt abilities, so one plugin's malformed ability could break the whole server.
    // The Abilities Hub decides which other plugins' abilities agents get, as tools.
    $config['resources'] = [];
    $config['prompts'] = [];
    // Log the exception behind a generic "Handler error occurred" to the PHP error log.
    $config['observability_handler'] = \WP\MCP\Infrastructure\Observability\ErrorLogMcpObservabilityHandler::class;
    return $config;
}

/**
 * When an ability returns { success: false, error } inside a successful execute-ability wrapper,
 * return the inner failure so the adapter reports it as an MCP error. Extra fields the ability
 * returned are kept as JSON after the message, because the adapter keeps only the message text.
 *
 * @param array<string, mixed> $args
 */
function unwrap_failure(mixed $result, array $args, string $tool_name): mixed
{
    if ($tool_name !== 'mcp-adapter-execute-ability') {
        return $result;
    }
    if (!is_array($result) || ($result['success'] ?? null) !== true) {
        return $result;
    }
    $data = $result['data'] ?? null;
    if (!is_array($data) || ($data['success'] ?? null) !== false) {
        return $result;
    }
    $error = $data['error'] ?? null;
    if (!is_string($error) || trim($error) === '') {
        return $result;
    }

    $detail = $data;
    unset($detail['success'], $detail['error']);
    if ($detail !== []) {
        $encoded = wp_json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded)) {
            $data['error'] = $error . "\n\nStructured detail (JSON):\n" . $encoded;
        }
    }
    return $data;
}

/**
 * PHP encodes an empty array as [], but JSON Schema "properties" must be an object.
 *
 * @param array<string, mixed> $schema
 * @return array<string, mixed>
 */
function normalize_empty_properties(array $schema): array
{
    foreach ($schema as $key => $value) {
        if ($key === 'properties' && $value === []) {
            $schema[$key] = new \stdClass();
        } elseif (is_array($value)) {
            $schema[$key] = normalize_empty_properties($value);
        }
    }
    return $schema;
}

/**
 * Apply normalize_empty_properties() to every tool schema in a tools/list response.
 */
function fix_tools_list_response(mixed $response): mixed
{
    if (!is_array($response) || !isset($response['result'])) {
        return $response;
    }
    $result = $response['result'];
    $tools = is_array($result) ? ($result['tools'] ?? null) : (is_object($result) ? ($result->tools ?? null) : null);
    if (!is_array($tools)) {
        return $response;
    }

    foreach ($tools as $i => $tool) {
        if (!is_array($tool)) {
            continue;
        }
        foreach (['inputSchema', 'outputSchema'] as $key) {
            if (isset($tool[$key]) && is_array($tool[$key])) {
                $tools[$i][$key] = normalize_empty_properties($tool[$key]);
            }
        }
    }

    if (is_array($result)) {
        $response['result']['tools'] = $tools;
    } else {
        $result->tools = $tools;
    }
    return $response;
}
