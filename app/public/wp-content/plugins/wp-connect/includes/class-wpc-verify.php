<?php
defined( 'ABSPATH' ) || exit;

/**
 * Checks the site after a change: private preview links for drafts and a
 * loopback request that confirms the page actually renders.
 */
class WPC_Verify {

	public static function init() {
		add_filter( 'posts_results', array( __CLASS__, 'allow_preview' ), 10, 2 );
		add_action( 'send_headers', array( __CLASS__, 'noindex_preview' ) );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical' ) );
	}

	/** A private link that shows a draft without logging in. Valid for 1 hour. */
	public static function preview_url( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		if ( 'publish' === $post->post_status ) {
			return get_permalink( $post );
		}
		$token = wp_generate_password( 24, false );
		set_transient( 'wpc_prev_' . $token, (int) $post_id, HOUR_IN_SECONDS );
		if ( 'page' === $post->post_type ) {
			$args = array( 'page_id' => (int) $post_id );
		} elseif ( 'post' === $post->post_type ) {
			$args = array( 'p' => (int) $post_id );
		} else {
			$args = array( 'p' => (int) $post_id, 'post_type' => $post->post_type );
		}
		$args['wpc_preview'] = $token;
		return add_query_arg( $args, home_url( '/' ) );
	}

	public static function no_canonical( $redirect ) {
		return self::preview_post_id() ? false : $redirect;
	}

	private static function preview_post_id() {
		if ( empty( $_GET['wpc_preview'] ) ) {
			return 0;
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['wpc_preview'] ) );
		if ( strlen( $token ) < 20 ) {
			return 0;
		}
		return (int) get_transient( 'wpc_prev_' . $token );
	}

	public static function allow_preview( $posts, $query ) {
		if ( ! $query->is_main_query() || 1 !== count( (array) $posts ) ) {
			return $posts;
		}
		$id = self::preview_post_id();
		if ( $id && (int) $posts[0]->ID === $id && 'trash' !== $posts[0]->post_status ) {
			$posts[0]->post_status = 'publish';
		}
		return $posts;
	}

	public static function noindex_preview() {
		if ( self::preview_post_id() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
			nocache_headers();
		}
	}

	/**
	 * Load a URL and check it renders.
	 *
	 * @return array{verified: ?bool, status: int, problems: string[], url: string}
	 */
	public static function check_url( $url, $expect = array() ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 25,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'verified' => null,
				'status'   => 0,
				'problems' => array( 'The site could not load itself to check (' . $res->get_error_message() . '). Some hosts block this; check the page manually.' ),
				'url'      => $url,
			);
		}
		$code     = (int) wp_remote_retrieve_response_code( $res );
		$body     = (string) wp_remote_retrieve_body( $res );
		$problems = array();
		if ( 200 !== $code ) {
			$problems[] = 'Page returned HTTP ' . $code . '.';
		}
		foreach ( array( 'There has been a critical error', 'Fatal error</b>', 'Parse error</b>' ) as $needle ) {
			if ( false !== stripos( $body, $needle ) ) {
				$problems[] = 'Page shows a PHP error ("' . $needle . '").';
			}
		}
		foreach ( $expect as $needle => $why ) {
			if ( false === strpos( $body, $needle ) ) {
				$problems[] = $why;
			}
		}
		return array(
			'verified' => empty( $problems ),
			'status'   => $code,
			'problems' => $problems,
			'url'      => $url,
		);
	}

	/** Check a post through its preview link. */
	public static function check_post( $post_id, $expect = array() ) {
		$url = self::preview_url( $post_id );
		if ( ! $url ) {
			return array(
				'verified' => false,
				'status'   => 0,
				'problems' => array( 'Page not found.' ),
				'url'      => '',
			);
		}
		$check = self::check_url( $url, $expect );
		// Hand back a fresh link Claude can show the owner.
		$check['url'] = self::preview_url( $post_id );
		return $check;
	}
}
