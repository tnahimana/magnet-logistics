<?php
defined( 'ABSPATH' ) || exit;

/**
 * Skills: saved step-by-step jobs that tell Claude which abilities to use,
 * in what order, and what to check. Abilities are what Claude can do;
 * skills are how to do a whole job well.
 */
class WPC_Skills {

	const CUSTOM    = 'wpc_skills_custom';
	const OVERRIDES = 'wpc_skills_overrides';
	const SETTINGS  = 'wpc_skill_settings';
	const REPORTS   = 'wpc_reports';

	public static function init() {
		add_action( 'wpc_register_abilities', array( __CLASS__, 'register_abilities' ) );
	}

	public static function fix_modes() {
		return array(
			'ask'    => 'Ask me before each change',
			'safe'   => 'Fix safe things, ask before risky ones',
			'report' => 'Report only, change nothing',
		);
	}

	/* ---------- Built-in skills ---------- */

	public static function builtin() {
		return array(
			'auto-optimize' => array(
				'title'       => 'Auto-Optimize',
				'description' => 'Full site audit and tune-up: finds why the site is slow and fixes it, compresses images, writes missing alt text, cleans the database, checks plugins for vulnerabilities and conflicts, and fixes broken links. Ends with a before/after report.',
				'icon'        => 'dashicons-performance',
				'abilities'   => array( 'wpc_site_overview', 'speed_audit', 'image_compress', 'media_list', 'media_set_alt', 'db_cleanup_preview', 'db_cleanup', 'plugin_security_check', 'plugin_update', 'plugin_conflicts', 'broken_links', 'link_fix', 'wpc_report_save' ),
				'options'     => array( 'fix_mode' => 'safe' ),
				'instructions' => self::auto_optimize_text(),
			),
		);
	}

	private static function auto_optimize_text() {
		return <<<TXT
# Auto-Optimize

Goal: make this site faster, cleaner and safer, then give the owner a clear before/after report.

Fix mode: {fix_mode}
- "ask": explain each change and wait for the owner's OK before making it.
- "safe": make the safe changes yourself (image compression, alt text, fixing internal links). Always ask first before risky ones: db_cleanup, plugin_update, installing or switching off plugins.
- "report": change nothing. Audit everything and report what you would fix.
In AI Agent mode, risky steps pause for the owner's approval automatically.

## Steps

1. **Baseline.** Call wpc_site_overview, then speed_audit. Note the speed_score and the main causes. This is your "before".

2. **Images.** From speed_audit's large_images, call image_compress in batches of 10 ids until all are done (or until 50 images, then tell the owner how many are left). Add up saved_kb.

3. **Alt text.** Call media_list with missing_alt true (limit 200). For each image, write short, specific alt text (5–12 words) from the file name, title and where it's used. Don't start with "image of". Skip purely decorative files like spacers. Save with media_set_alt, 50 at a time.

4. **Database.** Call db_cleanup_preview. If there is meaningful junk, ask the owner (it can't be undone; suggest a host backup first), then run db_cleanup. Call it again if revisions remain.

5. **Plugin security.** Call plugin_security_check. Vulnerable or removed plugins are the top priority in the report. Offer plugin_update for plugins with updates, but never update without the owner's OK. If there's no vulnerability database connected, say so once.

6. **Plugin conflicts.** Call plugin_conflicts. Report overlapping plugins (recommend which one to keep and why), plugins throwing errors, and any paused after a crash. Never switch plugins off yourself.

7. **Broken links.** Call broken_links, passing next_offset until done is true (stop after 10 batches and say how far you got). For internal links, fix with link_fix when the correct new address is obvious. Otherwise list them for the owner. Treat 403/999 from big sites as "check by hand".

8. **Caching.** If speed_audit found no caching plugin, recommend one that suits the host and offer to install it (plugin_install, then plugin_activate). Only with the owner's OK.

9. **After.** Run speed_audit again and compare with step 1.

10. **Report.** Call wpc_report_save with skill "auto-optimize", score_before and score_after, a 2–3 sentence summary, and sections for Speed, Images, Alt text, Database, Security, Conflicts, Broken links. Each section has a status (good, warn or bad) and short items saying what you found and what you did. Then tell the owner the same in plain English, top problems first.

## Rules
- Never touch plugins, the database or settings outside these steps.
- If a step fails, note it, save a lesson with wpc_lesson_save if you learned why, and carry on with the next step.
- Don't claim something was fixed unless the ability said it was.
TXT;
	}

	/* ---------- Storage ---------- */

	public static function custom() {
		$c = get_option( self::CUSTOM, array() );
		return is_array( $c ) ? $c : array();
	}

	/** Every skill with its effective instructions and settings. */
	public static function all() {
		$out       = array();
		$overrides = (array) get_option( self::OVERRIDES, array() );
		$settings  = (array) get_option( self::SETTINGS, array() );
		foreach ( self::builtin() as $slug => $s ) {
			$s['slug']     = $slug;
			$s['builtin']  = true;
			$s['edited']   = isset( $overrides[ $slug ] );
			$s['default_instructions'] = $s['instructions'];
			if ( isset( $overrides[ $slug ] ) ) {
				$s['instructions'] = $overrides[ $slug ];
			}
			$out[ $slug ] = $s;
		}
		foreach ( self::custom() as $slug => $s ) {
			if ( isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = array_merge(
				array( 'icon' => 'dashicons-welcome-learn-more', 'abilities' => array(), 'options' => array( 'fix_mode' => 'ask' ), 'builtin' => false, 'edited' => false, 'author' => 'owner' ),
				$s,
				array( 'slug' => $slug )
			);
		}
		foreach ( $out as $slug => &$s ) {
			$s['options'] = array_merge( isset( $s['options'] ) ? $s['options'] : array(), isset( $settings[ $slug ] ) ? (array) $settings[ $slug ] : array() );
		}
		unset( $s );
		return $out;
	}

	public static function get( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	public static function save_custom( $slug, $title, $description, $instructions, $author = 'owner' ) {
		$slug = sanitize_title( $slug ? $slug : $title );
		if ( '' === $slug ) {
			return new WP_Error( 'wpc_skill', 'Give the skill a name.' );
		}
		if ( isset( self::builtin()[ $slug ] ) ) {
			return new WP_Error( 'wpc_skill', '"' . $slug . '" is a built-in skill. Edit its instructions instead.' );
		}
		$c          = self::custom();
		$c[ $slug ] = array(
			'title'        => mb_substr( sanitize_text_field( $title ), 0, 80 ),
			'description'  => mb_substr( sanitize_textarea_field( $description ), 0, 500 ),
			'instructions' => mb_substr( sanitize_textarea_field( $instructions ), 0, 12000 ),
			'abilities'    => self::abilities_mentioned( $instructions ),
			'author'       => $author,
			'created'      => isset( $c[ $slug ]['created'] ) ? $c[ $slug ]['created'] : time(),
		);
		update_option( self::CUSTOM, $c, false );
		return $slug;
	}

	public static function delete_custom( $slug ) {
		$c = self::custom();
		unset( $c[ $slug ] );
		update_option( self::CUSTOM, $c, false );
	}

	public static function abilities_mentioned( $text ) {
		$found = array();
		foreach ( array_keys( WPC_Abilities::all() ) as $name ) {
			if ( false !== strpos( $text, $name ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	public static function set_option( $slug, $key, $value ) {
		$s                  = (array) get_option( self::SETTINGS, array() );
		$s[ $slug ][ $key ] = $value;
		update_option( self::SETTINGS, $s, false );
	}

	public static function set_override( $slug, $text ) {
		$o = (array) get_option( self::OVERRIDES, array() );
		if ( null === $text ) {
			unset( $o[ $slug ] );
		} else {
			$o[ $slug ] = $text;
		}
		update_option( self::OVERRIDES, $o, false );
	}

	/** Average rating of the abilities a skill uses (only ones that have been rated). */
	public static function health( $skill ) {
		$scores = array();
		foreach ( $skill['abilities'] as $name ) {
			$s = WPC_Abilities::score( $name );
			if ( null !== $s['score'] ) {
				$scores[] = $s['score'];
			}
		}
		return $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : null;
	}

	/** What Claude needs to run the skill right now. */
	public static function for_claude( $skill ) {
		$mode    = isset( $skill['options']['fix_mode'] ) ? $skill['options']['fix_mode'] : 'ask';
		$usable  = WPC_Abilities::usable( 'chat' );
		$missing = array();
		foreach ( $skill['abilities'] as $name ) {
			if ( ! isset( $usable[ $name ] ) ) {
				$missing[] = $name;
			}
		}
		return array(
			'skill'        => $skill['slug'],
			'title'        => $skill['title'],
			'fix_mode'     => $mode,
			'instructions' => str_replace( '{fix_mode}', $mode . ' (' . self::fix_modes()[ $mode ] . ')', $skill['instructions'] ),
			'unavailable_abilities' => $missing,
			'note'         => $missing ? 'Some abilities this skill uses are turned off or not allowed in this mode. Skip those steps and mention it in the report.' : '',
		);
	}

	/* ---------- Reports ---------- */

	public static function reports( $skill = null ) {
		$r = get_option( self::REPORTS, array() );
		$r = is_array( $r ) ? $r : array();
		if ( $skill ) {
			$r = array_values( array_filter( $r, function ( $x ) use ( $skill ) { return $x['skill'] === $skill; } ) );
		}
		return $r;
	}

	public static function add_report( $report ) {
		$r = self::reports();
		array_unshift( $r, $report );
		update_option( self::REPORTS, array_slice( $r, 0, 20 ), false );
	}

	/* ---------- Abilities that expose skills to Claude ---------- */

	public static function register_abilities() {
		WPC_Abilities::register(
			array(
				'name'        => 'wpc_skills_list',
				'label'       => 'List skills',
				'category'    => 'core',
				'description' => 'List the skills saved on this site. A skill is a step-by-step job (like auto-optimize) that tells you which abilities to use and in what order. When the owner asks for a whole job, check here first.',
				'callback'    => function () {
					$out = array();
					foreach ( WPC_Skills::all() as $s ) {
						$out[] = array( 'skill' => $s['slug'], 'title' => $s['title'], 'description' => $s['description'] );
					}
					return array( 'skills' => $out, 'how' => 'Call wpc_skill_get with the skill name, then follow its instructions.' );
				},
			)
		);

		WPC_Abilities::register(
			array(
				'name'         => 'wpc_skill_get',
				'label'        => 'Load a skill',
				'category'     => 'core',
				'description'  => 'Load a skill\'s full instructions and the owner\'s settings for it (like fix mode), then follow them step by step.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array( 'skill' => array( 'type' => 'string', 'description' => 'e.g. auto-optimize' ) ),
					'required'   => array( 'skill' ),
				),
				'callback'     => function ( $input ) {
					$s = WPC_Skills::get( sanitize_title( $input['skill'] ) );
					if ( ! $s ) {
						throw new WPC_Ability_Error( 'No skill called "' . $input['skill'] . '". Use wpc_skills_list.' );
					}
					return WPC_Skills::for_claude( $s );
				},
			)
		);

		WPC_Abilities::register(
			array(
				'name'         => 'wpc_skill_save',
				'label'        => 'Save a skill',
				'category'     => 'core',
				'writes'       => true,
				'description'  => 'Save a new skill (a reusable step-by-step job) when the owner asks you to turn a workflow into one. Write clear numbered steps that name the abilities to call. Built-in skills can\'t be overwritten. The owner can edit or delete it on WP-Connect → Skills.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'skill'        => array( 'type' => 'string', 'description' => 'short-name-with-dashes' ),
						'title'        => array( 'type' => 'string' ),
						'description'  => array( 'type' => 'string' ),
						'instructions' => array( 'type' => 'string', 'description' => 'Numbered steps naming the abilities to use.' ),
					),
					'required'   => array( 'skill', 'title', 'description', 'instructions' ),
				),
				'callback'     => function ( $input ) {
					$slug = WPC_Skills::save_custom( $input['skill'], $input['title'], $input['description'], $input['instructions'], 'claude' );
					if ( is_wp_error( $slug ) ) {
						throw new WPC_Ability_Error( $slug->get_error_message() );
					}
					return array( 'saved' => $slug, 'view' => admin_url( 'admin.php?page=wp-connect&tab=skills' ) );
				},
			)
		);

		WPC_Abilities::register(
			array(
				'name'         => 'wpc_report_save',
				'label'        => 'Save a report',
				'category'     => 'core',
				'description'  => 'Save the result of a skill run so the owner can read it on WP-Connect → Skills. sections is a list of {title, status: good|warn|bad, items: [short lines]}.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'skill'        => array( 'type' => 'string' ),
						'summary'      => array( 'type' => 'string' ),
						'score_before' => array( 'type' => 'integer' ),
						'score_after'  => array( 'type' => 'integer' ),
						'sections'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'title'  => array( 'type' => 'string' ),
									'status' => array( 'type' => 'string', 'enum' => array( 'good', 'warn', 'bad' ) ),
									'items'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
								),
							),
						),
					),
					'required'   => array( 'skill', 'summary', 'sections' ),
				),
				'callback'     => function ( $input ) {
					$sections = array();
					foreach ( array_slice( (array) $input['sections'], 0, 15 ) as $sec ) {
						$sections[] = array(
							'title'  => sanitize_text_field( isset( $sec['title'] ) ? $sec['title'] : '' ),
							'status' => isset( $sec['status'] ) && in_array( $sec['status'], array( 'good', 'warn', 'bad' ), true ) ? $sec['status'] : 'warn',
							'items'  => array_map( 'sanitize_text_field', array_slice( (array) ( isset( $sec['items'] ) ? $sec['items'] : array() ), 0, 30 ) ),
						);
					}
					WPC_Skills::add_report(
						array(
							'id'           => wp_generate_uuid4(),
							'skill'        => sanitize_title( $input['skill'] ),
							'created'      => time(),
							'summary'      => sanitize_textarea_field( $input['summary'] ),
							'score_before' => isset( $input['score_before'] ) ? (int) $input['score_before'] : null,
							'score_after'  => isset( $input['score_after'] ) ? (int) $input['score_after'] : null,
							'sections'     => $sections,
						)
					);
					return array( 'saved' => true, 'view' => admin_url( 'admin.php?page=wp-connect&tab=skills' ) );
				},
			)
		);
	}
}

WPC_Skills::init();
