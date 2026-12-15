<?php

/**
 * Permission gate shared by every Atlas ability.
 *
 * An ability runs only when Atlas is switched on, the domain lock holds, and the
 * current user is an administrator.
 */

declare(strict_types=1);

namespace Atlas\Gate;

use function Atlas\Settings\check_domain_lock;
use function Atlas\Settings\is_enabled;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * @return true|\WP_Error
 */
function check(): bool|\WP_Error
{
    check_domain_lock();

    if (!is_enabled()) {
        return new \WP_Error(
            'atlas_disabled',
            __('Atlas is switched off on this site. An administrator can switch it on under Atlas > Connect.', 'atlas'),
            ['status' => 403],
        );
    }

    if (!user_allowed(is_multisite(), is_super_admin(), current_user_can('manage_options'))) {
        return new \WP_Error(
            'atlas_forbidden',
            is_multisite()
                ? __('On a multisite network, Atlas abilities need a network (super) administrator account.', 'atlas')
                : __('Atlas abilities need a WordPress administrator account.', 'atlas'),
            ['status' => 403],
        );
    }

    return true;
}

/**
 * Administrators only; on multisite, only network administrators, because Atlas's PHP and file
 * access reaches every site on the network.
 */
function user_allowed(bool $is_multisite, bool $is_super_admin, bool $can_manage_options): bool
{
    if (!$can_manage_options) {
        return false;
    }
    return !$is_multisite || $is_super_admin;
}

/**
 * Permission callback for wp_register_ability(). The input is not used.
 *
 * @return true|\WP_Error
 */
function permission_callback(mixed $input = null): bool|\WP_Error
{
    return check();
}
