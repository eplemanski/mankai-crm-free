<?php
/**
 * Language: the language of one client, where it is set and saved.
 *
 * A client is a WordPress user. Their language is the `locale` field of that user, the same one WordPress's own profile
 * screen sets, and only a language there is a translation file for (choice.php) or '' (the studio's "Language for
 * clients") is ever stored. The scope (scope.php) reads it for a client's emails and PDFs and for the portal while the
 * client is logged in.
 *
 * It is set in two places, both through mankai_i18n_set_client_locale():
 * - staff, in the Account section of the client's edit screen (mankai_portal_save_user_edit_core());
 * - the client, on the portal's Account settings page (mankai_portal_handle_profile_update()), for their own user only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client a record (an invoice, a quote, a session, the session a document belongs to) is for.
 *
 * @param int $post_id Record ID.
 * @return int The client's WordPress user ID, or 0 when the record has none (a lead without an account).
 */
function mankai_i18n_record_client_id( $post_id ) {
	$post_id = absint( $post_id );
	return $post_id ? absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) : 0;
}

/**
 * What the studio's default reads as: the studio's "Language for clients", else the site's language.
 *
 * @return string A language's name.
 */
function mankai_i18n_studio_default_label() {
	$choice = mankai_i18n_choice( 'client' );
	return mankai_i18n_language_label( '' !== $choice ? $choice : (string) get_locale() );
}

/**
 * The options of a client's language: the studio's default, then every language there is a file for.
 *
 * @return array<string,string> Value => label.
 */
function mankai_i18n_client_language_options() {
	return array(
		/* translators: %s: the name of the language the studio writes to its clients in, such as Deutsch. */
		'' => sprintf( __( 'Studio default (%s)', 'mankai-crm' ), mankai_i18n_studio_default_label() ),
	) + mankai_i18n_choices();
}

/**
 * The <option> tags of a client's language select.
 *
 * @param int $user_id The client.
 * @return string Escaped markup.
 */
function mankai_i18n_client_language_options_html( $user_id ) {
	$current = mankai_i18n_client_locale( $user_id );
	$html    = '';
	foreach ( mankai_i18n_client_language_options() as $value => $label ) {
		$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $html;
}

/**
 * Store a client's language.
 *
 * @param int   $user_id The client's WordPress user ID.
 * @param mixed $posted  The chosen value: a listed locale, or '' for the studio's default. Anything else is stored as ''.
 * @return string What is stored now.
 */
function mankai_i18n_set_client_locale( $user_id, $posted ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}
	$locale = mankai_i18n_clean_choice( $posted );
	if ( '' === $locale ) {
		delete_user_meta( $user_id, 'locale' );
	} else {
		update_user_meta( $user_id, 'locale', $locale );
	}
	return $locale;
}

/**
 * Staff saving a client's language from the edit screen's form.
 *
 * Runs inside mankai_portal_save_user_edit_core(), whose callers have checked the nonce; the capability is checked again here.
 *
 * @param int $user_id The client being edited.
 * @return bool True (the save as a whole succeeded; a refused language is simply not stored).
 */
function mankai_i18n_save_client_language_from_post( $user_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller of mankai_portal_save_user_edit_core() verifies a nonce first.
	if ( isset( $_POST['cp_user_language'] ) && current_user_can( 'manage_options' ) ) {
		mankai_i18n_set_client_locale( $user_id, sanitize_text_field( wp_unslash( $_POST['cp_user_language'] ) ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	return true;
}

/**
 * A client saving their own language from the portal's Account settings page.
 *
 * Runs inside mankai_portal_handle_profile_update() after its nonce check. It never reads a user ID from the request:
 * only the logged-in client's own user can change.
 *
 * @return void
 */
function mankai_i18n_save_own_language_from_post() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- mankai_portal_handle_profile_update() verifies the nonce first.
	if ( isset( $_POST['language'] ) && is_user_logged_in() ) {
		mankai_i18n_set_client_locale( get_current_user_id(), sanitize_text_field( wp_unslash( $_POST['language'] ) ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * The Language field of the client portal's Account settings page.
 *
 * @param int $user_id The logged-in client.
 * @return string Escaped markup.
 */
function mankai_i18n_portal_language_field( $user_id ) {
	return '<div class="cp-as-field"><label for="cp-set-lang">' . esc_html__( 'Language', 'mankai-crm' ) . '</label>'
		. '<select id="cp-set-lang" name="language">' . mankai_i18n_client_language_options_html( $user_id ) . '</select></div>';
}
