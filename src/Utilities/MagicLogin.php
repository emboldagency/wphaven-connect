<?php

namespace WPHavenConnect\Utilities;

/**
 * One-time login links (?magic_login=<token>), redeemed by CommandLineServiceProvider::handle_magic_login().
 * Made by `wp user session create` and, on local Herd sites, the browser extension's dev login.
 */
class MagicLogin
{
    /**
     * The user by login, or the first administrator when there's no such user.
     */
    public static function user(string $user_login): ?\WP_User
    {
        $user = get_user_by('login', $user_login);

        if ($user) {
            return $user;
        }

        $users = (new \WP_User_Query([
            'role' => 'administrator',
            'orderby' => 'registered',
            'order' => 'ASC',
            'number' => 1,
        ]))->get_results();

        return $users[0] ?? null;
    }

    /**
     * A fresh single-use login URL for the user, on the custom login slug when one is set.
     */
    public static function url(\WP_User $user): string
    {
        $token = bin2hex(random_bytes(16));
        update_user_meta($user->ID, '_magic_login_token', $token);

        $slug = defined('WPH_ADMIN_LOGIN_SLUG')
            ? constant('WPH_ADMIN_LOGIN_SLUG')
            : (get_option('wphaven_connect_options', [])['admin_login_slug'] ?? '');

        $login_url = ! empty($slug) ? home_url('/' . trim($slug, '/') . '/') : admin_url();

        return add_query_arg('magic_login', $token, $login_url);
    }
}
