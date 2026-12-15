<?php

/**
 * Admin bar status: "Atlas ON" in red while agents can work on the site, with a one-click off.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function admin_bar_node(\WP_Admin_Bar $bar): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $enabled = \Atlas\Settings\is_enabled();
    $toggle_url = wp_nonce_url(
        admin_url('admin-post.php?action=atlas_toggle&target=' . ($enabled ? 'off' : 'on')),
        'atlas_toggle',
    );

    $bar->add_node([
        'id' => 'atlas-status',
        'title' => $enabled ? 'Atlas ON' : 'Atlas',
        'href' => admin_url('admin.php?page=atlas'),
        'meta' => ['class' => $enabled ? 'atlas-on' : 'atlas-off'],
    ]);
    $bar->add_node([
        'id' => 'atlas-toggle',
        'parent' => 'atlas-status',
        'title' => $enabled ? __('Turn off Atlas', 'atlas') : __('Turn on Atlas', 'atlas'),
        'href' => $toggle_url,
        'meta' => ['class' => $enabled ? 'atlas-toggle-off' : 'atlas-toggle-on'],
    ]);
    $bar->add_node([
        'id' => 'atlas-connect',
        'parent' => 'atlas-status',
        'title' => __('Connect', 'atlas'),
        'href' => admin_url('admin.php?page=atlas'),
    ]);
}

/**
 * Red background while on; ask for confirmation before switching on from the bar.
 */
function admin_bar_assets(): void
{
    if (!is_admin_bar_showing() || !current_user_can('manage_options')) {
        return;
    }
    $message = __('AI agents will be able to run PHP and change files on this site. Switch Atlas on?', 'atlas');
    ?>
    <style>#wp-admin-bar-atlas-status.atlas-on > .ab-item { background: #b32d2e !important; color: #fff !important; }</style>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var link = document.querySelector('#wp-admin-bar-atlas-toggle.atlas-toggle-on > .ab-item');
        if (link) {
            link.addEventListener('click', function (event) {
                if (!window.confirm(<?php echo wp_json_encode($message); ?>)) { event.preventDefault(); }
            });
        }
    });
    </script>
    <?php
}
