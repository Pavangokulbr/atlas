<?php

/**
 * Atlas > Activity: the audit log of every ability call.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function render_activity_page(): void
{
    $ability = sanitize_text_field(wp_unslash((string) ($_GET['ability'] ?? '')));
    $status = sanitize_key((string) ($_GET['status'] ?? ''));
    $paged = max(1, (int) ($_GET['paged'] ?? 1));
    $result = \Atlas\Audit\query(['per_page' => 50, 'page' => $paged, 'ability' => $ability ?: null, 'status' => $status ?: null]);
    $pages = max(1, (int) ceil($result['total'] / 50));
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas activity', 'atlas'); ?></h1>
        <p><?php esc_html_e('Every ability call an agent made on this site. Entries older than 90 days are removed.', 'atlas'); ?></p>
        <form method="get">
            <input type="hidden" name="page" value="atlas-activity">
            <input type="text" name="ability" placeholder="atlas/execute-php" value="<?php echo esc_attr($ability); ?>">
            <select name="status">
                <option value=""><?php esc_html_e('Any result', 'atlas'); ?></option>
                <option value="ok" <?php selected($status, 'ok'); ?>><?php esc_html_e('OK', 'atlas'); ?></option>
                <option value="error" <?php selected($status, 'error'); ?>><?php esc_html_e('Error', 'atlas'); ?></option>
            </select>
            <?php submit_button(__('Filter', 'atlas'), 'secondary', '', false); ?>
        </form>
        <table class="widefat striped">
            <thead><tr>
                <th><?php esc_html_e('Time', 'atlas'); ?></th>
                <th><?php esc_html_e('User', 'atlas'); ?></th>
                <th><?php esc_html_e('Ability', 'atlas'); ?></th>
                <th><?php esc_html_e('Result', 'atlas'); ?></th>
                <th><?php esc_html_e('ms', 'atlas'); ?></th>
                <th><?php esc_html_e('Input', 'atlas'); ?></th>
            </tr></thead>
            <tbody>
            <?php if ($result['rows'] === []) : ?>
                <tr><td colspan="6"><?php esc_html_e('No activity yet.', 'atlas'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $row) :
                $user = get_userdata((int) $row['user_id']); ?>
                <tr>
                    <td><?php echo esc_html(get_date_from_gmt($row['created_at'], 'Y-m-d H:i:s')); ?></td>
                    <td><?php echo esc_html($user ? $user->user_login : '-'); ?></td>
                    <td><code><?php echo esc_html($row['ability']); ?></code></td>
                    <td><?php echo match ($row['status']) {
                        'ok' => esc_html__('OK', 'atlas'),
                        'running' => esc_html__('Running', 'atlas'),
                        default => '<strong>' . esc_html__('Error', 'atlas') . '</strong>: ' . esc_html((string) $row['error']),
                    }; ?></td>
                    <td><?php echo esc_html($row['duration_ms']); ?></td>
                    <td title="<?php echo esc_attr($row['input']); ?>"><code><?php echo esc_html(mb_strimwidth($row['input'], 0, 120, '…')); ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($pages > 1) : ?>
            <p><?php echo wp_kses_post(paginate_links([
                'base' => add_query_arg('paged', '%#%'),
                'format' => '',
                'current' => $paged,
                'total' => $pages,
            ])); ?></p>
        <?php endif; ?>
    </div>
    <?php
}
