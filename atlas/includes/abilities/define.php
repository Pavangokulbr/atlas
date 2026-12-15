<?php

/**
 * define(): the one way Atlas registers an ability.
 *
 * It gives every ability the same permission gate, audit logging and MCP exposure,
 * so no ability can forget them. Errors carry their code in the message, because
 * the MCP adapter forwards only the message text to the agent.
 */

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * @param string               $name Ability name, "atlas/<kebab-name>".
 * @param array<string, mixed> $args label, description, category, input_schema, output_schema (optional),
 *                                   execute (callable array → array|WP_Error), readonly, destructive, idempotent, hint.
 */
function define(string $name, array $args): void
{
    $execute = $args['execute'];
    $runner = static function (mixed $input = null) use ($execute): mixed {
        $result = $execute(is_array($input) ? $input : []);
        return is_wp_error($result) ? with_code_in_message($result) : $result;
    };

    $registration = [
        'label' => $args['label'],
        'description' => $args['description'],
        'category' => $args['category'],
        'input_schema' => $args['input_schema'],
        'execute_callback' => \Atlas\Audit\wrap($name, $runner),
        'permission_callback' => 'Atlas\Gate\permission_callback',
        'meta' => [
            'show_in_rest' => false,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => [
                'readonly' => (bool) ($args['readonly'] ?? false),
                'destructive' => (bool) ($args['destructive'] ?? false),
                'idempotent' => (bool) ($args['idempotent'] ?? false),
                'instructions' => (string) ($args['hint'] ?? ''),
            ],
        ],
    ];
    if (isset($args['output_schema'])) {
        $registration['output_schema'] = $args['output_schema'];
    }

    wp_register_ability($name, $registration);
}

/**
 * Prefix the message with the error code ("atlas_path_outside_root: ...") unless it is already there.
 */
function with_code_in_message(\WP_Error $error): \WP_Error
{
    $code = (string) $error->get_error_code();
    $message = $error->get_error_message();
    if ($code === '' || str_starts_with($message, $code . ': ')) {
        return $error;
    }
    return new \WP_Error($code, $code . ': ' . $message, $error->get_error_data());
}

/**
 * Refuse paths inside Atlas's own backup folder; backups change only through restore-backup.
 *
 * @return true|\WP_Error
 */
function refuse_protected(string $abs): bool|\WP_Error
{
    if (str_starts_with(wp_normalize_path($abs) . '/', \Atlas\Backups\root())) {
        return new \WP_Error(
            'atlas_path_protected',
            __('Atlas backups cannot be changed directly. Use atlas/restore-backup.', 'atlas'),
            ['status' => 403],
        );
    }
    return true;
}

/**
 * Syntax-check PHP content when the target is a .php file.
 *
 * @return true|\WP_Error
 */
function lint_if_php(string $abs, string $content): bool|\WP_Error
{
    if (!str_ends_with(strtolower($abs), '.php')) {
        return true;
    }
    return \Atlas\Lint\check_php($content);
}
