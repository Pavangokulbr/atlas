<?php

/**
 * One validator for block markup (Gutenberg and Divi 5), used before any write.
 *
 * parse_blocks() silently turns a comment with broken JSON into plain text, so the
 * JSON and balance checks run over the raw comments; the hierarchy and stray-text
 * checks run over the parsed tree.
 */

declare(strict_types=1);

namespace Atlas\Blocks;

if (!defined('ABSPATH')) {
    exit();
}

const COMMENT_PATTERN = '#<!--\s+(/)?wp:([a-z][a-z0-9_-]*/)?([a-z][a-z0-9_-]*)(?:\s+(\{.*?\}))?\s+(/)?-->#s';
const PLACEHOLDER = 'divi/placeholder';
const MAX_ERROR_PROBLEMS = 10;

/**
 * @return array{valid: bool, problems: list<string>, blocks: int, builder: string}
 */
function validate(string $markup): array
{
    $problems = [];
    $blocks = 0;
    $names = [];
    $stack = [];

    $found = preg_match_all(COMMENT_PATTERN, $markup, $matches, PREG_SET_ORDER);
    if ($found === false) {
        // A PCRE error (backtrack or JIT limit) must not read as "no blocks, so valid".
        $problems[] = 'markup too large or complex to validate';
        $matches = [];
    }
    if ($found) {
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $name = ($m[2] !== '' ? $m[2] : 'core/') . $m[3];
            $self_closing = ($m[5] ?? '') === '/';

            if ($closing) {
                $open = array_pop($stack);
                if ($open !== $name) {
                    $problems[] = $open === null
                        ? "closing comment for $name has no opening comment"
                        : "closing comment for $name does not match open $open";
                    if ($open !== null) {
                        $stack[] = $open;
                    }
                }
                continue;
            }

            $blocks++;
            $names[$name] = true;
            $json = $m[4] ?? '';
            if ($json !== '') {
                json_decode($json, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $problems[] = "bad JSON in $name";
                }
            }
            if (!$self_closing) {
                $stack[] = $name;
            }
        }
    }
    foreach ($stack as $open) {
        $problems[] = "block $open is never closed";
    }

    $registry = \WP_Block_Type_Registry::get_instance();
    $divi_registered = false;
    foreach (array_keys($registry->get_all_registered()) as $registered) {
        if (str_starts_with((string) $registered, 'divi/')) {
            $divi_registered = true;
            break;
        }
    }
    foreach (array_keys($names) as $name) {
        if ($name === PLACEHOLDER || $registry->is_registered($name) || is_core_block_on_disk($name)) {
            continue;
        }
        // Without Divi installed no divi/* type exists to check against.
        if (str_starts_with($name, 'divi/') && !$divi_registered) {
            continue;
        }
        $problems[] = "$name is not a registered block type";
    }

    if ($blocks > 0) {
        $tree = parse_blocks($markup);
        check_stray_text($tree, $problems);
        check_hierarchy($tree, null, $problems);
        if (has_divi($names)) {
            $top = array_values(array_filter($tree, static fn(array $b): bool => $b['blockName'] !== null));
            if (count($top) !== 1 || $top[0]['blockName'] !== PLACEHOLDER) {
                $problems[] = 'Divi blocks must be wrapped in exactly one top-level ' . PLACEHOLDER;
            }
        }
    }

    $problems = array_values(array_unique($problems));
    return [
        'valid' => $problems === [],
        'problems' => $problems,
        'blocks' => $blocks,
        'builder' => builder_of($markup),
    ];
}

/**
 * True when a core/* block ships with this WordPress install, whether or not it is registered.
 *
 * Divi 5 unregisters many core blocks (heading, image, cover, query...) on the server only.
 * The block editor still loads and saves them, and unregistered blocks render their saved HTML,
 * so markup using them is valid even though WP_Block_Type_Registry has no entry.
 */
function is_core_block_on_disk(string $name): bool
{
    if (preg_match('#^core/([a-z][a-z0-9_-]*)$#', $name, $m) !== 1) {
        return false;
    }
    return is_readable(ABSPATH . WPINC . '/blocks/' . $m[1] . '/block.json');
}

/**
 * @param array<string, true> $names
 */
function has_divi(array $names): bool
{
    foreach (array_keys($names) as $name) {
        if (str_starts_with($name, 'divi/')) {
            return true;
        }
    }
    return false;
}

function builder_of(string $markup): string
{
    if (preg_match('#<!--\s+wp:divi/#', $markup) === 1) {
        return 'divi5';
    }
    if (preg_match('#<!--\s+wp:#', $markup) === 1) {
        return 'gutenberg';
    }
    return 'classic';
}

/**
 * Run a save with the kses content filters off, then put them back only if they were on.
 */
function without_kses(callable $save): mixed
{
    $had = has_filter('content_save_pre', 'wp_filter_post_kses') !== false;
    kses_remove_filters();
    try {
        return $save();
    } finally {
        if ($had) {
            kses_init_filters();
        }
    }
}

function as_error(array $report): \WP_Error
{
    $problems = array_values($report['problems'] ?? []);
    $shown = array_slice($problems, 0, MAX_ERROR_PROBLEMS);
    $more = count($problems) - count($shown);
    $message = 'Block markup is not valid: ' . implode('; ', $shown) . ($more > 0 ? "; and $more more" : '') . '.';
    return new \WP_Error('atlas_invalid_markup', $message, ['status' => 400, 'problems' => $problems]);
}

/**
 * @param list<array<string, mixed>> $tree
 * @param list<string>               $problems
 */
function check_stray_text(array $tree, array &$problems): void
{
    foreach ($tree as $block) {
        if ($block['blockName'] === null) {
            if (trim((string) $block['innerHTML']) !== '') {
                $problems[] = 'text between blocks: "' . mb_substr(trim(wp_strip_all_tags((string) $block['innerHTML'])), 0, 40) . '"';
            }
            continue;
        }
        check_stray_text($block['innerBlocks'], $problems);
    }
}

/**
 * Divi 5 structure: placeholder > section > row > column > module (inner rows nest in columns).
 *
 * @param list<array<string, mixed>> $tree
 * @param list<string>               $problems
 */
function check_hierarchy(array $tree, ?string $parent, array &$problems): void
{
    foreach ($tree as $block) {
        $name = $block['blockName'];
        if ($name === null) {
            continue;
        }
        if (str_starts_with($name, 'divi/')) {
            $allowed = allowed_parents($name);
            if ($allowed !== null && !in_array($parent, $allowed, true)) {
                $where = $parent ?? 'the top level';
                $problems[] = "$name cannot be inside $where (expected " . implode(' or ', array_map(static fn(?string $p): string => $p ?? 'top level', $allowed)) . ')';
            }
        }
        check_hierarchy($block['innerBlocks'], $name, $problems);
    }
}

/**
 * @return list<string|null>|null Allowed parent block names (null = top level), or null when unrestricted.
 */
function allowed_parents(string $name): ?array
{
    return match ($name) {
        PLACEHOLDER => [null],
        'divi/section' => [PLACEHOLDER],
        'divi/row' => ['divi/section'],
        'divi/row-inner' => ['divi/column', 'divi/column-inner'],
        'divi/column' => ['divi/row', 'divi/row-inner'],
        'divi/column-inner' => ['divi/row-inner'],
        default => str_starts_with($name, 'divi/fullwidth-')
            ? ['divi/section', 'divi/column', 'divi/column-inner', 'divi/group']
            : ['divi/column', 'divi/column-inner', 'divi/group'],
    };
}
