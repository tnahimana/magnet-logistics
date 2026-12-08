<?php
/**
 * Plugin Name: Magnet Logistics Admin Dashboard
 * Description: Unified WP Admin dashboard to manage Testimonies, Quotations, Contact Us submissions, Blog Articles, and the Gallery.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGNET_DASH_DB_VERSION', '1.0' );

/**
 * Ensure the submissions table exists.
 */
function magnet_dash_ensure_table() {
	global $wpdb;
	$table = $wpdb->prefix . 'magnet_submissions';
	if ( get_option( 'magnet_dash_db_version' ) === MAGNET_DASH_DB_VERSION ) {
		return $table;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		submission_type varchar(20) NOT NULL DEFAULT 'contact',
		form_id bigint(20) unsigned NOT NULL DEFAULT 0,
		form_title varchar(255) NOT NULL DEFAULT '',
		sender_name varchar(255) NOT NULL DEFAULT '',
		sender_email varchar(255) NOT NULL DEFAULT '',
		sender_phone varchar(100) NOT NULL DEFAULT '',
		subject varchar(255) NOT NULL DEFAULT '',
		message longtext NOT NULL,
		payload longtext NOT NULL,
		status varchar(30) NOT NULL DEFAULT 'new',
		admin_notes text NOT NULL,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY submission_type (submission_type),
		KEY status (status),
		KEY created_at (created_at)
	) $charset;";
	dbDelta( $sql );
	update_option( 'magnet_dash_db_version', MAGNET_DASH_DB_VERSION );
	return $table;
}
add_action( 'admin_init', 'magnet_dash_ensure_table' );

/**
 * Configure PHPMailer with saved SMTP settings when enabled.
 */
add_action( 'phpmailer_init', function ( $phpmailer ) {
	$smtp = get_option( 'magnet_smtp_settings', array() );
	if ( empty( $smtp['enabled'] ) || empty( $smtp['host'] ) ) {
		return;
	}
	$phpmailer->isSMTP();
	$phpmailer->Host     = $smtp['host'];
	$phpmailer->Port     = (int) ( $smtp['port'] ?? 587 );
	$enc                 = $smtp['encryption'] ?? 'tls';
	$phpmailer->SMTPSecure = 'none' === $enc ? '' : $enc;
	$phpmailer->SMTPAuth = ! empty( $smtp['username'] );
	if ( $phpmailer->SMTPAuth ) {
		$phpmailer->Username = $smtp['username'];
		$phpmailer->Password = $smtp['password'] ?? '';
	}
	if ( ! empty( $smtp['from_email'] ) ) {
		$phpmailer->setFrom( $smtp['from_email'], $smtp['from_name'] ?? 'Magnet Logistics Ltd', false );
	}
} );

/**
 * Capture Contact Form 7 submissions for Quotations & Contact Us.
 */
add_action( 'wpcf7_submit', function ( $contact_form, $result ) {
	if ( ! is_array( $result ) ) {
		return;
	}
	$status = $result['status'] ?? '';
	if ( in_array( $status, array( 'validation_failed', 'spam', 'aborted' ), true ) ) {
		return;
	}
	$submission = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
	if ( ! $submission ) {
		return;
	}
	$posted = $submission->get_posted_data();
	if ( empty( $posted ) || ! is_array( $posted ) ) {
		return;
	}

	$table      = magnet_dash_ensure_table();
	$form_id    = (int) $contact_form->id();
	$form_title = (string) $contact_form->title();

	$quote_form_ids = array( 908, 938, 7614, 2998, 975 );
	$is_quote       = in_array( $form_id, $quote_form_ids, true ) || stripos( $form_title, 'quote' ) !== false || stripos( $form_title, 'calculator' ) !== false;
	$type           = $is_quote ? 'quote' : 'contact';

	$clean = array();
	foreach ( $posted as $k => $v ) {
		if ( strpos( (string) $k, '_wpcf7' ) === 0 ) {
			continue;
		}
		$clean[ sanitize_key( $k ) ] = is_array( $v )
			? implode( ', ', array_map( 'sanitize_text_field', wp_unslash( $v ) ) )
			: sanitize_textarea_field( wp_unslash( (string) $v ) );
	}

	$pick = function ( $keys ) use ( $clean ) {
		foreach ( $keys as $key ) {
			if ( ! empty( $clean[ $key ] ) ) {
				return $clean[ $key ];
			}
		}
		foreach ( $clean as $ck => $cv ) {
			foreach ( $keys as $key ) {
				if ( stripos( $ck, $key ) !== false && '' !== $cv ) {
					return $cv;
				}
			}
		}
		return '';
	};

	$name    = $pick( array( 'your-name', 'name', 'full-name', 'fullname', 'client-name' ) );
	$email   = $pick( array( 'your-email', 'email', 'mail' ) );
	$phone   = $pick( array( 'your-phone', 'phone', 'tel', 'mobile', 'whatsapp' ) );
	$subject = $pick( array( 'your-subject', 'subject', 'service', 'freight-type', 'cargo' ) );
	$message = $pick( array( 'your-message', 'message', 'details', 'notes', 'comments' ) );

	global $wpdb;
	$wpdb->insert(
		$table,
		array(
			'submission_type' => $type,
			'form_id'         => $form_id,
			'form_title'      => $form_title,
			'sender_name'     => mb_substr( $name, 0, 250 ),
			'sender_email'    => mb_substr( $email, 0, 250 ),
			'sender_phone'    => mb_substr( $phone, 0, 95 ),
			'subject'         => mb_substr( $subject, 0, 250 ),
			'message'         => $message,
			'payload'         => wp_json_encode( $clean ),
			'status'          => 'new',
			'admin_notes'     => '',
			'created_at'      => current_time( 'mysql' ),
		),
		array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);
}, 10, 2 );

/**
 * Parse gallery image IDs from the Gallery page (slug: gallery).
 */
function magnet_dash_get_gallery_page() {
	return get_page_by_path( 'gallery', OBJECT, 'page' );
}

function magnet_dash_get_gallery_items( $page = null ) {
	if ( ! $page ) {
		$page = magnet_dash_get_gallery_page();
	}
	if ( ! $page ) {
		return array();
	}
	$items = array();
	if ( preg_match_all( '/wp-image-(\d+)/', $page->post_content, $m ) ) {
		$seen = array();
		foreach ( $m[1] as $raw_id ) {
			$id = (int) $raw_id;
			if ( $id <= 0 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$url         = wp_get_attachment_url( $id );
			if ( ! $url ) {
				continue;
			}
			$alt     = get_post_meta( $id, '_wp_attachment_image_alt', true );
			$caption = $alt ? $alt : get_the_title( $id );
			$items[] = array(
				'id'      => $id,
				'url'     => $url,
				'thumb'   => wp_get_attachment_image_url( $id, 'medium' ) ?: $url,
				'caption' => $caption,
			);
		}
	}
	return $items;
}

function magnet_dash_save_gallery_items( $items ) {
	$page = magnet_dash_get_gallery_page();
	if ( ! $page ) {
		return false;
	}
	$intro = '<p>Explore our Kigali operations desk, leadership oversight, customs documentation reviews, and client coordination team serving Eastern Africa since June 2016.</p>';
	$html  = $intro . "\n\n<!-- wp:gallery {\"columns\":3,\"linkTo\":\"media\",\"className\":\"magnet-article-gallery\"} -->\n";
	$html .= '<figure class="wp-block-gallery has-nested-images columns-3 is-cropped magnet-article-gallery">';
	$seen  = array();
	foreach ( $items as $it ) {
		$id = (int) ( $it['id'] ?? 0 );
		if ( $id <= 0 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;
		$url         = esc_url( wp_get_attachment_url( $id ) );
		if ( ! $url ) {
			continue;
		}
		$cap = sanitize_text_field( $it['caption'] ?? '' );
		if ( '' === $cap ) {
			$cap = get_the_title( $id );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $cap );
		$esc_cap = esc_attr( $cap );
		$html   .= "<!-- wp:image {\"id\":$id,\"sizeSlug\":\"large\",\"linkDestination\":\"media\"} -->\n";
		$html   .= "<figure class=\"wp-block-image size-large\"><a href=\"$url\"><img src=\"$url\" alt=\"$esc_cap\" class=\"wp-image-$id\"/></a><figcaption class=\"wp-element-caption\">" . esc_html( $cap ) . "</figcaption></figure>\n";
		$html   .= "<!-- /wp:image -->\n";
	}
	$html .= "</figure>\n<!-- /wp:gallery -->";

	wp_update_post( array(
		'ID'           => $page->ID,
		'post_content' => $html,
	) );
	return true;
}

/**
 * Register top-level Magnet Dashboard menu in WP Admin.
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Magnet Dashboard',
		'Magnet Dashboard',
		'manage_options',
		'magnet-dashboard',
		'magnet_dash_render_page',
		'dashicons-chart-area',
		3
	);
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_magnet-dashboard' !== $hook ) {
		return;
	}
	wp_enqueue_media();
} );

/**
 * Handle POST actions for all 5 sections.
 */
function magnet_dash_handle_actions() {
	if ( empty( $_POST['magnet_dash_action'] ) || ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	check_admin_referer( 'magnet_dash_nonce_action', 'magnet_dash_nonce' );
	global $wpdb;
	$table  = magnet_dash_ensure_table();
	$action = sanitize_key( wp_unslash( $_POST['magnet_dash_action'] ) );

	// 0. SMTP Settings & Test Email
	if ( 'save_smtp' === $action ) {
		$smtp = array(
			'enabled'    => ! empty( $_POST['smtp_enabled'] ) ? 1 : 0,
			'host'       => sanitize_text_field( wp_unslash( $_POST['smtp_host'] ?? '' ) ),
			'port'       => (int) ( $_POST['smtp_port'] ?? 587 ),
			'encryption' => in_array( $_POST['smtp_encryption'] ?? 'tls', array( 'tls', 'ssl', 'none' ), true ) ? $_POST['smtp_encryption'] : 'tls',
			'username'   => sanitize_text_field( wp_unslash( $_POST['smtp_username'] ?? '' ) ),
			'password'   => wp_unslash( (string) ( $_POST['smtp_password'] ?? '' ) ),
			'from_email' => sanitize_email( wp_unslash( $_POST['smtp_from_email'] ?? 'info@magnetlogistics.rw' ) ),
			'from_name'  => sanitize_text_field( wp_unslash( $_POST['smtp_from_name'] ?? 'Magnet Logistics Ltd' ) ),
		);
		$existing = get_option( 'magnet_smtp_settings', array() );
		if ( '' === $smtp['password'] && ! empty( $existing['password'] ) ) {
			$smtp['password'] = $existing['password'];
		}
		update_option( 'magnet_smtp_settings', $smtp );
		return 'SMTP settings saved.';
	} elseif ( 'test_smtp' === $action ) {
		$to      = 'info@magnetlogistics.rw';
		$subject = 'Magnet Logistics — Test Notification Email';
		$body    = "This is a test email from your Magnet Logistics website (" . home_url( '/' ) . ") confirming that Contact Us and Quotation notifications to info@magnetlogistics.rw are working.";
		$sent    = wp_mail( $to, $subject, $body );
		return $sent
			? 'Test email sent to info@magnetlogistics.rw!'
			: 'Test email failed to send. Please check your SMTP host, port, username, and password below.';
	}

	// 1. Testimonies
	if ( 'add_testimony' === $action ) {
		$name   = sanitize_text_field( wp_unslash( $_POST['t_name'] ?? '' ) );
		$role   = sanitize_text_field( wp_unslash( $_POST['t_role'] ?? '' ) );
		$rating = max( 1, min( 5, (int) ( $_POST['t_rating'] ?? 5 ) ) );
		$msg    = sanitize_textarea_field( wp_unslash( $_POST['t_message'] ?? '' ) );
		$status = in_array( $_POST['t_status'] ?? 'publish', array( 'publish', 'pending', 'draft' ), true ) ? $_POST['t_status'] : 'publish';
		if ( $name && $msg ) {
			$pid = wp_insert_post( array(
				'post_type'    => 'client_testimonial',
				'post_title'   => $name,
				'post_content' => $msg,
				'post_status'  => $status,
			) );
			if ( ! is_wp_error( $pid ) ) {
				update_post_meta( $pid, '_testimonial_role', $role );
				update_post_meta( $pid, '_testimonial_rating', $rating );
				return 'Testimony added successfully.';
			}
		}
	} elseif ( 'testimony_status' === $action ) {
		$pid    = (int) ( $_POST['post_id'] ?? 0 );
		$status = sanitize_key( wp_unslash( $_POST['new_status'] ?? 'publish' ) );
		if ( $pid && in_array( $status, array( 'publish', 'pending', 'draft' ), true ) ) {
			wp_update_post( array( 'ID' => $pid, 'post_status' => $status ) );
			return 'Testimony status updated.';
		}
	} elseif ( 'delete_post' === $action ) {
		$pid = (int) ( $_POST['post_id'] ?? 0 );
		if ( $pid && in_array( get_post_type( $pid ), array( 'client_testimonial', 'post' ), true ) ) {
			wp_trash_post( $pid );
			return 'Item moved to Trash.';
		}
	}

	// 2. Quotations & Contact Us submissions
	elseif ( 'update_submission' === $action ) {
		$sid    = (int) ( $_POST['sub_id'] ?? 0 );
		$status = sanitize_key( wp_unslash( $_POST['sub_status'] ?? 'new' ) );
		$notes  = sanitize_textarea_field( wp_unslash( $_POST['admin_notes'] ?? '' ) );
		if ( $sid && in_array( $status, array( 'new', 'in_progress', 'replied', 'archived' ), true ) ) {
			$wpdb->update(
				$table,
				array( 'status' => $status, 'admin_notes' => $notes ),
				array( 'id' => $sid ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			return 'Submission updated.';
		}
	} elseif ( 'delete_submission' === $action ) {
		$sid = (int) ( $_POST['sub_id'] ?? 0 );
		if ( $sid ) {
			$wpdb->delete( $table, array( 'id' => $sid ), array( '%d' ) );
			return 'Submission deleted.';
		}
	}

	// 3. Blog Articles
	elseif ( 'add_article' === $action ) {
		$title   = sanitize_text_field( wp_unslash( $_POST['a_title'] ?? '' ) );
		$cat     = (int) ( $_POST['a_category'] ?? 0 );
		$excerpt = sanitize_textarea_field( wp_unslash( $_POST['a_excerpt'] ?? '' ) );
		$content = wp_kses_post( wp_unslash( $_POST['a_content'] ?? '' ) );
		$thumb   = (int) ( $_POST['a_thumb_id'] ?? 0 );
		$status  = in_array( $_POST['a_status'] ?? 'publish', array( 'publish', 'draft' ), true ) ? $_POST['a_status'] : 'publish';
		if ( $title && $content ) {
			$pid = wp_insert_post( array(
				'post_type'     => 'post',
				'post_title'    => $title,
				'post_excerpt'  => $excerpt,
				'post_content'  => wpautop( $content ),
				'post_status'   => $status,
				'post_category' => $cat ? array( $cat ) : array(),
			) );
			if ( ! is_wp_error( $pid ) ) {
				if ( $thumb ) {
					set_post_thumbnail( $pid, $thumb );
				}
				return 'Article created successfully.';
			}
		}
	} elseif ( 'article_status' === $action ) {
		$pid    = (int) ( $_POST['post_id'] ?? 0 );
		$status = sanitize_key( wp_unslash( $_POST['new_status'] ?? 'publish' ) );
		if ( $pid && 'post' === get_post_type( $pid ) && in_array( $status, array( 'publish', 'draft' ), true ) ) {
			wp_update_post( array( 'ID' => $pid, 'post_status' => $status ) );
			return 'Article status updated.';
		}
	}

	// 4. Gallery
	elseif ( 'gallery_add' === $action ) {
		$img_id  = (int) ( $_POST['g_image_id'] ?? 0 );
		$caption = sanitize_text_field( wp_unslash( $_POST['g_caption'] ?? '' ) );
		if ( $img_id ) {
			$items = magnet_dash_get_gallery_items();
			foreach ( $items as $it ) {
				if ( (int) $it['id'] === $img_id ) {
					return 'That image is already in the gallery (duplicates are prevented).';
				}
			}
			$items[] = array( 'id' => $img_id, 'caption' => $caption );
			magnet_dash_save_gallery_items( $items );
			return 'Photo added to Gallery.';
		}
	} elseif ( 'gallery_update_caption' === $action ) {
		$img_id  = (int) ( $_POST['g_image_id'] ?? 0 );
		$caption = sanitize_text_field( wp_unslash( $_POST['g_caption'] ?? '' ) );
		$items   = magnet_dash_get_gallery_items();
		foreach ( $items as &$it ) {
			if ( (int) $it['id'] === $img_id ) {
				$it['caption'] = $caption;
			}
		}
		unset( $it );
		magnet_dash_save_gallery_items( $items );
		return 'Gallery caption updated.';
	} elseif ( 'gallery_remove' === $action ) {
		$img_id = (int) ( $_POST['g_image_id'] ?? 0 );
		$items  = array_values( array_filter( magnet_dash_get_gallery_items(), function ( $it ) use ( $img_id ) {
			return (int) $it['id'] !== $img_id;
		} ) );
		magnet_dash_save_gallery_items( $items );
		return 'Photo removed from Gallery.';
	}

	return '';
}

/**
 * Render the Magnet Logistics Admin Dashboard.
 */
function magnet_dash_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = magnet_dash_handle_actions();
	$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
	$valid  = array( 'overview', 'testimonies', 'quotations', 'contact', 'articles', 'gallery', 'email' );
	if ( ! in_array( $tab, $valid, true ) ) {
		$tab = 'overview';
	}

	global $wpdb;
	$table = magnet_dash_ensure_table();

	$t_counts       = wp_count_posts( 'client_testimonial' );
	$t_pub          = (int) ( $t_counts->publish ?? 0 );
	$t_pend         = (int) ( $t_counts->pending ?? 0 );
	$q_total        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE submission_type='quote'" );
	$q_new          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE submission_type='quote' AND status='new'" );
	$c_total        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE submission_type='contact'" );
	$c_new          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE submission_type='contact' AND status='new'" );
	$a_counts       = wp_count_posts( 'post' );
	$a_pub          = (int) ( $a_counts->publish ?? 0 );
	$a_draft        = (int) ( $a_counts->draft ?? 0 );
	$gallery_items  = magnet_dash_get_gallery_items();
	$g_count        = count( $gallery_items );
	$base_url       = admin_url( 'admin.php?page=magnet-dashboard' );
	?>
	<style>
		.ml-dash-wrap { max-width: 1280px; margin: 20px 20px 40px 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
		.ml-dash-header { background: linear-gradient(135deg, #0F3A5E 0%, #0284C7 100%); color: #fff; padding: 24px 28px; border-radius: 12px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
		.ml-dash-header h1 { color: #fff; margin: 0 0 4px; font-size: 24px; font-weight: 700; }
		.ml-dash-header p { margin: 0; color: #E0F2FE; font-size: 13px; }
		.ml-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
		.ml-tab { padding: 10px 16px; border-radius: 8px; background: #fff; border: 1px solid #CBD5E1; color: #0F3A5E; text-decoration: none; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; }
		.ml-tab:hover { background: #F0F9FF; border-color: #0EA5E9; color: #0284C7; }
		.ml-tab.active { background: #0284C7; border-color: #0284C7; color: #fff; }
		.ml-badge { background: rgba(15, 58, 94, 0.12); padding: 2px 7px; border-radius: 999px; font-size: 11px; }
		.ml-tab.active .ml-badge { background: rgba(255,255,255,0.22); color: #fff; }
		.ml-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 24px; }
		.ml-kpi { background: #fff; border: 1px solid #DBEAFE; border-radius: 12px; padding: 18px 20px; text-decoration: none; color: inherit; transition: transform .15s ease, box-shadow .15s ease; }
		.ml-kpi:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(2,132,199,0.12); }
		.ml-kpi-label { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #64748B; font-weight: 600; }
		.ml-kpi-val { font-size: 30px; font-weight: 700; color: #0F3A5E; margin: 6px 0 4px; }
		.ml-kpi-sub { font-size: 12px; color: #0284C7; }
		.ml-card { background: #fff; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; margin-bottom: 20px; }
		.ml-card h2 { margin-top: 0; color: #0F3A5E; font-size: 17px; }
		.ml-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 12px; }
		.ml-form-grid input, .ml-form-grid select, .ml-card textarea { width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; }
		.ml-pill { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; }
		.ml-pill-green { background: #DCFCE7; color: #166534; }
		.ml-pill-amber { background: #FEF3C7; color: #92400E; }
		.ml-pill-blue { background: #E0F2FE; color: #075985; }
		.ml-pill-gray { background: #F1F5F9; color: #475569; }
		.ml-gallery-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
		.ml-g-item { border: 1px solid #DBEAFE; border-radius: 10px; overflow: hidden; background: #F8FAFC; display: flex; flex-direction: column; }
		.ml-g-item img { width: 100%; height: 170px; object-fit: cover; object-position: center 20%; display: block; }
		.ml-g-body { padding: 10px 12px; display: flex; flex-direction: column; gap: 8px; }
		.ml-actions-row { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
	</style>

	<div class="ml-dash-wrap">
		<div class="ml-dash-header">
			<div>
				<h1>Magnet Logistics — Management Dashboard</h1>
				<p>Manage client testimonies, quotation requests, contact messages, blog articles, and gallery photos from one place.</p>
			</div>
			<div>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" class="button">View Live Website</a>
			</div>
		</div>

		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<div class="ml-tabs">
			<a class="ml-tab <?php echo 'overview' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=overview' ); ?>">Overview</a>
			<a class="ml-tab <?php echo 'testimonies' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=testimonies' ); ?>">Testimonies <span class="ml-badge"><?php echo esc_html( $t_pub . ( $t_pend ? " / {$t_pend} pending" : '' ) ); ?></span></a>
			<a class="ml-tab <?php echo 'quotations' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=quotations' ); ?>">Quotations <span class="ml-badge"><?php echo esc_html( $q_total . ( $q_new ? " / {$q_new} new" : '' ) ); ?></span></a>
			<a class="ml-tab <?php echo 'contact' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=contact' ); ?>">Contact Us <span class="ml-badge"><?php echo esc_html( $c_total . ( $c_new ? " / {$c_new} new" : '' ) ); ?></span></a>
			<a class="ml-tab <?php echo 'articles' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=articles' ); ?>">Blog Articles <span class="ml-badge"><?php echo esc_html( $a_pub ); ?></span></a>
			<a class="ml-tab <?php echo 'gallery' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=gallery' ); ?>">Gallery <span class="ml-badge"><?php echo esc_html( $g_count ); ?></span></a>
			<a class="ml-tab <?php echo 'email' === $tab ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url . '&tab=email' ); ?>">Email / SMTP</a>
		</div>

		<?php if ( 'overview' === $tab ) : ?>
			<div class="ml-kpis">
				<a class="ml-kpi" href="<?php echo esc_url( $base_url . '&tab=testimonies' ); ?>">
					<div class="ml-kpi-label">Testimonies</div>
					<div class="ml-kpi-val"><?php echo esc_html( $t_pub ); ?></div>
					<div class="ml-kpi-sub"><?php echo esc_html( $t_pend ); ?> awaiting approval</div>
				</a>
				<a class="ml-kpi" href="<?php echo esc_url( $base_url . '&tab=quotations' ); ?>">
					<div class="ml-kpi-label">Quotation Requests</div>
					<div class="ml-kpi-val"><?php echo esc_html( $q_total ); ?></div>
					<div class="ml-kpi-sub"><?php echo esc_html( $q_new ); ?> new / unread</div>
				</a>
				<a class="ml-kpi" href="<?php echo esc_url( $base_url . '&tab=contact' ); ?>">
					<div class="ml-kpi-label">Contact Us Messages</div>
					<div class="ml-kpi-val"><?php echo esc_html( $c_total ); ?></div>
					<div class="ml-kpi-sub"><?php echo esc_html( $c_new ); ?> new / unread</div>
				</a>
				<a class="ml-kpi" href="<?php echo esc_url( $base_url . '&tab=articles' ); ?>">
					<div class="ml-kpi-label">Blog Articles</div>
					<div class="ml-kpi-val"><?php echo esc_html( $a_pub ); ?></div>
					<div class="ml-kpi-sub"><?php echo esc_html( $a_draft ); ?> drafts</div>
				</a>
				<a class="ml-kpi" href="<?php echo esc_url( $base_url . '&tab=gallery' ); ?>">
					<div class="ml-kpi-label">Gallery Photos</div>
					<div class="ml-kpi-val"><?php echo esc_html( $g_count ); ?></div>
					<div class="ml-kpi-sub">Duplicate-free on /gallery/</div>
				</a>
			</div>
			<div class="ml-card">
				<h2>Quick Links</h2>
				<div class="ml-actions-row">
					<a class="button button-primary" href="<?php echo esc_url( $base_url . '&tab=testimonies' ); ?>">Manage Testimonies</a>
					<a class="button" href="<?php echo esc_url( $base_url . '&tab=quotations' ); ?>">Review Quotations</a>
					<a class="button" href="<?php echo esc_url( $base_url . '&tab=contact' ); ?>">Review Contact Messages</a>
					<a class="button" href="<?php echo esc_url( $base_url . '&tab=articles' ); ?>">Publish Blog Article</a>
					<a class="button" href="<?php echo esc_url( $base_url . '&tab=gallery' ); ?>">Update Gallery</a>
					<a class="button" href="<?php echo esc_url( home_url( '/gallery/' ) ); ?>" target="_blank">Open /gallery/</a>
					<a class="button" href="<?php echo esc_url( home_url( '/news/' ) ); ?>" target="_blank">Open /news/</a>
				</div>
			</div>

		<?php elseif ( 'testimonies' === $tab ) : ?>
			<div class="ml-card">
				<h2>Add New Testimony</h2>
				<form method="post">
					<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
					<input type="hidden" name="magnet_dash_action" value="add_testimony" />
					<div class="ml-form-grid">
						<input type="text" name="t_name" placeholder="Client Name (e.g. Jean-Paul)" required />
						<input type="text" name="t_role" placeholder="Role & Location (e.g. Importer, Kigali)" required />
						<select name="t_rating">
							<option value="5">5 Stars (★★★★★)</option>
							<option value="4">4 Stars (★★★★)</option>
							<option value="3">3 Stars (★★★)</option>
						</select>
						<select name="t_status">
							<option value="publish">Published immediately</option>
							<option value="pending">Pending review</option>
						</select>
					</div>
					<textarea name="t_message" rows="3" placeholder="Customer testimonial message..." required></textarea>
					<p style="margin-bottom:0;"><button type="submit" class="button button-primary">Add Testimony</button></p>
				</form>
			</div>

			<div class="ml-card">
				<h2>All Testimonies</h2>
				<?php
				$testimonies = get_posts( array(
					'post_type'      => 'client_testimonial',
					'post_status'    => array( 'publish', 'pending', 'draft' ),
					'numberposts'    => 100,
					'orderby'        => 'date',
					'order'          => 'DESC',
				) );
				?>
				<table class="widefat striped">
					<thead><tr><th>Client</th><th>Role & Location</th><th>Rating</th><th>Message</th><th>Status</th><th>Actions</th></tr></thead>
					<tbody>
					<?php if ( empty( $testimonies ) ) : ?>
						<tr><td colspan="6">No testimonies yet.</td></tr>
					<?php else : foreach ( $testimonies as $t ) :
						$role   = get_post_meta( $t->ID, '_testimonial_role', true );
						$rating = (int) ( get_post_meta( $t->ID, '_testimonial_rating', true ) ?: 5 );
						$pill   = 'publish' === $t->post_status ? 'ml-pill-green' : ( 'pending' === $t->post_status ? 'ml-pill-amber' : 'ml-pill-gray' );
					?>
						<tr>
							<td><strong><?php echo esc_html( $t->post_title ); ?></strong><br><small><?php echo esc_html( get_the_date( 'Y-m-d H:i', $t ) ); ?></small></td>
							<td><?php echo esc_html( $role ); ?></td>
							<td><?php echo esc_html( str_repeat( '★', $rating ) ); ?></td>
							<td><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $t->post_content ), 24 ) ); ?></td>
							<td><span class="ml-pill <?php echo esc_attr( $pill ); ?>"><?php echo esc_html( ucfirst( $t->post_status ) ); ?></span></td>
							<td>
								<div class="ml-actions-row">
									<?php if ( 'publish' !== $t->post_status ) : ?>
									<form method="post"><input type="hidden" name="magnet_dash_action" value="testimony_status" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $t->ID ); ?>" /><input type="hidden" name="new_status" value="publish" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small button-primary">Approve</button></form>
									<?php else : ?>
									<form method="post"><input type="hidden" name="magnet_dash_action" value="testimony_status" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $t->ID ); ?>" /><input type="hidden" name="new_status" value="draft" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small">Unpublish</button></form>
									<?php endif; ?>
									<a class="button button-small" href="<?php echo esc_url( get_edit_post_link( $t->ID ) ); ?>">Edit</a>
									<form method="post" onsubmit="return confirm('Move this testimony to Trash?');"><input type="hidden" name="magnet_dash_action" value="delete_post" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $t->ID ); ?>" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small">Delete</button></form>
								</div>
							</td>
						</tr>
					<?php endforeach; endif; ?>
					</tbody>
				</table>
			</div>

		<?php elseif ( 'quotations' === $tab || 'contact' === $tab ) :
			$stype = 'quotations' === $tab ? 'quote' : 'contact';
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE submission_type=%s ORDER BY created_at DESC LIMIT 200", $stype ) );
			?>
			<div class="ml-card">
				<h2><?php echo 'quote' === $stype ? 'Quotation Requests' : 'Contact Us Form Submissions'; ?></h2>
				<p style="color:#64748B;margin-top:0;">All new submissions from the website forms are automatically logged here.</p>
				<table class="widefat striped">
					<thead><tr><th>Date & Form</th><th>Sender</th><th>Subject / Details</th><th>Status & Admin Notes</th><th>Actions</th></tr></thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="5">No submissions recorded yet. New form submissions will appear here automatically.</td></tr>
					<?php else : foreach ( $rows as $r ) :
						$pill    = 'new' === $r->status ? 'ml-pill-blue' : ( 'replied' === $r->status ? 'ml-pill-green' : ( 'in_progress' === $r->status ? 'ml-pill-amber' : 'ml-pill-gray' ) );
						$payload = json_decode( $r->payload, true );
					?>
						<tr>
							<td><strong>#<?php echo esc_html( $r->id ); ?></strong><br><small><?php echo esc_html( $r->created_at ); ?></small><br><small><?php echo esc_html( $r->form_title ); ?></small></td>
							<td>
								<strong><?php echo esc_html( $r->sender_name ?: '(No name)' ); ?></strong><br>
								<?php if ( $r->sender_email ) : ?><a href="mailto:<?php echo esc_attr( $r->sender_email ); ?>"><?php echo esc_html( $r->sender_email ); ?></a><br><?php endif; ?>
								<?php if ( $r->sender_phone ) : ?><a href="tel:<?php echo esc_attr( $r->sender_phone ); ?>"><?php echo esc_html( $r->sender_phone ); ?></a><?php endif; ?>
							</td>
							<td>
								<?php if ( $r->subject ) : ?><strong><?php echo esc_html( $r->subject ); ?></strong><br><?php endif; ?>
								<?php if ( $r->message ) : ?><div><?php echo esc_html( $r->message ); ?></div><?php endif; ?>
								<?php if ( is_array( $payload ) ) : ?>
									<details style="margin-top:4px;"><summary style="cursor:pointer;color:#0284C7;">All Submitted Fields</summary>
										<ul style="margin:6px 0 0 16px;font-size:12px;">
										<?php foreach ( $payload as $pk => $pv ) : if ( '' === $pv ) continue; ?>
											<li><strong><?php echo esc_html( $pk ); ?>:</strong> <?php echo esc_html( $pv ); ?></li>
										<?php endforeach; ?>
										</ul>
									</details>
								<?php endif; ?>
							</td>
							<td>
								<span class="ml-pill <?php echo esc_attr( $pill ); ?>" style="margin-bottom:6px;"><?php echo esc_html( ucwords( str_replace( '_', ' ', $r->status ) ) ); ?></span>
								<form method="post">
									<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
									<input type="hidden" name="magnet_dash_action" value="update_submission" />
									<input type="hidden" name="sub_id" value="<?php echo esc_attr( $r->id ); ?>" />
									<select name="sub_status" style="width:100%;margin-bottom:4px;">
										<option value="new" <?php selected( $r->status, 'new' ); ?>>New</option>
										<option value="in_progress" <?php selected( $r->status, 'in_progress' ); ?>>In Progress</option>
										<option value="replied" <?php selected( $r->status, 'replied' ); ?>>Replied</option>
										<option value="archived" <?php selected( $r->status, 'archived' ); ?>>Archived</option>
									</select>
									<textarea name="admin_notes" rows="2" placeholder="Internal notes..."><?php echo esc_textarea( $r->admin_notes ); ?></textarea>
									<button class="button button-small button-primary" style="margin-top:4px;">Save</button>
								</form>
							</td>
							<td>
								<form method="post" onsubmit="return confirm('Delete this submission?');">
									<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
									<input type="hidden" name="magnet_dash_action" value="delete_submission" />
									<input type="hidden" name="sub_id" value="<?php echo esc_attr( $r->id ); ?>" />
									<button class="button button-small">Delete</button>
								</form>
							</td>
						</tr>
					<?php endforeach; endif; ?>
					</tbody>
				</table>
			</div>

		<?php elseif ( 'articles' === $tab ) : ?>
			<div class="ml-card">
				<h2>Create New Blog Article</h2>
				<form method="post">
					<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
					<input type="hidden" name="magnet_dash_action" value="add_article" />
					<div class="ml-form-grid">
						<input type="text" name="a_title" placeholder="Article Title" required />
						<?php wp_dropdown_categories( array( 'name' => 'a_category', 'show_option_none' => 'Select Category', 'hide_empty' => false ) ); ?>
						<select name="a_status">
							<option value="publish">Publish immediately</option>
							<option value="draft">Save as Draft</option>
						</select>
						<div class="ml-actions-row">
							<input type="hidden" name="a_thumb_id" id="ml-a-thumb-id" value="" />
							<button type="button" class="button" id="ml-pick-article-thumb">Choose Featured Image</button>
							<span id="ml-a-thumb-label" style="font-size:12px;color:#64748B;">None selected</span>
						</div>
					</div>
					<textarea name="a_excerpt" rows="2" placeholder="Short summary / excerpt (optional)" style="margin-bottom:8px;"></textarea>
					<textarea name="a_content" rows="5" placeholder="Article body content..." required></textarea>
					<p style="margin-bottom:0;"><button type="submit" class="button button-primary">Publish Article</button></p>
				</form>
			</div>

			<div class="ml-card">
				<h2>All Blog Articles</h2>
				<?php
				$articles = get_posts( array(
					'post_type'   => 'post',
					'post_status' => array( 'publish', 'draft', 'pending' ),
					'numberposts' => 100,
					'orderby'     => 'date',
					'order'       => 'DESC',
				) );
				?>
				<table class="widefat striped">
					<thead><tr><th>Image</th><th>Title</th><th>Categories</th><th>Status</th><th>Actions</th></tr></thead>
					<tbody>
					<?php foreach ( $articles as $a ) :
						$thumb = get_the_post_thumbnail_url( $a->ID, 'thumbnail' );
						$cats  = wp_get_post_categories( $a->ID, array( 'fields' => 'names' ) );
						$pill  = 'publish' === $a->post_status ? 'ml-pill-green' : 'ml-pill-gray';
					?>
						<tr>
							<td style="width:72px;"><?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" style="width:64px;height:44px;object-fit:cover;border-radius:6px;" /><?php endif; ?></td>
							<td><strong><?php echo esc_html( $a->post_title ); ?></strong><br><small><?php echo esc_html( get_the_date( 'Y-m-d', $a ) ); ?></small></td>
							<td><?php echo esc_html( implode( ', ', $cats ) ); ?></td>
							<td><span class="ml-pill <?php echo esc_attr( $pill ); ?>"><?php echo esc_html( ucfirst( $a->post_status ) ); ?></span></td>
							<td>
								<div class="ml-actions-row">
									<a class="button button-small" href="<?php echo esc_url( get_permalink( $a->ID ) ); ?>" target="_blank">View</a>
									<a class="button button-small" href="<?php echo esc_url( get_edit_post_link( $a->ID ) ); ?>">Edit</a>
									<?php if ( 'publish' !== $a->post_status ) : ?>
									<form method="post"><input type="hidden" name="magnet_dash_action" value="article_status" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $a->ID ); ?>" /><input type="hidden" name="new_status" value="publish" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small button-primary">Publish</button></form>
									<?php else : ?>
									<form method="post"><input type="hidden" name="magnet_dash_action" value="article_status" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $a->ID ); ?>" /><input type="hidden" name="new_status" value="draft" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small">Set Draft</button></form>
									<?php endif; ?>
									<form method="post" onsubmit="return confirm('Move article to Trash?');"><input type="hidden" name="magnet_dash_action" value="delete_post" /><input type="hidden" name="post_id" value="<?php echo esc_attr( $a->ID ); ?>" /><?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?><button class="button button-small">Delete</button></form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

		<?php elseif ( 'gallery' === $tab ) : ?>
			<div class="ml-card">
				<h2>Add Photo to Gallery (No Duplicates)</h2>
				<form method="post" class="ml-actions-row">
					<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
					<input type="hidden" name="magnet_dash_action" value="gallery_add" />
					<input type="hidden" name="g_image_id" id="ml-g-image-id" value="" required />
					<button type="button" class="button" id="ml-pick-gallery-img">Select or Upload Photo</button>
					<span id="ml-g-img-label" style="font-size:12px;color:#64748B;">No photo selected</span>
					<input type="text" name="g_caption" id="ml-g-caption" placeholder="Photo caption..." style="min-width:280px;" required />
					<button type="submit" class="button button-primary">Add to Gallery</button>
				</form>
			</div>

			<div class="ml-card">
				<h2>Current Gallery Photos (<?php echo esc_html( $g_count ); ?>)</h2>
				<div class="ml-gallery-grid">
				<?php foreach ( $gallery_items as $it ) : ?>
					<div class="ml-g-item">
						<img src="<?php echo esc_url( $it['thumb'] ); ?>" alt="<?php echo esc_attr( $it['caption'] ); ?>" />
						<div class="ml-g-body">
							<small style="color:#64748B;">Media ID #<?php echo esc_html( $it['id'] ); ?></small>
							<form method="post">
								<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
								<input type="hidden" name="magnet_dash_action" value="gallery_update_caption" />
								<input type="hidden" name="g_image_id" value="<?php echo esc_attr( $it['id'] ); ?>" />
								<input type="text" name="g_caption" value="<?php echo esc_attr( $it['caption'] ); ?>" style="width:100%;margin-bottom:6px;" />
								<div class="ml-actions-row">
									<button class="button button-small button-primary">Save Caption</button>
								</div>
							</form>
							<form method="post" onsubmit="return confirm('Remove this photo from /gallery/?');">
								<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
								<input type="hidden" name="magnet_dash_action" value="gallery_remove" />
								<input type="hidden" name="g_image_id" value="<?php echo esc_attr( $it['id'] ); ?>" />
								<button class="button button-small">Remove</button>
							</form>
						</div>
					</div>
				<?php endforeach; ?>
				</div>
			</div>

		<?php elseif ( 'email' === $tab ) :
			$smtp = get_option( 'magnet_smtp_settings', array() );
			?>
			<div class="ml-card">
				<h2>Notification Recipient</h2>
				<p>All <strong>Contact Us</strong> and <strong>Quotation</strong> forms are configured to notify <strong>info@magnetlogistics.rw</strong>.</p>
			</div>
			<div class="ml-card">
				<h2>SMTP Mail Delivery Settings</h2>
				<p style="color:#64748B;margin-top:0;">Configure authenticated SMTP so WordPress can deliver Contact Us and Quotation notifications to <strong>info@magnetlogistics.rw</strong>.</p>
				<form method="post">
					<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
					<input type="hidden" name="magnet_dash_action" value="save_smtp" />
					<p><label><input type="checkbox" name="smtp_enabled" value="1" <?php checked( ! empty( $smtp['enabled'] ) ); ?> /> <strong>Enable SMTP Mail Delivery</strong></label></p>
					<div class="ml-form-grid">
						<input type="text" name="smtp_host" value="<?php echo esc_attr( $smtp['host'] ?? '' ); ?>" placeholder="SMTP Host (e.g. smtp.office365.com or smtp.gmail.com)" />
						<input type="number" name="smtp_port" value="<?php echo esc_attr( $smtp['port'] ?? 587 ); ?>" placeholder="Port (587 or 465)" />
						<select name="smtp_encryption">
							<option value="tls" <?php selected( $smtp['encryption'] ?? 'tls', 'tls' ); ?>>STARTTLS (Port 587)</option>
							<option value="ssl" <?php selected( $smtp['encryption'] ?? 'tls', 'ssl' ); ?>>SSL/TLS (Port 465)</option>
							<option value="none" <?php selected( $smtp['encryption'] ?? 'tls', 'none' ); ?>>None</option>
						</select>
						<input type="text" name="smtp_username" value="<?php echo esc_attr( $smtp['username'] ?? 'info@magnetlogistics.rw' ); ?>" placeholder="SMTP Username" />
						<input type="password" name="smtp_password" value="" placeholder="<?php echo ! empty( $smtp['password'] ) ? '•••••••• (saved; leave blank to keep)' : 'SMTP Password / App Password'; ?>" />
						<input type="email" name="smtp_from_email" value="<?php echo esc_attr( $smtp['from_email'] ?? 'info@magnetlogistics.rw' ); ?>" placeholder="From Email" />
						<input type="text" name="smtp_from_name" value="<?php echo esc_attr( $smtp['from_name'] ?? 'Magnet Logistics Ltd' ); ?>" placeholder="From Name" />
					</div>
					<button type="submit" class="button button-primary">Save SMTP Settings</button>
				</form>
				<form method="post" style="margin-top:14px;">
					<?php wp_nonce_field( 'magnet_dash_nonce_action', 'magnet_dash_nonce' ); ?>
					<input type="hidden" name="magnet_dash_action" value="test_smtp" />
					<button type="submit" class="button">Send Test Email to info@magnetlogistics.rw</button>
				</form>
			</div>
		<?php endif; ?>
	</div>

	<script>
	jQuery(function($){
		function bindMediaPicker(btnId, inputId, labelId, captionId) {
			$(btnId).on('click', function(e){
				e.preventDefault();
				var frame = wp.media({ title: 'Select Image', button: { text: 'Use This Image' }, multiple: false });
				frame.on('select', function(){
					var att = frame.state().get('selection').first().toJSON();
					$(inputId).val(att.id);
					$(labelId).text('Selected #' + att.id + ' (' + att.filename + ')');
					if (captionId && !$(captionId).val()) {
						$(captionId).val(att.alt || att.title || '');
					}
				});
				frame.open();
			});
		}
		bindMediaPicker('#ml-pick-article-thumb', '#ml-a-thumb-id', '#ml-a-thumb-label', null);
		bindMediaPicker('#ml-pick-gallery-img', '#ml-g-image-id', '#ml-g-img-label', '#ml-g-caption');
	});
	</script>
	<?php
}
