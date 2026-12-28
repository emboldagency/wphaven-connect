<?php

namespace WPHavenConnect\Providers;

use WPHavenConnect\ContentTransfer\MediaUrl;
use WPHavenConnect\Utilities\Environment;

class AssetUrlServiceProvider
{
    public function register()
    {
        add_filter('wp_get_attachment_url', [$this, 'custom_asset_url']);
        add_filter('wp_calculate_image_srcset', [$this, 'custom_asset_srcset'], 10, 5);
        add_filter('post_thumbnail_html', [$this, 'custom_post_thumbnail_html'], 10, 5);
        add_action('delete_attachment', [$this, 'prevent_production_asset_deletion']);
        add_action('init', [$this, 'redirect_missing_upload'], 0);
    }

    /**
     * Send a request for an uploads file that isn't here to ASSET_URL. The filters above only see media
     * WordPress looks up; this covers URLs typed into content and CSS files page builders generate.
     * Web servers hand requests for missing files to WordPress, so it works on Apache and nginx alike.
     */
    public function redirect_missing_upload()
    {
        $target = $this->missing_upload_url($_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['REQUEST_URI'] ?? '');
        if ($target === null) {
            return;
        }

        nocache_headers();
        // Not wp_safe_redirect(): the ASSET_URL host is outside its allowlist
        wp_redirect($target, 302, 'WPHaven Connect');
        exit;
    }

    private function missing_upload_url(string $method, string $request_uri): ?string
    {
        if (! in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }

        // Never on production, whatever its ASSET_URL says: a missing file there is simply missing
        $asset_baseurl = $this->asset_baseurl();
        if (! $asset_baseurl || Environment::is_production() || MediaUrl::isAssetUrl(home_url('/'))) {
            return null;
        }

        $path = strtok($request_uri, '?');
        $prefix = $this->uploads_path().'/';
        if (! is_string($path) || $prefix === '/' || strpos($path, $prefix) !== 0) {
            return null;
        }

        $relative = substr($path, strlen($prefix));
        $decoded = rawurldecode($relative);
        if ($decoded === '' || substr($decoded, -1) === '/' || strpos($decoded, '..') !== false || $this->file_exists_locally($decoded)) {
            return null;
        }

        return $asset_baseurl.$prefix.$relative;
    }

    public function custom_asset_url($url)
    {
        return is_string($url) ? $this->to_asset_url($url) : $url;
    }

    public function custom_asset_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id)
    {
        if (! is_array($sources)) {
            return $sources;
        }

        foreach ($sources as &$source) {
            if (isset($source['url']) && is_string($source['url'])) {
                $source['url'] = $this->to_asset_url($source['url']);
            }
        }

        return $sources;
    }

    public function custom_post_thumbnail_html($html, $post_id, $post_thumbnail_id, $size, $attr)
    {
        if (! $this->asset_baseurl() || ! is_string($html) || $html === '') {
            return $html;
        }

        $uploads_path = $this->uploads_path();
        if ($uploads_path === '') {
            return $html;
        }

        $pattern = '#(?:https?:)?//[^\s"\'/]+'.preg_quote($uploads_path, '#').'/[^\s"\',]+#i';

        return preg_replace_callback($pattern, function ($matches) {
            return $this->to_asset_url($matches[0]);
        }, $html);
    }

    /**
     * Point a local uploads URL at ASSET_URL when the file is missing here.
     * Matches the uploads base by path, so an http/https mismatch between
     * siteurl and the request can't leave the full URL behind ASSET_URL.
     */
    private function to_asset_url(string $url): string
    {
        $asset_baseurl = $this->asset_baseurl();
        if (! $asset_baseurl || MediaUrl::isAssetUrl($url)) {
            return $url;
        }

        $relative = MediaUrl::relativePath($url);
        if ($relative === null || $relative === '' || $this->file_exists_locally($relative)) {
            return $url;
        }

        return $asset_baseurl.$this->uploads_path().'/'.$relative;
    }

    private function asset_baseurl(): string
    {
        return MediaUrl::assetBaseUrl();
    }

    private function uploads_path(): string
    {
        $upload_dir = wp_upload_dir();
        $path = wp_parse_url($upload_dir['baseurl'], PHP_URL_PATH);

        return is_string($path) ? rtrim($path, '/') : '';
    }

    private function file_exists_locally(string $relative): bool
    {
        $upload_dir = wp_upload_dir();

        return file_exists(trailingslashit($upload_dir['basedir']).$relative);
    }

    public function prevent_production_asset_deletion($post_id)
    {
        if (MediaUrl::assetBaseUrl()) {
            $file_url = wp_get_attachment_url($post_id);

            if (is_string($file_url) && MediaUrl::isAssetUrl($file_url)) {
                // Prevent deletion by stopping the process and throwing an error message
                wp_die(
                    'Deletion of this asset is not allowed because it resides on the production server.',
                    'Error',
                    [
                        'response' => 403,
                        'back_link' => true,
                    ]
                );
            }
        }
    }
}
