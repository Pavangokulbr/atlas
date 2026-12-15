<?php

/**
 * Runs when Atlas is deleted from Plugins. Removes Atlas's table, options, transients and cron event.
 *
 * wp-content/atlas-sandbox/ and wp-content/atlas-backups/ are kept: the sandbox holds site
 * features (removing it could break the site) and the backups hold recoverable files.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit();
}

global $wpdb;

$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'atlas_audit');

foreach (['atlas_enabled', 'atlas_locked_host', 'atlas_domain_lock_tripped', 'atlas_db_version', 'atlas_instructions', 'atlas_design'] as $atlas_option) {
    delete_option($atlas_option);
}

// Site skills are posts of the private type atlas_skill (revisions go with them).
$atlas_skill_ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'atlas_skill'));
foreach ($atlas_skill_ids as $atlas_skill_id) {
    wp_delete_post((int) $atlas_skill_id, true);
}

$wpdb->query(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_atlas\\_%' OR option_name LIKE '\\_transient\\_timeout\\_atlas\\_%'",
);

wp_clear_scheduled_hook('atlas_daily');
