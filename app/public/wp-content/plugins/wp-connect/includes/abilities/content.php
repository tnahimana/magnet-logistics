<?php
defined( 'ABSPATH' ) || exit;

/**
 * Content abilities: list, read, create, edit and publish pages and posts.
 *
 * Making anything live (publishing, scheduling, or saving changes to a page
 * that is already live) needs "Allow Claude to publish" on WP-Connect → Settings.
 * Without it Claude can still create and edit drafts.
 */

/** Post types Claude may work with: pages, posts and any public custom type. */
function wpc_content_types() {
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	return array_values( $types );
}

function wpc_content_check_type( $type ) {
	$type = sanitize_key( $type ? $type : 'page' );
	if ( ! in_array( $type, wpc_content_types(), true ) ) {
		throw new WPC_Ability_Error( 'Unknown post type "' . $type . '". Allowed: ' . implode( ', ', wpc_content_types() ) . '.' );
	}
	return $type;
}

function wpc_can_publish() {
	return (bool) WPC_Plugin::get( 'allow_publish' );
}

function wpc_publish_blocked_error() {
	return new WPC_Ability_Error( 'Publishing is turned off. The owner can switch on "Allow Claude to publish" on WP-Connect → Settings. Until then, save as a draft and share the preview link.' );
}

/** Statuses that make content visible to visitors (or will on a schedule). */
function wpc_is_live_status( $status ) {
	return in_array( $status, array( 'publish', 'future', 'private' ), true );
}

/** Meta keys backed up before any content edit, so Undo restores the builder layout too. */
function wpc_content_meta_keys() {
	return array( '_elementor_data', '_elementor_edit_mode', '_elementor_page_settings', '_elementor_template_type', '_wp_page_template', '_thumbnail_id' );
}

function wpc_uses_elementor( $post_id ) {
	return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
}

/** Store Elementor JSON and clear its CSS cache so the change shows. */
function wpc_save_elementor_data( $post_id, $data ) {
	if ( is_string( $data ) ) {
		$decoded = json_decode( $data, true );
		if ( ! is_array( $decoded ) ) {
			throw new WPC_Ability_Error( 'elementor_data is not valid JSON.' );
		}
		$data = $decoded;
	}
	if ( ! is_array( $data ) ) {
		throw new WPC_Ability_Error( 'elementor_data must be the Elementor elements array.' );
	}
	update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
	if ( defined( 'ELEMENTOR_VERSION' ) ) {
		update_post_meta( $post_id, '_elementor_version', ELEMENTOR_VERSION );
	}
	delete_post_meta( $post_id, '_elementor_css' );
	delete_post_meta( $post_id, '_elementor_element_cache' );
	WPC_Backups::clear_builder_cache();
}

/** Build the post fields from the input, shared by create and update. */
function wpc_content_fields( $input ) {
	$f = array();
	if ( isset( $input['title'] ) ) {
		$f['post_title'] = sanitize_text_field( $input['title'] );
	}
	if ( isset( $input['content'] ) ) {
		$f['post_content'] = current_user_can( 'unfiltered_html' ) ? (string) $input['content'] : wp_kses_post( $input['content'] );
	}
	if ( isset( $input['excerpt'] ) ) {
		$f['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
	}
	if ( isset( $input['slug'] ) ) {
		$f['post_name'] = sanitize_title( $input['slug'] );
	}
	if ( isset( $input['parent'] ) ) {
		$f['post_parent'] = (int) $input['parent'];
	}
	if ( isset( $input['menu_order'] ) ) {
		$f['menu_order'] = (int) $input['menu_order'];
	}
	return $f;
}

/** Status + optional schedule date, refusing live statuses when publishing is off. */
function wpc_content_status( $input, $default ) {
	$status = isset( $input['status'] ) ? $input['status'] : $default;
	$out    = array( 'post_status' => $status );
	if ( ! empty( $input['date'] ) ) {
		$ts = strtotime( $input['date'] );
		if ( ! $ts ) {
			throw new WPC_Ability_Error( 'date must look like 2026-11-01 09:00.' );
		}
		$out['post_date']     = gmdate( 'Y-m-d H:i:s', $ts );
		$out['post_date_gmt'] = get_gmt_from_date( $out['post_date'] );
		$out['edit_date']     = true;
		if ( 'publish' === $status && $ts > current_time( 'timestamp' ) ) {
			$out['post_status'] = 'future';
		}
	}
	if ( wpc_is_live_status( $out['post_status'] ) && ! wpc_can_publish() ) {
		throw wpc_publish_blocked_error();
	}
	return $out;
}

function wpc_apply_terms( $post_id, $input ) {
	if ( ! empty( $input['categories'] ) && is_object_in_taxonomy( get_post_type( $post_id ), 'category' ) ) {
		$ids = array();
		foreach ( (array) $input['categories'] as $c ) {
			$term = is_numeric( $c ) ? get_term( (int) $c, 'category' ) : get_term_by( 'name', $c, 'category' );
			if ( ! $term || is_wp_error( $term ) ) {
				$made = wp_insert_term( sanitize_text_field( $c ), 'category' );
				$ids[] = is_wp_error( $made ) ? 0 : (int) $made['term_id'];
			} else {
				$ids[] = (int) $term->term_id;
			}
		}
		wp_set_post_categories( $post_id, array_filter( $ids ) );
	}
	if ( isset( $input['tags'] ) && is_object_in_taxonomy( get_post_type( $post_id ), 'post_tag' ) ) {
		wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', (array) $input['tags'] ) );
	}
	if ( isset( $input['featured_image'] ) ) {
		$img = (int) $input['featured_image'];
		if ( $img ) {
			set_post_thumbnail( $post_id, $img );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}
	if ( isset( $input['template'] ) && 'page' === get_post_type( $post_id ) ) {
		update_post_meta( $post_id, '_wp_page_template', sanitize_text_field( $input['template'] ) );
	}
}

/** Result Claude sees after a write: link, status and a render check. */
function wpc_content_result( $post_id, $extra = array() ) {
	$post  = get_post( $post_id );
	$check = WPC_Verify::check_post( $post_id );
	return array_merge(
		array(
			'id'        => $post_id,
			'type'      => $post->post_type,
			'title'     => $post->post_title,
			'status'    => $post->post_status,
			'live'      => 'publish' === $post->post_status,
			'url'       => $check['url'],
			'edit_url'  => wpc_uses_elementor( $post_id ) ? admin_url( 'post.php?post=' . $post_id . '&action=elementor' ) : get_edit_post_link( $post_id, 'raw' ),
			'elementor' => wpc_uses_elementor( $post_id ),
			'check'     => array( 'passed' => $check['verified'], 'problems' => $check['problems'] ),
			'_verified' => $check['verified'],
		),
		$extra
	);
}

$wpc_content_props = array(
	'title'          => array( 'type' => 'string' ),
	'content'        => array( 'type' => 'string', 'description' => 'HTML or block markup. Ignored on screen for Elementor pages; send elementor_data for those.' ),
	'elementor_data' => array( 'type' => 'array', 'description' => 'Elementor elements array (the _elementor_data JSON). Makes this an Elementor page.' ),
	'excerpt'        => array( 'type' => 'string' ),
	'slug'           => array( 'type' => 'string' ),
	'status'         => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish', 'private', 'future' ), 'description' => 'publish/private/future need publishing switched on.' ),
	'date'           => array( 'type' => 'string', 'description' => 'Optional. Site-local date like 2026-11-01 09:00. A future date with status publish schedules it.' ),
	'parent'         => array( 'type' => 'integer', 'description' => 'Parent page id.' ),
	'menu_order'     => array( 'type' => 'integer' ),
	'template'       => array( 'type' => 'string', 'description' => 'Page template file, e.g. elementor_header_footer or elementor_canvas.' ),
	'categories'     => array( 'type' => 'array', 'description' => 'Posts: category names or ids. Missing names are created.' ),
	'tags'           => array( 'type' => 'array', 'description' => 'Posts: tag names. Replaces existing tags.' ),
	'featured_image' => array( 'type' => 'integer', 'description' => 'Media id, or 0 to remove.' ),
);

WPC_Abilities::register(
	array(
		'name'         => 'content_list',
		'label'        => 'List pages & posts',
		'category'     => 'content',
		'description'  => 'Find pages, posts or other content by type, status or search text. Returns id, title, status, link and whether it is built with Elementor.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'type'     => array( 'type' => 'string', 'description' => 'page (default), post, product, or any public post type.' ),
				'status'   => array( 'type' => 'string', 'enum' => array( 'any', 'publish', 'draft', 'pending', 'future', 'private', 'trash' ) ),
				'search'   => array( 'type' => 'string' ),
				'per_page' => array( 'type' => 'integer', 'description' => 'Max 100, default 30.' ),
				'page'     => array( 'type' => 'integer' ),
			),
		),
		'callback'     => function ( $input ) {
			$type = wpc_content_check_type( isset( $input['type'] ) ? $input['type'] : 'page' );
			$q    = new WP_Query(
				array(
					'post_type'      => $type,
					'post_status'    => ! empty( $input['status'] ) ? $input['status'] : 'any',
					's'              => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
					'posts_per_page' => min( 100, max( 1, isset( $input['per_page'] ) ? (int) $input['per_page'] : 30 ) ),
					'paged'          => max( 1, isset( $input['page'] ) ? (int) $input['page'] : 1 ),
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => false,
				)
			);
			$out = array();
			foreach ( $q->posts as $p ) {
				$out[] = array(
					'id'        => $p->ID,
					'title'     => $p->post_title,
					'status'    => $p->post_status,
					'slug'      => $p->post_name,
					'modified'  => $p->post_modified,
					'url'       => get_permalink( $p ),
					'elementor' => wpc_uses_elementor( $p->ID ),
				);
			}
			return array( 'total' => (int) $q->found_posts, 'items' => $out );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'content_get',
		'label'        => 'Read a page or post',
		'category'     => 'content',
		'description'  => 'Read one page or post in full: title, content, status, slug, template, categories, featured image and, for Elementor pages, the Elementor data. Read before you edit.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'id'             => array( 'type' => 'integer' ),
				'with_elementor' => array( 'type' => 'boolean', 'description' => 'Include the Elementor JSON (default true).' ),
			),
			'required'   => array( 'id' ),
		),
		'callback'     => function ( $input ) {
			$p   = wpc_get_post_or_fail( $input['id'] );
			$out = array(
				'id'             => $p->ID,
				'type'           => $p->post_type,
				'title'          => $p->post_title,
				'status'         => $p->post_status,
				'slug'           => $p->post_name,
				'date'           => $p->post_date,
				'parent'         => $p->post_parent,
				'template'       => get_post_meta( $p->ID, '_wp_page_template', true ),
				'excerpt'        => $p->post_excerpt,
				'content'        => WPC_Abilities::clip( $p->post_content, 100000 ),
				'featured_image' => (int) get_post_thumbnail_id( $p ),
				'url'            => WPC_Verify::preview_url( $p->ID ),
				'elementor'      => wpc_uses_elementor( $p->ID ),
			);
			if ( is_object_in_taxonomy( $p->post_type, 'category' ) ) {
				$out['categories'] = wp_get_post_categories( $p->ID, array( 'fields' => 'names' ) );
			}
			if ( is_object_in_taxonomy( $p->post_type, 'post_tag' ) ) {
				$out['tags'] = wp_get_post_tags( $p->ID, array( 'fields' => 'names' ) );
			}
			if ( $out['elementor'] && ( ! isset( $input['with_elementor'] ) || $input['with_elementor'] ) ) {
				$raw                    = get_post_meta( $p->ID, '_elementor_data', true );
				$dec                    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
				$out['elementor_data']  = is_array( $dec ) ? $dec : array();
			}
			$out['can_publish'] = wpc_can_publish();
			return $out;
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'content_create',
		'label'        => 'Create a page or post',
		'category'     => 'content',
		'writes'       => true,
		'description'  => 'Create a new page, post or other content. Saves as a draft unless you set status publish (needs publishing switched on). For an Elementor page send elementor_data and template elementor_header_footer. Returns a preview link and checks the page renders.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array_merge(
				array( 'type' => array( 'type' => 'string', 'description' => 'page (default), post, or any public post type.' ) ),
				$wpc_content_props
			),
			'required'   => array( 'title' ),
		),
		'callback'     => function ( $input ) {
			$type   = wpc_content_check_type( isset( $input['type'] ) ? $input['type'] : 'page' );
			$fields = array_merge(
				array( 'post_type' => $type, 'post_author' => get_current_user_id() ? get_current_user_id() : 1 ),
				wpc_content_fields( $input ),
				wpc_content_status( $input, 'draft' )
			);
			$id = wp_insert_post( wp_slash( $fields ), true );
			if ( is_wp_error( $id ) ) {
				throw new WPC_Ability_Error( 'Could not create it: ' . $id->get_error_message() );
			}
			WPC_Backups::post_created( $id, 'Created ' . $type . ' "' . $fields['post_title'] . '"' );
			if ( isset( $input['elementor_data'] ) ) {
				wpc_save_elementor_data( $id, $input['elementor_data'] );
				if ( ! isset( $input['template'] ) && 'page' === $type ) {
					update_post_meta( $id, '_wp_page_template', 'elementor_header_footer' );
				}
			}
			wpc_apply_terms( $id, $input );
			return wpc_content_result( $id );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'content_update',
		'label'        => 'Edit a page or post',
		'category'     => 'content',
		'writes'       => true,
		'description'  => 'Save changes to an existing page or post: title, content, Elementor data, excerpt, slug, status, template, categories, tags, featured image. Only send the fields you are changing. Changes to a page that is already live, or setting it live, need publishing switched on. A backup and a WordPress revision are kept, so the owner can undo. Read it with content_get first.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array_merge( array( 'id' => array( 'type' => 'integer' ) ), $wpc_content_props ),
			'required'   => array( 'id' ),
		),
		'callback'     => function ( $input ) {
			$p = wpc_get_post_or_fail( $input['id'] );
			if ( wpc_is_live_status( $p->post_status ) && ! wpc_can_publish() ) {
				throw new WPC_Ability_Error( '"' . $p->post_title . '" is live, and saving changes to live pages is turned off. The owner can switch on "Allow Claude to publish" on WP-Connect → Settings, or you can create a draft copy with content_create.' );
			}
			$fields = wpc_content_fields( $input );
			if ( isset( $input['status'] ) || isset( $input['date'] ) ) {
				$fields = array_merge( $fields, wpc_content_status( $input, $p->post_status ) );
			}
			WPC_Backups::post( $p->ID, 'Edited "' . $p->post_title . '"', wpc_content_meta_keys() );
			if ( $fields ) {
				$fields['ID'] = $p->ID;
				$res          = wp_update_post( wp_slash( $fields ), true );
				if ( is_wp_error( $res ) ) {
					throw new WPC_Ability_Error( 'Could not save: ' . $res->get_error_message() );
				}
			}
			$notes = array();
			if ( isset( $input['elementor_data'] ) ) {
				wpc_save_elementor_data( $p->ID, $input['elementor_data'] );
			} elseif ( isset( $input['content'] ) && wpc_uses_elementor( $p->ID ) ) {
				$notes[] = 'This page is built with Elementor, so visitors see the Elementor layout, not the content field. Send elementor_data to change what shows.';
			}
			wpc_apply_terms( $p->ID, $input );
			clean_post_cache( $p->ID );
			return wpc_content_result( $p->ID, $notes ? array( 'note' => implode( ' ', $notes ) ) : array() );
		},
	)
);

WPC_Abilities::register(
	array(
		'name'         => 'content_publish',
		'label'        => 'Publish a page or post',
		'category'     => 'content',
		'writes'       => true,
		'risky'        => true,
		'description'  => 'Make a draft live now, schedule it for a date, or take a live page back to draft (action unpublish). Needs publishing switched on. Checks the live page renders afterwards. Can be undone from Activity.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'id'     => array( 'type' => 'integer' ),
				'action' => array( 'type' => 'string', 'enum' => array( 'publish', 'unpublish' ), 'description' => 'Default publish.' ),
				'date'   => array( 'type' => 'string', 'description' => 'Optional future site-local date to schedule, e.g. 2026-11-01 09:00.' ),
			),
			'required'   => array( 'id' ),
		),
		'callback'     => function ( $input ) {
			if ( ! wpc_can_publish() ) {
				throw wpc_publish_blocked_error();
			}
			$p      = wpc_get_post_or_fail( $input['id'] );
			$action = isset( $input['action'] ) ? $input['action'] : 'publish';
			if ( 'unpublish' === $action ) {
				$fields = array( 'post_status' => 'draft' );
			} else {
				$fields = wpc_content_status( array( 'status' => 'publish', 'date' => isset( $input['date'] ) ? $input['date'] : '' ), 'publish' );
				if ( 'trash' === $p->post_status ) {
					throw new WPC_Ability_Error( 'That item is in the trash. Restore it first.' );
				}
			}
			WPC_Backups::post( $p->ID, ucfirst( $action ) . ' "' . $p->post_title . '"' );
			$fields['ID'] = $p->ID;
			$res          = wp_update_post( wp_slash( $fields ), true );
			if ( is_wp_error( $res ) ) {
				throw new WPC_Ability_Error( 'Could not ' . $action . ': ' . $res->get_error_message() );
			}
			WPC_Backups::clear_builder_cache();
			return wpc_content_result( $p->ID );
		},
	)
);
