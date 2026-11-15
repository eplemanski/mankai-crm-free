<?php
/**
 * Reading the answers a client posts from the questionnaire fill page.
 *
 * The handler (questionnaire-view.php) checks the form's nonce and who is answering. This file reads the
 * posted value of each question of the form, so nothing else in the request is touched, and cleans it as it
 * is read. The per-type clean-up that decides what is stored stays in mankai_fb_sanitize_submission()
 * (features/forms/domain.php); what is read here goes through the same kinds of cleaning, so it reaches that
 * function unchanged for any value a person could type.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The posted answer to each question of a form, by question id.
 *
 * @param array<int, array<string, mixed>> $fields The form's questions (mankai_fb_flatten_form_fields()).
 * @return array<string, string|array<int|string, string>> Cleaned answers; a question with no posted value is left out.
 */
function mankai_fb_qf_posted_answers( array $fields ) {
	$answers = array();
	if ( ! check_ajax_referer( 'mankai_qf_submit', 'nonce', false ) ) {
		return $answers;
	}
	foreach ( $fields as $field ) {
		$fid = $field['id'] ?? '';
		if ( '' === $fid || ! isset( $_POST[ $fid ] ) ) {
			continue;
		}
		if ( 'url' === ( $field['type'] ?? '' ) ) {
			if ( is_string( $_POST[ $fid ] ) ) {
				$answers[ $fid ] = esc_url_raw( wp_unslash( $_POST[ $fid ] ) );
			}
			continue;
		}
		$answers[ $fid ] = mankai_fb_qf_answer_shape( map_deep( wp_unslash( $_POST[ $fid ] ), 'sanitize_textarea_field' ) );
	}
	return $answers;
}

/**
 * An answer is one string, or a flat list of strings (checkboxes, uploaded file references): anything deeper is
 * dropped.
 *
 * @param mixed $value A cleaned posted value.
 * @return string|array<int|string, string>
 */
function mankai_fb_qf_answer_shape( $value ) {
	if ( ! is_array( $value ) ) {
		return (string) $value;
	}
	return array_filter( $value, 'is_string' );
}
