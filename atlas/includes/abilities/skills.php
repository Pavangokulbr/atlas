<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/skill-list', [
    'label' => __('List skills', 'atlas'),
    'description' => __('List the skills available on this site: built-in playbooks (for example divi5-native, safe-change) and skills the team wrote. Each has a name, description, source and the reference files it contains.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Read the description of each skill and load the ones that match your task before you start.',
    'execute' => static function (array $input): array {
        return ['skills' => \Atlas\Skills\all()];
    },
]);

define('atlas/skill-get', [
    'label' => __('Get a skill', 'atlas'),
    'description' => __('Load one skill: its instructions and the list of its reference files. Pass "file" (a path from that list) to read one reference file instead.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string', 'description' => 'Skill name from atlas/skill-list.'],
            'file' => ['type' => 'string', 'description' => 'Relative path of a reference file inside the skill, for example references/workflow.md.'],
        ],
        'required' => ['name'],
        'additionalProperties' => false,
    ],
    'readonly' => true,
    'idempotent' => true,
    'hint' => 'Read the skill body first, then the reference files it points to as you need them.',
    'execute' => static function (array $input): array|\WP_Error {
        $file = isset($input['file']) && $input['file'] !== '' ? (string) $input['file'] : null;
        return \Atlas\Skills\get((string) ($input['name'] ?? ''), $file);
    },
]);

define('atlas/skill-write', [
    'label' => __('Write a site skill', 'atlas'),
    'description' => __('Create or replace a site skill from a Markdown document that starts with front matter (name, description). A site skill with the same name as a built-in one replaces it; disable it with enabled=false to hide both.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'markdown' => ['type' => 'string', 'description' => "Full document: ---\\nname: my-skill\\ndescription: when to use it\\n---\\n then the instructions."],
            'enabled' => ['type' => 'boolean', 'default' => true],
        ],
        'required' => ['markdown'],
        'additionalProperties' => false,
    ],
    'idempotent' => true,
    'hint' => 'Write skills for rules this site always needs. Keep each under 20 KB and put the trigger in the description.',
    'execute' => static function (array $input): array|\WP_Error {
        return \Atlas\Skills\save((string) ($input['markdown'] ?? ''), (bool) ($input['enabled'] ?? true));
    },
]);

define('atlas/skill-delete', [
    'label' => __('Delete a site skill', 'atlas'),
    'description' => __('Delete a skill written on this site. Built-in skills cannot be deleted; a site skill that overrides one just reveals the built-in again.', 'atlas'),
    'category' => 'atlas-knowledge',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string'],
        ],
        'required' => ['name'],
        'additionalProperties' => false,
    ],
    'destructive' => true,
    'hint' => 'Disable a skill with skill-write enabled=false if you may want it back.',
    'execute' => static function (array $input): array|\WP_Error {
        $name = (string) ($input['name'] ?? '');
        $result = \Atlas\Skills\delete($name);
        return is_wp_error($result) ? $result : ['deleted' => true, 'name' => $name];
    },
]);
