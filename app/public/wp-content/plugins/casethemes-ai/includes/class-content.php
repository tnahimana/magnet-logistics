<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

final class Content {
    /** Public, editable content types only; excludes internal templates and records. */
    public static function post_types(bool $create = false): array {
        $types = [];
        foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $name => $type) {
            if (in_array($name, ['attachment', 'pxl-template', 'elementor_library', 'elementor_component', 'e-floating-buttons'], true) || !post_type_supports($name, 'editor')) { continue; }
            $cap = $create ? ($type->cap->create_posts ?? $type->cap->edit_posts) : $type->cap->edit_posts;
            if (!current_user_can($cap)) { continue; }
            $types[$name] = ['name' => $name, 'label' => $type->labels->singular_name];
        }
        return $types;
    }
    public static function mapping(): array {
        return [
            'heading' => ['title'], 'text-editor' => ['editor'], 'button' => ['text'],
            'image' => [], 'icon-box' => ['title_text', 'description_text'],
            'image-box' => ['title_text', 'description_text'],
            'accordion' => ['tabs.*.tab_title', 'tabs.*.tab_content'],
            'toggle' => ['tabs.*.tab_title', 'tabs.*.tab_content'],
            'icon-list' => ['icon_list.*.text'],
            'pxl_heading' => ['title', 'sub_title'], 'pxl_text_editor' => ['text_ed'],
            'pxl_button' => ['text'], 'pxl_image' => ['img_label'],
            'pxl_icon_box' => ['title', 'desc', 'btn_text'],
            'pxl_accordion' => ['accordion.*.title', 'accordion.*.desc'],
            'pxl_list' => ['lists.*.label', 'lists.*.content'],
            'pxl_text_marquee' => ['item_content.*.text'],
        ];
    }
    private static function technical_control(string $name): bool {
        if (str_starts_with($name, '_')) { return true; }
        return (bool) preg_match('/(?:^|_)(?:animate_delay|animation_delay|parallax_value|css_class|css_id|video_link)$/', $name);
    }
    private static function condition_active(array $control, array $values, array $available = []): bool {
        if (!empty($control['conditions'])) { return false; } // Complex Elementor conditions need an explicit adapter.
        $condition = $control['condition'] ?? [];
        if (!$condition) { return true; }
        if (!is_array($condition)) { return false; }
        foreach ($condition as $key => $expected) {
            $negative = str_ends_with((string) $key, '!');
            $key = $negative ? substr((string) $key, 0, -1) : (string) $key;
            $actual = array_key_exists($key, $values)
                ? $values[$key]
                : ($available[$key]['default'] ?? null);
            $matches = is_array($expected)
                ? in_array($actual, $expected, true)
                : (string) $actual === (string) $expected;
            if (($negative && $matches) || (!$negative && !$matches)) { return false; }
        }
        return true;
    }
    /**
     * Combine reviewed mappings with text controls registered by CaseThemes widgets.
     * Discovery is deliberately limited to pxl_* widgets and plain content controls;
     * URLs, numbers, selectors, styles and inherited Elementor technical fields stay out.
     */
    private static function specs(string $type, $widget): array {
        $specs = self::mapping()[$type] ?? [];
        if (!str_starts_with($type, 'pxl_') || !$widget) { return array_values(array_unique($specs)); }
        foreach ($widget->get_controls() as $name => $control) {
            if (self::technical_control((string) $name)) { continue; }
            $control_type = $control['type'] ?? '';
            if (in_array($control_type, ['text', 'textarea', 'wysiwyg'], true)) {
                $specs[] = (string) $name;
                continue;
            }
            if ($control_type !== 'repeater') { continue; }
            foreach (($control['fields'] ?? []) as $field => $child) {
                if (self::technical_control((string) $field)) { continue; }
                if (in_array($child['type'] ?? '', ['text', 'textarea', 'wysiwyg'], true)) {
                    $specs[] = $name . '.*.' . $field;
                }
            }
        }
        return array_values(array_unique($specs));
    }
    public static function read(int $id): string {
        if (!current_user_can('edit_post', $id)) { throw new \RuntimeException('You cannot edit this page.'); }
        $post = get_post($id);
        if (!$post || !isset(self::post_types()[$post->post_type]) || in_array($post->post_status, ['trash', 'auto-draft'], true)) {
            throw new \InvalidArgumentException('Choose existing Elementor content from a supported post type.');
        }
        $raw = get_post_meta($id, '_elementor_data', true);
        if (!is_string($raw) || !is_array(json_decode($raw, true))) { throw new \RuntimeException('No Elementor content found. Import demo data first.'); }
        return $raw;
    }
    public static function fingerprint(int $id, string $raw): string {
        return hash('sha256', $raw . '|' . wp_json_encode(get_post_meta($id, '_elementor_page_settings', true)) . '|' . get_stylesheet() . '|' . wp_json_encode(get_option('active_plugins')));
    }
    public static function scan(string $raw, string $scope = ''): array {
        $tree = json_decode($raw, true);
        if (!is_array($tree)) { throw new \InvalidArgumentException('Invalid Elementor document.'); }
        $result = ['fields' => [], 'images' => [], 'skipped' => [], 'widgets' => 0];
        self::walk($tree, [], $result, $scope, $scope === '');
        if (count($result['fields']) > 500) { throw new \RuntimeException('This page has over 500 text fragments. Select a section in Elementor first.'); }
        return $result;
    }
    private static function walk(array $nodes, array $path, array &$out, string $scope, bool $inside): void {
        foreach ($nodes as $i => $node) {
            if (!is_array($node)) { continue; }
            $p = array_merge($path, [$i]);
            $active = $inside || ($node['id'] ?? '') === $scope;
            if ($active && isset($node['widgetType'])) {
                ++$out['widgets'];
                $type = $node['widgetType']; $id = $node['id'] ?? (string) $i;
                $settings = $node['settings'] ?? [];
                if (!is_array($settings)) { $settings = []; }
                $widget = class_exists('Elementor\\Plugin') ? \Elementor\Plugin::$instance->widgets_manager->get_widget_types($type) : null;
                $specs = self::specs($type, $widget);
                if (!$specs) { $out['skipped'][] = $type . ' #' . $id . ': unsupported widget or content source'; }
                else {
                    $controls = $widget ? $widget->get_controls() : null;
                    $fields_before = count($out['fields']);
                    foreach ($specs as $spec) {
                        if ($type === 'pxl_heading' && $spec === 'title' && ($settings['source_type'] ?? 'text') !== 'text') {
                            $out['skipped'][] = $type . ' #' . $id . ': dynamic page title'; continue;
                        }
                        $parts = explode('.', $spec);
                        $root = $parts[0];
                        if (!empty($settings['__dynamic__'][$root])) { $out['skipped'][] = $type . ': dynamic ' . $root; continue; }
                        if (isset($controls[$root]) && !self::condition_active($controls[$root], $settings, $controls)) { continue; }
                        if (count($parts) === 3) {
                            foreach (($settings[$root] ?? []) as $row => $value) {
                                if (!is_array($value) || !empty($value['__dynamic__'][$parts[2]])) { continue; }
                                $control = $controls[$root]['fields'][$parts[2]] ?? null;
                                if ($controls !== null && !in_array($control['type'] ?? '', ['text', 'textarea', 'wysiwyg'], true)) { continue; }
                                if (is_array($control) && !self::condition_active($control, $value, $controls[$root]['fields'] ?? [])) { continue; }
                                self::field($value[$parts[2]] ?? '', array_merge($p, ['settings', $root, $row, $parts[2]]), $type, $id, $root . ' ' . ($row + 1) . ' / ' . $parts[2], $out);
                            }
                        } else {
                            if ($controls !== null && !in_array($controls[$root]['type'] ?? '', ['text', 'textarea', 'wysiwyg'], true)) { continue; }
                            self::field($settings[$root] ?? '', array_merge($p, ['settings', $root]), $type, $id, $root, $out);
                        }
                    }
                    if (count($out['fields']) === $fields_before && array_key_exists($type, self::mapping()) === false) {
                        $out['skipped'][] = $type . ' #' . $id . ': no editable text found in active widget settings';
                    }
                    if (in_array($type, ['image', 'pxl_image'], true) && empty($settings['__dynamic__']['image']) && ($settings['source_type'] ?? 's_img') === 's_img' && isset($settings['image']['url'])) {
                        $out['images'][] = ['id' => hash('sha256', wp_json_encode($p)), 'widget' => $type, 'element' => $id,
                            'path' => array_merge($p, ['settings', 'image']), 'value' => $settings['image']];
                    }
                }
            }
            if (!empty($node['elements'])) { self::walk($node['elements'], array_merge($p, ['elements']), $out, $scope, $active); }
        }
        $out['skipped'] = array_values(array_unique($out['skipped']));
    }
    private static function tokens(string $value): array {
        // Preserve all markup, shortcode attributes and template expressions byte-for-byte.
        return preg_split('/(<!--.*?-->|<(?:[^"\'<>]|"[^"]*"|\'[^\']*\')*>|\[(?:[^\]"\']|"[^"]*"|\'[^\']*\')*\]|\{\{.*?\}\})/su', $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$value];
    }
    public static function field($value, array $path, string $widget, string $element, string $label, array &$out): void {
        if (!is_string($value) || !trim($value)) { return; }
        if (preg_match('/<(script|style|iframe|textarea)\b/i', $value) || strlen($value) > 20000) {
            $out['skipped'][] = $widget . ' / ' . $label . ': complex or oversized content'; return;
        }
        if (str_contains($value, '[')) { $out['skipped'][] = $widget . ' / ' . $label . ': shortcode markup is preserved; review text inside shortcode attributes manually'; }
        foreach (self::tokens($value) as $segment => $text) {
            if ($segment % 2 || !trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) { continue; }
            if (!preg_match('/\p{L}/u', $text)) { continue; }
            $plain = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $out['fields'][] = ['id' => hash('sha256', wp_json_encode([$path, $segment])), 'path' => $path,
                'segment' => $segment, 'widget' => $widget, 'element' => $element, 'label' => $label,
                'before' => $plain, 'max_length' => max(40, (int) ceil(mb_strlen($plain) * 1.35))];
        }
    }
    public static function patch(string $raw, array $fields, array $changes): string {
        $tree = json_decode($raw); // Preserve empty JSON objects and arrays, not just values.
        $known = array_column($fields, null, 'id');
        if (array_diff(array_keys($changes), array_keys($known))) { throw new \InvalidArgumentException('Unknown content field. Rescan the page.'); }
        foreach ($changes as $id => $text) {
            $f = $known[$id];
            if (!is_string($text) || mb_strlen($text) > $f['max_length'] || !trim($text)) {
                throw new \InvalidArgumentException('Text is empty or exceeds the length budget for ' . $f['label'] . '.');
            }
            $target =& $tree;
            foreach ($f['path'] as $part) {
                if (is_array($target) && array_key_exists($part, $target)) { $target =& $target[$part]; }
                elseif (is_object($target) && property_exists($target, (string) $part)) { $target =& $target->{$part}; }
                else { throw new \RuntimeException('Content structure changed. Rescan the page.'); }
            }
            $tokens = self::tokens($target);
            $old = $tokens[$f['segment']];
            preg_match('/^\s*/u', $old, $leading); preg_match('/\s*$/u', $old, $trailing);
            // Square brackets and braces cannot introduce shortcodes/dynamic expressions.
            $safe = str_replace(['[', ']', '{', '}'], ['&#91;', '&#93;', '&#123;', '&#125;'], esc_html(trim($text)));
            $tokens[$f['segment']] = $leading[0] . $safe . $trailing[0];
            $target = implode('', $tokens);
            unset($target);
        }
        return wp_json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public static function replace_image(string $raw, array $field, int $attachment): string {
        if (!wp_attachment_is_image($attachment)) { throw new \InvalidArgumentException('Choose an image from Media Library.'); }
        $tree = json_decode($raw); $target =& $tree;
        foreach ($field['path'] as $part) {
            if (is_array($target)) { $target =& $target[$part]; } else { $target =& $target->{$part}; }
        }
        if (!is_object($target)) { throw new \RuntimeException('Invalid image field.'); }
        $target->id = $attachment; $target->url = wp_get_attachment_url($attachment);
        unset($target);
        return wp_json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public static function write(int $id, string $before, string $after): void {
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($id)) { throw new \RuntimeException('Another user is editing this page. Try again after they finish.'); }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data'", $id));
        if (count($rows) !== 1 || $rows[0]->meta_value !== $before) { throw new \RuntimeException('This page has changed. Rescan before applying.'); }
        // Atomic compare-and-swap avoids overwriting a simultaneous Elementor save.
        $changed = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND BINARY meta_value=BINARY %s", $after, $rows[0]->meta_id, $before));
        if ($changed !== 1) { throw new \RuntimeException('The page changed or the database could not save. No changes applied.'); }
        wp_cache_delete($id, 'post_meta');
        delete_post_meta($id, '_elementor_element_cache');
        if (class_exists('Elementor\\Core\\Files\\CSS\\Post')) { \Elementor\Core\Files\CSS\Post::create($id)->delete(); }
        if (class_exists('Elementor\\Plugin')) { \Elementor\Plugin::$instance->db->save_plain_text($id); }
        do_action('ctai/content_applied', $id);
    }
}
