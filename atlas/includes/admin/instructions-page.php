<?php

/**
 * Atlas > Instructions: the team's text sent to every connected agent.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

function render_instructions_page(): void
{
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas instructions', 'atlas'); ?></h1>
        <p><?php esc_html_e('This text is sent to every agent that connects to this site, after Atlas\'s own rules. Use it for rules that always apply: tone, things never to touch, who to ask.', 'atlas'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php echo action_fields('atlas_instructions_save'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <textarea name="instructions" rows="14" class="large-text"><?php echo esc_textarea(\Atlas\Instructions\get_team()); ?></textarea>
            <?php submit_button(__('Save instructions', 'atlas')); ?>
        </form>
    </div>
    <?php
}
