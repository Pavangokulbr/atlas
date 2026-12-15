<?php

/**
 * Per-site design system: colours, fonts and scales the team chose, kept as one record.
 *
 * Saving the record also writes its colours as Divi global colours (gcid-<slug>), touching only
 * the ids the record defines. The checkers compare Divi markup and CSS with the record so agents
 * use the tokens instead of literal values.
 */

declare(strict_types=1);

namespace Atlas\Design;

if (!defined('ABSPATH')) {
    exit();
}

const OPTION = 'atlas_design';
const SLUG_PATTERN = '/^[a-z0-9-]{2,40}$/';
const COLOR_PATTERN = '/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgb|hsl)a?\([0-9.,%\s\/-]+\))$/i';
const COLOR_SCAN = '/#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b|(?:rgb|hsl)a?\([^)]*\)/i';
const GENERIC_FAMILIES = ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'inherit', 'initial', 'unset', 'ui-sans-serif', 'ui-serif', 'ui-monospace'];
const DIVI_DEFAULT_COLORS = ['gcid-primary-color', 'gcid-secondary-color', 'gcid-heading-color', 'gcid-body-color'];
const GLOBAL_DATA = 'ET\Builder\Packages\GlobalData\GlobalData';

/**
 * @return array{name: string, colors: array<string, string>, fonts: array<string, string>, font_sizes: list<string>, radii: list<string>, spacing: list<string>, rules: string}
 */
function empty_record(): array
{
    return ['name' => '', 'colors' => [], 'fonts' => [], 'font_sizes' => [], 'radii' => [], 'spacing' => [], 'rules' => ''];
}

/**
 * @return array<string, mixed>
 */
function get(): array
{
    $stored = json_decode((string) get_option(OPTION, ''), true);
    return array_merge(empty_record(), is_array($stored) ? array_intersect_key($stored, empty_record()) : []);
}

function divi_present(): bool
{
    return (bool) apply_filters('atlas_divi_present', class_exists(GLOBAL_DATA));
}

function invalid(string $message): \WP_Error
{
    return new \WP_Error('atlas_design_invalid', $message, ['status' => 400]);
}

/**
 * @param array<string, mixed> $r
 * @return true|\WP_Error
 */
function validate_record(array $r): bool|\WP_Error
{
    $unknown = array_diff(array_keys($r), array_keys(empty_record()));
    if ($unknown !== []) {
        return invalid(sprintf('Unknown field "%s". Allowed: name, colors, fonts, font_sizes, radii, spacing, rules.', (string) reset($unknown)));
    }
    if (isset($r['name']) && (!is_string($r['name']) || strlen($r['name']) > 100)) {
        return invalid('name must be text of at most 100 characters.');
    }
    if (isset($r['rules']) && (!is_string($r['rules']) || strlen($r['rules']) > 5000)) {
        return invalid('rules must be text of at most 5000 characters.');
    }
    foreach (['colors', 'fonts'] as $map) {
        if (isset($r[$map]) && !is_array($r[$map])) {
            return invalid("$map must be an object of name: value pairs.");
        }
    }
    foreach ((array) ($r['colors'] ?? []) as $slug => $value) {
        if (preg_match(SLUG_PATTERN, (string) $slug) !== 1) {
            return invalid(sprintf('colors."%s": the slug must be 2-40 characters: lowercase letters, digits and dashes.', (string) $slug));
        }
        if (!is_string($value) || preg_match(COLOR_PATTERN, $value) !== 1) {
            return invalid(sprintf('colors.%s must be a hex, rgb() or hsl() colour.', (string) $slug));
        }
    }
    foreach ((array) ($r['fonts'] ?? []) as $role => $family) {
        if (preg_match(SLUG_PATTERN, (string) $role) !== 1) {
            return invalid(sprintf('fonts."%s": the role must be 2-40 characters: lowercase letters, digits and dashes.', (string) $role));
        }
        if (!is_string($family) || trim($family) === '' || strlen($family) > 100) {
            return invalid(sprintf('fonts.%s must be a font family name.', (string) $role));
        }
    }
    foreach (['font_sizes', 'radii', 'spacing'] as $list) {
        if (!isset($r[$list])) {
            continue;
        }
        if (!is_array($r[$list]) || !array_is_list($r[$list])) {
            return invalid("$list must be a list of sizes such as \"16px\".");
        }
        foreach ($r[$list] as $i => $size) {
            if (!is_string($size) || trim($size) === '' || strlen($size) > 40) {
                return invalid("$list.$i must be a size such as \"16px\".");
            }
        }
    }
    return true;
}

/**
 * @param array<string, mixed> $r
 * @return array{saved: true, divi_colors: list<string>}|\WP_Error
 */
function save(array $r): array|\WP_Error
{
    $valid = validate_record($r);
    if (is_wp_error($valid)) {
        return $valid;
    }
    $record = array_merge(empty_record(), array_intersect_key($r, empty_record()));
    $record['colors'] = array_map('strval', $record['colors']);
    update_option(OPTION, wp_json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), false);
    return ['saved' => true, 'divi_colors' => sync_divi_colors($record['colors'])];
}

/**
 * Write the record's colours as Divi global colours. Only gcid-<slug> ids the record defines are
 * written; every other global colour is passed through untouched.
 *
 * @param array<string, string> $colors
 * @return list<string> The Divi ids written.
 */
function sync_divi_colors(array $colors): array
{
    if ($colors === [] || !divi_present() || !class_exists(GLOBAL_DATA)) {
        return [];
    }
    $store = GLOBAL_DATA;
    $all = $store::get_global_colors();
    $now = gmdate('Y-m-d\TH:i:s.000\Z');
    $written = [];
    foreach ($colors as $slug => $value) {
        $id = 'gcid-' . $slug;
        $all[$id] = [
            'color' => $value,
            'label' => 'Atlas ' . $slug,
            'lastUpdated' => $now,
            'status' => 'active',
            'usedInPosts' => $all[$id]['usedInPosts'] ?? [],
        ];
        $written[] = $id;
    }
    $store::set_global_colors($all);
    return $written;
}

/**
 * @return array{name: string, colors: list<string>, fonts: array<string, string>, rules_excerpt: string}
 */
function summary(): array
{
    $r = get();
    return [
        'name' => $r['name'],
        'colors' => array_map('strval', array_keys($r['colors'])),
        'fonts' => $r['fonts'],
        'rules_excerpt' => mb_substr($r['rules'], 0, 400),
    ];
}

/**
 * @return list<string> Global colour ids a gcid-* reference may point to.
 */
function known_global_ids(): array
{
    $ids = DIVI_DEFAULT_COLORS;
    if (divi_present() && class_exists(GLOBAL_DATA)) {
        $store = GLOBAL_DATA;
        $ids = array_merge($ids, array_map('strval', array_keys($store::get_global_colors())));
    }
    foreach (array_keys(get()['colors']) as $slug) {
        $ids[] = 'gcid-' . $slug;
    }
    return array_values(array_unique($ids));
}

/**
 * Check Divi block markup against the design record.
 *
 * @return list<array{path: string, value: string, rule: string, suggestion: string}>
 */
function check_markup(string $markup): array
{
    $record = get();
    $known = known_global_ids();
    $findings = [];
    $found = preg_match_all(\Atlas\Blocks\COMMENT_PATTERN, $markup, $matches, PREG_SET_ORDER);
    if ($found === false) {
        // Fail closed: an unparsed page must not look like a clean one.
        return [[
            'path' => 'markup',
            'value' => '',
            'rule' => 'markup_unparseable',
            'suggestion' => 'The markup is too large or complex to check. Split it into smaller pieces.',
        ]];
    }
    if ($found === 0) {
        return [];
    }
    foreach ($matches as $m) {
        if ($m[1] === '/' || ($m[4] ?? '') === '') {
            continue;
        }
        $attrs = json_decode($m[4], true);
        if (!is_array($attrs)) {
            continue;
        }
        $block = ($m[2] !== '' ? $m[2] : 'core/') . $m[3];
        walk($attrs, [], $block, $record, $known, $findings);
    }
    return $findings;
}

/**
 * @param array<int|string, mixed> $node
 * @param list<string>             $path
 * @param array<string, mixed>     $record
 * @param list<string>             $known
 * @param list<array<string, string>> $findings
 */
function walk(array $node, array $path, string $block, array $record, array $known, array &$findings): void
{
    foreach ($node as $key => $value) {
        $here = [...$path, (string) $key];
        if (is_array($value)) {
            walk($value, $here, $block, $record, $known, $findings);
            continue;
        }
        if (!is_string($value)) {
            continue;
        }
        $where = $block . ': ' . implode('.', $here);
        $add = static function (string $shown, string $rule, string $suggestion) use (&$findings, $where): void {
            $findings[] = ['path' => $where, 'value' => $shown, 'rule' => $rule, 'suggestion' => $suggestion];
        };

        if (preg_match_all('/gcid-[a-z0-9-]+/', $value, $refs)) {
            foreach (array_unique($refs[0]) as $id) {
                if (!in_array($id, $known, true)) {
                    $add($id, 'unknown_global_color', 'Not a Divi global colour. ' . token_hint($record));
                }
            }
        }

        $skip_colour = in_array('stops', $here, true) || in_array('boxShadow', $here, true) || in_array('textShadow', $here, true);
        if ($key === 'color' && !$skip_colour && preg_match(COLOR_PATTERN, $value) === 1) {
            $add($value, 'literal_color', nearest_color($value, $record['colors']));
        } elseif ($key === 'family' && $record['fonts'] !== [] && !str_starts_with($value, '$variable') && !family_known($value, $record['fonts'])) {
            $add($value, 'unknown_font', 'Use one of: ' . implode(', ', array_unique($record['fonts'])));
        } elseif ($key === 'size' && in_array('font', $here, true) && $record['font_sizes'] !== [] && is_plain_px($value) && !in_array($value, $record['font_sizes'], true)) {
            $add($value, 'off_scale_font_size', nearest_size($value, $record['font_sizes']));
        } elseif (in_array('radius', $here, true) && in_array($key, ['radius', 'topLeft', 'topRight', 'bottomLeft', 'bottomRight'], true) && $record['radii'] !== [] && is_plain_px($value) && !in_array($value, $record['radii'], true)) {
            $add($value, 'off_scale_radius', nearest_size($value, $record['radii']));
        }
    }
}

/**
 * Check CSS text against the design record.
 *
 * @return list<array{line: int, value: string, rule: string, suggestion: string}>
 */
function check_css(string $css): array
{
    $record = get();
    $allowed = [];
    foreach ($record['colors'] as $value) {
        $allowed[normalize_color((string) $value)] = true;
    }
    $findings = [];
    foreach (preg_split('/\r?\n/', $css) ?: [] as $index => $text) {
        $line = $index + 1;
        $add = static function (string $shown, string $rule, string $suggestion) use (&$findings, $line): void {
            $findings[] = ['line' => $line, 'value' => $shown, 'rule' => $rule, 'suggestion' => $suggestion];
        };
        if (!preg_match_all('/([a-z-]+)\s*:\s*([^;{}]+)/i', $text, $decls, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($decls as $decl) {
            $prop = strtolower($decl[1]);
            $value = trim($decl[2]);

            if ($allowed !== [] && !in_array($prop, ['box-shadow', 'text-shadow'], true) && !str_contains($value, 'gradient(')) {
                if (preg_match_all(COLOR_SCAN, $value, $colours)) {
                    foreach ($colours[0] as $colour) {
                        if (!isset($allowed[normalize_color($colour)])) {
                            $add($colour, 'unknown_color', nearest_color($colour, $record['colors']));
                        }
                    }
                }
            }
            if ($prop === 'font-family' && $record['fonts'] !== []) {
                foreach (explode(',', $value) as $family) {
                    $name = trim($family, " \t\"'");
                    if ($name !== '' && !in_array(strtolower($name), GENERIC_FAMILIES, true) && !str_starts_with($name, 'var(') && !family_known($name, $record['fonts'])) {
                        $add($name, 'unknown_font', 'Use one of: ' . implode(', ', array_unique($record['fonts'])));
                    }
                }
            } elseif ($prop === 'font-size' && $record['font_sizes'] !== [] && is_plain_px($value) && !in_array($value, $record['font_sizes'], true)) {
                $add($value, 'off_scale_font_size', nearest_size($value, $record['font_sizes']));
            } elseif ($prop === 'border-radius' && $record['radii'] !== []) {
                foreach (preg_split('/[\s\/]+/', $value) ?: [] as $part) {
                    if (is_plain_px($part) && !in_array($part, $record['radii'], true)) {
                        $add($part, 'off_scale_radius', nearest_size($part, $record['radii']));
                    }
                }
            }
        }
    }
    return $findings;
}

function is_plain_px(string $value): bool
{
    return preg_match('/^\d+(?:\.\d+)?px$/', $value) === 1;
}

/**
 * @param array<string, string> $fonts
 */
function family_known(string $family, array $fonts): bool
{
    $name = strtolower(trim(explode('|', explode(',', $family)[0])[0], " \t\"'"));
    foreach ($fonts as $known) {
        if (strtolower(trim($known)) === $name) {
            return true;
        }
    }
    return false;
}

function normalize_color(string $color): string
{
    $color = strtolower(preg_replace('/\s+/', '', $color) ?? $color);
    if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m) === 1) {
        return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
    }
    return $color;
}

/**
 * @return array{int, int, int}|null
 */
function rgb_of(string $color): ?array
{
    $color = normalize_color($color);
    if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/', $color, $m) === 1) {
        return [(int) hexdec($m[1]), (int) hexdec($m[2]), (int) hexdec($m[3])];
    }
    if (preg_match('/^rgba?\((\d+),(\d+),(\d+)/', $color, $m) === 1) {
        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }
    return null;
}

/**
 * @param array<string, string> $colors
 */
function nearest_color(string $value, array $colors): string
{
    $rgb = rgb_of($value);
    $best = null;
    $best_distance = PHP_INT_MAX;
    foreach ($colors as $slug => $candidate) {
        $other = rgb_of((string) $candidate);
        if ($rgb === null || $other === null) {
            continue;
        }
        $distance = ($rgb[0] - $other[0]) ** 2 + ($rgb[1] - $other[1]) ** 2 + ($rgb[2] - $other[2]) ** 2;
        if ($distance < $best_distance) {
            $best_distance = $distance;
            $best = (string) $slug;
        }
    }
    if ($best !== null) {
        return "dn_c('$best') (" . $colors[$best] . ')';
    }
    return $colors === []
        ? 'Add this colour to the design record with atlas/save-design, then use dn_c().'
        : token_hint(['colors' => $colors]);
}

/**
 * @param array<string, mixed> $record
 */
function token_hint(array $record): string
{
    $slugs = array_map(static fn($s): string => "dn_c('" . $s . "')", array_map('strval', array_keys($record['colors'] ?? [])));
    return $slugs === [] ? 'The design record has no colours yet.' : 'Use one of: ' . implode(', ', $slugs);
}

/**
 * @param list<string> $scale
 */
function nearest_size(string $value, array $scale): string
{
    $target = (float) $value;
    $best = $scale[0];
    $best_distance = INF;
    foreach ($scale as $candidate) {
        $distance = abs((float) $candidate - $target);
        if ($distance < $best_distance) {
            $best_distance = $distance;
            $best = $candidate;
        }
    }
    return $best;
}
