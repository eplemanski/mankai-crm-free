<?php
/**
 * Empty-slot chooser: block time vs new session/appointment.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What would you like to do? on the shared choice dialog (src/shell/choice-dialog.php): a card to book a
 * session or appointment, a card to block the time. The calendar script (assets/js/cp-cal-page.js) opens it
 * for the clicked slot and writes that slot's date and time into the line under the question.
 *
 * @param bool $sessions_on Whether the Sessions module is on.
 * @return void
 */
function mankai_cal_render_slot_choice_modal( $sessions_on = true ) {
	$sessions_on   = (bool) $sessions_on;
	$session_title = $sessions_on
		? __( 'Create a new session', 'mankai-crm' )
		: __( 'Create a new appointment', 'mankai-crm' );
	$session_text  = $sessions_on
		? __( 'Book a client on this date and walk them through the session.', 'mankai-crm' )
		: __( 'Schedule someone on this date and time.', 'mankai-crm' );
	$default_line  = __( 'Choose what to do with this slot.', 'mankai-crm' );

	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-cal-slot-choice',
			'label' => __( 'What would you like to do?', 'mankai-crm' ),
			'panes' => array(
				'pick' => array(
					'title' => __( 'What would you like to do?', 'mankai-crm' ),
					'lede'  => static function () use ( $default_line ) {
						echo '<span id="cp-cal-slot-choice-sub" data-default="' . esc_attr( $default_line ) . '">' . esc_html( $default_line ) . '</span>';
					},
					'cards' => array(
						array(
							'title'  => $session_title,
							'text'   => $session_text,
							'illust' => 'session-booked',
							'tone'   => 'sand',
							'attrs'  => array( 'data-cp-cal-slot-choice' => 'session' ),
						),
						array(
							'title'  => __( 'Block time', 'mankai-crm' ),
							'text'   => __( 'Hold this slot so it stays off the book.', 'mankai-crm' ),
							'illust' => 'good-evening',
							'tone'   => 'sky',
							'attrs'  => array( 'data-cp-cal-slot-choice' => 'block' ),
						),
					),
				),
			),
		)
	);
}
