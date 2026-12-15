<?php

declare(strict_types=1);

namespace Atlas\Abilities;

if (!defined('ABSPATH')) {
    exit();
}

define('atlas/purge-cache', [
    'label' => __('Purge caches', 'atlas'),
    'description' => __('Clear the caches this site uses: LiteSpeed Cache (when active), Divi static CSS files (when Divi is installed) and the object cache. Returns which layers were purged. A CDN in front of the site (such as Cloudflare) is not purged.', 'atlas'),
    'category' => 'atlas-site',
    'input_schema' => [
        'type' => 'object',
        'properties' => [],
        'additionalProperties' => false,
    ],
    'idempotent' => true,
    'hint' => 'Add ?cb=<timestamp> to page URLs when verifying, to bypass any CDN cache.',
    'execute' => static function (array $input): array {
        $purged = [];
        if (defined('LSCWP_V') || has_action('litespeed_purge_all')) {
            do_action('litespeed_purge_all');
            $purged[] = 'litespeed';
        }
        if (class_exists('ET_Core_PageResource') && method_exists('ET_Core_PageResource', 'remove_static_resources')) {
            \ET_Core_PageResource::remove_static_resources('all', 'all');
            $purged[] = 'divi';
        }
        wp_cache_flush();
        $purged[] = 'object_cache';
        return ['purged' => $purged];
    },
]);
