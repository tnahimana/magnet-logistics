<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

/** Authenticated, request-only rendering. Never writes the preview into the source. */
final class Preview {
    public static function links(int $job, int $post): array {
        $base = add_query_arg(['ctai_preview'=>$job, '_ctai_nonce'=>wp_create_nonce('ctai_preview_' . $job)], get_preview_post_link($post));
        return ['before'=>add_query_arg('ctai_view', 'before', $base), 'after'=>add_query_arg('ctai_view', 'after', $base)];
    }
    public static function boot(): void {
        if (!isset($_GET['ctai_preview'])) { return; }
        if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
        $id = absint($_GET['ctai_preview']);
        if (!current_user_can('manage_options') || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_ctai_nonce'] ?? '')), 'ctai_preview_' . $id)) {
            wp_die('This preview requires its administrator account and a valid preview link.', 'CaseThemes AI', ['response'=>403]);
        }
        try { $data = Rest::preview_data($id); }
        catch (\Throwable $e) { wp_die(esc_html($e->getMessage()), 'CaseThemes AI', ['response'=>409]); }
        $before = ($_GET['ctai_view'] ?? '') === 'before';
        $raw = $before ? $data['original'] : $data['preview_raw'];
        $post_id = (int) $data['page_id'];
        add_action('send_headers', static function () { nocache_headers(); header('X-Robots-Tag: noindex, nofollow, noarchive'); header('Referrer-Policy: same-origin'); });
        add_action('template_redirect', static function () use ($post_id) {
            if (get_queried_object_id() !== $post_id) { wp_die('Preview target is unavailable.', 'CaseThemes AI', ['response'=>404]); }
        }, 0);
        add_filter('redirect_canonical', '__return_false');
        // Prevent generated preview HTML from entering Elementor's shared document cache.
        add_filter('pre_option_elementor_element_cache_ttl', static function () { return 'disable'; });
        if (($data['kind'] ?? '') === 'record') {
            $values = json_decode($raw, true);
            add_filter('the_posts', static function ($posts, $query) use ($post_id, $values) {
                if (!$query->is_main_query()) { return $posts; }
                foreach ($posts as &$post) {
                    if ((int) $post->ID !== $post_id) { continue; }
                    $post = clone $post;
                    foreach ($values as $key=>$value) { $post->$key = $value; }
                }
                return $posts;
            }, 99, 2);
            add_filter('the_title', static function ($title, $id) use ($post_id, $values) { return (int) $id === $post_id ? $values['post_title'] : $title; }, 99, 2);
        } else {
            add_filter('elementor/frontend/builder_content_data', static function ($elements, $id) use ($post_id, $raw) {
                return (int) $id === $post_id ? json_decode($raw, true) : $elements;
            }, 99, 2);
        }
        add_action('wp_footer', static function () use ($before) {
            echo '<div style="position:fixed;bottom:12px;left:12px;z-index:2147483647;background:#08234a;color:white;padding:10px 16px;border-radius:8px;font:14px sans-serif;pointer-events:none">CaseThemes AI · ' . ($before ? 'Original' : 'Proposed content') . ' · Private preview, not saved</div>';
        });
    }
}
