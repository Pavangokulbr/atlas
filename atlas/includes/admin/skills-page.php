<?php

/**
 * Atlas > Skills: built-in and site skills, with an editor for site skills.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

const NEW_SKILL_TEMPLATE = "---\nname: my-skill\ndescription: When an agent should load this skill.\n---\n\n# My skill\n\nWrite the rules here.\n";

function render_skills_page(): void
{
    $post_url = admin_url('admin-post.php');
    $skills = \Atlas\Skills\all();

    $customise = sanitize_key((string) ($_GET['customise'] ?? ''));
    $editor_markdown = NEW_SKILL_TEMPLATE;
    $editor_enabled = true;
    if ($customise !== '') {
        $source = \Atlas\Skills\markdown($customise);
        if (!is_wp_error($source)) {
            $editor_markdown = $source;
            foreach ($skills as $skill) {
                if ($skill['name'] === $customise) {
                    $editor_enabled = $skill['enabled'];
                }
            }
        }
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Atlas skills', 'atlas'); ?></h1>
        <p><?php esc_html_e('Skills are playbooks that agents load when a task matches. Built-in skills ship with Atlas; a site skill with the same name replaces the built-in one.', 'atlas'); ?></p>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Name', 'atlas'); ?></th>
                    <th><?php esc_html_e('Description', 'atlas'); ?></th>
                    <th><?php esc_html_e('Source', 'atlas'); ?></th>
                    <th><?php esc_html_e('State', 'atlas'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($skills as $skill) : ?>
                <tr>
                    <td><code><?php echo esc_html($skill['name']); ?></code></td>
                    <td><?php echo esc_html($skill['description']); ?></td>
                    <td><?php echo $skill['source'] === 'site' ? esc_html__('Site', 'atlas') : esc_html__('Built-in', 'atlas'); ?></td>
                    <td><?php echo $skill['enabled'] ? esc_html__('Enabled', 'atlas') : esc_html__('Disabled', 'atlas'); ?></td>
                    <td>
                        <a class="button button-small" href="<?php echo esc_url(add_query_arg(['page' => 'atlas-skills', 'customise' => $skill['name']], admin_url('admin.php')) . '#atlas-skill-editor'); ?>">
                            <?php echo $skill['source'] === 'site' ? esc_html__('Edit', 'atlas') : esc_html__('Customise', 'atlas'); ?>
                        </a>
                        <?php if ($skill['source'] === 'site') : ?>
                            <form method="post" action="<?php echo esc_url($post_url); ?>" style="display:inline">
                                <?php echo action_fields('atlas_skill_delete', ['name' => $skill['name']]); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                <?php submit_button(__('Delete', 'atlas'), 'delete small', 'submit', false); ?>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2 id="atlas-skill-editor"><?php esc_html_e('Site skill editor', 'atlas'); ?></h2>
        <p><?php esc_html_e('Start with a front matter block (name, description) between --- lines, then the instructions in Markdown.', 'atlas'); ?></p>
        <form method="post" action="<?php echo esc_url($post_url); ?>">
            <?php echo action_fields('atlas_skill_save'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <textarea name="markdown" rows="18" class="large-text code"><?php echo esc_textarea($editor_markdown); ?></textarea>
            <p><label><input type="checkbox" name="enabled" value="1" <?php checked($editor_enabled); ?>> <?php esc_html_e('Enabled', 'atlas'); ?></label></p>
            <?php submit_button(__('Save skill', 'atlas')); ?>
        </form>
    </div>
    <?php
}
