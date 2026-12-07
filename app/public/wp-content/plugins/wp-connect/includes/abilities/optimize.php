<?php
defined( 'ABSPATH' ) || exit;

/**
 * Optimization abilities used by the auto-optimize skill:
 * speed audit, image compression, database cleanup, plugin security,
 * plugin conflicts, broken links.
 */

/* ---------- Helpers ---------- */

function wpc_autoload_where() {
	// WordPress 6.6+ uses on/auto-on/auto; older versions use yes.
	return "autoload IN ('yes','on','auto-on','auto')";
}

function wpc_attachment_size( $id ) {
	$meta = wp_get_attachment_metadata( $id );
	if ( ! empty( $meta['filesize'] ) ) {
		return (int) $meta['filesize'];
	}
	$file = get_attached_file( $id );
	return ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : 0;
}

function wpc_db_junk() {
	global $wpdb;
	return array(
		'revisions'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ),
		'auto_drafts'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ),
		'trash'              => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ),
		'spam_comments'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
		'trash_comments'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
		'expired_transients' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ),
		'orphan_postmeta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})" ),
	);
}

function wpc_known_cache_plugins() {
	return array( 'wp-rocket', 'w3-total-cache', 'wp-super-cache', 'litespeed-cache', 'wp-fastest-cache', 'sg-cachepress', 'breeze', 'hummingbird-performance', 'autoptimize', 'perfmatters', 'flying-press', 'nitropack', 'cache-enabler', 'wp-optimize', 'swift-performance-lite', 'comet-cache' );
}

function wpc_active_slugs() {
	$out = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
		$out[ dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file ) ] = $file;
	}
	return $out;
}

/* ---------- Speed audit ---------- */

WPC_Abilities::register(
	array(
		'name'        => 'speed_audit',
		'label'       => 'Speed audit',
		'category'    => 'optimize',
		'description' => 'Find out why the site is slow: homepage load time and size, number of scripts/styles/images, compression and caching headers, caching plugin, object cache, autoloaded options, database junk, and oversized images. Each finding says which ability fixes it. Run it before and after optimizing to compare.',
		'callback'    => function () {
			global $wpdb;
			$findings = array();
			$add      = function ( $severity, $title, $fix ) use ( &$findings ) {
				$findings[] = array( 'severity' => $severity, 'issue' => $title, 'fix' => $fix );
			};

			// Homepage.
			$start = microtime( true );
			$res   = wp_remote_get( home_url( '/' ), array( 'timeout' => 30, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ), 'headers' => array( 'Accept-Encoding' => 'gzip, br' ) ) );
			$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
			$home  = array( 'load_ms' => $ms );
			if ( is_wp_error( $res ) ) {
				$home['error'] = $res->get_error_message();
			} else {
				$body                 = (string) wp_remote_retrieve_body( $res );
				$home['status']       = (int) wp_remote_retrieve_response_code( $res );
				$home['html_kb']      = round( strlen( $body ) / 1024, 1 );
				$home['scripts']      = preg_match_all( '/<script[^>]+src=/i', $body );
				$home['stylesheets']  = preg_match_all( '/<link[^>]+rel=["\']stylesheet/i', $body );
				$home['images']       = preg_match_all( '/<img\s/i', $body );
				$home['compression']  = (string) wp_remote_retrieve_header( $res, 'content-encoding' );
				$home['cache_header'] = (string) wp_remote_retrieve_header( $res, 'cache-control' );
				$cdn                  = wp_remote_retrieve_header( $res, 'cf-cache-status' ) . wp_remote_retrieve_header( $res, 'x-cache' ) . wp_remote_retrieve_header( $res, 'x-litespeed-cache' );
				$home['page_cache_hit'] = '' !== $cdn ? $cdn : null;
				if ( $ms > 1500 ) {
					$add( 'high', 'Homepage took ' . $ms . ' ms to load from the server (aim for under 800 ms).', 'A caching plugin is usually the biggest win. Check caching below.' );
				} elseif ( $ms > 800 ) {
					$add( 'medium', 'Homepage took ' . $ms . ' ms to load from the server.', 'Page caching and fewer plugins help.' );
				}
				if ( $home['scripts'] > 25 ) {
					$add( 'medium', $home['scripts'] . ' JavaScript files load on the homepage.', 'Usually caused by plugins loading scripts everywhere. A caching/optimization plugin can combine and delay them.' );
				}
				if ( $home['stylesheets'] > 15 ) {
					$add( 'low', $home['stylesheets'] . ' stylesheets load on the homepage.', 'Combine/minify CSS with an optimization plugin.' );
				}
				if ( '' === $home['compression'] ) {
					$add( 'medium', 'The server is not compressing pages (no gzip/brotli).', 'Turn on compression with the host or a caching plugin.' );
				}
			}

			// Caching.
			$active = wpc_active_slugs();
			$cache  = array_values( array_intersect( wpc_known_cache_plugins(), array_keys( $active ) ) );
			if ( ! $cache ) {
				$add( 'high', 'No caching plugin is active.', 'Ask the owner which caching plugin their host recommends, then plugin_install + plugin_activate it (e.g. litespeed-cache on LiteSpeed hosts, wp-super-cache elsewhere). Needs the owner\'s OK.' );
			}
			if ( ! wp_using_ext_object_cache() ) {
				$add( 'low', 'No persistent object cache (Redis/Memcached).', 'Ask the host if Redis is available. Not something to change automatically.' );
			}

			// Autoload.
			$auto_kb = round( (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE " . wpc_autoload_where() ) / 1024 );
			$biggest = $wpdb->get_results( "SELECT option_name AS name, ROUND(LENGTH(option_value)/1024) AS kb FROM {$wpdb->options} WHERE " . wpc_autoload_where() . ' ORDER BY LENGTH(option_value) DESC LIMIT 8' );
			if ( $auto_kb > 800 ) {
				$add( $auto_kb > 2000 ? 'high' : 'medium', 'Autoloaded options are ' . $auto_kb . ' KB (loaded on every page; aim for under 800 KB).', 'Look at the biggest ones below. Leftovers from deleted plugins can be removed, but only with the owner\'s OK.' );
			}

			// Database junk.
			$junk = wpc_db_junk();
			if ( $junk['revisions'] > 200 || $junk['expired_transients'] > 100 || $junk['auto_drafts'] + $junk['trash'] > 50 || $junk['spam_comments'] > 100 ) {
				$add( 'medium', 'The database has junk: ' . $junk['revisions'] . ' revisions, ' . $junk['expired_transients'] . ' expired transients, ' . ( $junk['auto_drafts'] + $junk['trash'] ) . ' auto-drafts/trash, ' . $junk['spam_comments'] . ' spam comments.', 'db_cleanup_preview, then db_cleanup.' );
			}

			// Images.
			$large = array();
			foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ), 'posts_per_page' => 500, 'fields' => 'ids' ) ) as $id ) {
				$size = wpc_attachment_size( $id );
				$meta = wp_get_attachment_metadata( $id );
				$w    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
				if ( $size > 300 * 1024 || $w > 2560 ) {
					$large[] = array( 'id' => $id, 'file' => wp_basename( (string) get_attached_file( $id ) ), 'kb' => round( $size / 1024 ), 'width' => $w );
				}
			}
			usort( $large, function ( $a, $b ) { return $b['kb'] <=> $a['kb']; } );
			if ( $large ) {
				$add( count( $large ) > 10 ? 'high' : 'medium', count( $large ) . ' images are over 300 KB or wider than 2560px.', 'image_compress with their ids (10 per call).' );
			}

			$plugins = count( $active );
			if ( $plugins > 30 ) {
				$add( 'medium', $plugins . ' active plugins. Each one adds load time.', 'Ask the owner which ones they still need.' );
			}
			if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
				$add( 'medium', 'PHP ' . PHP_VERSION . ' is slow and old.', 'Ask the host to switch to PHP 8.2 or newer.' );
			}

			$weights = array( 'high' => 15, 'medium' => 7, 'low' => 3 );
			$score   = 100;
			foreach ( $findings as $f ) {
				$score -= $weights[ $f['severity'] ];
			}
			return array(
				'speed_score'      => max( 1, $score ),
				'homepage'         => $home,
				'caching_plugins'  => $cache,
				'object_cache'     => wp_using_ext_object_cache(),
				'autoload_kb'      => $auto_kb,
				'biggest_autoload' => $biggest,
				'database_junk'    => $junk,
				'large_images'     => array_slice( $large, 0, 40 ),
				'large_image_count' => count( $large ),
				'active_plugins'   => $plugins,
				'findings'         => $findings,
				'note'             => 'speed_score is a quick server-side estimate, not Google PageSpeed.',
			);
		},
	)
);

/* ---------- Image compression ---------- */

WPC_Abilities::register(
	array(
		'name'         => 'image_compress',
		'label'        => 'Compress images',
		'category'     => 'optimize',
		'writes'       => true,
		'description'  => 'Shrink large images: resizes anything wider than max_width (default 2048px) and re-saves at quality 82. Up to 10 images per call. The original file is kept in a backup folder so Undo puts it back. Images that would not get smaller are left alone.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'ids'       => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
				'max_width' => array( 'type' => 'integer' ),
				'quality'   => array( 'type' => 'integer', 'description' => '60–95, default 82.' ),
			),
			'required'   => array( 'ids' ),
		),
		'callback'     => function ( $input ) {
			$max     = max( 800, min( 4000, isset( $input['max_width'] ) ? (int) $input['max_width'] : 2048 ) );
			$quality = max( 60, min( 95, isset( $input['quality'] ) ? (int) $input['quality'] : 82 ) );
			$up      = wp_upload_dir();
			$dir     = trailingslashit( $up['basedir'] ) . 'wpc-backups';
			if ( ! wp_mkdir_p( $dir ) ) {
				throw new WPC_Ability_Error( 'Could not create the backup folder in uploads, so nothing was changed.' );
			}
			if ( ! file_exists( $dir . '/index.php' ) ) {
				file_put_contents( $dir . '/index.php', '<?php // Silence.' );
				file_put_contents( $dir . '/.htaccess', 'Deny from all' );
			}
			$out   = array();
			$saved = 0;
			foreach ( array_slice( (array) $input['ids'], 0, 10 ) as $id ) {
				$id   = (int) $id;
				$file = get_attached_file( $id );
				$mime = get_post_mime_type( $id );
				if ( ! $file || ! file_exists( $file ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
					$out[] = array( 'id' => $id, 'skipped' => 'not a JPG, PNG or WebP file' );
					continue;
				}
				$before = filesize( $file );
				$copy   = $dir . '/' . $id . '-' . time() . '-' . wp_basename( $file );
				if ( ! copy( $file, $copy ) ) {
					$out[] = array( 'id' => $id, 'skipped' => 'could not back up the original' );
					continue;
				}
				$editor = wp_get_image_editor( $file );
				if ( is_wp_error( $editor ) ) {
					@unlink( $copy );
					$out[] = array( 'id' => $id, 'skipped' => $editor->get_error_message() );
					continue;
				}
				$size    = $editor->get_size();
				$resized = false;
				if ( $size['width'] > $max ) {
					$editor->resize( $max, null, false );
					$resized = true;
				}
				$editor->set_quality( $quality );
				$tmp   = $file . '.wpc-tmp.' . pathinfo( $file, PATHINFO_EXTENSION );
				$saved_img = $editor->save( $tmp, $mime );
				if ( is_wp_error( $saved_img ) || ! file_exists( $tmp ) ) {
					@unlink( $copy );
					$out[] = array( 'id' => $id, 'skipped' => is_wp_error( $saved_img ) ? $saved_img->get_error_message() : 'save failed' );
					continue;
				}
				clearstatcache();
				$after = filesize( $tmp );
				if ( $after >= $before ) {
					@unlink( $tmp );
					@unlink( $copy );
					$out[] = array( 'id' => $id, 'skipped' => 'already well compressed' );
					continue;
				}
				$meta = wp_get_attachment_metadata( $id );
				WPC_Backups::file( $file, $copy, $meta, 'Compressed ' . wp_basename( $file ), $id );
				rename( $tmp, $file );
				$new = $editor->get_size();
				if ( is_array( $meta ) ) {
					$meta['width']    = $new['width'];
					$meta['height']   = $new['height'];
					$meta['filesize'] = $after;
					wp_update_attachment_metadata( $id, $meta );
				}
				$saved += $before - $after;
				$out[]  = array(
					'id'      => $id,
					'before'  => round( $before / 1024 ) . ' KB',
					'after'   => round( $after / 1024 ) . ' KB',
					'resized' => $resized ? $size['width'] . 'px → ' . $new['width'] . 'px' : false,
				);
			}
			return array(
				'images'   => $out,
				'saved_kb' => round( $saved / 1024 ),
				'note'     => 'Thumbnail sizes were not regenerated; the full-size file is the one that was compressed.',
			);
		},
	)
);

/* ---------- Database cleanup ---------- */

WPC_Abilities::register(
	array(
		'name'        => 'db_cleanup_preview',
		'label'       => 'Database cleanup preview',
		'category'    => 'optimize',
		'description' => 'Count database junk without deleting anything: post revisions, auto-drafts, trashed posts, spam and trashed comments, expired transients, and orphaned post meta. Run this before db_cleanup and show the owner the numbers.',
		'callback'    => function () {
			global $wpdb;
			$size = null;
			if ( ! defined( 'DB_ENGINE' ) ) {
				$size = $wpdb->get_var( $wpdb->prepare( 'SELECT ROUND(SUM(data_length + index_length)/1024/1024, 1) FROM information_schema.tables WHERE table_schema = %s', DB_NAME ) );
			}
			return array(
				'junk'             => wpc_db_junk(),
				'database_size_mb' => null === $size ? 'unknown' : (float) $size,
				'note'             => 'db_cleanup keeps the newest 3 revisions per post by default and only removes trash older than 7 days.',
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'db_cleanup',
		'label'        => 'Clean up database',
		'category'     => 'optimize',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Delete database junk. This can NOT be undone, so run db_cleanup_preview first and get the owner\'s OK (suggest a host backup). items picks what to clean: revisions, auto_drafts, trash, spam_comments, trash_comments, expired_transients, orphan_postmeta (default: all). Keeps the newest keep_revisions (default 3) per post. Removes up to 2000 revisions per call; run again if more remain.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'items'          => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'revisions', 'auto_drafts', 'trash', 'spam_comments', 'trash_comments', 'expired_transients', 'orphan_postmeta' ) ) ),
				'keep_revisions' => array( 'type' => 'integer' ),
			),
		),
		'callback'     => function ( $input ) {
			global $wpdb;
			$items = ! empty( $input['items'] ) ? (array) $input['items'] : array( 'revisions', 'auto_drafts', 'trash', 'spam_comments', 'trash_comments', 'expired_transients', 'orphan_postmeta' );
			$keep  = max( 0, isset( $input['keep_revisions'] ) ? (int) $input['keep_revisions'] : 3 );
			$done  = array();
			$week  = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );

			if ( in_array( 'revisions', $items, true ) ) {
				$n       = 0;
				$parents = $wpdb->get_col( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision'" );
				foreach ( $parents as $parent ) {
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY post_date DESC, ID DESC", $parent ) );
					foreach ( array_slice( $ids, $keep ) as $rid ) {
						if ( $n >= 2000 ) {
							break 2;
						}
						wp_delete_post_revision( (int) $rid );
						++$n;
					}
				}
				$done['revisions'] = $n;
			}
			if ( in_array( 'auto_drafts', $items, true ) ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified_gmt < %s LIMIT 1000", $week ) );
				foreach ( $ids as $pid ) {
					wp_delete_post( (int) $pid, true );
				}
				$done['auto_drafts'] = count( $ids );
			}
			if ( in_array( 'trash', $items, true ) ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified_gmt < %s LIMIT 1000", $week ) );
				foreach ( $ids as $pid ) {
					wp_delete_post( (int) $pid, true );
				}
				$done['trash'] = count( $ids );
			}
			foreach ( array( 'spam_comments' => 'spam', 'trash_comments' => 'trash' ) as $key => $status ) {
				if ( in_array( $key, $items, true ) ) {
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s LIMIT 2000", $status ) );
					foreach ( $ids as $cid ) {
						wp_delete_comment( (int) $cid, true );
					}
					$done[ $key ] = count( $ids );
				}
			}
			if ( in_array( 'expired_transients', $items, true ) ) {
				$before = wpc_db_junk()['expired_transients'];
				delete_expired_transients( true );
				$done['expired_transients'] = $before;
			}
			if ( in_array( 'orphan_postmeta', $items, true ) ) {
				$done['orphan_postmeta'] = (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})" );
			}
			return array(
				'removed'   => $done,
				'remaining' => wpc_db_junk(),
			);
		},
	)
);

/* ---------- Plugin security ---------- */

function wpc_wporg_info( $slug ) {
	$key  = 'wpc_wporg_' . md5( $slug );
	$info = get_transient( $key );
	if ( false !== $info ) {
		return $info;
	}
	$res = wp_remote_get( 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=' . rawurlencode( $slug ) . '&request[fields][sections]=0&request[fields][versions]=0', array( 'timeout' => 10 ) );
	if ( is_wp_error( $res ) ) {
		return array( 'unreachable' => true );
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$info = array(
		'found'        => isset( $data['slug'] ),
		'closed'       => isset( $data['error'] ) && 'closed' === $data['error'],
		'closed_note'  => isset( $data['description'] ) ? wp_strip_all_tags( (string) $data['description'] ) : '',
		'version'      => isset( $data['version'] ) ? $data['version'] : null,
		'last_updated' => isset( $data['last_updated'] ) ? $data['last_updated'] : null,
	);
	set_transient( $key, $info, 12 * HOUR_IN_SECONDS );
	return $info;
}

function wpc_wpscan( $slug ) {
	$token = (string) WPC_Plugin::get( 'wpscan_token' );
	if ( '' === $token ) {
		return null;
	}
	$key  = 'wpc_wpscan_' . md5( $slug );
	$data = get_transient( $key );
	if ( false === $data ) {
		$res = wp_remote_get( 'https://wpscan.com/api/v3/plugins/' . rawurlencode( $slug ), array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Token token=' . $token ) ) );
		if ( is_wp_error( $res ) ) {
			return array( 'error' => $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 404 === $code ) {
			$data = array();
		} elseif ( 200 !== $code ) {
			return array( 'error' => 429 === $code ? 'WPScan daily limit reached' : 'WPScan HTTP ' . $code );
		} else {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$data = isset( $body[ $slug ]['vulnerabilities'] ) ? $body[ $slug ]['vulnerabilities'] : array();
		}
		set_transient( $key, $data, DAY_IN_SECONDS );
	}
	return array( 'vulnerabilities' => $data );
}

WPC_Abilities::register(
	array(
		'name'        => 'plugin_security_check',
		'label'       => 'Plugin security check',
		'category'    => 'optimize',
		'description' => 'Check every installed plugin for security risks: known vulnerabilities in the installed version (needs a free WPScan API token in WP-Connect → Settings), plugins removed from WordPress.org (often for security), plugins not updated in over 2 years, and plugins with updates waiting. Fixing usually means plugin_update (ask the owner first) or replacing the plugin.',
		'callback'    => function () {
			wpc_admin_includes();
			$updates = get_plugin_updates();
			$has_db  = '' !== (string) WPC_Plugin::get( 'wpscan_token' );
			$out     = array();
			$counts  = array( 'vulnerable' => 0, 'closed' => 0, 'abandoned' => 0, 'outdated' => 0 );
			$limit   = 0;
			foreach ( get_plugins() as $file => $d ) {
				$slug   = dirname( $file ) === '.' ? basename( $file, '.php' ) : dirname( $file );
				$row    = array( 'plugin' => $d['Name'], 'slug' => $slug, 'version' => $d['Version'], 'active' => is_plugin_active( $file ), 'risks' => array() );
				$wporg  = wpc_wporg_info( $slug );
				if ( ! empty( $wporg['closed'] ) ) {
					$row['risks'][] = 'Removed from WordPress.org' . ( $wporg['closed_note'] ? ': ' . $wporg['closed_note'] : '' ) . '. Replace it.';
					++$counts['closed'];
				} elseif ( ! empty( $wporg['last_updated'] ) && strtotime( $wporg['last_updated'] ) < time() - 2 * YEAR_IN_SECONDS ) {
					$row['risks'][] = 'Not updated since ' . gmdate( 'M Y', strtotime( $wporg['last_updated'] ) ) . ' (abandoned).';
					++$counts['abandoned'];
				}
				if ( isset( $updates[ $file ] ) ) {
					$row['risks'][] = 'Update waiting: ' . $d['Version'] . ' → ' . $updates[ $file ]->update->new_version . '.';
					++$counts['outdated'];
				}
				if ( $has_db && $limit < 25 ) {
					++$limit;
					$scan = wpc_wpscan( $slug );
					if ( isset( $scan['error'] ) ) {
						$row['vuln_check'] = $scan['error'];
					} else {
						foreach ( (array) $scan['vulnerabilities'] as $v ) {
							$fixed = isset( $v['fixed_in'] ) ? $v['fixed_in'] : null;
							if ( null === $fixed || version_compare( $d['Version'], $fixed, '<' ) ) {
								$row['risks'][] = 'VULNERABLE: ' . $v['title'] . ( $fixed ? ' (fixed in ' . $fixed . ')' : ' (no fix yet; consider removing)' );
								++$counts['vulnerable'];
							}
						}
					}
				}
				$row['status'] = $row['risks'] ? 'at risk' : ( ! empty( $wporg['found'] ) ? 'ok' : 'not on WordPress.org (premium/custom; check with the vendor)' );
				$out[]         = $row;
			}
			usort( $out, function ( $a, $b ) { return count( $b['risks'] ) <=> count( $a['risks'] ); } );
			return array(
				'summary'               => $counts,
				'plugins'               => $out,
				'vulnerability_database' => $has_db ? 'WPScan' : 'Not connected. Known-vulnerability checks were skipped; add a free WPScan API token in WP-Connect → Settings.',
			);
		},
	)
);

/* ---------- Plugin conflicts ---------- */

WPC_Abilities::register(
	array(
		'name'        => 'plugin_conflicts',
		'label'       => 'Plugin conflict check',
		'category'    => 'optimize',
		'description' => 'Look for plugins that clash: two or more active plugins doing the same job (SEO, caching, security, image optimization, page builders, SMTP), PHP errors in the error log grouped by plugin, plugins WordPress paused after a crash, and plugins needing a newer PHP or WordPress. Never deactivate anything without the owner\'s OK.',
		'callback'    => function () {
			wpc_admin_includes();
			$active = wpc_active_slugs();
			$groups = array(
				'SEO'                => array( 'wordpress-seo', 'seo-by-rank-math', 'all-in-one-seo-pack', 'autodescription', 'wp-seopress', 'squirrly-seo' ),
				'Caching / speed'    => wpc_known_cache_plugins(),
				'Security / firewall' => array( 'wordfence', 'better-wp-security', 'sucuri-scanner', 'all-in-one-wp-security-and-firewall', 'ninjafirewall', 'defender-security', 'shield-security' ),
				'Image optimization' => array( 'ewww-image-optimizer', 'imagify', 'shortpixel-image-optimiser', 'wp-smushit', 'optimole-wp', 'tiny-compress-images', 'robin-image-optimizer', 'webp-express' ),
				'Page builder'       => array( 'elementor', 'beaver-builder-lite-version', 'divi-builder', 'brizy', 'oxygen', 'siteorigin-panels', 'kingcomposer', 'js_composer' ),
				'Email (SMTP)'       => array( 'wp-mail-smtp', 'post-smtp', 'easy-wp-smtp', 'fluent-smtp', 'smtp-mailer' ),
			);
			$overlaps = array();
			foreach ( $groups as $job => $slugs ) {
				$hit = array_values( array_intersect( $slugs, array_keys( $active ) ) );
				if ( count( $hit ) > 1 ) {
					$overlaps[] = array( 'job' => $job, 'plugins' => $hit, 'why' => 'Two plugins doing the same job often fight (double caching, duplicate meta tags, blocked logins). Keep one.' );
				}
			}

			// Error log.
			$log = '';
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				$log = is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
			} elseif ( ini_get( 'error_log' ) ) {
				$log = ini_get( 'error_log' );
			}
			$errors = array();
			if ( $log && @is_readable( $log ) ) {
				$size = filesize( $log );
				$fh   = fopen( $log, 'r' );
				fseek( $fh, max( 0, $size - 400000 ) );
				$tail = (string) fread( $fh, 400000 );
				fclose( $fh );
				foreach ( explode( "\n", $tail ) as $line ) {
					if ( ! preg_match( '#PHP (Fatal error|Warning|Parse error|Notice|Deprecated).*?/plugins/([^/]+)/#', $line, $m ) ) {
						continue;
					}
					$slug  = $m[2];
					$level = $m[1];
					if ( ! isset( $errors[ $slug ] ) ) {
						$errors[ $slug ] = array( 'plugin' => $slug, 'Fatal error' => 0, 'Parse error' => 0, 'Warning' => 0, 'Notice' => 0, 'Deprecated' => 0, 'example' => '' );
					}
					++$errors[ $slug ][ $level ];
					if ( in_array( $level, array( 'Fatal error', 'Parse error', 'Warning' ), true ) ) {
						$errors[ $slug ]['example'] = mb_substr( trim( $line ), 0, 300 );
					}
				}
				uasort( $errors, function ( $a, $b ) { return ( $b['Fatal error'] * 100 + $b['Warning'] ) <=> ( $a['Fatal error'] * 100 + $a['Warning'] ); } );
			}

			$paused = function_exists( 'wp_paused_plugins' ) ? array_keys( (array) wp_paused_plugins()->get_all() ) : array();

			$requirements = array();
			foreach ( get_plugins() as $file => $d ) {
				if ( ! empty( $d['RequiresPHP'] ) && version_compare( PHP_VERSION, $d['RequiresPHP'], '<' ) ) {
					$requirements[] = $d['Name'] . ' needs PHP ' . $d['RequiresPHP'] . ' (site has ' . PHP_VERSION . ').';
				}
				if ( ! empty( $d['RequiresWP'] ) && version_compare( get_bloginfo( 'version' ), $d['RequiresWP'], '<' ) ) {
					$requirements[] = $d['Name'] . ' needs WordPress ' . $d['RequiresWP'] . '.';
				}
			}

			return array(
				'same_job_overlaps' => $overlaps,
				'errors_by_plugin'  => array_values( array_slice( $errors, 0, 10 ) ),
				'error_log'         => $log ? ( @is_readable( $log ) ? 'read' : 'not readable' ) : 'No error log is turned on. Ask the owner (or host) to set WP_DEBUG_LOG to true in wp-config.php to catch plugin errors.',
				'paused_after_crash' => $paused,
				'requirements'      => $requirements,
				'note'              => 'Some conflicts only show in the browser (JavaScript). If the owner sees something broken on a page, test by deactivating suspects one at a time with their OK.',
			);
		},
	)
);

/* ---------- Broken links ---------- */

function wpc_check_link( $url ) {
	$args = array( 'timeout' => 6, 'redirection' => 5, 'sslverify' => false, 'user-agent' => 'Mozilla/5.0 (WP-Connect link check)' );
	$res  = wp_remote_head( $url, $args );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	if ( in_array( $code, array( 0, 403, 405, 501 ), true ) ) {
		$res  = wp_remote_get( $url, $args + array( 'limit_response_size' => 2048 ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	}
	return array( $code, is_wp_error( $res ) ? $res->get_error_message() : '' );
}

WPC_Abilities::register(
	array(
		'name'         => 'broken_links',
		'label'        => 'Find broken links',
		'category'     => 'optimize',
		'description'  => 'Scan published pages and posts for links that are broken (404, server errors, or sites that don\'t respond). Works in batches: pass next_offset back as offset until done is true. Fix internal ones with link_fix when the right new address is clear; report the rest to the owner.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'offset'         => array( 'type' => 'integer' ),
				'external'       => array( 'type' => 'boolean', 'description' => 'Also check links to other sites (default true).' ),
			),
		),
		'callback'     => function ( $input ) {
			$offset   = max( 0, isset( $input['offset'] ) ? (int) $input['offset'] : 0 );
			$external = ! isset( $input['external'] ) || $input['external'];
			$posts    = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'posts_per_page' => 15, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC' ) );
			$host     = wp_parse_url( home_url(), PHP_URL_HOST );
			$links    = array();
			foreach ( $posts as $p ) {
				$text = $p->post_content . ' ' . (string) get_post_meta( $p->ID, '_elementor_data', true );
				$text = str_replace( '\\/', '/', $text );
				preg_match_all( '#href=\\\\?["\']([^"\'\\\\]+)#i', $text, $m );
				preg_match_all( '#"url":"(https?://[^"]+)"#', $text, $m2 );
				foreach ( array_merge( $m[1], $m2[1] ) as $url ) {
					$url = html_entity_decode( trim( $url ) );
					if ( '' === $url || preg_match( '#^(mailto:|tel:|\#|javascript:|sms:)#i', $url ) ) {
						continue;
					}
					if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
						$url = home_url( $url );
					}
					if ( ! preg_match( '#^https?://#i', $url ) ) {
						continue;
					}
					$is_internal = wp_parse_url( $url, PHP_URL_HOST ) === $host;
					if ( ! $is_internal && ! $external ) {
						continue;
					}
					$url = strtok( $url, '#' );
					$links[ $url ][] = array( 'id' => $p->ID, 'title' => $p->post_title );
				}
			}
			$broken  = array();
			$checked = 0;
			$start   = microtime( true );
			foreach ( $links as $url => $where ) {
				if ( microtime( true ) - $start > 22 ) {
					break;
				}
				$cache = get_transient( 'wpc_link_' . md5( $url ) );
				if ( false === $cache ) {
					$cache = wpc_check_link( $url );
					set_transient( 'wpc_link_' . md5( $url ), $cache, 6 * HOUR_IN_SECONDS );
				}
				++$checked;
				list( $code, $err ) = $cache;
				if ( 0 === $code || $code >= 400 ) {
					$broken[] = array(
						'url'      => $url,
						'status'   => $code ? $code : 'no response',
						'error'    => $err,
						'internal' => wp_parse_url( $url, PHP_URL_HOST ) === $host,
						'found_on' => array_values( array_unique( $where, SORT_REGULAR ) ),
					);
				}
			}
			$total = (int) wp_count_posts( 'page' )->publish + (int) wp_count_posts( 'post' )->publish;
			$next  = $offset + count( $posts );
			return array(
				'pages_scanned'  => count( $posts ),
				'links_checked'  => $checked,
				'links_skipped'  => count( $links ) - $checked,
				'broken'         => $broken,
				'next_offset'    => $next,
				'done'           => $next >= $total || ! $posts,
				'progress'       => min( $next, $total ) . ' of ' . $total . ' pages/posts',
				'note'           => 'Some sites block automated checks (403/999). Treat those as "check by hand", not definitely broken.',
			);
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'link_fix',
		'label'        => 'Fix a link',
		'category'     => 'optimize',
		'writes'       => true,
		'description'  => 'Replace a broken link on one page or post with a new address, or remove the link (keeping its text) by leaving new_url empty. Works in normal content and Elementor layouts. Backed up first.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'old_url' => array( 'type' => 'string' ),
				'new_url' => array( 'type' => 'string', 'description' => 'Leave empty to remove the link but keep its text.' ),
			),
			'required'   => array( 'post_id', 'old_url' ),
		),
		'callback'     => function ( $input ) {
			$post = wpc_get_post_or_fail( $input['post_id'] );
			$old  = (string) $input['old_url'];
			$new  = isset( $input['new_url'] ) ? esc_url_raw( (string) $input['new_url'] ) : '';
			WPC_Backups::post( $post->ID, 'Link fix on "' . $post->post_title . '"', array( '_elementor_data' ) );
			$changes = 0;

			$content = $post->post_content;
			if ( '' === $new ) {
				$pattern = '#<a\s[^>]*href=["\']' . preg_quote( $old, '#' ) . '["\'][^>]*>(.*?)</a>#is';
				$content = preg_replace( $pattern, '$1', $content, -1, $n );
			} else {
				$content = str_replace( array( '"' . $old . '"', "'" . $old . "'" ), array( '"' . $new . '"', "'" . $new . "'" ), $content, $n );
			}
			$changes += $n;
			if ( $n ) {
				wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ) );
			}

			$el = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $el ) && '' !== $el ) {
				$esc_old = str_replace( '/', '\\/', $old );
				$esc_new = str_replace( '/', '\\/', $new );
				$el2     = str_replace( array( '"' . $old . '"', '"' . $esc_old . '"' ), array( '"' . $new . '"', '"' . $esc_new . '"' ), $el, $m );
				if ( $m ) {
					update_post_meta( $post->ID, '_elementor_data', wp_slash( $el2 ) );
					WPC_Backups::clear_builder_cache();
					$changes += $m;
				}
			}
			if ( ! $changes ) {
				throw new WPC_Ability_Error( 'That exact link was not found on this page. Check the URL matches exactly (including trailing slash).' );
			}
			delete_transient( 'wpc_link_' . md5( $old ) );
			return array( 'post_id' => $post->ID, 'replaced' => $changes, 'new_url' => $new ? $new : '(link removed, text kept)' );
		},
	)
);
