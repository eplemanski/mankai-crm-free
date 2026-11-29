<?php
/**
 * What the booking wizard renders from, split out of mankai_fb_render_form() (booking-form.php): the form's
 * settings for this mode, the gateway, the studio's form styles, the session type's add-ons, the signed-in
 * client, the checkout contract and payment step, the page data (contract macros, calendar, upload areas),
 * the script config, and the step list and summary a full-screen shell draws.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the wizard's markup and script config read, worked out in the order the renderer always did
 * (sending the no-cache headers and creating the submit nonce on the way).
 *
 * @param array               $form    Form row, after the mankai_fb_public_form_schema filter.
 * @param array<string,mixed> $context mode, context_label, session_type_key, session_type_data, form_post_id.
 * @return array<string,mixed>
 */
function mankai_fb_render_form_state( $form, array $context ) {
	$state             = mankai_fb_render_form_settings( $form, $context );
	$state['nonce']    = wp_create_nonce( 'mankai_bf_submit' );
	$state['ajax_url'] = admin_url( 'admin-ajax.php' );
	// A cached copy of this page would carry an expired token and old times.
	if ( function_exists( 'mankai_fb_booking_page_nocache' ) ) {
		mankai_fb_booking_page_nocache();
	}

	$state += mankai_fb_render_form_gateway();
	$state += mankai_fb_render_form_styles();
	$state += mankai_fb_render_form_checkout( $form, $context, $state['settings'], $state['is_ph'], $state['appointment_step_active'] );

	$state['bf_cal_payload']   = mankai_fb_render_form_calendar_payload( $context );
	$state['bf_upload_fields'] = mankai_fb_render_form_upload_fields( $state['steps'] );

	$state['bf_js_session_type'] = $state['is_ph'] ? ( $context['session_type_data'] ?? null ) : null;
	$state['bf_js_addon_items']  = $state['bf_addon_catalog'] ? mankai_portal_booking_offered_addon_items( $state['session_type_data'] ) : array();
	if ( is_array( $state['bf_js_session_type'] ) && ! $state['bf_js_addon_items'] ) {
		// A catalog the page cannot offer stays out of the page's data too.
		unset( $state['bf_js_session_type']['addon_items'] );
	}

	return $state;
}

/**
 * The form's settings for this mode: the defaults when the form has none, the appointment type merged
 * into an intake form's settings, and the payment currency normalised.
 *
 * @param array               $form    Form row.
 * @param array<string,mixed> $context Render context (mode).
 * @return array<string,mixed>
 */
function mankai_fb_render_form_settings( $form, array $context ) {
	$settings                = mankai_cal_booking_settings_with_sun_switch( $form['settings'] ?? mankai_fb_default_form_settings() );
	$mode                    = $context['mode'] ?? 'developer';
	$is_ph                   = 'photographer' === $mode;
	$appointment_step_active = function_exists( 'mankai_fb_should_include_appointment_step' )
		? mankai_fb_should_include_appointment_step( $settings, ! $is_ph )
		: ! empty( $settings['appointment_enabled'] );
	if ( ! $is_ph && function_exists( 'mankai_fb_merge_appointment_type_into_settings' ) ) {
		$settings = mankai_fb_merge_appointment_type_into_settings( $settings );
	}
	if ( function_exists( 'mankai_fb_normalize_settings_payment_currency' ) ) {
		$settings = mankai_fb_normalize_settings_payment_currency( $settings );
	}

	return array(
		'settings'                => $settings,
		'mode'                    => $mode,
		'is_ph'                   => $is_ph,
		'appointment_step_active' => $appointment_step_active,
	);
}

/**
 * The payment gateway settings the script config and the pay panel read.
 *
 * @return array<string,mixed>
 */
function mankai_fb_render_form_gateway() {
	$paypal_id   = get_option( 'mankai_portal_paypal_client_id', '' );
	$paypal_mode = get_option( 'mankai_portal_paypal_mode', 'sandbox' );
	$active_gw   = mankai_portal_get_active_gateway();

	return array(
		'paypal_id'   => $paypal_id,
		'paypal_mode' => $paypal_mode,
		'active_gw'   => $active_gw,
	);
}

/**
 * The studio's form styles (accent, corner radius, button style), with the wizard's defaults.
 *
 * @return array<string,mixed>
 */
function mankai_fb_render_form_styles() {
	$global_fs = array();
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$pf        = mankai_portal_get_portal_foundation_settings();
		$global_fs = $pf['form_styles'] ?? array();
	}
	$accent    = ! empty( $global_fs['accent_color'] ) ? $global_fs['accent_color'] : '#0a0a0a';
	$radius    = ! empty( $global_fs['border_radius'] ) ? (int) $global_fs['border_radius'] : 8;
	$btn_style = ! empty( $global_fs['button_style'] ) ? $global_fs['button_style'] : 'filled';

	return array(
		'accent'    => $accent,
		'radius'    => $radius,
		'btn_style' => $btn_style,
	);
}

/**
 * The questionnaire steps, the session type's add-on catalog, the signed-in client, the checkout contract
 * and whether checkout takes a payment.
 *
 * @param array               $form                    Form row (steps).
 * @param array<string,mixed> $context                 Render context.
 * @param array<string,mixed> $settings                Form settings for this mode.
 * @param bool                $is_ph                   Photographer mode.
 * @param bool                $appointment_step_active Whether the appointment step is on.
 * @return array<string,mixed>
 */
function mankai_fb_render_form_checkout( $form, array $context, array $settings, $is_ph, $appointment_step_active ) {
	$steps                     = $form['steps'] ?? array();
	$session_type_data         = $context['session_type_data'] ?? null;
	$bf_addon_catalog          = $is_ph && $session_type_data && array() !== mankai_portal_booking_offered_addon_items( $session_type_data );
	$bf_addon_payment_eligible = $is_ph && $session_type_data && mankai_portal_booking_offers_priced_addons( $session_type_data );

	$logged_in               = is_user_logged_in();
	$current_user            = $logged_in ? wp_get_current_user() : null;
	$bf_contract_pack        = mankai_fb_prepare_booking_contract_body(
		$settings,
		$session_type_data,
		(string) ( $context['context_label'] ?? '' ),
		$logged_in ? $current_user : null
	);
	$bf_contract_at_checkout = mankai_fb_booking_contract_at_checkout( $session_type_data, $settings, $bf_contract_pack );

	$total_system_steps = count( $steps );
	if ( $bf_contract_at_checkout ) {
		++$total_system_steps;
	}
	if ( ! empty( $appointment_step_active ) ) {
		++$total_system_steps;
	}
	if ( $bf_addon_catalog ) {
		++$total_system_steps;
	}
	$bpm_setting = $settings['booking_payment_mode'] ?? 'retainer';
	$bf_base_pf  = (float) ( $settings['session_base_price'] ?? 0 );
	$bf_pay_amt  = (float) ( $settings['payment_amount'] ?? 0 );
	if ( 'pay_in_full' === $bpm_setting ) {
		$bf_payment_step = ! empty( $settings['payment_enabled'] ) && ( $bf_base_pf > 0 || $bf_addon_payment_eligible );
	} else {
		$bf_payment_step = ! empty( $settings['payment_enabled'] ) && ( $bf_pay_amt > 0 || $bf_addon_payment_eligible );
	}
	if ( $bf_payment_step ) {
		++$total_system_steps;
	}

	return array(
		'steps'                     => $steps,
		'session_type_data'         => $session_type_data,
		'bf_addon_catalog'          => $bf_addon_catalog,
		'bf_addon_payment_eligible' => $bf_addon_payment_eligible,
		'logged_in'                 => $logged_in,
		'current_user'              => $current_user,
		'bf_contract_at_checkout'   => $bf_contract_at_checkout,
		'bpm_setting'               => $bpm_setting,
		'bf_base_pf'                => $bf_base_pf,
		'bf_payment_step'           => $bf_payment_step,
	);
}

/**
 * The booking calendar's data: booked dates and slots, blocked dates and intervals, weekly availability.
 *
 * @param array<string,mixed> $context Render context (session_type_key).
 * @return array<string,mixed>
 */
function mankai_fb_render_form_calendar_payload( array $context ) {
	$bf_cal_payload = mankai_bf_public_calendar_payload( $context['session_type_key'] ?? '' );

	return $bf_cal_payload;
}

/**
 * Upload areas for the form's file-upload questions, by field id.
 *
 * @param array $steps Questionnaire steps.
 * @return array<string,string>
 */
function mankai_fb_render_form_upload_fields( $steps ) {
	// Upload questions: upload areas rendered here (allowed types, size limits,
	// field names) and mounted by the booking script.
	$bf_upload_fields = array();
	if ( function_exists( 'mankai_fu_field_html' ) ) {
		foreach ( $steps as $bf_step ) {
			foreach ( (array) ( $bf_step['fields'] ?? array() ) as $bf_field ) {
				if ( is_array( $bf_field ) && 'file_upload' === ( $bf_field['type'] ?? '' ) && ! empty( $bf_field['id'] ) ) {
					$bf_fid                      = (string) $bf_field['id'];
					$bf_clean_fid                = mankai_fu_clean_field_id( $bf_fid );
					$bf_upload_fields[ $bf_fid ] = mankai_fu_field_html( $bf_field, 'cp_bf_f_' . $bf_clean_fid . '[]', 'cp-bf-fld-' . $bf_clean_fid );
				}
			}
		}
	}

	return $bf_upload_fields;
}

/**
 * The booking script's config, JSON-encoded: false when it cannot be encoded, and the footer then prints
 * mankai_fb_render_form_fallback_js_config() instead.
 *
 * @param array               $form    Form row (form_id).
 * @param array<string,mixed> $context Render context.
 * @param array<string,mixed> $state   mankai_fb_render_form_state().
 * @return string|false
 */
function mankai_fb_render_form_js_config( $form, array $context, array $state ) {
	$logged_in    = $state['logged_in'];
	$current_user = $state['current_user'];
	$is_ph        = $state['is_ph'];
	$settings     = $state['settings'];

	return wp_json_encode(
		array(
			'nonce'                      => $state['nonce'],
			'ajaxUrl'                    => $state['ajax_url'],
			'formId'                     => $form['form_id'],
			'mode'                       => $state['mode'],
			'sessionTypeKey'             => $context['session_type_key'] ?? '',
			'formPostId'                 => $context['form_post_id'] ?? 0,
			'steps'                      => $state['steps'],
			'settings'                   => $settings,
			'loggedIn'                   => $logged_in,
			'userEmail'                  => $current_user ? $current_user->user_email : '',
			'userName'                   => $current_user ? $current_user->display_name : '',
			'userPhone'                  => ( $logged_in && $current_user && function_exists( 'mankai_portal_doc_get_client_phone' ) )
				? mankai_portal_doc_get_client_phone( $current_user->ID )
				: '',
			'userAddress'                => ( $logged_in && $current_user && function_exists( 'mankai_portal_doc_get_client_address' ) )
				? mankai_portal_doc_get_client_address( $current_user->ID )
				: '',
			'paypalClientId'             => $state['paypal_id'],
			'paypalMode'                 => $state['paypal_mode'],
			'activeGateway'              => $state['active_gw'],
			'stripeReady'                => mankai_portal_stripe_is_configured(),
			'accent'                     => $state['accent'],
			'sessionType'                => $state['bf_js_session_type'],
			'addonItems'                 => $state['bf_js_addon_items'],
			'addonPaymentEligible'       => (bool) $state['bf_addon_payment_eligible'],
			'bookingPaymentMode'         => $state['bpm_setting'],
			'sessionBasePrice'           => $state['bf_base_pf'],
			'bookingSalesTaxRatePercent' => (float) mankai_portal_get_sales_tax_rate_percent(),
			'bookingSessionTaxesEnabled' => $is_ph && mankai_portal_session_type_taxes_enabled( $context['session_type_key'] ?? '' ),
			'bookedData'                 => $state['bf_cal_payload']['bookedData'],
			'blockedDates'               => $state['bf_cal_payload']['blockedDates'],
			'blockedIntervals'           => $state['bf_cal_payload']['blockedIntervals'],
			'calendarAvailability'       => $state['bf_cal_payload']['calendarAvailability'],
			'appointmentStepActive'      => (bool) $state['appointment_step_active'],
			'goldenHourHelper'           => $is_ph && ! empty( $settings['golden_hour_helper_enabled'] ),
			'goldenHourStrings'          => mankai_fb_render_form_golden_hour_strings(),
			'bookingUsdOnly'             => function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only(),
			'contractAtCheckout'         => (bool) $state['bf_contract_at_checkout'],
			// Studio clock: the calendar counts "today" and notice days in the
			// studio's time zone, exactly like the server check at submit.
			'uploadNonce'                => wp_create_nonce( 'mankai_form_upload' ),
			'uploadFields'               => (object) $state['bf_upload_fields'],
			'knownFieldTypes'            => function_exists( 'mankai_fb_get_field_types' ) ? array_merge( array_keys( mankai_fb_get_field_types() ), array( 'hidden' ) ) : array(),
			'siteToday'                  => wp_date( 'Y-m-d' ),
			'siteNowMinutes'             => (int) wp_date( 'G' ) * 60 + (int) wp_date( 'i' ),
			'horizonEnd'                 => (string) ( mankai_bf_booking_horizon_ymd()[1] ?? '' ),
			// Answers saved on this device for 7 days, per session type (or intake
			// form) and visitor. Not keyed on form_id: a session type without a saved
			// questionnaire gets a freshly generated form_id on every page load.
			'draft'                      => array(
				'key'     => 'mk_form_draft:v1:booking:' . substr( md5( home_url( '/' ) ), 0, 8 ) . ':'
					. ( '' !== (string) ( $context['session_type_key'] ?? '' ) ? sanitize_key( (string) $context['session_type_key'] ) : 'intake_' . absint( $context['form_post_id'] ?? 0 ) )
					. ':' . ( $logged_in ? 'u' . get_current_user_id() : 'guest' ),
				'ttlDays' => 7,
			),
			'i18n'                       => mankai_fb_render_form_i18n_strings(),
			// The language the page is written in (month and weekday names, the date above the times) and the
			// first day of its week: Settings > General in WordPress says 0 (Sunday) to 6.
			'lang'                       => mankai_i18n_language_tag( mankai_i18n_wanted_locale() ),
			'weekStart'                  => mankai_portal_week_start(),
			// The site's time format, so the times of a day read as the site writes them (24 hours or AM/PM).
			'timeFormat'                 => mankai_portal_script_time_format(),
			// How amounts are written in the page's language (src/shared/money-locale.php); empty when it writes them as English does.
			'money'                      => mankai_portal_money_rule_for_script(),
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);
}

/**
 * The golden hour helper's strings.
 *
 * @return array<string,string>
 */
function mankai_fb_render_form_golden_hour_strings() {
	return array(
		'sunTitle'   => __( 'Golden hour for this day', 'mankai-crm' ),
		'modalTitle' => __( 'Golden hour', 'mankai-crm' ),
	);
}

/**
 * The booking script's messages: connection and server errors, drafts, payments, uploads and field checks.
 *
 * @return array<string,string>
 */
function mankai_fb_render_form_i18n_strings() {
	return array(
		'network'           => __( 'We couldn’t reach the website. Check your internet connection and try again - your answers are saved on this device.', 'mankai-crm' ),
		'server'            => __( 'The website didn’t respond properly. Please try again in a moment - your answers are saved on this device.', 'mankai-crm' ),
		'submitUnsure'      => __( 'If you receive a confirmation email, your booking already went through.', 'mankai-crm' ),
		'stale'             => __( 'This page was open for a while. Please try again.', 'mankai-crm' ),
		'busy'              => __( 'Still finishing your booking…', 'mankai-crm' ),
		'fixFields'         => __( 'Please check the highlighted answers.', 'mankai-crm' ),
		'draftRestored'     => __( 'We restored the answers you started earlier on this device.', 'mankai-crm' ),
		'startOver'         => __( 'Start over', 'mankai-crm' ),
		'slotGone'          => __( 'The time you picked earlier is no longer available. Please choose another time.', 'mankai-crm' ),
		'fileNote'          => __( 'You can share files with the studio after you book.', 'mankai-crm' ),
		'paypalLoad'        => __( 'PayPal couldn’t load. Check your connection or turn off content blockers, then refresh the page - your answers are saved on this device.', 'mankai-crm' ),
		'tryAgain'          => __( 'Try again', 'mankai-crm' ),
		'contractLoading'   => __( 'Loading the agreement…', 'mankai-crm' ),
		'contractFailed'    => __( 'We couldn’t load the agreement. Please try again.', 'mankai-crm' ),
		'payCancelled'      => __( 'Payment was cancelled. Your booking has not been submitted yet.', 'mankai-crm' ),
		'payFailed'         => __( 'The payment didn’t go through. Please try again or use a different payment method.', 'mankai-crm' ),
		'uploadWait'        => __( 'Please wait for your files to finish uploading.', 'mankai-crm' ),
		'uploadRequired'    => __( 'Please add a file.', 'mankai-crm' ),
		'invalidEmail'      => __( 'Please enter a valid email address.', 'mankai-crm' ),
		'invalidUrl'        => __( 'Please enter a full web address, starting with https://', 'mankai-crm' ),
		'invalidNumber'     => __( 'Please enter a number.', 'mankai-crm' ),
		/* translators: %s: minimum number. */
		'numberMin'         => __( 'Please enter %s or more.', 'mankai-crm' ),
		/* translators: %s: maximum number. */
		'numberMax'         => __( 'Please enter %s or less.', 'mankai-crm' ),
		'stepInfo'          => __( 'Your Info', 'mankai-crm' ),
		'stepDate'          => __( 'Date & Time', 'mankai-crm' ),
		'stepsLabel'        => __( 'Booking steps', 'mankai-crm' ),
		'stepDetails'       => __( 'Details', 'mankai-crm' ),
		'stepAddons'        => __( 'Add-ons', 'mankai-crm' ),
		'stepSchedule'      => __( 'Schedule', 'mankai-crm' ),
		'stepContract'      => __( 'Contract', 'mankai-crm' ),
		'stepPayment'       => __( 'Payment', 'mankai-crm' ),
		'continue'          => __( 'Continue', 'mankai-crm' ),
		'back'              => __( 'Back', 'mankai-crm' ),
		/* translators: {amount} is the price to pay, kept as written. */
		'payWithCard'       => __( 'Pay {amount} with Card', 'mankai-crm' ),
		/* translators: {gateway} is the payment service's name (Stripe or PayPal), kept as written. */
		'notConfigured'     => __( '{gateway} is not configured. Please contact the site administrator.', 'mankai-crm' ),
		'required'          => __( 'This field is required.', 'mankai-crm' ),
		/* translators: {field} is the name of the question, kept as written. */
		'fieldRequired'     => __( '{field} is required.', 'mankai-crm' ),
		'thisField'         => __( 'This field', 'mankai-crm' ),
		'addonsLonger'      => __( 'Your add-ons changed the session length', 'mankai-crm' ),
		'groupGone'         => __( 'This session group is no longer available.', 'mankai-crm' ),
		'noDatesMonth'      => __( 'No dates are available this month.', 'mankai-crm' ),
		'noSlots'           => __( 'No time slots available for this date.', 'mankai-crm' ),
		'pickDate'          => __( 'Select a date to see available times', 'mankai-crm' ),
		'noTimes'           => __( 'No available times for this date', 'mankai-crm' ),
		'goldenHour'        => __( 'Golden hour', 'mankai-crm' ),
		/* translators: {percent} is the discount, kept as written. */
		'couponLabel'       => __( 'Coupon ({percent}% off)', 'mankai-crm' ),
		/* translators: {code} is the gift card code, kept as written. */
		'giftLabel'         => __( 'Gift card ({code})', 'mankai-crm' ),
		'giftWord'          => __( 'Gift card', 'mankai-crm' ),
		'couponEnter'       => __( 'Please enter a coupon code.', 'mankai-crm' ),
		'couponInvalid'     => __( 'Invalid coupon.', 'mankai-crm' ),
		'giftEnter'         => __( 'Please enter a gift card code.', 'mankai-crm' ),
		'giftInvalid'       => __( 'Invalid gift card.', 'mankai-crm' ),
		'checking'          => __( 'Checking...', 'mankai-crm' ),
		'apply'             => __( 'Apply', 'mankai-crm' ),
		'paymentLabel'      => __( 'Booking Payment', 'mankai-crm' ),
		'checkoutFailed'    => __( 'Could not create checkout. Please try again.', 'mankai-crm' ),
		'payStartFailed'    => __( 'Could not start the payment. Please try again.', 'mankai-crm' ),
		'redirectStripe'    => __( 'Redirecting to Stripe…', 'mankai-crm' ),
		'submitFree'        => __( 'Submit (No Payment Required)', 'mankai-crm' ),
		'bookingConfirmed'  => __( 'Booking confirmed', 'mankai-crm' ),
		'paymentWent'       => __( 'Your payment went through', 'mankai-crm' ),
		'paymentSuccess'    => __( 'Your payment was successful and your booking has been submitted.', 'mankai-crm' ),
		/* translators: {ref} is the payment reference, kept as written. */
		'reference'         => __( 'Reference: {ref}', 'mankai-crm' ),
		'bookingIncomplete' => __( 'The booking could not be completed.', 'mankai-crm' ),
		/* translators: {message} is the reason, kept as written. */
		'finalizeFailed'    => __( 'We could not finalize your booking yet: {message} Please contact the studio with the reference below. You will not be charged twice.', 'mankai-crm' ),
		'submitFailed'      => __( 'Submission failed. Please try again.', 'mankai-crm' ),
	);
}

/**
 * The minimal config the footer prints when the full one cannot be JSON-encoded.
 *
 * @param string $nonce     Submit nonce.
 * @param string $ajax_url  admin-ajax.php URL.
 * @param string $mode      photographer or developer.
 * @param bool   $logged_in Whether a client is signed in.
 * @param string $active_gw Active gateway.
 * @return string|false
 */
function mankai_fb_render_form_fallback_js_config( $nonce, $ajax_url, $mode, $logged_in, $active_gw ) {
	return wp_json_encode(
		array(
			'nonce'           => $nonce,
			'ajaxUrl'         => $ajax_url,
			'formId'          => '',
			'mode'            => $mode,
			'sessionTypeKey'  => '',
			'formPostId'      => 0,
			'steps'           => array(),
			'knownFieldTypes' => function_exists( 'mankai_fb_get_field_types' ) ? array_merge( array_keys( mankai_fb_get_field_types() ), array( 'hidden' ) ) : array(),
			'settings'        => mankai_fb_default_form_settings(),
			'loggedIn'        => $logged_in,
			'userEmail'       => '',
			'userName'        => '',
			'paypalClientId'  => '',
			'paypalMode'      => 'sandbox',
			'activeGateway'   => $active_gw,
			'stripeReady'     => false,
			'accent'          => '#0a0a0a',
			'bookingUsdOnly'  => function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only(),
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);
}

/**
 * The wizard's steps in the order the client script shows them, for a shell that draws its own stepper.
 *
 * @param array $bf_js_addon_items       Add-on items (empty without an add-ons step).
 * @param mixed $bf_js_session_type      Session type row in photographer mode, else null.
 * @param array $steps                   Questionnaire steps.
 * @param bool  $appointment_step_active Whether the appointment step is on.
 * @param bool  $bf_contract_at_checkout Whether checkout includes a contract.
 * @param bool  $bf_payment_step         Whether checkout takes a payment.
 * @return array<int,array<string,string>>
 */
function mankai_fb_render_form_steps_meta( $bf_js_addon_items, $bf_js_session_type, $steps, $appointment_step_active, $bf_contract_at_checkout, $bf_payment_step ) {
	// Mirrors the client script's stepOrder + bfStepLabel() so a shell can draw
	// its own stepper. The script reads the same words from the i18n list below.
	$bf_steps_meta = array(
		array(
			'id'    => 'ident',
			'label' => __( 'Your Info', 'mankai-crm' ),
		),
	);
	if ( ! empty( $bf_js_addon_items ) ) {
		$bf_steps_meta[] = array(
			'id'    => 'addons',
			'label' => __( 'Add-ons', 'mankai-crm' ),
		);
	}
	if ( $bf_js_session_type ) {
		$bf_steps_meta[] = array(
			'id'    => 'booking',
			'label' => __( 'Date & Time', 'mankai-crm' ),
		);
	}
	foreach ( array_values( $steps ) as $bf_si => $bf_qstep ) {
		$bf_qlabel       = is_array( $bf_qstep ) ? trim( (string) ( $bf_qstep['label'] ?? '' ) ) : '';
		$bf_steps_meta[] = array(
			'id'    => 'q_' . $bf_si,
			'label' => '' !== $bf_qlabel ? $bf_qlabel : __( 'Details', 'mankai-crm' ),
		);
	}
	if ( ! empty( $appointment_step_active ) ) {
		$bf_steps_meta[] = array(
			'id'    => 'appointment',
			'label' => __( 'Schedule', 'mankai-crm' ),
		);
	}
	if ( $bf_contract_at_checkout ) {
		$bf_steps_meta[] = array(
			'id'    => 'contract',
			'label' => __( 'Contract', 'mankai-crm' ),
		);
	}
	if ( ! empty( $bf_payment_step ) ) {
		$bf_steps_meta[] = array(
			'id'    => 'payment',
			'label' => __( 'Payment', 'mankai-crm' ),
		);
	}

	return $bf_steps_meta;
}

/**
 * The session summary a shell shows beside the wizard: the label, and for a session type its tagline,
 * description, price, length and image.
 *
 * @param array<string,mixed> $context           Render context (context_label).
 * @param mixed               $session_type_data Session type row, or null.
 * @return array<string,mixed>
 */
function mankai_fb_render_form_summary( array $context, $session_type_data ) {
	$bf_summary = array( 'context_label' => (string) ( $context['context_label'] ?? '' ) );
	if ( is_array( $session_type_data ) ) {
		$bf_summary['tagline']          = (string) ( $session_type_data['tagline'] ?? '' );
		$bf_summary['description']      = (string) ( $session_type_data['description'] ?? '' );
		$bf_summary['base_price']       = (float) ( $session_type_data['base_price'] ?? 0 );
		$bf_summary['default_duration'] = (int) ( $session_type_data['default_duration'] ?? 0 );
		$bf_summary['featured_image']   = absint( $session_type_data['featured_image'] ?? 0 );
	}

	return $bf_summary;
}
