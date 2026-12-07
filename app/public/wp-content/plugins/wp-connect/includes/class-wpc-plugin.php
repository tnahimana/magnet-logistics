<?php
defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap, settings and database tables.
 */
class WPC_Plugin {

	const OPTION = 'wpc_settings';

	public static function boot() {
		if ( get_option( 'wpc_db_version' ) !== WPC_DB_VERSION ) {
			self::install_tables();
		}
		self::migrate_keys();
		WPC_Verify::init();
		WPC_OAuth::init();
		WPC_MCP::init();
		WPC_Agent::init();
		if ( is_admin() ) {
			WPC_Admin::init();
		}
	}

	public static function activate() {
		self::install_tables();
		if ( ! get_option( self::OPTION ) ) {
			update_option( self::OPTION, self::defaults(), false );
		}
		if ( ! wp_next_scheduled( 'wpc_agent_scheduler' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'wpc_agent_scheduler' );
		}
		if ( ! wp_next_scheduled( 'wpc_daily_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'wpc_daily_cleanup' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wpc_agent_scheduler' );
		wp_clear_scheduled_hook( 'wpc_daily_cleanup' );
		wp_clear_scheduled_hook( 'wpc_agent_tick' );
	}

	public static function defaults() {
		return array(
			'mode'              => 'abilities', // full | abilities | agent
			'allow_publish'     => false,
			'api_key'           => '', // Legacy single Anthropic key, moved into keys[anthropic].
			'provider'          => 'anthropic', // Which AI runs agent jobs.
			'keys'              => array(), // provider => encrypted key
			'models'            => array(), // provider => model id
			'custom_base_url'   => '',
			'wpscan_token'      => '',
			'model'             => 'claude-sonnet-5-5', // Legacy, moved into models[anthropic].
			'agent_max_steps'   => 25,
			'email_on_done'     => true,
			'disabled'          => array(), // ability names turned off by the owner
			'tuning'            => array(), // name => array( notes, needs_approval )
			'delete_on_uninstall' => false,
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	public static function set( $key, $value ) {
		$s         = self::settings();
		$s[ $key ] = $value;
		update_option( self::OPTION, $s, false );
	}

	public static function mode() {
		$mode = self::get( 'mode' );
		if ( 'agent' === $mode && ! WPC_Providers::ready( WPC_Providers::active() ) ) {
			return 'abilities'; // Agent mode cannot run without a key.
		}
		return in_array( $mode, array( 'full', 'abilities', 'agent' ), true ) ? $mode : 'abilities';
	}

	public static function mode_label( $mode = null ) {
		$mode   = $mode ? $mode : self::mode();
		$labels = array(
			'full'      => 'Full Access',
			'abilities' => 'Abilities',
			'agent'     => 'AI Agent',
		);
		return isset( $labels[ $mode ] ) ? $labels[ $mode ] : 'Abilities';
	}

	/* ---------- API keys, stored encrypted, one per provider ---------- */

	private static function crypt_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'wp-connect', true );
	}

	private static function encrypt( $plain ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv  = random_bytes( 16 );
			$enc = openssl_encrypt( $plain, 'aes-256-cbc', self::crypt_key(), OPENSSL_RAW_DATA, $iv );
			return 'enc:' . base64_encode( $iv . $enc );
		}
		return 'raw:' . base64_encode( $plain );
	}

	private static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$bin = base64_decode( substr( $stored, 4 ) );
			$out = openssl_decrypt( substr( $bin, 16 ), 'aes-256-cbc', self::crypt_key(), OPENSSL_RAW_DATA, substr( $bin, 0, 16 ) );
			return false === $out ? '' : $out;
		}
		if ( 0 === strpos( $stored, 'raw:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ) );
		}
		return '';
	}

	/** 1.2 kept one Anthropic key and model; move them into the per-provider slots. */
	private static function migrate_keys() {
		$s = self::settings();
		if ( '' === (string) $s['api_key'] ) {
			return;
		}
		$keys   = (array) $s['keys'];
		$models = (array) $s['models'];
		if ( empty( $keys['anthropic'] ) ) {
			$keys['anthropic'] = $s['api_key'];
		}
		if ( empty( $models['anthropic'] ) && ! empty( $s['model'] ) ) {
			$models['anthropic'] = $s['model'];
		}
		$s['keys']    = $keys;
		$s['models']  = $models;
		$s['api_key'] = '';
		update_option( self::OPTION, $s, false );
	}

	public static function save_provider_key( $provider, $plain ) {
		$keys = (array) self::get( 'keys' );
		$enc  = self::encrypt( $plain );
		if ( '' === $enc ) {
			unset( $keys[ $provider ] );
		} else {
			$keys[ $provider ] = $enc;
		}
		self::set( 'keys', $keys );
	}

	public static function provider_key( $provider ) {
		$keys = (array) self::get( 'keys' );
		return isset( $keys[ $provider ] ) ? self::decrypt( $keys[ $provider ] ) : '';
	}

	public static function key_hint( $provider ) {
		$key = self::provider_key( $provider );
		if ( '' === $key ) {
			return '';
		}
		return strlen( $key ) > 14 ? substr( $key, 0, 6 ) . '••••' . substr( $key, -4 ) : '••••' . substr( $key, -2 );
	}

	/** The active provider's key. */
	public static function api_key() {
		return self::provider_key( WPC_Providers::active() );
	}

	public static function api_key_hint() {
		return self::key_hint( WPC_Providers::active() );
	}

	/* ---------- Tables ---------- */

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'wpc_' . $name;
	}

	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$sql = array();

		$sql[] = 'CREATE TABLE ' . self::table( 'runs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ability varchar(80) NOT NULL,
			ability_version int(11) NOT NULL DEFAULT 1,
			source varchar(20) NOT NULL DEFAULT 'chat',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			task_id bigint(20) unsigned NOT NULL DEFAULT 0,
			input longtext NULL,
			output longtext NULL,
			success tinyint(1) NOT NULL DEFAULT 0,
			verified tinyint(1) NULL,
			error text NULL,
			duration_ms int(11) NOT NULL DEFAULT 0,
			feedback tinyint(2) NULL,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ability (ability),
			KEY created (created)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'backups' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(40) NOT NULL,
			target varchar(191) NOT NULL DEFAULT '',
			label varchar(255) NOT NULL DEFAULT '',
			data longtext NULL,
			undone tinyint(1) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY run_id (run_id)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'tokens' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			type varchar(10) NOT NULL,
			client_id varchar(80) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			expires datetime NOT NULL,
			last_used datetime NULL,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY token_hash (token_hash)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'custom' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(80) NOT NULL,
			version int(11) NOT NULL DEFAULT 1,
			label varchar(191) NOT NULL DEFAULT '',
			description text NULL,
			category varchar(40) NOT NULL DEFAULT 'custom',
			input_schema longtext NULL,
			code longtext NULL,
			code_hash char(64) NOT NULL DEFAULT '',
			writes tinyint(1) NOT NULL DEFAULT 0,
			risky tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			change_note text NULL,
			created datetime NOT NULL,
			approved datetime NULL,
			PRIMARY KEY  (id),
			KEY name (name)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'tasks' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			prompt text NOT NULL,
			provider varchar(40) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'queued',
			recurrence varchar(10) NOT NULL DEFAULT 'once',
			run_at datetime NULL,
			messages longtext NULL,
			pending longtext NULL,
			log longtext NULL,
			result longtext NULL,
			steps int(11) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'lessons' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			topic varchar(80) NOT NULL,
			lesson text NOT NULL,
			source varchar(20) NOT NULL DEFAULT 'claude',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY topic (topic)
		) $c;";

		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
		update_option( 'wpc_db_version', WPC_DB_VERSION, false );
	}

	public static function now() {
		return current_time( 'mysql', true );
	}
}

add_action(
	'wpc_daily_cleanup',
	function () {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . WPC_Plugin::table( 'tokens' ) . ' WHERE expires < %s', WPC_Plugin::now() ) );
		// Keep the run log from growing forever: drop runs older than 120 days.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . WPC_Plugin::table( 'runs' ) . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ) ) );
	}
);
