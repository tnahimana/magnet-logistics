<?php
/**
 * Plugin Name: CaseThemes AI
 * Description: Personalize imported Elementor demos with your own AI provider. Review changes, preserve design and restore content.
 * Version: 1.0.0
 * Author: CaseThemes
 * Author URI: https://casethemes.net
 * Text Domain: casethemes-ai
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 */
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }
define('CTAI_VERSION', '1.0.0');
define('CTAI_DIR', plugin_dir_path(__FILE__));
define('CTAI_URL', plugin_dir_url(__FILE__));
foreach (['settings', 'providers', 'content', 'records', 'preview', 'rest', 'admin'] as $file) {
    require_once CTAI_DIR . 'includes/class-' . $file . '.php';
}
add_action('init', static function () {
    register_post_type('ctai_change', ['public' => false, 'show_ui' => false, 'show_in_rest' => false,
        'rewrite' => false, 'supports' => ['title', 'author'], 'can_export' => false]);
});
add_action('init', [Preview::class, 'boot'], 99);
add_action('rest_api_init', [Rest::class, 'register']);
add_action('admin_menu', [Admin::class, 'menu'], 100);
add_action('admin_enqueue_scripts', [Admin::class, 'assets']);
add_filter('post_row_actions', [Admin::class, 'row_action'], 10, 2);
add_filter('page_row_actions', [Admin::class, 'row_action'], 10, 2);
add_action('elementor/editor/after_enqueue_scripts', [Admin::class, 'editor_assets']);
add_action('elementor/element/after_section_end', [Admin::class, 'editor_controls'], 20, 3);
add_action('admin_notices', [Admin::class, 'notice']);
