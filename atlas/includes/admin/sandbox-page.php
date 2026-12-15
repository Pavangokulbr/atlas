<?php

/**
 * Atlas > Sandbox: agent-written plugins, safe mode, enable and disable.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function render_sandbox_page(): void
{
    $post_url = admin_url('admin-post.php');
    $info = \Atlas\Sandbox\crash_info();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas sandbox', 'atlas'); ?></h1>
        <p><?php printf(
            esc_html__('Plugins written by agents live in %s and load on every request, even while Atlas is off.', 'atlas'),
            '<code>' . esc_html(\Atlas\Sandbox\dir()) . '</code>',
        ); ?></p>

        <?php if ($info !== null) : ?>
            <div class="notice notice-error inline">
                <p><strong><?php esc_html_e('Safe mode is on: no sandbox files are loading.', 'atlas'); ?></strong></p>
                <p><?php printf(
                    esc_html__('%1$s failed while loading at %2$s: %3$s (line %4$d).', 'atlas'),
                    '<code>' . esc_html($info['file']) . '</code>',
                    esc_html($info['time']),
                    esc_html($info['message']),
                    (int) $info['line'],
                ); ?></p>
                <p><?php esc_html_e('Fix or disable that file, then clear safe mode.', 'atlas'); ?></p>
                <form method="post" action="<?php echo esc_url($post_url); ?>">
                    <?php echo action_fields('atlas_clear_safe_mode'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                    <?php submit_button(__('Clear safe mode', 'atlas'), 'primary', 'submit', false); ?>
                </form>
            </div>
        <?php endif; ?>

        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e('File', 'atlas'); ?></th><th><?php esc_html_e('State', 'atlas'); ?></th><th></th></tr></thead>
            <tbody>
            <?php $files = \Atlas\Sandbox\files(); ?>
            <?php if ($files === []) : ?>
                <tr><td colspan="3"><?php esc_html_e('No sandbox files yet.', 'atlas'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($files as $file) : ?>
                <tr>
                    <td><code><?php echo esc_html($file['name']); ?></code></td>
                    <td><?php echo $file['enabled'] ? esc_html__('Enabled', 'atlas') : esc_html__('Disabled', 'atlas'); ?></td>
                    <td>
                        <form method="post" action="<?php echo esc_url($post_url); ?>">
                            <?php echo action_fields('atlas_sandbox_file', ['name' => $file['name'], 'target' => $file['enabled'] ? 'off' : 'on']); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                            <?php submit_button($file['enabled'] ? __('Disable', 'atlas') : __('Enable', 'atlas'), 'secondary small', 'submit', false); ?>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}
