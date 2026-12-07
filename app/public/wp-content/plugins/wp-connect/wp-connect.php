<?php
/**
 * Plugin Name:       WP-Connect
 * Description:       Connect Claude, ChatGPT, Codex, Gemini and other AI agents to your WordPress site through MCP. Choose Full Access, Abilities, or AI Agent mode, and watch every ability get rated and improved over time.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Darrel Wilson
 * License:           GPL-2.0-or-later
 * Text Domain:       wp-connect
 */

defined( 'ABSPATH' ) || exit;

define( 'WPC_VERSION', '1.3.0' );
define( 'WPC_DB_VERSION', '3' );
define( 'WPC_FILE', __FILE__ );
define( 'WPC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPC_URL', plugin_dir_url( __FILE__ ) );

require_once WPC_DIR . 'includes/class-wpc-plugin.php';
require_once WPC_DIR . 'includes/class-wpc-backups.php';
require_once WPC_DIR . 'includes/class-wpc-verify.php';
require_once WPC_DIR . 'includes/class-wpc-abilities.php';
require_once WPC_DIR . 'includes/class-wpc-skills.php';
require_once WPC_DIR . 'includes/class-wpc-oauth.php';
require_once WPC_DIR . 'includes/class-wpc-mcp.php';
require_once WPC_DIR . 'includes/class-wpc-providers.php';
require_once WPC_DIR . 'includes/class-wpc-agent.php';
require_once WPC_DIR . 'includes/class-wpc-admin.php';

register_activation_hook( __FILE__, array( 'WPC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPC_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'WPC_Plugin', 'boot' ) );
