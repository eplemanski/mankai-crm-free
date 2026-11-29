<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/paypal-create-order.php';

// Payment-integrity for bill-pay PayPal create/capture (LB-002).
if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/features/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/features/payment-integrity/loader.php';
}

// Portal AJAX handlers (profile, PayPal).

add_action( 'wp_ajax_mankai_portal_profile_update', 'mankai_portal_handle_profile_update' );
/**
 * Saves the current user's profile fields from the portal profile form.
 *
 * @return void
 */
function mankai_portal_handle_profile_update() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}
	if ( ! isset( $_POST['_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ), 'mankai_portal_profile' ) ) {
		wp_send_json_error( __( 'Security check failed.', 'mankai-crm' ) );
	}

	$user_id = get_current_user_id();

	if ( isset( $_POST['first_name'] ) ) {
		wp_update_user(
			array(
				'ID'         => $user_id,
				'first_name' => sanitize_text_field( wp_unslash( $_POST['first_name'] ) ),
			)
		);
	}
	if ( isset( $_POST['last_name'] ) ) {
		wp_update_user(
			array(
				'ID'        => $user_id,
				'last_name' => sanitize_text_field( wp_unslash( $_POST['last_name'] ) ),
			)
		);
	}
	if ( isset( $_POST['phone'] ) ) {
		mankai_portal_set_user_phone( $user_id, sanitize_text_field( wp_unslash( $_POST['phone'] ) ) );
	}
	mankai_i18n_save_own_language_from_post(); // The client's own language, for their own user only.

	if ( isset( $_POST['shipping_line1'] ) || isset( $_POST['shipping_city'] ) ) {
		$shipping = array(
			'line1'   => sanitize_text_field( wp_unslash( $_POST['shipping_line1'] ?? '' ) ),
			'line2'   => sanitize_text_field( wp_unslash( $_POST['shipping_line2'] ?? '' ) ),
			'city'    => sanitize_text_field( wp_unslash( $_POST['shipping_city'] ?? '' ) ),
			'state'   => sanitize_text_field( wp_unslash( $_POST['shipping_state'] ?? '' ) ),
			'zip'     => sanitize_text_field( wp_unslash( $_POST['shipping_zip'] ?? '' ) ),
			'country' => sanitize_text_field( wp_unslash( $_POST['shipping_country'] ?? '' ) ),
		);
		update_user_meta( $user_id, '_mankai_portal_shipping_address', $shipping );
	}

	if ( ! empty( $_FILES['avatar'] ) && empty( $_FILES['avatar']['error'] ) ) {
		// Audit A7-26: media_handle_upload() performs no upload_files check, so
		// any logged-in subscriber could write to the media library here. The
		// avatar itself is an intentional client-facing feature and is kept -
		// a client must be able to set their own picture without being granted
		// upload_files - but it is constrained: a size cap, a rate limit, and
		// an owner recorded on the attachment. Extension filtering was already
		// sound, so the exposure was storage abuse rather than RCE.
		$allowed_avatar = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
		$finfo          = wp_check_filetype( sanitize_file_name( $_FILES['avatar']['name'] ?? '' ) ); // The name the file will be stored under.
		if ( empty( $finfo['type'] ) || ! in_array( $finfo['type'], $allowed_avatar, true ) ) {
			wp_send_json_error( __( 'Avatar must be an image file (JPEG, PNG, GIF, or WebP).', 'mankai-crm' ) );
		}

		$avatar_max = (int) apply_filters( 'mankai_portal_avatar_max_bytes', 2 * 1024 * 1024 );
		if ( absint( $_FILES['avatar']['size'] ?? 0 ) > $avatar_max ) {
			wp_send_json_error(
				sprintf(
					/* translators: %d: maximum size in megabytes */
					__( 'That image is too large. Please use one under %d MB.', 'mankai-crm' ),
					(int) round( $avatar_max / ( 1024 * 1024 ) )
				)
			);
		}

		if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
			$avatar_limited = mankai_pi_rate_limit(
				'avatar_upload',
				array( 'u' . $user_id, mankai_pi_client_ip() ),
				10,
				3600
			);
			if ( is_wp_error( $avatar_limited ) ) {
				wp_send_json_error( __( 'Too many avatar uploads. Please try again later.', 'mankai-crm' ) );
			}
		}

		mankai_portal_require_media_upload_api(); // media_handle_upload() and the two core files it uses (src/shared/media-upload-api.php).

		$attachment_id = media_handle_upload( 'avatar', 0, array( 'post_author' => $user_id ) );
		if ( ! is_wp_error( $attachment_id ) ) {
			update_user_meta( $user_id, '_mankai_portal_avatar', absint( $attachment_id ) );
		}
	}

	if ( isset( $_POST['remove_avatar'] ) && '1' === $_POST['remove_avatar'] ) {
		delete_user_meta( $user_id, '_mankai_portal_avatar' );
	}

	wp_send_json_success( __( 'Profile updated.', 'mankai-crm' ) );
}

add_action( 'wp_ajax_mankai_portal_paypal_create_order', 'mankai_portal_paypal_create_order' );
/**
 * Creates a PayPal order for a bill the current user is allowed to pay.
 *
 * @return void
 */
function mankai_portal_paypal_create_order() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}
	if ( ! isset( $_POST['_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ), 'mankai_portal_billing' ) ) {
		wp_send_json_error( __( 'Security check failed.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$project_id = isset( $_POST['project_id'] ) ? absint( wp_unslash( $_POST['project_id'] ) ) : 0;
	$amount     = isset( $_POST['amount'] ) ? mankai_portal_to_float( sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : 0;

	if ( ! $project_id ) {
		wp_send_json_error( __( 'This bill could not be found.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_portal_user_can_pay_toward_entity' ) || ! mankai_portal_user_can_pay_toward_entity( $user_id, $project_id ) || ! mankai_portal_invoice_is_client_visible( $project_id ) ) {
		wp_send_json_error( __( 'This bill could not be found.', 'mankai-crm' ) );
	}

	mankai_portal_paypal_create_order_check_amount( $project_id, $amount );

	if ( ! function_exists( 'mankai_pi_paypal_create_bound_order' ) ) {
		wp_send_json_error( __( 'Payment module unavailable.', 'mankai-crm' ) );
	}

	$currency = mankai_portal_paypal_create_order_currency( $project_id );

	$amount = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( $amount, 2 );

	list( $return_url, $cancel_url ) = mankai_portal_paypal_create_order_urls( $project_id );

	$label = sprintf(
		/* translators: %s: session or invoice title */
		__( 'Payment for %s', 'mankai-crm' ),
		get_the_title( $project_id )
	);

	$result = mankai_pi_paypal_create_bound_order(
		$amount,
		$currency,
		$label,
		array(
			'purpose'    => 'bill_pay',
			'project_id' => $project_id,
			'user_id'    => $user_id,
		),
		array(
			'return_url'   => $return_url,
			'cancel_url'   => $cancel_url,
			'reference_id' => 'project_' . $project_id,
			'brand_name'   => get_bloginfo( 'name' ),
		)
	);

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}

	$order_id = sanitize_text_field( (string) ( $result['order_id'] ?? '' ) );
	if ( '' === $order_id ) {
		wp_send_json_error( __( 'PayPal order creation failed.', 'mankai-crm' ) );
	}

	// Secondary locator for any legacy readers; capture authority is PI ctx only.
	set_transient( 'mankai_pp_order_' . $order_id, (string) $project_id, HOUR_IN_SECONDS );

	$approve_url = mankai_portal_paypal_create_order_approve_url( $result, $order_id );

	wp_send_json_success(
		array(
			'order_id'    => $order_id,
			'approve_url' => $approve_url,
		)
	);
}

add_action( 'wp_ajax_mankai_portal_paypal_capture_order', 'mankai_portal_paypal_capture_order' );
/**
 * Captures a PayPal order and records the bill payment for the current user.
 *
 * @return void
 */
function mankai_portal_paypal_capture_order() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}
	if ( ! isset( $_POST['_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ), 'mankai_portal_billing' ) ) {
		wp_send_json_error( __( 'Security check failed.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$project_id = isset( $_POST['project_id'] ) ? absint( wp_unslash( $_POST['project_id'] ) ) : 0;
	$order_id   = isset( $_POST['order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) : '';

	if ( ! $project_id || ! $order_id ) {
		wp_send_json_error( __( 'Missing data.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'mankai_portal_billpay_paypal_finalize_verified' ) ) {
		wp_send_json_error( __( 'Payment verification is unavailable. Please contact us.', 'mankai-crm' ) );
	}

	$result = mankai_portal_billpay_paypal_finalize_verified( $order_id, $project_id, $user_id );
	if ( ! empty( $result['error'] ) ) {
		wp_send_json_error( $result['error'] );
	}

	wp_send_json_success(
		array(
			'message' => isset( $result['message'] ) ? $result['message'] : __( 'Payment received.', 'mankai-crm' ),
			'txn_id'  => isset( $result['txn_id'] ) ? $result['txn_id'] : '',
		)
	);
}

// ====== UTILITY HELPERS ======

/**
 * Returns the first scalar string nested in a JetFormBuilder value.
 *
 * @param mixed $value Submitted value, which may be nested.
 * @param int   $depth Current recursion depth.
 * @return string      Scalar text, or an empty string when none is found.
 */
function mankai_portal_jfb_extract_scalar_value( $value, $depth = 0 ) {
	$depth = absint( $depth );
	if ( $depth > 5 || null === $value ) {
		return '';
	}
	if ( is_array( $value ) ) {
		foreach ( array( 'id', 'ID', 'value', 'url', 0 ) as $key ) {
			if ( isset( $value[ $key ] ) ) {
				$resolved = mankai_portal_jfb_extract_scalar_value( $value[ $key ], $depth + 1 );
				if ( '' !== $resolved ) {
					return $resolved;
				}
			}
		}
		foreach ( $value as $candidate ) {
			$resolved = mankai_portal_jfb_extract_scalar_value( $candidate, $depth + 1 );
			if ( '' !== $resolved ) {
				return $resolved;
			}
		}
		return '';
	}
	if ( is_object( $value ) ) {
		if ( method_exists( $value, '__toString' ) ) {
			$raw = trim( (string) $value );
			if ( '' !== $raw ) {
				return $raw;
			}
		}
		return mankai_portal_jfb_extract_scalar_value( (array) $value, $depth + 1 );
	}
	if ( is_bool( $value ) ) {
		return $value ? '1' : '0';
	}
	if ( is_scalar( $value ) ) {
		return trim( (string) $value );
	}
	return '';
}

/**
 * Returns the first non-empty scalar stored under the given request keys.
 *
 * @param array $request Request data.
 * @param array $keys    Keys to try, in order.
 * @param mixed $default Value returned when no key matches.
 * @return mixed         Found scalar text, or the default.
 */
function mankai_portal_jfb_pick_request_value( $request, $keys = array(), $default = '' ) {
	if ( ! is_array( $request ) || empty( $keys ) ) {
		return $default;
	}
	foreach ( array_values( array_unique( $keys ) ) as $key ) {
		if ( ! is_string( $key ) || '' === $key || ! array_key_exists( $key, $request ) ) {
			continue;
		}
		$value = mankai_portal_jfb_extract_scalar_value( $request[ $key ] );
		if ( '' !== $value ) {
			return $value;
		}
	}
	return $default;
}
