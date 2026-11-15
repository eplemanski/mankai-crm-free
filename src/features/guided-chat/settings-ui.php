<?php
/**
 * Guided chat settings page (Settings > Communications > Chat assistant): what its form posts is saved here. The page
 * itself is nodes (settings-nodes.php, settings-wording-nodes.php); assets/js/guided-chat-wording.js keeps each line's
 * preview bubble in step with its text box and picks the picture.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings-allowed-html.php';

/**
 * The scripts the chat page's nodes need on a PHP page: the More menu of the picture's badge, the wording editor
 * (previews, reset, the picture and the personality dialog; its data rides on the form), the choice dialog and the
 * card slider the personalities are shown in. The browser-drawn page loads the same files (mankai_admin_portal_settings_script_files()).
 *
 * @return void
 */
function mankai_gchat_print_settings_scripts() {
	if ( ! function_exists( 'mankai_portal_print_script_file' ) ) {
		return;
	}
	mankai_portal_print_script_file( 'mankai-gchat-more-menu', 'assets/js/more-menu.js' );
	mankai_portal_print_script_file( 'mankai-guided-chat-wording', 'assets/js/guided-chat-wording.js' );
	mankai_portal_print_script_file( 'mankai-choice-dialog', 'assets/js/choice-dialog.js' );
	mankai_portal_print_script_file( 'mankai-card-slider', 'assets/js/card-slider.js' );
}

/**
 * Save what the two cards posted. The caller (mankai_conv_save_widget_settings) has checked the nonce and the
 * capability. A part the form did not post is left alone, so a stripped-down form can never clear the wording.
 *
 * @param array<string,mixed> $form Unslashed form values: `gchat` (the settings) and `gchat_wording` (the lines).
 * @return void
 */
function mankai_gchat_save_from_input( array $form ) {
	if ( isset( $form['gchat'] ) && is_array( $form['gchat'] ) ) {
		$posted = map_deep( $form['gchat'], 'sanitize_text_field' );
		$live   = ! empty( $posted['live_handoff'] );
		$topics = is_array( $posted['topics'] ?? null ) ? $posted['topics'] : array();
		// "Talk to a person" is one switch: the live row turns the handoff and its topic on and off together.
		$topics['live'] = $live;
		mankai_gchat_save_settings(
			array(
				'enabled'      => ! empty( $posted['enabled'] ),
				'topics'       => $topics,
				'reply_days'   => '' === (string) ( $posted['reply_days'] ?? '' ) ? 1 : absint( $posted['reply_days'] ),
				'live_handoff' => $live,
				'hold_minutes' => '' === (string) ( $posted['hold_minutes'] ?? '' ) ? 10 : absint( $posted['hold_minutes'] ),
				'name'         => $posted['name'] ?? '',
				'photo'        => mankai_gchat_posted_photo( $posted['photo'] ?? 0 ),
				'live_staff'   => mankai_gchat_posted_live_staff( $posted['live_staff'] ?? array() ),
				'preset'       => null !== mankai_gchat_preset( (string) ( $posted['preset'] ?? '' ) ) ? $posted['preset'] : '',
			)
		);
	}
	if ( isset( $form['gchat_wording'] ) && is_array( $form['gchat_wording'] ) ) {
		// mankai_gchat_wording_save() then keeps only known keys, one line each, within the length limit.
		mankai_gchat_wording_save( map_deep( $form['gchat_wording'], 'sanitize_textarea_field' ) );
	}
}

/**
 * The picture the form posted, kept only when it is an image in the media library that is not a client's private file.
 *
 * @param mixed $posted Attachment ID.
 * @return int Attachment ID, or 0.
 */
function mankai_gchat_posted_photo( $posted ) {
	$id = is_scalar( $posted ) ? absint( $posted ) : 0;
	return mankai_gchat_photo_usable( $id ) ? $id : 0;
}

/**
 * Who gets chat requests, as the form posted it. Everyone ticked is stored as nobody, so a person the studio adds later
 * gets requests too.
 *
 * @param mixed $posted User IDs.
 * @return int[]
 */
function mankai_gchat_posted_live_staff( $posted ) {
	$staff  = function_exists( 'mankai_conv_inbound_staff_user_ids' ) ? mankai_conv_inbound_staff_user_ids() : array();
	$picked = array_values( array_intersect( $staff, mankai_gchat_clean_ids( $posted ) ) );
	return array_diff( $staff, $picked ) ? $picked : array();
}
