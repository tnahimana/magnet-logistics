<?php
defined( 'ABSPATH' ) || exit;

/** Thrown by an ability when it can't do what was asked. The message goes back to Claude. */
class WPC_Ability_Error extends Exception {}

/**
 * The ability registry: built-in abilities, Claude-written custom abilities,
 * execution with logging/backups, and the 1-100 rating.
 */
class WPC_Abilities {

	private static $builtin = array();
	private static $loaded  = false;

	public static function categories() {
		return array(
			'core'        => array( 'label' => 'Core', 'icon' => 'dashicons-admin-generic' ),
			'content'     => array( 'label' => 'Content', 'icon' => 'dashicons-edit-page' ),
			'site_care'   => array( 'label' => 'Site Care', 'icon' => 'dashicons-heart' ),
			'optimize'    => array( 'label' => 'Optimize', 'icon' => 'dashicons-performance' ),
			'full_access' => array( 'label' => 'Full Access', 'icon' => 'dashicons-unlock' ),
			'custom'      => array( 'label' => 'Custom', 'icon' => 'dashicons-superhero-alt' ),
		);
	}

	/**
	 * Register a built-in ability.
	 *
	 * Keys: name, label, category, description, input_schema, callback,
	 * writes (bool), risky (bool), modes (array), agent (bool), available (callable|null).
	 */
	public static function register( array $a ) {
		$a = wp_parse_args(
			$a,
			array(
				'label'        => $a['name'],
				'category'     => 'core',
				'description'  => '',
				'input_schema' => array( 'type' => 'object', 'properties' => new stdClass() ),
				'writes'       => false,
				'risky'        => false,
				'modes'        => array( 'full', 'abilities', 'agent' ),
				'agent'        => true,
				'available'    => null,
				'locked'       => false,
				'custom'       => false,
				'version'      => 1,
			)
		);
		self::$builtin[ $a['name'] ] = $a;
	}

	private static function load() {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;
		foreach ( array( 'core', 'content', 'site-care', 'optimize', 'full-access' ) as $file ) {
			require_once WPC_DIR . 'includes/abilities/' . $file . '.php';
		}
		do_action( 'wpc_register_abilities' );
	}

	/** Every ability (built-in + active custom), whether or not it's usable right now. */
	public static function all() {
		self::load();
		$all = self::$builtin;
		foreach ( self::custom_active() as $row ) {
			if ( isset( $all[ $row->name ] ) && empty( $all[ $row->name ]['custom'] ) ) {
				continue; // Never let a custom ability shadow a built-in one.
			}
			$all[ $row->name ] = self::custom_to_ability( $row );
		}
		return $all;
	}

	public static function get( $name ) {
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	public static function is_available( $a ) {
		return empty( $a['available'] ) || (bool) call_user_func( $a['available'] );
	}

	public static function is_enabled( $a ) {
		if ( ! empty( $a['locked'] ) ) {
			return true;
		}
		$disabled = (array) WPC_Plugin::get( 'disabled' );
		return ! in_array( $a['name'], $disabled, true );
	}

	/**
	 * Abilities Claude can use right now.
	 *
	 * @param string $context 'chat' (MCP) or 'agent' (API key mode).
	 */
	public static function usable( $context = 'chat' ) {
		$mode = WPC_Plugin::mode();
		$out  = array();
		foreach ( self::all() as $name => $a ) {
			if ( ! in_array( $mode, $a['modes'], true ) ) {
				continue;
			}
			if ( 'agent' === $context && empty( $a['agent'] ) ) {
				continue;
			}
			if ( ! self::is_enabled( $a ) || ! self::is_available( $a ) ) {
				continue;
			}
			$out[ $name ] = $a;
		}
		return $out;
	}

	public static function tuning( $name ) {
		$t = (array) WPC_Plugin::get( 'tuning' );
		return wp_parse_args(
			isset( $t[ $name ] ) ? (array) $t[ $name ] : array(),
			array(
				'notes'          => '',
				'needs_approval' => null, // null = default (risky abilities need approval in agent mode)
			)
		);
	}

	public static function needs_approval( $a ) {
		$t = self::tuning( $a['name'] );
		if ( null !== $t['needs_approval'] && '' !== $t['needs_approval'] ) {
			return (bool) $t['needs_approval'];
		}
		return ! empty( $a['risky'] );
	}

	/** Description Claude sees: base text + owner's fine-tune notes + lessons + rating. */
	public static function describe( $a ) {
		$d = trim( $a['description'] );
		$t = self::tuning( $a['name'] );
		if ( '' !== trim( $t['notes'] ) ) {
			$d .= "\n\nOwner's instructions: " . trim( $t['notes'] );
		}
		$lessons = self::lessons( $a['name'], 6 );
		if ( $lessons ) {
			$d .= "\n\nLessons learned on this site:";
			foreach ( $lessons as $l ) {
				$d .= "\n- " . $l->lesson;
			}
		}
		$s = self::score( $a['name'] );
		if ( null !== $s['score'] ) {
			$d .= sprintf( "\n\nCurrent rating: %d/100 over %d runs.", $s['score'], $s['runs'] );
			if ( $s['score'] < 60 && $s['last_error'] ) {
				$d .= ' Last failure: ' . mb_substr( $s['last_error'], 0, 200 );
			}
		}
		if ( ! empty( $a['writes'] ) ) {
			$d .= "\n\nThis changes the site. A backup is taken first and the owner can undo it.";
		}
		return $d;
	}

	public static function tool_definition( $a ) {
		$schema = $a['input_schema'];
		if ( is_array( $schema ) && isset( $schema['properties'] ) && is_array( $schema['properties'] ) && empty( $schema['properties'] ) ) {
			$schema['properties'] = new stdClass();
		}
		return array(
			'name'        => $a['name'],
			'title'       => $a['label'],
			'description' => self::describe( $a ),
			'inputSchema' => $schema,
			'annotations' => array(
				'title'           => $a['label'],
				'readOnlyHint'    => empty( $a['writes'] ),
				'destructiveHint' => ! empty( $a['risky'] ),
			),
		);
	}

	/* ---------- Execution ---------- */

	/**
	 * Run an ability and log it.
	 *
	 * @return array{ok: bool, data: mixed, error: string, run_id: int}
	 */
	public static function execute( $name, $input, $source = 'chat', $task_id = 0 ) {
		global $wpdb;
		$context = ( 'agent' === $source ) ? 'agent' : 'chat';
		$usable  = self::usable( $context );
		$a       = isset( $usable[ $name ] ) ? $usable[ $name ] : null;
		$input   = is_array( $input ) ? $input : array();

		if ( ! $a ) {
			$exists = self::get( $name );
			$why    = $exists ? 'is turned off or not allowed in ' . WPC_Plugin::mode_label() . ' mode' : 'does not exist';
			return array(
				'ok'     => false,
				'data'   => null,
				'error'  => 'The ability "' . $name . '" ' . $why . '.',
				'run_id' => 0,
			);
		}

		$wpdb->insert(
			WPC_Plugin::table( 'runs' ),
			array(
				'ability'         => $name,
				'ability_version' => (int) $a['version'],
				'source'          => $source,
				'user_id'         => get_current_user_id(),
				'task_id'         => (int) $task_id,
				'input'           => self::clip( wp_json_encode( $input ), 20000 ),
				'created'         => WPC_Plugin::now(),
			)
		);
		$run_id                 = (int) $wpdb->insert_id;
		WPC_Backups::$run_id   = $run_id;
		WPC_Backups::$created  = array();
		$start                  = microtime( true );
		$ok                     = false;
		$data                   = null;
		$error                  = '';
		$verified               = null;

		try {
			$problem = self::validate( $input, $a['input_schema'] );
			if ( $problem ) {
				throw new WPC_Ability_Error( 'Invalid input: ' . $problem );
			}
			$data = call_user_func( $a['callback'], $input );
			if ( is_wp_error( $data ) ) {
				throw new WPC_Ability_Error( $data->get_error_message() );
			}
			if ( is_array( $data ) && array_key_exists( '_verified', $data ) ) {
				$verified = $data['_verified'];
				unset( $data['_verified'] );
			}
			$ok = ( false !== $verified ); // A failed check counts against the ability.
			if ( false === $verified ) {
				$error = 'Saved, but the check afterwards failed.';
			}
		} catch ( WPC_Ability_Error $e ) {
			$error = $e->getMessage();
		} catch ( Throwable $e ) {
			$error = 'PHP error: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
		}

		$wpdb->update(
			WPC_Plugin::table( 'runs' ),
			array(
				'output'      => self::clip( wp_json_encode( $data ), 20000 ),
				'success'     => $ok ? 1 : 0,
				'verified'    => null === $verified ? null : ( $verified ? 1 : 0 ),
				'error'       => $error,
				'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
			),
			array( 'id' => $run_id )
		);
		WPC_Backups::$run_id = 0;

		return array(
			'ok'      => $ok,
			'data'    => $data,
			'error'   => $error,
			'run_id'  => $run_id,
			'backups' => WPC_Backups::$created,
		);
	}

	/** Shape an execute() result into text for Claude. */
	public static function result_text( $r ) {
		$payload = array();
		if ( $r['ok'] ) {
			$payload['result'] = $r['data'];
		} else {
			$payload['error'] = $r['error'];
			if ( null !== $r['data'] ) {
				$payload['details'] = $r['data'];
			}
			$payload['next'] = 'Fix the problem and try again. If you learn why it failed, save it with wpc_lesson_save so it is not repeated.';
		}
		if ( $r['run_id'] ) {
			$payload['run_id'] = $r['run_id'];
		}
		if ( ! empty( $r['backups'] ) ) {
			$payload['undo'] = 'Backed up. The owner can undo this on WP-Connect → Activity.';
		}
		return self::clip( wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 250000 );
	}

	public static function clip( $s, $max ) {
		$s = (string) $s;
		return strlen( $s ) > $max ? substr( $s, 0, $max ) . '…[truncated]' : $s;
	}

	/** Light JSON-schema check for the top level of the input. */
	public static function validate( &$input, $schema ) {
		$schema = (array) $schema;
		$props  = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
		foreach ( isset( $schema['required'] ) ? (array) $schema['required'] : array() as $req ) {
			if ( ! array_key_exists( $req, $input ) || '' === $input[ $req ] || null === $input[ $req ] ) {
				return '"' . $req . '" is required.';
			}
		}
		foreach ( $input as $key => $val ) {
			if ( ! isset( $props[ $key ] ) ) {
				continue;
			}
			$p    = (array) $props[ $key ];
			$type = isset( $p['type'] ) ? $p['type'] : null;
			if ( 'integer' === $type && is_string( $val ) && ctype_digit( $val ) ) {
				$input[ $key ] = (int) $val;
				$val           = $input[ $key ];
			}
			if ( in_array( $type, array( 'array', 'object' ), true ) && is_string( $val ) ) {
				$decoded = json_decode( $val, true );
				if ( is_array( $decoded ) ) {
					$input[ $key ] = $decoded;
					$val           = $decoded;
				}
			}
			if ( 'boolean' === $type && is_string( $val ) ) {
				$input[ $key ] = in_array( strtolower( $val ), array( '1', 'true', 'yes' ), true );
				$val           = $input[ $key ];
			}
			$valid = true;
			switch ( $type ) {
				case 'string':
					$valid = is_string( $val );
					break;
				case 'integer':
					$valid = is_int( $val );
					break;
				case 'number':
					$valid = is_int( $val ) || is_float( $val );
					break;
				case 'boolean':
					$valid = is_bool( $val );
					break;
				case 'array':
					$valid = is_array( $val ) && ( empty( $val ) || array_keys( $val ) === range( 0, count( $val ) - 1 ) );
					break;
				case 'object':
					$valid = is_array( $val ) || is_object( $val );
					break;
			}
			if ( ! $valid ) {
				return '"' . $key . '" must be a ' . $type . '.';
			}
			if ( isset( $p['enum'] ) && ! in_array( $val, (array) $p['enum'], true ) ) {
				return '"' . $key . '" must be one of: ' . implode( ', ', (array) $p['enum'] ) . '.';
			}
		}
		return '';
	}

	/* ---------- Rating (1–100) ---------- */

	/**
	 * Score an ability from its last 50 runs:
	 *   60% success rate, 25% after-change checks passed, 15% owner thumbs up/down,
	 * smoothed toward 75 while there are only a few runs.
	 */
	public static function score( $name, $version = null ) {
		global $wpdb;
		static $cache = array();
		$key = $name . '|' . $version;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$t   = WPC_Plugin::table( 'runs' );
		$sql = "SELECT success, verified, feedback, error, created FROM $t WHERE ability = %s";
		$arg = array( $name );
		if ( null !== $version ) {
			$sql  .= ' AND ability_version = %d';
			$arg[] = (int) $version;
		}
		$sql .= ' ORDER BY id DESC LIMIT 50';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $arg ) );

		$n = count( $rows );
		if ( 0 === $n ) {
			return $cache[ $key ] = array(
				'score'      => null,
				'label'      => 'New',
				'runs'       => 0,
				'success'    => null,
				'verified'   => null,
				'feedback'   => null,
				'last_error' => '',
				'last_used'  => '',
			);
		}
		$succ  = 0;
		$vt    = 0;
		$vp    = 0;
		$up    = 0;
		$down  = 0;
		$error = '';
		foreach ( $rows as $r ) {
			$succ += (int) $r->success;
			if ( null !== $r->verified ) {
				++$vt;
				$vp += (int) $r->verified;
			}
			if ( null !== $r->feedback ) {
				( (int) $r->feedback > 0 ) ? ++$up : ++$down;
			}
			if ( ! $error && ! (int) $r->success && $r->error ) {
				$error = $r->error;
			}
		}
		$success  = $succ / $n;
		$verified = $vt ? $vp / $vt : $success;
		$feedback = ( $up + $down ) ? $up / ( $up + $down ) : $success;
		$raw      = 0.60 * $success + 0.25 * $verified + 0.15 * $feedback;
		$prior    = 3;
		$smoothed = ( $raw * $n + 0.75 * $prior ) / ( $n + $prior );
		$score    = max( 1, min( 100, (int) round( $smoothed * 100 ) ) );

		return $cache[ $key ] = array(
			'score'      => $score,
			'label'      => self::score_label( $score ),
			'runs'       => $n,
			'success'    => (int) round( $success * 100 ),
			'verified'   => $vt ? (int) round( $vp / $vt * 100 ) : null,
			'feedback'   => ( $up + $down ) ? array( 'up' => $up, 'down' => $down ) : null,
			'last_error' => $error,
			'last_used'  => $rows[0]->created,
		);
	}

	public static function score_label( $score ) {
		if ( null === $score ) {
			return 'New';
		}
		if ( $score >= 90 ) {
			return 'Excellent';
		}
		if ( $score >= 75 ) {
			return 'Good';
		}
		if ( $score >= 50 ) {
			return 'Needs work';
		}
		return 'Poor';
	}

	/* ---------- Lessons ---------- */

	public static function lessons( $topic, $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'lessons' ) . ' WHERE topic = %s ORDER BY id DESC LIMIT %d', $topic, $limit )
		);
	}

	public static function add_lesson( $topic, $lesson, $source = 'claude' ) {
		global $wpdb;
		$topic  = sanitize_key( $topic );
		$lesson = trim( wp_strip_all_tags( (string) $lesson ) );
		if ( '' === $topic || '' === $lesson ) {
			return 0;
		}
		$lesson = mb_substr( $lesson, 0, 300 );
		$t      = WPC_Plugin::table( 'lessons' );
		$dupe   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE topic = %s AND lesson = %s", $topic, $lesson ) );
		if ( $dupe ) {
			return (int) $dupe;
		}
		$wpdb->insert(
			$t,
			array(
				'topic'   => $topic,
				'lesson'  => $lesson,
				'source'  => $source,
				'created' => WPC_Plugin::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		// Keep the 50 newest per topic.
		$keep = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE topic = %s ORDER BY id DESC LIMIT 50", $topic ) );
		if ( count( $keep ) >= 50 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE topic = %s AND id < %d", $topic, min( $keep ) ) );
		}
		return $id;
	}

	/* ---------- Custom (Claude-written) abilities ---------- */

	public static function custom_active() {
		global $wpdb;
		static $rows = null;
		if ( null === $rows ) {
			$t    = WPC_Plugin::table( 'custom' );
			$rows = $wpdb->get_results( "SELECT * FROM $t WHERE status = 'active' ORDER BY version DESC" );
			$seen = array();
			foreach ( $rows as $i => $r ) {
				if ( isset( $seen[ $r->name ] ) ) {
					unset( $rows[ $i ] );
				}
				$seen[ $r->name ] = true;
			}
		}
		return $rows;
	}

	public static function custom_rows( $status = null ) {
		global $wpdb;
		$t = WPC_Plugin::table( 'custom' );
		if ( $status ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = %s ORDER BY id DESC", $status ) );
		}
		return $wpdb->get_results( "SELECT * FROM $t ORDER BY id DESC" );
	}

	public static function custom_row( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'custom' ) . ' WHERE id = %d', $id ) );
	}

	private static function custom_to_ability( $row ) {
		$schema = json_decode( (string) $row->input_schema, true );
		return array(
			'name'         => $row->name,
			'label'        => $row->label ? $row->label : $row->name,
			'category'     => 'custom',
			'description'  => (string) $row->description,
			'input_schema' => is_array( $schema ) ? $schema : array( 'type' => 'object', 'properties' => new stdClass() ),
			'writes'       => (bool) $row->writes,
			'risky'        => (bool) $row->risky,
			'modes'        => array( 'full', 'abilities', 'agent' ),
			'agent'        => true,
			'available'    => null,
			'locked'       => false,
			'custom'       => true,
			'custom_id'    => (int) $row->id,
			'version'      => (int) $row->version,
			'callback'     => function ( $input ) use ( $row ) {
				return WPC_Abilities::run_custom( $row, $input );
			},
		);
	}

	/** Wrap ability code as a closure body. */
	private static function wrap( $code ) {
		return 'return function( array $input ) { ' . "\n" . $code . "\n" . ' };';
	}

	/** Syntax-check code without running it. Returns '' when fine. */
	public static function lint( $code ) {
		if ( preg_match( '/^\s*<\?php/i', $code ) ) {
			return 'Leave out the opening <?php tag; send only the function body.';
		}
		try {
			eval( 'return null; ' . self::wrap( $code ) ); // phpcs:ignore -- parse only, never runs past "return null".
		} catch ( ParseError $e ) {
			return 'Syntax error on line ' . max( 1, $e->getLine() - 1 ) . ': ' . $e->getMessage();
		}
		return '';
	}

	public static function run_custom( $row, $input ) {
		if ( ! hash_equals( (string) $row->code_hash, hash( 'sha256', (string) $row->code ) ) ) {
			throw new WPC_Ability_Error( 'This ability\'s code changed after it was approved, so it was blocked. Ask the owner to review it again.' );
		}
		$fn = eval( self::wrap( $row->code ) ); // phpcs:ignore -- owner-approved ability code.
		if ( ! is_callable( $fn ) ) {
			throw new WPC_Ability_Error( 'Ability code did not compile.' );
		}
		$out = $fn( $input );
		return null === $out ? array( 'done' => true ) : $out;
	}

	/** Save a new ability (or a new version of one) as pending approval. */
	public static function propose( $args, $is_improvement = false ) {
		global $wpdb;
		$name = sanitize_key( isset( $args['name'] ) ? $args['name'] : '' );
		$name = str_replace( '-', '_', $name );
		if ( ! preg_match( '/^[a-z][a-z0-9_]{2,60}$/', $name ) ) {
			throw new WPC_Ability_Error( 'Name must be lowercase letters, numbers and underscores, 3–60 characters, starting with a letter.' );
		}
		self::load();
		if ( isset( self::$builtin[ $name ] ) ) {
			throw new WPC_Ability_Error( '"' . $name . '" is a built-in ability. Pick another name. To improve a built-in ability, save lessons instead.' );
		}
		$t      = WPC_Plugin::table( 'custom' );
		$latest = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE name = %s ORDER BY version DESC LIMIT 1", $name ) );
		if ( $is_improvement && ! $latest ) {
			throw new WPC_Ability_Error( 'No custom ability called "' . $name . '" exists yet. Use wpc_ability_create.' );
		}
		if ( ! $is_improvement && $latest && 'rejected' !== $latest->status ) {
			throw new WPC_Ability_Error( '"' . $name . '" already exists. Use wpc_ability_improve to submit a better version.' );
		}

		$code = isset( $args['code'] ) ? (string) $args['code'] : ( $latest ? (string) $latest->code : '' );
		if ( '' === trim( $code ) ) {
			throw new WPC_Ability_Error( 'code is required.' );
		}
		$lint = self::lint( $code );
		if ( $lint ) {
			throw new WPC_Ability_Error( $lint );
		}

		$schema = isset( $args['input_schema'] ) ? $args['input_schema'] : ( $latest ? json_decode( (string) $latest->input_schema, true ) : null );
		if ( is_string( $schema ) ) {
			$schema = json_decode( $schema, true );
		}
		if ( ! is_array( $schema ) ) {
			$schema = array( 'type' => 'object', 'properties' => new stdClass() );
		}
		$schema['type'] = 'object';

		$pick = function ( $key, $default ) use ( $args, $latest ) {
			if ( isset( $args[ $key ] ) ) {
				return $args[ $key ];
			}
			return $latest ? $latest->$key : $default;
		};

		// Supersede any older pending proposal for this name.
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'superseded' WHERE name = %s AND status = 'pending'", $name ) );

		$wpdb->insert(
			$t,
			array(
				'name'         => $name,
				'version'      => $latest ? (int) $latest->version + 1 : 1,
				'label'        => sanitize_text_field( $pick( 'label', $name ) ),
				'description'  => sanitize_textarea_field( $pick( 'description', '' ) ),
				'category'     => 'custom',
				'input_schema' => wp_json_encode( $schema ),
				'code'         => $code,
				'code_hash'    => '',
				'writes'       => ! empty( $pick( 'writes', 0 ) ) ? 1 : 0,
				'risky'        => ! empty( $pick( 'risky', 0 ) ) ? 1 : 0,
				'status'       => 'pending',
				'change_note'  => sanitize_textarea_field( isset( $args['change_note'] ) ? $args['change_note'] : '' ),
				'created'      => WPC_Plugin::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function approve( $id ) {
		global $wpdb;
		$row = self::custom_row( $id );
		if ( ! $row || 'pending' !== $row->status ) {
			return false;
		}
		$t = WPC_Plugin::table( 'custom' );
		// The previous active version is kept as history.
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'retired' WHERE name = %s AND status = 'active'", $row->name ) );
		$wpdb->update(
			$t,
			array(
				'status'    => 'active',
				'code_hash' => hash( 'sha256', (string) $row->code ),
				'approved'  => WPC_Plugin::now(),
			),
			array( 'id' => (int) $id )
		);
		return true;
	}

	public static function reject( $id ) {
		global $wpdb;
		return (bool) $wpdb->update( WPC_Plugin::table( 'custom' ), array( 'status' => 'rejected' ), array( 'id' => (int) $id, 'status' => 'pending' ) );
	}

	/** Roll back to a retired version. */
	public static function restore_version( $id ) {
		global $wpdb;
		$row = self::custom_row( $id );
		if ( ! $row || 'retired' !== $row->status ) {
			return false;
		}
		$t = WPC_Plugin::table( 'custom' );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'retired' WHERE name = %s AND status = 'active'", $row->name ) );
		$wpdb->update( $t, array( 'status' => 'active' ), array( 'id' => (int) $id ) );
		return true;
	}

	public static function delete_custom( $name ) {
		global $wpdb;
		$wpdb->delete( WPC_Plugin::table( 'custom' ), array( 'name' => $name ) );
	}
}
