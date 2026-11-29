<?php
/**
 * The stock words of a form follow the language a client reads.
 *
 * A form saved in English keeps its stock wording ("Submit", "Full Name") for good. Where that wording is still exactly the
 * English stock text, it is read as the stock text of the language now in force; wording the studio changed is not touched.
 * Nothing is written back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which keys of a form hold stock words.
 *
 * @return string[]
 */
function mankai_fb_stock_word_keys() {
	return array( 'label', 'placeholder', 'button_text', 'confirmation_msg', 'payment_label' );
}

/**
 * A form's stock words with the English ones swapped for the current language's.
 *
 * Walks the form as saved, the same form built in English and built in the current language side by side; where the saved
 * word is the English one it takes the current language's.
 *
 * @param mixed $saved   The saved form (or part of it).
 * @param mixed $english The stock form in English.
 * @param mixed $current The stock form in the current language.
 * @return mixed The saved form with its stock words in the current language.
 */
function mankai_fb_follow_stock_words( $saved, $english, $current ) {
	if ( ! is_array( $saved ) || ! is_array( $english ) || ! is_array( $current ) ) {
		return $saved;
	}
	foreach ( $saved as $key => $value ) {
		if ( ! array_key_exists( $key, $english ) || ! array_key_exists( $key, $current ) ) {
			continue;
		}
		if ( is_array( $value ) ) {
			$saved[ $key ] = mankai_fb_follow_stock_words( $value, $english[ $key ], $current[ $key ] );
		} elseif ( is_string( $value ) && is_string( $english[ $key ] ) && is_string( $current[ $key ] ) && in_array( (string) $key, mankai_fb_stock_word_keys(), true ) && $value === $english[ $key ] ) {
			$saved[ $key ] = $current[ $key ];
		}
	}
	return $saved;
}

/**
 * A form as a reader in the current language sees it: the stock wording the studio never changed, in their language.
 *
 * @param array<string,mixed> $form A form from mankai_fb_get_intake_form().
 * @return array<string,mixed>
 */
function mankai_fb_follow_stock_language( $form ) {
	if ( ! is_array( $form ) || ! function_exists( 'mankai_i18n_in_english' ) || ! function_exists( 'mankai_portal_email_events_stock_language_is_english' ) || mankai_portal_email_events_stock_language_is_english() ) {
		return $form;
	}
	$english_settings = mankai_i18n_in_english( 'mankai_fb_default_form_settings' );
	$form['settings'] = mankai_fb_follow_stock_words( $form['settings'] ?? array(), $english_settings, mankai_fb_default_form_settings() );
	$post_id          = (int) ( $form['_post_id'] ?? 0 );
	if ( $post_id && mankai_fb_is_contact_form( $post_id ) ) {
		$mode             = (string) get_post_meta( $post_id, '_mankai_contact_form_mode', true );
		$mode             = '' !== $mode ? $mode : 'photographer';
		$english_form     = mankai_i18n_in_english(
			static function () use ( $mode ) {
				return mankai_fb_build_contact_form_data( $mode );
			}
		);
		$current_form     = mankai_fb_build_contact_form_data( $mode );
		$form['steps']    = mankai_fb_follow_stock_words( $form['steps'] ?? array(), $english_form['steps'], $current_form['steps'] );
		$form['settings'] = mankai_fb_follow_stock_words( $form['settings'], $english_form['settings'], $current_form['settings'] );
	}
	return $form;
}
