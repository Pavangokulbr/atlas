<?php

/**
 * Connect screen: per-editor, per-scope MCP config snippets.
 *
 * Atlas never knows the Application Password. Snippets carry the literal token SECRET_TOKEN where
 * the "Authorization: Basic ..." value goes; the browser swaps it in memory when the user types
 * their credentials. Scopes that end up in Git never contain the token: they read the header from
 * an environment variable (or, for VS Code, prompt for it).
 *
 * Formats checked against:
 *  - Claude Code: https://code.claude.com/docs/en/mcp (scopes, `claude mcp add`, `.mcp.json`, `${VAR}`)
 *  - Cursor: https://cursor.com/docs/context/mcp (`.cursor/mcp.json`, `mcpServers`, `${env:NAME}`)
 *  - VS Code: https://code.visualstudio.com/docs/agents/reference/mcp-configuration (`servers`, `inputs`, `${input:id}`)
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

/** Marks where the Authorization value goes. The browser replaces it; the server never does. */
const SECRET_TOKEN = '<BASE64>';

/** Environment variable that holds the full header value ("Basic ...") for Git-committed configs. */
const AUTH_ENV_VAR = 'ATLAS_MCP_AUTH';

/** Input id VS Code prompts for. */
const VSCODE_INPUT_ID = 'atlas-auth';

/**
 * @param array<string, mixed> $data
 */
function connect_json(array $data): string
{
    return (string) wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}

/**
 * Two snippets that put the header value into an environment variable, for scopes that are committed.
 * These run in the user's shell, never in a repository, so they may carry the secret token.
 *
 * @return list<array{label: string, lang: string, text: string, role: string, secret: bool}>
 */
function connect_env_snippets(): array
{
    return [
        [
            'label' => __('Set it once (macOS / Linux, add to your shell profile)', 'atlas'),
            'lang' => 'bash',
            'text' => sprintf("export %s='Basic %s'", AUTH_ENV_VAR, SECRET_TOKEN),
            'role' => 'env',
            'secret' => true,
        ],
        [
            'label' => __('Set it once (Windows PowerShell)', 'atlas'),
            'lang' => 'powershell',
            'text' => sprintf("[Environment]::SetEnvironmentVariable('%s', 'Basic %s', 'User')", AUTH_ENV_VAR, SECRET_TOKEN),
            'role' => 'env',
            'secret' => true,
        ],
    ];
}

/**
 * Everything the Connect screen shows, keyed editor => scope.
 *
 * Each snippet has a role: "config" (what goes into the client or its file) or "env" (a shell step).
 * Scopes with committed = true never carry SECRET_TOKEN in a "config" snippet.
 *
 * @return array<string, array{label: string, scopes: array<string, array{label: string, summary: string, path: string, committed: bool, warning: string, snippets: list<array{label: string, lang: string, text: string, role: string, secret: bool}>}>}>
 */
function connect_matrix(string $endpoint): array
{
    $basic = 'Basic ' . SECRET_TOKEN;
    $env_ref = '${' . AUTH_ENV_VAR . '}';
    $committed_warning = sprintf(
        /* translators: %s: environment variable name */
        __('This file is committed to Git, so it holds no password. It reads the header from the %s environment variable instead. Do not paste the real value into the file.', 'atlas'),
        AUTH_ENV_VAR,
    );

    $claude_cmd = static fn (string $scope): string => sprintf(
        "claude mcp add --transport http --scope %s atlas '%s' --header \"Authorization: %s\"",
        $scope,
        $endpoint,
        $basic,
    );

    return [
        'claude-code' => [
            'label' => 'Claude Code',
            'scopes' => [
                'local' => [
                    'label' => __('Local', 'atlas'),
                    'summary' => __('Just you, just this project. Private and never committed. This is Claude Code\'s default.', 'atlas'),
                    'path' => '~/.claude.json',
                    'committed' => false,
                    'warning' => '',
                    'snippets' => [
                        ['label' => __('Run in your project folder', 'atlas'), 'lang' => 'bash', 'text' => $claude_cmd('local'), 'role' => 'config', 'secret' => true],
                    ],
                ],
                'project' => [
                    'label' => __('Project', 'atlas'),
                    'summary' => __('Everyone who opens this project gets Atlas. Shared through Git in a file at the project root.', 'atlas'),
                    'path' => '.mcp.json',
                    'committed' => true,
                    'warning' => $committed_warning,
                    'snippets' => [
                        [
                            'label' => __('Run in your project folder', 'atlas'),
                            'lang' => 'bash',
                            // Single quotes keep the shell from expanding the variable, so no secret is written.
                            'text' => sprintf("claude mcp add --transport http --scope project atlas '%s' --header 'Authorization: %s'", $endpoint, $env_ref),
                            'role' => 'config',
                            'secret' => false,
                        ],
                        [
                            'label' => __('Or write .mcp.json yourself', 'atlas'),
                            'lang' => 'json',
                            'text' => connect_json(['mcpServers' => ['atlas' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => $env_ref]]]]),
                            'role' => 'config',
                            'secret' => false,
                        ],
                        ...connect_env_snippets(),
                    ],
                ],
                'user' => [
                    'label' => __('User', 'atlas'),
                    'summary' => __('Just you, in every project on this computer. Private and never committed.', 'atlas'),
                    'path' => '~/.claude.json',
                    'committed' => false,
                    'warning' => '',
                    'snippets' => [
                        ['label' => __('Run anywhere', 'atlas'), 'lang' => 'bash', 'text' => $claude_cmd('user'), 'role' => 'config', 'secret' => true],
                    ],
                ],
            ],
        ],
        'cursor' => [
            'label' => 'Cursor',
            'scopes' => [
                'project' => [
                    'label' => __('Project', 'atlas'),
                    'summary' => __('Everyone who opens this project in Cursor gets Atlas. Usually committed to Git.', 'atlas'),
                    'path' => '.cursor/mcp.json',
                    'committed' => true,
                    'warning' => $committed_warning,
                    'snippets' => [
                        [
                            'label' => __('Add to .cursor/mcp.json', 'atlas'),
                            'lang' => 'json',
                            'text' => connect_json(['mcpServers' => ['atlas' => ['url' => $endpoint, 'headers' => ['Authorization' => '${env:' . AUTH_ENV_VAR . '}']]]]),
                            'role' => 'config',
                            'secret' => false,
                        ],
                        ...connect_env_snippets(),
                    ],
                ],
                'global' => [
                    'label' => __('Global', 'atlas'),
                    'summary' => __('Just you, in every Cursor project on this computer. Private and never committed.', 'atlas'),
                    'path' => '~/.cursor/mcp.json',
                    'committed' => false,
                    'warning' => '',
                    'snippets' => [
                        [
                            'label' => __('Add to ~/.cursor/mcp.json', 'atlas'),
                            'lang' => 'json',
                            'text' => connect_json(['mcpServers' => ['atlas' => ['url' => $endpoint, 'headers' => ['Authorization' => $basic]]]]),
                            'role' => 'config',
                            'secret' => true,
                        ],
                    ],
                ],
            ],
        ],
        'vscode' => [
            'label' => 'GitHub Copilot (VS Code)',
            'scopes' => [
                'workspace' => [
                    'label' => __('Workspace', 'atlas'),
                    'summary' => __('Everyone who opens this folder in VS Code gets Atlas. Usually committed to Git.', 'atlas'),
                    'path' => '.vscode/mcp.json',
                    'committed' => true,
                    'warning' => __('This file is committed to Git, so it holds no password. VS Code asks for the Authorization value the first time the server starts and keeps it in its own secret storage.', 'atlas'),
                    'snippets' => [
                        [
                            'label' => __('Add to .vscode/mcp.json', 'atlas'),
                            'lang' => 'json',
                            'text' => connect_json([
                                'inputs' => [['type' => 'promptString', 'id' => VSCODE_INPUT_ID, 'description' => 'Atlas Authorization header value', 'password' => true]],
                                'servers' => ['atlas' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => '${input:' . VSCODE_INPUT_ID . '}']]],
                            ]),
                            'role' => 'config',
                            'secret' => false,
                        ],
                        [
                            'label' => __('Value to paste when VS Code asks', 'atlas'),
                            'lang' => 'text',
                            'text' => $basic,
                            'role' => 'env',
                            'secret' => true,
                        ],
                    ],
                ],
                'user' => [
                    'label' => __('User', 'atlas'),
                    'summary' => __('Just you, in every VS Code window on this computer. Private and never committed.', 'atlas'),
                    'path' => __('Your user mcp.json. Run "MCP: Open User Configuration" in the Command Palette.', 'atlas'),
                    'committed' => false,
                    'warning' => '',
                    'snippets' => [
                        [
                            'label' => __('Add to your user mcp.json', 'atlas'),
                            'lang' => 'json',
                            'text' => connect_json(['servers' => ['atlas' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => $basic]]]]),
                            'role' => 'config',
                            'secret' => true,
                        ],
                    ],
                ],
            ],
        ],
    ];
}
