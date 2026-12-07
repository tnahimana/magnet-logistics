<?php
defined( 'ABSPATH' ) || exit;

/**
 * AI Agent mode: the plugin talks to an AI provider (Claude, OpenAI/Codex,
 * Gemini, Grok and others, see WPC_Providers) with the owner's own key, so
 * jobs run without anyone chatting. The AI uses the same abilities; risky
 * ones wait for the owner's approval on the dashboard.
 */
class WPC_Agent {

	public static function init() {
		add_action( 'wpc_agent_tick', array( __CLASS__, 'tick' ) );
		add_action( 'wpc_agent_scheduler', array( __CLASS__, 'scheduler' ) );
	}

	public static function enabled() {
		return 'agent' === WPC_Plugin::mode();
	}

	/* ---------- Tasks ---------- */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'tasks' ) . ' WHERE id = %d', $id ) );
	}

	public static function recent( $limit = 20 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'tasks' ) . ' ORDER BY id DESC LIMIT %d', $limit ) );
	}

	private static function update( $id, $fields ) {
		global $wpdb;
		$fields['updated'] = WPC_Plugin::now();
		$wpdb->update( WPC_Plugin::table( 'tasks' ), $fields, array( 'id' => (int) $id ) );
	}

	public static function create( $prompt, $recurrence = 'once', $user_id = 0, $status = 'queued', $run_at = null ) {
		global $wpdb;
		$wpdb->insert(
			WPC_Plugin::table( 'tasks' ),
			array(
				'prompt'     => $prompt,
				'user_id'    => $user_id ? $user_id : get_current_user_id(),
				'status'     => $status,
				'recurrence' => in_array( $recurrence, array( 'once', 'daily', 'weekly' ), true ) ? $recurrence : 'once',
				'run_at'     => $run_at,
				'messages'   => wp_json_encode( array() ),
				'log'        => wp_json_encode( array() ),
				'created'    => WPC_Plugin::now(),
				'updated'    => WPC_Plugin::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( 'queued' === $status ) {
			self::schedule_tick( $id );
		}
		return $id;
	}

	public static function schedule_tick( $id ) {
		wp_schedule_single_event( time(), 'wpc_agent_tick', array( (int) $id ) );
		spawn_cron();
	}

	public static function cancel( $id ) {
		self::update( $id, array( 'status' => 'cancelled', 'pending' => null ) );
		self::log( $id, 'info', 'Cancelled by the owner.' );
	}

	public static function log( $id, $type, $text ) {
		$task = self::get( $id );
		if ( ! $task ) {
			return;
		}
		$log   = json_decode( (string) $task->log, true );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			't'    => time(),
			'type' => $type,
			'text' => WPC_Abilities::clip( $text, 1500 ),
		);
		self::update( $id, array( 'log' => wp_json_encode( array_slice( $log, -200 ) ) ) );
	}

	/** Run one step if the job is waiting and nobody else is running it. Used by cron and by the dashboard poll. */
	public static function maybe_tick( $id ) {
		$task = self::get( $id );
		if ( $task && in_array( $task->status, array( 'queued', 'running' ), true ) ) {
			self::tick( $id );
		}
	}

	/* ---------- The loop ---------- */

	public static function tick( $id ) {
		$id   = (int) $id;
		$lock = 'wpc_task_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 180 );

		try {
			$task = self::get( $id );
			if ( ! $task || ! in_array( $task->status, array( 'queued', 'running' ), true ) ) {
				return;
			}
			if ( ! self::enabled() ) {
				self::update( $id, array( 'status' => 'failed', 'result' => 'AI Agent mode is off or the AI provider has no API key.' ) );
				return;
			}
			// A job keeps the provider it started with: each one stores the conversation in its own format.
			$provider = self::provider_for( $task );
			if ( ! WPC_Providers::ready( $provider ) ) {
				$msg = WPC_Providers::label( $provider ) . ' (which started this job) has no API key any more. Add it back in Settings, or run the job again.';
				self::update( $id, array( 'status' => 'failed', 'result' => $msg ) );
				self::log( $id, 'error', $msg );
				return;
			}
			if ( $task->user_id ) {
				wp_set_current_user( (int) $task->user_id );
			}
			if ( 'queued' === $task->status ) {
				self::update( $id, array( 'status' => 'running', 'provider' => $provider ) );
				self::log( $id, 'info', 'Started with ' . WPC_Providers::label( $provider, true ) . '.' );
			}

			$messages = json_decode( (string) $task->messages, true );
			if ( ! $messages ) {
				$messages = WPC_Providers::start( $provider, $task->prompt );
			}

			$max = max( 3, (int) WPC_Plugin::get( 'agent_max_steps' ) );
			if ( (int) $task->steps >= $max ) {
				self::finish( $task, 'Stopped after ' . $max . ' steps (the limit in Settings). Run the job again or raise the limit to let it continue.' );
				return;
			}

			$reply = WPC_Providers::call( $provider, $messages, self::tools(), self::system_prompt() );
			if ( is_wp_error( $reply ) ) {
				self::update( $id, array( 'status' => 'failed', 'result' => $reply->get_error_message() ) );
				self::log( $id, 'error', $reply->get_error_message() );
				return;
			}

			foreach ( $reply['append'] as $item ) {
				$messages[] = $item;
			}
			foreach ( $reply['texts'] as $text ) {
				self::log( $id, 'text', $text );
			}
			$calls = $reply['calls'];
			self::update(
				$id,
				array(
					'messages' => wp_json_encode( $messages ),
					'steps'    => (int) $task->steps + 1,
				)
			);

			if ( ! $calls ) {
				self::finish( self::get( $id ), implode( "\n\n", $reply['texts'] ) );
				return;
			}

			$results = array();
			$waiting = array();
			$usable  = WPC_Abilities::usable( 'agent' );
			foreach ( $calls as $call ) {
				$a = isset( $usable[ $call['name'] ] ) ? $usable[ $call['name'] ] : null;
				if ( $a && WPC_Abilities::needs_approval( $a ) ) {
					$waiting[] = $call;
					self::log( $id, 'approval', 'Waiting for your approval: ' . $a['label'] . ' ' . wp_json_encode( $call['input'] ) );
					continue;
				}
				$results[] = self::run_call( $id, $call );
			}

			if ( $waiting ) {
				self::update(
					$id,
					array(
						'status'  => 'needs_approval',
						'pending' => wp_json_encode( array( 'results' => $results, 'waiting' => $waiting ) ),
					)
				);
				self::notify_approval( $id );
				return;
			}

			self::add_results( $id, $provider, $results );
			self::schedule_tick( $id );
		} finally {
			delete_transient( $lock );
		}
	}

	private static function provider_for( $task ) {
		if ( ! empty( $task->provider ) && WPC_Providers::get( $task->provider ) ) {
			return $task->provider;
		}
		// Jobs from before 1.3 were always Claude; new jobs use whichever provider is chosen now.
		return json_decode( (string) $task->messages, true ) ? 'anthropic' : WPC_Providers::active();
	}

	private static function add_results( $id, $provider, $results ) {
		$messages = json_decode( (string) self::get( $id )->messages, true );
		foreach ( WPC_Providers::results_items( $provider, $results ) as $item ) {
			$messages[] = $item;
		}
		self::update( $id, array( 'messages' => wp_json_encode( $messages ) ) );
	}

	/** Calls are normalized: id, name, input. */
	private static function run_call( $task_id, $call ) {
		$r = WPC_Abilities::execute( $call['name'], (array) $call['input'], 'agent', $task_id );
		self::log( $task_id, $r['ok'] ? 'tool' : 'error', $call['name'] . ( $r['ok'] ? ' ✓' : ' ✗ ' . $r['error'] ) );
		return array(
			'id'       => $call['id'],
			'name'     => $call['name'],
			'content'  => WPC_Abilities::result_text( $r ),
			'is_error' => ! $r['ok'],
		);
	}

	/** Pending items saved by 1.2 used Anthropic's shape. */
	private static function normalize_pending( $items ) {
		$out = array();
		foreach ( (array) $items as $i ) {
			if ( isset( $i['tool_use_id'] ) ) {
				$i = array( 'id' => $i['tool_use_id'], 'name' => '', 'content' => $i['content'], 'is_error' => ! empty( $i['is_error'] ) );
			} elseif ( isset( $i['type'] ) && 'tool_use' === $i['type'] ) {
				$i = array( 'id' => $i['id'], 'name' => $i['name'], 'input' => (array) $i['input'] );
			}
			$out[] = $i;
		}
		return $out;
	}

	/** Owner approved or declined the waiting actions. */
	public static function resolve( $id, $approve ) {
		$task = self::get( $id );
		if ( ! $task || 'needs_approval' !== $task->status ) {
			return;
		}
		if ( $task->user_id ) {
			wp_set_current_user( (int) $task->user_id );
		}
		$pending = json_decode( (string) $task->pending, true );
		$results = self::normalize_pending( isset( $pending['results'] ) ? $pending['results'] : array() );
		foreach ( self::normalize_pending( isset( $pending['waiting'] ) ? $pending['waiting'] : array() ) as $call ) {
			if ( $approve ) {
				self::log( $id, 'info', 'You approved ' . $call['name'] . '.' );
				$results[] = self::run_call( $id, $call );
			} else {
				self::log( $id, 'info', 'You declined ' . $call['name'] . '.' );
				$results[] = array(
					'id'       => $call['id'],
					'name'     => $call['name'],
					'content'  => 'The site owner declined this action. Do not retry it; continue without it or explain what you would need.',
					'is_error' => true,
				);
			}
		}
		self::add_results( $id, self::provider_for( $task ), $results );
		self::update(
			$id,
			array(
				'pending' => null,
				'status'  => 'running',
			)
		);
		self::schedule_tick( $id );
	}

	private static function finish( $task, $result ) {
		self::update(
			$task->id,
			array(
				'status' => 'done',
				'result' => '' !== trim( (string) $result ) ? $result : 'Done.',
			)
		);
		self::log( $task->id, 'info', 'Finished.' );

		if ( WPC_Plugin::get( 'email_on_done' ) ) {
			wp_mail(
				get_option( 'admin_email' ),
				'[' . get_bloginfo( 'name' ) . '] Your WP-Connect agent finished a job',
				"Job: " . $task->prompt . "\n\nResult:\n" . wp_strip_all_tags( (string) $result ) . "\n\nDetails: " . admin_url( 'admin.php?page=wp-connect&tab=agent&task=' . (int) $task->id )
			);
		}

		if ( 'once' !== $task->recurrence ) {
			$next = time() + ( 'weekly' === $task->recurrence ? WEEK_IN_SECONDS : DAY_IN_SECONDS );
			self::create( $task->prompt, $task->recurrence, (int) $task->user_id, 'scheduled', gmdate( 'Y-m-d H:i:s', $next ) );
		}
	}

	private static function notify_approval( $id ) {
		if ( ! WPC_Plugin::get( 'email_on_done' ) ) {
			return;
		}
		$task = self::get( $id );
		wp_mail(
			get_option( 'admin_email' ),
			'[' . get_bloginfo( 'name' ) . '] Your WP-Connect agent needs your OK',
			"The agent wants to do something that needs your approval.\n\nJob: " . $task->prompt . "\n\nReview it here: " . admin_url( 'admin.php?page=wp-connect&tab=agent&task=' . (int) $id )
		);
	}

	public static function scheduler() {
		global $wpdb;
		$t   = WPC_Plugin::table( 'tasks' );
		$due = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'scheduled' AND run_at <= %s", WPC_Plugin::now() ) );
		foreach ( $due as $id ) {
			self::update( $id, array( 'status' => 'queued' ) );
			self::schedule_tick( (int) $id );
		}
	}

	/* ---------- Model ---------- */

	private static function system_prompt() {
		return 'You are the AI agent for the WordPress site "' . get_bloginfo( 'name' ) . '" (' . home_url( '/' ) . '), running inside the WP-Connect plugin. '
			. 'The site owner gave you a job and is not watching live. Work it out step by step using your tools, then finish with a short plain-English summary for the owner: what you did, links to anything you made, and anything they need to do. '
			. 'Rules: start with wpc_site_overview and wpc_playbook topic site_care (topic content for pages and posts). Read before you write. '
			. 'Some actions pause for the owner\'s approval; that is normal. If the owner declines one, carry on without it. '
			. 'When something fails and you learn why, save a lesson with wpc_lesson_save. Don\'t invent results: if you couldn\'t do something, say so. Keep going until the job is done, but stop when it is.';
	}

	/** Abilities as generic tools; WPC_Providers turns them into each API's format. */
	public static function tools() {
		$tools = array();
		foreach ( WPC_Abilities::usable( 'agent' ) as $a ) {
			$def     = WPC_Abilities::tool_definition( $a );
			$tools[] = array(
				'name'        => $def['name'],
				'description' => mb_substr( $def['description'], 0, 4000 ),
				'schema'      => $def['inputSchema'],
			);
		}
		return $tools;
	}

	/** Quick check that a provider's key works. */
	public static function test_key( $provider = null ) {
		return WPC_Providers::test( $provider ? $provider : WPC_Providers::active() );
	}
}
