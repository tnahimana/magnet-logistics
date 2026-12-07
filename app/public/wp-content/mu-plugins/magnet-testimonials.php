<?php
/**
 * Plugin Name: Magnet Logistics Customer Testimonials
 * Description: Allows customers to submit testimonials from the Testimonial section with WP Admin moderation, latest-first sorting, 5-slide limit, and View All modal.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register custom post type for customer-submitted testimonials.
 */
add_action( 'init', function () {
	register_post_type( 'client_testimonial', array(
		'labels' => array(
			'name'               => 'Client Testimonials',
			'singular_name'      => 'Client Testimonial',
			'add_new_item'       => 'Add New Testimonial',
			'edit_item'          => 'Edit Testimonial',
			'all_items'          => 'All Testimonials',
			'not_found'          => 'No testimonials found.',
		),
		'public'       => false,
		'show_ui'      => true,
		'show_in_menu' => true,
		'menu_icon'    => 'dashicons-testimonial',
		'supports'     => array( 'title', 'editor' ),
	) );
} );

/**
 * Show Role/Location and Rating columns in WP Admin list.
 */
add_filter( 'manage_client_testimonial_posts_columns', function ( $columns ) {
	$new = array();
	foreach ( $columns as $k => $v ) {
		$new[ $k ] = $v;
		if ( 'title' === $k ) {
			$new['testimonial_role']   = 'Role & Location';
			$new['testimonial_rating'] = 'Rating';
		}
	}
	return $new;
} );

add_action( 'manage_client_testimonial_posts_custom_column', function ( $column, $post_id ) {
	if ( 'testimonial_role' === $column ) {
		echo esc_html( get_post_meta( $post_id, '_testimonial_role', true ) );
	} elseif ( 'testimonial_rating' === $column ) {
		$rating = (int) get_post_meta( $post_id, '_testimonial_rating', true );
		echo esc_html( str_repeat( '★', max( 1, min( 5, $rating ?: 5 ) ) ) );
	}
}, 10, 2 );

/**
 * Handle AJAX testimonial submission.
 */
function magnet_handle_testimonial_submit() {
	check_ajax_referer( 'magnet_testimonial_nonce', 'nonce' );

	// Simple honeypot check
	if ( ! empty( $_POST['company_website'] ) ) {
		wp_send_json_error( array( 'message' => 'Invalid submission.' ), 400 );
	}

	$name    = isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '';
	$role    = isset( $_POST['client_role'] ) ? sanitize_text_field( wp_unslash( $_POST['client_role'] ) ) : '';
	$rating  = isset( $_POST['client_rating'] ) ? (int) $_POST['client_rating'] : 5;
	$message = isset( $_POST['client_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['client_message'] ) ) : '';

	if ( '' === $name || '' === $role || '' === $message ) {
		wp_send_json_error( array( 'message' => 'Please fill in your name, role/location, and testimonial.' ), 400 );
	}

	$rating = max( 1, min( 5, $rating ) );

	$post_id = wp_insert_post( array(
		'post_type'    => 'client_testimonial',
		'post_title'   => $name,
		'post_content' => $message,
		'post_status'  => 'publish',
	), true );

	if ( is_wp_error( $post_id ) ) {
		wp_send_json_error( array( 'message' => 'Unable to save testimonial right now. Please try again.' ), 500 );
	}

	update_post_meta( $post_id, '_testimonial_role', $role );
	update_post_meta( $post_id, '_testimonial_rating', $rating );

	// Optional client photo upload
	if ( ! empty( $_FILES['client_photo']['name'] ) && isset( $_FILES['client_photo']['error'] ) && UPLOAD_ERR_OK === (int) $_FILES['client_photo']['error'] ) {
		$max_bytes = 5 * 1024 * 1024;
		if ( (int) $_FILES['client_photo']['size'] <= $max_bytes ) {
			$filetype = wp_check_filetype( $_FILES['client_photo']['name'] );
			$allowed  = array( 'jpg', 'jpeg', 'png', 'webp' );
			if ( ! empty( $filetype['ext'] ) && in_array( strtolower( $filetype['ext'] ), $allowed, true ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$attach_id = media_handle_upload( 'client_photo', $post_id );
				if ( ! is_wp_error( $attach_id ) ) {
					set_post_thumbnail( $post_id, $attach_id );
				}
			}
		}
	}

	$admin_email = get_option( 'admin_email' );
	if ( $admin_email ) {
		wp_mail(
			$admin_email,
			'New Customer Testimonial Submitted - Magnet Logistics',
			"Name: {$name}\nRole & Location: {$role}\nRating: {$rating}/5\n\nTestimonial:\n{$message}\n\nReview in WordPress Admin under Client Testimonials."
		);
	}

	wp_send_json_success( array(
		'message' => 'Thank you! Your testimonial has been published.',
	) );
}
add_action( 'wp_ajax_magnet_submit_testimonial', 'magnet_handle_testimonial_submit' );
add_action( 'wp_ajax_nopriv_magnet_submit_testimonial', 'magnet_handle_testimonial_submit' );

/**
 * Build the combined testimonial list sorted from latest to oldest.
 */
function magnet_build_testimonial_list( $base_items = array() ) {
	$published = get_posts( array(
		'post_type'      => 'client_testimonial',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
	) );

	$default_img = array(
		'url'    => home_url( '/wp-content/uploads/2026/12/default_testimonial_avatar.jpg' ),
		'id'     => 10394,
		'size'   => '',
		'alt'    => '',
		'source' => 'library',
	);

	$dynamic_items = array();
	foreach ( $published as $p ) {
		$role     = get_post_meta( $p->ID, '_testimonial_role', true );
		$rating   = (int) get_post_meta( $p->ID, '_testimonial_rating', true );
		$thumb_id = get_post_thumbnail_id( $p->ID );
		$img      = $default_img;
		if ( $thumb_id ) {
			$thumb_url = wp_get_attachment_image_url( $thumb_id, 'medium' );
			if ( $thumb_url ) {
				$img['url'] = $thumb_url;
				$img['id']  = (int) $thumb_id;
			}
		}
		$img['alt'] = $p->post_title;
		$dynamic_items[] = array(
			'_id'      => 'ct_' . $p->ID,
			'title'    => $p->post_title,
			'position' => $role ?: 'Valued Client',
			'desc'     => '“' . trim( wp_strip_all_tags( $p->post_content ), " \t\n\r\0\x0B\"“”" ) . '”',
			'image'    => $img,
			'rating'   => $rating ? max( 1, min( 5, $rating ) ) : 5,
			'date'     => get_the_date( 'M j, Y', $p ),
		);
	}

	$normalized_base = array();
	if ( is_array( $base_items ) ) {
		foreach ( $base_items as $item ) {
			if ( ! isset( $item['rating'] ) ) {
				$item['rating'] = 5;
			}
			$normalized_base[] = $item;
		}
	}

	// Newest published customer testimonials first (latest -> oldest), then baseline Elementor items.
	$all_items = array_merge( $dynamic_items, $normalized_base );
	$GLOBALS['magnet_all_testimonials'] = $all_items;

	return $all_items;
}

/**
 * Sort testimonials latest -> oldest and limit Elementor carousel to 5 recent testimonies.
 */
add_action( 'elementor/widget/before_render_content', function ( $widget ) {
	if ( 'pxl_testimonial_carousel' !== $widget->get_name() ) {
		return;
	}
	$base_items = $widget->get_settings( 'testimonial' );
	$all_items  = magnet_build_testimonial_list( is_array( $base_items ) ? $base_items : array() );
	$recent_5   = array_slice( $all_items, 0, 5 );
	$widget->set_settings( 'testimonial', $recent_5 );
} );

/**
 * Shortcode: [magnet_testimonial_form]
 */
add_shortcode( 'magnet_testimonial_form', function () {
	$nonce    = wp_create_nonce( 'magnet_testimonial_nonce' );
	$ajax_url = admin_url( 'admin-ajax.php' );

	$all_items = isset( $GLOBALS['magnet_all_testimonials'] ) && is_array( $GLOBALS['magnet_all_testimonials'] )
		? $GLOBALS['magnet_all_testimonials']
		: magnet_build_testimonial_list();
	$total_count = count( $all_items );

	ob_start();
	?>
	<div class="magnet-testimonial-cta-wrap">
		<div class="magnet-testimonial-btn-row">
			<button type="button" class="magnet-testimonial-toggle-btn" aria-haspopup="dialog" aria-expanded="false">
				Leave a Testimonial
			</button>
			<?php if ( $total_count > 0 ) : ?>
				<button type="button" class="magnet-view-all-btn" aria-haspopup="dialog" aria-expanded="false">
					View All Testimonials (<?php echo esc_html( $total_count ); ?>)
				</button>
			<?php endif; ?>
		</div>
		<div class="magnet-tf-toast" role="status" aria-live="polite" hidden></div>

		<!-- Submit Testimonial Modal -->
		<div class="magnet-testimonial-modal" role="dialog" aria-modal="true" aria-labelledby="magnet-tf-modal-title" hidden>
			<div class="magnet-testimonial-backdrop"></div>
			<div class="magnet-testimonial-form-card">
				<button type="button" class="magnet-tf-close" aria-label="Close popup">&times;</button>
				<h4 id="magnet-tf-modal-title" class="magnet-tf-title">Share Your Experience with Magnet Logistics</h4>
				<p class="magnet-tf-sub">Worked with us in Rwanda or Uganda? Tell us how we supported your shipment.</p>

				<form class="magnet-testimonial-form" enctype="multipart/form-data" data-ajax-url="<?php echo esc_url( $ajax_url ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<div class="magnet-tf-hp" aria-hidden="true">
						<label>Website <input type="text" name="company_website" tabindex="-1" autocomplete="off"></label>
					</div>
					<div class="magnet-tf-row">
						<div class="magnet-tf-field">
							<label for="magnet-tf-name">Full Name *</label>
							<input id="magnet-tf-name" type="text" name="client_name" placeholder="e.g. Jean-Paul Mugabo" required>
						</div>
						<div class="magnet-tf-field">
							<label for="magnet-tf-role">Role &amp; City *</label>
							<input id="magnet-tf-role" type="text" name="client_role" placeholder="e.g. Import Manager, Kigali, Rwanda" required>
						</div>
					</div>
					<div class="magnet-tf-row">
						<div class="magnet-tf-field">
							<label for="magnet-tf-rating">Rating</label>
							<select id="magnet-tf-rating" name="client_rating">
								<option value="5" selected>5 Stars - Excellent</option>
								<option value="4">4 Stars - Very Good</option>
								<option value="3">3 Stars - Good</option>
								<option value="2">2 Stars - Fair</option>
								<option value="1">1 Star - Poor</option>
							</select>
						</div>
						<div class="magnet-tf-field">
							<label for="magnet-tf-photo">Your Photo (Optional)</label>
							<input id="magnet-tf-photo" type="file" name="client_photo" accept="image/jpeg,image/png,image/webp">
						</div>
					</div>
					<div class="magnet-tf-field">
						<label for="magnet-tf-message">Your Testimonial *</label>
						<textarea id="magnet-tf-message" name="client_message" rows="4" placeholder="Share your experience with our clearing, transport, or delivery team..." required></textarea>
					</div>
					<div class="magnet-tf-actions">
						<button type="submit" class="magnet-tf-submit">Submit Testimonial</button>
						<button type="button" class="magnet-tf-cancel">Cancel</button>
					</div>
					<div class="magnet-tf-status" role="status" aria-live="polite"></div>
				</form>
			</div>
		</div>

		<!-- View All Testimonials Modal (Latest to Oldest) -->
		<?php if ( $total_count > 0 ) : ?>
		<div class="magnet-all-testimonials-modal" role="dialog" aria-modal="true" aria-labelledby="magnet-all-modal-title" hidden>
			<div class="magnet-testimonial-backdrop"></div>
			<div class="magnet-testimonial-form-card magnet-all-card">
				<button type="button" class="magnet-tf-close magnet-all-close" aria-label="Close all testimonials">&times;</button>
				<h4 id="magnet-all-modal-title" class="magnet-tf-title">All Client Testimonials (<?php echo esc_html( $total_count ); ?>)</h4>
				<p class="magnet-tf-sub">Sorted from latest to oldest client reviews across Rwanda &amp; Uganda.</p>

				<div class="magnet-all-list">
					<?php foreach ( $all_items as $item ) :
						$title    = $item['title'] ?? '';
						$position = $item['position'] ?? '';
						$desc     = $item['desc'] ?? '';
						$img_url  = $item['image']['url'] ?? '';
						$rating   = isset( $item['rating'] ) ? (int) $item['rating'] : 5;
						$stars    = str_repeat( '★', max( 1, min( 5, $rating ) ) );
						?>
						<article class="magnet-all-item">
							<div class="magnet-all-item-head">
								<?php if ( $img_url ) : ?>
									<img class="magnet-all-avatar" src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $title ); ?>">
								<?php endif; ?>
								<div class="magnet-all-meta">
									<div class="magnet-all-name"><?php echo esc_html( $title ); ?></div>
									<div class="magnet-all-role"><?php echo esc_html( $position ); ?></div>
									<div class="magnet-all-stars" aria-label="<?php echo esc_attr( $rating ); ?> out of 5 stars"><?php echo esc_html( $stars ); ?></div>
								</div>
							</div>
							<p class="magnet-all-quote"><?php echo esc_html( $desc ); ?></p>
						</article>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php endif; ?>
	</div>
	<style>
		.magnet-testimonial-cta-wrap {
			text-align: center;
			margin-top: 28px;
			position: relative;
			z-index: 6;
		}
		.magnet-testimonial-btn-row {
			display: inline-flex;
			flex-wrap: wrap;
			justify-content: center;
			gap: 12px;
		}
		.magnet-testimonial-toggle-btn,
		.magnet-tf-submit {
			background-color: #0EA5E9 !important;
			color: #FFFFFF !important;
			border: 1px solid #0EA5E9 !important;
			border-radius: 9999px;
			padding: 13px 28px;
			font-family: Inter, sans-serif;
			font-size: 15px;
			font-weight: 600;
			cursor: pointer;
			transition: background-color 0.2s ease, transform 0.2s ease;
		}
		.magnet-testimonial-toggle-btn:hover,
		.magnet-tf-submit:hover {
			background-color: #0284C7 !important;
			border-color: #0284C7 !important;
			transform: translateY(-1px);
		}
		.magnet-view-all-btn {
			background-color: #F0F8FF !important;
			color: #0369A1 !important;
			border: 1px solid #BAE6FD !important;
			border-radius: 9999px;
			padding: 13px 26px;
			font-family: Inter, sans-serif;
			font-size: 15px;
			font-weight: 600;
			cursor: pointer;
			transition: background-color 0.2s ease, transform 0.2s ease;
		}
		.magnet-view-all-btn:hover {
			background-color: #E0F2FE !important;
			transform: translateY(-1px);
		}
		.magnet-tf-toast {
			max-width: 560px;
			margin: 14px auto 0;
			background-color: #E0F2FE;
			color: #0369A1;
			border: 1px solid #BAE6FD;
			border-radius: 10px;
			padding: 11px 16px;
			font-size: 14px;
			font-weight: 600;
		}
		.magnet-testimonial-modal,
		.magnet-all-testimonials-modal {
			position: fixed;
			inset: 0;
			z-index: 99999;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 20px;
		}
		.magnet-testimonial-modal[hidden],
		.magnet-all-testimonials-modal[hidden] {
			display: none !important;
		}
		.magnet-testimonial-backdrop {
			position: absolute;
			inset: 0;
			background-color: rgba(15, 58, 94, 0.55);
			backdrop-filter: blur(3px);
		}
		.magnet-testimonial-form-card {
			position: relative;
			z-index: 2;
			width: 100%;
			max-width: 640px;
			max-height: 90vh;
			overflow-y: auto;
			background-color: #FFFFFF;
			border: 1px solid #BAE6FD;
			border-radius: 16px;
			padding: 30px 32px;
			text-align: left;
			box-shadow: 0 20px 50px rgba(15, 58, 94, 0.25);
		}
		.magnet-all-card {
			max-width: 780px;
		}
		.magnet-all-list {
			display: grid;
			gap: 16px;
			margin-top: 8px;
		}
		.magnet-all-item {
			background-color: #F8FAFC;
			border: 1px solid #E0F2FE;
			border-radius: 14px;
			padding: 18px 20px;
		}
		.magnet-all-item-head {
			display: flex;
			align-items: center;
			gap: 14px;
			margin-bottom: 10px;
		}
		.magnet-all-avatar {
			width: 54px;
			height: 54px;
			border-radius: 9999px;
			object-fit: cover;
			object-position: center top;
			border: 2px solid #BAE6FD;
			flex-shrink: 0;
		}
		.magnet-all-name {
			color: #0F3A5E;
			font-size: 17px;
			font-weight: 700;
			line-height: 1.3;
		}
		.magnet-all-role {
			color: #0284C7;
			font-size: 13px;
			font-weight: 500;
		}
		.magnet-all-stars {
			color: #0EA5E9;
			font-size: 13px;
			letter-spacing: 1px;
			margin-top: 2px;
		}
		.pxl-testimonial-carousel2 .pxl-item--rating {
			color: #0EA5E9;
			font-size: 18px;
			letter-spacing: 3px;
			line-height: 1;
			margin-bottom: 14px;
			text-align: center;
		}
		.magnet-all-quote {
			color: #334155;
			font-size: 15px;
			line-height: 1.65;
			margin: 0;
		}
		.magnet-tf-close {
			position: absolute;
			top: 14px;
			right: 16px;
			width: 34px;
			height: 34px;
			border-radius: 9999px;
			border: 1px solid #E0F2FE !important;
			background-color: #F0F8FF !important;
			color: #0F3A5E !important;
			font-size: 22px;
			line-height: 1;
			cursor: pointer;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 0;
		}
		.magnet-tf-close:hover {
			background-color: #E0F2FE !important;
		}
		.magnet-tf-title {
			color: #0F3A5E;
			font-size: 22px;
			font-weight: 700;
			margin: 0 36px 6px 0;
		}
		.magnet-tf-sub {
			color: #475569;
			font-size: 15px;
			margin: 0 0 20px;
		}
		.magnet-tf-hp {
			position: absolute;
			left: -9999px;
			opacity: 0;
			height: 0;
			overflow: hidden;
		}
		.magnet-tf-row {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 16px;
		}
		@media (max-width: 640px) {
			.magnet-tf-row {
				grid-template-columns: 1fr;
			}
			.magnet-testimonial-form-card {
				padding: 24px 20px;
			}
		}
		.magnet-tf-field {
			margin-bottom: 16px;
		}
		.magnet-tf-field label {
			display: block;
			color: #0F3A5E;
			font-size: 14px;
			font-weight: 600;
			margin-bottom: 6px;
		}
		.magnet-tf-field input,
		.magnet-tf-field select,
		.magnet-tf-field textarea {
			width: 100%;
			background-color: #F8FAFC;
			border: 1px solid #CBD5E1;
			border-radius: 10px;
			padding: 11px 14px;
			font-size: 15px;
			color: #0F172A;
			box-sizing: border-box;
		}
		.magnet-tf-field input:focus,
		.magnet-tf-field select:focus,
		.magnet-tf-field textarea:focus {
			outline: none;
			border-color: #0EA5E9;
			background-color: #FFFFFF;
			box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.15);
		}
		.magnet-tf-actions {
			display: flex;
			align-items: center;
			gap: 12px;
			margin-top: 6px;
		}
		.magnet-tf-cancel {
			background-color: #F0F8FF !important;
			color: #0369A1 !important;
			border: 1px solid #BAE6FD !important;
			border-radius: 9999px;
			padding: 12px 22px;
			font-size: 14px;
			font-weight: 600;
			cursor: pointer;
		}
		.magnet-tf-status {
			margin-top: 14px;
			font-size: 14px;
			font-weight: 600;
		}
		.magnet-tf-status.is-error {
			color: #B91C1C;
			background-color: #FEE2E2;
			padding: 10px 14px;
			border-radius: 8px;
		}
		.magnet-readmore-btn {
			display: inline-block;
			margin-left: 6px;
			padding: 0;
			border: none !important;
			background: transparent !important;
			color: #0284C7 !important;
			font-family: Inter, sans-serif;
			font-size: 0.8em;
			font-weight: 600;
			cursor: pointer;
			text-decoration: underline;
			vertical-align: baseline;
		}
		.magnet-readmore-btn:hover {
			color: #0369A1 !important;
		}
	</style>
	<script>
	(function() {
		function applyWordLimit(selector, maxWords) {
			document.querySelectorAll(selector).forEach(function(el) {
				if (el.dataset.wordLimited) return;
				el.dataset.wordLimited = '1';
				var fullText = (el.textContent || '').trim();
				var words = fullText.split(/\s+/);
				if (words.length <= maxWords) return;

				var shortText = words.slice(0, maxWords).join(' ') + '...';
				var expanded = false;

				var textNode = document.createElement('span');
				textNode.className = 'magnet-desc-text';
				textNode.textContent = shortText;

				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'magnet-readmore-btn';
				btn.textContent = 'View More';
				btn.setAttribute('aria-expanded', 'false');

				btn.addEventListener('click', function(e) {
					e.stopPropagation();
					expanded = !expanded;
					textNode.textContent = expanded ? fullText : shortText;
					btn.textContent = expanded ? 'View Less' : 'View More';
					btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
					var swiperEl = el.closest('.pxl-swiper-container');
					if (swiperEl && swiperEl.swiper && typeof swiperEl.swiper.updateAutoHeight === 'function') {
						swiperEl.swiper.updateAutoHeight();
					}
				});

				el.textContent = '';
				el.appendChild(textNode);
				el.appendChild(btn);
			});
		}

		applyWordLimit('.pxl-testimonial-carousel2 .pxl-item--desc', 25);
		applyWordLimit('.magnet-all-quote', 25);

		document.querySelectorAll('.magnet-testimonial-cta-wrap').forEach(function(wrap) {
			if (wrap.dataset.bound) return;
			wrap.dataset.bound = '1';
			var toggleBtn = wrap.querySelector('.magnet-testimonial-toggle-btn');
			var viewAllBtn = wrap.querySelector('.magnet-view-all-btn');
			var modal = wrap.querySelector('.magnet-testimonial-modal');
			var allModal = wrap.querySelector('.magnet-all-testimonials-modal');
			var backdrop = modal.querySelector('.magnet-testimonial-backdrop');
			var closeBtn = modal.querySelector('.magnet-tf-close');
			var cancelBtn = modal.querySelector('.magnet-tf-cancel');
			var form = modal.querySelector('.magnet-testimonial-form');
			var status = modal.querySelector('.magnet-tf-status');
			var toast = wrap.querySelector('.magnet-tf-toast');

			if (modal && modal.parentNode !== document.body) {
				document.body.appendChild(modal);
			}
			if (allModal && allModal.parentNode !== document.body) {
				document.body.appendChild(allModal);
			}

			function openModal() {
				modal.removeAttribute('hidden');
				toggleBtn.setAttribute('aria-expanded', 'true');
				document.body.style.overflow = 'hidden';
				status.className = 'magnet-tf-status';
				status.textContent = '';
			}

			function closeModal() {
				modal.setAttribute('hidden', '');
				toggleBtn.setAttribute('aria-expanded', 'false');
				document.body.style.overflow = '';
			}

			function openAllModal() {
				if (!allModal) return;
				allModal.removeAttribute('hidden');
				if (viewAllBtn) viewAllBtn.setAttribute('aria-expanded', 'true');
				document.body.style.overflow = 'hidden';
			}

			function closeAllModal() {
				if (!allModal) return;
				allModal.setAttribute('hidden', '');
				if (viewAllBtn) viewAllBtn.setAttribute('aria-expanded', 'false');
				document.body.style.overflow = '';
			}

			toggleBtn.addEventListener('click', openModal);
			backdrop.addEventListener('click', closeModal);
			closeBtn.addEventListener('click', closeModal);
			cancelBtn.addEventListener('click', closeModal);

			if (viewAllBtn && allModal) {
				var allBackdrop = allModal.querySelector('.magnet-testimonial-backdrop');
				var allClose = allModal.querySelector('.magnet-all-close');
				viewAllBtn.addEventListener('click', openAllModal);
				allBackdrop.addEventListener('click', closeAllModal);
				allClose.addEventListener('click', closeAllModal);
			}

			document.addEventListener('keydown', function(e) {
				if (e.key === 'Escape') {
					if (!modal.hasAttribute('hidden')) closeModal();
					if (allModal && !allModal.hasAttribute('hidden')) closeAllModal();
				}
			});

			form.addEventListener('submit', function(e) {
				e.preventDefault();
				var submitBtn = form.querySelector('.magnet-tf-submit');
				submitBtn.disabled = true;
				submitBtn.textContent = 'Submitting...';
				status.className = 'magnet-tf-status';
				status.textContent = '';

				var fd = new FormData(form);
				fd.append('action', 'magnet_submit_testimonial');
				fd.append('nonce', form.dataset.nonce);

				fetch(form.dataset.ajaxUrl, {
					method: 'POST',
					body: fd,
					credentials: 'same-origin'
				})
				.then(function(r) { return r.json(); })
				.then(function(res) {
					if (res && res.success) {
						form.reset();
						closeModal();
						toast.textContent = res.data.message;
						toast.removeAttribute('hidden');
						setTimeout(function() {
							window.location.reload();
						}, 1500);
					} else {
						status.className = 'magnet-tf-status is-error';
						status.textContent = (res && res.data && res.data.message) ? res.data.message : 'Submission failed. Please try again.';
					}
				})
				.catch(function() {
					status.className = 'magnet-tf-status is-error';
					status.textContent = 'Network error. Please try again.';
				})
				.finally(function() {
					submitBtn.disabled = false;
					submitBtn.textContent = 'Submit Testimonial';
				});
			});
		});
	})();
	</script>
	<?php
	return ob_get_clean();
} );
