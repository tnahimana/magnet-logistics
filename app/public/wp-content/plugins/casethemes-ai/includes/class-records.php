<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

/** WordPress post fields use the same text-fragment review as Elementor. */
final class Records {
    public static function read(int $id): string {
        $post = get_post($id);
        if (!$post || !isset(Content::post_types()[$post->post_type]) || !current_user_can('edit_post', $id)
            || in_array($post->post_status, ['trash', 'auto-draft', 'inherit'], true)) {
            throw new \RuntimeException('This content is not available for editing.');
        }
        return wp_json_encode(['post_title'=>$post->post_title, 'post_excerpt'=>$post->post_excerpt, 'post_content'=>$post->post_content], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public static function fingerprint(int $id, string $raw): string {
        $post = get_post($id);
        return hash('sha256', Content::fingerprint($id, $raw) . '|' . $post->post_status . '|' . $post->post_type . '|' . get_post_meta($id, '_elementor_data', true));
    }
    private static function supported_blocks(array $blocks): bool {
        $allowed = ['core/paragraph','core/heading','core/list','core/list-item','core/quote','core/freeform','core/separator','core/image','core/group','core/columns','core/column','core/buttons','core/button','core/spacer','core/cover'];
        foreach ($blocks as $block) {
            if (($block['blockName'] && !in_array($block['blockName'], $allowed, true)) || !empty($block['attrs']['metadata']['bindings']) || !self::supported_blocks($block['innerBlocks'] ?? [])) { return false; }
        }
        return true;
    }
    public static function scan(int $id, string $raw): array {
        $out = ['fields'=>[], 'images'=>[], 'widgets'=>0, 'skipped'=>[]];
        foreach (json_decode($raw, true) as $key=>$value) {
            if ($key === 'post_content') {
                if (get_post_meta($id, '_elementor_data', true)) { $out['skipped'][] = 'Elementor body: use the Elementor layout review to preserve its design.'; continue; }
                if (!self::supported_blocks(parse_blocks($value))) { $out['skipped'][] = 'Body includes dynamic, synced or unsupported blocks. Edit it in its original editor.'; continue; }
            }
            if ($key === 'post_excerpt' && !trim($value)) {
                $out['fields'][] = ['id'=>hash('sha256', wp_json_encode([[$key], 0])), 'path'=>[$key], 'segment'=>0, 'widget'=>'Post fields', 'element'=>(string) $id, 'label'=>'Excerpt', 'before'=>'', 'max_length'=>320];
                continue;
            }
            Content::field($value, [$key], 'Post fields', (string) $id, ['post_title'=>'Title','post_excerpt'=>'Excerpt','post_content'=>'Body'][$key], $out);
        }
        if (count($out['fields']) > 500) { throw new \RuntimeException('This content is too large for one review. Edit it in smaller sections.'); }
        return $out;
    }
    public static function write(int $id, string $before, string $after): void {
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($id)) { throw new \RuntimeException('Another user is editing this content. Try again later.'); }
        $old = json_decode($before, true); $new = json_decode($after, true);
        $post = get_post($id);
        global $wpdb;
        // Update only the three reviewed columns, atomically checking the original bytes.
        $changed = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_title=%s, post_excerpt=%s, post_content=%s, post_modified=%s, post_modified_gmt=%s WHERE ID=%d AND BINARY post_title=BINARY %s AND BINARY post_excerpt=BINARY %s AND BINARY post_content=BINARY %s AND post_status=%s AND post_type=%s",
            $new['post_title'], $new['post_excerpt'], $new['post_content'], current_time('mysql'), current_time('mysql', true), $id,
            $old['post_title'], $old['post_excerpt'], $old['post_content'], $post->post_status, $post->post_type));
        if ($changed !== 1) { throw new \RuntimeException('Content changed or could not be saved. Reload the review.'); }
        clean_post_cache($id);
        $updated = get_post($id);
        do_action('post_updated', $id, $updated, $post);
        do_action('save_post_' . $updated->post_type, $id, $updated, true);
        do_action('save_post', $id, $updated, true);
        wp_after_insert_post($updated, true, $post);
        do_action('ctai/content_applied', $id);
    }
}
