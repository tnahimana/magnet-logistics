<?php
defined( 'ABSPATH' ) || exit;

function wpc_admin_includes() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
}

/** Turn a slug or plugin file into the plugin file (folder/file.php). */
function wpc_resolve_plugin( $plugin ) {
	wpc_admin_includes();
	$plugin = trim( (string) $plugin );
	$all    = get_plugins();
	if ( isset( $all[ $plugin ] ) ) {
		return $plugin;
	}
	foreach ( $all as $file => $data ) {
		if ( 0 === strpos( $file, $plugin . '/' ) || $data['Name'] === $plugin ) {
			return $file;
		}
	}
	throw new WPC_Ability_Error( 'Plugin "' . $plugin . '" is not installed. Use plugins_list to see what is.' );
}

function wpc_get_post_or_fail( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item' ), true ) ) {
		throw new WPC_Ability_Error( 'No page or post with id ' . (int) $id . '.' );
	}
	return $post;
}

function wpc_is_self( $file ) {
	return plugin_basename( WPC_FILE ) === $file;
}

/** Activate, then load the homepage; switch the plugin off again if the site breaks. */
function wpc_activate_with_check( $file ) {
	if ( is_plugin_active( $file ) ) {
		return array( 'activated' => false, 'note' => 'Already active.' );
	}
	WPC_Backups::plugin_state( 'plugin_activated', $file, 'Activated ' . $file );
	try {
		$res = activate_plugin( $file );
	} catch ( Throwable $e ) {
		deactivate_plugins( $file, true );
		throw new WPC_Ability_Error( 'The plugin crashed while activating, so it was left off: ' . $e->getMessage() );
	}
	if ( is_wp_error( $res ) ) {
		throw new WPC_Ability_Error( 'Could not activate: ' . $res->get_error_message() );
	}
	$check = WPC_Verify::check_url( home_url( '/' ) );
	if ( false === $check['verified'] ) {
		deactivate_plugins( $file, true );
		return array(
			'activated'  => false,
			'rolled_back' => true,
			'problems'   => $check['problems'],
			'note'       => 'The site broke after activating, so the plugin was switched off again.',
			'_verified'  => false,
		);
	}
	return array(
		'activated' => true,
		'check'     => array( 'passed' => $check['verified'], 'problems' => $check['problems'] ),
		'_verified' => $check['verified'],
	);
}

WPC_Abilities::register(
	array(
		'name'        => 'site_health',
		'label'       => 'Site health',
		'category'    => 'site_care',
		'description' => 'Versions, pending updates and common problems (debug mode on, search engines blocked, no HTTPS, plain permalinks, file editor on). Start site checks here.',
		'callback'    => function () {
			wpc_admin_includes();
			wp_update_plugins();
			$warnings = array();
			$core     = get_core_updates();
			$core_up  = ( $core && isset( $core[0]->response ) && 'upgrade' === $core[0]->response ) ? $core[0]->version : false;
			if ( $core_up ) {
				$warnings[] = 'WordPress ' . $core_up . ' is available.';
			}
			$plugin_up = array();
			foreach ( get_plugin_updates() as $file => $p ) {
				$plugin_up[] = array( 'file' => $file, 'name' => $p->Name, 'from' => $p->Version, 'to' => $p->update->new_version );
			}
			if ( $plugin_up ) {
				$warnings[] = count( $plugin_up ) . ' plugin update(s) waiting.';
			}
			if ( ! is_ssl() && 0 !== strpos( home_url(), 'https' ) ) {
				$warnings[] = 'The site is not using HTTPS.';
			}
			if ( ! get_option( 'blog_public' ) ) {
				$warnings[] = 'Search engines are blocked (Settings → Reading).';
			}
			if ( '' === (string) get_option( 'permalink_structure' ) ) {
				$warnings[] = 'Plain permalinks (?p=123) are bad for SEO. Use Post name.';
			}
			if ( defined( 'WP_DEBUG_DISPLAY' ) ? ( WP_DEBUG && WP_DEBUG_DISPLAY ) : WP_DEBUG ) {
				$warnings[] = 'Debug errors are shown to visitors.';
			}
			if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
				$warnings[] = 'The dashboard file editor is on (a common hack target).';
			}
			if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
				$warnings[] = 'PHP ' . PHP_VERSION . ' is old. Ask your host for 8.1 or newer.';
			}
			$inactive = count( get_plugins() ) - count( (array) get_option( 'active_plugins', array() ) );
			if ( $inactive > 0 ) {
				$warnings[] = $inactive . ' inactive plugin(s) installed. Delete what you don\'t use.';
			}
			return array(
				'wordpress'      => get_bloginfo( 'version' ),
				'php'            => PHP_VERSION,
				'core_update'    => $core_up,
				'plugin_updates' => $plugin_up,
				'warnings'       => $warnings,
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'        => 'plugins_list',
		'label'       => 'List plugins',
		'category'    => 'site_care',
		'description' => 'Every installed plugin with version, whether it is active and whether an update is waiting.',
		'callback'    => function () {
			wpc_admin_includes();
			$updates = get_plugin_updates();
			$out     = array();
			foreach ( get_plugins() as $file => $d ) {
				$out[] = array(
					'file'    => $file,
					'name'    => $d['Name'],
					'version' => $d['Version'],
					'active'  => is_plugin_active( $file ),
					'update'  => isset( $updates[ $file ] ) ? $updates[ $file ]->update->new_version : false,
				);
			}
			return array( 'plugins' => $out );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'plugin_install',
		'label'        => 'Install a plugin',
		'category'     => 'site_care',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Install a plugin from the official WordPress.org directory by its slug (e.g. "seo-by-rank-math"). It is installed switched off unless activate is true; activating checks the site still loads and switches it off again if not. Undo removes it.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'slug'     => array( 'type' => 'string' ),
				'activate' => array( 'type' => 'boolean' ),
			),
			'required'   => array( 'slug' ),
		),
		'callback'     => function ( $input ) {
			wpc_admin_includes();
			$slug = sanitize_key( $input['slug'] );
			if ( ! preg_match( '/^[a-z0-9\-]+$/', $slug ) ) {
				throw new WPC_Ability_Error( 'Invalid slug.' );
			}
			foreach ( array_keys( get_plugins() ) as $file ) {
				if ( 0 === strpos( $file, $slug . '/' ) ) {
					throw new WPC_Ability_Error( 'Already installed as ' . $file . '. Use plugin_activate.' );
				}
			}
			$api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
			if ( is_wp_error( $api ) ) {
				throw new WPC_Ability_Error( 'Not found on WordPress.org: ' . $api->get_error_message() );
			}
			if ( ! WP_Filesystem() ) {
				throw new WPC_Ability_Error( 'WordPress can\'t write plugin files on this server without FTP details. Install it from Plugins → Add New instead.' );
			}
			$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
			$result   = $upgrader->install( $api->download_link );
			if ( is_wp_error( $result ) || ! $result ) {
				$msg = is_wp_error( $result ) ? $result->get_error_message() : implode( ' ', (array) $upgrader->skin->get_error_messages() );
				throw new WPC_Ability_Error( 'Install failed: ' . ( $msg ? $msg : 'unknown error' ) );
			}
			$file = $upgrader->plugin_info();
			WPC_Backups::plugin_state( 'plugin_installed', $file, 'Installed ' . $api->name );
			$out = array(
				'installed' => $api->name . ' ' . $api->version,
				'file'      => $file,
				'active'    => false,
			);
			if ( ! empty( $input['activate'] ) ) {
				$out = array_merge( $out, wpc_activate_with_check( $file ) );
				$out['active'] = ! empty( $out['activated'] );
			}
			return $out;
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'plugin_activate',
		'label'        => 'Activate a plugin',
		'category'     => 'site_care',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Activate an installed plugin (slug or file). The homepage is checked right after; if it breaks, the plugin is switched off again automatically.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array( 'plugin' => array( 'type' => 'string' ) ),
			'required'   => array( 'plugin' ),
		),
		'callback'     => function ( $input ) {
			$file = wpc_resolve_plugin( $input['plugin'] );
			return array_merge( array( 'plugin' => $file ), wpc_activate_with_check( $file ) );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'plugin_deactivate',
		'label'        => 'Deactivate a plugin',
		'category'     => 'site_care',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Switch off an active plugin. Undo switches it back on.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array( 'plugin' => array( 'type' => 'string' ) ),
			'required'   => array( 'plugin' ),
		),
		'callback'     => function ( $input ) {
			$file = wpc_resolve_plugin( $input['plugin'] );
			if ( wpc_is_self( $file ) ) {
				throw new WPC_Ability_Error( 'WP-Connect can\'t switch itself off.' );
			}
			if ( ! is_plugin_active( $file ) ) {
				return array( 'note' => 'Already inactive.' );
			}
			WPC_Backups::plugin_state( 'plugin_deactivated', $file, 'Deactivated ' . $file );
			deactivate_plugins( $file );
			$check = WPC_Verify::check_url( home_url( '/' ) );
			return array(
				'deactivated' => $file,
				'check'       => array( 'passed' => $check['verified'], 'problems' => $check['problems'] ),
				'_verified'   => $check['verified'],
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'plugin_update',
		'label'        => 'Update a plugin',
		'category'     => 'site_care',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Update an installed plugin to the latest version. This can NOT be undone automatically, so tell the owner first. The homepage is checked afterwards.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array( 'plugin' => array( 'type' => 'string' ) ),
			'required'   => array( 'plugin' ),
		),
		'callback'     => function ( $input ) {
			$file = wpc_resolve_plugin( $input['plugin'] );
			wp_update_plugins();
			$updates = get_plugin_updates();
			if ( ! isset( $updates[ $file ] ) ) {
				return array( 'note' => 'No update available for ' . $file . '.' );
			}
			if ( ! WP_Filesystem() ) {
				throw new WPC_Ability_Error( 'WordPress can\'t write plugin files on this server without FTP details.' );
			}
			$from     = $updates[ $file ]->Version;
			$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
			$result   = $upgrader->upgrade( $file );
			if ( is_wp_error( $result ) || ! $result ) {
				$msg = is_wp_error( $result ) ? $result->get_error_message() : implode( ' ', (array) $upgrader->skin->get_error_messages() );
				throw new WPC_Ability_Error( 'Update failed: ' . ( $msg ? $msg : 'unknown error' ) );
			}
			$check = WPC_Verify::check_url( home_url( '/' ) );
			return array(
				'updated'   => $file,
				'from'      => $from,
				'to'        => $updates[ $file ]->update->new_version,
				'check'     => array( 'passed' => $check['verified'], 'problems' => $check['problems'] ),
				'_verified' => $check['verified'],
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'media_list',
		'label'        => 'List images',
		'category'     => 'site_care',
		'description'  => 'List images in the media library with their alt text. Set missing_alt to only get images with no alt text.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'missing_alt' => array( 'type' => 'boolean' ),
				'search'      => array( 'type' => 'string' ),
				'limit'       => array( 'type' => 'integer', 'description' => 'Max 200, default 50.' ),
			),
		),
		'callback'     => function ( $input ) {
			$args = array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => min( 200, max( 1, isset( $input['limit'] ) ? (int) $input['limit'] : 50 ) ),
				's'              => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
			);
			if ( ! empty( $input['missing_alt'] ) ) {
				$args['meta_query'] = array(
					'relation' => 'OR',
					array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_wp_attachment_image_alt', 'value' => '' ),
				);
			}
			$out = array();
			foreach ( get_posts( $args ) as $p ) {
				$out[] = array(
					'id'    => $p->ID,
					'title' => $p->post_title,
					'file'  => wp_basename( (string) get_attached_file( $p->ID ) ),
					'url'   => wp_get_attachment_url( $p->ID ),
					'alt'   => (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
				);
			}
			return array( 'images' => $out, 'count' => count( $out ) );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'media_set_alt',
		'label'        => 'Set image alt text',
		'category'     => 'site_care',
		'writes'       => true,
		'description'  => 'Set alt text on up to 50 images at once. items is a list of {id, alt}. Write alt text that describes the image for someone who can\'t see it.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'items' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'  => array( 'type' => 'integer' ),
							'alt' => array( 'type' => 'string' ),
						),
					),
				),
			),
			'required'   => array( 'items' ),
		),
		'callback'     => function ( $input ) {
			$done = 0;
			$skip = array();
			foreach ( array_slice( (array) $input['items'], 0, 50 ) as $it ) {
				$id = isset( $it['id'] ) ? (int) $it['id'] : 0;
				if ( ! $id || 'attachment' !== get_post_type( $id ) || ! isset( $it['alt'] ) ) {
					$skip[] = $id;
					continue;
				}
				WPC_Backups::post( $id, 'Alt text for image #' . $id, array( '_wp_attachment_image_alt' ) );
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $it['alt'] ) );
				++$done;
			}
			return array( 'updated' => $done, 'skipped' => $skip );
		},
	)
);

function wpc_seo_keys() {
	switch ( wpc_seo_plugin() ) {
		case 'yoast':
			return array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' );
		case 'rankmath':
			return array( 'rank_math_title', 'rank_math_description' );
		case 'seopress':
			return array( '_seopress_titles_title', '_seopress_titles_desc' );
	}
	return null;
}

WPC_Abilities::register(
	array(
		'name'         => 'seo_check',
		'label'        => 'SEO check',
		'category'     => 'site_care',
		'description'  => 'Check published pages or posts for missing or badly sized SEO titles and meta descriptions (works with Yoast, Rank Math or SEOPress).',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'post_type' => array( 'type' => 'string', 'enum' => array( 'page', 'post' ) ),
				'limit'     => array( 'type' => 'integer' ),
			),
		),
		'callback'     => function ( $input ) {
			$keys = wpc_seo_keys();
			if ( ! $keys ) {
				return array(
					'seo_plugin' => false,
					'note'       => 'No SEO plugin is active, so pages have no meta descriptions. Suggest installing one (e.g. plugin_install slug "seo-by-rank-math" or "wordpress-seo").',
				);
			}
			$posts  = get_posts(
				array(
					'post_type'      => isset( $input['post_type'] ) ? $input['post_type'] : 'page',
					'post_status'    => 'publish',
					'posts_per_page' => min( 200, isset( $input['limit'] ) ? (int) $input['limit'] : 100 ),
				)
			);
			$issues = array();
			foreach ( $posts as $p ) {
				$desc  = (string) get_post_meta( $p->ID, $keys[1], true );
				$title = $p->post_title;
				$found = array();
				if ( '' === $desc ) {
					$found[] = 'no meta description';
				} elseif ( strlen( $desc ) < 70 || strlen( $desc ) > 160 ) {
					$found[] = 'meta description is ' . strlen( $desc ) . ' characters (aim for 120–155)';
				}
				if ( strlen( $title ) < 15 ) {
					$found[] = 'title is very short';
				}
				if ( $found ) {
					$issues[] = array( 'id' => $p->ID, 'title' => $title, 'issues' => $found );
				}
			}
			return array(
				'seo_plugin' => wpc_seo_plugin(),
				'checked'    => count( $posts ),
				'issues'     => $issues,
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'seo_set_meta',
		'label'        => 'Set SEO title & description',
		'category'     => 'site_care',
		'writes'       => true,
		'description'  => 'Set the SEO title and/or meta description of a page or post in the active SEO plugin. Keep descriptions 120–155 characters.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'id'          => array( 'type' => 'integer' ),
				'title'       => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
			),
			'required'   => array( 'id' ),
		),
		'callback'     => function ( $input ) {
			$keys = wpc_seo_keys();
			if ( ! $keys ) {
				throw new WPC_Ability_Error( 'No SEO plugin is active. Install one first (Yoast, Rank Math or SEOPress).' );
			}
			$p = wpc_get_post_or_fail( $input['id'] );
			WPC_Backups::post( $p->ID, 'SEO meta for "' . $p->post_title . '"', $keys );
			if ( isset( $input['title'] ) ) {
				update_post_meta( $p->ID, $keys[0], sanitize_text_field( $input['title'] ) );
			}
			if ( isset( $input['description'] ) ) {
				update_post_meta( $p->ID, $keys[1], sanitize_text_field( $input['description'] ) );
			}
			return array( 'id' => $p->ID, 'seo_plugin' => wpc_seo_plugin(), 'saved' => true );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'check_page',
		'label'        => 'Check a page loads',
		'category'     => 'site_care',
		'description'  => 'Load a page (by id or URL on this site) and check it returns 200 with no PHP errors.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'id'  => array( 'type' => 'integer' ),
				'url' => array( 'type' => 'string' ),
			),
		),
		'callback'     => function ( $input ) {
			if ( ! empty( $input['id'] ) ) {
				$c = WPC_Verify::check_post( (int) $input['id'] );
			} else {
				$url = ! empty( $input['url'] ) ? esc_url_raw( $input['url'] ) : home_url( '/' );
				if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
					throw new WPC_Ability_Error( 'Only pages on this site can be checked.' );
				}
				$c = WPC_Verify::check_url( $url );
			}
			return array(
				'url'      => $c['url'],
				'status'   => $c['status'],
				'passed'   => $c['verified'],
				'problems' => $c['problems'],
			);
		},
	)
);
