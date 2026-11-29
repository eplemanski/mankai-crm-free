<?php
/**
 * The client questionnaire page's show / hide rules and Hidden Field questions.
 *
 * A question with show / hide rules (built in the form builder; the rules keep working without the
 * add-on that built them) is shown only while they match the answers given. The page marks each such question with its
 * rules for assets/js/portal-questionnaire-fill.js, which hides it and turns its inputs off, so it is
 * neither required nor sent while hidden. On submit the server does not trust that: it fills each Hidden
 * Field question with the value the studio set and drops answers to questions whose rules do not match,
 * using the same rule check as the submission's validation (mankai_fb_evaluate_conditions()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One question's markup on the client questionnaire page: the field, carrying its show / hide rules when it
 * has any, or for a Hidden Field question the value the studio set.
 *
 * @param array $field Form field definition.
 * @return string
 */
function mankai_fb_qf_field_markup( $field ) {
	$field = is_array( $field ) ? $field : array();
	$id    = sanitize_key( (string) ( $field['id'] ?? '' ) );
	if ( 'hidden' === ( $field['type'] ?? '' ) ) {
		return '' === $id ? '' : '<input type="hidden" name="' . esc_attr( $id ) . '" value="' . esc_attr( sanitize_text_field( (string) ( $field['default'] ?? '' ) ) ) . '" />';
	}
	$html  = mankai_fb_render_fill_field( $field );
	$rules = mankai_fb_qf_field_rules( $field );
	if ( '' === $html || '' === $id || array() === $rules['rules'] ) {
		return $html;
	}
	$attrs = ' data-qf-field="' . esc_attr( $id ) . '" data-qf-conds="' . esc_attr( (string) wp_json_encode( $rules ) ) . '" hidden';
	return (string) preg_replace( '/^(\s*<[a-z][a-z0-9]*)/i', '$1' . $attrs, $html, 1 );
}

/**
 * A question's show / hide rules in the shape the page script reads: match_type and the rules.
 *
 * @param array $field Form field definition.
 * @return array{match_type:string, rules:array<int, array{field_id:string, operator:string, value:string}>}
 */
function mankai_fb_qf_field_rules( array $field ) {
	$conds = isset( $field['conditions'] ) && is_array( $field['conditions'] ) ? $field['conditions'] : array();
	$rules = array();
	foreach ( (array) ( $conds['rules'] ?? array() ) as $rule ) {
		if ( ! is_array( $rule ) || '' === sanitize_key( (string) ( $rule['field_id'] ?? '' ) ) ) {
			continue;
		}
		$value   = $rule['value'] ?? '';
		$rules[] = array(
			'field_id' => sanitize_key( (string) $rule['field_id'] ),
			'operator' => sanitize_key( (string) ( $rule['operator'] ?? 'equals' ) ),
			'value'    => is_array( $value ) ? implode( ',', array_map( 'strval', $value ) ) : (string) $value,
		);
	}
	return array(
		'match_type' => 'any' === ( $conds['match_type'] ?? 'all' ) ? 'any' : 'all',
		'rules'      => $rules,
	);
}

/**
 * The answers a submission keeps: each Hidden Field question gets the value the studio set, and a question
 * whose show / hide rules do not match the answers is dropped. Questions are taken in form order, so a rule
 * reads the earlier answers as they were kept.
 *
 * @param array $form       Form schema.
 * @param array $raw_values Submitted values keyed by field id.
 * @return array
 */
function mankai_fb_qf_answers_by_rules( array $form, array $raw_values ) {
	foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
		$fid = (string) ( $field['id'] ?? '' );
		if ( '' === $fid ) {
			continue;
		}
		if ( 'hidden' === ( $field['type'] ?? '' ) ) {
			$raw_values[ $fid ] = (string) ( $field['default'] ?? '' );
		}
		$conds = isset( $field['conditions'] ) && is_array( $field['conditions'] ) ? $field['conditions'] : array();
		if ( ! empty( $conds['rules'] ) && ! mankai_fb_evaluate_conditions( $conds, $raw_values ) ) {
			unset( $raw_values[ $fid ] );
		}
	}
	return $raw_values;
}
