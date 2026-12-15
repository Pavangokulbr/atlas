<?php

/**
 * Atlas > Abilities: choose which registered abilities agents can use.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function render_abilities_page(): void
{
    $groups = \Atlas\Hub\rows();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas abilities', 'atlas'); ?></h1>
        <p><?php esc_html_e('Every ability registered on this site, including those from other plugins. Tick the ones agents may use. Atlas abilities are on by default. Abilities from other plugins are off until you tick them, and they keep their own permission checks.', 'atlas'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php echo action_fields('atlas_abilities_save'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <?php foreach ($groups as $prefix => $rows) : ?>
                <h2>
                    <?php echo esc_html($prefix); ?>
                    <label style="font-size:13px;font-weight:400;margin-left:12px">
                        <input type="checkbox" class="atlas-group-toggle" data-group="<?php echo esc_attr($prefix); ?>">
                        <?php esc_html_e('All', 'atlas'); ?>
                    </label>
                </h2>
                <table class="widefat striped">
                    <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td style="width:32px">
                                <input type="hidden" name="listed[]" value="<?php echo esc_attr($row['name']); ?>">
                                <input type="checkbox" name="enabled[]" value="<?php echo esc_attr($row['name']); ?>"
                                    data-group="<?php echo esc_attr($prefix); ?>"
                                    <?php checked($row['enabled']); ?> <?php disabled($row['locked']); ?>>
                            </td>
                            <td>
                                <strong><?php echo esc_html($row['label']); ?></strong>
                                <code><?php echo esc_html($row['name']); ?></code>
                                <?php if ($row['locked']) : ?>
                                    <em><?php esc_html_e('always on', 'atlas'); ?></em>
                                <?php endif; ?>
                                <br><?php echo esc_html($row['description']); ?>
                            </td>
                            <td style="width:220px">
                                <?php echo esc_html($row['category']); ?>
                                <br>
                                <?php echo esc_html($row['type']); ?>
                                <?php if ($row['destructive']) : ?>
                                    · <strong><?php esc_html_e('destructive', 'atlas'); ?></strong>
                                <?php elseif ($row['readonly']) : ?>
                                    · <?php esc_html_e('read-only', 'atlas'); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
            <?php submit_button(__('Save abilities', 'atlas')); ?>
        </form>
        <script>
            document.querySelectorAll('.atlas-group-toggle').forEach(function (all) {
                all.addEventListener('change', function () {
                    document.querySelectorAll('input[name="enabled[]"]:not(:disabled)').forEach(function (box) {
                        if (box.dataset.group === all.dataset.group) { box.checked = all.checked; }
                    });
                });
            });
        </script>
        <p><em><?php esc_html_e('A change applies to agents on their next connection. Reconnect the agent, or start a new session, to see the new list.', 'atlas'); ?></em></p>
    </div>
    <?php
}
