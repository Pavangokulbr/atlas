<?php

/**
 * Instructions every connected agent receives: Atlas's fixed base rules plus the team's own text.
 * They are sent on MCP initialize and returned by atlas/agent-context.
 */

declare(strict_types=1);

namespace Atlas\Instructions;

if (!defined('ABSPATH')) {
    exit();
}

const OPTION = 'atlas_instructions';

const BASE = <<<'TXT'
You are working on a live WordPress site through Atlas. Work like a careful senior developer:
- Back up before risky changes. Atlas backs up every file it writes, edits or deletes; atlas/restore-backup brings a file back. Data changes made with atlas/execute-php are not backed up automatically: export what you change first.
- Copy post_content before editing an existing page.
- Put new PHP features in wp-content/atlas-sandbox/<name>.php, not in themes or other plugins. Hook the code into plugins_loaded or init; nothing runs at file top level.
- After writing or enabling a sandbox file, call atlas/agent-context again and check sandbox.safe_mode. If it is true, fix or disable the file named in sandbox.crash.
- Load the skills that match your task (atlas/skill-list, atlas/skill-get) before you start, and follow the site's design system (atlas/get-design).
- Purge caches with atlas/purge-cache after visual changes, then verify on the live page.
- Never print, store or send passwords, keys or tokens.
TXT;

function get_team(): string
{
    return (string) get_option(OPTION, '');
}

function set_team(string $text): void
{
    update_option(OPTION, sanitize_textarea_field($text), false);
}

function for_agent(): string
{
    $team = get_team();
    return $team === '' ? BASE : BASE . "\n\nTeam instructions:\n" . $team;
}

/**
 * Filter callback for mcp_adapter_initialize_response: add the instructions to the result.
 */
function add_to_initialize(mixed $result, mixed $server = null, mixed $schema = null): mixed
{
    $text = for_agent() . "\n\nCall atlas/agent-context first.";
    if (is_array($result)) {
        $result['instructions'] = $text;
        return $result;
    }
    if ($result instanceof \stdClass) {
        $result->instructions = $text;
        return $result;
    }
    // The adapter's result is an immutable Record. Setting a property on it creates a dynamic property,
    // which PHP 8.2+ reports as a deprecation, and a site that turns notices into exceptions then fails
    // initialize with a 500. Rebuild the record through the schema instead, as the adapter documents.
    if ($result instanceof \JsonSerializable && is_object($schema) && method_exists($schema, 'fromArray')) {
        try {
            $data = json_decode((string) wp_json_encode($result), true);
            if (is_array($data)) {
                $data['instructions'] = $text;
                return $schema->fromArray($result::class, $data);
            }
        } catch (\Throwable $e) {
            // Never let the instructions break the connection: send the result as it is.
        }
    }
    return $result;
}
