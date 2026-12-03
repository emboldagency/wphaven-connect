<?php

namespace WPHavenConnect\ContentTransfer;

use WP_Error;
use WP_Post;
use WPHavenConnect\Utilities\Environment;

/**
 * Serialises a single post into the transfer envelope: post fields, filtered
 * meta, term assignments (by slug, never by id), the featured image and a media
 * manifest of every image the post references.
 *
 * The manifest embeds no binaries -- only URLs, classified by origin so the
 * destination can decide whether to sideload, link an existing file, or defer to
 * ASSET_URL. Extension points (`wphaven_content_export_*`) let ACF/Yoast/Woo
 * specifics be layered without touching this class.
 */
class ContentSerializer
{
    const ENVELOPE_VERSION = 1;

    /**
     * Meta keys never copied: WordPress internals and this plugin's own
     * bookkeeping. The featured image travels as its own envelope field, so
     * `_thumbnail_id` is excluded here and reconstructed on import.
     *
     * @var string[]
     */
    const META_DENYLIST = [
        '_edit_lock',
        '_edit_last',
        '_wp_old_slug',
        '_wp_old_date',
        '_thumbnail_id',
        '_pingme',
        '_encloseme',
        '_wp_trash_meta_status',
        '_wp_trash_meta_time',
        ContentIdentity::META_KEY,
        MediaSideloader::SOURCE_URL_META,
        ContentImporter::BACKUP_META,
    ];

    /**
     * Build the envelope for a post.
     *
     * Pass $persist_id = false for dry runs: an unlinked post then gets a
     * throwaway content id instead of minting one, so a preview (or a cancelled
     * transfer) can't leave this side holding an id the other side never saw.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function export(int $post_id, bool $persist_id = true)
    {
        $post = get_post($post_id);
        if (! $post instanceof WP_Post) {
            return new WP_Error('wphaven_export_missing', __('Post not found.', 'wphaven-connect'), ['status' => 404]);
        }

        $content_id = $persist_id
            ? ContentIdentity::ensure($post_id)
            : (ContentIdentity::get($post_id) ?? wp_generate_uuid4());

        $meta              = $this->buildMeta($post_id);
        $media_meta_keys   = $this->acfMediaMetaKeys($post_id, $meta);
        $wysiwyg_meta_keys = $this->acfWysiwygMetaKeys($post_id, $meta);

        $payload = [
            'envelope_version'    => self::ENVELOPE_VERSION,
            'content_id'          => $content_id,
            'source_env'          => Environment::get_environment(),
            'source_site_url'     => site_url(),
            'generated_at_gmt'    => gmdate('Y-m-d\TH:i:s\Z'),
            'source_modified_gmt' => $post->post_modified_gmt,
            'post'                => $this->buildPostFields($post),
            'meta'                => $meta,
            // Meta keys whose values are attachment ids; only these get their
            // ids remapped on import, so unrelated numeric meta is left alone.
            'media_meta_keys'     => $media_meta_keys,
            // Meta keys holding ACF wysiwyg HTML; only these get the same
            // wp-image-{id} class / embedded-image remap post_content gets.
            'wysiwyg_meta_keys'   => $wysiwyg_meta_keys,
            'terms'               => $this->buildTerms($post),
            'featured_image'      => $this->buildFeaturedImage($post_id),
            'media_manifest'      => $this->buildMediaManifest($post, $meta, $media_meta_keys, $wysiwyg_meta_keys),
        ];

        $payload = apply_filters('wphaven_content_export_payload', $payload, $post);

        $payload['checksum'] = self::checksum($payload);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPostFields(WP_Post $post): array
    {
        $author       = get_userdata((int) $post->post_author);
        $parent_uuid  = $post->post_parent ? ContentIdentity::get((int) $post->post_parent) : null;

        return [
            'source_post_id'         => (int) $post->ID,
            'post_title'             => $post->post_title,
            'post_content'           => $post->post_content,
            'post_excerpt'           => $post->post_excerpt,
            'post_status'            => $post->post_status,
            'post_type'              => $post->post_type,
            'post_name'              => $post->post_name,
            'post_date_gmt'          => $post->post_date_gmt,
            'menu_order'             => (int) $post->menu_order,
            'post_parent_content_id' => $parent_uuid,
            'author_email'           => $author ? $author->user_email : null,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function buildMeta(int $post_id): array
    {
        $all  = get_post_meta($post_id);
        $meta = [];

        foreach ($all as $key => $values) {
            if (in_array($key, self::META_DENYLIST, true)) {
                continue;
            }
            $meta[$key] = array_map('maybe_unserialize', (array) $values);
        }

        return apply_filters('wphaven_content_export_meta', $meta, $post_id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildTerms(WP_Post $post): array
    {
        $terms = [];

        foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
            $assigned = wp_get_object_terms($post->ID, $taxonomy);
            if (is_wp_error($assigned)) {
                continue;
            }

            foreach ($assigned as $term) {
                $parent_slug = null;
                if ($term->parent) {
                    $parent = get_term($term->parent, $taxonomy);
                    $parent_slug = ($parent && ! is_wp_error($parent)) ? $parent->slug : null;
                }

                $terms[] = [
                    'taxonomy'    => $taxonomy,
                    'slug'        => $term->slug,
                    'name'        => $term->name,
                    'description' => $term->description,
                    'parent_slug' => $parent_slug,
                ];
            }
        }

        return $terms;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildFeaturedImage(int $post_id): ?array
    {
        $thumb_id = (int) get_post_thumbnail_id($post_id);
        if (! $thumb_id) {
            return null;
        }

        return $this->buildMediaItem($thumb_id);
    }

    /**
     * Collect every image the post references: featured image, ACF
     * image/gallery/file fields (at any nesting depth), images embedded in the
     * content, and images embedded in ACF wysiwyg field values (at any nesting
     * depth) -- these live in postmeta, not post_content, so scanning
     * post_content alone never sees them.
     *
     * @param array<string, array<int, mixed>> $meta
     * @param string[]                         $media_meta_keys
     * @param string[]                         $wysiwyg_meta_keys
     * @return array<int, array<string, mixed>>
     */
    private function buildMediaManifest(WP_Post $post, array $meta, array $media_meta_keys, array $wysiwyg_meta_keys): array
    {
        $items = [];

        $thumb_id = (int) get_post_thumbnail_id($post->ID);
        if ($thumb_id) {
            $this->addManifestItem($items, $this->buildMediaItem($thumb_id));
        }

        foreach ($this->collectAcfAttachmentIds($meta, $media_meta_keys) as $att_id) {
            $this->addManifestItem($items, $this->buildMediaItem($att_id));
        }

        foreach ($this->collectContentImages($post->post_content) as $item) {
            $this->addManifestItem($items, $item);
        }

        foreach ($this->collectAcfContentImages($meta, $wysiwyg_meta_keys) as $item) {
            $this->addManifestItem($items, $item);
        }

        $manifest = array_values(array_filter($items));

        return apply_filters('wphaven_content_media_manifest', $manifest, $post);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>|null        $item
     */
    private function addManifestItem(array &$items, ?array $item): void
    {
        if ($item === null || empty($item['source_url'])) {
            return;
        }
        $items[$item['source_url']] = $item;
    }

    /**
     * Build a manifest entry from a known attachment id.
     *
     * @return array<string, mixed>|null
     */
    private function buildMediaItem(int $attachment_id): ?array
    {
        $url = wp_get_attachment_url($attachment_id);
        if (! $url) {
            return null;
        }

        return [
            'source_attachment_id' => $attachment_id,
            'source_url'           => $url,
            'relative_path'        => MediaUrl::relativePath($url),
            'origin'               => MediaUrl::classifyOrigin($url),
            'filename'             => wp_basename(get_attached_file($attachment_id) ?: $url),
            'mime'                 => get_post_mime_type($attachment_id) ?: '',
            'alt'                  => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
            // Embed the original file bytes so the receiver never has to fetch it
            // over HTTP (source environments are often not publicly reachable).
            // Null when the file is not on this disk (e.g. served from ASSET_URL).
            'data'                 => $this->encodeAttachmentData($attachment_id),
        ];
    }

    /**
     * Base64-encode an attachment's original file for embedding in the envelope.
     * Returns null when the file is absent locally or exceeds the size cap
     * (filterable via `wphaven_content_max_embedded_bytes`, default 25MB).
     */
    private function encodeAttachmentData(int $attachment_id): ?string
    {
        $path = get_attached_file($attachment_id);
        if (! $path || ! file_exists($path) || ! is_readable($path)) {
            return null;
        }

        $max = (int) apply_filters('wphaven_content_max_embedded_bytes', 25 * MB_IN_BYTES);
        if ($max > 0 && filesize($path) > $max) {
            return null;
        }

        $bytes = file_get_contents($path);
        if ($bytes === false) {
            return null;
        }

        return base64_encode($bytes);
    }

    /**
     * Meta keys holding ACF image/file/gallery values, including sub-fields
     * nested in repeaters, flexible content, groups and clones.
     *
     * @param array<string, array<int, mixed>> $meta
     * @return string[]
     */
    private function acfMediaMetaKeys(int $post_id, array $meta): array
    {
        $types = (array) apply_filters('wphaven_content_acf_media_field_types', ['image', 'file', 'gallery']);
        $keys  = $this->acfMetaKeysByType($meta, $types);

        return (array) apply_filters('wphaven_content_media_meta_keys', $keys, $post_id);
    }

    /**
     * Meta keys holding ACF wysiwyg values, including sub-fields nested in
     * repeaters, flexible content, groups and clones. Images embedded in these
     * fields never appear in post_content, since ACF stores them as their own
     * postmeta rows.
     *
     * @param array<string, array<int, mixed>> $meta
     * @return string[]
     */
    private function acfWysiwygMetaKeys(int $post_id, array $meta): array
    {
        $types = (array) apply_filters('wphaven_content_acf_wysiwyg_field_types', ['wysiwyg']);
        $keys  = $this->acfMetaKeysByType($meta, $types);

        return (array) apply_filters('wphaven_content_wysiwyg_meta_keys', $keys, $post_id);
    }

    /**
     * Meta keys whose ACF field type is one of $types, including sub-fields
     * nested in repeaters, flexible content, groups and clones.
     *
     * ACF stores each value's field key in a sibling `_{meta_key}` row, so
     * resolving that reference identifies the field type without having to
     * rebuild nested meta names (e.g. `sections_0_slides_2_image`) from the
     * field group structure.
     *
     * @param array<string, array<int, mixed>> $meta
     * @param string[]                         $types
     * @return string[]
     */
    private function acfMetaKeysByType(array $meta, array $types): array
    {
        if (! function_exists('acf_get_field')) {
            return [];
        }

        $keys = [];
        foreach (array_keys($meta) as $key) {
            $key = (string) $key;
            if ($key === '' || $key[0] === '_' || ! isset($meta['_' . $key])) {
                continue;
            }

            $field_key = $meta['_' . $key][0] ?? '';
            if (! is_string($field_key) || strpos($field_key, 'field_') !== 0) {
                continue;
            }

            $field = acf_get_field($field_key);

            // Cloned sub-fields reference a composite key ("field_clone_field_sub");
            // the original sub-field is the last segment.
            $last = strrpos($field_key, 'field_');
            if (! $field && $last > 0) {
                $field = acf_get_field(substr($field_key, $last));
            }

            if (is_array($field) && in_array($field['type'] ?? '', $types, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Attachment ids stored under the given ACF media meta keys.
     *
     * @param array<string, array<int, mixed>> $meta
     * @param string[]                         $media_meta_keys
     * @return array<int, int>
     */
    private function collectAcfAttachmentIds(array $meta, array $media_meta_keys): array
    {
        $ids = [];
        foreach ($media_meta_keys as $key) {
            foreach ((array) ($meta[$key] ?? []) as $value) {
                // Gallery values are arrays of ids; image/file values are scalars.
                foreach ((array) $value as $item) {
                    if (is_numeric($item) && (int) $item > 0) {
                        $ids[] = (int) $item;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Images embedded in ACF wysiwyg meta values (e.g. the Analysis section of
     * a policy set). These live in postmeta, not post_content, so
     * collectContentImages() applied only to post_content never sees them.
     *
     * @param array<string, array<int, mixed>> $meta
     * @param string[]                         $wysiwyg_meta_keys
     * @return array<int, array<string, mixed>>
     */
    private function collectAcfContentImages(array $meta, array $wysiwyg_meta_keys): array
    {
        $items = [];

        foreach ($wysiwyg_meta_keys as $key) {
            foreach ((array) ($meta[$key] ?? []) as $value) {
                if (is_string($value) && $value !== '') {
                    array_push($items, ...$this->collectContentImages($value));
                }
            }
        }

        return $items;
    }

    /**
     * Images embedded directly in post content. Attachment-backed images carry a
     * `wp-image-{id}` class; bare `<img>` tags contribute a URL-only entry.
     *
     * @return array<int, array<string, mixed>>
     */
    private function collectContentImages(string $content): array
    {
        $items = [];

        if (! preg_match_all('/<img\b[^>]*>/i', $content, $tags)) {
            return $items;
        }

        foreach ($tags[0] as $tag) {
            if (! preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src_match)) {
                continue;
            }
            $url = html_entity_decode($src_match[1]);

            $attachment_id = 0;
            if (preg_match('/wp-image-(\d+)/', $tag, $id_match)) {
                $attachment_id = (int) $id_match[1];
            }

            if ($attachment_id) {
                $item = $this->buildMediaItem($attachment_id);
                if ($item) {
                    $items[] = $item;
                    continue;
                }
            }

            $items[] = [
                'source_attachment_id' => 0,
                'source_url'           => $url,
                'relative_path'        => MediaUrl::relativePath($url),
                'origin'               => MediaUrl::classifyOrigin($url),
                'filename'             => wp_basename(wp_parse_url($url, PHP_URL_PATH) ?: $url),
                'mime'                 => '',
                'alt'                  => '',
            ];
        }

        return $items;
    }

    /**
     * Integrity checksum over the payload (excluding the checksum field itself).
     * This is not authentication -- the shared secret authenticates the request.
     *
     * @param array<string, mixed> $payload
     */
    public static function checksum(array $payload): string
    {
        unset($payload['checksum']);
        $canonical = self::canonicalize($payload);

        return hash('sha256', (string) wp_json_encode($canonical));
    }

    /**
     * Recursively sort array keys so encoding is stable regardless of insertion
     * order.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function canonicalize($value)
    {
        if (! is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = self::canonicalize($v);
        }

        // ksort() leaves a list as it is, so no array_is_list() check: that is
        // PHP 8.1+ and WordPress only polyfills it from 6.5.
        ksort($out);

        return $out;
    }
}
