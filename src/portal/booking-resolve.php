<?php
/**
 * Public [booking_form] catalog resolve.
 *
 * Session types are the catalog. portal_mode photographer is not required.
 * Does not read the Projects module.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-resolve-request.php';

/**
 * Whether a session type key exists in the catalog.
 *
 * @param array<int, mixed> $session_types Foundation session_types.
 * @param string            $key           Session type key.
 * @return bool
 */
function mankai_bf_session_types_has_key( array $session_types, $key ) {
	$want = sanitize_key( (string) $key );
	if ( '' === $want ) {
		return false;
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $want ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a session-type row is active for public booking.
 *
 * @param mixed $st Session type row.
 * @return bool
 */
function mankai_bf_session_type_is_active( $st ) {
	// An archived type is never bookable, whatever its `active` flag says. The
	// guard sits before the delegation so both branches honour it (see
	// features/session-types/archive.php).
	if ( is_array( $st ) && ! empty( $st['archived'] ) ) {
		return false;
	}
	if ( function_exists( 'mankai_website_portal_session_type_is_active' ) ) {
		return mankai_website_portal_session_type_is_active( $st );
	}
	return is_array( $st ) && ( ! isset( $st['active'] ) || ! empty( $st['active'] ) );
}

/**
 * Whether a catalog key is present and active.
 *
 * @param array<int, mixed> $session_types Foundation session_types.
 * @param string            $key           Session type key.
 * @return bool
 */
function mankai_bf_session_types_has_active_key( array $session_types, $key ) {
	$want = sanitize_key( (string) $key );
	if ( '' === $want ) {
		return false;
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $want ) {
			continue;
		}
		return mankai_bf_session_type_is_active( $st );
	}
	return false;
}

/**
 * Sole active session type key, or empty when zero or many.
 *
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return string
 */
function mankai_bf_sole_active_session_type_key( array $session_types ) {
	$keys = array();
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		if ( isset( $st['active'] ) && empty( $st['active'] ) ) {
			continue;
		}
		$k = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( '' !== $k ) {
			$keys[] = $k;
		}
	}
	return 1 === count( $keys ) ? $keys[0] : '';
}

/**
 * Public booking uses the session-type questionnaire when a key is present.
 *
 * @param string $session_type_key Session type key.
 * @return bool
 */
function mankai_bf_is_session_catalog_booking( $session_type_key ) {
	return '' !== sanitize_key( (string) $session_type_key );
}

/**
 * Costume mode posted to existing booking JS/PHP (photographer = session catalog).
 *
 * @param string $session_type_key Session type key.
 * @return string photographer|developer
 */
function mankai_bf_public_booking_mode( $session_type_key ) {
	return mankai_bf_is_session_catalog_booking( $session_type_key ) ? 'photographer' : 'developer';
}

/**
 * Query args for Stripe booking success/cancel return to the public booking page.
 * Must include form= (session type key or intake id) or a multi-type catalog cannot resolve.
 *
 * @param string $token            Checkout token.
 * @param string $session_type_key Session type key.
 * @param int    $form_post_id     Intake form post id.
 * @param bool   $cancelled        Cancel URL.
 * @return array<string,string>
 */
function mankai_bf_stripe_booking_return_query_args( $token, $session_type_key = '', $form_post_id = 0, $cancelled = false ) {
	$token = sanitize_text_field( (string) $token );
	if ( $cancelled ) {
		$args = array(
			'cp_stripe_booking_cancelled' => '1',
			'cp_stripe_token'             => $token,
		);
	} else {
		$args = array(
			'cp_stripe_booking_success' => '1',
			'cp_stripe_token'           => $token,
			'cp_stripe_session'         => '{CHECKOUT_SESSION_ID}',
		);
	}
	$key = sanitize_key( (string) $session_type_key );
	if ( '' !== $key ) {
		$args['form'] = $key;
	} else {
		$pid = absint( $form_post_id );
		if ( $pid > 0 ) {
			$args['form'] = (string) $pid;
		}
	}
	return $args;
}

/**
 * The intake form ID a public booking page may show, or 0. Draft, private and trashed forms are
 * never shown: ?form=N is set by anyone, so the post status is checked, not only the post type.
 *
 * @param int $form_id Intake form post ID from the URL or shortcode.
 * @return int
 */
function mankai_bf_public_intake_form_id( $form_id ) {
	$form_id = absint( $form_id );
	if ( ! $form_id || ! function_exists( 'mankai_fb_get_intake_form' ) || 'publish' !== get_post_status( $form_id ) ) {
		return 0;
	}
	$form = mankai_fb_get_intake_form( $form_id );
	return ( $form && ! empty( $form['steps'] ) ) ? $form_id : 0;
}

/**
 * Resolve [booking_form] URL/shortcode args to a session type or intake form.
 * Does not read portal_mode. Session type catalog wins over a numeric intake id
 * when the same value is a session type key.
 *
 * @param array             $input { Shortcode and URL values that identify the booking.
 *     @type string $type                         Combined shortcode type + URL type/session keys.
 *     @type string $attr_form                    Shortcode form attr.
 *     @type string $form_get                     Raw ?form=.
 *     @type string $questionnaire_form_id_key    Resolved form_* questionnaire id → session key.
 *     @type string $sole_active_session_type_key Bare-shortcode fallback.
 *     @type int    $sole_intake_form_id          Bare-shortcode intake fallback.
 * }
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return array{session_type_key:string,form_post_id:int,mode:string}
 */
function mankai_bf_resolve_public_booking( array $input, array $session_types ) {
	$type      = sanitize_key( (string) ( $input['type'] ?? '' ) );
	$attr_form = trim( (string) ( $input['attr_form'] ?? '' ) );
	$form_get  = (string) ( $input['form_get'] ?? '' );
	$form_id   = 0;

	if ( '' === $type && '' !== $attr_form && ! ctype_digit( $attr_form ) ) {
		$type = sanitize_key( $attr_form );
	}

	$q_key = sanitize_key( (string) ( $input['questionnaire_form_id_key'] ?? '' ) );
	if ( '' === $type && '' !== $q_key ) {
		$type = $q_key;
	}

	if ( '' === $type && '' !== $form_get && 0 !== strpos( $form_get, 'form_' ) && ! ctype_digit( $form_get ) ) {
		$type = sanitize_key( $form_get );
	}

	$cand_pid = 0;
	if ( '' !== $form_get && ctype_digit( $form_get ) ) {
		$cand_pid = absint( $form_get );
	} elseif ( '' !== $attr_form && ctype_digit( $attr_form ) ) {
		$cand_pid = absint( $attr_form );
	}
	if ( $cand_pid > 0 && '' === $type ) {
		$key_for_numeric = sanitize_key( (string) $cand_pid );
		if ( mankai_bf_session_types_has_key( $session_types, $key_for_numeric ) ) {
			$type = $key_for_numeric;
		} else {
			$form_id = $cand_pid;
		}
	}

	if ( '' === $type && 0 === $form_id ) {
		$sole = sanitize_key( (string) ( $input['sole_active_session_type_key'] ?? '' ) );
		if ( '' !== $sole ) {
			$type = $sole;
		}
	}

	if ( '' === $type && 0 === $form_id ) {
		$form_id = absint( $input['sole_intake_form_id'] ?? 0 );
	}

	if ( '' !== $type && mankai_bf_session_types_has_key( $session_types, $type ) && ! mankai_bf_session_types_has_active_key( $session_types, $type ) ) {
		$type = '';
	}

	$out = array(
		'session_type_key' => $type,
		'form_post_id'     => $form_id,
		'mode'             => mankai_bf_public_booking_mode( $type ),
	);
	return $out;
}

/**
 * Session type key/label for an intake form calendar step (Prompt 26 map).
 *
 * @param array             $settings      Form settings.
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return array{key:string,label:string}
 */
function mankai_bf_intake_session_type_from_settings( array $settings, array $session_types ) {
	if ( function_exists( 'mankai_fb_normalize_form_settings_session_type' ) ) {
		$settings = mankai_fb_normalize_form_settings_session_type( $settings, $session_types );
	}
	$key = sanitize_key( (string) ( $settings['session_type_key'] ?? '' ) );
	if ( '' === $key ) {
		return array(
			'key'   => '',
			'label' => '',
		);
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $key ) {
			continue;
		}
		$label = sanitize_text_field( (string) ( $st['label'] ?? '' ) );
		return array(
			'key'   => $key,
			'label' => '' !== $label ? $label : $key,
		);
	}
	return array(
		'key'   => $key,
		'label' => '',
	);
}

/**
 * Resolve a public booking request into the form + context the wizard renders.
 *
 * Wraps mankai_bf_resolve_public_booking() with everything [booking_form] used to do
 * inline: the att/URL identifiers, the Stripe-return recovery of a lost form key,
 * the sole-session-type and sole-intake conventions, and the session-type row
 * that decides the payment step.
 *
 * @param array $args { Shortcode attributes and query-string options.
 *     @type string $type            Shortcode `type` att.
 *     @type string $form            Shortcode `form` att.
 *     @type bool   $read_query_args Also read ?type / ?session / ?session_type /
 *                                   ?session_type_key / ?form and the Stripe
 *                                   return args. Default true.
 * }
 * @return array{form:array<string,mixed>,context:array<string,mixed>}|WP_Error
 */
function mankai_fb_resolve_booking_request( array $args = array() ) {
	$read_query = ! isset( $args['read_query_args'] ) || ! empty( $args['read_query_args'] );

	$type_from_url = mankai_fb_resolve_request_type_from_url( $read_query );
	$form_get_raw  = mankai_fb_resolve_request_form_param( $read_query );

	$type      = sanitize_key( (string) ( $args['type'] ?? '' ) ?: $type_from_url );
	$attr_form = isset( $args['form'] ) ? trim( (string) $args['form'] ) : '';

	$session_types = function_exists( 'mankai_fb_session_types_for_form_settings' )
		? mankai_fb_session_types_for_form_settings()
		: array();

	$q_key = '';
	if ( '' !== $form_get_raw && 0 === strpos( $form_get_raw, 'form_' ) && function_exists( 'mankai_fb_find_session_type_key_by_questionnaire_form_id' ) ) {
		$q_key = mankai_fb_find_session_type_key_by_questionnaire_form_id( $form_get_raw );
	}

	$need_bare_fallback = ( '' === $type && '' === $attr_form && '' === $form_get_raw && '' === $q_key );
	$sole_intake        = 0;
	if ( $need_bare_fallback ) {
		$sole_intake = mankai_fb_resolve_request_sole_intake_id();
	}

	$resolved = mankai_bf_resolve_public_booking(
		array(
			'type'                         => $type,
			'attr_form'                    => $attr_form,
			'form_get'                     => $form_get_raw,
			'questionnaire_form_id_key'    => $q_key,
			'sole_active_session_type_key' => mankai_bf_sole_active_session_type_key( $session_types ),
			'sole_intake_form_id'          => $sole_intake,
		),
		$session_types
	);
	$type     = $resolved['session_type_key'];
	$form_id  = (int) $resolved['form_post_id'];
	$mode     = $resolved['mode'];

	$form_id = mankai_bf_public_intake_form_id( $form_id );

	$form              = null;
	$context_label     = '';
	$session_type_data = null;

	if ( $type ) {
		list( $form, $context_label, $session_type_data ) = mankai_fb_resolve_request_session_type( $type );
	} elseif ( $form_id ) {
		$form = mankai_fb_get_intake_form( $form_id );
		if ( $form ) {
			$context_label = $form['title'] ?? __( 'Intake Form', 'mankai-crm' );
		}
	}

	if ( ! $form || empty( $form['steps'] ) ) {
		if ( $read_query && mankai_request_get_filled( 'cp_stripe_booking_success' ) ) {
			return new WP_Error(
				'cp_bf_payment_pending',
				__( 'Your payment was received. We are finalizing your booking. Please contact us if you do not receive a confirmation shortly.', 'mankai-crm' )
			);
		}
		return new WP_Error(
			'cp_bf_not_set_up',
			__( 'This booking link is not set up yet. Please contact us for help.', 'mankai-crm' )
		);
	}

	return array(
		'form'    => $form,
		'context' => array(
			'mode'              => $mode,
			'context_label'     => $context_label,
			'session_type_key'  => $type,
			'session_type_data' => $session_type_data,
			'form_post_id'      => $form_id,
		),
	);
}
