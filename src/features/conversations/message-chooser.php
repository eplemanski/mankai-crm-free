<?php
/**
 * Send a message, the quick action's dialog: "Who do you want to message?". A search over the studio's people
 * (the shared client picker, src/shell/client-picker.php): the people with the latest conversations before
 * anything is typed, then whoever is searched for. Choosing one opens their conversation: the thread they
 * already have, or, for someone with none, the thread started the way Messages starts one (the compose
 * route's mankai_conv_staff_compose() with no first line: it finds or makes the contact's conversation).
 *
 * It is the shared choice dialog (src/shell/choice-dialog.php: the one New gallery and Record a payment ask
 * with) with one pinned pane. The Messages page prints it in the page footer (staff-list.php loads this file
 * when the page renders) and opens it by itself for ?cp_new_message=1, the link the Overview's Quick actions
 * use (as ?cp_add_gallery=1 opens New gallery). The people come from the
 * contact search route (staff-compose.php), which also answers an empty search. Script:
 * assets/js/message-chooser.js. Styles: the choice dialog and the client picker (components/).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

/**
 * Whether the dialog opens by itself: a link asked for it (?cp_new_message=1).
 *
 * @return bool
 */
function mankai_conv_message_chooser_opens_by_itself() {
	// Navigation only: decides whether the dialog opens, nothing is saved.
	return ! in_array( mankai_request_get_text( 'cp_new_message' ), array( '', '0' ), true ) && 'POST' !== mankai_request_method();
}

/**
 * Print the Who do you want to message? dialog, hidden until a link opens it, with its script. Once per
 * page, for staff who may read conversations, on the CRM screens only (the hook runs in every wp-admin footer).
 *
 * @return void
 */
function mankai_conv_message_chooser_render_dialog() {
	static $printed = false;
	if ( function_exists( 'mankai_admin_portal_is_plugin_screen' ) && ! mankai_admin_portal_is_plugin_screen() ) {
		return;
	}
	if ( $printed || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) || ! function_exists( 'mankai_conv_staff_can_query' ) || ! mankai_conv_staff_can_query() ) {
		return;
	}
	$printed = true;
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}

	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-msg-chooser',
			'label' => __( 'Send a message', 'mankai-crm' ),
			'attrs' => mankai_conv_message_chooser_opens_by_itself() ? array( 'data-cp-choice-dialog-autoopen' => '' ) : array(),
			'panes' => array(
				'who' => array(
					'title'  => __( 'Who do you want to message?', 'mankai-crm' ),
					'lede'   => __( 'Pick a client and their conversation opens.', 'mankai-crm' ),
					'pinned' => true,
					'bleed'  => true,
					'body'   => 'mankai_conv_message_chooser_render_picker',
					'footer' => 'mankai_conv_message_chooser_render_footer',
				),
			),
		)
	);

	mankai_portal_print_script_file(
		'mankai-message-chooser',
		'assets/js/message-chooser.js',
		array(
			'mankaiMsgChooser' => array(
				'restRoot' => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => mankai_conv_message_chooser_i18n(),
			),
		),
		// The client picker draws the list: its script prints first.
		array( 'mankai-client-picker' )
	);
}

/**
 * The people: the shared client picker, flat, asked of the server as the person types. Its first row is
 * highlighted, so Enter opens it.
 *
 * @return void
 */
function mankai_conv_message_chooser_render_picker() {
	echo wp_kses(
		mankai_admin_portal_client_picker_html(
			array(
				'id'           => 'cp-msg-chooser-q',
				'mode'         => 'go',
				'variant'      => 'flat',
				'remote'       => true,
				'first_active' => true,
				'icon'         => false,
				'placeholder'  => __( 'Search clients by name or email', 'mankai-crm' ),
				'label'        => __( 'Search clients by name or email', 'mankai-crm' ),
				'list_label'   => __( 'People', 'mankai-crm' ),
			)
		),
		mankai_conv_allowed_html()
	);
}

/**
 * The footer bar: Cancel.
 *
 * @return void
 */
function mankai_conv_message_chooser_render_footer() {
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
}

/**
 * The words the script shows. A %s is replaced by what was typed (as text, never as markup).
 *
 * @return array<string,string>
 */
function mankai_conv_message_chooser_i18n() {
	return array(
		'recentLabel' => __( 'Recent conversations', 'mankai-crm' ),
		'matchLabel'  => __( 'Matches', 'mankai-crm' ),
		'nobody'      => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
		/* translators: %s: what was typed in the search box */
		'noMatch'     => __( 'No one matches “%s”. Check the spelling, or try their email.', 'mankai-crm' ),
		'searching'   => __( 'Searching…', 'mankai-crm' ),
		'opening'     => __( 'Opening their conversation…', 'mankai-crm' ),
		'failed'      => __( 'That did not load. Check your connection and try again.', 'mankai-crm' ),
		'couldNot'    => __( 'That conversation could not be opened. Try again.', 'mankai-crm' ),
		'tryAgain'    => __( 'Try again', 'mankai-crm' ),
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_footer', 'mankai_conv_message_chooser_render_dialog' );
}
