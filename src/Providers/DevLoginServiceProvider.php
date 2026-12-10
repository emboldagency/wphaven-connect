<?php

namespace WPHavenConnect\Providers;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WPHavenConnect\Utilities\Environment;
use WPHavenConnect\Utilities\MagicLogin;

/**
 * POST /wphaven-connect/v1/dev-login: the browser extension's one-click WP Login on a local Herd site
 * (*.test), the counterpart of running `wp user session create` in a Coder workspace. Returns a
 * single-use login URL.
 *
 * It hands out admin logins without a password, so it only answers someone on this machine:
 * - the site's own home URL is *.test (never a live site), and the request is addressed to that host;
 * - the request comes from loopback and carries no proxy headers, so a Herd/Expose share link or
 *   another device on the network can't use it;
 * - it needs the X-WPHaven-Dev-Login header, which a web page can only send cross-origin after a CORS
 *   preflight this route never grants. Only the extension, with host access to *.test, can call it.
 */
class DevLoginServiceProvider
{
    private const HEADER = 'X-WPHaven-Dev-Login';

    public function register()
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('wphaven-connect/v1', '/dev-login', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'login'],
            'permission_callback' => [$this, 'isLocalRequest'],
            'args'                => [
                'user' => ['type' => 'string', 'default' => 'embold'],
            ],
        ]);
    }

    public function isLocalRequest(WP_REST_Request $request)
    {
        $allowed = Environment::is_local_host()
            && $request->get_header(self::HEADER) === '1'
            && self::requestHost() === strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && ! self::isProxied();

        if (! apply_filters('wph_dev_login_allowed', $allowed, $request)) {
            return new WP_Error('wphaven_dev_login_forbidden', 'Dev login only works on a local Herd (.test) site.', ['status' => 403]);
        }

        return true;
    }

    public function login(WP_REST_Request $request): WP_REST_Response
    {
        $user = MagicLogin::user((string) $request->get_param('user'));

        if (! $user) {
            return new WP_REST_Response(['message' => 'No administrator found to log in as.'], 404);
        }

        return new WP_REST_Response(['login_url' => MagicLogin::url($user), 'user' => $user->user_login], 200);
    }

    private static function requestHost(): string
    {
        return strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
    }

    private static function isProxied(): bool
    {
        foreach (['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_REAL_IP', 'HTTP_X_EXPOSED_BY'] as $header) {
            if (! empty($_SERVER[$header])) {
                return true;
            }
        }

        return false;
    }
}
