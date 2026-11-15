<?php
/**
 * Edit session details: staff change one session's own copy of its type's
 * details (package-lock.php) - what's included, the photo count, when the
 * photos are due, gallery access and the notes the client reads. The session
 * type itself is untouched.
 *
 * Opened as entity panel "package"; saved through
 * mankai_portal_ajax_save_session_panel() (edit-panels.php), which checks the
 * session nonce, manage_options and edit_post first.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The notes the client reads, in the order the panels show them.
 *
 * @return array<string,string> Field => label.
 */
function mankai_portal_session_details_edit_notes() {
	return array(
		'description'         => __( 'About this session', 'mankai-crm' ),
		'what_to_expect'      => __( 'What to expect', 'mankai-crm' ),
		'preparation_notes'   => __( 'How to prepare', 'mankai-crm' ),
		'location_notes'      => __( 'Location', 'mankai-crm' ),
		'cancellation_policy' => __( 'Cancellation policy', 'mankai-crm' ),
	);
}

/**
 * The Edit session details panel.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_package_panel( $session_id ) {
	$ctx = function_exists( 'mankai_portal_admin_session_panel_edit_context' ) ? mankai_portal_admin_session_panel_edit_context( $session_id ) : null;
	if ( ! $ctx || ! function_exists( 'mankai_portal_session_package' ) ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}
	$session_id = (int) $ctx['session_id'];
	$package    = mankai_portal_session_package( $session_id );
	if ( empty( $package['type_key'] ) || ! empty( $package['type_missing'] ) ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html__( 'Choose a session type in Session basics first.', 'mankai-crm' ) . '</p>';
		return;
	}
	$days    = (int) ( $package['turnaround_days'] ?? 0 );
	$due     = function_exists( 'mankai_portal_session_photos_due' ) ? mankai_portal_session_photos_due( $session_id, $days ) : array(
		'ts'  => 0,
		'set' => false,
	);
	$due_ymd = $due['ts'] ? wp_date( 'Y-m-d', $due['ts'] ) : '';

	mankai_portal_admin_session_panel_form_open( $ctx, 'package', 'cp-se-panel-package-form', 'basics', __( 'Edit session details', 'mankai-crm' ), __( 'Changes this session only. Its session type stays as it is.', 'mankai-crm' ) );
	// The date shown when nothing was set by hand: posted back so an untouched
	// field keeps following the session date instead of freezing it.
	echo '<input type="hidden" name="cp_session_package[photos_due_default]" value="' . esc_attr( $due['set'] ? '' : $due_ymd ) . '" />';

	// Same sections and note rows as the read-only Session details panel.
	echo '<div class="cp-sv-details cp-sv-details-edit">';
	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'What’s included', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="screen-reader-text" for="cp-se-pkg-included">' . esc_html__( 'What’s included', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-se-pkg-included" class="cp-ep-input cp-ep-textarea" rows="4" name="cp_session_package[deliverables_included]">' . esc_textarea( (string) ( $package['deliverables_included'] ?? '' ) ) . '</textarea>';
	echo '<p class="cp-sv-details-edit__help">' . esc_html__( 'One item per line.', 'mankai-crm' ) . '</p>';
	echo '</div></section>';

	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Photos', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-details-edit__row">';
	mankai_portal_session_details_edit_number( 'included_images', __( 'Edited images', 'mankai-crm' ), (int) ( $package['included_images'] ?? 0 ), __( '0 = unlimited', 'mankai-crm' ) );
	mankai_portal_session_details_edit_number( 'gallery_access_days', __( 'Gallery open (days)', 'mankai-crm' ), (int) ( $package['gallery_access_days'] ?? 0 ), __( 'After delivery', 'mankai-crm' ) );
	echo '</div>';
	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="cp-se-pkg-due">' . esc_html__( 'Photos due', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-se-pkg-due" class="cp-ep-input" type="date" name="cp_session_package[photos_due]" value="' . esc_attr( $due_ymd ) . '" />';
	if ( ! $due['set'] && $days > 0 && function_exists( 'mankai_portal_session_details_span' ) ) {
		echo '<p class="cp-sv-details-edit__help">' . esc_html(
			sprintf(
				/* translators: %s: delivery time, e.g. "2 weeks". */
				__( '%s after the session date.', 'mankai-crm' ),
				mankai_portal_session_details_span( $days )
			)
		) . '</p>';
	}
	echo '</div></section>';

	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Client experience', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-details__notes">';
	foreach ( mankai_portal_session_details_edit_notes() as $field => $label ) {
		$value = (string) ( $package[ $field ] ?? '' );
		echo '<details class="cp-sv-details__note">';
		echo '<summary>' . esc_html( $label ) . '<span class="cp-sv-details__chev" aria-hidden="true"></span></summary>';
		echo '<label class="screen-reader-text" for="cp-se-pkg-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label>';
		echo '<div class="cp-sv-details-edit__note-body"><textarea id="cp-se-pkg-' . esc_attr( $field ) . '" class="cp-ep-input cp-ep-textarea" rows="4" name="cp_session_package[' . esc_attr( $field ) . ']">' . esc_textarea( $value ) . '</textarea></div>';
		echo '</details>';
	}
	echo '</div></section>';
	/**
	 * More sections of the panel (the Pro client online changes: this session's override and its change
	 * history). Their fields post inside cp_session_package[...]; save them on mankai_portal_session_details_edit_saved.
	 *
	 * @param int                 $session_id Session post ID.
	 * @param array<string,mixed> $package    The session's copy of its type (mankai_portal_session_package()).
	 */
	do_action( 'mankai_portal_session_details_edit_sections', $session_id, $package );
	echo '</div>';

	mankai_portal_admin_session_panel_form_close( $ctx, 'cp-se-panel-package-form' );
}

/**
 * One number field of the panel.
 *
 * @param string $field Package field.
 * @param string $label Label.
 * @param int    $value Current value.
 * @param string $help  Short hint under the field.
 * @return void
 */
function mankai_portal_session_details_edit_number( $field, $label, $value, $help ) {
	$id = 'cp-se-pkg-' . sanitize_key( $field );
	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	echo '<input id="' . esc_attr( $id ) . '" class="cp-ep-input" type="number" min="0" step="1" inputmode="numeric" name="cp_session_package[' . esc_attr( $field ) . ']" value="' . esc_attr( (string) $value ) . '" />';
	echo '<p class="cp-sv-details-edit__help">' . esc_html( $help ) . '</p>';
	echo '</div>';
}

/**
 * Save the panel: the session's own copy only. The caller checked the nonce,
 * manage_options and edit_post.
 *
 * @param int $session_id Session post ID.
 * @return true|WP_Error
 */
function mankai_portal_persist_session_package_from_post( $session_id ) {
	$session_id = absint( $session_id );
	// mankai_portal_ajax_save_session_panel() verified the nonce; every field is sanitized below.
	$raw = isset( $_POST['cp_session_package'] ) && is_array( $_POST['cp_session_package'] ) ? wp_unslash( $_POST['cp_session_package'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
	if ( ! function_exists( 'mankai_portal_session_lock_package' ) ) {
		return new WP_Error( 'cp_package_unavailable', __( 'Save is unavailable.', 'mankai-crm' ) );
	}
	mankai_portal_session_lock_package( $session_id );
	$package = get_post_meta( $session_id, MANKAI_PORTAL_SESSION_PACKAGE_META, true );
	if ( ! is_array( $package ) || empty( $package['type_key'] ) || ! empty( $package['type_missing'] ) ) {
		return new WP_Error( 'cp_package_no_type', __( 'Choose a session type in Session basics first.', 'mankai-crm' ) );
	}

	foreach ( array_merge( array( 'deliverables_included' ), array_keys( mankai_portal_session_details_edit_notes() ) ) as $field ) {
		if ( isset( $raw[ $field ] ) ) {
			$package[ $field ] = sanitize_textarea_field( (string) $raw[ $field ] );
		}
	}
	foreach ( array( 'included_images', 'gallery_access_days' ) as $field ) {
		if ( isset( $raw[ $field ] ) ) {
			$package[ $field ] = absint( $raw[ $field ] );
		}
	}

	// A date set by hand is kept; the shown default left as it was keeps
	// following the session date; an emptied field goes back to the default.
	$due     = sanitize_text_field( (string) ( $raw['photos_due'] ?? '' ) );
	$default = sanitize_text_field( (string) ( $raw['photos_due_default'] ?? '' ) );
	if ( '' === $due || $due === $default ) {
		unset( $package['photos_due'] );
	} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ) {
		$package['photos_due'] = $due;
	}

	update_post_meta( $session_id, MANKAI_PORTAL_SESSION_PACKAGE_META, wp_slash( $package ) );
	/**
	 * After the panel saved, for the sections mankai_portal_session_details_edit_sections added. The caller
	 * checked the nonce, manage_options and edit_post.
	 *
	 * @param int                 $session_id Session post ID.
	 * @param array<string,mixed> $raw        The posted cp_session_package fields, unslashed.
	 */
	do_action( 'mankai_portal_session_details_edit_saved', $session_id, $raw );
	return true;
}
