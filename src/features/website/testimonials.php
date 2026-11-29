<?php
/**
 * Website Testimonials list, panel/edit, and save (copied from Photography Theme, W6).
 *
 * Forms post to `mankai_website_save_testimonial` so theme hooks can stay loaded
 * until Prompt 11. Meta keys stay `_mk_*`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/testimonial-pending-banner.php';

/**
 * Turn stored post_content (classic HTML or blocks) into plain text suitable for the quote textarea.
 *
 * @param string $raw Raw post_content.
 * @return string
 */
function mankai_website_testimonial_quote_text_from_post_body( $raw ) {
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return '';
	}
	$html = $raw;
	if ( function_exists( 'has_blocks' ) && has_blocks( $html ) ) {
		$html = do_blocks( $html );
	}
	$html = str_replace( array( '</p>', '</div>' ), "\n\n", $html );
	$html = str_replace( array( '<br />', '<br/>', '<br>' ), "\n", $html );
	$text = wp_strip_all_tags( $html );
	$text = preg_replace( '/[ \t]+/u', ' ', $text );
	$text = preg_replace( '/\n{3,}/u', "\n\n", $text );

	return trim( $text );
}

/**
 * Quote text for the editor: meta first, then post body / excerpt (matches shortcode & list card fallbacks).
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function mankai_website_testimonial_get_quote_for_edit( $post ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return '';
	}
	$meta = get_post_meta( $post->ID, '_mankai_quote_text', true );
	if ( is_string( $meta ) && '' !== trim( $meta ) ) {
		return $meta;
	}
	$body = mankai_website_testimonial_quote_text_from_post_body( (string) $post->post_content );
	if ( '' !== $body ) {
		return $body;
	}
	$excerpt = (string) $post->post_excerpt;

	return trim( $excerpt );
}

/**
 * The fields a testimonial's side panel posts, by name: the post's own three and the meta.
 *
 * @return string[]
 */
function mankai_website_testimonial_field_names() {
	return array( 'post_id', 'post_title', 'post_status', '_mankai_client_name', '_mankai_subtitle', '_mankai_source', '_mankai_rating', '_mankai_featured', '_mankai_quote_text', '_mankai_client_photo' );
}

/**
 * Persist testimonial meta from the panel's fields (the classic save, the MkPortal form and the browser-drawn
 * screen all end here).
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $in      The fields, unslashed, by name (mankai_website_testimonial_field_names()).
 */
function mankai_website_save_testimonial_meta( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return;
	}

	foreach ( array( '_mankai_client_name', '_mankai_subtitle' ) as $key ) {
		if ( isset( $in[ $key ] ) ) {
			update_post_meta( $post_id, $key, sanitize_text_field( $in[ $key ] ) );
		}
	}

	if ( isset( $in['_mankai_source'] ) ) {
		$allowed = array( 'google', 'facebook', 'yelp', 'website', 'manual' );
		$src     = sanitize_text_field( $in['_mankai_source'] );
		if ( in_array( $src, $allowed, true ) ) {
			update_post_meta( $post_id, '_mankai_source', $src );
		}
	}

	if ( isset( $in['_mankai_rating'] ) ) {
		update_post_meta( $post_id, '_mankai_rating', max( 1, min( 5, absint( $in['_mankai_rating'] ) ) ) );
	}

	update_post_meta( $post_id, '_mankai_featured', ! empty( $in['_mankai_featured'] ) );

	if ( isset( $in['_mankai_quote_text'] ) ) {
		update_post_meta( $post_id, '_mankai_quote_text', wp_kses_post( $in['_mankai_quote_text'] ) );
	}
	if ( isset( $in['_mankai_client_photo'] ) ) {
		update_post_meta( $post_id, '_mankai_client_photo', absint( $in['_mankai_client_photo'] ) );
	}
}

/**
 * Create or update a testimonial from the side panel's fields: the one function the panel's admin-ajax save and the
 * browser-drawn screen's `save` both call. The caller has checked the request's nonce; this checks the person's
 * capability (create_posts for a new one, edit_post for an existing one).
 *
 * @param array<string,mixed> $in The fields, unslashed, by name (mankai_website_testimonial_field_names()).
 * @return array{ok:bool,id:int,code:string,message:string,http:int} `code` is '', forbidden, create_failed or the
 *         update's own error; `http` the status the ajax handler answers with.
 */
function mankai_website_save_testimonial( array $in ) {
	$fail    = static fn( $code, $message, $http ) => array(
		'ok'      => false,
		'id'      => 0,
		'code'    => $code,
		'message' => $message,
		'http'    => $http,
	);
	$post_id = isset( $in['post_id'] ) ? absint( $in['post_id'] ) : 0;
	$title   = isset( $in['post_title'] ) ? sanitize_text_field( $in['post_title'] ) : '';
	$status  = isset( $in['post_status'] ) ? sanitize_key( $in['post_status'] ) : 'draft';
	if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
		$status = 'draft';
	}
	$status = mankai_website_permitted_post_status( $status, 'mankai_testimonial', $post_id );
	if ( '' === $title ) {
		$client = isset( $in['_mankai_client_name'] ) ? sanitize_text_field( $in['_mankai_client_name'] ) : '';
		$title  = $client ? $client : __( 'New testimonial', 'mankai-crm' );
	}

	if ( $post_id < 1 ) {
		$pto = get_post_type_object( 'mankai_testimonial' );
		if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
			return $fail( 'forbidden', __( 'You cannot create testimonials.', 'mankai-crm' ), 403 );
		}
		$created = wp_insert_post(
			array(
				'post_type'   => 'mankai_testimonial',
				'post_status' => $status,
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $created ) || ! $created ) {
			return $fail( 'create_failed', __( 'Could not create testimonial.', 'mankai-crm' ), 500 );
		}
		$post_id = (int) $created;
	} else {
		if ( ! current_user_can( 'edit_post', $post_id ) || 'mankai_testimonial' !== get_post_type( $post_id ) ) {
			return $fail( 'forbidden', __( 'You cannot edit this testimonial.', 'mankai-crm' ), 403 );
		}
		$updated = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => $title,
				'post_status' => $status,
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			return $fail( 'update_failed', $updated->get_error_message(), 500 );
		}
	}

	mankai_website_save_testimonial_meta( $post_id, $in );

	return array(
		'ok'      => true,
		'id'      => $post_id,
		'code'    => '',
		'message' => __( 'Testimonial saved.', 'mankai-crm' ),
		'http'    => 200,
	);
}

/**
 * The side panel's form as data: every value and default the form shows, the options of its three selects, the client
 * photo and the portal-submission read-out. The PHP form (mankai_website_render_testimonial_panel_form()) prints from
 * this, and the browser-drawn panel draws from it, so the two cannot differ in a value or a default.
 *
 * @param \WP_Post|null $post Post or null for new.
 * @return array<string,mixed>
 */
function mankai_website_testimonial_panel_data( $post = null ) {
	$is_new       = ! ( $post instanceof WP_Post );
	$post_id      = $is_new ? 0 : (int) $post->ID;
	$source       = $is_new ? 'google' : (string) get_post_meta( $post_id, '_mankai_source', true );
	$rating       = $is_new ? 5 : get_post_meta( $post_id, '_mankai_rating', true );
	$featured     = $is_new ? false : get_post_meta( $post_id, '_mankai_featured', true );
	$client_photo = $is_new ? 0 : absint( get_post_meta( $post_id, '_mankai_client_photo', true ) );
	$sources      = function_exists( 'mankai_website_testimonial_source_labels' )
		? mankai_website_testimonial_source_labels()
		: array(
			'google'   => __( 'Google', 'mankai-crm' ),
			'facebook' => __( 'Facebook', 'mankai-crm' ),
			'yelp'     => __( 'Yelp', 'mankai-crm' ),
			'website'  => __( 'Website', 'mankai-crm' ),
			'manual'   => __( 'Manual', 'mankai-crm' ),
		);
	$source_key   = strtolower( trim( $source ) );
	if ( ! isset( $sources[ $source_key ] ) ) {
		$source_key = 'google';
	}
	$statuses = array(
		'publish' => __( 'Published', 'mankai-crm' ),
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'pending' => __( 'Pending review', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
	);
	$options  = array(
		'status' => array(),
		'source' => array(),
		'rating' => array(),
	);
	foreach ( $statuses as $value => $label ) {
		$options['status'][] = array(
			'value' => (string) $value,
			'label' => $label,
		);
	}
	foreach ( $sources as $value => $label ) {
		$options['source'][] = array(
			'value' => (string) $value,
			'label' => $label,
		);
	}
	for ( $i = 1; $i <= 5; $i++ ) {
		$options['rating'][] = array(
			'value' => (string) $i,
			'label' => $i . " \u{2605}",
		);
	}
	return array(
		'post_id'     => $post_id,
		'title'       => $is_new ? '' : (string) get_the_title( $post ),
		'status'      => $is_new ? 'draft' : (string) $post->post_status,
		'client_name' => $is_new ? '' : (string) get_post_meta( $post_id, '_mankai_client_name', true ),
		'subtitle'    => $is_new ? '' : (string) get_post_meta( $post_id, '_mankai_subtitle', true ),
		'source'      => $source_key,
		'rating'      => ( '' === (string) $rating || (int) $rating < 1 ) ? 5 : (int) $rating,
		'featured'    => ( true === $featured || '1' === $featured || 1 === $featured ),
		'quote'       => $is_new ? '' : (string) mankai_website_testimonial_get_quote_for_edit( $post ),
		'photo'       => array(
			'id'  => $client_photo,
			'url' => $client_photo ? (string) wp_get_attachment_image_url( $client_photo, 'medium' ) : '',
		),
		'options'     => $options,
		'incentive'   => $is_new || ! function_exists( 'mankai_website_testimonial_incentive_staff_rows' ) ? null : mankai_website_testimonial_incentive_staff_rows( $post_id ),
	);
}

/**
 * Render testimonial form fields for the module pane (create when $post is null).
 *
 * @param \WP_Post|null $post Post or null for new.
 */
function mankai_website_render_testimonial_panel_form( $post = null ) {
	$d            = mankai_website_testimonial_panel_data( $post );
	$is_new       = $d['post_id'] < 1;
	$post_id      = $d['post_id'];
	$title        = $d['title'];
	$status       = $d['status'];
	$client_name  = $d['client_name'];
	$subtitle     = $d['subtitle'];
	$source_key   = $d['source'];
	$rating       = $d['rating'];
	$is_featured  = $d['featured'];
	$quote_text   = $d['quote'];
	$client_photo = $d['photo']['id'];
	$photo_url    = $d['photo']['url'];
	$st_opts      = array_column( $d['options']['status'], 'label', 'value' );
	$sources      = array_column( $d['options']['source'], 'label', 'value' );

	$tile_class = 'mk-tm-photo-tile' . ( $photo_url ? ' is-filled' : '' );

	echo '<form id="mk-tm-panel-form" class="mk-tm-panel-form" method="post" action="#">';
	wp_nonce_field( 'mankai_website_testimonial_save', 'cp_website_testimonial_nonce' );
	echo '<input type="hidden" name="post_id" id="mk-tm-panel-post-id" value="' . esc_attr( (string) $post_id ) . '" />';
	echo '<input type="hidden" id="mk_client_photo" name="_mankai_client_photo" value="' . esc_attr( (string) $client_photo ) . '" />';

	echo '<div class="mk-tm-panel-form__stack">';

	echo '<div class="mk-tm-photo-field">';
	echo '<button type="button" id="mk-client-photo-upload" class="' . esc_attr( $tile_class ) . '" aria-label="' . esc_attr__( 'Select client photo', 'mankai-crm' ) . '">';
	echo '<span id="mk-client-photo-preview" class="mk-tm-photo-tile__preview">';
	if ( $photo_url ) {
		echo '<img src="' . esc_url( $photo_url ) . '" alt="" id="mk-client-photo-img" class="mk-tm-photo-tile__img" width="96" height="96" loading="lazy" decoding="async" />';
	}
	echo '</span>';
	echo '<span class="mk-tm-photo-tile__placeholder">';
	echo '<span class="mk-tm-photo-tile__icon dashicons dashicons-camera" aria-hidden="true"></span>';
	echo '<span class="mk-tm-photo-tile__label">' . esc_html__( 'Add client photo', 'mankai-crm' ) . '</span>';
	echo '</span>';
	echo '<span class="mk-tm-photo-tile__overlay">' . esc_html__( 'Change photo', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '<button type="button" id="mk-client-photo-remove" class="mk-tm-photo-tile__remove' . ( $client_photo ? '' : ' is-hidden' ) . '" aria-label="' . esc_attr__( 'Remove client photo', 'mankai-crm' ) . '">' . esc_html__( 'Remove', 'mankai-crm' ) . '</button>';
	echo '</div>';

	echo '<div class="mk-tm-panel-form__row">';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--grow">';
	echo '<label class="mk-tm-panel-form__label" for="mk_tm_title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="post_title" id="mk_tm_title" class="regular-text cp-pe-field__input" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr__( 'Internal name', 'mankai-crm' ) . '" required />';
	echo '</div>';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--status">';
	echo '<label class="mk-tm-panel-form__label" for="mk_tm_status">' . esc_html__( 'Status', 'mankai-crm' ) . '</label>';
	echo '<select name="post_status" id="mk_tm_status" class="mk-theme-cpt-edit__select cp-pe-field__input">';
	foreach ( $st_opts as $sk => $sl ) {
		echo '<option value="' . esc_attr( $sk ) . '" ' . selected( $status, $sk, false ) . '>' . esc_html( $sl ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '</div>';

	echo '<div class="mk-tm-panel-form__row">';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--grow">';
	echo '<label class="mk-tm-panel-form__label" for="mk_client_name">' . esc_html__( 'Client name', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_client_name" name="_mankai_client_name" value="' . esc_attr( $client_name ) . '" class="regular-text cp-pe-field__input" placeholder="' . esc_attr__( 'As shown on the site', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--grow">';
	echo '<label class="mk-tm-panel-form__label" for="mk_subtitle">' . esc_html__( 'Subtitle', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_subtitle" name="_mankai_subtitle" value="' . esc_attr( $subtitle ) . '" class="regular-text cp-pe-field__input" placeholder="' . esc_attr__( 'e.g. Photographer, 2024', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '</div>';

	echo '<div class="mk-tm-panel-form__field">';
	echo '<label class="mk-tm-panel-form__label" for="mk_quote_text">' . esc_html_x( 'Quote', 'testimonial: the quote text', 'mankai-crm' ) . '</label>';
	echo '<div class="mk-tm-resize">';
	echo '<textarea id="mk_quote_text" name="_mankai_quote_text" rows="4" class="large-text cp-pe-field__input" placeholder="' . esc_attr__( 'The testimonial quote…', 'mankai-crm' ) . '">' . esc_textarea( $quote_text ) . '</textarea>';
	echo '<button type="button" class="mk-tm-resize__grip" aria-label="' . esc_attr__( 'Resize quote field', 'mankai-crm' ) . '"></button>';
	echo '</div>';
	echo '</div>';

	echo '<div class="mk-tm-panel-form__row">';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--grow">';
	echo '<label class="mk-tm-panel-form__label" for="mk_source">' . esc_html__( 'Source', 'mankai-crm' ) . '</label>';
	echo '<select id="mk_source" name="_mankai_source" class="mk-theme-cpt-edit__select cp-pe-field__input">';
	foreach ( $sources as $val => $lab ) {
		echo '<option value="' . esc_attr( $val ) . '" ' . selected( $source_key, $val, false ) . '>' . esc_html( $lab ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '<div class="mk-tm-panel-form__field mk-tm-panel-form__field--rating">';
	echo '<label class="mk-tm-panel-form__label" for="mk_rating">' . esc_html__( 'Rating', 'mankai-crm' ) . '</label>';
	echo '<select id="mk_rating" name="_mankai_rating" class="mk-theme-cpt-edit__select cp-pe-field__input">';
	for ( $i = 1; $i <= 5; $i++ ) {
		echo '<option value="' . esc_attr( (string) $i ) . '" ' . selected( (int) $rating, $i, false ) . '>' . esc_html( (string) $i ) . ' &#9733;</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '</div>';

	echo '<label class="mk-tm-featured" for="mk_featured">';
	echo '<input type="checkbox" class="mk-tm-featured__input" id="mk_featured" name="_mankai_featured" value="1" ' . checked( $is_featured, true, false ) . ' />';
	echo '<span class="mk-tm-featured__check" aria-hidden="true"></span>';
	echo '<span class="mk-tm-featured__copy">';
	echo '<span class="mk-tm-featured__title">' . esc_html__( 'Featured testimonial', 'mankai-crm' ) . '</span>';
	echo '<span class="mk-tm-featured__hint">' . esc_html__( 'Show in featured sections on the site.', 'mankai-crm' ) . '</span>';
	echo '</span>';
	echo '</label>';

	if ( ! $is_new && function_exists( 'mankai_website_echo_testimonial_incentive_staff_meta' ) ) {
		mankai_website_echo_testimonial_incentive_staff_meta( $post_id );
	}

	echo '</div>';

	echo '<div class="mk-tm-panel-form__footer">';
	echo '<button type="button" class="crm-btn crm-btn--secondary mk-tm-panel-cancel">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="submit" class="crm-btn crm-btn--success mk-tm-panel-save">' . esc_html( $is_new ? __( 'Create testimonial', 'mankai-crm' ) : __( 'Save changes', 'mankai-crm' ) ) . '</button>';
	echo '</div>';
	echo '</form>';
}

/**
 * The side panel's title: "New testimonial", or "Edit: {client or title}".
 *
 * @param \WP_Post|null $post The testimonial, or null for a new one.
 * @return string
 */
function mankai_website_testimonial_panel_title( $post ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return __( 'New testimonial', 'mankai-crm' );
	}
	$client = get_post_meta( $post->ID, '_mankai_client_name', true );
	$title  = $client ? (string) $client : get_the_title( $post );
	if ( ! $title ) {
		$title = __( 'Edit testimonial', 'mankai-crm' );
	}
	return sprintf(
		/* translators: %s: testimonial label */
		__( 'Edit: %s', 'mankai-crm' ),
		$title
	);
}

/**
 * AJAX: module pane form HTML for create (id=0) or edit.
 */
function mankai_website_ajax_testimonial_panel_html() {
	if ( ! isset( $_REQUEST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ), 'mankai_website_testimonial_panel' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot manage testimonials.', 'mankai-crm' ) ), 403 );
	}

	$post_id = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;
	$post    = null;

	if ( $post_id > 0 ) {
		$post = get_post( $post_id );
		if ( ! $post || 'mankai_testimonial' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Testimonial not found.', 'mankai-crm' ) ), 404 );
		}
	} else {
		$pto = get_post_type_object( 'mankai_testimonial' );
		if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot create testimonials.', 'mankai-crm' ) ), 403 );
		}
	}
	$title = mankai_website_testimonial_panel_title( $post );

	ob_start();
	mankai_website_render_testimonial_panel_form( $post );
	$html = ob_get_clean();

	wp_send_json_success(
		array(
			'title' => $title,
			'html'  => $html,
		)
	);
}

/**
 * AJAX: create or update a testimonial from the module pane.
 */
function mankai_website_ajax_save_testimonial() {
	if ( ! isset( $_POST['cp_website_testimonial_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_testimonial_nonce'] ) ), 'mankai_website_testimonial_save' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
	}

	$in = array();
	foreach ( mankai_website_testimonial_field_names() as $name ) {
		if ( isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			$in[ $name ] = '_mankai_quote_text' === $name ? wp_kses_post( wp_unslash( (string) $_POST[ $name ] ) ) : sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above; the quote is the only field that keeps HTML.
		}
	}
	$saved = mankai_website_save_testimonial( $in );
	if ( ! $saved['ok'] ) {
		wp_send_json_error( array( 'message' => $saved['message'] ), $saved['http'] );
	}

	wp_send_json_success(
		array(
			'id'      => $saved['id'],
			'message' => $saved['message'],
			'reload'  => true,
		)
	);
}

add_action( 'wp_ajax_mankai_website_save_testimonial', 'mankai_website_ajax_save_testimonial' );
add_action( 'wp_ajax_mankai_website_testimonial_panel_html', 'mankai_website_ajax_testimonial_panel_html' );
