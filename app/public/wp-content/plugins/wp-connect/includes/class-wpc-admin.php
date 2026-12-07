<?php
defined( 'ABSPATH' ) || exit;

/**
 * The WP-Connect dashboard.
 */
class WPC_Admin {

	const SLUG = 'wp-connect';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_wpc_action', array( __CLASS__, 'action' ) );
		add_action( 'wp_ajax_wpc_poll', array( __CLASS__, 'ajax_poll' ) );
		add_action( 'wp_ajax_wpc_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'wp_ajax_wpc_feedback', array( __CLASS__, 'ajax_feedback' ) );
		add_action( 'wp_ajax_wpc_models', array( __CLASS__, 'ajax_models' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPC_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Dashboard</a>' );
		return $links;
	}

	public static function url( $tab = 'overview', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	public static function attention_count() {
		global $wpdb;
		$pending = count( WPC_Abilities::custom_rows( 'pending' ) );
		$waiting = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . WPC_Plugin::table( 'tasks' ) . " WHERE status = 'needs_approval'" );
		return $pending + $waiting;
	}

	public static function menu() {
		$n     = self::attention_count();
		$label = 'WP-Connect' . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		$icon  = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M7 3a4 4 0 0 0-4 4v1h2V7a2 2 0 0 1 4 0v2h2V7a4 4 0 0 0-4-4Zm6 14a4 4 0 0 0 4-4v-1h-2v1a2 2 0 0 1-4 0v-2H9v2a4 4 0 0 0 4 4Zm-4-9h2v4H9Z"/></svg>' );
		add_menu_page( 'WP-Connect', $label, 'manage_options', self::SLUG, array( __CLASS__, 'render' ), $icon, 3 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpc-admin', WPC_URL . 'assets/admin.css', array(), WPC_VERSION );
		wp_enqueue_script( 'wpc-admin', WPC_URL . 'assets/admin.js', array(), WPC_VERSION, true );
		wp_localize_script(
			'wpc-admin',
			'WPC',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpc_ajax' ),
			)
		);
	}

	/* ---------- Notices ---------- */

	private static function notice( $text, $type = 'ok' ) {
		set_transient( 'wpc_notice_' . get_current_user_id(), array( 'text' => $text, 'type' => $type ), 60 );
	}

	private static function show_notice() {
		$n = get_transient( 'wpc_notice_' . get_current_user_id() );
		if ( $n ) {
			delete_transient( 'wpc_notice_' . get_current_user_id() );
			echo '<div class="wpc-toast is-' . esc_attr( $n['type'] ) . '" role="status">' . esc_html( $n['text'] ) . '</div>';
		}
	}

	/* ---------- Form actions ---------- */

	private static function field( $k, $default = '' ) {
		return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : $default; // phpcs:ignore -- sanitized per use.
	}

	public static function action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'wpc_admin' );
		$do   = sanitize_key( self::field( 'do' ) );
		$back = esc_url_raw( self::field( 'back', self::url() ) );

		switch ( $do ) {
			case 'set_mode':
				$mode = sanitize_key( self::field( 'mode' ) );
				if ( 'agent' === $mode && ! WPC_Providers::ready( WPC_Providers::active() ) ) {
					self::notice( 'Pick an AI provider and add its API key below to turn on AI Agent mode.', 'warn' );
					$back = self::url( 'settings', array( 'need' => 'key' ) );
					break;
				}
				if ( in_array( $mode, array( 'full', 'abilities', 'agent' ), true ) ) {
					WPC_Plugin::set( 'mode', $mode );
					self::notice( WPC_Plugin::mode_label( $mode ) . ' mode is on. Reconnect or refresh tools in Claude to see the change.' );
				}
				break;

			case 'tune':
				$name   = sanitize_key( self::field( 'name' ) );
				$tuning = (array) WPC_Plugin::get( 'tuning' );
				$appr   = sanitize_key( self::field( 'needs_approval', 'default' ) );
				$tuning[ $name ] = array(
					'notes'          => mb_substr( sanitize_textarea_field( self::field( 'notes' ) ), 0, 1500 ),
					'needs_approval' => 'default' === $appr ? null : ( 'yes' === $appr ),
				);
				WPC_Plugin::set( 'tuning', $tuning );
				self::notice( 'Saved. Claude sees your instructions in this ability\'s description from now on.' );
				break;

			case 'approve_custom':
				WPC_Abilities::approve( (int) self::field( 'id' ) ) ? self::notice( 'Approved. The ability is live.' ) : self::notice( 'Could not approve that version.', 'warn' );
				break;

			case 'reject_custom':
				WPC_Abilities::reject( (int) self::field( 'id' ) );
				self::notice( 'Rejected. It will not be used.' );
				break;

			case 'restore_version':
				WPC_Abilities::restore_version( (int) self::field( 'id' ) ) ? self::notice( 'Rolled back to that version.' ) : self::notice( 'Could not restore that version.', 'warn' );
				break;

			case 'delete_custom':
				WPC_Abilities::delete_custom( sanitize_key( self::field( 'name' ) ) );
				self::notice( 'Ability deleted.' );
				break;

			case 'undo_run':
				$r = WPC_Backups::undo_run( (int) self::field( 'run_id' ) );
				is_wp_error( $r ) ? self::notice( 'Undo failed: ' . $r->get_error_message(), 'warn' ) : self::notice( $r );
				break;

			case 'add_lesson':
				WPC_Abilities::add_lesson( sanitize_key( self::field( 'topic' ) ), self::field( 'lesson' ), 'owner' ) ? self::notice( 'Lesson saved.' ) : self::notice( 'Lesson was empty.', 'warn' );
				break;

			case 'edit_lesson':
				global $wpdb;
				$text = mb_substr( trim( sanitize_textarea_field( self::field( 'lesson' ) ) ), 0, 300 );
				if ( '' === $text ) {
					$wpdb->delete( WPC_Plugin::table( 'lessons' ), array( 'id' => (int) self::field( 'id' ) ) );
					self::notice( 'Lesson deleted.' );
				} else {
					$wpdb->update( WPC_Plugin::table( 'lessons' ), array( 'lesson' => $text ), array( 'id' => (int) self::field( 'id' ) ) );
					self::notice( 'Lesson updated.' );
				}
				break;

			case 'delete_lesson':
				global $wpdb;
				$wpdb->delete( WPC_Plugin::table( 'lessons' ), array( 'id' => (int) self::field( 'id' ) ) );
				self::notice( 'Lesson deleted.' );
				break;

			case 'save_settings':
				WPC_Plugin::set( 'allow_publish', (bool) self::field( 'allow_publish' ) );
				WPC_Plugin::set( 'email_on_done', (bool) self::field( 'email_on_done' ) );
				WPC_Plugin::set( 'delete_on_uninstall', (bool) self::field( 'delete_on_uninstall' ) );
				WPC_Plugin::set( 'agent_max_steps', max( 3, min( 100, (int) self::field( 'agent_max_steps', 25 ) ) ) );
				$wpscan = trim( sanitize_text_field( self::field( 'wpscan_token' ) ) );
				if ( '' !== $wpscan ) {
					WPC_Plugin::set( 'wpscan_token', 'remove' === $wpscan ? '' : $wpscan );
				}
				self::notice( 'Settings saved.' );
				break;

			case 'save_provider':
				$pid = sanitize_key( self::field( 'provider' ) );
				$p   = WPC_Providers::get( $pid );
				if ( ! $p ) {
					break;
				}
				$back   = self::url( 'settings' ) . '#provider-' . $pid;
				$models = (array) WPC_Plugin::get( 'models' );
				$model  = trim( sanitize_text_field( self::field( 'model' ) ) );
				if ( '' !== $model ) {
					$models[ $pid ] = $model;
				} else {
					unset( $models[ $pid ] );
				}
				WPC_Plugin::set( 'models', $models );
				if ( 'custom' === $pid ) {
					WPC_Plugin::set( 'custom_base_url', esc_url_raw( trim( (string) self::field( 'base_url' ) ) ) );
				}
				$key = trim( (string) self::field( 'api_key' ) );
				if ( '' !== $key ) {
					WPC_Plugin::save_provider_key( $pid, $key );
				}
				if ( self::field( 'make_active' ) ) {
					WPC_Plugin::set( 'provider', $pid );
				}
				if ( '' !== $key || ( 'custom' === $pid && WPC_Providers::ready( $pid ) ) ) {
					$test = WPC_Providers::test( $pid );
					if ( is_wp_error( $test ) ) {
						self::notice( $p['short'] . ' saved, but the test failed: ' . $test->get_error_message(), 'warn' );
						break;
					}
					self::notice( $p['short'] . ' saved. The key works with ' . WPC_Providers::model( $pid ) . '.' );
					break;
				}
				self::notice( $p['short'] . ' saved.' );
				break;

			case 'use_provider':
				$pid = sanitize_key( self::field( 'provider' ) );
				if ( ! WPC_Providers::ready( $pid ) ) {
					self::notice( 'Add a key for that provider first.', 'warn' );
					break;
				}
				WPC_Plugin::set( 'provider', $pid );
				self::notice( 'AI Agent jobs now run on ' . WPC_Providers::label( $pid, true ) . '.' );
				break;

			case 'remove_key':
				$pid = sanitize_key( self::field( 'provider', WPC_Providers::active() ) );
				WPC_Plugin::save_provider_key( $pid, '' );
				if ( 'custom' === $pid ) {
					WPC_Plugin::set( 'custom_base_url', '' );
				}
				$off = $pid === WPC_Providers::active() && 'agent' === WPC_Plugin::get( 'mode' );
				if ( $off ) {
					WPC_Plugin::set( 'mode', 'abilities' );
				}
				self::notice( WPC_Providers::label( $pid ) . ' key removed.' . ( $off ? ' AI Agent mode is off until you pick another provider.' : '' ) );
				$back = self::url( 'settings' ) . '#provider-' . $pid;
				break;

			case 'test_key':
				$pid  = sanitize_key( self::field( 'provider', WPC_Providers::active() ) );
				$test = WPC_Providers::test( $pid );
				is_wp_error( $test ) ? self::notice( $test->get_error_message(), 'warn' ) : self::notice( WPC_Providers::label( $pid ) . ' works with ' . WPC_Providers::model( $pid ) . '.' );
				$back = self::url( 'settings' ) . '#provider-' . $pid;
				break;

			case 'create_task':
				$prompt = trim( sanitize_textarea_field( self::field( 'prompt' ) ) );
				if ( '' === $prompt ) {
					self::notice( 'Tell the agent what to do first.', 'warn' );
					break;
				}
				if ( ! WPC_Agent::enabled() ) {
					self::notice( 'Turn on AI Agent mode first.', 'warn' );
					break;
				}
				$id   = WPC_Agent::create( $prompt, sanitize_key( self::field( 'recurrence', 'once' ) ) );
				$back = self::url( 'agent', array( 'task' => $id ) );
				self::notice( 'Job started. You can leave this page; it keeps running.' );
				break;

			case 'approve_task':
			case 'decline_task':
				WPC_Agent::resolve( (int) self::field( 'id' ), 'approve_task' === $do );
				self::notice( 'approve_task' === $do ? 'Approved. The agent is carrying on.' : 'Declined. The agent will carry on without it.' );
				break;

			case 'cancel_task':
				WPC_Agent::cancel( (int) self::field( 'id' ) );
				self::notice( 'Job cancelled.' );
				break;

			case 'disconnect':
				WPC_OAuth::delete_client_tokens( sanitize_text_field( self::field( 'client_id' ) ) );
				self::notice( 'Disconnected.' );
				break;

			case 'disconnect_all':
				global $wpdb;
				$wpdb->query( 'DELETE FROM ' . WPC_Plugin::table( 'tokens' ) );
				delete_option( WPC_OAuth::CLIENTS );
				self::notice( 'All AI app connections were removed.' );
				break;

			case 'app_password':
				if ( ! wp_is_application_passwords_available() ) {
					self::notice( 'Application passwords are turned off on this site (they need HTTPS).', 'warn' );
					break;
				}
				$created = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'WP-Connect (AI apps) ' . gmdate( 'Y-m-d' ) ) );
				if ( is_wp_error( $created ) ) {
					self::notice( $created->get_error_message(), 'warn' );
					break;
				}
				set_transient( 'wpc_new_app_pw_' . get_current_user_id(), $created[0], 300 );
				$back = self::url( 'connect' ) . '#app-password';
				break;

			case 'self_test':
				set_transient( 'wpc_selftest_' . get_current_user_id(), self::self_test(), 300 );
				$back = self::url( 'connect' ) . '#test';
				break;

			case 'skill_mode':
				$slug = sanitize_title( self::field( 'skill' ) );
				$mode = sanitize_key( self::field( 'fix_mode' ) );
				if ( isset( WPC_Skills::fix_modes()[ $mode ] ) ) {
					WPC_Skills::set_option( $slug, 'fix_mode', $mode );
					self::notice( 'Saved.' );
				}
				break;

			case 'skill_edit':
				$slug = sanitize_title( self::field( 'skill' ) );
				$text = sanitize_textarea_field( self::field( 'instructions' ) );
				$s    = WPC_Skills::get( $slug );
				if ( $s && ! empty( $s['builtin'] ) ) {
					WPC_Skills::set_override( $slug, $text );
				} elseif ( $s ) {
					WPC_Skills::save_custom( $slug, $s['title'], self::field( 'description', $s['description'] ), $text, isset( $s['author'] ) ? $s['author'] : 'owner' );
				}
				self::notice( 'Skill instructions saved.' );
				break;

			case 'skill_reset':
				WPC_Skills::set_override( sanitize_title( self::field( 'skill' ) ), null );
				self::notice( 'Skill reset to the original instructions.' );
				break;

			case 'skill_create':
				$r = WPC_Skills::save_custom( '', self::field( 'title' ), self::field( 'description' ), self::field( 'instructions' ) );
				is_wp_error( $r ) ? self::notice( $r->get_error_message(), 'warn' ) : self::notice( 'Skill created.' );
				break;

			case 'skill_delete':
				WPC_Skills::delete_custom( sanitize_title( self::field( 'skill' ) ) );
				self::notice( 'Skill deleted.' );
				break;

			case 'run_skill':
				$slug = sanitize_title( self::field( 'skill' ) );
				if ( ! WPC_Agent::enabled() ) {
					self::notice( 'Turn on AI Agent mode to run skills from here, or ask Claude in chat.', 'warn' );
					break;
				}
				$id   = WPC_Agent::create( 'Run the "' . $slug . '" skill on this site: call wpc_skill_get with skill "' . $slug . '" and follow its steps.', sanitize_key( self::field( 'recurrence', 'once' ) ) );
				$back = self::url( 'agent', array( 'task' => $id ) );
				self::notice( 'Skill started. You can leave this page; it keeps running.' );
				break;

			case 'reset_ratings':
				global $wpdb;
				$name = sanitize_key( self::field( 'name' ) );
				if ( $name ) {
					$wpdb->delete( WPC_Plugin::table( 'runs' ), array( 'ability' => $name ) );
				} else {
					$wpdb->query( 'DELETE FROM ' . WPC_Plugin::table( 'runs' ) );
				}
				self::notice( 'Ratings reset.' );
				break;
		}
		wp_safe_redirect( $back );
		exit;
	}

	/* ---------- AJAX ---------- */

	public static function ajax_toggle() {
		check_ajax_referer( 'wpc_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		$name     = sanitize_key( wp_unslash( $_POST['name'] ?? '' ) );
		$on       = ! empty( $_POST['on'] ) && 'false' !== $_POST['on'];
		$disabled = array_values( array_diff( (array) WPC_Plugin::get( 'disabled' ), array( $name ) ) );
		if ( ! $on ) {
			$disabled[] = $name;
		}
		WPC_Plugin::set( 'disabled', $disabled );
		wp_send_json_success( array( 'on' => $on ) );
	}

	public static function ajax_feedback() {
		check_ajax_referer( 'wpc_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		global $wpdb;
		$run = (int) ( $_POST['run'] ?? 0 );
		$val = (int) ( $_POST['value'] ?? 0 );
		$wpdb->update( WPC_Plugin::table( 'runs' ), array( 'feedback' => $val > 0 ? 1 : ( $val < 0 ? -1 : null ) ), array( 'id' => $run ) );
		$ability = $wpdb->get_var( $wpdb->prepare( 'SELECT ability FROM ' . WPC_Plugin::table( 'runs' ) . ' WHERE id = %d', $run ) );
		$s       = WPC_Abilities::score( (string) $ability );
		wp_send_json_success( array( 'score' => $s['score'] ) );
	}

	/** Models the saved key can use, for the settings picker. */
	public static function ajax_models() {
		check_ajax_referer( 'wpc_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		$ids = WPC_Providers::list_models( sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) ) );
		if ( is_wp_error( $ids ) ) {
			wp_send_json_error( array( 'message' => $ids->get_error_message() ) );
		}
		wp_send_json_success( array( 'models' => $ids ) );
	}

	public static function ajax_poll() {
		check_ajax_referer( 'wpc_ajax' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		$id = (int) ( $_POST['task'] ?? 0 );
		// Keep the job moving even on hosts where WP-Cron is unreliable.
		WPC_Agent::maybe_tick( $id );
		$t = WPC_Agent::get( $id );
		if ( ! $t ) {
			wp_send_json_error();
		}
		ob_start();
		self::task_log( $t );
		$log = ob_get_clean();
		wp_send_json_success(
			array(
				'status' => $t->status,
				'label'  => self::status_label( $t->status ),
				'steps'  => (int) $t->steps,
				'log'    => $log,
				'result' => $t->result ? wpautop( esc_html( $t->result ) ) : '',
			)
		);
	}

	/* ---------- Connection self-test ---------- */

	private static function self_test() {
		$out   = array();
		$token = WPC_OAuth::test_token( get_current_user_id() );
		$res   = wp_remote_post(
			WPC_OAuth::mcp_url(),
			array(
				'timeout'   => 20,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json, text/event-stream',
				),
				'body'      => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list' ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			$out[] = array( false, 'MCP endpoint', 'The site could not reach itself: ' . $res->get_error_message() . '. Some hosts block this; try connecting from Claude anyway.' );
		} else {
			$code = (int) wp_remote_retrieve_response_code( $res );
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( 200 === $code && isset( $body['result']['tools'] ) ) {
				$out[] = array( true, 'MCP endpoint', 'Working. Claude will see ' . count( $body['result']['tools'] ) . ' tools.' );
			} elseif ( 401 === $code ) {
				$out[] = array( false, 'MCP endpoint', 'Your server is stripping the Authorization header. Add this line to .htaccess above the WordPress rules: RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]' );
			} else {
				$out[] = array( false, 'MCP endpoint', 'Unexpected reply (HTTP ' . $code . '). A security plugin may be blocking the REST API.' );
			}
		}
		$wk = wp_remote_get( WPC_OAuth::resource_metadata_url(), array( 'timeout' => 15, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) );
		$ok = ! is_wp_error( $wk ) && 200 === (int) wp_remote_retrieve_response_code( $wk ) && false !== strpos( (string) wp_remote_retrieve_body( $wk ), 'authorization_servers' );
		$out[] = array( $ok, 'Login discovery', $ok ? 'Claude can find the login screen.' : 'The /.well-known/ address is not reaching WordPress (often a server or CDN rule). Claude.ai login may fail; an application password still works.' );
		if ( ! is_ssl() && 0 !== strpos( home_url(), 'https://' ) ) {
			$out[] = array( false, 'HTTPS', 'Claude.ai only connects to https:// sites.' );
		} else {
			$out[] = array( true, 'HTTPS', 'Site uses HTTPS.' );
		}
		return $out;
	}

	/* ---------- Render helpers ---------- */

	private static function form_open( $do, $extra = '', $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '" ' . $extra . '>'; // phpcs:ignore
		echo '<input type="hidden" name="action" value="wpc_action"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( self::current_url() ) . '">';
		wp_nonce_field( 'wpc_admin' );
	}

	private static function current_url() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
		$args = array();
		foreach ( array( 'task', 'paged', 'ability' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) {
				$args[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) );
			}
		}
		return self::url( $tab, $args );
	}

	private static function ago( $gmt ) {
		if ( ! $gmt ) {
			return 'never';
		}
		$ts = strtotime( $gmt . ' UTC' );
		return human_time_diff( $ts, time() ) . ' ago';
	}

	public static function ring( $score, $size = 56 ) {
		$r     = 22;
		$c     = 2 * M_PI * $r;
		$pct   = null === $score ? 0 : $score / 100;
		$tone  = null === $score ? 'new' : ( $score >= 75 ? 'good' : ( $score >= 50 ? 'mid' : 'bad' ) );
		$label = null === $score ? 'New' : (string) (int) $score;
		$html  = '<div class="wpc-ring is-' . $tone . '" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px" role="img" aria-label="Rating ' . esc_attr( null === $score ? 'not rated yet' : $score . ' out of 100' ) . '">';
		$html .= '<svg viewBox="0 0 52 52"><circle class="wpc-ring-bg" cx="26" cy="26" r="' . $r . '"/>';
		$html .= '<circle class="wpc-ring-fg" cx="26" cy="26" r="' . $r . '" stroke-dasharray="' . round( $c, 2 ) . '" stroke-dashoffset="' . round( $c * ( 1 - $pct ), 2 ) . '"/></svg>';
		$html .= '<span>' . esc_html( $label ) . '</span></div>';
		return $html;
	}

	public static function status_label( $s ) {
		$map = array(
			'queued'         => 'Queued',
			'running'        => 'Working',
			'needs_approval' => 'Needs your OK',
			'done'           => 'Done',
			'failed'         => 'Failed',
			'cancelled'      => 'Cancelled',
			'scheduled'      => 'Scheduled',
		);
		return isset( $map[ $s ] ) ? $map[ $s ] : $s;
	}

	private static function icon( $name ) {
		return '<span class="dashicons ' . esc_attr( $name ) . '" aria-hidden="true"></span>';
	}

	/* ---------- Page ---------- */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
		$tabs = array(
			'overview'  => 'Overview',
			'connect'   => 'Connect',
			'abilities' => 'Abilities',
			'skills'    => 'Skills',
			'activity'  => 'Activity',
			'agent'     => 'AI Agent',
			'lessons'   => 'Lessons',
			'settings'  => 'Settings',
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		$mode      = WPC_Plugin::mode();
		$connected = WPC_OAuth::recently_connected();
		$pending   = count( WPC_Abilities::custom_rows( 'pending' ) );
		?>
		<div class="wpc">
			<header class="wpc-top">
				<div class="wpc-brand"><span class="wpc-mark" aria-hidden="true"></span><div><strong>WP-Connect</strong><small><?php echo esc_html( get_bloginfo( 'name' ) ); ?></small></div></div>
				<div class="wpc-top-pills">
					<span class="wpc-pill is-<?php echo esc_attr( $mode ); ?>"><?php echo esc_html( WPC_Plugin::mode_label() ); ?> mode</span>
					<span class="wpc-pill <?php echo $connected ? 'is-on' : 'is-off'; ?>"><i></i><?php echo $connected ? 'AI app connected' : 'Not connected yet'; ?></span>
				</div>
			</header>
			<nav class="wpc-tabs" aria-label="WP-Connect sections">
				<?php
				foreach ( $tabs as $k => $label ) {
					$badge = '';
					if ( 'abilities' === $k && $pending ) {
						$badge = '<em>' . (int) $pending . '</em>';
					}
					if ( 'agent' === $k ) {
						global $wpdb;
						$w = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . WPC_Plugin::table( 'tasks' ) . " WHERE status = 'needs_approval'" );
						$badge = $w ? '<em>' . $w . '</em>' : '';
					}
					printf(
						'<a href="%s" class="%s"%s>%s%s</a>',
						esc_url( self::url( $k ) ),
						$tab === $k ? 'is-active' : '',
						$tab === $k ? ' aria-current="page"' : '',
						esc_html( $label ),
						$badge // phpcs:ignore -- built above.
					);
				}
				?>
			</nav>
			<?php self::show_notice(); ?>
			<main class="wpc-main">
				<?php call_user_func( array( __CLASS__, 'tab_' . $tab ) ); ?>
			</main>
		</div>
		<?php
	}

	/* ---------- Overview ---------- */

	private static function tab_overview() {
		global $wpdb;
		$mode   = WPC_Plugin::mode();
		$all    = WPC_Abilities::all();
		$usable = WPC_Abilities::usable();
		$runs   = WPC_Plugin::table( 'runs' );
		$since  = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$week   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(success) AS ok FROM $runs WHERE created > %s", $since ) );
		$scores = array();
		foreach ( $usable as $a ) {
			$s = WPC_Abilities::score( $a['name'] );
			if ( null !== $s['score'] ) {
				$scores[] = $s['score'];
			}
		}
		$avg = $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : null;

		$modes = array(
			'full'      => array( 'dashicons-unlock', 'Full Access', 'Claude can do anything on the site, including running code. Fastest, but nothing stops a bad command. Code runs are logged but can\'t be undone.' ),
			'abilities' => array( 'dashicons-shield', 'Abilities', 'Claude can only use the abilities you switch on. Every change is backed up with one-click undo. Best for most sites.' ),
			'agent'     => array( 'dashicons-superhero', 'AI Agent', 'Everything in Abilities, plus the plugin runs jobs on its own with your own AI key (Claude, OpenAI/Codex, Gemini, Grok and more), no chat needed. Risky steps wait for your OK.' ),
		);
		?>
		<section class="wpc-section">
			<div class="wpc-section-head"><h2>How much can your AI do?</h2><p>Pick a mode. You can change it any time.</p></div>
			<div class="wpc-modes">
				<?php foreach ( $modes as $key => $m ) : ?>
					<?php self::form_open( 'set_mode', 'full' === $key ? 'data-confirm="Full Access lets Claude run any code on your site. Only turn this on if you trust what you ask it to do. Continue?"' : '', 'wpc-mode' . ( $mode === $key ? ' is-current' : '' ) . ' is-' . $key ); ?>
						<input type="hidden" name="mode" value="<?php echo esc_attr( $key ); ?>">
						<div class="wpc-mode-icon"><?php echo self::icon( $m[0] ); // phpcs:ignore ?></div>
						<h3><?php echo esc_html( $m[1] ); ?></h3>
						<p><?php echo esc_html( $m[2] ); ?></p>
						<?php if ( 'agent' === $key && ! WPC_Providers::ready( WPC_Providers::active() ) ) : ?>
							<span class="wpc-mode-need">Needs an API key</span>
						<?php endif; ?>
						<?php if ( $mode === $key ) : ?>
							<span class="wpc-mode-on">Current mode</span>
						<?php else : ?>
							<button class="wpc-btn is-ghost">Switch to <?php echo esc_html( $m[1] ); ?></button>
						<?php endif; ?>
					</form>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="wpc-stats">
			<div class="wpc-stat"><span>Abilities on</span><strong><?php echo count( $usable ); ?><small>/<?php echo count( $all ); ?></small></strong></div>
			<div class="wpc-stat"><span>Average rating</span><strong><?php echo null === $avg ? '—' : (int) $avg; ?><small><?php echo null === $avg ? '' : '/100'; ?></small></strong></div>
			<div class="wpc-stat"><span>Actions this week</span><strong><?php echo (int) $week->n; ?></strong></div>
			<div class="wpc-stat"><span>Success this week</span><strong><?php echo $week->n ? (int) round( $week->ok / $week->n * 100 ) . '<small>%</small>' : '—'; ?></strong></div>
		</section>

		<div class="wpc-grid-2">
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Recent activity</h3><a href="<?php echo esc_url( self::url( 'activity' ) ); ?>">See all</a></div>
				<?php self::runs_list( 8, true ); ?>
			</section>
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Needs attention</h3></div>
				<?php
				$items = array();
				foreach ( WPC_Abilities::custom_rows( 'pending' ) as $row ) {
					$items[] = '<a href="' . esc_url( self::url( 'abilities' ) . '#pending' ) . '"><b>Review new ability</b> ' . esc_html( $row->label ) . ' (v' . (int) $row->version . ')</a>';
				}
				foreach ( WPC_Agent::recent( 50 ) as $t ) {
					if ( 'needs_approval' === $t->status ) {
						$items[] = '<a href="' . esc_url( self::url( 'agent', array( 'task' => $t->id ) ) ) . '"><b>Agent needs your OK</b> ' . esc_html( wp_trim_words( $t->prompt, 10 ) ) . '</a>';
					}
				}
				foreach ( $usable as $a ) {
					$s = WPC_Abilities::score( $a['name'] );
					if ( null !== $s['score'] && $s['score'] < 60 ) {
						$items[] = '<a href="' . esc_url( self::url( 'abilities', array( 'ability' => $a['name'] ) ) . '#ability-' . $a['name'] ) . '"><b>Low rating ' . (int) $s['score'] . '</b> ' . esc_html( $a['label'] ) . '</a>';
					}
				}
				if ( ! WPC_OAuth::recently_connected() ) {
					$items[] = '<a href="' . esc_url( self::url( 'connect' ) ) . '"><b>Connect your AI</b> Claude, ChatGPT, Codex and more. Takes about a minute</a>';
				}
				if ( $items ) {
					echo '<ul class="wpc-attn">';
					foreach ( $items as $i ) {
						echo '<li>' . $i . '</li>'; // phpcs:ignore -- escaped above.
					}
					echo '</ul>';
				} else {
					echo '<p class="wpc-empty">All good. Nothing needs you right now.</p>';
				}
				?>
			</section>
		</div>
		<?php
	}

	/* ---------- Connect ---------- */

	private static function tab_connect() {
		$url  = WPC_OAuth::mcp_url();
		$pw   = get_transient( 'wpc_new_app_pw_' . get_current_user_id() );
		$test = get_transient( 'wpc_selftest_' . get_current_user_id() );
		$user = wp_get_current_user();
		?>
		<div class="wpc-grid-2">
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Apps with a login screen (Claude, ChatGPT…)</h3></div>
				<p>Your site's connection address:</p>
				<div class="wpc-copy"><code><?php echo esc_html( $url ); ?></code><button type="button" class="wpc-btn is-small" data-copy="<?php echo esc_attr( $url ); ?>">Copy</button></div>
				<ol class="wpc-steps">
					<li><b>Claude</b> (claude.ai, desktop, mobile): <b>Settings → Connectors → Add custom connector</b>.<br><b>ChatGPT</b>: <b>Settings → Apps &amp; Connectors → Advanced → Developer mode</b>, then <b>Create</b> a connector.<br>Other apps: look for "add MCP server" or "custom connector".</li>
					<li>Name it (e.g. <i><?php echo esc_html( get_bloginfo( 'name' ) ); ?></i>) and paste the address above. Choose OAuth if asked.</li>
					<li>Click <b>Connect</b>. You'll be sent to this site to log in and click <b>Allow</b>.</li>
					<li>Start a chat and ask it to "check my site" to try it.</li>
				</ol>
				<p class="wpc-muted">Only administrators can connect. No API key is needed for this; it uses your plan in that app.</p>
			</section>

			<section class="wpc-card" id="app-password">
				<div class="wpc-card-head"><h3>Coding agents &amp; config files</h3></div>
				<p>Claude Code, Codex, Gemini CLI, Cursor, VS Code and other tools that can't open a login screen use an application password instead.</p>
				<?php if ( $pw ) : ?>
					<?php
					delete_transient( 'wpc_new_app_pw_' . get_current_user_id() );
					$basic = base64_encode( $user->user_login . ':' . $pw );
					$cmd   = 'claude mcp add --transport http wp-connect ' . $url . ' --header "Authorization: Basic ' . $basic . '"';
					?>
					<div class="wpc-callout is-warn"><b>Copy this now.</b> It won't be shown again.</div>
					<?php foreach ( self::client_snippets( $url, $basic, $cmd ) as $snip ) : ?>
						<label class="wpc-label"><?php echo esc_html( $snip[0] ); ?></label>
						<div class="wpc-copy"><code><?php echo esc_html( $snip[1] ); ?></code><button type="button" class="wpc-btn is-small" data-copy="<?php echo esc_attr( $snip[1] ); ?>">Copy</button></div>
					<?php endforeach; ?>
					<label class="wpc-label">Authorization header (for other tools)</label>
					<div class="wpc-copy"><code>Authorization: Basic <?php echo esc_html( $basic ); ?></code><button type="button" class="wpc-btn is-small" data-copy="<?php echo esc_attr( 'Basic ' . $basic ); ?>">Copy</button></div>
				<?php else : ?>
					<?php self::form_open( 'app_password' ); ?>
						<button class="wpc-btn">Create application password</button>
					</form>
				<?php endif; ?>
				<p class="wpc-muted">Revoke these any time under Users → Profile → Application Passwords.</p>
			</section>
		</div>

		<section class="wpc-card">
			<div class="wpc-card-head"><h3>Connected apps</h3>
				<?php self::form_open( 'disconnect_all', 'data-confirm="Disconnect every connected AI app?"', 'wpc-inline' ); ?><button class="wpc-btn is-small is-ghost">Disconnect all</button></form>
			</div>
			<?php $conns = WPC_OAuth::connections(); ?>
			<?php if ( $conns ) : ?>
				<table class="wpc-table"><thead><tr><th>App</th><th>Connected as</th><th>Last used</th><th></th></tr></thead><tbody>
				<?php foreach ( $conns as $c ) : ?>
					<tr>
						<td><b><?php echo esc_html( $c['name'] ); ?></b></td>
						<td><?php echo esc_html( $c['user'] ); ?></td>
						<td><?php echo esc_html( self::ago( $c['last_used'] ? $c['last_used'] : $c['first_seen'] ) ); ?></td>
						<td class="wpc-right"><?php self::form_open( 'disconnect', '', 'wpc-inline' ); ?><input type="hidden" name="client_id" value="<?php echo esc_attr( $c['client_id'] ); ?>"><button class="wpc-btn is-small is-ghost">Disconnect</button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php else : ?>
				<p class="wpc-empty">Nothing connected yet.</p>
			<?php endif; ?>
		</section>

		<section class="wpc-card" id="test">
			<div class="wpc-card-head"><h3>Connection test</h3>
				<?php self::form_open( 'self_test', '', 'wpc-inline' ); ?><button class="wpc-btn is-small">Run test</button></form>
			</div>
			<?php if ( $test ) : ?>
				<ul class="wpc-checks">
					<?php foreach ( $test as $t ) : ?>
						<li class="<?php echo $t[0] ? 'is-ok' : 'is-bad'; ?>"><b><?php echo esc_html( $t[1] ); ?></b><?php echo esc_html( $t[2] ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="wpc-muted">Checks that AI apps can reach this site and log in. Run it if connecting fails.</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/** Ready-to-paste setup for the common MCP clients. Each: label, text. */
	private static function client_snippets( $url, $basic, $claude_cmd ) {
		$auth  = 'Basic ' . $basic;
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;
		return array(
			array( 'Claude Code (run in a terminal)', $claude_cmd ),
			array( 'Codex CLI / Codex app (add to ~/.codex/config.toml)', "[mcp_servers.wp-connect]\nurl = \"" . $url . "\"\nhttp_headers = { \"Authorization\" = \"" . $auth . "\" }" ),
			array( 'Gemini CLI (add to ~/.gemini/settings.json)', wp_json_encode( array( 'mcpServers' => array( 'wp-connect' => array( 'httpUrl' => $url, 'headers' => array( 'Authorization' => $auth ) ) ) ), $flags ) ),
			array( 'Cursor, Windsurf and most other apps (mcp.json)', wp_json_encode( array( 'mcpServers' => array( 'wp-connect' => array( 'url' => $url, 'headers' => array( 'Authorization' => $auth ) ) ) ), $flags ) ),
			array( 'VS Code / GitHub Copilot (.vscode/mcp.json)', wp_json_encode( array( 'servers' => array( 'wp-connect' => array( 'type' => 'http', 'url' => $url, 'headers' => array( 'Authorization' => $auth ) ) ) ), $flags ) ),
		);
	}

	/* ---------- Abilities ---------- */

	private static function tab_abilities() {
		$all     = WPC_Abilities::all();
		$cats    = WPC_Abilities::categories();
		$mode    = WPC_Plugin::mode();
		$pending = WPC_Abilities::custom_rows( 'pending' );
		$focus   = isset( $_GET['ability'] ) ? sanitize_key( $_GET['ability'] ) : '';
		?>
		<?php if ( $pending ) : ?>
			<section class="wpc-section" id="pending">
				<div class="wpc-section-head"><h2>Waiting for review</h2><p>Claude wrote these. Nothing runs until you approve it. Read the code, or ask Claude in chat to explain it.</p></div>
				<?php foreach ( $pending as $row ) : ?>
					<?php
					$prev   = null;
					foreach ( WPC_Abilities::custom_rows() as $r ) {
						if ( $r->name === $row->name && 'active' === $r->status ) {
							$prev = $r;
						}
					}
					$schema = json_decode( (string) $row->input_schema, true );
					?>
					<article class="wpc-card wpc-review">
						<div class="wpc-review-head">
							<div><span class="wpc-badge is-custom">New<?php echo $prev ? ' version ' . (int) $row->version : ' ability'; ?></span><h3><?php echo esc_html( $row->label ); ?></h3><code><?php echo esc_html( $row->name ); ?></code></div>
							<div class="wpc-review-flags">
								<?php if ( $row->writes ) : ?><span class="wpc-badge is-writes">Changes the site</span><?php endif; ?>
								<?php if ( $row->risky ) : ?><span class="wpc-badge is-risky">Risky</span><?php endif; ?>
							</div>
						</div>
						<p><?php echo esc_html( $row->description ); ?></p>
						<?php if ( $row->change_note ) : ?><div class="wpc-callout"><b>What changed:</b> <?php echo esc_html( $row->change_note ); ?></div><?php endif; ?>
						<?php if ( ! empty( $schema['properties'] ) ) : ?>
							<p class="wpc-muted">Inputs: <?php echo esc_html( implode( ', ', array_keys( (array) $schema['properties'] ) ) ); ?></p>
						<?php endif; ?>
						<details open><summary>Code</summary><pre class="wpc-code"><?php echo esc_html( $row->code ); ?></pre></details>
						<?php if ( $prev ) : ?>
							<details><summary>Current version (v<?php echo (int) $prev->version; ?>) for comparison</summary><pre class="wpc-code"><?php echo esc_html( $prev->code ); ?></pre></details>
						<?php endif; ?>
						<div class="wpc-actions">
							<?php self::form_open( 'reject_custom', '', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $row->id; ?>"><button class="wpc-btn is-ghost">Reject</button></form>
							<?php self::form_open( 'approve_custom', 'data-confirm="Approve this code? It will run on your site whenever Claude uses this ability."', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $row->id; ?>"><button class="wpc-btn">Approve &amp; go live</button></form>
						</div>
					</article>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<section class="wpc-section">
			<div class="wpc-section-head wpc-section-head--row">
				<div><h2>Abilities</h2><p>Each ability is one thing Claude can do on your site. Ratings come from real use: whether it worked, whether the page checked out afterwards, and your thumbs up or down on the Activity tab.</p></div>
				<input type="search" class="wpc-search" placeholder="Search abilities" data-filter-input aria-label="Search abilities">
			</div>
			<div class="wpc-chips" role="group" aria-label="Filter by category">
				<button type="button" class="wpc-chip is-active" data-filter="all">All</button>
				<?php foreach ( $cats as $k => $c ) : ?>
					<button type="button" class="wpc-chip" data-filter="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $c['label'] ); ?></button>
				<?php endforeach; ?>
			</div>

			<div class="wpc-abilities">
				<?php foreach ( $all as $a ) : ?>
					<?php
					$s         = WPC_Abilities::score( $a['name'], ! empty( $a['custom'] ) ? $a['version'] : null );
					$on        = WPC_Abilities::is_enabled( $a );
					$avail     = WPC_Abilities::is_available( $a );
					$mode_ok   = in_array( $mode, $a['modes'], true );
					$t         = WPC_Abilities::tuning( $a['name'] );
					$cat       = isset( $cats[ $a['category'] ] ) ? $cats[ $a['category'] ] : $cats['custom'];
					$lessons   = WPC_Abilities::lessons( $a['name'], 20 );
					$classes   = 'wpc-ability' . ( $on && $avail && $mode_ok ? '' : ' is-dim' );
					$approval  = null === $t['needs_approval'] ? 'default' : ( $t['needs_approval'] ? 'yes' : 'no' );
					?>
					<article class="<?php echo esc_attr( $classes ); ?>" id="ability-<?php echo esc_attr( $a['name'] ); ?>" data-cat="<?php echo esc_attr( $a['category'] ); ?>" data-search="<?php echo esc_attr( strtolower( $a['label'] . ' ' . $a['name'] . ' ' . $a['description'] ) ); ?>">
						<div class="wpc-ability-top">
							<div class="wpc-ability-icon"><?php echo self::icon( $cat['icon'] ); // phpcs:ignore ?></div>
							<div class="wpc-ability-title"><h3><?php echo esc_html( $a['label'] ); ?></h3><code><?php echo esc_html( $a['name'] ); ?><?php echo ! empty( $a['custom'] ) ? ' · v' . (int) $a['version'] : ''; ?></code></div>
							<?php if ( empty( $a['locked'] ) ) : ?>
								<label class="wpc-switch" title="<?php echo $on ? 'On' : 'Off'; ?>"><input type="checkbox" data-toggle="<?php echo esc_attr( $a['name'] ); ?>" <?php checked( $on ); ?>><span></span><b class="screen-reader-text">Turn <?php echo esc_html( $a['label'] ); ?> on or off</b></label>
							<?php else : ?>
								<span class="wpc-badge">Always on</span>
							<?php endif; ?>
						</div>
						<p class="wpc-ability-desc"><?php echo esc_html( $a['description'] ); ?></p>
						<div class="wpc-ability-score">
							<?php echo self::ring( $s['score'] ); // phpcs:ignore ?>
							<div>
								<strong><?php echo esc_html( $s['label'] ); ?></strong>
								<span><?php echo $s['runs'] ? (int) $s['runs'] . ' runs · ' . (int) $s['success'] . '% worked' : 'Not used yet'; ?></span>
								<?php if ( $s['runs'] ) : ?><span>Last used <?php echo esc_html( self::ago( $s['last_used'] ) ); ?></span><?php endif; ?>
							</div>
						</div>
						<div class="wpc-badges">
							<?php if ( ! empty( $a['writes'] ) ) : ?><span class="wpc-badge is-writes">Changes the site</span><?php endif; ?>
							<?php if ( ! empty( $a['risky'] ) ) : ?><span class="wpc-badge is-risky">Risky</span><?php endif; ?>
							<?php if ( ! empty( $a['custom'] ) ) : ?><span class="wpc-badge is-custom">Written by Claude</span><?php endif; ?>
							<?php if ( ! $avail ) : ?><span class="wpc-badge">Needs <?php echo esc_html( $cat['label'] ); ?></span><?php endif; ?>
							<?php if ( ! $mode_ok ) : ?><span class="wpc-badge">Full Access mode only</span><?php endif; ?>
							<?php if ( $lessons ) : ?><span class="wpc-badge is-lesson"><?php echo count( $lessons ); ?> lesson<?php echo 1 === count( $lessons ) ? '' : 's'; ?></span><?php endif; ?>
							<?php if ( '' !== trim( $t['notes'] ) ) : ?><span class="wpc-badge is-tuned">Fine-tuned</span><?php endif; ?>
						</div>
						<details class="wpc-tune" <?php echo $focus === $a['name'] ? 'open' : ''; ?>>
							<summary>Fine-tune</summary>
							<?php if ( $s['last_error'] ) : ?>
								<div class="wpc-callout is-bad"><b>Last failure:</b> <?php echo esc_html( $s['last_error'] ); ?></div>
							<?php endif; ?>
							<?php self::form_open( 'tune' ); ?>
								<input type="hidden" name="name" value="<?php echo esc_attr( $a['name'] ); ?>">
								<label class="wpc-label" for="notes-<?php echo esc_attr( $a['name'] ); ?>">Your instructions for Claude</label>
								<textarea id="notes-<?php echo esc_attr( $a['name'] ); ?>" name="notes" rows="3" placeholder="e.g. Always use our brand red #E11D48 for buttons. Never touch the homepage."><?php echo esc_textarea( $t['notes'] ); ?></textarea>
								<label class="wpc-label" for="appr-<?php echo esc_attr( $a['name'] ); ?>">In AI Agent mode, ask me before running it</label>
								<select id="appr-<?php echo esc_attr( $a['name'] ); ?>" name="needs_approval">
									<option value="default" <?php selected( $approval, 'default' ); ?>>Default (<?php echo ! empty( $a['risky'] ) ? 'ask' : 'don\'t ask'; ?>)</option>
									<option value="yes" <?php selected( $approval, 'yes' ); ?>>Always ask me</option>
									<option value="no" <?php selected( $approval, 'no' ); ?>>Never ask</option>
								</select>
								<div class="wpc-actions"><button class="wpc-btn is-small">Save</button></div>
							</form>
							<?php if ( $lessons ) : ?>
								<label class="wpc-label">Lessons Claude has learned</label>
								<ul class="wpc-lessons-mini">
									<?php foreach ( $lessons as $l ) : ?>
										<li><?php echo esc_html( $l->lesson ); ?></li>
									<?php endforeach; ?>
								</ul>
								<a class="wpc-link" href="<?php echo esc_url( self::url( 'lessons' ) . '#topic-' . $a['name'] ); ?>">Edit lessons</a>
							<?php endif; ?>
							<?php if ( ! empty( $a['custom'] ) ) : ?>
								<details><summary>Code (v<?php echo (int) $a['version']; ?>)</summary><pre class="wpc-code"><?php echo esc_html( WPC_Abilities::custom_row( $a['custom_id'] )->code ); ?></pre></details>
								<?php self::versions( $a['name'] ); ?>
								<div class="wpc-actions">
									<?php self::form_open( 'delete_custom', 'data-confirm="Delete this ability and all its versions?"', 'wpc-inline' ); ?><input type="hidden" name="name" value="<?php echo esc_attr( $a['name'] ); ?>"><button class="wpc-btn is-small is-danger">Delete ability</button></form>
								</div>
							<?php endif; ?>
							<?php if ( $s['runs'] ) : ?>
								<div class="wpc-actions">
									<?php self::form_open( 'reset_ratings', 'data-confirm="Clear this ability\'s history and start its rating fresh?"', 'wpc-inline' ); ?><input type="hidden" name="name" value="<?php echo esc_attr( $a['name'] ); ?>"><button class="wpc-btn is-small is-ghost">Reset rating</button></form>
								</div>
							<?php endif; ?>
						</details>
					</article>
				<?php endforeach; ?>
			</div>
			<div class="wpc-callout wpc-tipbox">
				<b>Want a new ability?</b> Ask Claude in chat, e.g. "Write an ability that lists my scheduled posts." It writes the code, and it shows up at the top of this page for you to approve.
			</div>
		</section>
		<?php
	}

	private static function versions( $name ) {
		$rows = array_filter(
			WPC_Abilities::custom_rows(),
			function ( $r ) use ( $name ) {
				return $r->name === $name && in_array( $r->status, array( 'active', 'retired' ), true );
			}
		);
		if ( count( $rows ) < 2 ) {
			return;
		}
		echo '<label class="wpc-label">Versions</label><ul class="wpc-versions">';
		foreach ( $rows as $r ) {
			$s = WPC_Abilities::score( $name, (int) $r->version );
			echo '<li><span>v' . (int) $r->version . '</span><span>' . ( null === $s['score'] ? 'not rated' : (int) $s['score'] . '/100' ) . '</span>';
			if ( 'active' === $r->status ) {
				echo '<span class="wpc-badge is-on">Live</span>';
			} else {
				self::form_open( 'restore_version', '', 'wpc-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="wpc-btn is-small is-ghost">Roll back to this</button></form>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/* ---------- Skills ---------- */

	private static function tab_skills() {
		$skills = WPC_Skills::all();
		$usable = WPC_Abilities::usable();
		$all    = WPC_Abilities::all();
		$agent  = WPC_Agent::enabled();
		?>
		<section class="wpc-section">
			<div class="wpc-section-head"><h2>Skills</h2><p>Abilities are single things Claude can do. Skills are whole jobs: a saved, step-by-step plan that tells Claude which abilities to use, in what order, and what to report. Run one by asking Claude in chat, from Claude's prompt menu, or here with AI Agent mode.</p></div>

			<?php foreach ( $skills as $s ) : ?>
				<?php
				$health  = WPC_Skills::health( $s );
				$reports = WPC_Skills::reports( $s['slug'] );
				$last    = $reports ? $reports[0] : null;
				$phrase  = 'Run the ' . $s['slug'] . ' skill on my site.';
				?>
				<article class="wpc-card wpc-skill" id="skill-<?php echo esc_attr( $s['slug'] ); ?>">
					<div class="wpc-skill-head">
						<div class="wpc-ability-icon wpc-skill-icon"><?php echo self::icon( $s['icon'] ); // phpcs:ignore ?></div>
						<div class="wpc-skill-title">
							<h3><?php echo esc_html( $s['title'] ); ?></h3>
							<code><?php echo esc_html( $s['slug'] ); ?></code>
							<?php if ( ! $s['builtin'] ) : ?><span class="wpc-badge is-custom"><?php echo 'claude' === $s['author'] ? 'Written by Claude' : 'Your skill'; ?></span><?php endif; ?>
							<?php if ( $s['edited'] ) : ?><span class="wpc-badge is-tuned">Edited</span><?php endif; ?>
						</div>
						<div class="wpc-ability-score wpc-skill-health">
							<?php echo self::ring( $health ); // phpcs:ignore ?>
							<div><strong>Skill health</strong><span>Average rating of the abilities it uses</span></div>
						</div>
					</div>
					<p><?php echo esc_html( $s['description'] ); ?></p>

					<?php if ( $s['abilities'] ) : ?>
						<label class="wpc-label">Abilities it uses</label>
						<div class="wpc-badges">
							<?php foreach ( $s['abilities'] as $name ) : ?>
								<?php $ok = isset( $usable[ $name ] ); ?>
								<a class="wpc-badge <?php echo $ok ? 'is-on' : 'is-risky'; ?>" href="<?php echo esc_url( self::url( 'abilities', array( 'ability' => $name ) ) . '#ability-' . $name ); ?>" title="<?php echo $ok ? 'Ready' : 'Turned off or not allowed in this mode'; ?>"><?php echo esc_html( isset( $all[ $name ] ) ? $all[ $name ]['label'] : $name ); ?><?php echo $ok ? '' : ' (off)'; ?></a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<div class="wpc-skill-run">
						<?php self::form_open( 'skill_mode', '', 'wpc-skill-mode' ); ?>
							<input type="hidden" name="skill" value="<?php echo esc_attr( $s['slug'] ); ?>">
							<label class="wpc-label" for="mode-<?php echo esc_attr( $s['slug'] ); ?>">How much can it change?</label>
							<div class="wpc-row">
								<select id="mode-<?php echo esc_attr( $s['slug'] ); ?>" name="fix_mode">
									<?php foreach ( WPC_Skills::fix_modes() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['options']['fix_mode'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
								</select>
								<button class="wpc-btn is-small is-ghost">Save</button>
							</div>
						</form>
						<div>
							<label class="wpc-label">Run it in Claude chat</label>
							<div class="wpc-copy"><code><?php echo esc_html( $phrase ); ?></code><button type="button" class="wpc-btn is-small" data-copy="<?php echo esc_attr( $phrase ); ?>">Copy</button></div>
						</div>
						<?php self::form_open( 'run_skill', '', 'wpc-skill-agent' ); ?>
							<input type="hidden" name="skill" value="<?php echo esc_attr( $s['slug'] ); ?>">
							<label class="wpc-label">Or let the AI Agent run it</label>
							<div class="wpc-row">
								<select name="recurrence" <?php disabled( ! $agent ); ?>><option value="once">Once</option><option value="weekly">Every week</option><option value="daily">Every day</option></select>
								<button class="wpc-btn is-small" <?php disabled( ! $agent ); ?> title="<?php echo $agent ? '' : 'Needs AI Agent mode'; ?>">Run now</button>
							</div>
						</form>
					</div>

					<?php if ( $last ) : ?>
						<details class="wpc-report" open>
							<summary>Last report · <?php echo esc_html( human_time_diff( $last['created'] ) ); ?> ago
								<?php if ( null !== $last['score_before'] && null !== $last['score_after'] ) : ?>
									<span class="wpc-delta">Speed <?php echo (int) $last['score_before']; ?> → <b><?php echo (int) $last['score_after']; ?></b></span>
								<?php endif; ?>
							</summary>
							<p><?php echo esc_html( $last['summary'] ); ?></p>
							<div class="wpc-report-grid">
								<?php foreach ( $last['sections'] as $sec ) : ?>
									<div class="wpc-report-sec is-<?php echo esc_attr( $sec['status'] ); ?>">
										<b><?php echo esc_html( $sec['title'] ); ?></b>
										<ul><?php foreach ( $sec['items'] as $it ) : ?><li><?php echo esc_html( $it ); ?></li><?php endforeach; ?></ul>
									</div>
								<?php endforeach; ?>
							</div>
						</details>
					<?php endif; ?>

					<details class="wpc-tune">
						<summary>Edit instructions</summary>
						<?php self::form_open( 'skill_edit' ); ?>
							<input type="hidden" name="skill" value="<?php echo esc_attr( $s['slug'] ); ?>">
							<textarea name="instructions" rows="18" class="wpc-mono"><?php echo esc_textarea( $s['instructions'] ); ?></textarea>
							<p class="wpc-muted">Claude reads exactly this when it runs the skill. {fix_mode} is replaced with the setting above.</p>
							<div class="wpc-actions"><button class="wpc-btn is-small">Save instructions</button></div>
						</form>
						<div class="wpc-actions">
							<?php if ( $s['builtin'] && $s['edited'] ) : ?>
								<?php self::form_open( 'skill_reset', 'data-confirm="Go back to the original instructions?"', 'wpc-inline' ); ?><input type="hidden" name="skill" value="<?php echo esc_attr( $s['slug'] ); ?>"><button class="wpc-btn is-small is-ghost">Reset to original</button></form>
							<?php endif; ?>
							<?php if ( ! $s['builtin'] ) : ?>
								<?php self::form_open( 'skill_delete', 'data-confirm="Delete this skill?"', 'wpc-inline' ); ?><input type="hidden" name="skill" value="<?php echo esc_attr( $s['slug'] ); ?>"><button class="wpc-btn is-small is-danger">Delete skill</button></form>
							<?php endif; ?>
						</div>
					</details>
				</article>
			<?php endforeach; ?>

			<details class="wpc-card wpc-new-skill">
				<summary><b>Create a skill</b> <span class="wpc-muted">or ask Claude: "Turn what you just did into a skill."</span></summary>
				<?php self::form_open( 'skill_create' ); ?>
					<label class="wpc-label" for="ns-title">Name</label>
					<input id="ns-title" type="text" name="title" maxlength="80" placeholder="e.g. Weekly SEO tidy-up" required>
					<label class="wpc-label" for="ns-desc">What it does</label>
					<input id="ns-desc" type="text" name="description" maxlength="500" placeholder="One line the owner and Claude will see" required>
					<label class="wpc-label" for="ns-ins">Steps for Claude</label>
					<textarea id="ns-ins" name="instructions" rows="8" class="wpc-mono" placeholder="1. Call seo_check for pages.&#10;2. Write better descriptions with seo_set_meta.&#10;3. Save a report with wpc_report_save." required></textarea>
					<div class="wpc-actions"><button class="wpc-btn">Create skill</button></div>
				</form>
			</details>
		</section>
		<?php
	}

	/* ---------- Activity ---------- */

	private static function runs_list( $limit, $compact = false, $offset = 0 ) {
		global $wpdb;
		$t    = WPC_Plugin::table( 'runs' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ) );
		if ( ! $rows ) {
			echo '<p class="wpc-empty">No activity yet. Once Claude is connected, every action shows up here.</p>';
			return;
		}
		$all = WPC_Abilities::all();
		$bt  = WPC_Plugin::table( 'backups' );
		echo '<ul class="wpc-runs' . ( $compact ? ' is-compact' : '' ) . '">';
		foreach ( $rows as $r ) {
			$label  = isset( $all[ $r->ability ] ) ? $all[ $r->ability ]['label'] : $r->ability;
			$state  = $r->success ? ( '1' === (string) $r->verified ? 'checked' : 'ok' ) : 'fail';
			$text   = array(
				'checked' => 'Worked · checked',
				'ok'      => 'Worked',
				'fail'    => 'Failed',
			);
			$undo   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $bt WHERE run_id = %d AND undone = 0", $r->id ) );
			$undone = ! $undo && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $bt WHERE run_id = %d", $r->id ) );
			echo '<li class="wpc-run is-' . esc_attr( $state ) . '">';
			echo '<span class="wpc-run-dot" aria-hidden="true"></span>';
			echo '<div class="wpc-run-main"><b>' . esc_html( $label ) . '</b><span>' . esc_html( $text[ $state ] ) . ' · ' . esc_html( 'agent' === $r->source ? 'AI Agent' : 'AI chat' ) . ' · ' . esc_html( self::ago( $r->created ) ) . '</span>';
			if ( $r->error ) {
				echo '<em>' . esc_html( wp_trim_words( $r->error, 24 ) ) . '</em>';
			}
			echo '</div>';
			if ( ! $compact ) {
				echo '<div class="wpc-run-actions">';
				$fb = null === $r->feedback ? 0 : (int) $r->feedback;
				echo '<button type="button" class="wpc-thumb' . ( 1 === $fb ? ' is-on' : '' ) . '" data-run="' . (int) $r->id . '" data-value="1" aria-label="Good result" title="Good result">👍</button>';
				echo '<button type="button" class="wpc-thumb' . ( -1 === $fb ? ' is-on' : '' ) . '" data-run="' . (int) $r->id . '" data-value="-1" aria-label="Bad result" title="Bad result">👎</button>';
				if ( $undo ) {
					self::form_open( 'undo_run', 'data-confirm="Undo this change?"', 'wpc-inline' );
					echo '<input type="hidden" name="run_id" value="' . (int) $r->id . '"><button class="wpc-btn is-small is-ghost">Undo</button></form>';
				} elseif ( $undone ) {
					echo '<span class="wpc-badge">Undone</span>';
				}
				echo '</div>';
				echo '<details class="wpc-run-details"><summary>Details</summary>';
				echo '<label class="wpc-label">Input</label><pre class="wpc-code">' . esc_html( self::pretty( $r->input ) ) . '</pre>';
				echo '<label class="wpc-label">Result</label><pre class="wpc-code">' . esc_html( self::pretty( $r->output ) ) . '</pre>';
				echo '<p class="wpc-muted">Run #' . (int) $r->id . ' · ' . (int) $r->duration_ms . ' ms</p></details>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	private static function pretty( $json ) {
		$d = json_decode( (string) $json, true );
		return null === $d ? (string) $json : wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	private static function tab_activity() {
		global $wpdb;
		$paged = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		$per   = 30;
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . WPC_Plugin::table( 'runs' ) );
		?>
		<section class="wpc-section">
			<div class="wpc-section-head"><h2>Activity</h2><p>Everything Claude did on your site. Thumbs up or down tells WP-Connect whether a result was what you wanted; it feeds the ability's rating. Undo puts things back the way they were.</p></div>
			<div class="wpc-card"><?php self::runs_list( $per, false, ( $paged - 1 ) * $per ); ?></div>
			<?php if ( $total > $per ) : ?>
				<div class="wpc-pager">
					<?php if ( $paged > 1 ) : ?><a class="wpc-btn is-small is-ghost" href="<?php echo esc_url( self::url( 'activity', array( 'paged' => $paged - 1 ) ) ); ?>">Newer</a><?php endif; ?>
					<span>Page <?php echo (int) $paged; ?> of <?php echo (int) ceil( $total / $per ); ?></span>
					<?php if ( $paged * $per < $total ) : ?><a class="wpc-btn is-small is-ghost" href="<?php echo esc_url( self::url( 'activity', array( 'paged' => $paged + 1 ) ) ); ?>">Older</a><?php endif; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ---------- AI Agent ---------- */

	private static function task_log( $t ) {
		$log = json_decode( (string) $t->log, true );
		if ( ! $log ) {
			echo '<p class="wpc-muted">Waiting to start…</p>';
			return;
		}
		echo '<ol class="wpc-log">';
		foreach ( $log as $e ) {
			echo '<li class="is-' . esc_attr( $e['type'] ) . '"><time>' . esc_html( wp_date( 'H:i:s', $e['t'] ) ) . '</time><span>' . esc_html( $e['text'] ) . '</span></li>';
		}
		echo '</ol>';
	}

	private static function tab_agent() {
		$on    = WPC_Agent::enabled();
		$tasks = WPC_Agent::recent( 25 );
		$open  = isset( $_GET['task'] ) ? (int) $_GET['task'] : ( $tasks ? (int) $tasks[0]->id : 0 );
		$all   = WPC_Abilities::all();
		?>
		<?php if ( ! $on ) : ?>
			<div class="wpc-callout is-warn wpc-banner">
				<div><b>AI Agent mode is off.</b> In this mode the plugin calls an AI itself with your own API key (Claude, OpenAI/Codex, Gemini, Grok, DeepSeek, Mistral, Groq, OpenRouter or a local model), so jobs run without a chat (and on a schedule). Usage is billed by that provider to your key.</div>
				<?php if ( ! WPC_Providers::ready( WPC_Providers::active() ) ) : ?>
					<a class="wpc-btn" href="<?php echo esc_url( self::url( 'settings', array( 'need' => 'key' ) ) ); ?>">Add API key</a>
				<?php else : ?>
					<?php self::form_open( 'set_mode', '', 'wpc-inline' ); ?><input type="hidden" name="mode" value="agent"><button class="wpc-btn">Turn on AI Agent mode</button></form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php foreach ( $tasks as $t ) : ?>
			<?php
			if ( 'needs_approval' !== $t->status ) {
				continue;
			}
			$p = json_decode( (string) $t->pending, true );
			?>
			<article class="wpc-card wpc-approval">
				<div class="wpc-card-head"><h3>Your agent needs your OK</h3><span class="wpc-badge is-risky">Waiting</span></div>
				<p class="wpc-muted">Job: <?php echo esc_html( $t->prompt ); ?></p>
				<?php foreach ( isset( $p['waiting'] ) ? $p['waiting'] : array() as $call ) : ?>
					<div class="wpc-approval-item">
						<b><?php echo esc_html( isset( $all[ $call['name'] ] ) ? $all[ $call['name'] ]['label'] : $call['name'] ); ?></b>
						<pre class="wpc-code"><?php echo esc_html( wp_json_encode( $call['input'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
					</div>
				<?php endforeach; ?>
				<div class="wpc-actions">
					<?php self::form_open( 'decline_task', '', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><button class="wpc-btn is-ghost">Decline</button></form>
					<?php self::form_open( 'approve_task', '', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><button class="wpc-btn">Approve</button></form>
				</div>
			</article>
		<?php endforeach; ?>

		<section class="wpc-card wpc-composer <?php echo $on ? '' : 'is-dim'; ?>">
			<div class="wpc-card-head"><h3>Give your agent a job</h3><a href="<?php echo esc_url( self::url( 'settings' ) . '#providers' ); ?>" class="wpc-pill is-provider">Runs on <?php echo esc_html( WPC_Providers::label( WPC_Providers::active(), true ) ); ?> · change</a></div>
			<?php self::form_open( 'create_task' ); ?>
				<textarea name="prompt" rows="3" placeholder="e.g. Check my site, fix anything safe, and tell me what you changed." <?php disabled( ! $on ); ?> required></textarea>
				<div class="wpc-chips">
					<button type="button" class="wpc-chip" data-fill="Run a full site check and fix anything that is safe to fix. Tell me what you changed and what needs my decision.">Site check &amp; safe fixes</button>
					<button type="button" class="wpc-chip" data-fill="Find images with no alt text and write good, descriptive alt text for them.">Fix missing alt text</button>
					<button type="button" class="wpc-chip" data-fill="Find pages with missing or weak SEO meta descriptions and write better ones.">Improve SEO descriptions</button>
				</div>
				<div class="wpc-composer-foot">
					<label>Repeat <select name="recurrence"><option value="once">Just once</option><option value="daily">Every day</option><option value="weekly">Every week</option></select></label>
					<button class="wpc-btn" <?php disabled( ! $on ); ?>>Run job</button>
				</div>
			</form>
		</section>

		<?php if ( $tasks ) : ?>
			<div class="wpc-agent">
				<section class="wpc-card wpc-jobs">
					<div class="wpc-card-head"><h3>Jobs</h3></div>
					<ul>
						<?php foreach ( $tasks as $t ) : ?>
							<li class="<?php echo (int) $t->id === $open ? 'is-open' : ''; ?>">
								<a href="<?php echo esc_url( self::url( 'agent', array( 'task' => $t->id ) ) ); ?>">
									<span class="wpc-status is-<?php echo esc_attr( $t->status ); ?>"><?php echo esc_html( self::status_label( $t->status ) ); ?></span>
									<b><?php echo esc_html( wp_trim_words( $t->prompt, 12 ) ); ?></b>
									<small><?php echo 'scheduled' === $t->status ? 'Runs ' . esc_html( wp_date( 'M j, H:i', strtotime( $t->run_at . ' UTC' ) ) ) : esc_html( self::ago( $t->created ) ); ?><?php echo 'once' !== $t->recurrence ? ' · repeats ' . esc_html( $t->recurrence ) : ''; ?></small>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
				<?php
				$t = $open ? WPC_Agent::get( $open ) : null;
				if ( $t ) :
					$live = in_array( $t->status, array( 'queued', 'running' ), true );
					?>
					<section class="wpc-card wpc-job" data-task="<?php echo (int) $t->id; ?>" data-live="<?php echo $live ? '1' : '0'; ?>">
						<div class="wpc-card-head">
							<h3><?php echo esc_html( wp_trim_words( $t->prompt, 16 ) ); ?></h3>
							<span class="wpc-status is-<?php echo esc_attr( $t->status ); ?>" data-status><?php echo esc_html( self::status_label( $t->status ) ); ?></span>
						</div>
						<p class="wpc-muted"><?php echo $t->provider ? esc_html( WPC_Providers::label( $t->provider ) ) . ' · ' : ''; ?><span data-steps><?php echo (int) $t->steps; ?></span> steps<?php echo $live ? ' · <span class="wpc-spin" aria-hidden="true"></span> working' : ''; ?></p>
						<div data-result class="wpc-result"><?php echo $t->result ? wpautop( esc_html( $t->result ) ) : ''; // phpcs:ignore ?></div>
						<details <?php echo $live ? 'open' : ''; ?>><summary>Step-by-step log</summary><div data-log><?php self::task_log( $t ); ?></div></details>
						<?php if ( in_array( $t->status, array( 'queued', 'running', 'scheduled', 'needs_approval' ), true ) ) : ?>
							<div class="wpc-actions"><?php self::form_open( 'cancel_task', '', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><button class="wpc-btn is-small is-ghost"><?php echo 'scheduled' === $t->status ? 'Cancel schedule' : 'Stop job'; ?></button></form></div>
						<?php endif; ?>
					</section>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/* ---------- Lessons ---------- */

	private static function tab_lessons() {
		global $wpdb;
		$rows   = $wpdb->get_results( 'SELECT * FROM ' . WPC_Plugin::table( 'lessons' ) . ' ORDER BY topic ASC, id DESC' );
		$groups = array();
		foreach ( $rows as $r ) {
			$groups[ $r->topic ][] = $r;
		}
		$all    = WPC_Abilities::all();
		$topics = array( 'general' => 'General', 'content' => 'Pages & posts (topic)', 'site_care' => 'Site care (topic)' );
		foreach ( $all as $a ) {
			$topics[ $a['name'] ] = $a['label'];
		}
		?>
		<section class="wpc-section">
			<div class="wpc-section-head"><h2>Lessons</h2><p>Lessons are how abilities get better on your site. Claude saves one when it figures out why something failed, and each lesson is added to that ability's instructions from then on. You can add your own, edit, or delete them.</p></div>
			<div class="wpc-card">
				<?php self::form_open( 'add_lesson', '', 'wpc-lesson-add' ); ?>
					<select name="topic" aria-label="Ability or topic">
						<?php foreach ( $topics as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					</select>
					<input type="text" name="lesson" maxlength="300" placeholder="e.g. Our buttons always link to /contact" aria-label="Lesson" required>
					<button class="wpc-btn">Add lesson</button>
				</form>
			</div>
			<?php if ( ! $groups ) : ?>
				<p class="wpc-empty">No lessons yet. They appear as Claude works on your site.</p>
			<?php endif; ?>
			<?php foreach ( $groups as $topic => $list ) : ?>
				<div class="wpc-card" id="topic-<?php echo esc_attr( $topic ); ?>">
					<div class="wpc-card-head"><h3><?php echo esc_html( isset( $topics[ $topic ] ) ? $topics[ $topic ] : $topic ); ?></h3><code><?php echo esc_html( $topic ); ?></code></div>
					<ul class="wpc-lessons">
						<?php foreach ( $list as $l ) : ?>
							<li>
								<?php self::form_open( 'edit_lesson', '', 'wpc-lesson-edit' ); ?>
									<input type="hidden" name="id" value="<?php echo (int) $l->id; ?>">
									<input type="text" name="lesson" value="<?php echo esc_attr( $l->lesson ); ?>" maxlength="300" aria-label="Lesson text">
									<span class="wpc-badge"><?php echo 'owner' === $l->source ? 'You' : 'Claude'; ?></span>
									<button class="wpc-btn is-small is-ghost">Save</button>
								</form>
								<?php self::form_open( 'delete_lesson', '', 'wpc-inline' ); ?><input type="hidden" name="id" value="<?php echo (int) $l->id; ?>"><button class="wpc-icon-btn" aria-label="Delete lesson" title="Delete">×</button></form>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/* ---------- Settings ---------- */

	private static function tab_settings() {
		$s      = WPC_Plugin::settings();
		$need   = isset( $_GET['need'] ) && 'key' === $_GET['need'];
		$active = WPC_Providers::active();
		?>
		<section class="wpc-section" id="providers">
			<div class="wpc-section-head"><h2>AI providers</h2><p>AI Agent mode runs jobs with your own API key. Add a key for any provider you like, then pick which one runs your jobs. Keys are stored encrypted and never shown again. Usage is billed by the provider to your key.</p></div>
			<?php if ( $need ) : ?>
				<div class="wpc-callout is-warn">Add a key for at least one provider and click <b>Save &amp; test</b>, then turn on AI Agent mode.</div>
			<?php endif; ?>
			<div class="wpc-providers">
				<?php foreach ( WPC_Providers::all() as $pid => $p ) : ?>
					<?php
					$hint   = WPC_Plugin::key_hint( $pid );
					$ready  = WPC_Providers::ready( $pid );
					$is_on  = $pid === $active;
					$model  = WPC_Providers::model( $pid );
					$custom = 'custom' === $pid;
					?>
					<section class="wpc-card wpc-provider<?php echo $is_on ? ' is-active' : ''; ?><?php echo $need && ! $ready ? ' is-highlight' : ''; ?>" id="provider-<?php echo esc_attr( $pid ); ?>">
						<div class="wpc-card-head">
							<h3><?php echo esc_html( $p['label'] ); ?></h3>
							<?php if ( $is_on && $ready ) : ?>
								<span class="wpc-badge is-on">Runs your jobs</span>
							<?php elseif ( $is_on ) : ?>
								<span class="wpc-badge is-risky">Chosen, needs a key</span>
							<?php elseif ( $ready ) : ?>
								<span class="wpc-badge">Key saved</span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $p['note'] ) ) : ?><p class="wpc-muted"><?php echo esc_html( $p['note'] ); ?></p><?php endif; ?>
						<?php self::form_open( 'save_provider' ); ?>
							<input type="hidden" name="provider" value="<?php echo esc_attr( $pid ); ?>">
							<?php if ( $custom ) : ?>
								<label class="wpc-label" for="wpc-base-<?php echo esc_attr( $pid ); ?>">Base URL</label>
								<input id="wpc-base-<?php echo esc_attr( $pid ); ?>" type="url" name="base_url" value="<?php echo esc_attr( $s['custom_base_url'] ); ?>" placeholder="http://localhost:11434/v1">
							<?php endif; ?>
							<label class="wpc-label" for="wpc-key-<?php echo esc_attr( $pid ); ?>">API key<?php echo $p['key_url'] ? ' · <a href="' . esc_url( $p['key_url'] ) . '" target="_blank" rel="noopener">get one</a>' : ''; // phpcs:ignore ?></label>
							<input id="wpc-key-<?php echo esc_attr( $pid ); ?>" type="password" name="api_key" autocomplete="off" placeholder="<?php echo esc_attr( $hint ? $hint . ' (saved, type to replace)' : $p['key_ph'] ); ?>">
							<label class="wpc-label" for="wpc-model-<?php echo esc_attr( $pid ); ?>">Model</label>
							<div class="wpc-model-row">
								<input id="wpc-model-<?php echo esc_attr( $pid ); ?>" type="text" name="model" value="<?php echo esc_attr( $model ); ?>" list="wpc-models-<?php echo esc_attr( $pid ); ?>" placeholder="<?php echo $custom ? 'e.g. llama3.1' : ''; ?>" <?php echo $custom ? '' : 'required'; ?>>
								<?php if ( WPC_Providers::configured( $pid ) ) : ?>
									<button type="button" class="wpc-btn is-small is-ghost" data-load-models="<?php echo esc_attr( $pid ); ?>">Load my models</button>
								<?php endif; ?>
							</div>
							<datalist id="wpc-models-<?php echo esc_attr( $pid ); ?>">
								<?php foreach ( $p['models'] as $mid => $ml ) : ?><option value="<?php echo esc_attr( $mid ); ?>"><?php echo esc_html( $ml ); ?></option><?php endforeach; ?>
							</datalist>
							<small class="wpc-muted" data-models-msg></small>
							<label class="wpc-check"><input type="checkbox" name="make_active" value="1" <?php checked( $is_on ); ?>> Use this provider for AI Agent jobs</label>
							<div class="wpc-actions wpc-actions--left">
								<button class="wpc-btn is-small">Save &amp; test</button>
								<?php if ( $ready ) : ?>
									<button class="wpc-btn is-small is-ghost" name="do" value="test_key">Test</button>
									<button class="wpc-btn is-small is-danger" name="do" value="remove_key" data-confirm-click="Remove the <?php echo esc_attr( $p['short'] ); ?> key?<?php echo $is_on ? ' AI Agent mode will turn off.' : ''; ?>">Remove key</button>
								<?php endif; ?>
							</div>
						</form>
					</section>
				<?php endforeach; ?>
			</div>
		</section>

		<?php self::form_open( 'save_settings' ); ?>
		<div class="wpc-grid-2">
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>AI Agent jobs</h3></div>
				<label class="wpc-label" for="wpc-steps">Max steps per job</label>
				<input id="wpc-steps" type="number" name="agent_max_steps" min="3" max="100" value="<?php echo (int) $s['agent_max_steps']; ?>">
				<label class="wpc-check"><input type="checkbox" name="email_on_done" value="1" <?php checked( $s['email_on_done'] ); ?>> Email me when a job finishes or needs my OK</label>
			</section>
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Plugin vulnerability checks</h3></div>
				<p class="wpc-muted">Optional. A free WPScan API token (wpscan.com, 25 checks a day) lets the plugin security check look up known vulnerabilities. Without it, it still checks for removed, abandoned and outdated plugins.</p>
				<label class="wpc-label" for="wpc-wpscan">WPScan API token</label>
				<input id="wpc-wpscan" type="password" name="wpscan_token" autocomplete="off" placeholder="<?php echo $s['wpscan_token'] ? 'Saved (type remove to delete)' : 'Paste token'; ?>">
			</section>
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Safety</h3></div>
				<label class="wpc-check"><input type="checkbox" name="allow_publish" value="1" <?php checked( $s['allow_publish'] ); ?>> <span><b>Allow the AI to publish</b><br><small>Lets the AI (Claude, ChatGPT, Codex, your agent…) publish or schedule pages and posts and save changes to live pages. Off: it can only create and edit drafts. Every change is backed up and can be undone on Activity.</small></span></label>
				<label class="wpc-check"><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> <span><b>Delete all WP-Connect data when the plugin is deleted</b><br><small>Activity, ratings, lessons and custom abilities.</small></span></label>
			</section>
		</div>
		<div class="wpc-actions wpc-actions--left"><button class="wpc-btn">Save settings</button></div>
		</form>

		<div class="wpc-grid-2">
			<section class="wpc-card">
				<div class="wpc-card-head"><h3>Reset</h3></div>
				<div class="wpc-actions wpc-actions--left">
					<?php self::form_open( 'reset_ratings', 'data-confirm="Clear all activity history and start every rating fresh?"', 'wpc-inline' ); ?><button class="wpc-btn is-small is-ghost">Reset all ratings</button></form>
					<?php self::form_open( 'disconnect_all', 'data-confirm="Disconnect every connected AI app?"', 'wpc-inline' ); ?><button class="wpc-btn is-small is-danger">Disconnect all apps</button></form>
				</div>
			</section>
		</div>
		<?php
	}
}
