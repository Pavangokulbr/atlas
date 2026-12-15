<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/execute-php', [
    'label' => __('Run PHP', 'atlas'),
    'description' => __('Run PHP code inside WordPress with every plugin and the theme loaded, and return what it printed, its return value and any error. The code is syntax-checked first; code that does not parse is not run. The full code is kept in the Atlas activity log.', 'atlas'),
    'category' => 'atlas-code',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'code' => ['type' => 'string', 'minLength' => 1, 'description' => 'PHP code. A leading <?php tag is optional. Use return to send a value back.'],
        ],
        'required' => ['code'],
        'additionalProperties' => false,
    ],
    'destructive' => true,
    'hint' => 'Back up before changing data; use return for results instead of printing large output.',
    'execute' => static function (array $input): array|\WP_Error {
        $code = preg_replace('/^\s*<\?php\b/', '', (string) $input['code'], 1) ?? '';

        $lint = \Atlas\Lint\check_php('<?php ' . $code);
        if (is_wp_error($lint)) {
            return $lint;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(ATLAS_MAX_EXECUTION_TIME);
        }

        $level = ob_get_level();
        ob_start();
        $return = null;
        $error = null;
        try {
            $return = (static function (string $atlas_code): mixed {
                return eval($atlas_code);
            })($code);
        } catch (\Throwable $e) {
            $error = ['type' => get_class($e), 'message' => $e->getMessage(), 'line' => $e->getLine()];
        }
        $output = '';
        while (ob_get_level() > $level) {
            $output = (string) ob_get_clean() . $output;
        }

        return ['output' => $output, 'return' => json_safe($return), 'error' => $error];
    },
]);

/**
 * Scalars and arrays pass through (objects inside arrays become arrays); objects become var_export text.
 */
function json_safe(mixed $value): mixed
{
    if ($value === null || is_scalar($value)) {
        return $value;
    }
    if (is_array($value)) {
        $json = wp_json_encode($value);
        return $json === false ? var_export($value, true) : json_decode($json, true);
    }
    return var_export($value, true);
}
