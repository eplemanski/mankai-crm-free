<?php
/**
 * One email on the legacy Email Events screen: an accordion with the fields on the left and the live
 * preview on the right.
 *
 * The pieces print in the order the screen has always printed them. The screen
 * (legacy-screen.php) prints one accordion for each email.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints one email's accordion: the on/off status, the content and sender fields (the add-on email customizer's), the merge tags, the buttons and the preview.
 *
 * @param string               $event_key    Event key.
 * @param array<string, mixed> $def          The event definition.
 * @param array<string, mixed> $event_cfg    The event's saved config.
 * @param string               $field_prefix The form field name prefix.
 * @param bool                 $is_wp        Whether this is a WordPress email (it has no next steps or sender overrides).
 * @return void
 */
function mankai_portal_email_events_render_accordion( $event_key, $def, $event_cfg, $field_prefix, $is_wp = false ) {
	$label   = (string) ( $def['label'] ?? $event_key );
	$to_note = (string) ( $def['to_note'] ?? '' );
	$tags    = isset( $def['merge_tags'] ) && is_array( $def['merge_tags'] ) ? $def['merge_tags'] : array();
	$is_on   = ! empty( $event_cfg['enabled'] );

	$ek = (string) $event_key;
	$fp = (string) $field_prefix;

	mankai_portal_email_events_render_accordion_open( $event_key, $ek, $label, $is_on );
	mankai_portal_email_events_render_status_field( $event_cfg, $ek, $fp, $is_on );

	/**
	 * Prints the email's content and sender fields (subject, greeting, message, detail rows, next steps, button,
	 * closing note, sender overrides). The add-on email customizer answers it; without it the screen shows the
	 * switch and the preview, and a save keeps every saved email as it is.
	 *
	 * @param array<string, mixed> $event_cfg The event's saved config.
	 * @param string               $ek        The event key as a string.
	 * @param string               $fp        The form field name prefix.
	 * @param bool                 $is_wp     Whether this is a WordPress email (it has no next steps or sender overrides).
	 */
	do_action( 'mankai_portal_email_events_accordion_fields', $event_cfg, $ek, $fp, $is_wp );

	mankai_portal_email_events_render_note_and_tags( $to_note, $tags );
	mankai_portal_email_events_render_actions( $is_wp, $ek );
	mankai_portal_email_events_render_preview_column( $ek );
}

/**
 * Prints the top of an accordion: the header with the on/off badge and the opening of the fields column.
 *
 * @param string $event_key Event key.
 * @param string $ek        The event key as a string.
 * @param string $label     The event label.
 * @param bool   $is_on     Whether the email is on.
 * @return void
 */
function mankai_portal_email_events_render_accordion_open( $event_key, $ek, $label, $is_on ) {
	$badge_cls = $is_on ? 'cp-ee-accordion__badge--on' : 'cp-ee-accordion__badge--off';
	$badge_txt = $is_on ? 'ON' : 'OFF';

	$acc_body_id = 'ee-acc-body-' . $ek;
	echo '<div class="cp-ee-accordion" data-ee-key="' . esc_attr( $ek ) . '">';
	echo '<div class="cp-ee-accordion__header" role="button" tabindex="0" aria-expanded="false" aria-controls="' . esc_attr( $acc_body_id ) . '">';
	echo '<div class="cp-ee-accordion__title">' . esc_html( $label ) . ' <code>' . esc_html( $event_key ) . '</code> <span class="cp-ee-accordion__badge ' . esc_attr( $badge_cls ) . '">' . esc_html( $badge_txt ) . '</span></div>';
	echo '<span class="cp-ee-accordion__arrow dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>';
	echo '</div>';
	echo '<div class="cp-ee-accordion__body" id="' . esc_attr( $acc_body_id ) . '">';

	echo '<div class="cp-ee-editor-layout">';

	// ── LEFT: Fields ──────────────────────────────────────────────
	echo '<div class="cp-ee-fields">';
}

/**
 * Prints the status switch: whether this email is sent when it is triggered.
 *
 * @param array<string, mixed> $event_cfg The event's saved config.
 * @param string               $ek        The event key as a string.
 * @param string               $fp        The form field name prefix.
 * @param bool                 $is_on     Whether the email is on.
 * @return void
 */
function mankai_portal_email_events_render_status_field( $event_cfg, $ek, $fp, $is_on ) {
	// Enabled
	echo '<div class="cp-ee-field-group">';
	echo '<label class="cp-ee-field-label">' . esc_html__( 'Status', 'mankai-crm' ) . '</label>';
	echo '<label><input type="hidden" name="' . esc_attr( $fp ) . '[' . esc_attr( $ek ) . '][enabled]" value="0" /><input type="checkbox" name="' . esc_attr( $fp ) . '[' . esc_attr( $ek ) . '][enabled]" value="1" class="cp-ee-preview-trigger" ' . checked( $is_on, true, false ) . ' /> ' . esc_html__( 'Send this event when triggered', 'mankai-crm' ) . '</label>';
	echo '</div>';
}

/**
 * Prints the recipient note and the list of merge tags.
 *
 * @param string   $to_note Who the email goes to, in words.
 * @param string[] $tags    The merge tags the email can use.
 * @return void
 */
function mankai_portal_email_events_render_note_and_tags( $to_note, $tags ) {
	// To recipient note
	if ( $to_note ) {
		echo '<p class="cp-ee-to-note">' . esc_html( $to_note ) . '</p>';
	}

	// Merge tags
	if ( ! empty( $tags ) ) {
		echo '<div class="cp-ee-tags"><strong>' . esc_html__( 'Available merge tags', 'mankai-crm' ) . '</strong>';
		foreach ( $tags as $tag ) {
			$tag_key  = (string) $tag;
			$tag_desc = function_exists( 'mankai_portal_email_events_merge_tag_description' )
				? mankai_portal_email_events_merge_tag_description( $tag_key )
				: '';
			echo '<code data-tag="{{' . esc_attr( $tag_key ) . '}}"';
			if ( '' !== $tag_desc ) {
				echo ' title="' . esc_attr( $tag_desc ) . '"';
			}
			echo '>{{' . esc_html( $tag_key ) . '}}';
			if ( '' !== $tag_desc ) {
				echo ' <span class="cp-ee-tag-desc">' . esc_html( $tag_desc ) . '</span>';
			}
			echo '</code>';
		}
		echo '</div>';
	}
}

/**
 * Prints the save and "save + send test" buttons.
 *
 * @param bool   $is_wp Whether this is a WordPress email.
 * @param string $ek    The event key as a string.
 * @return void
 */
function mankai_portal_email_events_render_actions( $is_wp, $ek ) {
	// Actions
	$test_name = $is_wp ? 'cp_portal_test_wp_event' : 'cp_portal_test_event';
	echo '<div class="cp-ee-actions">';
	echo '<button class="button crm-btn crm-btn--success" type="submit">' . esc_html__( 'Save all settings', 'mankai-crm' ) . '</button>';
	echo '<button class="button crm-btn crm-btn--secondary" type="submit" name="' . esc_attr( $test_name ) . '" value="' . esc_attr( $ek ) . '">' . esc_html__( 'Save + send test', 'mankai-crm' ) . '</button>';
	echo '<span class="cp-ee-actions__hint">' . esc_html__( 'Sends sample data to Admin Test Email.', 'mankai-crm' ) . '</span>';
	echo '</div>';
}

/**
 * Prints the live preview column and closes the accordion.
 *
 * @param string $ek The event key as a string.
 * @return void
 */
function mankai_portal_email_events_render_preview_column( $ek ) {
	echo '</div>'; // end .cp-ee-fields

	// ── RIGHT: Preview ────────────────────────────────────────────
	echo '<div class="cp-ee-preview-col">';
	echo '<p class="cp-ee-preview-label">' . esc_html__( 'Live preview', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-ee-preview-iframe-wrap">';
	echo '<iframe class="cp-ee-preview-iframe" id="ee-preview-' . esc_attr( $ek ) . '" title="' . esc_attr__( 'Email preview', 'mankai-crm' ) . '"></iframe>';
	echo '</div>';
	echo '</div>';

	echo '</div>'; // end .cp-ee-editor-layout

	echo '</div>'; // body
	echo '</div>'; // accordion
}
