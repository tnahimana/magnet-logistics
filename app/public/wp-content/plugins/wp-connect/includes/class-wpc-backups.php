<?php
defined( 'ABSPATH' ) || exit;

/**
 * Every write ability saves a backup before it changes anything.
 * The Activity screen uses these to offer one-click Undo.
 */
class WPC_Backups {

	/** Run currently executing, so backups link to it. */
	public static $run_id = 0;

	/** Backups created during the current run (ids). */
	public static $created = array();

	private static function insert( $type, $object_id, $label, $data ) {
		global $wpdb;
		$wpdb->insert(
			WPC_Plugin::table( 'backups' ),
			array(
				'run_id'    => (int) self::$run_id,
				'type'      => $type,
				'target'    => (string) $object_id,
				'label'     => mb_substr( (string) $label, 0, 250 ),
				'data'      => wp_json_encode( $data ),
				'created'   => WPC_Plugin::now(),
			)
		);
		$id              = (int) $wpdb->insert_id;
		self::$created[] = $id;
		return $id;
	}

	/** Back up a post (fields + chosen meta keys) before editing it. */
	public static function post( $post_id, $label, $meta_keys = array() ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return 0;
		}
		$meta = array();
		foreach ( $meta_keys as $key ) {
			$meta[ $key ] = array(
				'exists' => metadata_exists( 'post', $post_id, $key ),
				'value'  => get_post_meta( $post_id, $key, true ),
			);
		}
		return self::insert(
			'post',
			$post_id,
			$label,
			array(
				'fields' => array(
					'post_title'   => $post->post_title,
					'post_content' => $post->post_content,
					'post_excerpt' => $post->post_excerpt,
					'post_status'  => $post->post_status,
					'post_name'    => $post->post_name,
					'post_parent'  => $post->post_parent,
					'menu_order'   => $post->menu_order,
				),
				'meta'   => $meta,
			)
		);
	}

	/** Record that a post was created, so Undo can move it to the trash. */
	public static function post_created( $post_id, $label ) {
		return self::insert( 'post_created', $post_id, $label, array() );
	}

	/** Back up a whole option (used for theme mods). */
	public static function option( $name, $label ) {
		$exists = false !== get_option( $name, false );
		return self::insert( 'option', $name, $label, array( 'exists' => $exists, 'value' => get_option( $name ) ) );
	}

	/** Back up a file (copy already made) plus attachment metadata. */
	public static function file( $path, $copy, $meta, $label, $attachment_id = 0 ) {
		return self::insert( 'file', $path, $label, array( 'copy' => $copy, 'meta' => $meta, 'id' => (int) $attachment_id ) );
	}

	public static function plugin_state( $type, $plugin_file, $label ) {
		return self::insert( $type, $plugin_file, $label, array() );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'backups' ) . ' WHERE id = %d', $id ) );
	}

	public static function for_run( $run_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . WPC_Plugin::table( 'backups' ) . ' WHERE run_id = %d ORDER BY id DESC', $run_id ) );
	}

	/** Undo every backup attached to a run, newest first. */
	public static function undo_run( $run_id ) {
		$msgs = array();
		foreach ( self::for_run( $run_id ) as $b ) {
			if ( (int) $b->undone ) {
				continue;
			}
			$r = self::undo( (int) $b->id );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$msgs[] = $r;
		}
		return $msgs ? implode( ' ', $msgs ) : 'Nothing to undo.';
	}

	public static function undo( $id ) {
		global $wpdb;
		$b = self::get( $id );
		if ( ! $b ) {
			return new WP_Error( 'wpc_no_backup', 'Backup not found.' );
		}
		if ( (int) $b->undone ) {
			return 'Already undone.';
		}
		$data = json_decode( (string) $b->data, true );
		$data = is_array( $data ) ? $data : array();

		switch ( $b->type ) {
			case 'post':
				$post_id = (int) $b->target;
				if ( ! get_post( $post_id ) ) {
					return new WP_Error( 'wpc_gone', 'That page no longer exists.' );
				}
				$fields       = isset( $data['fields'] ) ? $data['fields'] : array();
				$fields['ID'] = $post_id;
				$res          = wp_update_post( wp_slash( $fields ), true );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				foreach ( ( isset( $data['meta'] ) ? $data['meta'] : array() ) as $key => $m ) {
					if ( ! empty( $m['exists'] ) ) {
						update_post_meta( $post_id, $key, wp_slash( $m['value'] ) );
					} else {
						delete_post_meta( $post_id, $key );
					}
				}
				self::clear_builder_cache();
				$msg = 'Restored "' . get_the_title( $post_id ) . '".';
				break;

			case 'post_created':
				$post_id = (int) $b->target;
				if ( get_post( $post_id ) ) {
					wp_trash_post( $post_id );
				}
				$msg = 'Moved the new page to the trash.';
				break;

			case 'option':
				if ( ! empty( $data['exists'] ) ) {
					update_option( $b->target, $data['value'] );
				} else {
					delete_option( $b->target );
				}
				do_action( 'wpc_after_option_restore', $b->target );
				$msg = 'Restored the previous settings.';
				break;

			case 'file':
				if ( empty( $data['copy'] ) || ! file_exists( $data['copy'] ) ) {
					return new WP_Error( 'wpc_gone', 'The original file backup is missing.' );
				}
				if ( ! copy( $data['copy'], $b->target ) ) {
					return new WP_Error( 'wpc_copy', 'Could not restore the original file.' );
				}
				$att = ! empty( $data['id'] ) ? (int) $data['id'] : 0;
				if ( $att && is_array( $data['meta'] ) ) {
					wp_update_attachment_metadata( $att, $data['meta'] );
				}
				$msg = 'Restored the original image.';
				break;

			case 'plugin_installed':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				require_once ABSPATH . 'wp-admin/includes/file.php';
				deactivate_plugins( $b->target, true );
				$del = delete_plugins( array( $b->target ) );
				if ( is_wp_error( $del ) ) {
					return $del;
				}
				$msg = 'Removed the installed plugin.';
				break;

			case 'plugin_activated':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				deactivate_plugins( $b->target, true );
				$msg = 'Deactivated the plugin again.';
				break;

			case 'plugin_deactivated':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				$res = activate_plugin( $b->target );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$msg = 'Re-activated the plugin.';
				break;

			default:
				return new WP_Error( 'wpc_cant_undo', 'This change cannot be undone automatically.' );
		}

		$wpdb->update( WPC_Plugin::table( 'backups' ), array( 'undone' => 1 ), array( 'id' => (int) $b->id ) );
		return $msg;
	}

	public static function clear_builder_cache() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}
}
