<?php
/**
 * Saving one session type from its editor: one function the editor's form handler and the browser app's save both call.
 *
 * What a session type holds is what a studio sells (price, deposit, payment phases, package, add-ons, scheduling
 * rules), so there is exactly one place that turns posted fields into the stored row. It takes the fields as a person
 * posted them (unslashed), checks the person may, rebuilds the row, stores it, and then tells paid modules what was
 * saved. What the form does not post (the paid fields while the module is absent) is carried over from the stored row.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A refused or failed save, in the shape the save function answers.
 *
 * @param string $code    Short reason: forbidden, key_required, not_saved.
 * @param string $message The words to show.
 * @return array{ok:false,error:string,message:string}
 */
function mankai_portal_session_type_save_error( $code, $message ) {
	return array(
		'ok'      => false,
		'error'   => (string) $code,
		'message' => (string) $message,
	);
}

/**
 * Save one session type.
 *
 * `$posted` is the request as a form posts it, already unslashed (WordPress slashes `$_POST`; unslash before calling),
 * or what the browser app's `form` argument turns back into with PHP-style parsing:
 * - `cp_st`: the type's fields (label, key, base_price, deposit_at_booking, milestones, addon_items, ...);
 * - `cp_st_original_key`: the key the type had when the editor opened ('' for a new type);
 * - anything else a paid module posts beside the type (for example `cp_todo_checklist`); the function does not read
 *   it, it hands the whole set to the `mankai_portal_session_type_saved` action.
 * The function reads no superglobal and does not check a nonce: the caller (the form handler, the dispatcher) does.
 *
 * On success it fires `do_action( 'mankai_portal_session_type_saved', $key, $posted, $result )`, once, after the
 * row is stored. `$result` is what this returns.
 *
 * @param array<string,mixed> $posted  The posted fields, unslashed.
 * @param int                 $user_id The acting user.
 * @return array<string,mixed> On success: ok (true), key (the saved key), original_key, created (bool), changed
 *                             (names of the fields that differ from the stored row; every field for a new type),
 *                             user_id. On failure: ok (false), error (code), message (words).
 */
function mankai_portal_session_type_save( array $posted, $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
		return mankai_portal_session_type_save_error( 'forbidden', __( 'Not allowed.', 'mankai-crm' ) );
	}

	$existing_opt = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$existing_opt = is_array( $existing_opt ) ? $existing_opt : array();
	$types        = is_array( $existing_opt['session_types'] ?? null ) ? $existing_opt['session_types'] : array();
	$built        = mankai_portal_session_type_clean_row( $posted, $types );
	if ( empty( $built['ok'] ) ) {
		return $built;
	}
	$raw        = $built['raw'];
	$orig_key   = $built['original_key'];
	$new_key    = $built['key'];
	$stored_row = $built['stored'];
	$clean      = $built['row'];

	$types = mankai_portal_session_type_save_place_row( $types, $clean, $orig_key, $raw );
	if ( ! mankai_portal_session_type_save_persist( $existing_opt, $types, $new_key ) ) {
		return mankai_portal_session_type_save_error( 'not_saved', __( 'Session type could not be saved. Try a different name.', 'mankai-crm' ) );
	}

	$stored_now = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$result     = array(
		'ok'           => true,
		'key'          => $new_key,
		'original_key' => $orig_key,
		'created'      => array() === $stored_row,
		'changed'      => mankai_portal_session_type_save_changed_fields( $stored_row, mankai_portal_session_type_save_stored_row( (array) ( $stored_now['session_types'] ?? array() ), $new_key ) ),
		'user_id'      => $user_id,
	);
	/**
	 * A session type was saved.
	 *
	 * Paid modules store their own fields here instead of reading the request: the editor's form and the browser
	 * app both reach this.
	 *
	 * @param string              $new_key The saved key.
	 * @param array<string,mixed> $posted  The whole posted field set the save was given (unslashed).
	 * @param array<string,mixed> $result  What the save answers: key, original_key, created, changed, user_id.
	 */
	do_action( 'mankai_portal_session_type_saved', $new_key, $posted, $result );
	return $result;
}

/**
 * The row a session type is saved as, built from the posted fields and the stored types, without storing anything. The
 * save builds the row here (and a test builds it without saving), so the row is one function whatever asks for it.
 *
 * @param array<string,mixed>            $posted The posted fields, as mankai_portal_session_type_save() takes them.
 * @param array<int,array<string,mixed>> $types  The stored session types.
 * @return array<string,mixed> On success: ok (true), row (the row to store), key (the key it is saved under),
 *                             original_key, raw (the posted type fields), stored (the stored row, empty for a new
 *                             type). Without a key: ok (false), error (`key_required`), message.
 */
function mankai_portal_session_type_clean_row( array $posted, array $types ) {
	$raw       = is_array( $posted['cp_st'] ?? null ) ? $posted['cp_st'] : array();
	$orig_key  = is_scalar( $posted['cp_st_original_key'] ?? null ) ? sanitize_key( (string) $posted['cp_st_original_key'] ) : '';
	$label_raw = sanitize_text_field( (string) ( $raw['label'] ?? '' ) );
	$new_key   = mankai_portal_session_type_save_key( $raw, $label_raw, $types, $orig_key );
	if ( '' === $new_key ) {
		return mankai_portal_session_type_save_error( 'key_required', __( 'Session type key is required.', 'mankai-crm' ) );
	}

	$stored_row = mankai_portal_session_type_save_stored_row( $types, $orig_key );
	$clean      = mankai_portal_session_type_save_base_row( $raw, $new_key, $label_raw, $types, $orig_key );
	$clean      = mankai_portal_session_type_save_scheduling( $clean, $raw );

	// The type's own weekdays, hours and offered dates are the paid availability module's: it reads them from the
	// form here. Without it the editor posts none of them, so take them from the stored row instead - otherwise
	// saving any other field on this screen would quietly erase settings the studio gets back with the module.
	$clean = apply_filters( 'mankai_portal_session_type_clean_availability', $clean, $raw );
	$clean = mankai_portal_session_type_carry_availability( $clean, $stored_row );

	// The add-on catalog's editor is the add-ons module's: without it the stored catalog is carried the same way.
	if ( function_exists( 'mankai_portal_session_type_carry_addon_catalog' ) ) {
		$clean = mankai_portal_session_type_carry_addon_catalog( $clean, $stored_row );
	}

	$clean = mankai_portal_session_type_save_payment_fields( $clean, $raw, $stored_row );

	if ( array_key_exists( 'portfolio_mode', $raw ) && function_exists( 'mankai_session_type_apply_portfolio_link_mode' ) ) {
		$clean = mankai_session_type_apply_portfolio_link_mode( $clean, $raw['portfolio_mode'] );
	}

	return array(
		'ok'           => true,
		'row'          => $clean,
		'key'          => $new_key,
		'original_key' => $orig_key,
		'raw'          => $raw,
		'stored'       => $stored_row,
	);
}

/**
 * The key a type is saved under: the posted key, else one made from its name, made unique among the other types.
 *
 * @param array<string,mixed>            $raw       The posted type fields.
 * @param string                         $label_raw The sanitized name.
 * @param array<int,array<string,mixed>> $types     The stored types.
 * @param string                         $orig_key  The key the type had when the editor opened.
 * @return string
 */
function mankai_portal_session_type_save_key( array $raw, $label_raw, array $types, $orig_key ) {
	$new_key = sanitize_key( (string) ( $raw['key'] ?? '' ) );
	if ( '' === $new_key ) {
		$new_key = function_exists( 'mankai_portal_session_type_key_from_label' )
			? mankai_portal_session_type_key_from_label( $label_raw )
			: sanitize_key( $label_raw );
	}
	if ( function_exists( 'mankai_portal_session_type_unique_key' ) ) {
		$new_key = mankai_portal_session_type_unique_key( $new_key, $types, $orig_key );
	}
	return $new_key;
}

/**
 * The stored row with a key; empty for a new type (an empty key never matches a blank stored key).
 *
 * @param array<int,mixed> $types Stored types.
 * @param string           $key   Key to find.
 * @return array<string,mixed>
 */
function mankai_portal_session_type_save_stored_row( array $types, $key ) {
	if ( '' === $key ) {
		return array();
	}
	foreach ( $types as $row ) {
		if ( is_array( $row ) && sanitize_key( (string) ( $row['key'] ?? '' ) ) === $key ) {
			return $row;
		}
	}
	return array();
}

/**
 * The row built from the posted fields, field by field. Fields the form leaves out take their default here.
 *
 * @param array<string,mixed>            $raw       The posted type fields.
 * @param string                         $new_key   The key it is saved under.
 * @param string                         $label_raw The sanitized name.
 * @param array<int,array<string,mixed>> $types     The stored types.
 * @param string                         $orig_key  The key the type had when the editor opened.
 * @return array<string,mixed>
 */
function mankai_portal_session_type_save_base_row( array $raw, $new_key, $label_raw, array $types, $orig_key ) {
	$clean = array(
		'key'                         => $new_key,
		'label'                       => $label_raw,
		'color'                       => function_exists( 'mankai_portal_sanitize_session_type_color' ) ? mankai_portal_sanitize_session_type_color( $raw['color'] ?? '' ) : '',
		...( function_exists( 'mankai_portal_session_type_image_fields' ) ? mankai_portal_session_type_image_fields( $raw ) : array( 'featured_image' => absint( $raw['featured_image'] ?? 0 ) ) ),
		'tagline'                     => sanitize_text_field( (string) ( $raw['tagline'] ?? '' ) ),
		'category'                    => function_exists( 'mankai_session_type_sanitize_category_key' ) ? mankai_session_type_sanitize_category_key( $raw['category'] ?? '' ) : sanitize_key( (string) ( $raw['category'] ?? '' ) ),
		'portfolio_url'               => function_exists( 'mankai_session_type_sanitize_portfolio_url' ) ? mankai_session_type_sanitize_portfolio_url( $raw['portfolio_url'] ?? '' ) : '',
		'portfolio_post_id'           => function_exists( 'mankai_session_type_sanitize_portfolio_post_id' ) ? mankai_session_type_sanitize_portfolio_post_id( $raw['portfolio_post_id'] ?? 0 ) : 0,
		'description'                 => wp_kses_post( (string) ( $raw['description'] ?? '' ) ),
		'default_duration'            => max( 0, absint( $raw['default_duration'] ?? 60 ) ),
		'base_price'                  => mankai_portal_sanitize_decimal( $raw['base_price'] ?? '0' ),
		'deposit_at_booking'          => isset( $raw['deposit_at_booking'] ) ? trim( (string) $raw['deposit_at_booking'] ) : '',
		'retainer_required'           => mankai_portal_portal_foundation_sanitize_bool( $raw['retainer_required'] ?? 0 ),
		'retainer_amount'             => mankai_portal_sanitize_decimal( $raw['retainer_amount'] ?? '0' ),
		'deliverables_included'       => sanitize_textarea_field( (string) ( $raw['deliverables_included'] ?? '' ) ),
		'add_ons'                     => sanitize_textarea_field( (string) ( $raw['add_ons'] ?? '' ) ),
		'addon_items'                 => function_exists( 'mankai_portal_sanitize_session_type_addon_items' ) ? mankai_portal_sanitize_session_type_addon_items( $raw['addon_items'] ?? array() ) : array(),
		'turnaround_days'             => max( 0, absint( $raw['turnaround_days'] ?? 0 ) ),
		'location_type'               => sanitize_key( (string) ( $raw['location_type'] ?? 'any' ) ),
		'location_notes'              => sanitize_textarea_field( (string) ( $raw['location_notes'] ?? '' ) ),
		'what_to_expect'              => sanitize_textarea_field( (string) ( $raw['what_to_expect'] ?? '' ) ),
		'preparation_notes'           => sanitize_textarea_field( (string) ( $raw['preparation_notes'] ?? '' ) ),
		'contract_required'           => mankai_portal_portal_foundation_sanitize_bool( $raw['contract_required'] ?? 0 ),
		'questionnaire_required'      => mankai_portal_portal_foundation_sanitize_bool( $raw['questionnaire_required'] ?? 0 ),
		'included_images'             => max( 0, absint( $raw['included_images'] ?? ( $raw['preset_included_images'] ?? ( $raw['max_gallery_images'] ?? 0 ) ) ) ),
		'upsell'                      => function_exists( 'mankai_portal_sanitize_session_type_upsell' ) ? mankai_portal_sanitize_session_type_upsell( $raw['upsell'] ?? array() ) : array(),
		'gallery_access_days'         => max( 0, absint( $raw['gallery_access_days'] ?? 30 ) ),
		'print_ordering_enabled'      => mankai_portal_portal_foundation_sanitize_bool( $raw['print_ordering_enabled'] ?? 0 ),
		'booking_notice_days'         => max( 0, absint( $raw['booking_notice_days'] ?? 1 ) ),
		'cancellation_policy'         => sanitize_textarea_field( (string) ( $raw['cancellation_policy'] ?? '' ) ),
		'active'                      => mankai_portal_portal_foundation_sanitize_bool( $raw['active'] ?? 1 ),
		// A new type is never archived; an edit re-applies the stored flags when the row is placed.
		'archived'                    => 0,
		'archived_at'                 => 0,
		'preset_workflow_id'          => sanitize_key( (string) ( $raw['preset_workflow_id'] ?? '' ) ),
		'preset_contract_template_id' => sanitize_key( (string) ( $raw['preset_contract_template_id'] ?? '' ) ),
		'preset_form_id'              => sanitize_key( (string) ( $raw['preset_form_id'] ?? '' ) ),
		'preset_gallery_enabled'      => mankai_portal_portal_foundation_sanitize_bool( $raw['preset_gallery_enabled'] ?? 0 ),
		'preset_included_images'      => max( 0, absint( $raw['preset_included_images'] ?? 0 ) ),
		'taxes_enabled'               => mankai_portal_portal_foundation_sanitize_bool( $raw['taxes_enabled'] ?? 1 ),
		'default_payment_plan_preset' => sanitize_key( (string) ( $raw['default_payment_plan_preset'] ?? '' ) ),
	) + ( function_exists( 'mankai_portal_session_type_self_service_from_raw' ) ? mankai_portal_session_type_self_service_from_raw( $raw, $types, $orig_key ) : array() );

	if ( function_exists( 'mankai_fb_session_type_force_checkout_contract_required' ) ) {
		$clean = mankai_fb_session_type_force_checkout_contract_required( $clean );
	} elseif ( '' !== $clean['preset_contract_template_id'] ) {
		$clean['contract_required'] = 1;
	}
	return $clean;
}

/**
 * Slot length, buffers, daily limit and offering window.
 *
 * @param array<string,mixed> $clean The row so far.
 * @param array<string,mixed> $raw   The posted type fields.
 * @return array<string,mixed>
 */
function mankai_portal_session_type_save_scheduling( array $clean, array $raw ) {
	$clean['slot_duration']        = max( 0, absint( $raw['slot_duration'] ?? 0 ) );
	$clean['buffer_before']        = max( 0, absint( $raw['buffer_before'] ?? 0 ) );
	$clean['buffer_after']         = max( 0, absint( $raw['buffer_after'] ?? 0 ) );
	$clean['max_bookings_per_day'] = max( 0, absint( $raw['max_bookings_per_day'] ?? 2 ) );

	$ow_raw                   = sanitize_key( (string) ( $raw['offering_window'] ?? 'year_round' ) );
	$clean['offering_window'] = in_array( $ow_raw, array( 'year_round', 'seasonal', 'limited_time' ), true ) ? $ow_raw : 'year_round';
	return $clean;
}

/**
 * Deposit, payment mode, billing mode and payment phases. A deposit left blank keeps what the stored row had.
 *
 * @param array<string,mixed> $clean      The row so far.
 * @param array<string,mixed> $raw        The posted type fields.
 * @param array<string,mixed> $stored_row The stored row (empty for a new type).
 * @return array<string,mixed>
 */
function mankai_portal_session_type_save_payment_fields( array $clean, array $raw, array $stored_row ) {
	if ( '' === $clean['deposit_at_booking'] && array() !== $stored_row ) {
		if ( isset( $stored_row['deposit_at_booking'] ) && '' !== trim( (string) $stored_row['deposit_at_booking'] ) ) {
			$clean['deposit_at_booking'] = trim( (string) $stored_row['deposit_at_booking'] );
		} else {
			$clean['booking_payment_mode'] = sanitize_key( (string) ( $stored_row['booking_payment_mode'] ?? 'retainer' ) );
			if ( 'pay_in_full' !== $clean['booking_payment_mode'] ) {
				$clean['booking_payment_mode'] = 'retainer';
			}
		}
	}

	if ( function_exists( 'mankai_portal_session_type_normalize_deposit_fields' ) ) {
		$clean = mankai_portal_session_type_normalize_deposit_fields( $clean );
	} else {
		$bpm_raw                       = sanitize_key( (string) ( $raw['booking_payment_mode'] ?? 'retainer' ) );
		$clean['booking_payment_mode'] = 'pay_in_full' === $bpm_raw ? 'pay_in_full' : 'retainer';
	}

	$clean['billing_mode'] = sanitize_key( (string) ( $raw['billing_mode'] ?? 'pay_in_full' ) );
	$clean['milestones']   = $raw['milestones'] ?? array();
	if ( function_exists( 'mankai_portal_session_type_normalize_billing_fields' ) ) {
		return mankai_portal_session_type_normalize_billing_fields( $clean );
	}
	$clean['billing_mode'] = ( 'milestones' === $clean['billing_mode'] ) ? 'milestones' : 'pay_in_full';
	$clean['milestones']   = is_array( $clean['milestones'] ) ? $clean['milestones'] : array();
	return $clean;
}

/**
 * Put the row in the list: over the stored row with the original key, else at the end. An edit keeps what the form
 * never posts (the archive flags, the attached questionnaire, a payment plan preset that was not posted).
 *
 * @param array<int,array<string,mixed>> $types    Stored types.
 * @param array<string,mixed>            $clean    The row to store.
 * @param string                         $orig_key Key the type had when the editor opened ('' for a new type).
 * @param array<string,mixed>            $raw      The posted type fields.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_session_type_save_place_row( array $types, array $clean, $orig_key, array $raw ) {
	if ( '' !== $orig_key ) {
		foreach ( $types as $i => $t ) {
			if ( sanitize_key( (string) ( $t['key'] ?? '' ) ) !== $orig_key ) {
				continue;
			}
			$types[ $i ] = mankai_portal_session_type_save_edited_row( $clean, $t, $raw );
			return $types;
		}
	}
	if ( function_exists( 'mankai_portal_session_types_upsert' ) ) {
		return mankai_portal_session_types_upsert( $types, $clean, '' );
	}
	$types[] = $clean;
	return $types;
}

/**
 * The row an edit stores: the new row, with what the editor form does not own taken from the stored one.
 *
 * @param array<string,mixed> $clean The new row.
 * @param array<string,mixed> $t     The stored row it replaces.
 * @param array<string,mixed> $raw   The posted type fields.
 * @return array<string,mixed>
 */
function mankai_portal_session_type_save_edited_row( array $clean, array $t, array $raw ) {
	$preserved_form   = $t['questionnaire_form'] ?? null;
	$preserved_preset = $t['default_payment_plan_preset'] ?? null;
	$row              = $clean;
	// Archive state is owned by the archive/restore handlers, never by the editor form (which does not post it):
	// an edit must not quietly un-archive a row.
	$row['archived']    = mankai_portal_portal_foundation_sanitize_bool( $t['archived'] ?? 0 );
	$row['archived_at'] = max( 0, absint( $t['archived_at'] ?? 0 ) );
	if ( is_array( $preserved_form ) && ! empty( $preserved_form ) ) {
		if ( '' === (string) ( $clean['preset_contract_template_id'] ?? '' )
			&& isset( $preserved_form['settings'] ) && is_array( $preserved_form['settings'] ) ) {
			$preserved_form['settings']['contract_doc_key'] = '';
		}
		$row['questionnaire_form'] = $preserved_form;
	}
	if ( ! isset( $raw['default_payment_plan_preset'] ) && null !== $preserved_preset ) {
		$row['default_payment_plan_preset'] = $preserved_preset;
	}
	return $row;
}

/**
 * Write the types to the settings option and confirm the type is in what was stored.
 *
 * @param array<string,mixed>            $existing_opt The settings option as read.
 * @param array<int,array<string,mixed>> $types        The types to store.
 * @param string                         $new_key      The key that must be there afterwards.
 * @return bool Whether the type is stored.
 */
function mankai_portal_session_type_save_persist( array $existing_opt, array $types, $new_key ) {
	$existing_opt['session_types'] = $types;
	unset( $existing_opt['_session_types_user_cleared'] );
	$to_save = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
		? mankai_portal_sanitize_portal_foundation_settings( $existing_opt )
		: $existing_opt;
	if ( array() === mankai_portal_session_type_save_stored_row( (array) ( $to_save['session_types'] ?? array() ), $new_key ) ) {
		return false;
	}
	$wrote = update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $to_save, false );
	mankai_portal_invalidate_foundation_option_cache();
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}
	if ( false === $wrote ) {
		$stored = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
		return array() !== mankai_portal_session_type_save_stored_row( (array) ( $stored['session_types'] ?? array() ), $new_key );
	}
	return true;
}

/**
 * The names of the fields that differ between the stored row and the saved one.
 *
 * @param array<string,mixed> $before The stored row (empty for a new type).
 * @param array<string,mixed> $after  The saved row.
 * @return list<string>
 */
function mankai_portal_session_type_save_changed_fields( array $before, array $after ) {
	$changed = array();
	foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $field ) {
		if ( ! array_key_exists( $field, $before ) || ! array_key_exists( $field, $after ) || $before[ $field ] !== $after[ $field ] ) {
			$changed[] = (string) $field;
		}
	}
	sort( $changed );
	return $changed;
}
