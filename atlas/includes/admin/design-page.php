<?php

/**
 * Atlas > Design: the site design record as JSON, plus the Divi global colours when Divi is present.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function render_design_page(): void
{
    $json = (string) wp_json_encode(\Atlas\Design\get(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $divi_colors = [];
    if (\Atlas\Design\divi_present() && class_exists(\Atlas\Design\GLOBAL_DATA)) {
        $store = \Atlas\Design\GLOBAL_DATA;
        $divi_colors = $store::get_global_colors();
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas design system', 'atlas'); ?></h1>
        <p><?php esc_html_e('Colours, fonts and size scales agents must use on this site. Saving also writes the colours as Divi global colours named gcid-<slug>; other global colours are not touched.', 'atlas'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php echo action_fields('atlas_design_save'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <textarea name="design" rows="20" class="large-text code"><?php echo esc_textarea($json); ?></textarea>
            <?php submit_button(__('Save design', 'atlas')); ?>
        </form>

        <?php if ($divi_colors !== []) : ?>
            <h2><?php esc_html_e('Divi global colours', 'atlas'); ?></h2>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Id', 'atlas'); ?></th><th><?php esc_html_e('Label', 'atlas'); ?></th><th><?php esc_html_e('Colour', 'atlas'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($divi_colors as $id => $color) : ?>
                    <tr>
                        <td><code><?php echo esc_html((string) $id); ?></code></td>
                        <td><?php echo esc_html((string) ($color['label'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($color['color'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}
