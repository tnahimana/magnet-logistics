<?php
defined( 'ABSPATH' ) || exit;

/**
 * Core abilities: site overview, playbook, lessons, ratings, and the tools
 * Claude uses to write and improve its own abilities.
 */

function wpc_playbook_text( $topic ) {
	$books = array(
		'general'   => "How to work on this site with WP-Connect:\n"
			. "1. Start with wpc_site_overview so you know the theme, builder and mode.\n"
			. "2. Read the site_care playbook before changing anything, and the content playbook before creating or editing pages and posts.\n"
			. "3. Every change is backed up and can be undone by the owner, but still work carefully: read before you write.\n"
			. "4. Explain changes in plain English for a non-technical owner.\n"
			. "5. After a change, look at the check result. If a check fails, fix it and run again.\n"
			. "6. When something fails and you find out why, call wpc_lesson_save with a short, specific lesson for that ability. Lessons appear in the ability's description from then on, so the next run goes right first time.\n"
			. "7. If the owner says a result was wrong or good, call wpc_run_feedback with the run_id. That feeds the ability's 1–100 rating.\n"
			. "8. If you keep needing something no ability does, write one with wpc_ability_create (the owner approves it first). Read the 'abilities' playbook first.",

		'content'   => "Pages and posts:\n"
			. "- Find things with content_list, then read the one you'll change with content_get. Never edit blind.\n"
			. "- content_create saves a draft by default and returns a private preview link. Show the owner that link.\n"
			. "- content_update only changes the fields you send. A backup and a WordPress revision are kept.\n"
			. "- Elementor pages (elementor: true) show the Elementor layout, not the content field. Edit them by sending the full elementor_data array you got from content_get, changed. Keep every element id.\n"
			. "- Making anything live (publish, schedule, or editing a page that's already live) needs 'Allow Claude to publish' on WP-Connect → Settings. content_get and wpc_site_overview show can_publish / allow_publish.\n"
			. "- content_publish makes a draft live, schedules it with a date, or takes it back to draft. Check the result's check.passed and tell the owner the live link.",

		'site_care' => "Site care:\n"
			. "- site_health gives versions, updates and warnings. Start there.\n"
			. "- plugin_install only installs from the official WordPress.org directory by slug. It installs inactive; activate as a separate step with plugin_activate, which checks the site still loads and switches the plugin off again if it doesn't.\n"
			. "- plugin_update cannot be undone automatically. Tell the owner before updating.\n"
			. "- seo_check and seo_set_meta work with Yoast, Rank Math, or SEOPress if one is active.\n"
			. "- media_list with missing_alt finds images without alt text; media_set_alt fixes them.",

		'abilities' => "Writing a new ability (wpc_ability_create):\n"
			. "- code is the BODY of a PHP function: function( array \$input ) { YOUR CODE }. No <?php tag.\n"
			. "- Return an array (it becomes the result Claude sees). Throw new WPC_Ability_Error('message') when it can't do the job.\n"
			. "- Before changing anything, take a backup: WPC_Backups::post( \$post_id, 'label', array( 'meta_key' ) ) for posts, WPC_Backups::option( 'option_name', 'label' ) for options. That gives the owner Undo.\n"
			. "- Use WordPress functions, sanitize every input, no echo/print, no exit/die, no named functions or classes (use closures), no file writes outside uploads.\n"
			. "- To check the site after a change, return '_verified' => WPC_Verify::check_url( home_url( '/' ) )['verified'].\n"
			. "- Set writes=true if it changes anything, risky=true if it could break the site or change how the whole site looks.\n"
			. "- input_schema is a JSON schema object describing the inputs.\n"
			. "- The owner reviews the code on WP-Connect → Abilities before it goes live. Explain in plain English what it does.\n"
			. "- To fix a weak ability, use wpc_abilities_report to see its rating and last errors, then wpc_ability_improve with the new code and a change_note.",
	);
	return isset( $books[ $topic ] ) ? $books[ $topic ] : '';
}

WPC_Abilities::register(
	array(
		'name'        => 'wpc_site_overview',
		'label'       => 'Site overview',
		'category'    => 'core',
		'locked'      => true,
		'description' => 'Get the basics about this WordPress site: theme, page builder, SEO plugin, WP-Connect mode and what is allowed. Call this first.',
		'callback'    => function () {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$theme  = wp_get_theme();
			$active = array();
			foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
				$data     = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
				$active[] = $data['Name'] ? $data['Name'] . ' ' . $data['Version'] : $file;
			}
			$counts = wp_count_posts( 'page' );
			return array(
				'site'          => get_bloginfo( 'name' ),
				'url'           => home_url( '/' ),
				'wordpress'     => get_bloginfo( 'version' ),
				'php'           => PHP_VERSION,
				'theme'         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (child of ' . $theme->parent()->get( 'Name' ) . ')' : '' ),
				'seo_plugin'    => wpc_seo_plugin(),
				'woocommerce'   => class_exists( 'WooCommerce' ),
				'active_plugins' => $active,
				'pages'         => array(
					'published' => (int) $counts->publish,
					'drafts'    => (int) $counts->draft,
				),
				'posts'         => array(
					'published' => (int) wp_count_posts( 'post' )->publish,
					'drafts'    => (int) wp_count_posts( 'post' )->draft,
				),
				'wp_connect'    => array(
					'mode'           => WPC_Plugin::mode_label(),
					'allow_publish'  => (bool) WPC_Plugin::get( 'allow_publish' ),
					'abilities'      => count( WPC_Abilities::usable() ),
					'playbook_topics' => array( 'general', 'content', 'site_care', 'abilities' ),
				),
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'wpc_playbook',
		'label'        => 'Read the playbook',
		'category'     => 'core',
		'description'  => 'Read the how-to guide for an area before working in it, plus every lesson saved for that area. Topics: general, content, site_care, abilities.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'topic' => array(
					'type' => 'string',
					'enum' => array( 'general', 'content', 'site_care', 'abilities' ),
				),
			),
			'required'   => array( 'topic' ),
		),
		'callback'     => function ( $input ) {
			$topic   = $input['topic'];
			$lessons = array();
			// Lessons for the topic and for each ability in that category.
			$topics = array( $topic );
			foreach ( WPC_Abilities::all() as $a ) {
				if ( $a['category'] === $topic ) {
					$topics[] = $a['name'];
				}
			}
			foreach ( $topics as $t ) {
				foreach ( WPC_Abilities::lessons( $t, 20 ) as $l ) {
					$lessons[] = ( $t === $topic ? '' : '[' . $t . '] ' ) . $l->lesson;
				}
			}
			return array(
				'guide'   => wpc_playbook_text( $topic ),
				'lessons' => $lessons,
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'wpc_lesson_save',
		'label'        => 'Save a lesson',
		'category'     => 'core',
		'description'  => 'Remember something you learned on this site so the next run goes right first time. Save it against an ability name (e.g. plugin_activate) or a topic (site_care, general). Keep it short and specific, e.g. "Rank Math is the SEO plugin here, not Yoast".',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'topic'  => array( 'type' => 'string', 'description' => 'Ability name or topic.' ),
				'lesson' => array( 'type' => 'string', 'description' => 'Max 300 characters.' ),
			),
			'required'   => array( 'topic', 'lesson' ),
		),
		'callback'     => function ( $input ) {
			$id = WPC_Abilities::add_lesson( $input['topic'], $input['lesson'] );
			if ( ! $id ) {
				throw new WPC_Ability_Error( 'Lesson was empty.' );
			}
			return array( 'saved' => true, 'lesson_id' => $id );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'wpc_run_feedback',
		'label'        => 'Rate a result',
		'category'     => 'core',
		'description'  => 'Record whether a run actually did what the owner wanted. Use it when the owner says a result was good or wrong. This feeds the ability\'s 1–100 rating.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'run_id' => array( 'type' => 'integer' ),
				'good'   => array( 'type' => 'boolean' ),
				'note'   => array( 'type' => 'string', 'description' => 'Optional: why. Saved as a lesson when the result was bad.' ),
			),
			'required'   => array( 'run_id', 'good' ),
		),
		'callback'     => function ( $input ) {
			global $wpdb;
			$t   = WPC_Plugin::table( 'runs' );
			$run = $wpdb->get_row( $wpdb->prepare( "SELECT id, ability FROM $t WHERE id = %d", $input['run_id'] ) );
			if ( ! $run ) {
				throw new WPC_Ability_Error( 'Run not found.' );
			}
			$wpdb->update( $t, array( 'feedback' => $input['good'] ? 1 : -1 ), array( 'id' => (int) $run->id ) );
			if ( ! $input['good'] && ! empty( $input['note'] ) ) {
				WPC_Abilities::add_lesson( $run->ability, $input['note'] );
			}
			$s = WPC_Abilities::score( $run->ability );
			return array( 'ability' => $run->ability, 'rating' => $s['score'] );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'        => 'wpc_abilities_report',
		'label'       => 'Abilities report',
		'category'    => 'core',
		'description' => 'List every ability with its 1–100 rating, run count, success rate and last error. Use it to find weak abilities to improve.',
		'callback'    => function () {
			$out = array();
			foreach ( WPC_Abilities::all() as $a ) {
				$s     = WPC_Abilities::score( $a['name'], ! empty( $a['custom'] ) ? $a['version'] : null );
				$out[] = array(
					'name'       => $a['name'],
					'category'   => $a['category'],
					'enabled'    => WPC_Abilities::is_enabled( $a ),
					'custom'     => ! empty( $a['custom'] ),
					'version'    => $a['version'],
					'rating'     => $s['score'],
					'runs'       => $s['runs'],
					'success'    => $s['success'],
					'last_error' => $s['last_error'],
				);
			}
			usort(
				$out,
				function ( $x, $y ) {
					return ( null === $x['rating'] ? 101 : $x['rating'] ) <=> ( null === $y['rating'] ? 101 : $y['rating'] );
				}
			);
			return array(
				'abilities' => $out,
				'pending'   => count( WPC_Abilities::custom_rows( 'pending' ) ),
			);
		},
	)
);

$wpc_ability_fields = array(
	'name'         => array( 'type' => 'string', 'description' => 'snake_case, e.g. menu_add_item' ),
	'label'        => array( 'type' => 'string', 'description' => 'Short human name, e.g. "Add menu item"' ),
	'description'  => array( 'type' => 'string', 'description' => 'What it does and when to use it, in plain English.' ),
	'input_schema' => array( 'type' => 'object', 'description' => 'JSON schema for the inputs.' ),
	'code'         => array( 'type' => 'string', 'description' => 'PHP function body. See the "abilities" playbook.' ),
	'writes'       => array( 'type' => 'boolean', 'description' => 'True if it changes anything.' ),
	'risky'        => array( 'type' => 'boolean', 'description' => 'True if it could break the site or change the whole design.' ),
);

WPC_Abilities::register(
	array(
		'name'         => 'wpc_ability_create',
		'label'        => 'Write a new ability',
		'category'     => 'core',
		'description'  => 'Write a brand new ability for this site when none of the existing ones can do the job. It is saved as pending and only goes live after the owner reviews and approves the code on WP-Connect → Abilities. Read wpc_playbook topic "abilities" first.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => $wpc_ability_fields,
			'required'   => array( 'name', 'label', 'description', 'code' ),
		),
		'callback'     => function ( $input ) {
			$id = WPC_Abilities::propose( $input, false );
			return array(
				'status'  => 'pending_approval',
				'id'      => $id,
				'message' => 'Saved. Ask the owner to approve it on WP-Connect → Abilities → Waiting for review. It will appear as a tool once approved (reconnect or refresh tools if needed).',
				'review'  => admin_url( 'admin.php?page=wp-connect&tab=abilities#pending' ),
			);
		},
	)
);

$wpc_improve_fields                = $wpc_ability_fields;
$wpc_improve_fields['change_note'] = array( 'type' => 'string', 'description' => 'What changed and why (shown to the owner).' );

WPC_Abilities::register(
	array(
		'name'         => 'wpc_ability_improve',
		'label'        => 'Improve an ability',
		'category'     => 'core',
		'description'  => 'Submit a better version of a custom ability (new code, description or inputs). The current version keeps working until the owner approves the new one. The new version gets its own rating so you can see if it is better. Built-in abilities can\'t be rewritten; save lessons for those instead.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => $wpc_improve_fields,
			'required'   => array( 'name', 'change_note' ),
		),
		'callback'     => function ( $input ) {
			$id = WPC_Abilities::propose( $input, true );
			return array(
				'status'  => 'pending_approval',
				'id'      => $id,
				'message' => 'New version saved for review. The owner approves it on WP-Connect → Abilities.',
			);
		},
	)
);

/* Shared helpers used by several ability files. */

function wpc_seo_plugin() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'yoast';
	}
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
		return 'rankmath';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		return 'seopress';
	}
	return false;
}
