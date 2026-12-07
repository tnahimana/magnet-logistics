<?php
defined( 'ABSPATH' ) || exit;

/**
 * MCP server (Streamable HTTP, JSON responses) at /wp-json/wp-connect/v1/mcp.
 * Accepts OAuth bearer tokens (Claude.ai connectors) or WordPress
 * application passwords (Claude Code, Claude Desktop config files).
 */
class WPC_MCP {

	const PROTOCOLS = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'wp-connect/v1',
			'/mcp',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Auth is checked inside so we can send the proper 401.
			)
		);
	}

	private static function unauthorized( $msg, $invalid = false ) {
		$r = new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => null,
				'error'   => array( 'code' => -32001, 'message' => $msg ),
			),
			401
		);
		$hdr = 'Bearer resource_metadata="' . WPC_OAuth::resource_metadata_url() . '"';
		if ( $invalid ) {
			$hdr .= ', error="invalid_token"';
		}
		$r->header( 'WWW-Authenticate', $hdr );
		return $r;
	}

	/** Work out who is calling. Returns user id or a 401 response. */
	private static function authenticate() {
		// Application password (Basic auth) is handled by WordPress core before we run.
		if ( get_current_user_id() && function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			set_transient( 'wpc_app_password_used', 1, 7 * DAY_IN_SECONDS );
			return get_current_user_id();
		}
		$auth = WPC_OAuth::auth_header();
		if ( 0 === stripos( $auth, 'Bearer ' ) ) {
			$uid = WPC_OAuth::user_from_bearer( trim( substr( $auth, 7 ) ) );
			if ( ! $uid ) {
				return self::unauthorized( 'Token is invalid or expired.', true );
			}
			wp_set_current_user( $uid );
			return $uid;
		}
		if ( 0 === stripos( $auth, 'Basic ' ) ) {
			return self::unauthorized( 'Application password was rejected. Check the username and password, and that application passwords are enabled.' );
		}
		return self::unauthorized( 'Sign in required.' );
	}

	public static function handle( WP_REST_Request $req ) {
		$auth = self::authenticate();
		if ( $auth instanceof WP_REST_Response ) {
			return $auth;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_REST_Response( array( 'error' => 'Only administrators can use WP-Connect.' ), 403 );
		}

		$method = $req->get_method();
		if ( 'GET' === $method ) {
			$r = new WP_REST_Response( array( 'error' => 'This server does not stream. Send JSON-RPC with POST.' ), 405 );
			$r->header( 'Allow', 'POST, DELETE' );
			return $r;
		}
		if ( 'DELETE' === $method ) {
			return new WP_REST_Response( null, 204 );
		}

		$body = json_decode( $req->get_body(), true );
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response( self::error( null, -32700, 'Parse error: body must be JSON.' ), 400 );
		}

		$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 );
		$messages = $is_batch ? $body : array( $body );
		$replies  = array();
		$session  = '';
		foreach ( $messages as $msg ) {
			$reply = self::dispatch( is_array( $msg ) ? $msg : array(), $session );
			if ( null !== $reply ) {
				$replies[] = $reply;
			}
		}

		if ( ! $replies ) {
			// Only notifications: acknowledge with 202 and no body.
			status_header( 202 );
			header( 'Content-Length: 0' );
			exit;
		}
		$r = new WP_REST_Response( $is_batch ? $replies : $replies[0], 200 );
		if ( $session ) {
			$r->header( 'Mcp-Session-Id', $session );
		}
		return $r;
	}

	private static function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array( 'code' => $code, 'message' => $message ),
		);
	}

	private static function result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	private static function dispatch( array $msg, &$session ) {
		$id     = array_key_exists( 'id', $msg ) ? $msg['id'] : null;
		$method = isset( $msg['method'] ) ? (string) $msg['method'] : '';
		$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();
		$notify = ! array_key_exists( 'id', $msg );

		if ( '' === $method ) {
			return $notify ? null : self::error( $id, -32600, 'Invalid request.' );
		}
		if ( $notify ) {
			return null; // notifications/initialized, notifications/cancelled, etc.
		}

		switch ( $method ) {
			case 'initialize':
				$asked   = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
				$version = in_array( $asked, self::PROTOCOLS, true ) ? $asked : self::PROTOCOLS[0];
				$session = wp_generate_uuid4();
				return self::result(
					$id,
					array(
						'protocolVersion' => $version,
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ), 'prompts' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => 'wp-connect',
							'title'   => 'WP-Connect: ' . get_bloginfo( 'name' ),
							'version' => WPC_VERSION,
						),
						'instructions'    => self::instructions(),
					)
				);

			case 'ping':
				return self::result( $id, new stdClass() );

			case 'tools/list':
				$tools = array();
				foreach ( WPC_Abilities::usable( 'chat' ) as $a ) {
					$tools[] = WPC_Abilities::tool_definition( $a );
				}
				return self::result( $id, array( 'tools' => $tools ) );

			case 'tools/call':
				$name = isset( $params['name'] ) ? (string) $params['name'] : '';
				$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				$r    = WPC_Abilities::execute( $name, $args, 'chat' );
				return self::result(
					$id,
					array(
						'content' => array(
							array(
								'type' => 'text',
								'text' => WPC_Abilities::result_text( $r ),
							),
						),
						'isError' => ! $r['ok'],
					)
				);

			case 'resources/list':
				return self::result( $id, array( 'resources' => array() ) );
			case 'resources/templates/list':
				return self::result( $id, array( 'resourceTemplates' => array() ) );
			case 'prompts/list':
				$prompts = array();
				foreach ( WPC_Skills::all() as $s ) {
					$prompts[] = array( 'name' => $s['slug'], 'title' => $s['title'], 'description' => $s['description'] );
				}
				return self::result( $id, array( 'prompts' => $prompts ) );

			case 'prompts/get':
				$s = WPC_Skills::get( isset( $params['name'] ) ? sanitize_title( $params['name'] ) : '' );
				if ( ! $s ) {
					return self::error( $id, -32602, 'Unknown skill.' );
				}
				return self::result(
					$id,
					array(
						'description' => $s['description'],
						'messages'    => array(
							array(
								'role'    => 'user',
								'content' => array(
									'type' => 'text',
									'text' => 'Run the "' . $s['slug'] . '" skill on my site. Call wpc_skill_get with skill "' . $s['slug'] . '" and follow its steps.',
								),
							),
						),
					)
				);
		}
		return self::error( $id, -32601, 'Method not found: ' . $method );
	}

	public static function instructions() {
		$mode = WPC_Plugin::mode();
		$text = 'You are connected to the WordPress site "' . get_bloginfo( 'name' ) . '" (' . home_url( '/' ) . ') through WP-Connect in ' . WPC_Plugin::mode_label() . ' mode. ';
		if ( 'full' === $mode ) {
			$text .= 'Full Access is on, so run_php can do anything, but prefer the specific abilities: they back up and can be undone. ';
		} else {
			$text .= 'You can only use the abilities listed as tools. If something is missing, you can write a new ability with wpc_ability_create; the owner approves it first. ';
		}
		$text .= 'Start with wpc_site_overview, then wpc_playbook topic site_care (and topic content before creating, editing or publishing pages and posts). When the owner asks for a whole job (like optimizing the site), check wpc_skills_list and run the matching skill with wpc_skill_get. Read before you write. '
			. 'When something fails and you learn why, save it with wpc_lesson_save so the ability improves. When the owner says a result was good or wrong, call wpc_run_feedback with its run_id: that sets the ability\'s 1-100 rating. '
			. 'Explain what you did in plain English for a non-technical site owner.';
		return $text;
	}
}
