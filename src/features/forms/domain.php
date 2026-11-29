<?php
/**
 * Mankai CRM - Form Builder Data Layer
 *
 * Defines field types, conditional logic model, and form CRUD functions.
 * Forms are stored as serialised arrays in wp_options (per session type)
 * or as post meta on a new "intake-forms" CPT (developer mode).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─────────────────────────────────────────────────────────────
// FIELD TYPE REGISTRY
// ─────────────────────────────────────────────────────────────

/**
 * Returns the form field type registry, including types added through the mankai_fb_field_types filter.
 *
 * @return array Field type definitions keyed by type slug.
 */
function mankai_fb_get_field_types() {
	$types = array(
		// Standard inputs
		'text'        => array(
			'label' => __( 'Short Text', 'mankai-crm' ),
			'icon'  => 'text',
			'group' => 'text',
		),
		'textarea'    => array(
			'label' => __( 'Long Text', 'mankai-crm' ),
			'icon'  => 'textarea',
			'group' => 'text',
		),
		'email'       => array(
			'label' => __( 'Email', 'mankai-crm' ),
			'icon'  => 'email',
			'group' => 'text',
		),
		'phone'       => array(
			'label' => __( 'Phone', 'mankai-crm' ),
			'icon'  => 'phone',
			'group' => 'text',
		),
		'number'      => array(
			'label' => __( 'Number', 'mankai-crm' ),
			'icon'  => 'number',
			'group' => 'number',
		),
		'url'         => array(
			'label' => __( 'Website URL', 'mankai-crm' ),
			'icon'  => 'link',
			'group' => 'text',
		),

		// Choices
		'select'      => array(
			'label' => __( 'Dropdown', 'mankai-crm' ),
			'icon'  => 'select',
			'group' => 'choice',
		),
		'radio'       => array(
			'label' => __( 'Radio Buttons', 'mankai-crm' ),
			'icon'  => 'radio',
			'group' => 'choice',
		),
		'checkbox'    => array(
			'label' => __( 'Checkboxes', 'mankai-crm' ),
			'icon'  => 'check',
			'group' => 'choice',
		),

		// Date/time
		'date'        => array(
			'label' => __( 'Date', 'mankai-crm' ),
			'icon'  => 'date',
			'group' => 'datetime',
		),
		'time'        => array(
			'label' => __( 'Time', 'mankai-crm' ),
			'icon'  => 'time',
			'group' => 'datetime',
		),
		'datetime'    => array(
			'label' => __( 'Date and Time', 'mankai-crm' ),
			'icon'  => 'datetime',
			'group' => 'datetime',
		),

		// Rich
		'file_upload' => array(
			'label' => __( 'File Upload', 'mankai-crm' ),
			'icon'  => 'upload',
			'group' => 'uploads',
		),
		'heading'     => array(
			'label' => __( 'Section Heading', 'mankai-crm' ),
			'icon'  => 'heading',
			'group' => 'layout',
		),
		'paragraph'   => array(
			'label' => __( 'Info Text', 'mankai-crm' ),
			'icon'  => 'info',
			'group' => 'layout',
		),
		'divider'     => array(
			'label' => __( 'Divider', 'mankai-crm' ),
			'icon'  => 'divider',
			'group' => 'layout',
		),

		// Special (system-managed, not draggable by user)
		'appointment' => array(
			'label' => __( 'Appointment Picker', 'mankai-crm' ),
			'icon'  => 'calendar',
			'group' => 'special',
		),
		'contract'    => array(
			'label' => __( 'Contract Signing', 'mankai-crm' ),
			'icon'  => 'contract',
			'group' => 'special',
		),
		'payment'     => array(
			'label' => __( 'Payment Step', 'mankai-crm' ),
			'icon'  => 'payment',
			'group' => 'special',
		),
	);
	return apply_filters( 'mankai_fb_field_types', $types );
}

/**
 * Whether a field type key is in the registered registry (built-in or plugin), or is a hidden field: a form saved
 * with one keeps it, shows it to clients and takes its submissions; the builder palette offers it through mankai_fb_field_types.
 *
 * @param string $type Field type key.
 * @return bool
 */
function mankai_fb_is_registered_field_type( $type ) {
	$type = (string) $type;
	if ( '' === $type ) {
		return false;
	}
	$types = mankai_fb_get_field_types();
	return isset( $types[ $type ] ) || 'hidden' === $type;
}

/**
 * Returns translated labels for the field type groups the builder palette offers.
 *
 * @return array Group slug to translated label.
 */
function mankai_fb_get_field_groups() {
	$groups = array(
		'text'     => __( 'Text', 'mankai-crm' ),
		'number'   => __( 'Numbers', 'mankai-crm' ),
		'choice'   => __( 'Multiple Choice', 'mankai-crm' ),
		'datetime' => __( 'Date & Time', 'mankai-crm' ),
		'uploads'  => __( 'Uploads', 'mankai-crm' ),
		'layout'   => __( 'Layout', 'mankai-crm' ),
		'special'  => __( 'Form Steps', 'mankai-crm' ),
	);
	/**
	 * Filters the field type groups the builder palette lists, in order. A type whose group is not listed
	 * is not offered in the palette, though it still renders and saves on forms that already use it.
	 *
	 * @param array $groups Group slug to translated label.
	 */
	return apply_filters( 'mankai_fb_field_groups', $groups );
}

/**
 * Normalize choice field options to {label, value} objects for the form builder UI.
 * Premade contact forms and legacy data may store plain strings; the builder expects objects.
 *
 * @param mixed $options Raw options list.
 * @return array<int, array{label: string, value: string}>
 */
function mankai_fb_normalize_select_options( $options ) {
	if ( ! is_array( $options ) ) {
		return array();
	}
	$out = array();
	foreach ( $options as $opt ) {
		if ( is_string( $opt ) || is_numeric( $opt ) ) {
			$s     = (string) $opt;
			$out[] = array(
				'label' => $s,
				'value' => $s,
			);
		} elseif ( is_array( $opt ) ) {
			$label = isset( $opt['label'] ) ? (string) $opt['label'] : '';
			$value = isset( $opt['value'] ) ? (string) $opt['value'] : $label;
			if ( '' === $label && '' !== $value ) {
				$label = $value;
			}
			$out[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
	}
	return $out;
}

/**
 * Walk form steps and normalize select/radio/checkbox options.
 *
 * @param array $form Form data.
 * @return array
 */
function mankai_fb_normalize_form_choice_options( array $form ) {
	if ( empty( $form['steps'] ) || ! is_array( $form['steps'] ) ) {
		return $form;
	}
	foreach ( $form['steps'] as $si => $step ) {
		if ( empty( $step['fields'] ) || ! is_array( $step['fields'] ) ) {
			continue;
		}
		foreach ( $step['fields'] as $fi => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$ft = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( in_array( $ft, array( 'select', 'radio', 'checkbox' ), true ) && isset( $field['options'] ) ) {
				$form['steps'][ $si ]['fields'][ $fi ]['options'] = mankai_fb_normalize_select_options( $field['options'] );
			}
		}
	}
	return apply_filters( 'mankai_fb_normalize_form_choice_options', $form );
}

/**
 * Decode HTML entities on plain-text form strings (title, step labels).
 *
 * {@see mankai_fb_sanitize_form_data()} passes strings through wp_kses(), which turns "&" into "&amp;".
 * Step tabs and similar UI use textContent, so stored entities were shown literally. This normalizes
 * those fields on read and is also applied after sanitize so new saves stay correct.
 *
 * @param array $form Form data.
 * @return array
 */
function mankai_fb_normalize_form_plain_text_entities( array $form ) {
	if ( isset( $form['title'] ) && is_string( $form['title'] ) ) {
		$form['title'] = sanitize_text_field( wp_specialchars_decode( $form['title'], ENT_QUOTES ) );
	}
	if ( ! empty( $form['steps'] ) && is_array( $form['steps'] ) ) {
		foreach ( $form['steps'] as $i => $step ) {
			if ( ! is_array( $step ) || ! isset( $step['label'] ) || ! is_string( $step['label'] ) ) {
				continue;
			}
			$form['steps'][ $i ]['label'] = sanitize_text_field( wp_specialchars_decode( $step['label'], ENT_QUOTES ) );
		}
	}
	return $form;
}


// ─────────────────────────────────────────────────────────────
// CONDITIONAL LOGIC SCHEMA
// ─────────────────────────────────────────────────────────────
//
// Each condition rule:
// 'field_id'  => string   (the field to check)
// 'operator'  => string   (equals | not_equals | contains | not_empty | empty | gt | lt | in)
// 'value'     => mixed    (the value to compare against)
//
// Multiple rules per field are combined with match_type (all | any).
//
// Example:
// 'conditions' => array(
// 'match_type' => 'all',
// 'rules'      => array(
// array( 'field_id' => 'f_abc123', 'operator' => 'equals', 'value' => 'Wedding' ),
// ),
// )

/**
 * Returns whether the condition rules pass for the submitted field values.
 *
 * @param array $conditions  Condition set with match_type and rules.
 * @param array $field_values Submitted values keyed by field id.
 * @return bool True when the rules match, including when the rule list is empty.
 */
function mankai_fb_evaluate_conditions( array $conditions, array $field_values ) {
	if ( empty( $conditions['rules'] ) ) {
		return true;
	}

	$match_type = $conditions['match_type'] ?? 'all';
	$results    = array();

	foreach ( $conditions['rules'] as $rule ) {
		$fid      = $rule['field_id'] ?? '';
		$operator = $rule['operator'] ?? 'equals';
		$expected = $rule['value'] ?? '';
		$actual   = $field_values[ $fid ] ?? '';

		$results[] = mankai_fb_evaluate_single_condition( $actual, $operator, $expected );
	}

	if ( 'any' === $match_type ) {
		return in_array( true, $results, true );
	}

	return ! in_array( false, $results, true );
}

/**
 * Compares one submitted value with an expected value using the given operator.
 *
 * @param mixed  $actual   Submitted value.
 * @param string $operator Comparison operator.
 * @param mixed  $expected Value to compare against.
 * @return bool Whether the comparison passes, with unknown operators treated as a pass.
 */
function mankai_fb_evaluate_single_condition( $actual, string $operator, $expected ) {
	$actual_str   = is_array( $actual ) ? implode( ',', $actual ) : (string) $actual;
	$expected_str = (string) $expected;

	switch ( $operator ) {
		case 'equals':
			return $actual_str === $expected_str;
		case 'not_equals':
			return $actual_str !== $expected_str;
		case 'contains':
			return false !== stripos( $actual_str, $expected_str );
		case 'not_empty':
			return '' !== trim( $actual_str );
		case 'empty':
			return '' === trim( $actual_str );
		case 'gt':
			return (float) $actual_str > (float) $expected_str;
		case 'lt':
			return (float) $actual_str < (float) $expected_str;
		case 'in':
			$list = is_array( $expected ) ? $expected : array_map( 'trim', explode( ',', $expected_str ) );
			if ( is_array( $actual ) ) {
				return ! empty( array_intersect( $actual, $list ) );
			}
			return in_array( $actual_str, $list, true );
		default:
			return true;
	}
}


// ─────────────────────────────────────────────────────────────
// FORM SCHEMA (the full form structure)
// ─────────────────────────────────────────────────────────────
//
// A form is stored as a serialised array with this structure:
//
// 'form_id'       => string      (unique identifier)
// 'title'         => string      (admin-facing label)
// 'mode'          => string      (photographer | developer)
// 'steps'         => array       (array of step objects)
// 'settings'      => array       (form-level settings)
//
// Each step:
// 'id'     => string
// 'label'  => string    (step title shown in progress bar)
// 'fields' => array     (ordered array of field objects)
//
// Form settings:
// 'payment_enabled'     => bool
// 'payment_amount'      => number
// 'payment_label'       => string  (e.g. "Retainer" or "Planning Fee")
// 'contract_enabled'    => bool
// 'contract_text'       => string  (the contract body HTML)
// 'redirect_url'        => string  (post-submit redirect)
// 'confirmation_msg'    => string  (on-screen message after submit)
// 'appointment_enabled' => bool
// 'session_type_key'    => string  (intake calendar step; maps from leftover appointment_type_id)
// 'button_text'         => string  (submit button label)
// 'style'               => array   (visual customization)

/**
 * Returns a new empty form array for the given mode.
 *
 * @param string $mode Form mode, photographer or developer.
 * @return array Form schema with one empty step and default settings.
 */
function mankai_fb_default_form( string $mode = 'photographer' ) {
	return array(
		'form_id'  => 'form_' . bin2hex( random_bytes( 8 ) ),
		'title'    => '',
		'mode'     => $mode,
		'steps'    => array(
			array(
				'id'     => 'step_' . bin2hex( random_bytes( 4 ) ),
				'label'  => __( 'Details', 'mankai-crm' ),
				'fields' => array(),
			),
		),
		'settings' => mankai_fb_default_form_settings(),
	);
}

/**
 * Normalize booking form payment_currency (keeps key; USD under launch lock).
 *
 * @param array $settings Form settings (partial allowed).
 * @return array
 */
function mankai_fb_normalize_settings_payment_currency( array $settings ) {
	if ( function_exists( 'mankai_portal_sanitize_currency_meta' ) ) {
		$settings['payment_currency'] = mankai_portal_sanitize_currency_meta( $settings['payment_currency'] ?? '' );
		return $settings;
	}
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$settings['payment_currency'] = 'USD';
		return $settings;
	}
	$raw                          = isset( $settings['payment_currency'] ) ? sanitize_text_field( (string) $settings['payment_currency'] ) : '';
	$raw                          = strtoupper( trim( $raw ) );
	$settings['payment_currency'] = '' !== $raw
		? $raw
		: ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' );
	return $settings;
}

/**
 * Returns default form settings with the payment currency normalized.
 *
 * @return array Default settings.
 */
function mankai_fb_default_form_settings() {
	return mankai_fb_normalize_settings_payment_currency(
		array(
			'payment_enabled'            => false,
			'payment_amount'             => 0,
			'payment_label'              => __( 'Retainer', 'mankai-crm' ),
			'payment_currency'           => function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD',
			'contract_enabled'           => false,
			'contract_text'              => '',
			'redirect_url'               => '',
			'confirmation_msg'           => __( 'Booking submitted. We\'ll be in touch.', 'mankai-crm' ),
			'appointment_enabled'        => false,
			'session_type_key'           => '',
			'appointment_type_id'        => '',
			'booking_label'              => '',
			'jet_service_id'             => 0,
			'jet_provider_id'            => 0,
			'slot_duration'              => 60,
			'buffer_before'              => 0,
			'buffer_after'               => 0,
			'golden_hour_helper_enabled' => false,
			'button_text'                => __( 'Submit', 'mankai-crm' ),
			'on_submit_workflow'         => '',
			'style'                      => array(
				'accent_color'  => '',
				'font_family'   => '',
				'border_radius' => '8',
				'button_style'  => 'filled',
			),
		)
	);
}

/**
 * Session types used to map leftover appointment_type_id on intake forms.
 *
 * @return array<int, mixed>
 */
function mankai_fb_session_types_for_form_settings() {
	if ( function_exists( 'mankai_portal_get_session_types_list' ) ) {
		$list = mankai_portal_get_session_types_list();
		if ( is_array( $list ) && $list ) {
			return array_values( $list );
		}
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$pf = mankai_portal_get_portal_foundation_settings();
		return is_array( $pf['session_types'] ?? null ) ? array_values( $pf['session_types'] ) : array();
	}
	return array();
}

/**
 * Session type key copied from Prompt 13 (migrated_from_appointment_type_id).
 *
 * @param string            $appointment_type_id Appointment type id.
 * @param array<int, mixed> $session_types       Foundation session_types.
 * @return string
 */
function mankai_fb_session_type_key_from_appointment_type_id( $appointment_type_id, array $session_types ) {
	$want = sanitize_key( (string) $appointment_type_id );
	if ( '' === $want ) {
		return '';
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$mid = sanitize_key( (string) ( $st['migrated_from_appointment_type_id'] ?? '' ) );
		if ( $mid !== $want ) {
			continue;
		}
		return sanitize_key( (string) ( $st['key'] ?? '' ) );
	}
	return '';
}

/**
 * Fill session_type_key on intake form settings. Existing keys are unchanged.
 * Photographer questionnaires do not go through this (intake CPT only).
 *
 * @param array             $settings      Form settings.
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return array
 */
function mankai_fb_normalize_form_settings_session_type( array $settings, array $session_types ) {
	$existing = sanitize_key( (string) ( $settings['session_type_key'] ?? '' ) );
	if ( '' !== $existing ) {
		$settings['session_type_key'] = $existing;
		return $settings;
	}
	$settings['session_type_key'] = mankai_fb_session_type_key_from_appointment_type_id(
		(string) ( $settings['appointment_type_id'] ?? '' ),
		$session_types
	);
	return $settings;
}

/**
 * Map leftover appointment_type_id onto session_type_key for an intake form payload.
 * Does not run on photographer session-type questionnaires.
 *
 * @param array $form_data Form schema.
 * @return array
 */
function mankai_fb_apply_session_type_key_to_form( array $form_data ) {
	if ( empty( $form_data['settings'] ) || ! is_array( $form_data['settings'] ) ) {
		return $form_data;
	}
	$form_data['settings'] = mankai_fb_normalize_form_settings_session_type(
		$form_data['settings'],
		mankai_fb_session_types_for_form_settings()
	);
	return $form_data;
}

/**
 * Apply session type duration and buffers to intake form settings (developer mode).
 *
 * @param array             $settings      Raw form settings from stored JSON.
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return array Settings with slot_duration / buffer_before / buffer_after / booking_label merged from type when set.
 */
function mankai_fb_merge_session_type_into_settings( array $settings, array $session_types ) {
	if ( empty( $settings['appointment_enabled'] ) ) {
		return $settings;
	}
	$settings = mankai_fb_normalize_form_settings_session_type( $settings, $session_types );
	$key      = sanitize_key( (string) ( $settings['session_type_key'] ?? '' ) );
	if ( '' === $key ) {
		return $settings;
	}
	$st = null;
	foreach ( $session_types as $row ) {
		if ( is_array( $row ) && sanitize_key( (string) ( $row['key'] ?? '' ) ) === $key ) {
			$st = $row;
			break;
		}
	}
	if ( ! $st ) {
		return $settings;
	}
	$dur = absint( $st['default_duration'] ?? 0 );
	if ( $dur < 1 ) {
		$dur = absint( $st['slot_duration'] ?? 0 );
	}
	if ( $dur < 1 ) {
		$dur = 60;
	}
	$settings['slot_duration'] = max( 15, min( 24 * 60, $dur ) );
	$settings['buffer_before'] = max( 0, min( 24 * 60, absint( $st['buffer_before'] ?? 0 ) ) );
	$settings['buffer_after']  = max( 0, min( 24 * 60, absint( $st['buffer_after'] ?? 0 ) ) );
	if ( '' === trim( (string) ( $settings['booking_label'] ?? '' ) ) ) {
		$settings['booking_label'] = (string) ( $st['label'] ?? '' );
	}
	return $settings;
}

/**
 * Apply session type duration and buffers to intake form settings (developer mode).
 *
 * @param array $settings Raw form settings from stored JSON.
 * @return array Settings with slot_duration / buffer_before / buffer_after / booking_label merged from type when set.
 */
function mankai_fb_merge_appointment_type_into_settings( array $settings ) {
	return mankai_fb_merge_session_type_into_settings( $settings, mankai_fb_session_types_for_form_settings() );
}

/**
 * Whether the public booking flow should include the developer appointment/calendar step.
 * When session types exist, a type must be selected on the form or the step is skipped.
 *
 * @param array             $settings      Form settings (stored JSON).
 * @param array<int, mixed> $session_types Foundation session_types.
 * @return bool
 */
function mankai_fb_should_include_appointment_step_for_types( array $settings, array $session_types ) {
	if ( empty( $settings['appointment_enabled'] ) ) {
		return false;
	}
	if ( empty( $session_types ) ) {
		return true;
	}
	$settings = mankai_fb_normalize_form_settings_session_type( $settings, $session_types );
	$key      = sanitize_key( (string) ( $settings['session_type_key'] ?? '' ) );
	if ( '' === $key ) {
		return false;
	}
	foreach ( $session_types as $st ) {
		if ( is_array( $st ) && sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the public booking flow should include the developer appointment/calendar step.
 * When session types exist, a type must be selected on the form or the step is skipped.
 *
 * @param array $settings     Form settings (stored JSON).
 * @param bool  $is_developer Intake form (developer) vs session questionnaire (photographer).
 * @return bool
 */
function mankai_fb_should_include_appointment_step( array $settings, $is_developer = false ) {
	if ( empty( $settings['appointment_enabled'] ) ) {
		return false;
	}
	if ( ! $is_developer ) {
		return true;
	}
	return mankai_fb_should_include_appointment_step_for_types( $settings, mankai_fb_session_types_for_form_settings() );
}


// ─────────────────────────────────────────────────────────────
// PHOTOGRAPHER MODE: Session type form storage
// ─────────────────────────────────────────────────────────────
// Forms are stored inside the session type settings array under
// the key 'questionnaire_form'.

/**
 * One-time inherit: copy leftover form contract_doc_key onto an empty session-type
 * preset, then drop the form key so a later cleared preset cannot be rewritten.
 *
 * @param array<string,mixed> $session_type Session type row.
 * @param array<string,mixed> $form_data    Questionnaire form.
 * @return array{0: array<string,mixed>, 1: array<string,mixed>}
 */
function mankai_fb_apply_form_contract_inherit( array $session_type, array $form_data ) {
	$doc_key = sanitize_key( (string) ( $form_data['settings']['contract_doc_key'] ?? '' ) );
	if ( '' !== $doc_key && empty( $session_type['preset_contract_template_id'] ) ) {
		$session_type['preset_contract_template_id'] = $doc_key;
	}
	if ( isset( $form_data['settings'] ) && is_array( $form_data['settings'] ) ) {
		$form_data['settings']['contract_doc_key'] = '';
	}
	return array( $session_type, $form_data );
}

/**
 * A checkout contract on the session type always requires signing.
 *
 * @param array<string,mixed> $session_type Sanitized session type row.
 * @return array<string,mixed>
 */
function mankai_fb_session_type_force_checkout_contract_required( array $session_type ) {
	if ( '' !== trim( (string) ( $session_type['preset_contract_template_id'] ?? '' ) ) ) {
		$session_type['contract_required'] = 1;
	}
	return $session_type;
}

/**
 * Returns whether an unsigned preset contract should be emailed.
 *
 * A booking checkout already stores a signed instance, so the 'booking' source
 * never sends the unsigned copy. Any other source sends it unless a signed
 * instance is already stored.
 *
 * @param string $source         Where the contract send was triggered.
 * @param bool   $already_signed Whether a signed contract instance is already stored.
 * @return bool Whether an unsigned preset contract email should be sent.
 */
function mankai_fb_should_send_unsigned_preset_contract( string $source, bool $already_signed ) {
	return 'booking' !== $source && ! $already_signed;
}

/**
 * Returns the questionnaire stored on a session type, or a new photographer form when none is saved.
 *
 * @param string $session_type_key Session type key.
 * @return array|null Form array, or null when the session type is not found.
 */
function mankai_fb_get_session_type_form( string $session_type_key ) {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();

	$types = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();

	foreach ( $types as $st ) {
		if ( ( $st['key'] ?? '' ) === $session_type_key ) {
			$form = $st['questionnaire_form'] ?? null;
			if ( is_array( $form ) && ! empty( $form['form_id'] ) ) {
				$form = mankai_fb_normalize_form_choice_options( $form );
				if ( ! empty( $form['settings'] ) && is_array( $form['settings'] ) ) {
					$form['settings'] = mankai_fb_normalize_settings_payment_currency( $form['settings'] );
				}
				return mankai_fb_normalize_form_plain_text_entities( $form );
			}
			$new          = mankai_fb_default_form( 'photographer' );
			$new['title'] = sprintf( /* translators: %s: the session type's name */ __( '%s Intake Form', 'mankai-crm' ), $st['label'] ?? $session_type_key );
			$new          = mankai_fb_normalize_form_choice_options( $new );
			if ( ! empty( $new['settings'] ) && is_array( $new['settings'] ) ) {
				$new['settings'] = mankai_fb_normalize_settings_payment_currency( $new['settings'] );
			}
			return mankai_fb_normalize_form_plain_text_entities( $new );
		}
	}

	return null;
}

/**
 * Resolve session type key from the internal questionnaire form_id (e.g. form_a1b2c3…).
 *
 * Photographer questionnaires live in Portal settings, not as a public CPT, so URLs use
 * either the session type key or this internal id-not a WordPress post ID.
 *
 * @param string $questionnaire_form_id Value from questionnaire_form.form_id.
 * @return string Session type key or empty string.
 */
function mankai_fb_find_session_type_key_by_questionnaire_form_id( $questionnaire_form_id ) {
	$questionnaire_form_id = sanitize_text_field( (string) $questionnaire_form_id );
	if ( '' === $questionnaire_form_id ) {
		return '';
	}
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		$form = $st['questionnaire_form'] ?? null;
		if ( ! is_array( $form ) || empty( $form['form_id'] ) ) {
			continue;
		}
		if ( (string) $form['form_id'] === $questionnaire_form_id ) {
			return sanitize_key( (string) ( $st['key'] ?? '' ) );
		}
	}
	return '';
}

/**
 * Questionnaire forms defined on session types (for admin attach UI).
 *
 * @return array<int, array{form_id: string, label: string, title: string, session_type_key: string, session_type_label: string}>
 */
function mankai_fb_list_session_type_questionnaire_form_choices(): array {
	$out = array();
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return $out;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		// An archived type's questionnaire is not offered as a choice
		// (features/session-types/archive.php).
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		$form = $st['questionnaire_form'] ?? null;
		if ( ! is_array( $form ) || empty( $form['form_id'] ) ) {
			continue;
		}
		$form_id = sanitize_text_field( (string) $form['form_id'] );
		$key     = sanitize_key( (string) ( $st['key'] ?? '' ) );
		$slabel  = sanitize_text_field( (string) ( $st['label'] ?? $key ) );
		$ftitle  = sanitize_text_field( (string) ( $form['title'] ?? '' ) );
		$label   = ( '' !== $ftitle ) ? $slabel . ' - ' . $ftitle : $slabel;
		$out[]   = array(
			'form_id'            => $form_id,
			'label'              => $label,
			'title'              => ( '' !== $ftitle ) ? $ftitle : $slabel,
			'session_type_key'   => $key,
			'session_type_label' => $slabel,
		);
	}
	return $out;
}

/**
 * Whether a form_id belongs to a session type's saved questionnaire (not ad-hoc).
 *
 * @param string $form_id Internal form id (e.g. form_…).
 */
function mankai_fb_is_valid_session_questionnaire_form_id( string $form_id ): bool {
	$form_id = sanitize_text_field( $form_id );
	if ( '' === $form_id ) {
		return false;
	}
	foreach ( mankai_fb_list_session_type_questionnaire_form_choices() as $row ) {
		if ( (string) ( $row['form_id'] ?? '' ) === $form_id ) {
			return true;
		}
	}
	return false;
}

/**
 * Copies the session type questionnaire form id onto a session that has no questionnaire link and no answers.
 *
 * @param int $session_id Session post ID.
 * @return void No value is returned.
 */
function mankai_portal_session_sync_questionnaire_form_from_type( int $session_id ): void {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return;
	}
	$existing = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( '' !== $existing && '0' !== $existing ) {
		return;
	}
	$answers = function_exists( 'mankai_fb_get_questionnaire_answers' ) ? mankai_fb_get_questionnaire_answers( $session_id ) : array();
	if ( ! empty( $answers ) ) {
		return;
	}
	$stype_key = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	if ( '' === $stype_key || ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) || sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $stype_key ) {
			continue;
		}
		$form = $st['questionnaire_form'] ?? null;
		if ( is_array( $form ) && ! empty( $form['form_id'] ) ) {
			update_post_meta( $session_id, '_mankai_questionnaire_form_id', sanitize_text_field( (string) $form['form_id'] ) );
		}
		return;
	}
}

/**
 * Saves a questionnaire form onto a session type after sanitizing and validating it.
 *
 * @param string $session_type_key Session type key.
 * @param array  $form_data        Form schema to store.
 * @return true|\WP_Error True when saved, or an error when validation fails or the session type is missing.
 */
function mankai_fb_save_session_type_form( string $session_type_key, array $form_data ) {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();

	$types = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	$found = false;

	$previous = null;
	foreach ( $types as $st_prev ) {
		if ( ( $st_prev['key'] ?? '' ) === $session_type_key ) {
			$prev_form = $st_prev['questionnaire_form'] ?? null;
			$previous  = is_array( $prev_form ) ? $prev_form : null;
			break;
		}
	}

	$form_data = mankai_fb_sanitize_form_data( $form_data );

	$types_check = mankai_fb_validate_form_known_field_types( $form_data, $previous );
	if ( is_wp_error( $types_check ) ) {
		return $types_check;
	}

	foreach ( $types as &$st ) {
		if ( ( $st['key'] ?? '' ) === $session_type_key ) {
			list( $st, $form_data )   = mankai_fb_apply_form_contract_inherit( $st, $form_data );
			$st['questionnaire_form'] = $form_data;
			$found                    = true;
			break;
		}
	}
	unset( $st );

	if ( ! $found ) {
		return new WP_Error( 'not_found', __( 'Session type not found.', 'mankai-crm' ) );
	}

	$settings['session_types'] = $types;
	update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $settings, false );

	return true;
}


// ─────────────────────────────────────────────────────────────
// DEVELOPER MODE: Intake forms CPT
// ─────────────────────────────────────────────────────────────

if ( ! defined( 'MANKAI_PORTAL_INTAKE_FORM_CPT' ) ) {
	define( 'MANKAI_PORTAL_INTAKE_FORM_CPT', 'mankai_crm_form' );
}

add_action( 'init', 'mankai_fb_register_intake_form_cpt', 2 );
/**
 * Registers the private intake forms post type when it is not already registered.
 *
 * @return void No value is returned.
 */
function mankai_fb_register_intake_form_cpt() {
	if ( post_type_exists( MANKAI_PORTAL_INTAKE_FORM_CPT ) ) {
		return;
	}

	register_post_type(
		MANKAI_PORTAL_INTAKE_FORM_CPT,
		array(
			'labels'              => array(
				'name'          => __( 'Intake Forms', 'mankai-crm' ),
				'singular_name' => __( 'Intake Form', 'mankai-crm' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}

/**
 * Loads an intake form from post meta, filling defaults and normalizing settings.
 *
 * @param int $form_post_id Intake form post ID.
 * @return array|null Form data including the post ID, or null when the post is not an intake form.
 */
function mankai_fb_get_intake_form( int $form_post_id ) {
	$post = get_post( $form_post_id );
	if ( ! $post || MANKAI_PORTAL_INTAKE_FORM_CPT !== $post->post_type || 'trash' === $post->post_status ) { // A deleted form waiting out its Undo window (forms/delete-undo.php) is gone to every reader.
		return null;
	}

	$form = get_post_meta( $form_post_id, '_mankai_form_data', true );
	if ( ! is_array( $form ) || empty( $form['form_id'] ) ) {
		$form          = mankai_fb_default_form( 'developer' );
		$form['title'] = $post->post_title;
	}

	$form['_post_id'] = $form_post_id;
	$form['title']    = $post->post_title;

	$key_before = '';
	if ( ! empty( $form['settings'] ) && is_array( $form['settings'] ) ) {
		$form['settings'] = array_merge( mankai_fb_default_form_settings(), $form['settings'] );
		$form['settings'] = mankai_fb_normalize_settings_payment_currency( $form['settings'] );
		$key_before       = sanitize_key( (string) ( $form['settings']['session_type_key'] ?? '' ) );
		$form             = mankai_fb_apply_session_type_key_to_form( $form );
	}

	$out = mankai_fb_normalize_form_plain_text_entities( mankai_fb_normalize_form_choice_options( $form ) );

	$key_after = sanitize_key( (string) ( $out['settings']['session_type_key'] ?? '' ) );
	if ( '' === $key_before && '' !== $key_after ) {
		$persist = $out;
		unset( $persist['_post_id'] );
		update_post_meta( $form_post_id, '_mankai_form_data', $persist );
	}

	return mankai_fb_follow_stock_language( $out );
}

/**
 * Saves sanitized intake form data and updates the post title.
 *
 * @param int   $form_post_id Intake form post ID.
 * @param array $form_data    Form schema to store.
 * @return true|\WP_Error True on success, or an error when the post is missing or validation fails.
 */
function mankai_fb_save_intake_form( int $form_post_id, array $form_data ) {
	$post = get_post( $form_post_id );
	if ( ! $post || MANKAI_PORTAL_INTAKE_FORM_CPT !== $post->post_type ) {
		return new WP_Error( 'not_found', __( 'Intake form post not found.', 'mankai-crm' ) );
	}

	$previous  = get_post_meta( $form_post_id, '_mankai_form_data', true );
	$previous  = is_array( $previous ) ? $previous : null;
	$form_data = mankai_fb_sanitize_form_data( $form_data );
	$form_data = mankai_fb_apply_session_type_key_to_form( $form_data );

	$types_check = mankai_fb_validate_form_known_field_types( $form_data, $previous );
	if ( is_wp_error( $types_check ) ) {
		return $types_check;
	}

	wp_update_post(
		array(
			'ID'         => $form_post_id,
			'post_title' => sanitize_text_field( $form_data['title'] ?? $post->post_title ),
		)
	);

	update_post_meta( $form_post_id, '_mankai_form_data', $form_data );

	return true;
}

/**
 * Creates an intake form post and stores the sanitized form data and fee meta.
 *
 * @param array $form_data Form schema. A default developer form is used when form_id is empty.
 * @return int|\WP_Error New post ID, or an error from validation or insert.
 */
function mankai_fb_create_intake_form( array $form_data ) {
	$title = sanitize_text_field( $form_data['title'] ?? __( 'New Intake Form', 'mankai-crm' ) );

	if ( empty( $form_data['form_id'] ) ) {
		$form_data = wp_parse_args( $form_data, mankai_fb_default_form( 'developer' ) );
	}

	$form_data          = mankai_fb_sanitize_form_data( $form_data );
	$form_data          = mankai_fb_apply_session_type_key_to_form( $form_data );
	$form_data['title'] = $title;

	$types_check = mankai_fb_validate_form_known_field_types( $form_data, null );
	if ( is_wp_error( $types_check ) ) {
		return $types_check;
	}

	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_INTAKE_FORM_CPT,
			'post_title'  => $title,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	update_post_meta( $post_id, '_mankai_form_data', $form_data );

	$settings = $form_data['settings'] ?? mankai_fb_default_form_settings();
	update_post_meta( $post_id, '_mankai_form_fee_amount', (float) ( $settings['payment_amount'] ?? 0 ) );
	update_post_meta( $post_id, '_mankai_form_fee_label', sanitize_text_field( $settings['payment_label'] ?? __( 'Planning Fee', 'mankai-crm' ) ) );
	update_post_meta( $post_id, '_mankai_form_active', 1 );

	return $post_id;
}

/**
 * Returns intake forms from the query, each loaded through mankai_fb_get_intake_form.
 *
 * @param array $args Optional WP_Query arguments merged over the defaults.
 * @return array List of form arrays.
 */
function mankai_fb_list_intake_forms( array $args = array() ) {
	$defaults = array(
		'post_type'      => MANKAI_PORTAL_INTAKE_FORM_CPT,
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'no_found_rows'  => true,
		'orderby'        => 'title',
		'order'          => 'ASC',
	);

	$query = new WP_Query( wp_parse_args( $args, $defaults ) );
	$forms = array();

	foreach ( $query->posts as $post ) {
		$form = mankai_fb_get_intake_form( $post->ID );
		if ( $form ) {
			$forms[] = $form;
		}
	}

	return $forms;
}

/**
 * Deletes an intake form post permanently.
 *
 * @param int $form_post_id Intake form post ID.
 * @return true|\WP_Error True after deletion, or an error when the post is not an intake form.
 */
function mankai_fb_delete_intake_form( int $form_post_id ) {
	$post = get_post( $form_post_id );
	if ( ! $post || MANKAI_PORTAL_INTAKE_FORM_CPT !== $post->post_type ) {
		return new WP_Error( 'not_found', __( 'Intake form not found.', 'mankai-crm' ) );
	}
	wp_delete_post( $form_post_id, true );
	return true;
}


// ─────────────────────────────────────────────────────────────
// LEADS CPT (developer mode)
// ─────────────────────────────────────────────────────────────

if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
	define( 'MANKAI_PORTAL_LEAD_CPT', 'mankai_crm_lead' );
}

const MANKAI_LEAD_META_KEYS = array(
	'client_user_id'         => 'integer',
	'client_email'           => 'string',
	'client_name'            => 'string',
	'lead_status'            => 'string',   // new | contacted | qualified | quoted | converted | archived
	'intake_form_id'         => 'integer',  // post ID of the intake form used
	'form_answers'           => 'array',    // serialised array of field_id => value
	'appointment_id'         => 'integer',  // JetAppointment booking ID (if created)
	'appointment_date'       => 'string',
	'appointment_time'       => 'string',   // HH:MM (booking form / calendar)
	'appointment_duration'   => 'integer', // minutes
	'payment_id'             => 'integer',  // linked payment record (planning fee)
	'contract_signed'        => 'integer',
	'contract_signed_at'     => 'string',
	'_mankai_contract_signature' => 'string', // name / signature text (booking form contract step)
	'_mankai_contract_ip'        => 'string',
	'_mankai_contract_ua'        => 'string',
	'converted_to'           => 'integer',  // session post ID after conversion
	'notes'                  => 'string',
	'source'                 => 'string',   // where the lead came from (form URL, referral, etc.)
	'idempotency_key'        => 'string',
	'created_at'             => 'string',
	'lead_locale'            => 'string',   // the language the inquiry or booking form was shown in (lead-locale.php)
);

const MANKAI_LEAD_STATUSES = array(
	'new'       => 'New',
	'contacted' => 'Contacted',
	'qualified' => 'Qualified',
	'quoted'    => 'Quoted',
	'converted' => 'Converted',
	'archived'  => 'Archived',
);

add_action( 'init', 'mankai_fb_register_lead_cpt', 2 );
/**
 * Registers the private leads post type when it is not already registered.
 *
 * @return void No value is returned.
 */
function mankai_fb_register_lead_cpt() {
	if ( post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return;
	}

	register_post_type(
		MANKAI_PORTAL_LEAD_CPT,
		array(
			'labels'              => array(
				'name'          => __( 'Leads', 'mankai-crm' ),
				'singular_name' => __( 'Lead', 'mankai-crm' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}


// ─────────────────────────────────────────────────────────────
// LEAD CRUD
// ─────────────────────────────────────────────────────────────

/**
 * Sanitize a value for lead post meta using {@see MANKAI_LEAD_META_KEYS} types.
 *
 * @param string $key  Meta key.
 * @param mixed  $val  Raw value.
 * @param string $type `integer` | `string` | `array`.
 * @return mixed
 */
function mankai_fb_sanitize_lead_meta_for_storage( $key, $val, $type ) {
	if ( 'array' === $type ) {
		return is_array( $val ) ? $val : array();
	}
	if ( 'integer' === $type ) {
		return absint( $val );
	}
	if ( 'client_email' === $key ) {
		return sanitize_email( (string) $val );
	}
	if ( '_mankai_contract_signature' === $key || 'notes' === $key ) {
		return mankai_fb_sanitize_textarea_keep_percent( (string) $val );
	}
	return sanitize_text_field( (string) $val );
}

/**
 * Creates a lead post and stores the supplied lead meta.
 *
 * @param array $data Lead fields, including post_title and MANKAI_LEAD_META_KEYS values.
 * @return int|\WP_Error New post ID, or an error from wp_insert_post.
 */
function mankai_fb_create_lead( array $data ) {
	$title = sanitize_text_field( (string) ( $data['post_title'] ?? '' ) );
	if ( '' === $title ) {
		$title = sanitize_text_field( $data['client_name'] ?? __( 'New Lead', 'mankai-crm' ) );
	}

	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_LEAD_CPT,
			'post_title'  => wp_slash( $title ), // wp_insert_post() and update_post_meta() unslash what they store; callers pass plain values.
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$defaults = array(
		'lead_status' => 'new',
		'created_at'  => current_time( 'mysql' ),
		'lead_locale' => function_exists( 'mankai_lead_locale_for_request' ) ? mankai_lead_locale_for_request() : null, // A visitor's form only.
	);
	$data     = wp_parse_args( $data, $defaults );

	foreach ( MANKAI_LEAD_META_KEYS as $key => $type ) {
		if ( ! isset( $data[ $key ] ) ) {
			continue;
		}
		$val = $data[ $key ];
		if ( 'array' === $type && ! is_array( $val ) ) {
			continue;
		}
		update_post_meta( $post_id, mankai_portal_meta_key( $key ), wp_slash( mankai_fb_sanitize_lead_meta_for_storage( $key, $val, $type ) ) );
	}

	do_action( 'mankai_portal_lead_created', $post_id, $data );

	return $post_id;
}

/**
 * Returns a lead post title and meta.
 *
 * @param int $lead_id Lead post ID.
 * @return array|null Lead data keyed by meta name, or null when the post is not a lead.
 */
function mankai_fb_get_lead( int $lead_id ) {
	$post = get_post( $lead_id );
	if ( ! $post || MANKAI_PORTAL_LEAD_CPT !== $post->post_type ) {
		return null;
	}

	$data = array(
		'_post_id'   => $lead_id,
		'post_title' => $post->post_title,
	);

	foreach ( MANKAI_LEAD_META_KEYS as $key => $type ) {
		$raw = get_post_meta( $lead_id, mankai_portal_meta_key( $key ), true );
		if ( 'integer' === $type ) {
			$data[ $key ] = ( false === $raw || '' === $raw ) ? 0 : absint( $raw );
		} elseif ( 'array' === $type ) {
			$data[ $key ] = is_array( $raw ) ? $raw : array();
		} else {
			$data[ $key ] = false === $raw ? '' : $raw;
		}
	}

	return $data;
}

/**
 * Updates a lead title and the meta keys present in the updates array.
 *
 * @param int   $lead_id Lead post ID.
 * @param array $updates Fields to change.
 * @return true|\WP_Error True on success, or an error when the lead is missing.
 */
function mankai_fb_update_lead( int $lead_id, array $updates ) {
	$post = get_post( $lead_id );
	if ( ! $post || MANKAI_PORTAL_LEAD_CPT !== $post->post_type ) {
		return new WP_Error( 'not_found', __( 'Lead not found.', 'mankai-crm' ) );
	}

	$title = isset( $updates['post_title'] ) && '' !== trim( (string) $updates['post_title'] ) ? $updates['post_title'] : ( $updates['client_name'] ?? null );
	if ( null !== $title ) {
		wp_update_post(
			array(
				'ID'         => $lead_id,
				'post_title' => wp_slash( sanitize_text_field( $title ) ),
			)
		);
	}

	$from = (string) get_post_meta( $lead_id, mankai_portal_meta_key( 'lead_status' ), true );
	foreach ( MANKAI_LEAD_META_KEYS as $key => $type ) {
		if ( ! array_key_exists( $key, $updates ) ) {
			continue;
		}
		$val = $updates[ $key ];
		if ( 'lead_status' === $key ) {
			$st = sanitize_key( (string) $val );
			if ( ! isset( MANKAI_LEAD_STATUSES[ $st ] ) ) {
				continue;
			}
			$val = $st;
		} elseif ( 'array' === $type && ! is_array( $val ) ) {
			continue;
		}
		update_post_meta( $lead_id, mankai_portal_meta_key( $key ), wp_slash( mankai_fb_sanitize_lead_meta_for_storage( $key, $val, $type ) ) );
	}
	if ( array_key_exists( 'lead_status', $updates ) && function_exists( 'mankai_fb_lead_status_changed' ) ) {
		mankai_fb_lead_status_changed( $lead_id, $from ); // The hook mankai_portal_lead_status_changed (lead-status-changed.php).
	}

	return true;
}

/**
 * Email the client their scheduled appointment using the Email Customizer (HTML) + system workflow event
 * `lead_appointment_scheduled`. Falls back to plain text only if the email event system is unavailable.
 *
 * @param int $lead_id Lead post ID.
 * @param int $user_id Linked client user ID (optional, for greeting).
 * @return bool Whether the notification was sent successfully.
 */
function mankai_lead_send_appointment_notification_email( $lead_id, $user_id = 0 ) {
	$lead_id = absint( $lead_id );
	$user_id = absint( $user_id );
	$lead    = mankai_fb_get_lead( $lead_id );
	if ( ! $lead ) {
		return false;
	}
	$email = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		return false;
	}
	$date = (string) get_post_meta( $lead_id, 'mankai_appointment_date', true );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return false;
	}
	$time = (string) get_post_meta( $lead_id, 'mankai_appointment_time', true );
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$time = '09:00';
	}
	$duration = absint( get_post_meta( $lead_id, 'mankai_appointment_duration', true ) );
	if ( $duration < 1 ) {
		$duration = 60;
	}
	$name = sanitize_text_field( (string) ( $lead['client_name'] ? $lead['client_name'] : ( $lead['post_title'] ? $lead['post_title'] : '' ) ) );
	if ( $user_id ) {
		$u = get_userdata( $user_id );
		if ( $u && $u->display_name ) {
			$name = $u->display_name;
		}
	}
	$greeting = $name ? $name : '';
	$ts       = strtotime( $date . ' ' . $time );
	$date_fmt = $ts ? mankai_portal_client_date_wall( 'long', $ts ) : $date;
	$time_fmt = $ts ? mankai_portal_client_date_wall( 'time', $ts ) : $time;
	$blog     = function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name', 'display' );

	$duration_label = mankai_portal_duration_words( $duration );

	$notes_raw  = isset( $lead['notes'] ) ? (string) $lead['notes'] : '';
	$notes_raw  = trim( wp_strip_all_tags( $notes_raw ) );
	$notes_html = '';
	if ( '' !== $notes_raw ) {
		$notes_html = wp_kses_post( wpautop( esc_html( $notes_raw ) ) );
	}

	$account_url = function_exists( 'mankai_portal_get_dashboard_url' ) ? mankai_portal_get_dashboard_url() : home_url( '/account/' );

	$email_context = array(
		'lead_id'              => $lead_id,
		'user_id'              => $user_id,
		'client_user_id'       => $user_id,
		'client_email'         => $email,
		'client_name'          => $greeting,
		'_override_recipient'  => $email,
		'appointment_date'     => $date_fmt,
		'appointment_time'     => $time_fmt,
		'appointment_duration' => $duration_label,
		'appointment_notes'    => $notes_html,
		'account_url'          => $account_url,
	);

	$email_context = apply_filters( 'mankai_lead_appointment_email_context', $email_context, $lead_id );

	$result = array(
		'ok'      => false,
		'message' => 'not_attempted',
	);

	if ( function_exists( 'mankai_portal_email_events_trigger' ) ) {
		$result = mankai_portal_email_events_trigger( 'lead_appointment_scheduled', $email_context );

		if ( ! empty( $result['ok'] ) ) {
			/**
			 * Fires when a lead appointment is saved/confirmed and notification was attempted.
			 *
			 * @param int   $lead_id       Lead post ID.
			 * @param array $email_context Context passed to the email event (merge tags, recipients).
			 * @param array $result        Result from `mankai_portal_email_events_send_event` or plain fallback.
			 */
			do_action( 'mankai_portal_lead_appointment_scheduled', $lead_id, $email_context, $result );
			return true;
		}
		// Event disabled - do not fall back to plain text (admin turned it off intentionally).
		if ( ! empty( $result['skipped'] ) ) {
			do_action( 'mankai_portal_lead_appointment_scheduled', $lead_id, $email_context, $result );
			return false;
		}
	}

	// Fallback: plain text if the email event system is missing or send failed.
	$subject = apply_filters(
		'mankai_lead_appointment_email_subject',
		sprintf( /* translators: %s: site name */ __( '[%s] Your appointment', 'mankai-crm' ), $blog ),
		$lead_id,
		$email
	);
	$body    = apply_filters(
		'mankai_lead_appointment_email_body',
		sprintf(
			/* translators: 1: client name, 2: date, 3: time, 4: duration minutes, 5: site name */
			__( "Hello %1\$s,\n\nYour appointment is scheduled for:\n\n%2\$s at %3\$s\n\nDuration: %4\$d minutes\n\nIf you need to reschedule, reply to this email or contact us.\n\n- %5\$s", 'mankai-crm' ),
			$greeting,
			$date_fmt,
			$time_fmt,
			$duration,
			$blog
		),
		$lead_id,
		$email,
		$date_fmt,
		$time_fmt,
		$duration
	);

	$result            = array(
		'event_key' => 'lead_appointment_scheduled_plain_fallback',
		'headers'   => array_merge( array( 'Content-Type: text/plain; charset=UTF-8' ), function_exists( 'mankai_portal_wp_email_events_build_headers' ) ? mankai_portal_wp_email_events_build_headers( false ) : array() ), // From and Reply-To: the studio's.
		'retry'     => false,
	);
	$plain_ok          = (bool) mankai_mail( $email, $subject, $body, $result );
	$result['ok']      = $plain_ok;
	$result['message'] = $plain_ok ? 'Sent plain-text fallback.' : 'mankai_mail returned false.';

	do_action( 'mankai_portal_lead_appointment_scheduled', $lead_id, $email_context, $result );

	return $plain_ok;
}

/**
 * Ensure a lead with an appointment is linked to a real client (WP user). Creates an account if needed
 * (the new client is sent no new-user email; the appointment email below is what they get).
 *
 * @param int   $lead_id Lead post ID.
 * @param array $args    Optional. 'send_appointment_email' (bool): whether to email appointment date/time. Default true.
 * @return int|\WP_Error Client user ID or error.
 */
function mankai_lead_ensure_client_user_for_appointment( $lead_id, array $args = array() ) {
	$lead_id = absint( $lead_id );
	$args    = wp_parse_args(
		$args,
		array(
			'send_appointment_email' => true,
		)
	);

	$lead = mankai_fb_get_lead( $lead_id );
	if ( ! $lead ) {
		return new WP_Error( 'not_found', __( 'Lead not found.', 'mankai-crm' ) );
	}

	$email = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'no_email', __( 'A valid client email is required for appointments.', 'mankai-crm' ) );
	}

	// Lead already exists; only block technical addresses (no-reply, etc.), not admin/inbox logins - staff chose this email.
	if ( function_exists( 'mankai_comm_is_auto_lead_email_blocked' ) && mankai_comm_is_auto_lead_email_blocked( $email, false ) ) {
		return new WP_Error( 'blocked_email', __( 'This email address cannot be used for client accounts.', 'mankai-crm' ) );
	}

	$name = sanitize_text_field( (string) ( $lead['client_name'] ? $lead['client_name'] : ( $lead['post_title'] ? $lead['post_title'] : '' ) ) );
	if ( function_exists( 'mankai_comm_guess_lead_name_from_email' ) && '' === $name ) {
		$name = mankai_comm_guess_lead_name_from_email( $email );
	}

	if ( ! function_exists( 'mankai_portal_get_or_create_client_user' ) ) {
		return new WP_Error( 'no_helper', __( 'Client account helper is not available.', 'mankai-crm' ) );
	}

	$existing_uid = email_exists( $email );
	$uid          = 0;
	if ( $existing_uid ) {
		$uid = (int) $existing_uid;
	} else {
		$created = mankai_portal_get_or_create_client_user( $email, $name, 'lead', $lead_id );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		$uid = (int) $created;
	}

	$current = absint( $lead['client_user_id'] ?? 0 );
	if ( $current !== $uid ) {
		mankai_fb_update_lead( $lead_id, array( 'client_user_id' => $uid ) );
	}

	if ( $args['send_appointment_email'] ) {
		mankai_lead_send_appointment_notification_email( $lead_id, $uid );
	}

	return $uid;
}

/**
 * After lead→session conversion, attach payment posts that were recorded against the lead (project_id 0)
 * to the new session so the ledger and billing views stay correct.
 *
 * Uses lead meta `payment_id` when set. Optionally resolves a single orphan planning_fee payment for the
 * same client when `payment_id` is missing and exactly one unlinked planning_fee payment matches.
 *
 * @param int $lead_id    Lead post ID.
 * @param int $session_id New session post ID.
 * @return int Number of payment posts updated.
 */
function mankai_fb_relink_lead_payments_to_session( int $lead_id, int $session_id ) {
	$lead_id    = absint( $lead_id );
	$session_id = absint( $session_id );
	if ( ! $lead_id || ! $session_id ) {
		return 0;
	}
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0;
	}
	if ( MANKAI_PORTAL_LEAD_CPT !== get_post_type( $lead_id ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return 0;
	}

	$client_uid = absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) );
	$pay_ids    = array();

	$direct = absint( get_post_meta( $lead_id, 'mankai_payment_id', true ) );
	if ( $direct ) {
		$pay_ids[] = $direct;
	}

	$lead_post = get_post( $lead_id );
	if ( $client_uid && $lead_post && ! $direct ) {
		$orphans = get_posts(
			array(
				'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'            => 'publish',
				'posts_per_page'         => 20,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'date_query'             => array(
					array(
						'after'     => $lead_post->post_date,
						'inclusive' => true,
						'column'    => 'post_date',
					),
				),
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'mankai_client_user_id',
						'value' => $client_uid,
					),
					array(
						'relation' => 'OR',
						array(
							'key'   => 'mankai_payment_type',
							'value' => 'planning_fee',
						),
						array(
							'key'   => 'mankai_payment_category',
							'value' => 'planning_fee',
						),
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'mankai_project_id',
							'value'   => array( '0', 0 ),
							'compare' => 'IN',
						),
						array(
							'key'     => 'mankai_project_id',
							'compare' => 'NOT EXISTS',
						),
					),
				),
			)
		);

		if ( 1 === count( $orphans ) ) {
			$pay_ids[] = absint( $orphans[0] );
		} elseif ( count( $orphans ) > 1 ) {
			mankai_log(
				sprintf(
					'Mankai CRM: mankai_fb_relink_lead_payments_to_session: ambiguous orphan payments for lead %d; use payment_id meta.',
					$lead_id
				)
			);
		}
	}

	/**
	 * Extra payment post IDs to relink (e.g. legacy data). Duplicates removed after filter.
	 *
	 * @param int[] $pay_ids    Candidate payment post IDs.
	 * @param int   $lead_id    Lead post ID.
	 * @param int   $session_id New session post ID.
	 * @param int   $client_uid Client user ID from the lead.
	 */
	$pay_ids = apply_filters( 'mankai_fb_relink_lead_payment_ids', $pay_ids, $lead_id, $session_id, $client_uid );

	$pay_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $pay_ids ) ) ) );
	$updated = 0;

	foreach ( $pay_ids as $pay_id ) {
		if ( ! $pay_id || MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $pay_id ) ) {
			continue;
		}
		$cur = absint( get_post_meta( $pay_id, 'mankai_project_id', true ) );
		if ( $cur === $session_id ) {
			continue;
		}
		if ( $cur > 0 ) {
			// Already linked to another entity; do not reassign.
			continue;
		}

		update_post_meta( $pay_id, 'mankai_project_id', $session_id );
		++$updated;
	}

	if ( $updated && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $session_id );
	}

	return $updated;
}

/**
 * Copy lead-only meta onto the new session after conversion (appointment, notes, source, contract, planning-fee flags).
 *
 * Key mapping (lead → session):
 * - notes → internal_notes (session admin / CRM “Internal Notes”)
 * - appointment_*, source, contract_* , _mankai_contract_signature → same meta keys on the session where applicable
 * - payment_id → planning_fee_payment_id + planning_fee_paid / txn (see H3; payment rows are relinked via mankai_fb_relink_lead_payments_to_session)
 *
 * Skips empty values so we do not store meaningless empty meta.
 *
 * @param int $lead_id    Lead post ID.
 * @param int $session_id New session post ID.
 */
function mankai_fb_copy_lead_meta_to_session( int $lead_id, int $session_id ) {
	$lead_id    = absint( $lead_id );
	$session_id = absint( $session_id );
	if ( ! $lead_id || ! $session_id ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return;
	}
	if ( MANKAI_PORTAL_LEAD_CPT !== get_post_type( $lead_id ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return;
	}

	$date = (string) get_post_meta( $lead_id, 'mankai_appointment_date', true );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		update_post_meta( $session_id, 'mankai_appointment_date', $date );
	}

	$time = (string) get_post_meta( $lead_id, 'mankai_appointment_time', true );
	if ( preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		update_post_meta( $session_id, 'mankai_appointment_time', $time );
	}

	$dur = absint( get_post_meta( $lead_id, 'mankai_appointment_duration', true ) );
	if ( $dur > 0 ) {
		update_post_meta( $session_id, 'mankai_appointment_duration', $dur );
	}

	if ( defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) && defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY' ) ) {
		$buf_b = absint( get_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, true ) );
		$buf_a = absint( get_post_meta( $lead_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, true ) );
		if ( $buf_b > 0 ) {
			update_post_meta( $session_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY, $buf_b );
		}
		if ( $buf_a > 0 ) {
			update_post_meta( $session_id, MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY, $buf_a );
		}
	}

	if ( defined( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY' ) ) {
		$atype = sanitize_key( (string) get_post_meta( $lead_id, MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY, true ) );
		if ( '' !== $atype ) {
			update_post_meta( $session_id, MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY, $atype );
		}
	}

	$notes_raw = get_post_meta( $lead_id, 'mankai_notes', true );
	if ( is_string( $notes_raw ) && '' !== trim( $notes_raw ) ) {
		update_post_meta( $session_id, 'mankai_internal_notes', wp_slash( sanitize_textarea_field( $notes_raw ) ) );
	}

	$source_raw = get_post_meta( $lead_id, 'mankai_source', true );
	if ( is_string( $source_raw ) && '' !== trim( $source_raw ) ) {
		$src = trim( $source_raw );
		if ( filter_var( $src, FILTER_VALIDATE_URL ) ) {
			update_post_meta( $session_id, 'mankai_source', esc_url_raw( $src ) );
		} else {
			update_post_meta( $session_id, 'mankai_source', wp_slash( sanitize_text_field( $src ) ) );
		}
	}

	if ( 1 === absint( get_post_meta( $lead_id, 'mankai_contract_signed', true ) ) ) {
		update_post_meta( $session_id, 'mankai_contract_signed', 1 );
	}

	$signed_at = trim( (string) get_post_meta( $lead_id, 'mankai_contract_signed_at', true ) );
	if ( '' !== $signed_at ) {
		$signed_at = sanitize_text_field( $signed_at );
		update_post_meta( $session_id, 'mankai_contract_signed_at', $signed_at );
		update_post_meta( $session_id, '_mankai_contract_signed_at', $signed_at );
	}

	$sig = get_post_meta( $lead_id, '_mankai_contract_signature', true );
	if ( is_string( $sig ) && '' !== $sig ) {
		update_post_meta( $session_id, '_mankai_contract_signature', wp_slash( $sig ) );
	}

	// Planning fee: payment CPT is bound via mankai_fb_relink_lead_payments_to_session.
	$pay_id = absint( get_post_meta( $lead_id, 'mankai_payment_id', true ) );
	if ( $pay_id ) {
		update_post_meta( $session_id, 'mankai_planning_fee_payment_id', $pay_id );
		update_post_meta( $session_id, 'mankai_planning_fee_paid', 1 );
		$txn_lead = trim( (string) get_post_meta( $lead_id, 'mankai_planning_fee_txn_id', true ) );
		if ( '' !== $txn_lead ) {
			update_post_meta( $session_id, 'mankai_planning_fee_txn_id', sanitize_text_field( $txn_lead ) );
		} else {
			$txn_pay = trim( (string) get_post_meta( $pay_id, 'mankai_gateway_transaction_id', true ) );
			if ( '' !== $txn_pay ) {
				update_post_meta( $session_id, 'mankai_planning_fee_txn_id', sanitize_text_field( $txn_pay ) );
			}
		}
	} elseif ( 1 === absint( get_post_meta( $lead_id, 'mankai_planning_fee_paid', true ) ) ) {
		update_post_meta( $session_id, 'mankai_planning_fee_paid', 1 );
		$coupon_txn = trim( (string) get_post_meta( $lead_id, 'mankai_planning_fee_txn_id', true ) );
		if ( '' !== $coupon_txn ) {
			update_post_meta( $session_id, 'mankai_planning_fee_txn_id', sanitize_text_field( $coupon_txn ) );
		}
	}
}

/**
 * Creates a booked session from a lead, copies answers and payment meta, and marks the lead converted.
 *
 * @param int $lead_id Lead post ID.
 * @return int|\WP_Error New session post ID, or an error when the lead is missing, already converted, or the client user cannot be created.
 */
function mankai_fb_convert_lead_to_session( int $lead_id ) {
	$lead = mankai_fb_get_lead( $lead_id );
	if ( ! $lead ) {
		return new WP_Error( 'not_found', __( 'Lead not found.', 'mankai-crm' ) );
	}

	if ( ! empty( $lead['converted_to'] ) ) {
		return new WP_Error( 'already_converted', __( 'This lead has already been converted to a session.', 'mankai-crm' ) );
	}

	$client_uid = absint( $lead['client_user_id'] ?? 0 );
	$email      = sanitize_email( $lead['client_email'] ?? '' );

	// Email-only leads: create a WordPress account (sending nothing) so the session is tied to a client.
	if ( ! $client_uid && $email && is_email( $email ) ) {
		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			$client_uid = (int) $existing->ID;
		} else {
			$created = mankai_portal_get_or_create_client_user( $email, sanitize_text_field( $lead['client_name'] ? $lead['client_name'] : ( $lead['post_title'] ? $lead['post_title'] : '' ) ), 'lead', $lead_id );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$client_uid = (int) $created;
		}
		if ( $client_uid ) {
			mankai_fb_update_lead( $lead_id, array( 'client_user_id' => $client_uid ) );
			$lead['client_user_id'] = $client_uid;
		}
	}

	$session_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_title'  => wp_slash( sanitize_text_field( $lead['post_title'] ?? __( 'Session from Lead', 'mankai-crm' ) ) ),
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $session_id ) ) {
		return $session_id;
	}

	if ( ! empty( $lead['client_user_id'] ) ) {
		update_post_meta( $session_id, 'mankai_client_user_id', absint( $lead['client_user_id'] ) );
	}
	update_post_meta( $session_id, 'mankai_session_status', 'booked' );
	update_post_meta( $session_id, 'mankai_currency', mankai_portal_get_default_currency() );

	if ( ! empty( $lead['form_answers'] ) ) {
		update_post_meta( $session_id, '_mankai_questionnaire_answers', $lead['form_answers'] );
	}
	if ( ! empty( $lead['intake_form_id'] ) ) {
		update_post_meta( $session_id, '_mankai_intake_form_id', absint( $lead['intake_form_id'] ) );
	}

	mankai_fb_copy_lead_meta_to_session( $lead_id, $session_id );

	mankai_fb_relink_lead_payments_to_session( $lead_id, $session_id );

	mankai_fb_update_lead( $lead_id, array( 'lead_status' => 'converted' ) ); // Fires mankai_portal_lead_status_changed first.
	update_post_meta( $lead_id, 'mankai_converted_to', $session_id );

	do_action( 'mankai_portal_lead_converted', $lead_id, $session_id );

	return $session_id;
}


// ─────────────────────────────────────────────────────────────
// FORM SUBMISSIONS STORAGE
// ─────────────────────────────────────────────────────────────
// Questionnaire answers are stored as post meta on the session
// or lead that is created.
//
// Session meta:  _mankai_questionnaire_answers  (array of field_id => value)
// Session meta:  _mankai_questionnaire_form_id  (form_id string for reference)
// Lead meta:     form_answers               (same structure)

/**
 * Returns stored questionnaire answers from session meta, falling back to lead form_answers.
 *
 * @param int $post_id Session or lead post ID.
 * @return array Field id to value map, or an empty array when none are stored.
 */
function mankai_fb_get_questionnaire_answers( int $post_id ) {
	$answers = get_post_meta( $post_id, '_mankai_questionnaire_answers', true );
	if ( ! is_array( $answers ) ) {
		$answers = get_post_meta( $post_id, 'mankai_form_answers', true );
	}
	return is_array( $answers ) ? $answers : array();
}

/**
 * Client submitted the linked questionnaire via the account portal (not merely embedded at booking).
 * Legacy: questionnaire_completed=1 while booking_questionnaire_embedded is not 1 (pre-split rows).
 *
 * @param int $post_id Session post ID.
 * @return bool
 */
function mankai_portal_questionnaire_is_portal_submitted( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	if ( 1 === (int) get_post_meta( $post_id, 'mankai_questionnaire_portal_completed', true ) ) {
		return true;
	}
	$embedded = (int) get_post_meta( $post_id, 'mankai_booking_questionnaire_embedded', true );
	if ( 1 === (int) get_post_meta( $post_id, 'mankai_questionnaire_completed', true ) && 1 !== $embedded ) {
		return true;
	}
	return false;
}

/**
 * Questionnaire answers were saved during the booking form (embedded), before a separate portal submit.
 *
 * @param int $post_id Session post ID.
 * @return bool
 */
function mankai_portal_questionnaire_is_booking_embedded( $post_id ) {
	return 1 === (int) get_post_meta( $post_id, 'mankai_booking_questionnaire_embedded', true );
}

/**
 * Questionnaire satisfied for UI (checklist, journey): portal submitted, or
 * booking-embedded with answers present, or explicit questionnaire_completed flag.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_is_session_questionnaire_done_for_ui( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return false;
	}
	if ( 1 === (int) get_post_meta( $session_id, 'mankai_questionnaire_completed', true ) ) {
		return true;
	}
	if ( mankai_portal_questionnaire_is_portal_submitted( $session_id ) ) {
		return true;
	}
	if ( mankai_portal_questionnaire_is_booking_embedded( $session_id ) ) {
		$answers = get_post_meta( $session_id, '_mankai_questionnaire_answers', true );
		if ( ! empty( $answers ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Client portal URL to fill the questionnaire for a session (route `questionnaire_fill` + `id`).
 *
 * @param int $session_id Session post ID.
 * @return string Empty if not a session, no questionnaire linked, or route unavailable.
 */
function mankai_fb_get_session_questionnaire_fill_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $session_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return '';
	}
	$fill_url = mankai_portal_get_portal_route_url( 'questionnaire_fill' );
	if ( ! is_string( $fill_url ) || '' === $fill_url ) {
		return '';
	}
	return add_query_arg( 'id', $session_id, $fill_url );
}

/**
 * Generate a cryptographically random token for no-login questionnaire access.
 *
 * @param int $session_id Session post ID.
 * @return string 32-char hex token, or empty string on failure.
 */
function mankai_portal_questionnaire_generate_token( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return '';
	}
	$token = bin2hex( random_bytes( 16 ) );
	update_post_meta( $session_id, '_mankai_questionnaire_token', $token );
	// SEC-008: record issuance so tokens can expire (rotation = regenerate; the timestamp
	// is refreshed each time a new token is minted).
	update_post_meta( $session_id, '_mankai_questionnaire_token_issued', time() );
	return $token;
}

/**
 * Maximum questionnaire-token lifetime in seconds (0 = never expires). Filterable.
 *
 * @return int
 */
function mankai_portal_questionnaire_token_max_age() {
	$default = 30 * DAY_IN_SECONDS;
	$age     = (int) apply_filters( 'mankai_portal_questionnaire_token_max_age', $default );
	return $age > 0 ? $age : 0;
}

/**
 * Build a tokenized (no-login) URL for a client to fill their questionnaire.
 *
 * @param int  $session_id Session post ID.
 * @param bool $generate   Generate a new token if none exists, or the one there expired or is about to (shared/questionnaire-emails.php).
 * @return string URL with token, or empty string.
 */
function mankai_portal_questionnaire_get_tokenized_url( $session_id, $generate = true ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return '';
	}
	$token = (string) get_post_meta( $session_id, '_mankai_questionnaire_token', true );
	if ( $generate && ( '' === $token || ( function_exists( 'mankai_portal_questionnaire_token_is_fresh' ) && ! mankai_portal_questionnaire_token_is_fresh( $session_id ) ) ) ) {
		$token = mankai_portal_questionnaire_generate_token( $session_id );
	}
	if ( '' === $token ) {
		return '';
	}
	$fill_url = function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'questionnaire_fill' )
		: '';
	if ( ! $fill_url ) {
		$fill_url = home_url( '/account/questionnaire/' );
	}
	return add_query_arg(
		array(
			'id'                     => $session_id,
			'cp_questionnaire_token' => $token,
		),
		$fill_url
	);
}

/**
 * Validate a questionnaire token for a given session.
 *
 * @param int    $session_id Session post ID.
 * @param string $token      Token from the URL.
 * @return bool
 */
function mankai_portal_questionnaire_validate_token( $session_id, $token ) {
	$session_id = absint( $session_id );
	$token      = sanitize_text_field( (string) $token );
	if ( ! $session_id || '' === $token ) {
		return false;
	}
	$stored = (string) get_post_meta( $session_id, '_mankai_questionnaire_token', true );
	if ( '' === $stored ) {
		return false;
	}
	if ( ! hash_equals( $stored, $token ) ) {
		return false;
	}

	// SEC-008: enforce expiry when an issuance timestamp is present. Legacy tokens minted
	// before this change have no timestamp and are grandfathered (never auto-expire) to
	// preserve backward compatibility; rotating a token stamps it going forward.
	$max_age = mankai_portal_questionnaire_token_max_age();
	if ( $max_age > 0 ) {
		$issued = (int) get_post_meta( $session_id, '_mankai_questionnaire_token_issued', true );
		if ( $issued > 0 && ( time() - $issued ) > $max_age ) {
			return false;
		}
	}

	return true;
}

/**
 * Clear the questionnaire token (call after successful submission).
 *
 * @param int $session_id Session post ID.
 */
function mankai_portal_questionnaire_clear_token( $session_id ) {
	$session_id = absint( $session_id );
	delete_post_meta( $session_id, '_mankai_questionnaire_token' );
	delete_post_meta( $session_id, '_mankai_questionnaire_token_issued' );
}

/**
 * Returns the form linked to a session or lead post.
 *
 * @param int $post_id Session or lead post ID.
 * @return array|null Form array, or null when no form is linked.
 */
function mankai_fb_get_form_for_post( int $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}

	if ( MANKAI_PORTAL_SESSION_CPT === $post->post_type ) {
		$session_type = get_post_meta( $post_id, 'mankai_session_type', true );
		if ( $session_type ) {
			return mankai_fb_get_session_type_form( $session_type );
		}
	}

	if ( MANKAI_PORTAL_LEAD_CPT === $post->post_type ) {
		$form_id = absint( get_post_meta( $post_id, 'mankai_intake_form_id', true ) );
		if ( $form_id ) {
			return mankai_fb_get_intake_form( $form_id );
		}
	}

	if ( MANKAI_PORTAL_SESSION_CPT === $post->post_type ) {
		$form_id = absint( get_post_meta( $post_id, '_mankai_intake_form_id', true ) );
		if ( $form_id ) {
			return mankai_fb_get_intake_form( $form_id );
		}
	}

	return null;
}

/**
 * How many fields a client can actually answer (not chrome / hidden).
 *
 * @param array<string, mixed> $form Form schema.
 * @return int
 */
function mankai_fb_form_fillable_field_count( array $form ) {
	$count = 0;
	$all   = function_exists( 'mankai_fb_flatten_form_fields' ) ? mankai_fb_flatten_form_fields( $form ) : array();
	foreach ( $all as $field ) {
		if ( ! is_array( $field ) ) {
			continue;
		}
		$type = (string) ( $field['type'] ?? 'text' );
		if ( ! mankai_fb_is_registered_field_type( $type ) ) {
			continue;
		}
		if ( in_array( $type, array( 'heading', 'divider', 'hidden' ), true ) ) {
			continue;
		}
		++$count;
	}
	return $count;
}

/**
 * Find a saved questionnaire by its form_id (form_… or intake post id), not by session-type key.
 *
 * @param string $form_id Stored `_mankai_questionnaire_form_id`.
 * @return array<string, mixed>|null
 */
function mankai_fb_get_form_by_questionnaire_id( $form_id ) {
	$form_id = sanitize_text_field( (string) $form_id );
	if ( '' === $form_id || '0' === $form_id ) {
		return null;
	}

	$type_key = function_exists( 'mankai_fb_find_session_type_key_by_questionnaire_form_id' )
		? mankai_fb_find_session_type_key_by_questionnaire_form_id( $form_id )
		: '';
	if ( '' !== $type_key && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$form = mankai_fb_get_session_type_form( $type_key );
		if ( is_array( $form ) && mankai_fb_form_fillable_field_count( $form ) > 0 ) {
			return $form;
		}
	}

	if ( function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$as_type = mankai_fb_get_session_type_form( $form_id );
		if ( is_array( $as_type ) && ! empty( $as_type['form_id'] ) && mankai_fb_form_fillable_field_count( $as_type ) > 0 ) {
			return $as_type;
		}
	}

	if ( ctype_digit( $form_id ) && function_exists( 'mankai_fb_get_intake_form' ) ) {
		$intake = mankai_fb_get_intake_form( (int) $form_id );
		if ( is_array( $intake ) && mankai_fb_form_fillable_field_count( $intake ) > 0 ) {
			return $intake;
		}
	}

	return null;
}

/**
 * Questions shown when a session still needs a questionnaire but the saved schema is empty.
 *
 * @return array<string, mixed>
 */
function mankai_fb_default_fill_questionnaire_form() {
	$base            = function_exists( 'mankai_fb_default_form' ) ? mankai_fb_default_form( 'photographer' ) : array(
		'form_id'  => 'form_default_fill',
		'title'    => '',
		'mode'     => 'photographer',
		'steps'    => array(),
		'settings' => array(),
	);
	$base['form_id'] = 'form_default_fill';
	$base['title']   = __( 'Session questionnaire', 'mankai-crm' );
	$base['steps']   = array(
		array(
			'id'     => 'step_details',
			'label'  => __( 'Details', 'mankai-crm' ),
			'fields' => array(
				array(
					'id'          => 'who_coming',
					'type'        => 'text',
					'label'       => __( 'Who will be in the photos?', 'mankai-crm' ),
					'required'    => 1,
					'placeholder' => __( 'Parents, kids, grandparents…', 'mankai-crm' ),
				),
				array(
					'id'          => 'kids_ages',
					'type'        => 'text',
					'label'       => __( 'Kids’ ages', 'mankai-crm' ),
					'required'    => 0,
					'placeholder' => __( 'e.g. 3 and 6', 'mankai-crm' ),
				),
				array(
					'id'          => 'wardrobe',
					'type'        => 'textarea',
					'label'       => __( 'Wardrobe plan', 'mankai-crm' ),
					'required'    => 0,
					'placeholder' => __( 'Colors, outfits, anything to avoid', 'mankai-crm' ),
				),
				array(
					'id'          => 'must_haves',
					'type'        => 'textarea',
					'label'       => __( 'Must-have moments', 'mankai-crm' ),
					'required'    => 0,
					'placeholder' => __( 'Walking shots, sibling hug, one formal…', 'mankai-crm' ),
				),
				array(
					'id'       => 'mobility',
					'type'     => 'select',
					'label'    => __( 'How should we pace the session?', 'mankai-crm' ),
					'required' => 0,
					'options'  => array(
						__( 'Keep it short and easy', 'mankai-crm' ),
						__( 'Happy to wander', 'mankai-crm' ),
						__( 'Mix of both', 'mankai-crm' ),
					),
				),
			),
		),
	);
	return $base;
}

/**
 * Whether this session type asks clients for a questionnaire.
 *
 * @param string $type_key Session type key.
 * @return bool
 */
function mankai_fb_session_type_requires_questionnaire( $type_key ) {
	$type_key = sanitize_key( (string) $type_key );
	if ( '' === $type_key || ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return false;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) || sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $type_key ) {
			continue;
		}
		if ( ! empty( $st['questionnaire_required'] ) ) {
			return true;
		}
		$form = $st['questionnaire_form'] ?? null;
		return is_array( $form ) && ! empty( $form['form_id'] );
	}
	return false;
}

/**
 * Resolve the form a client should fill for this session or lead.
 *
 * Looks up by stored form_id first (form_… is not a session-type key). Empty
 * default schemas from `mankai_fb_get_session_type_form()` are ignored.
 *
 * @param int $post_id Entity post id.
 * @return array<string, mixed>|null
 */
function mankai_fb_resolve_questionnaire_form_for_post( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return null;
	}

	$form_id = (string) get_post_meta( $post_id, '_mankai_questionnaire_form_id', true );
	$form    = mankai_fb_get_form_by_questionnaire_id( $form_id );
	if ( is_array( $form ) ) {
		return $form;
	}

	$from_post = function_exists( 'mankai_fb_get_form_for_post' ) ? mankai_fb_get_form_for_post( $post_id ) : null;
	if ( is_array( $from_post ) && mankai_fb_form_fillable_field_count( $from_post ) > 0 ) {
		return $from_post;
	}

	$linked   = ( '' !== $form_id && '0' !== $form_id );
	$type_key = sanitize_key( (string) get_post_meta( $post_id, 'mankai_session_type', true ) );
	$required = $linked || ( '' !== $type_key && mankai_fb_session_type_requires_questionnaire( $type_key ) );
	if ( $required ) {
		return mankai_fb_default_fill_questionnaire_form();
	}

	return null;
}


// ─────────────────────────────────────────────────────────────
// VALIDATION ENGINE
// ─────────────────────────────────────────────────────────────

/**
 * Checks required and typed fields and returns error messages keyed by field id.
 *
 * @param array $form   Form schema.
 * @param array $values Submitted values keyed by field id.
 * @return array Field id to error message, empty when the submission is valid.
 */
function mankai_fb_validate_submission( array $form, array $values ) {
	$errors     = array();
	$all_fields = mankai_fb_flatten_form_fields( $form );

	foreach ( $all_fields as $field ) {
		$fid   = $field['id'];
		$type  = $field['type'];
		$value = $values[ $fid ] ?? '';
		$label = $field['label'] ? $field['label'] : $type;

		if ( in_array( $type, array( 'heading', 'paragraph', 'divider', 'hidden' ), true ) ) {
			continue;
		}

		$has_conditions = ! empty( $field['conditions']['rules'] );
		if ( $has_conditions && ! mankai_fb_evaluate_conditions( $field['conditions'], $values ) ) {
			continue;
		}

		if ( ! empty( $field['required'] ) ) {
			$empty = is_array( $value ) ? empty( $value ) : ( '' === trim( (string) $value ) );
			if ( $empty ) {
				$errors[ $fid ] = sprintf( /* translators: %s: the name of the form field */ __( '%s is required.', 'mankai-crm' ), $label );
				continue;
			}
		}

		if ( '' === trim( is_array( $value ) ? '' : (string) $value ) && empty( $field['required'] ) ) {
			continue;
		}

		if ( 'email' === $type && ! is_email( (string) $value ) ) {
			$errors[ $fid ] = sprintf( /* translators: %s: the name of the form field */ __( '%s must be a valid email address.', 'mankai-crm' ), $label );
		}

		if ( 'url' === $type && ! filter_var( (string) $value, FILTER_VALIDATE_URL ) ) {
			$errors[ $fid ] = sprintf( /* translators: %s: the name of the form field */ __( '%s must be a valid URL.', 'mankai-crm' ), $label );
		}

		if ( 'number' === $type ) {
			if ( '' !== $field['min'] && (float) $value < (float) $field['min'] ) {
				$errors[ $fid ] = sprintf( /* translators: 1: the name of the form field, 2: the smallest number allowed */ __( '%1$s must be at least %2$s.', 'mankai-crm' ), $label, $field['min'] );
			}
			if ( '' !== $field['max'] && (float) $value > (float) $field['max'] ) {
				$errors[ $fid ] = sprintf( /* translators: 1: the name of the form field, 2: the largest number allowed */ __( '%1$s must be no more than %2$s.', 'mankai-crm' ), $label, $field['max'] );
			}
		}
	}

	return $errors;
}

/**
 * Returns every field from every step, in step order.
 *
 * @param array $form Form schema.
 * @return array Field definitions.
 */
function mankai_fb_flatten_form_fields( array $form ) {
	$fields = array();
	foreach ( ( $form['steps'] ?? array() ) as $step ) {
		foreach ( ( $step['fields'] ?? array() ) as $field ) {
			$fields[] = $field;
		}
	}
	return $fields;
}


// ─────────────────────────────────────────────────────────────
// SANITIZE SUBMITTED VALUES
// ─────────────────────────────────────────────────────────────

/**
 * Sanitizes one submitted value according to its field type.
 *
 * @param array $field     Field definition.
 * @param mixed $raw_value Raw submitted value.
 * @return mixed Sanitized value for the field type.
 */
function mankai_fb_sanitize_field_value( array $field, $raw_value ) {
	$type = $field['type'] ?? 'text';

	$pro = apply_filters( 'mankai_fb_sanitize_field_value', null, $field, $raw_value );
	if ( null !== $pro ) {
		return $pro;
	}

	if ( function_exists( 'mankai_fb_is_registered_field_type' ) && ! mankai_fb_is_registered_field_type( (string) $type ) ) {
		return is_array( $raw_value ) ? array() : '';
	}

	switch ( $type ) {
		case 'email':
			return sanitize_email( (string) $raw_value );

		case 'url':
			return esc_url_raw( (string) $raw_value );

		case 'number':
			return is_numeric( $raw_value ) ? (string) floatval( $raw_value ) : '';

		case 'textarea':
			return sanitize_textarea_field( (string) $raw_value );

		case 'checkbox':
			if ( is_array( $raw_value ) ) {
				return array_map( 'sanitize_text_field', $raw_value );
			}
			return array( sanitize_text_field( (string) $raw_value ) );

		case 'file_upload':
			return is_array( $raw_value ) ? array_map( 'absint', $raw_value ) : array( absint( $raw_value ) );

		case 'date':
		case 'time':
		case 'datetime':
			return sanitize_text_field( (string) $raw_value );

		default:
			return sanitize_text_field( (string) $raw_value );
	}
}

/**
 * Sanitizes submitted values for fields that exist on the form.
 *
 * @param array $form       Form schema.
 * @param array $raw_values Raw values keyed by field id.
 * @return array Sanitized values keyed by field id.
 */
function mankai_fb_sanitize_submission( array $form, array $raw_values ) {
	$clean      = array();
	$all_fields = mankai_fb_flatten_form_fields( $form );
	$field_map  = array();

	foreach ( $all_fields as $f ) {
		$field_map[ $f['id'] ] = $f;
	}

	foreach ( $raw_values as $fid => $val ) {
		if ( ! isset( $field_map[ $fid ] ) ) {
			continue;
		}
		$clean[ $fid ] = mankai_fb_sanitize_field_value( $field_map[ $fid ], $val );
	}

	return $clean;
}


// ─────────────────────────────────────────────────────────────
// FORM DATA SANITIZATION
// ─────────────────────────────────────────────────────────────

/**
 * Recursively sanitizes stored form data, including strings, arrays, and scalars.
 *
 * @param mixed $data Form data node.
 * @return mixed Sanitized data.
 */
function mankai_fb_sanitize_form_data( $data ) {
	if ( is_string( $data ) ) {
		return wp_kses(
			$data,
			array(
				'br'     => array(),
				'em'     => array(),
				'strong' => array(),
				'b'      => array(),
				'i'      => array(),
				'a'      => array(
					'href'   => array(),
					'target' => array(),
				),
			)
		);
	}
	if ( is_array( $data ) ) {
		$safe = array();
		foreach ( $data as $k => $v ) {
			$safe_key          = is_string( $k ) ? sanitize_text_field( $k ) : $k;
			$safe[ $safe_key ] = mankai_fb_sanitize_form_data( $v );
		}
		if ( isset( $safe['form_id'], $safe['settings'] ) && is_array( $safe['settings'] ) ) {
			$safe['settings'] = mankai_fb_normalize_settings_payment_currency( mankai_fb_safe_settings_redirect( $safe['settings'] ) );
			$safe             = mankai_fb_normalize_form_plain_text_entities( $safe );
		}
		return $safe;
	}
	if ( is_int( $data ) || is_float( $data ) || is_bool( $data ) || is_null( $data ) ) {
		return $data;
	}
	return sanitize_text_field( (string) $data );
}

// ─────────────────────────────────────────────────────────────
// FORM SCHEMA CHECKS
// ─────────────────────────────────────────────────────────────

/**
 * Index fields by id across all steps.
 *
 * @param array $form Form schema.
 * @return array<string, array>
 */
function mankai_fb_index_form_fields_by_id( array $form ) {
	$map   = array();
	$steps = isset( $form['steps'] ) && is_array( $form['steps'] ) ? $form['steps'] : array();
	foreach ( $steps as $step ) {
		if ( ! is_array( $step ) ) {
			continue;
		}
		$fields = isset( $step['fields'] ) && is_array( $step['fields'] ) ? $step['fields'] : array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$id = isset( $field['id'] ) ? (string) $field['id'] : '';
			if ( '' === $id ) {
				continue;
			}
			$map[ $id ] = $field;
		}
	}
	return $map;
}

/**
 * Reject posted fields whose type is not a registered field type,
 * unless the previously stored field with the same id already has that type.
 *
 * @param array      $posted   Incoming form schema.
 * @param array|null $previous Previously stored form, or null for create / unknown.
 * @return true|\WP_Error
 */
function mankai_fb_validate_form_known_field_types( array $posted, $previous = null ) {
	$known       = array_merge( array_keys( mankai_fb_get_field_types() ), array( 'hidden' ) );
	$prev_fields = is_array( $previous ) ? mankai_fb_index_form_fields_by_id( $previous ) : array();
	$post_fields = mankai_fb_index_form_fields_by_id( $posted );

	foreach ( $post_fields as $id => $field ) {
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( '' === $type || in_array( $type, $known, true ) ) {
			continue;
		}
		$prev = $prev_fields[ $id ] ?? null;
		if ( is_array( $prev ) && (string) ( $prev['type'] ?? '' ) === $type ) {
			continue;
		}
		return new WP_Error(
			'cp_fb_unknown_field_type',
			__( 'That field type is not one this form builder knows.', 'mankai-crm' )
		);
	}

	return true;
}

// ─────────────────────────────────────────────────────────────
// IDEMPOTENCY
// ─────────────────────────────────────────────────────────────

/**
 * Stable hash for one 10-minute bucket (same algorithm as stored `idempotency_key` meta).
 *
 * @param string $email   Normalized email used when the key was generated.
 * @param string $form_id Form / flow identifier.
 * @param int    $window  floor( time() / 600 ) at generation time.
 */
function mankai_fb_hash_idempotency( string $email, string $form_id, int $window ): string {
	$seed = $email . '|' . $form_id . '|' . (string) $window;
	return hash( 'sha256', $seed );
}

/**
 * Generates an idempotency key for persisting on a new post in the current 10-minute window.
 *
 * @param string $email   Normalized email used in the key.
 * @param string $form_id Form or flow identifier.
 * @param string $extra   Reserved for future use and not mixed into the hash.
 * @return string Hash for the current 10-minute window.
 */
function mankai_fb_generate_idempotency_key( string $email, string $form_id, string $extra = '' ) {
	// Third argument reserved for future use; not mixed into the hash (legacy behavior).
	$window = (int) floor( time() / 600 );

	return mankai_fb_hash_idempotency( $email, $form_id, $window );
}

/**
 * Whether a submission in this email+form flow already exists (duplicate / replay).
 * Checks the current and previous 10-minute windows so double-submits still match after a window boundary.
 *
 * @param string $email   Same email passed to mankai_fb_generate_idempotency_key.
 * @param string $form_id Same form id passed to mankai_fb_generate_idempotency_key.
 * @param string $cpt     Post type that stores `idempotency_key` meta.
 * @return int|false Post ID of an existing match, or false.
 */
function mankai_fb_check_duplicate_submission( string $email, string $form_id, string $cpt ) {
	if ( ! $cpt || '' === $email ) {
		return false;
	}

	$window = (int) floor( time() / 600 );
	$keys   = array( mankai_fb_hash_idempotency( $email, $form_id, $window ) );
	if ( $window > 0 ) {
		$keys[] = mankai_fb_hash_idempotency( $email, $form_id, $window - 1 );
	}
	$keys = array_unique( $keys );

	$existing = get_posts(
		array(
			'post_type'      => $cpt,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_idempotency_key',
					'value'   => $keys,
					'compare' => 'IN',
				),
			),
		)
	);

	return ! empty( $existing ) ? (int) $existing[0] : false;
}


// ─────────────────────────────────────────────────────────────
// CONTACT FORM SYSTEM
// ─────────────────────────────────────────────────────────────
// Each mode (photographer / developer) gets its own contact form
// stored as a regular intake form CPT with _mankai_contact_form meta.
// These forms cannot be deleted but can be customised.

/**
 * Returns the default field list for a contact form in photographer or developer mode.
 *
 * @param string $mode Contact form mode. Defaults to developer.
 * @return array Field definitions.
 */
function mankai_fb_contact_form_default_fields( $mode = 'developer' ) {
	$fields = array(
		array(
			'id'          => 'cf_name',
			'type'        => 'text',
			'label'       => __( 'Full Name', 'mankai-crm' ),
			'placeholder' => __( 'Your full name', 'mankai-crm' ),
			'required'    => true,
			'system'      => true,
		),
		array(
			'id'          => 'cf_email',
			'type'        => 'email',
			'label'       => __( 'Email Address', 'mankai-crm' ),
			'placeholder' => __( 'your@email.com', 'mankai-crm' ),
			'required'    => true,
			'system'      => true,
		),
		array(
			'id'          => 'cf_phone',
			'type'        => 'text',
			'label'       => __( 'Phone Number', 'mankai-crm' ),
			'placeholder' => __( '(optional)', 'mankai-crm' ),
			'required'    => false,
			'system'      => false,
		),
	);

	if ( 'photographer' === $mode ) {
		$fields[] = array(
			'id'          => 'cf_event_type',
			'type'        => 'select',
			'label'       => __( 'Type of Session', 'mankai-crm' ),
			'placeholder' => __( 'Select...', 'mankai-crm' ),
			'required'    => false,
			'system'      => false,
			'options'     => mankai_fb_normalize_select_options( array( __( 'Portrait', 'mankai-crm' ), __( 'Wedding', 'mankai-crm' ), __( 'Event', 'mankai-crm' ), __( 'Family', 'mankai-crm' ), __( 'Commercial', 'mankai-crm' ), __( 'Other', 'mankai-crm' ) ) ),
		);
		$fields[] = array(
			'id'          => 'cf_preferred_date',
			'type'        => 'date',
			'label'       => __( 'Preferred Date', 'mankai-crm' ),
			'placeholder' => '',
			'required'    => false,
			'system'      => false,
		);
	} else {
		$fields[] = array(
			'id'          => 'cf_project_type',
			'type'        => 'select',
			'label'       => __( 'Project Type', 'mankai-crm' ),
			'placeholder' => __( 'Select...', 'mankai-crm' ),
			'required'    => false,
			'system'      => false,
			'options'     => mankai_fb_normalize_select_options( array( __( 'Website', 'mankai-crm' ), __( 'Web App', 'mankai-crm' ), __( 'Mobile App', 'mankai-crm' ), __( 'Design', 'mankai-crm' ), __( 'Consulting', 'mankai-crm' ), __( 'Other', 'mankai-crm' ) ) ),
		);
		$fields[] = array(
			'id'          => 'cf_budget',
			'type'        => 'select',
			'label'       => __( 'Estimated Budget', 'mankai-crm' ),
			'placeholder' => __( 'Select...', 'mankai-crm' ),
			'required'    => false,
			'system'      => false,
			'options'     => mankai_fb_normalize_select_options( array( 'Under $1,000', '$1,000 - $5,000', '$5,000 - $10,000', '$10,000 - $25,000', '$25,000+', __( 'Not sure yet', 'mankai-crm' ) ) ),
		);
	}

	$fields[] = array(
		'id'          => 'cf_message',
		'type'        => 'textarea',
		'label'       => __( 'Message', 'mankai-crm' ),
		'placeholder' => __( 'Tell us about your project or inquiry...', 'mankai-crm' ),
		'required'    => true,
		'system'      => true,
	);

	return $fields;
}

/**
 * Builds a contact form schema for the given mode.
 *
 * @param string $mode Contact form mode. Defaults to developer.
 * @return array Form schema.
 */
function mankai_fb_build_contact_form_data( $mode = 'developer' ) {
	$title = __( 'Contact Form', 'mankai-crm' );

	return array(
		'form_id'  => 'contact_form_' . $mode,
		'title'    => $title,
		'mode'     => $mode,
		'steps'    => array(
			array(
				'id'     => 'step_contact_main',
				'label'  => __( 'Get in Touch', 'mankai-crm' ),
				'fields' => mankai_fb_contact_form_default_fields( $mode ),
			),
		),
		'settings' => array_merge(
			mankai_fb_default_form_settings(),
			array(
				'payment_enabled'  => false,
				'contract_enabled' => false,
				'button_text'      => __( 'Send Message', 'mankai-crm' ),
				'confirmation_msg' => __( "Thank you for reaching out! We'll get back to you as soon as possible.", 'mankai-crm' ),
			)
		),
	);
}

/**
 * Returns the post ID of the contact form for a mode.
 *
 * @param string $mode Contact form mode. Empty uses photographer when sessions are enabled, otherwise developer.
 * @return int Intake form post ID, or 0 when none exists.
 */
function mankai_fb_get_contact_form_id( $mode = '' ) {
	if ( ! $mode ) {
		$mode = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ? 'photographer' : 'developer';
	}

	$existing = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_INTAKE_FORM_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => '_mankai_contact_form',
					'value'   => '1',
					'compare' => '=',
				),
				array(
					'key'     => '_mankai_contact_form_mode',
					'value'   => $mode,
					'compare' => '=',
				),
			),
		)
	);

	return ! empty( $existing ) ? (int) $existing[0] : 0;
}

/**
 * Creates the contact form for a mode when it does not already exist.
 *
 * @param string $mode Contact form mode. Empty uses photographer when sessions are enabled, otherwise developer.
 * @return int Existing or new post ID, or 0 when insert fails.
 */
function mankai_fb_seed_contact_form( $mode = '' ) {
	if ( ! $mode ) {
		$mode = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ? 'photographer' : 'developer';
	}

	$existing_id = mankai_fb_get_contact_form_id( $mode );
	if ( $existing_id ) {
		return $existing_id;
	}

	$form_data = mankai_i18n_with( 'client', static fn() => mankai_fb_build_contact_form_data( $mode ) );
	$title     = $form_data['title'];

	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_INTAKE_FORM_CPT,
			'post_title'  => $title,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return 0;
	}

	$form_data          = mankai_fb_sanitize_form_data( $form_data );
	$form_data['title'] = $title;

	update_post_meta( $post_id, '_mankai_form_data', $form_data );
	update_post_meta( $post_id, '_mankai_form_active', 1 );
	update_post_meta( $post_id, '_mankai_contact_form', '1' );
	update_post_meta( $post_id, '_mankai_contact_form_mode', $mode );

	return $post_id;
}

/**
 * Seeds the contact form for the current mode and the other mode, once per request.
 *
 * @return void No value is returned.
 */
function mankai_fb_ensure_contact_forms() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	$current_mode = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ? 'photographer' : 'developer';
	mankai_fb_seed_contact_form( $current_mode );

	$other_mode = 'photographer' === $current_mode ? 'developer' : 'photographer';
	mankai_fb_seed_contact_form( $other_mode );
}
add_action( 'admin_init', 'mankai_fb_ensure_contact_forms' );

/**
 * Checks whether an intake form post is marked as a contact form.
 *
 * @param int $form_post_id Intake form post ID.
 * @return bool Whether the post has the contact form flag.
 */
function mankai_fb_is_contact_form( $form_post_id ) {
	return (bool) get_post_meta( absint( $form_post_id ), '_mankai_contact_form', true );
}

/**
 * Returns the contact form for a mode, creating it when it is missing.
 *
 * @param string $mode Contact form mode. Empty uses the mode chosen by mankai_fb_get_contact_form_id.
 * @return array|null Form data, or null when the form cannot be created.
 */
function mankai_fb_get_contact_form( $mode = '' ) {
	$form_id = mankai_fb_get_contact_form_id( $mode );
	if ( ! $form_id ) {
		$form_id = mankai_fb_seed_contact_form( $mode );
	}
	if ( ! $form_id ) {
		return null;
	}
	return mankai_fb_get_intake_form( $form_id );
}
