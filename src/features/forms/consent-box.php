<?php
/**
 * The marketing box on Mankai's inquiry (contact) form and public booking form: one box, never ticked for anyone and
 * never required, printed after the last field and before the button. It is off until the studio turns it on
 * (Settings > Booking page > Marketing emails, consent-box-settings.php) or an add-on does through the API. While it
 * is off the forms print exactly what they printed before it existed.
 *
 * What the person did with it is recorded in the consent log (mankai_consent_record(), src/features/consent/): a
 * ticked box as express consent, with the words they saw and their version; an unticked box, when the opt-out notice
 * was shown under it, as one row of the soft kind (the person is buying, or asking), so the law rules of an add-on
 * can decide what it allows. Never as express consent.
 *
 * Option mankai_email_consent_box (autoload off). Not mankai_marketing_*: that prefix is Mankai Marketing's, and its
 * uninstall deletes it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option that holds the box's settings. */
const MANKAI_CONSENT_BOX_OPTION = 'mankai_email_consent_box';

/** The posted field: top level, never inside fields[] (the contact form's draft script and the booking builder own that). */
const MANKAI_CONSENT_BOX_FIELD = 'mankai_email_consent';

/**
 * The box's settings before anyone has saved them: off, with the stock words.
 *
 * @return array{enabled:bool,label:string,notice:string,show_notice:bool,forms:array{inquiry:bool,booking:bool},wording_version:string}
 */
function mankai_consent_box_defaults() {
	return array(
		'enabled'         => false,
		'label'           => '',
		'notice'          => '',
		'show_notice'     => false,
		'forms'           => array(
			'inquiry' => true,
			'booking' => true,
		),
		'wording_version' => '',
	);
}

/**
 * Settings shaped as stored: known keys only, switches as booleans, the words as plain text.
 *
 * @param array<string,mixed> $raw Settings, as stored or as asked for.
 * @return array{enabled:bool,label:string,notice:string,show_notice:bool,forms:array{inquiry:bool,booking:bool},wording_version:string}
 */
function mankai_consent_box_clean( array $raw ) {
	$clean = mankai_consent_box_defaults();
	$forms = is_array( $raw['forms'] ?? null ) ? $raw['forms'] : array();
	foreach ( array_keys( $clean['forms'] ) as $form ) {
		if ( array_key_exists( $form, $forms ) ) {
			$clean['forms'][ $form ] = (bool) $forms[ $form ];
		}
	}
	$clean['enabled']         = ! empty( $raw['enabled'] );
	$clean['show_notice']     = ! empty( $raw['show_notice'] );
	$clean['label']           = mb_substr( sanitize_text_field( (string) ( $raw['label'] ?? '' ) ), 0, 300 );
	$clean['notice']          = mb_substr( sanitize_text_field( (string) ( $raw['notice'] ?? '' ) ), 0, 600 );
	$clean['wording_version'] = mb_substr( sanitize_text_field( (string) ( $raw['wording_version'] ?? '' ) ), 0, 40 );
	return $clean;
}

/**
 * The box's settings as stored, with the defaults for anything never saved.
 *
 * @return array{enabled:bool,label:string,notice:string,show_notice:bool,forms:array{inquiry:bool,booking:bool},wording_version:string}
 */
function mankai_consent_box_settings() {
	$stored = get_option( MANKAI_CONSENT_BOX_OPTION, array() );
	return mankai_consent_box_clean( is_array( $stored ) ? $stored : array() );
}

/**
 * Stores the box's settings. What is not given keeps its stored value (an add-on may change one switch); every save
 * gets a new wording version, so a consent row always names the words that were on the page.
 *
 * @param array<string,mixed> $settings Any of enabled, label, notice, show_notice, forms (form => bool).
 * @return array{enabled:bool,label:string,notice:string,show_notice:bool,forms:array{inquiry:bool,booking:bool},wording_version:string} What is stored now.
 */
function mankai_consent_box_save( array $settings ) {
	$next = mankai_consent_box_settings();
	foreach ( array( 'enabled', 'label', 'notice', 'show_notice' ) as $key ) {
		if ( array_key_exists( $key, $settings ) ) {
			$next[ $key ] = $settings[ $key ];
		}
	}
	if ( is_array( $settings['forms'] ?? null ) ) {
		$next['forms'] = array_merge( $next['forms'], array_intersect_key( $settings['forms'], $next['forms'] ) );
	}
	$next['wording_version'] = 'v' . time();
	$next                    = mankai_consent_box_clean( $next );
	update_option( MANKAI_CONSENT_BOX_OPTION, $next, false );
	return $next;
}

/**
 * The box's stock words, in the language the form is shown in.
 *
 * @return string
 */
function mankai_consent_box_stock_label() {
	$studio = function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : '';
	$studio = '' !== $studio ? $studio : (string) get_bloginfo( 'name' );
	/* translators: %s: the studio's name. */
	return sprintf( __( 'Send me ideas and offers from %s by email', 'mankai-crm' ), $studio );
}

/**
 * The opt-out notice's stock words, in the language the form is shown in.
 *
 * @return string
 */
function mankai_consent_box_stock_notice() {
	return __( 'We may email you about our photography. You can say no here or unsubscribe any time.', 'mankai-crm' );
}

/**
 * The words next to the box: the studio's own, else the stock words.
 *
 * @param array<string,mixed> $settings mankai_consent_box_settings().
 * @return string
 */
function mankai_consent_box_label( array $settings ) {
	$label = trim( (string) ( $settings['label'] ?? '' ) );
	return '' !== $label ? $label : mankai_consent_box_stock_label();
}

/**
 * The opt-out notice under the box: the studio's own words, else the stock words.
 *
 * @param array<string,mixed> $settings mankai_consent_box_settings().
 * @return string
 */
function mankai_consent_box_notice( array $settings ) {
	$notice = trim( (string) ( $settings['notice'] ?? '' ) );
	return '' !== $notice ? $notice : mankai_consent_box_stock_notice();
}

/**
 * Whether the box is on for a form.
 *
 * @param string $form inquiry or booking.
 * @return bool
 */
function mankai_consent_box_shown( $form ) {
	$settings = mankai_consent_box_settings();
	return $settings['enabled'] && ! empty( $settings['forms'][ (string) $form ] );
}

/**
 * The box for one form: unticked, never required, its words escaped. '' when it is off for that form.
 *
 * @param string $form inquiry (the contact form) or booking (the public booking form).
 * @return string Escaped markup.
 */
function mankai_consent_box_html( $form ) {
	if ( ! in_array( $form, array( 'inquiry', 'booking' ), true ) || ! mankai_consent_box_shown( $form ) ) {
		return '';
	}
	$settings = mankai_consent_box_settings();
	$prefix   = 'booking' === $form ? 'cp-bf' : 'cp-cf';
	$id       = $prefix . '-email-consent';
	mankai_consent_box_enqueue_style();

	$html  = '<div class="mk-consent-box ' . esc_attr( $prefix . '-consent' ) . '">';
	$html .= '<label class="mk-consent-box__label" for="' . esc_attr( $id ) . '">';
	$html .= '<input type="checkbox" class="mk-consent-box__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( MANKAI_CONSENT_BOX_FIELD ) . '" value="1" />';
	$html .= '<span class="mk-consent-box__text">' . esc_html( mankai_consent_box_label( $settings ) ) . '</span>';
	$html .= '</label>';
	if ( $settings['show_notice'] ) {
		$html .= '<p class="mk-consent-box__notice">' . esc_html( mankai_consent_box_notice( $settings ) ) . '</p>';
	}
	return $html . '</div>';
}

/**
 * The box's own small stylesheet, asked for only when a box is printed (a page without one loads nothing new).
 *
 * @return void
 */
function mankai_consent_box_enqueue_style() {
	if ( ! function_exists( 'wp_enqueue_style' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$rel     = 'assets/css/consent-box.css';
	$version = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$version = mankai_portal_get_asset_version( $rel, $version );
	}
	wp_enqueue_style( 'mankai-consent-box', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), $version );
}

/**
 * The address the box was sent from, for the consent row's IP hash. None when the server is replaying a paid booking
 * (the request is then the payment service's, not the person's).
 *
 * @return string
 */
function mankai_consent_box_request_ip() {
	if ( function_exists( 'mankai_bf_is_replay' ) && mankai_bf_is_replay() ) {
		return '';
	}
	return function_exists( 'mankai_pi_client_ip' ) ? (string) mankai_pi_client_ip() : '';
}

/**
 * Records what the person did with the box on a form they sent. A ticked box (field mankai_email_consent, value 1) is
 * consent given, express, with the words shown and their version. An unticked box under the opt-out notice is one
 * consent row of the soft kind: soft-opt-in on the booking form (the person is buying), implied-inquiry on the inquiry
 * form. Nothing is recorded when the box was not on the form, or was left unticked without the notice.
 *
 * The caller has checked the request: the contact form's nonce, or the booking form's token (or the server's replay
 * of a paid booking, whose stored fields keep the box: mankai_bf_checkout_post_data()).
 *
 * @param string            $form  inquiry or booking.
 * @param string            $email The address the person gave.
 * @param array<string,int> $ids   lead_id and user_id when known.
 * @return void
 */
function mankai_consent_box_record_from_post( $form, $email, array $ids ) {
	if ( ! function_exists( 'mankai_consent_record' ) || ! in_array( $form, array( 'inquiry', 'booking' ), true ) || ! mankai_consent_box_shown( $form ) ) {
		return;
	}
	$email = sanitize_email( (string) $email );
	if ( ! is_email( $email ) ) {
		return;
	}
	$settings = mankai_consent_box_settings();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the form's nonce or booking token (see above).
	$ticked = isset( $_POST[ MANKAI_CONSENT_BOX_FIELD ] ) && is_string( $_POST[ MANKAI_CONSENT_BOX_FIELD ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ MANKAI_CONSENT_BOX_FIELD ] ) );
	if ( ! $ticked && ! $settings['show_notice'] ) {
		return;
	}
	$soft = 'booking' === $form ? 'soft-opt-in' : 'implied-inquiry';
	mankai_consent_record(
		array(
			'email'           => $email,
			'action'          => 'given',
			'basis'           => $ticked ? 'express' : $soft,
			'source'          => 'booking' === $form ? 'booking-form' : 'inquiry-form',
			'wording'         => $ticked ? mankai_consent_box_label( $settings ) : mankai_consent_box_notice( $settings ),
			'wording_version' => $settings['wording_version'],
			'optout_offered'  => $settings['show_notice'],
			'lead_id'         => absint( $ids['lead_id'] ?? 0 ),
			'user_id'         => absint( $ids['user_id'] ?? 0 ),
			'ip'              => mankai_consent_box_request_ip(),
		)
	);
}
