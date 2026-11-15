<?php
/**
 * Portal foundation settings: the session type rows of the sanitizer.
 *
 * Sweep 5 split the session type loop of mankai_portal_sanitize_portal_foundation_settings() (core/settings.php)
 * into one function per part of a row, called in the order the loop ran them. Every rule is unchanged.
 * The other groups of settings are in core/settings-sanitize-sections.php.
 *
 * Loaded from settings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitizes the list of session types. Rows that are not arrays, or that have no usable key, are dropped.
 *
 * @param mixed                                         $session_types   The raw `session_types` value.
 * @param array{current:string,old:string,changed:bool} $currency_change The new and stored site currency
 *                                                                       (mankai_portal_foundation_currency_change()).
 * @return array<int,array<string,mixed>> The clean session types.
 */
function mankai_portal_sanitize_foundation_session_types( $session_types, $currency_change ) {
	$raw_types   = is_array( $session_types ) ? $session_types : array();
	$clean_types = array();
	foreach ( $raw_types as $st ) {
		$clean_st = mankai_portal_sanitize_foundation_session_type_row( $st, $currency_change );
		if ( null !== $clean_st ) {
			$clean_types[] = $clean_st;
		}
	}
	return $clean_types;
}

/**
 * Sanitizes one session type row.
 *
 * @param mixed                                         $st              The raw row.
 * @param array{current:string,old:string,changed:bool} $currency_change The new and stored site currency.
 * @return array<string,mixed>|null The clean row, or null when the row is not an array or has no usable key.
 */
function mankai_portal_sanitize_foundation_session_type_row( $st, $currency_change ) {
	if ( ! is_array( $st ) ) {
		return null;
	}
	$stkey = sanitize_key( (string) ( $st['key'] ?? '' ) );
	if ( '' === $stkey ) {
		return null;
	}
	$clean_st = mankai_portal_sanitize_foundation_session_type_fields( $st, $stkey );
	$clean_st = mankai_portal_sanitize_foundation_session_type_schedule( $st, $clean_st );
	$clean_st = mankai_portal_sanitize_foundation_session_type_questionnaire( $st, $clean_st, $currency_change );
	$clean_st = mankai_portal_sanitize_foundation_session_type_billing( $st, $clean_st );
	return $clean_st + ( function_exists( 'mankai_portal_session_type_self_service_from_raw' ) ? mankai_portal_session_type_self_service_from_raw( $st ) : array_intersect_key( $st, array( 'self_service' => 1 ) ) );
}

/**
 * Sanitizes the plain fields of a session type row: name, price, deliverables, policies and the on/off flags.
 *
 * @param array<string,mixed> $st    The raw row.
 * @param string              $stkey The row's clean key.
 * @return array<string,mixed> The clean fields.
 */
function mankai_portal_sanitize_foundation_session_type_fields( $st, $stkey ) {
	// Merged "included images": canonical `included_images`, tolerant of the
	// legacy split (preset_included_images / max_gallery_images). Mirror the
	// value back onto the legacy keys so older readers keep working.
	$included_images = 0;
	foreach ( array( 'included_images', 'preset_included_images', 'max_gallery_images' ) as $img_key ) {
		if ( isset( $st[ $img_key ] ) && absint( $st[ $img_key ] ) > 0 ) {
			$included_images = absint( $st[ $img_key ] );
			break;
		}
	}

	return array(
		'key'                         => $stkey,
		'label'                       => sanitize_text_field( (string) ( $st['label'] ?? '' ) ),
		'color'                       => function_exists( 'mankai_portal_sanitize_session_type_color' ) ? mankai_portal_sanitize_session_type_color( $st['color'] ?? '' ) : '',
		...( function_exists( 'mankai_portal_session_type_image_fields' ) ? mankai_portal_session_type_image_fields( $st ) : array( 'featured_image' => absint( $st['featured_image'] ?? 0 ) ) ),
		'default_duration'            => max( 0, absint( $st['default_duration'] ?? 60 ) ),
		'base_price'                  => mankai_portal_sanitize_decimal( $st['base_price'] ?? '0' ),
		'retainer_required'           => mankai_portal_portal_foundation_sanitize_bool( $st['retainer_required'] ?? 0 ),
		'retainer_amount'             => mankai_portal_sanitize_decimal( $st['retainer_amount'] ?? '0' ),
		'deliverables_included'       => sanitize_textarea_field( (string) ( $st['deliverables_included'] ?? '' ) ),
		'contract_required'           => mankai_portal_portal_foundation_sanitize_bool( $st['contract_required'] ?? 0 ),
		'questionnaire_required'      => mankai_portal_portal_foundation_sanitize_bool( $st['questionnaire_required'] ?? 0 ),
		'included_images'             => $included_images,
		'max_gallery_images'          => $included_images,
		'preset_included_images'      => $included_images,
		'tagline'                     => sanitize_text_field( (string) ( $st['tagline'] ?? '' ) ),
		// Services-page grouping + the studio's own portfolio page. Both
		// live in features/session-types/categories.php, which loads after
		// this file, so both stay function_exists-guarded.
		'category'                    => function_exists( 'mankai_session_type_sanitize_category_key' ) ? mankai_session_type_sanitize_category_key( $st['category'] ?? '' ) : sanitize_key( (string) ( $st['category'] ?? '' ) ),
		'portfolio_url'               => function_exists( 'mankai_session_type_sanitize_portfolio_url' ) ? mankai_session_type_sanitize_portfolio_url( $st['portfolio_url'] ?? '' ) : '',
		// D15: the studio may point "See portfolio" at a real portfolio item
		// instead of (or in addition to) the URL above.
		'portfolio_post_id'           => function_exists( 'mankai_session_type_sanitize_portfolio_post_id' ) ? mankai_session_type_sanitize_portfolio_post_id( $st['portfolio_post_id'] ?? 0 ) : 0,
		'description'                 => wp_kses_post( (string) ( $st['description'] ?? '' ) ),
		'add_ons'                     => sanitize_textarea_field( (string) ( $st['add_ons'] ?? '' ) ),
		'addon_items'                 => function_exists( 'mankai_portal_sanitize_session_type_addon_items' ) ? mankai_portal_sanitize_session_type_addon_items( $st['addon_items'] ?? array() ) : array(),
		'upsell'                      => function_exists( 'mankai_portal_sanitize_session_type_upsell' ) ? mankai_portal_sanitize_session_type_upsell( $st['upsell'] ?? array() ) : array(),
		'turnaround_days'             => max( 0, absint( $st['turnaround_days'] ?? 0 ) ),
		'location_type'               => sanitize_key( (string) ( $st['location_type'] ?? 'any' ) ),
		'location_notes'              => sanitize_textarea_field( (string) ( $st['location_notes'] ?? '' ) ),
		'what_to_expect'              => sanitize_textarea_field( (string) ( $st['what_to_expect'] ?? '' ) ),
		'preparation_notes'           => sanitize_textarea_field( (string) ( $st['preparation_notes'] ?? '' ) ),
		'gallery_access_days'         => max( 0, absint( $st['gallery_access_days'] ?? 30 ) ),
		'print_ordering_enabled'      => mankai_portal_portal_foundation_sanitize_bool( $st['print_ordering_enabled'] ?? 0 ),
		'booking_notice_days'         => max( 0, absint( $st['booking_notice_days'] ?? 1 ) ),
		'cancellation_policy'         => sanitize_textarea_field( (string) ( $st['cancellation_policy'] ?? '' ) ),
		'active'                      => mankai_portal_portal_foundation_sanitize_bool( $st['active'] ?? 1 ),
		// Archive: "Delete" on a session type archives the row instead of
		// removing it, so sessions and bookings that already reference the
		// key keep resolving it for display. Pickers exclude archived rows
		// (mankai_session_type_is_archived() / mankai_session_types_exclude_archived()).
		'archived'                    => mankai_portal_portal_foundation_sanitize_bool( $st['archived'] ?? 0 ),
		'archived_at'                 => max( 0, absint( $st['archived_at'] ?? 0 ) ),
		'default_payment_plan_preset' => sanitize_key( (string) ( $st['default_payment_plan_preset'] ?? '' ) ),
		'taxes_enabled'               => mankai_portal_portal_foundation_sanitize_bool( $st['taxes_enabled'] ?? 1 ),
		'preset_gallery_enabled'      => mankai_portal_portal_foundation_sanitize_bool( $st['preset_gallery_enabled'] ?? 0 ),
		'preset_workflow_id'          => sanitize_text_field( (string) ( $st['preset_workflow_id'] ?? '' ) ),
		'preset_contract_template_id' => sanitize_text_field( (string) ( $st['preset_contract_template_id'] ?? '' ) ),
		'preset_form_id'              => sanitize_text_field( (string) ( $st['preset_form_id'] ?? '' ) ),
	);
}

/**
 * Adds the schedule of a session type row: slot length, buffers, the daily limit and the offer window label.
 * The type's own days, hours and offered dates belong to the paid availability module, which sanitizes them
 * through the filter; without it they are carried over from the raw row.
 *
 * @param array<string,mixed> $st       The raw row.
 * @param array<string,mixed> $clean_st The clean row so far.
 * @return array<string,mixed> The clean row with its schedule fields.
 */
function mankai_portal_sanitize_foundation_session_type_schedule( $st, $clean_st ) {
	$clean_st['slot_duration']        = max( 0, absint( $st['slot_duration'] ?? 0 ) );
	$clean_st['buffer_before']        = max( 0, absint( $st['buffer_before'] ?? 0 ) );
	$clean_st['buffer_after']         = max( 0, absint( $st['buffer_after'] ?? 0 ) );
	$clean_st['max_bookings_per_day'] = max( 0, absint( $st['max_bookings_per_day'] ?? 2 ) );
	$ow_raw                           = sanitize_key( (string) ( $st['offering_window'] ?? 'year_round' ) );
	$clean_st['offering_window']      = in_array( $ow_raw, array( 'year_round', 'seasonal', 'limited_time' ), true ) ? $ow_raw : 'year_round';

	/**
	 * Filters a clean session type row to add the type's own availability, sanitized from the raw row.
	 *
	 * @param array<string,mixed> $clean_st The clean row so far.
	 * @param array<string,mixed> $st       The raw row.
	 */
	$clean_st = apply_filters( 'mankai_portal_sanitize_session_type_availability', $clean_st, $st );

	return mankai_portal_session_type_carry_availability( $clean_st, $st, true );
}

/**
 * Adds the booking questionnaire form of a session type row. A form that still mirrors the old site currency
 * follows the new one.
 *
 * @param array<string,mixed>                           $st              The raw row.
 * @param array<string,mixed>                           $clean_st        The clean row so far.
 * @param array{current:string,old:string,changed:bool} $currency_change The new and stored site currency.
 * @return array<string,mixed> The clean row, with `questionnaire_form` when the raw row has one.
 */
function mankai_portal_sanitize_foundation_session_type_questionnaire( $st, $clean_st, $currency_change ) {
	if ( isset( $st['questionnaire_form'] ) && is_array( $st['questionnaire_form'] ) ) {
		$qf = $st['questionnaire_form'];
		if ( $currency_change['changed']
		&& is_array( $qf['settings'] ?? null )
		&& strtoupper( sanitize_text_field( (string) ( $qf['settings']['payment_currency'] ?? '' ) ) ) === $currency_change['old'] ) {
			$qf['settings']['payment_currency'] = $currency_change['current'];
		}
		$clean_st['questionnaire_form'] = $qf;
	}
	return $clean_st;
}

/**
 * Adds the payment fields of a session type row: the deposit or payment mode, the appointment type it
 * migrated from, and the billing mode with its milestones.
 *
 * @param array<string,mixed> $st       The raw row.
 * @param array<string,mixed> $clean_st The clean row so far.
 * @return array<string,mixed> The clean row with its payment and billing fields.
 */
function mankai_portal_sanitize_foundation_session_type_billing( $st, $clean_st ) {
	$dep_raw = isset( $st['deposit_at_booking'] ) ? trim( (string) $st['deposit_at_booking'] ) : '';
	if ( function_exists( 'mankai_portal_session_type_normalize_deposit_fields' ) ) {
		if ( '' !== $dep_raw ) {
			$clean_st['deposit_at_booking'] = $dep_raw;
		} else {
			$bpm_s                            = sanitize_key( (string) ( $st['booking_payment_mode'] ?? 'retainer' ) );
			$clean_st['booking_payment_mode'] = 'pay_in_full' === $bpm_s ? 'pay_in_full' : 'retainer';
		}
		$clean_st = mankai_portal_session_type_normalize_deposit_fields( $clean_st );
	} else {
		$bpm_s                            = sanitize_key( (string) ( $st['booking_payment_mode'] ?? 'retainer' ) );
		$clean_st['booking_payment_mode'] = 'pay_in_full' === $bpm_s ? 'pay_in_full' : 'retainer';
	}
	$mig_from = sanitize_key( (string) ( $st['migrated_from_appointment_type_id'] ?? '' ) );
	if ( '' !== $mig_from ) {
		$clean_st['migrated_from_appointment_type_id'] = $mig_from;
	}
	$clean_st['billing_mode'] = sanitize_key( (string) ( $st['billing_mode'] ?? 'pay_in_full' ) );
	$clean_st['milestones']   = $st['milestones'] ?? array();
	if ( function_exists( 'mankai_portal_session_type_normalize_billing_fields' ) ) {
		$clean_st = mankai_portal_session_type_normalize_billing_fields( $clean_st );
	} else {
		$clean_st['billing_mode'] = ( 'milestones' === $clean_st['billing_mode'] ) ? 'milestones' : 'pay_in_full';
		$clean_st['milestones']   = is_array( $clean_st['milestones'] ) ? $clean_st['milestones'] : array();
	}
	return $clean_st;
}
