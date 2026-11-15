<?php
/**
 * Staff Messages "Add a task" dialog: the actions it offers and its three steps.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the actions the dialog offers: the session's available ones, or the types this client has something to do for.
 *
 * @param int  $conversation_id Conversation ID.
 * @param int  $session_id      Session the dialog is bound to, or 0.
 * @param bool $session_mode    Whether the dialog is bound to a session.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_card_composer_actions( $conversation_id, $session_id, $session_mode ) {
	$actions = array();
	if ( $session_mode && function_exists( 'mankai_conv_card_staff_available_actions' ) ) {
		$actions = mankai_conv_card_staff_available_actions( $conversation_id, $session_id );
	} elseif ( function_exists( 'mankai_conv_card_action_types' ) ) {
		foreach ( mankai_conv_card_action_types() as $type ) {
			// Only offer what this person actually has something to do for: no
			// "Sign contract" when there is no unsigned contract, no "Pay" with
			// nothing owed. Custom requests need no object, so they always fit.
			if ( 'custom' !== $type && function_exists( 'mankai_conv_card_staff_objects' ) ) {
				$usable = false;
				foreach ( (array) mankai_conv_card_staff_objects( $conversation_id, $type, 0 ) as $object ) {
					if ( is_array( $object ) && ( ! array_key_exists( 'usable', $object ) || ! empty( $object['usable'] ) ) ) {
						$usable = true;
						break;
					}
				}
				if ( ! $usable ) {
					continue;
				}
			}
			$actions[] = array(
				'type'    => $type,
				'label'   => 'custom' === $type
					? __( 'Custom task', 'mankai-crm' )
					: mankai_conv_card_cta_label( array( 'action_type' => $type ) ),
				'objects' => array(),
			);
		}
	}

	return $actions;
}

/**
 * Echoes the dialog body and footer for when there is nothing to ask the client for.
 *
 * @param bool $session_mode Whether the dialog is bound to a session.
 * @return void
 */
function mankai_conv_staff_card_composer_echo_empty( $session_mode ) {
	echo '<div class="cp-conv-card-modal__empty" data-cp-card-empty>';
	if ( $session_mode ) {
		echo '<p class="cp-conv-card-modal__empty-title">' . esc_html__( 'No actions available for this session', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-conv-card-modal__empty-text">' . esc_html__( 'There’s nothing the client can do on this session right now.', 'mankai-crm' ) . '</p>';
	} else {
		echo '<p class="cp-conv-card-modal__empty-title">' . esc_html__( 'Nothing to ask for right now', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-conv-card-modal__empty-text">' . esc_html__( 'This client has no contract to sign, balance to pay, or form to fill in at the moment.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
	echo '</div>';
	echo '<div class="cp-shell-popup__footer">';
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-card-cancel>' . esc_html__( 'Close', 'mankai-crm' ) . '</button>';
	echo '</div></div></div>';
}

/**
 * Echoes step 1 of the dialog: choose an action.
 *
 * @param array<int, array<string, mixed>> $actions Actions offered.
 * @return void
 */
function mankai_conv_staff_card_composer_echo_step_choose( $actions ) {
	echo '<section class="cp-conv-card-modal__step is-open" data-cp-card-step="1">';
	echo '<header class="cp-conv-card-modal__step-head">';
	echo '<h4 class="cp-conv-card-modal__step-title">' . esc_html__( 'Choose an action', 'mankai-crm' ) . '</h4>';
	echo '<p class="cp-conv-card-modal__step-summary" data-cp-card-step-summary="1" hidden></p>';
	echo '<button type="button" class="cp-conv-card-modal__step-edit" data-cp-card-edit-step="1" hidden>' . esc_html__( 'Change', 'mankai-crm' ) . '</button>';
	echo '</header>';
	echo '<div class="cp-conv-card-modal__step-body">';
	echo '<fieldset class="cp-conv-card-modal__choices">';
	echo '<legend class="screen-reader-text">' . esc_html__( 'Choose an action', 'mankai-crm' ) . '</legend>';
	echo '<div class="cp-conv-card-modal__choice-list" data-cp-card-types role="radiogroup" aria-label="' . esc_attr__( 'Choose an action', 'mankai-crm' ) . '">';
	foreach ( $actions as $action ) {
		if ( ! is_array( $action ) || '' === (string) ( $action['type'] ?? '' ) ) {
			continue;
		}
		$type    = sanitize_key( (string) $action['type'] );
		$label   = (string) ( $action['label'] ?? $type );
		$payload = function_exists( 'wp_json_encode' )
			? wp_json_encode( isset( $action['objects'] ) && is_array( $action['objects'] ) ? $action['objects'] : array() )
			: '[]';
		echo '<label class="cp-conv-card-modal__choice">';
		echo '<input type="radio" name="cp-card-type" value="' . esc_attr( $type ) . '" data-objects="' . esc_attr( (string) $payload ) . '" />';
		echo '<span class="cp-conv-card-modal__choice-ui"><span class="cp-conv-card-modal__choice-dot" aria-hidden="true"></span><span class="cp-conv-card-modal__choice-label">' . esc_html( $label ) . '</span></span>';
		echo '</label>';
	}
	echo '</div></fieldset>';
	echo '</div></section>';
}

/**
 * Echoes step 2 of the dialog: what the task is for.
 *
 * @param bool $session_mode Whether the dialog is bound to a session.
 * @return void
 */
function mankai_conv_staff_card_composer_echo_step_object( $session_mode ) {
	echo '<section class="cp-conv-card-modal__step" data-cp-card-step="2" hidden>';
	echo '<header class="cp-conv-card-modal__step-head">';
	echo '<h4 class="cp-conv-card-modal__step-title" data-cp-card-step2-title>' . esc_html__( 'What is it for?', 'mankai-crm' ) . '</h4>';
	echo '<p class="cp-conv-card-modal__step-summary" data-cp-card-step-summary="2" hidden></p>';
	echo '<button type="button" class="cp-conv-card-modal__step-edit" data-cp-card-edit-step="2" hidden>' . esc_html__( 'Change', 'mankai-crm' ) . '</button>';
	echo '</header>';
	echo '<div class="cp-conv-card-modal__step-body">';
	if ( ! $session_mode ) {
		echo '<label class="cp-conv-card-modal__field cp-conv-card-modal__field--wide">' . esc_html__( 'Choose from this client’s jobs and documents', 'mankai-crm' );
		echo '<select data-cp-card-object disabled><option value="">' . esc_html__( 'Choose one…', 'mankai-crm' ) . '</option></select></label>';
		echo '<label class="cp-conv-card-modal__field cp-conv-card-modal__field--wide" data-cp-card-milestone-wrap hidden>' . esc_html__( 'Choose which milestone invoice', 'mankai-crm' );
		echo '<select data-cp-card-milestone><option value="">' . esc_html__( 'Choose which milestone invoice…', 'mankai-crm' ) . '</option></select></label>';
	} else {
		echo '<input type="hidden" data-cp-card-object value="" />';
		echo '<fieldset class="cp-conv-card-modal__choices" data-cp-card-invoice-wrap hidden>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Which invoice do you want to pay?', 'mankai-crm' ) . '</legend>';
		echo '<div class="cp-conv-card-modal__choice-list" data-cp-card-invoices role="radiogroup" aria-label="' . esc_attr__( 'Which invoice do you want to pay?', 'mankai-crm' ) . '"></div>';
		echo '</fieldset>';
	}
	echo '<label class="cp-conv-card-modal__field cp-conv-card-modal__field--wide" data-cp-card-url-wrap hidden>' . esc_html__( 'Destination URL', 'mankai-crm' );
	echo '<input type="url" data-cp-card-url placeholder="https://…" /></label>';
	echo '</div></section>';
}

/**
 * Echoes step 3 of the dialog: the title, the note, the due date and whether to email the client.
 *
 * @return void
 */
function mankai_conv_staff_card_composer_echo_step_note() {
	echo '<section class="cp-conv-card-modal__step" data-cp-card-step="3" hidden>';
	echo '<header class="cp-conv-card-modal__step-head">';
	echo '<h4 class="cp-conv-card-modal__step-title">' . esc_html__( 'Note & email', 'mankai-crm' ) . '</h4>';
	echo '</header>';
	echo '<div class="cp-conv-card-modal__step-body">';
	echo '<label class="cp-conv-card-modal__field cp-conv-card-modal__field--wide">' . esc_html__( 'Title', 'mankai-crm' );
	echo '<input type="text" data-cp-card-title maxlength="255" placeholder="' . esc_attr__( 'What should the client do?', 'mankai-crm' ) . '" /></label>';
	echo '<label class="cp-conv-card-modal__note">';
	echo '<span class="cp-conv-card-modal__note-label">';
	echo esc_html__( 'Add a note', 'mankai-crm' );
	echo '<em>' . esc_html__( 'optional', 'mankai-crm' ) . '</em>';
	echo '</span>';
	echo '<textarea data-cp-card-body rows="2" placeholder="' . esc_attr__( 'A short note the client will see on the card…', 'mankai-crm' ) . '"></textarea>';
	echo '</label>';

	echo '<label class="cp-conv-card-modal__due">' . esc_html__( 'Due date', 'mankai-crm' );
	echo '<em>' . esc_html__( 'optional', 'mankai-crm' ) . '</em>';
	echo '<input type="date" data-cp-card-due /></label>';

	echo '<fieldset class="cp-conv-card-modal__choices cp-conv-card-modal__choices--notify">';
	echo '<legend>' . esc_html__( 'Do you want to email the client?', 'mankai-crm' ) . '</legend>';
	echo '<div class="cp-conv-card-modal__choice-list" data-cp-card-notify-list role="radiogroup" aria-label="' . esc_attr__( 'Do you want to email the client?', 'mankai-crm' ) . '">';
	$notify_opts = array(
		'now'    => __( 'Yes, email them now', 'mankai-crm' ),
		'bundle' => __( 'Send it with the next bundle', 'mankai-crm' ),
		'none'   => __( 'No, don’t email them', 'mankai-crm' ),
	);
	foreach ( $notify_opts as $value => $label ) {
		echo '<label class="cp-conv-card-modal__choice">';
		echo '<input type="radio" name="cp-card-notify" value="' . esc_attr( $value ) . '"' . ( 'now' === $value ? ' checked' : '' ) . ' />';
		echo '<span class="cp-conv-card-modal__choice-ui"><span class="cp-conv-card-modal__choice-dot" aria-hidden="true"></span><span class="cp-conv-card-modal__choice-label">' . esc_html( $label ) . '</span></span>';
		echo '</label>';
	}
	echo '</div></fieldset>';
	echo '</div></section>';
}
