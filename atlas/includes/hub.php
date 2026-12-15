<?php

/**
 * Abilities Hub: choose which registered abilities agents can use.
 *
 * Any plugin can register abilities with the core Abilities API. Atlas lists all of them and
 * lets an administrator expose the ones agents should use. Exposure works by setting
 * meta.mcp.public when the ability is registered (the wp_register_ability_args filter), so the
 * other plugin's code is not touched. Atlas's own abilities are on by default and can be
 * switched off; every other ability is off until an administrator switches it on.
 */

declare(strict_types=1);

namespace Atlas\Hub;

if (!defined('ABSPATH')) {
    exit();
}

const OPTION_RULES = 'atlas_ability_rules';
/** Without this one an agent cannot learn how to work on the site, so it cannot be switched off. */
const LOCKED = ['atlas/agent-context'];

/**
 * Explicit choices only: name => true (on) or false (off). A name that matches its default is not stored.
 *
 * @return array<string, bool>
 */
function rules(): array
{
    $stored = get_option(OPTION_RULES, []);
    if (!is_array($stored)) {
        return [];
    }
    $rules = [];
    foreach ($stored as $name => $on) {
        if (is_string($name) && is_valid_name($name)) {
            $rules[$name] = (bool) $on;
        }
    }
    return $rules;
}

function is_valid_name(string $name): bool
{
    return preg_match('#^[a-z0-9-]+/[a-z0-9_/-]+$#', $name) === 1;
}

/** Atlas's own abilities, as opposed to those other plugins registered. */
function is_own(string $name): bool
{
    return str_starts_with($name, 'atlas/');
}

/** The adapter's three meta-tools are the way in, not abilities to choose. */
function is_adapter(string $name): bool
{
    return str_starts_with($name, 'mcp-adapter/');
}

function is_locked(string $name): bool
{
    return in_array($name, LOCKED, true);
}

function is_enabled(string $name): bool
{
    if (is_locked($name)) {
        return true;
    }
    return rules()[$name] ?? is_own($name);
}

/**
 * Store the choice for each listed ability. Names that are not listed keep their current choice.
 *
 * @param list<string> $listed  Every ability the form showed.
 * @param list<string> $enabled The ones left ticked.
 */
function save(array $listed, array $enabled): void
{
    $rules = rules();
    foreach ($listed as $name) {
        if (!is_valid_name($name) || is_locked($name) || is_adapter($name)) {
            continue;
        }
        $on = in_array($name, $enabled, true);
        if ($on === is_own($name)) {
            unset($rules[$name]);
        } else {
            $rules[$name] = $on;
        }
    }
    update_option(OPTION_RULES, $rules, false);
}

/**
 * wp_register_ability_args filter: apply the hub's choice as the ability is registered.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function filter_args(array $args, string $name): array
{
    if (is_adapter($name)) {
        return $args;
    }
    $enabled = is_enabled($name);
    $meta = is_array($args['meta'] ?? null) ? $args['meta'] : [];
    $mcp = is_array($meta['mcp'] ?? null) ? $meta['mcp'] : [];

    if (is_own($name)) {
        if (!$enabled) {
            $mcp['public'] = false;
            $meta['mcp'] = $mcp;
            $args['meta'] = $meta;
        }
        return $args;
    }
    if (!$enabled) {
        return $args;
    }

    $mcp['public'] = true;
    $mcp['type'] = $mcp['type'] ?? 'tool';
    $meta['mcp'] = $mcp;
    $args['meta'] = $meta;

    // Log calls to the Activity screen like Atlas's own abilities. The ability's own permission check stays.
    $callback = $args['execute_callback'] ?? null;
    if (is_callable($callback)) {
        $args['execute_callback'] = \Atlas\Audit\wrap(
            $name,
            static fn(mixed $input = null): mixed => $input === null ? $callback() : $callback($input),
        );
    }
    return $args;
}

/**
 * Every registered ability a person can choose, grouped by the part of the name before the slash.
 *
 * @return array<string, list<array{name: string, label: string, description: string, category: string, enabled: bool, locked: bool, readonly: bool, destructive: bool, type: string}>>
 */
function rows(): array
{
    $groups = [];
    foreach (wp_get_abilities() as $ability) {
        $name = $ability->get_name();
        if (is_adapter($name)) {
            continue;
        }
        $meta = $ability->get_meta();
        $annotations = is_array($meta['annotations'] ?? null) ? $meta['annotations'] : [];
        $mcp = is_array($meta['mcp'] ?? null) ? $meta['mcp'] : [];
        $category = $ability->get_category();
        $category_object = $category !== '' && wp_has_ability_category($category) ? wp_get_ability_category($category) : null;

        $groups[explode('/', $name, 2)[0]][] = [
            'name' => $name,
            'label' => $ability->get_label(),
            'description' => $ability->get_description(),
            'category' => $category_object !== null ? $category_object->get_label() : $category,
            'enabled' => is_enabled($name),
            'locked' => is_locked($name),
            'readonly' => ($annotations['readonly'] ?? false) === true,
            'destructive' => ($annotations['destructive'] ?? false) === true,
            'type' => is_string($mcp['type'] ?? null) ? $mcp['type'] : 'tool',
        ];
    }
    foreach ($groups as $prefix => $items) {
        usort($items, static fn(array $a, array $b): int => $a['name'] <=> $b['name']);
        $groups[$prefix] = $items;
    }
    uksort($groups, static function (string $a, string $b): int {
        $rank = (int) ($a !== 'atlas') <=> (int) ($b !== 'atlas');
        return $rank !== 0 ? $rank : strcasecmp($a, $b);
    });
    return $groups;
}
