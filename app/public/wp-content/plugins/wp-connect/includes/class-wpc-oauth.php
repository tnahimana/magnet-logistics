<?php
defined( 'ABSPATH' ) || exit;

/**
 * OAuth 2.1 login for Claude (authorization code + PKCE, dynamic client
 * registration, refresh tokens). Claude sends people to a WordPress login
 * and an "Allow Claude?" screen, then gets a token for the MCP endpoint.
 */
class WPC_OAuth {

	const ACCESS_TTL  = 3600;            // 1 hour
	const REFRESH_TTL = 7776000;         // 90 days
	const CLIENTS     = 'wpc_oauth_clients';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'well_known' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_wpc_authorize', array( __CLASS__, 'authorize_screen' ) );
		add_action( 'admin_post_nopriv_wpc_authorize', array( __CLASS__, 'authorize_login' ) );
		add_action( 'admin_post_wpc_authorize_decision', array( __CLASS__, 'authorize_decision' ) );
	}

	/* ---------- URLs ---------- */

	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	public static function mcp_url() {
		return rest_url( 'wp-connect/v1/mcp' );
	}

	public static function resource_metadata_url() {
		return self::issuer() . '/.well-known/oauth-protected-resource';
	}

	public static function as_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => admin_url( 'admin-post.php?action=wpc_authorize' ),
			'token_endpoint'                        => rest_url( 'wp-connect/v1/oauth/token' ),
			'registration_endpoint'                 => rest_url( 'wp-connect/v1/oauth/register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'scopes_supported'                      => array( 'wp-connect' ),
			'service_documentation'                 => admin_url( 'admin.php?page=wp-connect&tab=connect' ),
		);
	}

	public static function pr_metadata() {
		return array(
			'resource'                 => self::mcp_url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => array( 'wp-connect' ),
			'resource_name'            => get_bloginfo( 'name' ) . ' (WP-Connect)',
		);
	}

	/** Serve /.well-known/oauth-* documents straight from WordPress. */
	public static function well_known() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( false === strpos( $path, '/.well-known/' ) ) {
			return;
		}
		$doc = null;
		if ( preg_match( '#/\.well-known/oauth-protected-resource(/|$)#', $path ) ) {
			$doc = self::pr_metadata();
		} elseif ( preg_match( '#/\.well-known/(oauth-authorization-server|openid-configuration)(/|$)#', $path ) ) {
			$doc = self::as_metadata();
		}
		if ( null === $doc ) {
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
			self::cors();
			status_header( 204 );
			exit;
		}
		self::cors();
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		echo wp_json_encode( $doc, JSON_UNESCAPED_SLASHES );
		exit;
	}

	public static function cors() {
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Authorization, Content-Type, Mcp-Protocol-Version, Mcp-Session-Id' );
		header( 'Access-Control-Expose-Headers: WWW-Authenticate, Mcp-Session-Id' );
	}

	public static function routes() {
		register_rest_route(
			'wp-connect/v1',
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'register_client' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'wp-connect/v1',
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'wp-connect/v1',
			'/oauth/metadata',
			array(
				'methods'             => 'GET',
				'callback'            => function () {
					return array( 'authorization_server' => WPC_OAuth::as_metadata(), 'protected_resource' => WPC_OAuth::pr_metadata() );
				},
				'permission_callback' => '__return_true',
			)
		);
	}

	private static function oauth_error( $code, $desc, $status = 400 ) {
		$r = new WP_REST_Response( array( 'error' => $code, 'error_description' => $desc ), $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/* ---------- Dynamic client registration ---------- */

	public static function clients() {
		$c = get_option( self::CLIENTS, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function client( $id ) {
		$c = self::clients();
		return isset( $c[ $id ] ) ? $c[ $id ] : null;
	}

	private static function valid_redirect( $uri ) {
		$p = wp_parse_url( $uri );
		if ( empty( $p['scheme'] ) || empty( $p['host'] ) || ! empty( $p['fragment'] ) ) {
			return false;
		}
		if ( 'https' === $p['scheme'] ) {
			return true;
		}
		// Local callbacks for desktop tools (Claude Code, MCP Inspector).
		return 'http' === $p['scheme'] && in_array( $p['host'], array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	public static function register_client( WP_REST_Request $req ) {
		$body     = $req->get_json_params();
		$body     = is_array( $body ) ? $body : $req->get_params();
		$redirect = isset( $body['redirect_uris'] ) ? (array) $body['redirect_uris'] : array();
		$redirect = array_values( array_filter( array_map( 'strval', $redirect ) ) );
		if ( ! $redirect ) {
			return self::oauth_error( 'invalid_redirect_uri', 'redirect_uris is required.' );
		}
		foreach ( $redirect as $uri ) {
			if ( ! self::valid_redirect( $uri ) ) {
				return self::oauth_error( 'invalid_redirect_uri', 'Redirect URIs must be https (or http://localhost).' );
			}
		}
		$method = isset( $body['token_endpoint_auth_method'] ) ? (string) $body['token_endpoint_auth_method'] : 'none';
		if ( ! in_array( $method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			$method = 'none';
		}
		$client_id = 'wpc_' . wp_generate_password( 24, false );
		$secret    = 'none' === $method ? '' : wp_generate_password( 40, false );
		$name      = isset( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : 'MCP client';

		$clients               = self::clients();
		$clients[ $client_id ] = array(
			'name'          => mb_substr( $name, 0, 80 ),
			'redirect_uris' => $redirect,
			'auth_method'   => $method,
			'secret_hash'   => $secret ? hash( 'sha256', $secret ) : '',
			'created'       => time(),
		);
		// Keep the list small: drop the oldest unused registrations.
		if ( count( $clients ) > 100 ) {
			uasort(
				$clients,
				function ( $a, $b ) {
					return $a['created'] <=> $b['created'];
				}
			);
			$clients = array_slice( $clients, -100, null, true );
		}
		update_option( self::CLIENTS, $clients, false );

		$out = array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $redirect,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $method,
		);
		if ( $secret ) {
			$out['client_secret']            = $secret;
			$out['client_secret_expires_at'] = 0;
		}
		$r = new WP_REST_Response( $out, 201 );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/* ---------- Authorization (login + consent screen) ---------- */

	private static function authorize_params( $src ) {
		$keys = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );
		$out  = array();
		foreach ( $keys as $k ) {
			$out[ $k ] = isset( $src[ $k ] ) ? (string) wp_unslash( $src[ $k ] ) : '';
		}
		return $out;
	}

	/** Checks the request. Returns client or WP_Error (error shown on screen, never redirected). */
	private static function check_authorize( &$p ) {
		$client = self::client( $p['client_id'] );
		if ( ! $client ) {
			return new WP_Error( 'invalid_client', 'This connection request came from an unknown app. Start the connection again from Claude.' );
		}
		if ( '' === $p['redirect_uri'] && 1 === count( $client['redirect_uris'] ) ) {
			$p['redirect_uri'] = $client['redirect_uris'][0];
		}
		if ( ! in_array( $p['redirect_uri'], $client['redirect_uris'], true ) ) {
			return new WP_Error( 'invalid_redirect', 'The return address does not match the one this app registered.' );
		}
		if ( 'code' !== $p['response_type'] ) {
			return new WP_Error( 'unsupported_response_type', 'Only response_type=code is supported.' );
		}
		if ( '' === $p['code_challenge'] || 'S256' !== $p['code_challenge_method'] ) {
			return new WP_Error( 'invalid_request', 'PKCE (S256) is required.' );
		}
		return $client;
	}

	public static function authorize_login() {
		$url = admin_url( 'admin-post.php' ) . '?' . ( isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '' );
		wp_safe_redirect( wp_login_url( $url ) );
		exit;
	}

	public static function authorize_screen() {
		$p      = self::authorize_params( $_GET );
		$client = self::check_authorize( $p );
		if ( is_wp_error( $client ) ) {
			self::page( 'Connection problem', '<p>' . esc_html( $client->get_error_message() ) . '</p>' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			self::page( 'Administrator needed', '<p>Only an administrator can connect Claude to this site. Log in with an administrator account and try again.</p>' );
		}
		$user  = wp_get_current_user();
		$mode  = WPC_Plugin::mode();
		$abs   = count( WPC_Abilities::usable() );
		$what  = array(
			'full'      => 'Full Access is on: Claude can run any code and change anything on this site.',
			'abilities' => 'Claude can use the ' . $abs . ' abilities you have switched on. Every change is backed up and can be undone.',
			'agent'     => 'Claude can use the ' . $abs . ' abilities you have switched on. Every change is backed up and can be undone.',
		);
		$hidden = '';
		foreach ( $p as $k => $v ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$body  = '<div class="wpc-a-app"><span class="wpc-a-dot"></span>' . esc_html( $client['name'] ) . '</div>';
		$body .= '<p>wants to connect to <strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong> as <strong>' . esc_html( $user->display_name ) . '</strong>.</p>';
		$body .= '<div class="wpc-a-box ' . ( 'full' === $mode ? 'is-warn' : '' ) . '"><strong>' . esc_html( WPC_Plugin::mode_label( $mode ) ) . ' mode</strong><br>' . esc_html( $what[ $mode ] ) . '</div>';
		$body .= '<p class="wpc-a-small">You can disconnect at any time from WP-Connect → Connect.</p>';
		$body .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$body .= '<input type="hidden" name="action" value="wpc_authorize_decision">' . wp_nonce_field( 'wpc_authorize', '_wpnonce', true, false ) . $hidden;
		$body .= '<div class="wpc-a-actions"><button class="wpc-a-btn" name="decision" value="deny">Cancel</button><button class="wpc-a-btn is-primary" name="decision" value="allow">Allow</button></div></form>';
		self::page( 'Allow Claude to connect?', $body );
	}

	public static function authorize_decision() {
		check_admin_referer( 'wpc_authorize' );
		$p      = self::authorize_params( $_POST );
		$client = self::check_authorize( $p );
		if ( is_wp_error( $client ) ) {
			self::page( 'Connection problem', '<p>' . esc_html( $client->get_error_message() ) . '</p>' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			self::page( 'Administrator needed', '<p>Only an administrator can connect Claude.</p>' );
		}
		$args = array();
		if ( '' !== $p['state'] ) {
			$args['state'] = $p['state'];
		}
		if ( ! isset( $_POST['decision'] ) || 'allow' !== $_POST['decision'] ) {
			$args['error'] = 'access_denied';
			wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $p['redirect_uri'] ) ); // phpcs:ignore -- registered redirect URI.
			exit;
		}
		$code = bin2hex( random_bytes( 32 ) );
		set_transient(
			'wpc_code_' . hash( 'sha256', $code ),
			array(
				'client_id'    => $p['client_id'],
				'redirect_uri' => $p['redirect_uri'],
				'challenge'    => $p['code_challenge'],
				'user_id'      => get_current_user_id(),
			),
			10 * MINUTE_IN_SECONDS
		);
		$args['code'] = $code;
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $p['redirect_uri'] ) ); // phpcs:ignore -- registered redirect URI.
		exit;
	}

	/** Minimal standalone page for the login/consent flow. */
	private static function page( $title, $body ) {
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
		<title><?php echo esc_html( $title ); ?></title>
		<style>
			:root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--accent:#e11d48;--bg:#f6f7fb}
			*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--bg);font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Roboto,sans-serif;color:var(--ink);padding:16px}
			.card{background:#fff;width:100%;max-width:440px;border-radius:18px;padding:32px;box-shadow:0 1px 2px rgba(15,23,42,.06),0 12px 40px rgba(15,23,42,.08)}
			.logo{display:flex;align-items:center;gap:10px;font-weight:700;letter-spacing:-.01em;margin-bottom:22px}
			.mark{width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#0f172a,#334155);position:relative}
			.mark:after{content:"";position:absolute;inset:9px;border-radius:50%;background:var(--accent)}
			h1{font-size:21px;margin:0 0 10px;letter-spacing:-.02em}
			.wpc-a-app{display:inline-flex;align-items:center;gap:8px;font-weight:600;background:#f1f5f9;border-radius:999px;padding:6px 12px;margin-bottom:6px}
			.wpc-a-dot{width:8px;height:8px;border-radius:50%;background:#16a34a}
			.wpc-a-box{border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin:16px 0;font-size:14px;color:#334155}
			.wpc-a-box.is-warn{border-color:#fecdd3;background:#fff1f2}
			.wpc-a-small{color:var(--muted);font-size:13px}
			.wpc-a-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:22px}
			.wpc-a-btn{font:inherit;font-weight:600;border-radius:10px;padding:10px 18px;border:1px solid var(--line);background:#fff;color:var(--ink);cursor:pointer}
			.wpc-a-btn.is-primary{background:var(--ink);border-color:var(--ink);color:#fff}
			.wpc-a-btn:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
		</style></head><body><div class="card"><div class="logo"><span class="mark"></span>WP-Connect</div>
		<h1><?php echo esc_html( $title ); ?></h1><?php echo $body; // phpcs:ignore -- built from escaped parts above. ?>
		</div></body></html>
		<?php
		exit;
	}

	/* ---------- Token endpoint ---------- */

	public static function token( WP_REST_Request $req ) {
		$grant = (string) $req->get_param( 'grant_type' );

		// Client authentication (Basic header or body params).
		$client_id = (string) $req->get_param( 'client_id' );
		$secret    = (string) $req->get_param( 'client_secret' );
		$auth      = self::auth_header();
		if ( 0 === stripos( $auth, 'Basic ' ) ) {
			$pair = explode( ':', (string) base64_decode( substr( $auth, 6 ) ), 2 );
			if ( 2 === count( $pair ) ) {
				$client_id = rawurldecode( $pair[0] );
				$secret    = rawurldecode( $pair[1] );
			}
		}
		$client = self::client( $client_id );
		if ( ! $client ) {
			return self::oauth_error( 'invalid_client', 'Unknown client.', 401 );
		}
		if ( 'none' !== $client['auth_method'] && ! hash_equals( $client['secret_hash'], hash( 'sha256', $secret ) ) ) {
			return self::oauth_error( 'invalid_client', 'Client authentication failed.', 401 );
		}

		if ( 'authorization_code' === $grant ) {
			$code = (string) $req->get_param( 'code' );
			$key  = 'wpc_code_' . hash( 'sha256', $code );
			$data = get_transient( $key );
			delete_transient( $key ); // Codes work once.
			if ( ! $data || $data['client_id'] !== $client_id ) {
				return self::oauth_error( 'invalid_grant', 'The code is invalid or expired.' );
			}
			$redirect = (string) $req->get_param( 'redirect_uri' );
			if ( '' !== $redirect && $redirect !== $data['redirect_uri'] ) {
				return self::oauth_error( 'invalid_grant', 'redirect_uri does not match.' );
			}
			$verifier = (string) $req->get_param( 'code_verifier' );
			$expected = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
			if ( '' === $verifier || ! hash_equals( $data['challenge'], $expected ) ) {
				return self::oauth_error( 'invalid_grant', 'PKCE check failed.' );
			}
			return self::issue( $client_id, (int) $data['user_id'], true );
		}

		if ( 'refresh_token' === $grant ) {
			$row = self::find_token( (string) $req->get_param( 'refresh_token' ), 'refresh' );
			if ( ! $row || $row->client_id !== $client_id ) {
				return self::oauth_error( 'invalid_grant', 'Refresh token is invalid or expired.' );
			}
			if ( ! user_can( (int) $row->user_id, 'manage_options' ) ) {
				return self::oauth_error( 'invalid_grant', 'User is no longer an administrator.' );
			}
			return self::issue( $client_id, (int) $row->user_id, false, (string) $req->get_param( 'refresh_token' ) );
		}

		return self::oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	private static function store( $token, $type, $client_id, $user_id, $ttl ) {
		global $wpdb;
		$wpdb->insert(
			WPC_Plugin::table( 'tokens' ),
			array(
				'token_hash' => hash( 'sha256', $token ),
				'type'       => $type,
				'client_id'  => $client_id,
				'user_id'    => $user_id,
				'expires'    => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
				'created'    => WPC_Plugin::now(),
			)
		);
	}

	private static function issue( $client_id, $user_id, $with_refresh, $existing_refresh = '' ) {
		$access = 'wpca_' . bin2hex( random_bytes( 24 ) );
		self::store( $access, 'access', $client_id, $user_id, self::ACCESS_TTL );
		$out = array(
			'access_token' => $access,
			'token_type'   => 'Bearer',
			'expires_in'   => self::ACCESS_TTL,
			'scope'        => 'wp-connect',
		);
		if ( $with_refresh ) {
			$refresh = 'wpcr_' . bin2hex( random_bytes( 24 ) );
			self::store( $refresh, 'refresh', $client_id, $user_id, self::REFRESH_TTL );
			$out['refresh_token'] = $refresh;
		} elseif ( $existing_refresh ) {
			$out['refresh_token'] = $existing_refresh;
		}
		$r = new WP_REST_Response( $out, 200 );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Pragma', 'no-cache' );
		return $r;
	}

	private static function find_token( $token, $type ) {
		global $wpdb;
		if ( '' === $token ) {
			return null;
		}
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . WPC_Plugin::table( 'tokens' ) . ' WHERE token_hash = %s AND type = %s AND expires > %s',
				hash( 'sha256', $token ),
				$type,
				WPC_Plugin::now()
			)
		);
	}

	/** Returns the user id for a valid access token, or 0. */
	public static function user_from_bearer( $token ) {
		global $wpdb;
		$row = self::find_token( $token, 'access' );
		if ( ! $row ) {
			return 0;
		}
		if ( ! $row->last_used || strtotime( $row->last_used . ' UTC' ) < time() - 300 ) {
			$wpdb->update( WPC_Plugin::table( 'tokens' ), array( 'last_used' => WPC_Plugin::now() ), array( 'id' => (int) $row->id ) );
		}
		return (int) $row->user_id;
	}

	public static function auth_header() {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				return (string) wp_unslash( $_SERVER[ $k ] );
			}
		}
		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $k => $v ) {
				if ( 'authorization' === strtolower( $k ) ) {
					return (string) $v;
				}
			}
		}
		return '';
	}

	/** A short-lived token so the dashboard can test the connection end to end. */
	public static function test_token( $user_id ) {
		$t = 'wpca_' . bin2hex( random_bytes( 24 ) );
		self::store( $t, 'access', 'wpc_selftest', $user_id, 120 );
		return $t;
	}

	public static function delete_client_tokens( $client_id ) {
		global $wpdb;
		$wpdb->delete( WPC_Plugin::table( 'tokens' ), array( 'client_id' => $client_id ) );
	}

	/** Connected apps for the dashboard. */
	public static function connections() {
		global $wpdb;
		$t    = WPC_Plugin::table( 'tokens' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT client_id, user_id, MAX(last_used) AS last_used, MIN(created) AS first_seen FROM $t WHERE expires > %s AND client_id <> 'wpc_selftest' GROUP BY client_id, user_id ORDER BY last_used DESC",
				WPC_Plugin::now()
			)
		);
		$out  = array();
		foreach ( $rows as $r ) {
			$c     = self::client( $r->client_id );
			$u     = get_userdata( (int) $r->user_id );
			$out[] = array(
				'client_id'  => $r->client_id,
				'name'       => $c ? $c['name'] : 'Removed app',
				'user'       => $u ? $u->display_name : '—',
				'last_used'  => $r->last_used,
				'first_seen' => $r->first_seen,
			);
		}
		return $out;
	}

	/** True when Claude used a token in the last 7 days. */
	public static function recently_connected() {
		foreach ( self::connections() as $c ) {
			if ( $c['last_used'] && strtotime( $c['last_used'] . ' UTC' ) > time() - 7 * DAY_IN_SECONDS ) {
				return true;
			}
		}
		return (bool) get_transient( 'wpc_app_password_used' );
	}
}
