<?php

/**
 * PHP syntax check run before Atlas writes or executes PHP.
 *
 * It catches parse errors only. Errors that appear when the code runs, such as
 * redeclaring a function, are handled by the sandbox loader's safe mode.
 */

declare(strict_types=1);

namespace Atlas\Lint;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * @return true|\WP_Error
 */
function check_php(string $code): bool|\WP_Error
{
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (\ParseError $e) {
        return new \WP_Error(
            'atlas_php_parse_error',
            sprintf(__('PHP syntax error on line %1$d: %2$s', 'atlas'), $e->getLine(), $e->getMessage()),
            ['status' => 400, 'line' => $e->getLine()],
        );
    }
    return true;
}
