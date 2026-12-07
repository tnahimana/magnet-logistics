<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

final class Admin {
    private static $hook = '';
    private static $theme_menu = false;
    public static function menu(): void {
        global $menu;
        foreach ((array) $menu as $item) { if (($item[2] ?? '') === 'pxlart') { self::$theme_menu = true; break; } }
        self::$hook = self::$theme_menu
            ? add_submenu_page('pxlart', 'CaseThemes AI', 'CaseThemes AI', 'manage_options', 'casethemes-ai', [self::class, 'render'])
            : add_menu_page('CaseThemes AI', 'CaseThemes AI', 'manage_options', 'casethemes-ai', [self::class, 'render'], 'dashicons-superhero-alt', 59);
    }
    public static function assets(string $hook): void {
        if (current_user_can('manage_options') && self::$theme_menu && in_array(sanitize_key($_GET['page'] ?? ''), ['pxlart', 'pxlart-plugins', 'pxlart-import-demos'], true)) {
            wp_enqueue_script('ctai-dashboard-link', CTAI_URL . 'assets/dashboard.js', [], (string) filemtime(CTAI_DIR . 'assets/dashboard.js'), true);
            wp_enqueue_style('ctai-dashboard-link', CTAI_URL . 'assets/dashboard.css', [], (string) filemtime(CTAI_DIR . 'assets/dashboard.css'));
            wp_localize_script('ctai-dashboard-link', 'ctaiDashboard', ['url' => admin_url('admin.php?page=casethemes-ai')]);
        }
        if ($hook !== self::$hook) { return; }
        wp_enqueue_style('ctai-admin', CTAI_URL . 'assets/admin.css', [], (string) filemtime(CTAI_DIR . 'assets/admin.css'));
        wp_enqueue_script('ctai-admin', CTAI_URL . 'assets/admin.js', [], (string) filemtime(CTAI_DIR . 'assets/admin.js'), true);
        wp_enqueue_media();
        wp_localize_script('ctai-admin', 'ctaiConfig', ['api' => esc_url_raw(rest_url('casethemes-ai/v1/')),
            'nonce' => wp_create_nonce('wp_rest'), 'version' => CTAI_VERSION, 'logo' => CTAI_URL . 'assets/case-logo.png',
            'pageId' => absint($_GET['page_id'] ?? 0), 'scope' => sanitize_key($_GET['scope'] ?? ''),
            'embedded' => !empty($_GET['ctai_embed']), 'themeDashboard' => self::$theme_menu ? admin_url('admin.php?page=pxlart') : '']);
        if (!empty($_GET['ctai_embed'])) {
            wp_add_inline_style('ctai-admin', '#adminmenumain,#wpadminbar,#wpfooter{display:none!important}#wpcontent,#wpfooter{margin-left:0!important}html.wp-toolbar{padding-top:0!important}#wpbody-content{padding-bottom:0!important}');
        }
    }
    public static function render(): void {
        if (!current_user_can('manage_options')) { return; }
        echo '<div id="ctai-app" class="ctai-app"><div class="ctai-loading">Loading CaseThemes AI…</div></div><noscript>Enable JavaScript to use CaseThemes AI.</noscript>';
    }
    public static function row_action(array $actions, $post): array {
        if (current_user_can('manage_options') && isset(Content::post_types()[$post->post_type]) && current_user_can('edit_post', $post->ID) && get_post_meta($post->ID, '_elementor_data', true)) {
            $actions['ctai'] = '<a href="' . esc_url(admin_url('admin.php?page=casethemes-ai&page_id=' . $post->ID)) . '">Personalize with AI</a>';
        }
        return $actions;
    }
    public static function editor_assets(): void {
        if (!current_user_can('manage_options')) { return; }
        wp_enqueue_style('ctai-editor', CTAI_URL . 'assets/editor.css', [], (string) filemtime(CTAI_DIR . 'assets/editor.css'));
        wp_enqueue_script('ctai-editor', CTAI_URL . 'assets/editor.js', ['jquery', 'elementor-editor'], (string) filemtime(CTAI_DIR . 'assets/editor.js'), true);
        wp_localize_script('ctai-editor', 'ctaiEditor', ['url' => admin_url('admin.php?page=casethemes-ai&ctai_embed=1')]);
    }
    public static function editor_controls($element, string $section, array $args): void {
        if (!current_user_can('manage_options') || $section === 'ctai_tools') { return; }
        $name = $element->get_name();
        if (!array_key_exists($name, Content::mapping()) && !in_array($name, ['section', 'container'], true)) { return; }
        static $seen = [];
        $key = spl_object_id($element);
        if (isset($seen[$key])) { return; }
        $seen[$key] = true;
        $element->start_controls_section('ctai_tools', ['label' => 'CaseThemes AI', 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
        $element->add_control('ctai_launch', ['type' => \Elementor\Controls_Manager::RAW_HTML,
            'raw' => '<p>Personalize saved content while preserving your design. Save pending Elementor edits first.</p><button type="button" class="ctai-editor-launch">Personalize with AI ↗</button>']);
        $element->end_controls_section();
    }
    public static function notice(): void {
        if (!current_user_can('manage_options') || ($_GET['page'] ?? '') !== 'casethemes-ai') { return; }
        if (!did_action('elementor/loaded')) {
            echo '<div class="notice notice-warning"><p>CaseThemes AI: activate Elementor and import your theme demo before personalizing pages.</p></div>';
        }
    }
}
