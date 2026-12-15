<?php

/**
 * Atlas > Connect: on/off, domain lock, and how to connect a coding agent.
 */

declare(strict_types=1);

namespace Atlas\Admin;

if (!defined('ABSPATH')) {
    exit();
}

require_once __DIR__ . '/connect-snippets.php';

/**
 * Helper text that is not tied to one editor. Atlas never shows a password: the user (or the
 * browser, from what they type) turns "username:application password" into base64.
 *
 * @return array{codex: string, powershell_base64: string}
 */
function connect_snippets(string $endpoint): array
{
    return [
        // Codex's header keys could not be confirmed from its documentation, so no config is printed for it.
        'codex' => sprintf(
            'Codex: add an MCP server named "atlas" with the URL %s and send the header "Authorization: Basic <BASE64>". See the Codex MCP documentation for the header setting.',
            $endpoint,
        ),
        'powershell_base64' => '[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes("<username>:<application password>"))',
    ];
}

/**
 * @return array{available: bool, reason: string}
 */
function application_passwords_status(): array
{
    if (wp_is_application_passwords_available()) {
        return ['available' => true, 'reason' => ''];
    }
    if (!wp_is_application_passwords_supported()) {
        return [
            'available' => false,
            'reason' => __('Application Passwords need HTTPS on this site (or a local development site). Agents cannot log in until the site uses HTTPS.', 'atlas'),
        ];
    }
    return [
        'available' => false,
        'reason' => __('Application Passwords are switched off on this site by a plugin or setting. Agents cannot log in until they are allowed again.', 'atlas'),
    ];
}

/**
 * Load the Connect screen's CSS and JS. Nothing is stored; the script keeps typed credentials in memory only.
 */
function enqueue_connect_assets(string $hook): void
{
    if ($hook !== 'toplevel_page_atlas' || !current_user_can('manage_options')) {
        return;
    }
    $ver = (string) (@filemtime(ATLAS_DIR . 'assets/connect.js') ?: ATLAS_VERSION);
    wp_enqueue_style('atlas-connect', ATLAS_URL . 'assets/connect.css', [], $ver);
    wp_enqueue_script('atlas-connect', ATLAS_URL . 'assets/connect.js', [], $ver, ['in_footer' => true, 'strategy' => 'defer']);

    $user = wp_get_current_user();
    $passwords = application_passwords_status();
    wp_localize_script('atlas-connect', 'atlasConnect', [
        'username' => $user->user_login,
        'canCreate' => $passwords['available'],
        'restUrl' => esc_url_raw(rest_url('wp/v2/users/me/application-passwords')),
        'restNonce' => wp_create_nonce('wp_rest'),
        'secretToken' => SECRET_TOKEN,
        'i18n' => [
            'copy' => __('Copy', 'atlas'),
            'copied' => __('Copied', 'atlas'),
            'copiedPlaceholder' => __('Copied with a placeholder. Enter your credentials above and copy again.', 'atlas'),
            'copiedReal' => __('Copied to the clipboard.', 'atlas'),
            'copyFailed' => __('Copy failed. Select the text and copy it by hand.', 'atlas'),
            'creating' => __('Creating...', 'atlas'),
            'created' => __('Application Password created. It is filled in below and will not be shown again by WordPress.', 'atlas'),
            'createFailed' => __('Could not create an Application Password. Create one under Users > Profile instead.', 'atlas'),
            'ready' => __('Credentials set. Snippets below now use them.', 'atlas'),
            'cleared' => __('Credentials cleared. Snippets show a placeholder again.', 'atlas'),
            'show' => __('Show secret', 'atlas'),
            'hide' => __('Hide secret', 'atlas'),
            'scopeChanged' => __('Showing %s', 'atlas'),
        ],
    ]);
}

/**
 * One snippet as a labelled code block with a copy button. The secret token is wrapped in a span the
 * script can mask; data-raw holds the text with the token still in place (never a real secret).
 *
 * @param array{label: string, lang: string, text: string, role: string, secret: bool} $snippet
 */
function render_connect_snippet(array $snippet, string $id): void
{
    $parts = explode(SECRET_TOKEN, $snippet['text']);
    ?>
    <div class="atlas-snippet" data-has-secret="<?php echo $snippet['secret'] ? '1' : '0'; ?>">
        <div class="atlas-snippet-head">
            <span class="atlas-snippet-label" id="<?php echo esc_attr($id); ?>-label"><?php echo esc_html($snippet['label']); ?></span>
            <button type="button" class="button atlas-copy" aria-describedby="<?php echo esc_attr($id); ?>-label" data-copy-target="<?php echo esc_attr($id); ?>">
                <span class="dashicons dashicons-clipboard" aria-hidden="true"></span><span class="atlas-copy-text"><?php esc_html_e('Copy', 'atlas'); ?></span>
            </button>
        </div>
        <pre class="atlas-code" tabindex="0" role="group" aria-labelledby="<?php echo esc_attr($id); ?>-label"><code id="<?php echo esc_attr($id); ?>" data-lang="<?php echo esc_attr($snippet['lang']); ?>" data-raw="<?php echo esc_attr($snippet['text']); ?>"><?php
        foreach ($parts as $i => $part) {
            if ($i > 0) {
                echo '<span class="atlas-secret" data-secret>' . esc_html(SECRET_TOKEN) . '</span>';
            }
            echo esc_html($part);
        }
        ?></code></pre>
    </div>
    <?php
}

function render_connect_page(): void
{
    $enabled = \Atlas\Settings\is_enabled();
    $endpoint = \Atlas\Mcp\endpoint_url();
    $snippets = connect_snippets($endpoint);
    $matrix = connect_matrix($endpoint);
    $passwords = application_passwords_status();
    $post_url = admin_url('admin-post.php');
    $username = wp_get_current_user()->user_login;
    ?>
    <div class="wrap atlas-connect">
        <h1><?php esc_html_e('Atlas', 'atlas'); ?></h1>

        <div class="atlas-connect-app atlas-overview">
            <section class="atlas-card atlas-status-card" aria-labelledby="atlas-status-title">
                <h2 id="atlas-status-title"><?php esc_html_e('Status', 'atlas'); ?></h2>
                <p class="atlas-status-line">
                    <span class="atlas-pill <?php echo $enabled ? 'atlas-pill-on' : 'atlas-pill-off'; ?>"><?php echo $enabled ? esc_html__('Atlas is ON.', 'atlas') : esc_html__('Atlas is OFF.', 'atlas'); ?></span>
                    <?php echo $enabled
                        ? esc_html__('Coding agents with an administrator\'s Application Password can run PHP, run WP-CLI and change files on this site.', 'atlas')
                        : esc_html__('The MCP endpoint does not exist while Atlas is off.', 'atlas'); ?>
                </p>
                <form method="post" action="<?php echo esc_url($post_url); ?>"<?php echo $enabled ? '' : ' onsubmit="return confirm(\'' . esc_js(__('AI agents will be able to run PHP and change files on this site. Switch Atlas on?', 'atlas')) . '\');"'; ?>>
                    <?php echo action_fields('atlas_toggle', ['target' => $enabled ? 'off' : 'on']); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
                    <?php submit_button($enabled ? __('Switch Atlas off', 'atlas') : __('Switch Atlas on', 'atlas'), $enabled ? 'secondary' : 'primary', 'submit', false); ?>
                </form>
            </section>

            <section class="atlas-card" aria-labelledby="atlas-lock-title">
                <h2 id="atlas-lock-title"><?php esc_html_e('Domain lock', 'atlas'); ?></h2>
                <p>
                    <?php printf(
                        esc_html__('This site answers on %1$s. Atlas is locked to %2$s and switches itself off if the address changes.', 'atlas'),
                        '<code>' . esc_html(\Atlas\Settings\current_host()) . '</code>',
                        '<code>' . esc_html(\Atlas\Settings\locked_host() ?: '-') . '</code>',
                    ); ?>
                </p>
            </section>
        </div>

        <h2><?php esc_html_e('Connect a coding agent', 'atlas'); ?></h2>
        <?php if (!$passwords['available']) : ?>
            <div class="notice notice-error inline"><p><?php echo esc_html($passwords['reason']); ?></p></div>
        <?php endif; ?>

        <div class="atlas-connect-app" id="atlas-connect-app">
            <p class="atlas-endpoint"><?php esc_html_e('Endpoint', 'atlas'); ?> <code><?php echo esc_html($endpoint); ?></code></p>

            <section class="atlas-card atlas-credentials" aria-labelledby="atlas-step-1">
                <h3 id="atlas-step-1"><span class="atlas-step" aria-hidden="true">1</span><?php esc_html_e('Your login', 'atlas'); ?></h3>
                <p class="description">
                    <?php printf(
                        esc_html__('Each person uses their own administrator account. Create an Application Password below or under %s, then paste it here to fill in the snippets for you.', 'atlas'),
                        '<a href="' . esc_url(admin_url('profile.php#application-passwords-section')) . '">' . esc_html__('Users > Profile > Application Passwords', 'atlas') . '</a>',
                    ); ?>
                </p>
                <div class="atlas-fields">
                    <p>
                        <label for="atlas-username"><?php esc_html_e('Username', 'atlas'); ?></label>
                        <input type="text" id="atlas-username" class="regular-text" value="<?php echo esc_attr($username); ?>" autocomplete="off" spellcheck="false" autocapitalize="off">
                    </p>
                    <p>
                        <label for="atlas-app-password"><?php esc_html_e('Application Password', 'atlas'); ?></label>
                        <input type="password" id="atlas-app-password" class="regular-text" autocomplete="off" spellcheck="false" autocapitalize="off" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx">
                    </p>
                </div>
                <p class="atlas-credential-actions">
                    <?php if ($passwords['available']) : ?>
                        <button type="button" class="button button-primary" id="atlas-create-password"><?php esc_html_e('Create an Application Password', 'atlas'); ?></button>
                    <?php endif; ?>
                    <label class="atlas-reveal"><input type="checkbox" id="atlas-reveal"> <?php esc_html_e('Show secret in snippets', 'atlas'); ?></label>
                    <button type="button" class="button-link" id="atlas-clear" hidden><?php esc_html_e('Clear', 'atlas'); ?></button>
                </p>
                <p class="description atlas-privacy"><span class="dashicons dashicons-lock" aria-hidden="true"></span>
                    <?php esc_html_e('Kept in this page only. Never sent to Atlas, saved, or logged. Reloading the page forgets it.', 'atlas'); ?></p>
            </section>

            <section class="atlas-card" aria-labelledby="atlas-step-2">
                <h3 id="atlas-step-2"><span class="atlas-step" aria-hidden="true">2</span><?php esc_html_e('Your editor', 'atlas'); ?></h3>
                <div class="atlas-tabs" role="tablist" aria-label="<?php esc_attr_e('Editor', 'atlas'); ?>">
                    <?php $first = true; foreach ($matrix as $editor_id => $editor) : ?>
                        <button type="button" role="tab" class="atlas-tab" id="atlas-tab-<?php echo esc_attr($editor_id); ?>"
                            aria-controls="atlas-panel-<?php echo esc_attr($editor_id); ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>"
                            tabindex="<?php echo $first ? '0' : '-1'; ?>"><?php echo esc_html($editor['label']); ?></button>
                    <?php $first = false; endforeach; ?>
                </div>

                <?php $first = true; foreach ($matrix as $editor_id => $editor) : ?>
                    <div role="tabpanel" class="atlas-panel" id="atlas-panel-<?php echo esc_attr($editor_id); ?>"
                        aria-labelledby="atlas-tab-<?php echo esc_attr($editor_id); ?>" data-editor="<?php echo esc_attr($editor_id); ?>">
                        <fieldset class="atlas-scopes">
                            <legend><?php esc_html_e('Where should Atlas be saved?', 'atlas'); ?></legend>
                            <div class="atlas-scope-grid">
                                <?php $scope_first = true; foreach ($editor['scopes'] as $scope_id => $scope) : ?>
                                    <label class="atlas-scope">
                                        <input type="radio" name="atlas-scope-<?php echo esc_attr($editor_id); ?>" value="<?php echo esc_attr($scope_id); ?>"<?php echo $scope_first ? ' checked' : ''; ?>>
                                        <span class="atlas-scope-body">
                                            <span class="atlas-scope-title">
                                                <?php echo esc_html($scope['label']); ?>
                                                <?php if ($scope['committed']) : ?>
                                                    <span class="atlas-badge atlas-badge-git"><span class="dashicons dashicons-share-alt2" aria-hidden="true"></span><?php esc_html_e('Committed to Git', 'atlas'); ?></span>
                                                <?php else : ?>
                                                    <span class="atlas-badge atlas-badge-private"><span class="dashicons dashicons-hidden" aria-hidden="true"></span><?php esc_html_e('Private', 'atlas'); ?></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="atlas-scope-summary"><?php echo esc_html($scope['summary']); ?></span>
                                            <span class="atlas-scope-path"><span class="screen-reader-text"><?php esc_html_e('Saved to', 'atlas'); ?></span><code><?php echo esc_html($scope['path']); ?></code></span>
                                        </span>
                                    </label>
                                <?php $scope_first = false; endforeach; ?>
                            </div>
                        </fieldset>

                        <?php $scope_first = true; foreach ($editor['scopes'] as $scope_id => $scope) : ?>
                            <div class="atlas-scope-detail" data-scope="<?php echo esc_attr($scope_id); ?>" data-label="<?php echo esc_attr($editor['label'] . ' ' . $scope['label']); ?>">
                                <h4><?php printf(esc_html__('%1$s: %2$s scope', 'atlas'), esc_html($editor['label']), esc_html($scope['label'])); ?></h4>
                                <?php if ($scope['warning'] !== '') : ?>
                                    <div class="notice notice-warning inline"><p><strong><?php esc_html_e('Committed to Git.', 'atlas'); ?></strong> <?php echo esc_html($scope['warning']); ?></p></div>
                                <?php endif; ?>
                                <?php foreach ($scope['snippets'] as $n => $snippet) {
                                    render_connect_snippet($snippet, sprintf('atlas-code-%s-%s-%d', $editor_id, $scope_id, $n));
                                } ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php $first = false; endforeach; ?>
            </section>

            <div class="screen-reader-text" role="status" aria-live="polite" id="atlas-live"></div>
        </div>

        <details class="atlas-more">
            <summary><?php esc_html_e('Prefer to work out the base64 yourself, or use Codex?', 'atlas'); ?></summary>
            <p><?php esc_html_e('On your own computer, turn "username:application password" into base64 (PowerShell):', 'atlas'); ?></p>
            <pre class="atlas-code" tabindex="0"><?php echo esc_html($snippets['powershell_base64']); ?></pre>
            <p><?php echo esc_html($snippets['codex']); ?></p>
        </details>

        <p class="atlas-keep-private"><strong><?php esc_html_e('Keep the header private.', 'atlas'); ?></strong>
            <?php esc_html_e('Private scopes store it in plain text in your own config file. Never commit that file or share it. Revoke the Application Password when you stop working on this site.', 'atlas'); ?></p>
    </div>
    <?php
}
