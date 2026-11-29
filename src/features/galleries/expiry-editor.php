<?php
/**
 * Gallery expiry in the gallery editor (route=galleries&cp_edit_gallery=<id>): the Access
 * panel's closing date, what it means in words, the package's date, the client's request for
 * more time, and the pills that change it (assets/js/gallery-expiry.js posts them to
 * mankai_gallery_set_expiry in expiry-hooks.php).
 *
 * Loaded from expiry-hooks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo the Access panel's closing date: the date field (saved with the panel) with the +7 days /
 * +30 days / No expiry pills right under it, one hint (what the date means, and before delivery
 * what the package gives), a warning when it has passed before delivery or couldn't be read, any
 * request for more time, and Email the client.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return void
 */
function mankai_portal_gallery_expiry_editor_field( $gallery_id, array $gallery ) {
	$gallery_id = absint( $gallery_id );
	$date       = mankai_portal_gallery_expiry_sanitize_date( $gallery['expiry_date'] ?? '' );
	$package    = mankai_portal_gallery_expiry_package_note( $gallery_id, $gallery );
	$asked      = mankai_portal_gallery_expiry_asked_note( $gallery_id, $gallery );
	$past       = mankai_portal_gallery_expiry_past_note( $gallery_id, $gallery );
	mankai_portal_gallery_expiry_enqueue_staff_script();

	echo '<div class="cp-g-field cp-gexp" data-cp-gexp data-gallery="' . esc_attr( (string) $gallery_id ) . '">';
	echo '<label class="cp-g-label" for="cp-gs-expiry">' . esc_html__( 'Open until', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-gs-expiry" type="date" class="widefat" name="expiry_date" value="' . esc_attr( $date ) . '" aria-describedby="cp-gs-expiry-hint" />';
	echo '<div class="cp-gexp__pills" role="group" aria-label="' . esc_attr__( 'Change when the gallery closes', 'mankai-crm' ) . '">';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-gexp-op="extend" data-cp-gexp-days="7">' . esc_html__( '+7 days', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-gexp-op="extend" data-cp-gexp-days="30">' . esc_html__( '+30 days', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-gexp-op="clear">' . esc_html__( 'No expiry', 'mankai-crm' ) . '</button>';
	echo '</div>';
	// assets/js/gallery-expiry.js rewrites the status part after a pill; the package part stays.
	echo '<p class="cp-g-desc cp-gexp__hint" id="cp-gs-expiry-hint"><span data-cp-gexp-status>' . esc_html( mankai_portal_gallery_expiry_staff_status( $gallery_id, $gallery ) ) . '</span>';
	if ( '' !== $package ) {
		echo ' <span class="cp-gexp__package">' . esc_html( $package ) . '</span>';
	}
	echo '</p>';
	// Callouts, not hints: without cp-g-desc, whose grey text would win on their red and amber.
	if ( '' !== $past ) {
		echo '<p class="cp-gexp__warn" data-cp-gexp-warn>' . esc_html( $past ) . '</p>';
	}
	if ( '' !== $asked ) {
		echo '<p class="cp-gexp__asked">' . esc_html( $asked ) . '</p>';
	}
	echo '<label class="cp-g-pass-clear-label cp-gexp__notify" for="cp-gs-expiry-notify"><input type="checkbox" id="cp-gs-expiry-notify" name="expiry_notify" value="1" data-cp-gexp-notify /> ' . esc_html__( 'Email the client when you give more time', 'mankai-crm' ) . '</label>';
	// A note for that email, shown once the box is ticked (send-note.php; the script shows and sends it).
	echo '<div class="cp-gexp__note" data-cp-gexp-note hidden>' . mankai_gallery_send_note_field_html( $gallery, 'expiry', 'expiry_note', __( 'For example: I added a week so you can finish downloading.', 'mankai-crm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_gallery_send_note_field_html() escapes every part.
	echo '</div>';
}

/**
 * The closing date as the Access card's preview line says it.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_gallery_expiry_staff_summary( $gallery ) {
	$date = mankai_portal_gallery_expiry_sanitize_date( is_array( $gallery ) ? ( $gallery['expiry_date'] ?? '' ) : '' );
	if ( '' === $date ) {
		// Nothing saved, or a saved value that isn't a date (closed when the old check closed it).
		return mankai_portal_gallery_is_expired( $gallery ) ? __( 'Closed: the date couldn’t be read', 'mankai-crm' ) : __( 'No expiry', 'mankai-crm' );
	}
	$label = mankai_portal_gallery_expiry_label( $date );
	if ( mankai_portal_gallery_is_expired( $gallery ) ) {
		/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
		return sprintf( __( 'Closed after %s', 'mankai-crm' ), $label );
	}
	/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
	return sprintf( __( 'Open until %s', 'mankai-crm' ), $label );
}

/**
 * What the closing date means right now, under the date field.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string
 */
function mankai_portal_gallery_expiry_staff_status( $gallery_id, array $gallery ) {
	$date  = mankai_portal_gallery_expiry_sanitize_date( $gallery['expiry_date'] ?? '' );
	$saved = is_scalar( $gallery['expiry_date'] ?? '' ) ? trim( (string) ( $gallery['expiry_date'] ?? '' ) ) : '';
	if ( '' === $date && '' !== $saved ) {
		// The date field can't show a value that isn't a date, so say what is saved.
		return mankai_portal_gallery_is_expired( $gallery )
			/* translators: %s: what is saved as the closing date, e.g. "31/10/26" */
			? sprintf( __( 'Saved as “%s”.', 'mankai-crm' ), $saved )
			/* translators: %s: what is saved as the closing date, e.g. "next friday" */
			: sprintf( __( 'Saved as “%s”, which isn’t a date, so the gallery stays open.', 'mankai-crm' ), $saved );
	}
	if ( '' === $date ) {
		return __( 'No closing date: the gallery stays open.', 'mankai-crm' );
	}
	$label = mankai_portal_gallery_expiry_label( $date );
	if ( mankai_portal_gallery_is_expired( $gallery ) && 'view_only' === mankai_portal_gallery_expired_mode() ) {
		/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
		return sprintf( __( 'View only: the client’s last day to download was %s.', 'mankai-crm' ), $label );
	}
	if ( mankai_portal_gallery_is_expired( $gallery ) ) {
		/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
		return sprintf( __( 'Closed: the client’s last day was %s.', 'mankai-crm' ), $label );
	}
	/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
	$text = 0 === mankai_portal_gallery_expiry_days_left( $date ) ? __( 'Open through today.', 'mankai-crm' ) : sprintf( __( 'Open through %s.', 'mankai-crm' ), $label );
	if ( 'package' === mankai_portal_gallery_expiry_source( $gallery_id ) ) {
		$text .= ' ' . __( 'Set from the package when you delivered.', 'mankai-crm' );
	}
	return $text;
}

/**
 * Before delivery, what the gallery's package will give it ("The package keeps it open 30 days
 * after delivery."); '' once delivered (the status line says where the date came from) or when
 * the package sets none.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string
 */
function mankai_portal_gallery_expiry_package_note( $gallery_id, array $gallery ) {
	if ( 'delivered' === (string) ( $gallery['gallery_status'] ?? '' ) ) {
		return '';
	}
	$days = mankai_portal_gallery_package_access_days( $gallery_id );
	if ( $days < 1 ) {
		return '';
	}
	/* translators: %d: number of days */
	return sprintf( _n( 'The package keeps it open %d day after delivery.', 'The package keeps it open %d days after delivery.', $days, 'mankai-crm' ), $days );
}

/**
 * The warning for a gallery whose saved closing date couldn't be read and keeps it closed (at any
 * stage), and for one not yet delivered whose closing date has already passed: its client can't
 * open it, and delivering replaces the date only when the package gives one
 * (mankai_portal_gallery_expiry_on_delivered()). '' when there is nothing to warn about.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string
 */
function mankai_portal_gallery_expiry_past_note( $gallery_id, array $gallery ) {
	if ( mankai_portal_gallery_expiry_unreadable_is_closed( $gallery['expiry_date'] ?? '' ) ) {
		return __( 'This gallery’s closing date couldn’t be read, so it’s treated as closed. Set a new date.', 'mankai-crm' );
	}
	if ( 'delivered' === (string) ( $gallery['gallery_status'] ?? '' ) || ! mankai_portal_gallery_is_expired( $gallery ) ) {
		return '';
	}
	if ( mankai_portal_gallery_package_access_days( $gallery_id ) > 0 ) {
		return __( 'This closing date has passed, so the client can’t open the gallery now. Delivering gives it the package’s closing date instead.', 'mankai-crm' );
	}
	return __( 'This closing date has passed, so the client can’t open the gallery, and delivering won’t change that. Give it more time or No expiry first.', 'mankai-crm' );
}

/**
 * When the client last asked for more time (expiry-client.php), or ''.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return string
 */
function mankai_portal_gallery_expiry_asked_note( $gallery_id, array $gallery ) {
	$asked = mankai_portal_gallery_more_time_asked_at( $gallery_id );
	if ( ! $asked ) {
		return '';
	}
	$user = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$name = $user ? ( $user->first_name ? $user->first_name : $user->display_name ) : __( 'The client', 'mankai-crm' );
	/* translators: 1: client's name, 2: date, e.g. "Oct 29" */
	return sprintf( __( '%1$s asked for more time on %2$s.', 'mankai-crm' ), $name, mankai_portal_client_date( 'short', $asked ) );
}

/**
 * The closing date after a change, for the editor script: the field's value, the card line, the
 * words under the field, the past-date warning ('' once there is none), and the toast.
 *
 * @param int  $gallery_id Gallery post ID.
 * @param bool $emailed    Whether the client was emailed about it.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_expiry_state_payload( $gallery_id, $emailed = false ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$gallery = is_array( $gallery ) ? $gallery : array();
	$date    = mankai_portal_gallery_expiry_sanitize_date( $gallery['expiry_date'] ?? '' );
	if ( '' === $date ) {
		$message = __( 'The gallery stays open with no closing date.', 'mankai-crm' );
	} elseif ( mankai_portal_gallery_is_expired( $gallery ) ) {
		/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
		$message = sprintf( __( 'The gallery closed after %s.', 'mankai-crm' ), mankai_portal_gallery_expiry_label( $date ) );
	} else {
		/* translators: %s: the gallery's last open day, e.g. "Oct 28" */
		$message = sprintf( __( 'The gallery is open through %s.', 'mankai-crm' ), mankai_portal_gallery_expiry_label( $date ) );
	}
	if ( $emailed ) {
		$message .= ' ' . __( 'The client was emailed.', 'mankai-crm' );
	}
	return array(
		'expiry'  => $date,
		'summary' => mankai_portal_gallery_expiry_staff_summary( $gallery ),
		'status'  => mankai_portal_gallery_expiry_staff_status( $gallery_id, $gallery ),
		'warn'    => mankai_portal_gallery_expiry_past_note( $gallery_id, $gallery ),
		'message' => $message,
		'emailed' => (bool) $emailed,
	);
}

/**
 * The staff expiry script's data (window.mankaiGalleryExpiry): the editor pills and the Settings
 * "Apply package access" button share it.
 *
 * @return array<string,mixed>
 */
function mankai_portal_gallery_expiry_script_data() {
	return array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'mankai_gallery_expiry' ),
		'i18n'    => array(
			'saved'    => __( 'Saved', 'mankai-crm' ),
			'failed'   => __( 'That didn’t save. Try again.', 'mankai-crm' ),
			'error'    => __( 'Error', 'mankai-crm' ),
			'applying' => __( 'Applying…', 'mankai-crm' ),
			'applied'  => __( 'Done. Those galleries now close on their package’s date.', 'mankai-crm' ),
			'cancel'   => __( 'Cancel', 'mankai-crm' ),
		),
	);
}

/**
 * Queue the staff expiry script for the page footer, with its data.
 *
 * @return void
 */
function mankai_portal_gallery_expiry_enqueue_staff_script() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || wp_script_is( 'mankai-gallery-expiry', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-expiry.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_script( 'mankai-gallery-expiry', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
	wp_add_inline_script( 'mankai-gallery-expiry', 'window.mankaiGalleryExpiry = ' . wp_json_encode( mankai_portal_gallery_expiry_script_data() ) . ';', 'before' );
}
