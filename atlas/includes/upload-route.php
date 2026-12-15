<?php

/**
 * One-time upload endpoint used by atlas/create-upload-link.
 *
 * POST /wp-json/atlas/v1/upload/<token> with multipart field "file". The token is
 * the credential: it is single-use, expires within an hour, and uploads as the
 * administrator who created it. The route exists only while Atlas is switched on.
 */

declare(strict_types=1);

namespace Atlas\Upload;

if (!defined('ABSPATH')) {
    exit();
}

const ROUTE_NAMESPACE = 'atlas/v1';
const TRANSIENT_PREFIX = 'atlas_upload_';

function register_route(): void
{
    if (!\Atlas\Settings\is_enabled()) {
        return;
    }
    register_rest_route(ROUTE_NAMESPACE, '/upload/(?P<token>[a-f0-9]{32})', [
        'methods' => 'POST',
        'callback' => __NAMESPACE__ . '\handle',
        'permission_callback' => '__return_true',
    ]);
}

function handle(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
{
    $token = (string) $request['token'];
    $link = get_transient(TRANSIENT_PREFIX . $token);
    if (!is_array($link)) {
        return new \WP_Error('atlas_upload_link_invalid', __('This upload link is unknown, expired or already used.', 'atlas'), ['status' => 404]);
    }
    // Single use: remove the link before doing any work.
    delete_transient(TRANSIENT_PREFIX . $token);

    wp_set_current_user((int) $link['user_id']);
    if (!current_user_can('upload_files')) {
        return new \WP_Error('atlas_forbidden', __('The user who created this link cannot upload files.', 'atlas'), ['status' => 403]);
    }

    $file = $request->get_file_params()['file'] ?? null;
    if (!is_array($file) || empty($file['tmp_name']) || (int) ($file['error'] ?? 1) !== 0) {
        return new \WP_Error('atlas_upload_missing_file', __('Send the file as multipart form field "file".', 'atlas'), ['status' => 400]);
    }
    if ((int) ($file['size'] ?? 0) > wp_max_upload_size()) {
        return new \WP_Error('atlas_upload_too_large', __('The file is larger than this site allows.', 'atlas'), ['status' => 413]);
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $id = media_handle_sideload(['name' => (string) $link['filename'], 'tmp_name' => (string) $file['tmp_name']], 0);
    if (is_wp_error($id)) {
        return $id;
    }
    return new \WP_REST_Response(['attachment_id' => (int) $id, 'url' => (string) wp_get_attachment_url($id)], 200);
}
