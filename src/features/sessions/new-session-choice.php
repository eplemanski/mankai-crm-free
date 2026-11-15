<?php
/**
 * What "+ Session" on the Sessions page asks: a session for a client (the New session wizard, what the button
 * opened before) or a session type (the session type editor on a new type, the same address the Session types page's
 * add button opens).
 *
 * Built on the shared choice dialog (src/shell/choice-dialog.php), the one the galleries' New gallery asks with. The
 * client card keeps the wizard's own opener (data-cp-open-quick-session, assets/js/sessions-quick-hub.js) and closes
 * the dialog; the session type card is a link. The phone app has no session type editor and keeps its own
 * "+ New session".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the "+ Session" choice dialog, hidden until the rail's button opens it.
 *
 * @param string $wizard_url Where the client session card goes without JavaScript (the Sessions page with the wizard open).
 * @return void
 */
function mankai_portal_sessions_new_choice_dialog( $wizard_url ) {
	if ( ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	mankai_admin_portal_render_choice_dialog( mankai_portal_sessions_new_choice_spec( $wizard_url ) );
}

/**
 * The "+ Session" choice as the shared choice dialog's spec (src/shell/choice-dialog.php): one pane, two cards.
 *
 * @param string $wizard_url Where the client session card goes without JavaScript (the Sessions page with the wizard open).
 * @return array<string,mixed>
 */
function mankai_portal_sessions_new_choice_spec( $wizard_url ) {
	return array(
		'id'    => 'cp-sessions-new-choice',
		'label' => __( 'New session', 'mankai-crm' ),
		'panes' => array(
			'pick' => array(
				'title' => __( 'What are you adding?', 'mankai-crm' ),
				'lede'  => __( 'Pick one and the next step opens.', 'mankai-crm' ),
				'cards' => array(
					array(
						'title'  => __( 'Client session', 'mankai-crm' ),
						'text'   => __( 'A session for one of your clients. Pick the client, the session type and a time.', 'mankai-crm' ),
						'illust' => 'session-booked',
						'tone'   => 'sand',
						'href'   => $wizard_url,
						'attrs'  => array(
							'data-cp-open-quick-session'  => '1',
							'data-cp-choice-dialog-close' => '',
						),
					),
					array(
						'title'  => __( 'Session type', 'mankai-crm' ),
						'text'   => __( 'A kind of session you offer, with its price, length and booking page. You set it up once.', 'mankai-crm' ),
						'illust' => 'client-favorites',
						'tone'   => 'sage',
						'href'   => mankai_admin_portal_url( 'session-types', array( 'cp_edit_st' => 'new' ) ),
					),
				),
			),
		),
	);
}
