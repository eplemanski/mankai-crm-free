<?php
/**
 * Guided chat data layer: how booking works, read from the studio's session type settings.
 *
 * Every step is a fact the studio already set (deposit or pay in full, contract, questionnaire, payment plan,
 * notice, change policy, delivery time). A step no session type has is left out. Steps that are true for every
 * bookable type are said once; steps that differ are said once per group of types, so a new session type never
 * needs new wording.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most different versions of one fact (for example the change policy) the chat tells before it leaves the fact to the booking page. */
if ( ! defined( 'MANKAI_GCHAT_MAX_STEP_VARIANTS' ) ) {
	define( 'MANKAI_GCHAT_MAX_STEP_VARIANTS', 3 );
}

/**
 * The booking facts of one session type: wording line key => placeholders. A type without a fact has no entry.
 *
 * @param array<string,mixed> $st Session type row.
 * @return array<string,array<string,string>>
 */
function mankai_gchat_type_facts( array $st ) {
	$facts   = array();
	$deposit = function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ? (float) mankai_portal_session_type_get_deposit_at_booking( $st ) : 0.0;
	$price   = (float) preg_replace( '/[^0-9.]/', '', (string) ( $st['base_price'] ?? '0' ) );
	if ( $price > 0 && $deposit < 0 ) {
		$facts['how_pay_full'] = array();
	} elseif ( $price > 0 && $deposit > 0 && function_exists( 'mankai_fb_booking_picker_price_label' ) ) {
		$facts['how_pay_deposit'] = array( 'amount' => mankai_fb_booking_picker_price_label( $deposit ) );
	}
	if ( mankai_gchat_type_has_contract( $st ) ) {
		$facts['how_contract'] = array();
	}
	if ( mankai_gchat_type_has_questionnaire( $st ) ) {
		$facts['how_questionnaire'] = array();
	}
	if ( '' !== (string) ( $st['default_payment_plan_preset'] ?? '' ) ) {
		$facts['how_plan'] = array();
	}
	$notice = absint( $st['booking_notice_days'] ?? 0 );
	if ( $notice > 0 && function_exists( 'mankai_fb_booking_app_faq_duration_label' ) ) {
		$facts['how_notice'] = array( 'notice' => mankai_fb_booking_app_faq_duration_label( $notice ) );
	}
	$policy = mankai_gchat_changes_policy( $st );
	if ( '' !== $policy ) {
		$facts['how_changes'] = array( 'policy' => $policy );
	}
	$delivery = absint( $st['turnaround_days'] ?? 0 );
	if ( $delivery > 0 && function_exists( 'mankai_fb_booking_app_faq_duration_label' ) ) {
		$facts['how_delivery'] = array( 'delivery' => mankai_fb_booking_app_faq_duration_label( $delivery ) );
	}
	return $facts;
}

/**
 * Whether booking this type has a contract step: a contract with text is attached to it.
 *
 * The "contract required" switch alone adds no step (nothing would be shown to sign), so the chat does not
 * promise one; the booking page decides by the attached contract in the same way.
 *
 * @param array<string,mixed> $st Session type row.
 * @return bool
 */
function mankai_gchat_type_has_contract( array $st ) {
	$template_id = trim( (string) ( $st['preset_contract_template_id'] ?? '' ) );
	if ( '' === $template_id || ! function_exists( 'mankai_portal_doc_get_template' ) ) {
		return false;
	}
	$template = mankai_portal_doc_get_template( $template_id );
	return is_array( $template ) && '' !== trim( (string) ( $template['body'] ?? '' ) );
}

/**
 * Whether booking this type has a questionnaire step: a saved questionnaire with at least one question to answer.
 *
 * The "questionnaire required" switch alone adds no step, so the chat does not promise one.
 *
 * @param array<string,mixed> $st Session type row.
 * @return bool
 */
function mankai_gchat_type_has_questionnaire( array $st ) {
	$form = $st['questionnaire_form'] ?? null;
	if ( ! is_array( $form ) || empty( $form['form_id'] ) || ! function_exists( 'mankai_fb_form_fillable_field_count' ) ) {
		return false;
	}
	return mankai_fb_form_fillable_field_count( $form ) > 0;
}

/**
 * What the studio says about changing or cancelling a session of this type.
 *
 * The type's own cancellation text. A paid module that lets clients move or cancel online adds its own summary
 * through the filter.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string One line of plain text, empty when there is none.
 */
function mankai_gchat_changes_policy( array $st ) {
	$text = trim( (string) preg_replace( '/\s+/', ' ', (string) ( $st['cancellation_policy'] ?? '' ) ) );
	/**
	 * Filters the change and cancel policy the guided chat tells a visitor.
	 *
	 * @param string              $text The type's cancellation policy text.
	 * @param array<string,mixed> $st   Session type row.
	 */
	$text = (string) apply_filters( 'mankai_gchat_changes_policy', $text, $st );
	$text = sanitize_text_field( $text );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
}

/**
 * The booking steps, as lines the assistant says.
 *
 * @return string[] Empty when there is no bookable session type.
 */
function mankai_gchat_booking_steps() {
	$types = mankai_gchat_bookable_types();
	if ( ! $types ) {
		return array();
	}
	$groups = array();
	foreach ( $types as $st ) {
		foreach ( mankai_gchat_type_facts( $st ) as $line => $vars ) {
			$id = $line . '|' . wp_json_encode( $vars );
			if ( ! isset( $groups[ $id ] ) ) {
				$groups[ $id ] = array(
					'line'  => $line,
					'vars'  => $vars,
					'names' => array(),
				);
			}
			$groups[ $id ]['names'][] = mankai_gchat_type_name( $st );
		}
	}
	$steps = array( mankai_gchat_say( 'how_choose' ) );
	foreach ( mankai_gchat_booking_step_order() as $line ) {
		$of_line = array_filter(
			$groups,
			static function ( $group ) use ( $line ) {
				return $group['line'] === $line;
			}
		);
		// A fact that is different for most session types is too long to tell in a chat; the booking page has it per session.
		if ( count( $of_line ) > MANKAI_GCHAT_MAX_STEP_VARIANTS ) {
			continue;
		}
		foreach ( $of_line as $group ) {
			$steps[] = mankai_gchat_step_text( $group, count( $types ) );
		}
	}
	return array_values( array_filter( $steps ) );
}

/**
 * One step as a sentence, with the session types it applies to when it is not all of them.
 *
 * @param array{line:string,vars:array<string,string>,names:string[]} $group Facts shared by some session types.
 * @param int                                                         $total Number of bookable session types.
 * @return string
 */
function mankai_gchat_step_text( array $group, $total ) {
	$text  = mankai_gchat_say( $group['line'], $group['vars'] );
	$names = array_values( array_unique( $group['names'] ) );
	if ( count( $names ) >= $total ) {
		return $text;
	}
	if ( count( $names ) > 3 ) {
		$names = array( count( $names ) * 2 >= $total ? __( 'Most sessions', 'mankai-crm' ) : __( 'Some sessions', 'mankai-crm' ) );
	}
	/* translators: 1: session type names, 2: the sentence that applies to them. */
	return sprintf( __( '%1$s: %2$s', 'mankai-crm' ), implode( ', ', $names ), $text );
}

/**
 * The order the steps are told in.
 *
 * @return string[] Wording line keys.
 */
function mankai_gchat_booking_step_order() {
	return array( 'how_pay_full', 'how_pay_deposit', 'how_contract', 'how_questionnaire', 'how_plan', 'how_notice', 'how_changes', 'how_delivery' );
}
