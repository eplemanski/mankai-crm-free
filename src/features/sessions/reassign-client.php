<?php
/**
 * Move a session to another client (staff).
 *
 * "Move to another client" in a session's Actions menu opens the shared choice dialog (src/shell/choice-dialog.php): pick
 * the client (the shared client picker), then a confirm step that says what moves and whether the client is emailed
 * their booking confirmation. The main use is linking a booking that waits under a placeholder account
 * (src/portal/booking-claim.php) to the client it belongs to by hand.
 *
 * The move itself is the claim's (mankai_bf_claim_move_session(), src/portal/booking-claim-confirm.php): the session, the
 * payments and invoices that name it, its activity rows and, when the old client is a placeholder that is left empty,
 * its gift cards, with the placeholder removed. Amounts, balances and the ledger are not touched: payments keep their
 * project, only the client they are under changes.
 *
 * Who may: a signed-in administrator (manage_options) with staff access to that session
 * (mankai_portal_user_can_staff_access_entity()), over AJAX with its own nonce. The target must be a client on the
 * Clients list, never staff and never a placeholder.
 *
 * Script: assets/js/session-reassign.js. It is printed with the menu item, because the workspace loads each session's
 * view over AJAX, after the page's scripts were queued.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The move is the booking claim's (a placeholder's booking goes to its client the same way).
require_once dirname( __DIR__, 2 ) . '/portal/booking-claim.php';

/**
 * Whether the signed-in user may move this session to another client.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_session_reassign_allowed( $session_id ) {
	$session_id = absint( $session_id );
	return $session_id > 0
		&& defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $session_id )
		&& current_user_can( 'manage_options' )
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), $session_id );
}

/**
 * Whether this account has any studio access: it can manage the site or edit posts, or it was handed one of the staff
 * portal capabilities (a subscriber can be). Such an account is staff, whatever its role says.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function mankai_session_reassign_has_staff_access( WP_User $user ) {
	$caps = array(
		'manage_options',
		'edit_posts',
		defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT : 'mankai_portal_staff_access_project',
		defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE : 'mankai_portal_staff_access_invoice',
	);
	foreach ( $caps as $cap ) {
		if ( user_can( $user, $cap ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether this user is on the Clients list (never staff), as the pickers offer them.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function mankai_session_reassign_is_client( WP_User $user ) {
	if ( ! function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}
	return function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && ! mankai_admin_portal_user_excluded_from_clients_list( $user );
}

/**
 * The name a client goes by in the dialog and the activity line.
 *
 * @param int $user_id User ID (0 for none).
 * @return string
 */
function mankai_session_reassign_name( $user_id ) {
	$user = $user_id ? get_userdata( absint( $user_id ) ) : false;
	if ( ! $user ) {
		return __( 'no client', 'mankai-crm' );
	}
	return '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_email;
}

/**
 * "Move to another client" in the session's Actions menu, and the dialog it opens.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_session_reassign_menu_item( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! mankai_session_reassign_allowed( $session_id ) || ! function_exists( 'mankai_workspace_render_sessions_menupop_item' ) || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	$print = static function () use ( $session_id ) {
		ob_start();
		mankai_session_reassign_print_menu_item( $session_id );
		return (string) ob_get_clean();
	};
	if ( ! function_exists( 'mankai_portal_session_view_part' ) ) {
		echo $print(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where printed.
		return;
	}
	// The PHP page prints the row, the dialog and the script as they always were; a screen that draws the part itself
	// gets the same words as data (mankai_session_reassign_data()) and a placeholder in this place.
	echo mankai_portal_session_view_part( 'session-reassign', mankai_session_reassign_data( $session_id ), $print ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where printed.
}

/**
 * The row, the dialog and the dialog's script, printed.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_session_reassign_print_menu_item( $session_id ) {
	$from_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	mankai_workspace_render_sessions_menupop_item(
		'button',
		__( 'Move to another client', 'mankai-crm' ),
		'admin-users',
		array(
			'data-cp-choice-dialog-open' => 'cp-sv-reassign',
			'aria-haspopup'              => 'dialog',
		)
	);
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-sv-reassign',
			'label' => __( 'Move to another client', 'mankai-crm' ),
			'attrs' => array( 'data-cp-session-reassign' => (string) $session_id ),
			'panes' => array(
				'pick'    => array(
					'title'  => __( 'Who is this session for?', 'mankai-crm' ),
					'lede'   => __( 'Choose the client to move it to. Its payments, gift cards and activity go with it.', 'mankai-crm' ),
					'pinned' => true,
					'body'   => static function () use ( $session_id, $from_id ) {
						mankai_session_reassign_pick_body( $session_id, $from_id );
					},
					'footer' => 'mankai_session_reassign_pick_footer',
				),
				'confirm' => array(
					'title'  => __( 'Move this session?', 'mankai-crm' ),
					'lede'   => static function () use ( $session_id, $from_id ) {
						mankai_session_reassign_confirm_lede( $session_id, $from_id );
					},
					'body'   => static function () use ( $from_id ) {
						mankai_session_reassign_confirm_body( $from_id );
					},
					'footer' => 'mankai_session_reassign_confirm_footer',
				),
			),
		)
	);
	mankai_session_reassign_print_script();
}

/**
 * The people the pick step offers: the Clients list's, minus the session's own client and the placeholders that wait for one.
 *
 * @param int $from_id The client the session is under now.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_session_reassign_people( $from_id ) {
	$people = array();
	if ( function_exists( 'mankai_admin_portal_client_picker_clients' ) ) {
		foreach ( mankai_admin_portal_client_picker_clients() as $person ) {
			$id = (int) ( $person['user_id'] ?? 0 );
			if ( $id && $id !== (int) $from_id && ! mankai_bf_claim_is_holder( $id ) ) {
				$people[] = $person;
			}
		}
	}
	return $people;
}

/**
 * The confirm step's question as pieces of text: the session's name, the client it is under now and the client it moves
 * to (filled in by whoever draws it when somebody is picked) in bold between the words around them.
 *
 * @param int $session_id Session post ID.
 * @param int $from_id    The client it is under now.
 * @return array<int,array{text:string,strong:bool,to:bool}>
 */
function mankai_session_reassign_question( $session_id, $from_id ) {
	$format = $from_id
		/* translators: 1: the session's name, 2: the client it is under now, 3: the client it will move to. */
		? __( 'Move %1$s from %2$s to %3$s?', 'mankai-crm' )
		/* translators: 1: the session's name, 2: the client it will move to. */
		: __( 'Move %1$s to %2$s?', 'mankai-crm' );
	$values = $from_id
		? array(
			1 => get_the_title( $session_id ),
			2 => mankai_session_reassign_name( $from_id ),
			3 => '',
		)
		: array(
			1 => get_the_title( $session_id ),
			2 => '',
		);
	$last   = $from_id ? 3 : 2;
	$out    = array();
	foreach ( (array) preg_split( '/(%\d\$s)/', $format, -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
		if ( 1 === preg_match( '/^%(\d)\$s$/', (string) $piece, $m ) ) {
			$out[] = array(
				'text'   => (string) $values[ (int) $m[1] ],
				'strong' => true,
				'to'     => (int) $m[1] === $last,
			);
		} elseif ( '' !== $piece ) {
			$out[] = array(
				'text'   => (string) $piece,
				'strong' => false,
				'to'     => false,
			);
		}
	}
	return $out;
}

/**
 * Everything the dialog and its menu row say, as plain text, for a screen that draws them itself (the PHP page prints
 * the same words with the printers below). The people come as the JSON the client picker reads. No nonce: the screen's
 * write has its own.
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed>
 */
function mankai_session_reassign_data( $session_id ) {
	$session_id = absint( $session_id );
	$from_id    = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$people     = mankai_session_reassign_people( $from_id );
	return array(
		'id'         => 'cp-sv-reassign',
		'session_id' => $session_id,
		'form_url'   => admin_url( 'admin-ajax.php' ),
		'row'        => array(
			'label' => __( 'Move to another client', 'mankai-crm' ),
			'icon'  => 'admin-users',
		),
		'pick'       => array(
			'title'  => __( 'Who is this session for?', 'mankai-crm' ),
			'lede'   => __( 'Choose the client to move it to. Its payments, gift cards and activity go with it.', 'mankai-crm' ),
			'cancel' => __( 'Cancel', 'mankai-crm' ),
			'next'   => __( 'Next', 'mankai-crm' ),
			'picker' => array(
				'id'          => 'cp-sv-reassign-client',
				'name'        => 'client_user_id',
				'placeholder' => __( 'Search clients by name or email…', 'mankai-crm' ),
				'label'       => __( 'Search clients by name or email', 'mankai-crm' ),
				'list_label'  => __( 'Clients', 'mankai-crm' ),
				'strings'     => function_exists( 'mankai_admin_portal_client_picker_strings' ) ? (string) wp_json_encode( mankai_admin_portal_client_picker_strings() ) : '{}',
				'people'      => $people ? (string) wp_json_encode( $people ) : '',
			),
		),
		'confirm'    => array(
			'title'    => __( 'Move this session?', 'mankai-crm' ),
			'question' => mankai_session_reassign_question( $session_id, $from_id ),
			'note'     => __( 'The payments, gift cards and activity of this session go with it. Amounts and balances do not change. The new client sees it in their portal; the old one no longer does.', 'mankai-crm' ),
			'email'    => __( 'Email them their booking confirmation', 'mankai-crm' ),
			'email_on' => (bool) ( $from_id && mankai_bf_claim_is_holder( $from_id ) ),
			'back'     => __( 'Back', 'mankai-crm' ),
			'move'     => __( 'Move session', 'mankai-crm' ),
			'busy'     => __( 'Moving…', 'mankai-crm' ),
			'error'    => __( 'The session could not be moved. Try again.', 'mankai-crm' ),
		),
	);
}

/**
 * The pick step: the client picker, in the form the confirm step sends. The people are the Clients list's, minus the
 * session's own client and the placeholders that wait for one.
 *
 * @param int $session_id Session post ID.
 * @param int $from_id    The client it is under now.
 * @return void
 */
function mankai_session_reassign_pick_body( $session_id, $from_id ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" id="cp-sv-reassign-form" class="cp-sv-reassign-form" data-cp-session-reassign-form>';
	echo '<input type="hidden" name="action" value="mankai_session_reassign_client" />';
	echo '<input type="hidden" name="cp_sr_nonce" value="' . esc_attr( wp_create_nonce( 'mankai_session_reassign_client' ) ) . '" />';
	echo '<input type="hidden" name="session_id" value="' . esc_attr( (string) absint( $session_id ) ) . '" />';
	$people = mankai_session_reassign_people( $from_id );
	if ( function_exists( 'mankai_admin_portal_client_picker_html' ) ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_client_picker_html() returns escaped markup.
		echo mankai_admin_portal_client_picker_html(
			array(
				'id'          => 'cp-sv-reassign-client',
				'name'        => 'client_user_id',
				'people'      => $people,
				'placeholder' => __( 'Search clients by name or email…', 'mankai-crm' ),
				'label'       => __( 'Search clients by name or email', 'mankai-crm' ),
				'list_label'  => __( 'Clients', 'mankai-crm' ),
			)
		);
	}
	echo '</form>';
}

/**
 * The pick step's footer: Cancel, and Next once somebody is picked (assets/js/session-reassign.js enables it).
 *
 * @return void
 */
function mankai_session_reassign_pick_footer() {
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the icons are fixed SVG strings.
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--primary" data-cp-choice-dialog-go="confirm" data-cp-session-reassign-next disabled><span>' . esc_html__( 'Next', 'mankai-crm' ) . '</span>' . mankai_admin_portal_choice_dialog_icon( 'chevron-right' ) . '</button>';
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * The confirm step's question, with the new client's name filled in by the script when somebody is picked.
 *
 * @param int $session_id Session post ID.
 * @param int $from_id    The client it is under now.
 * @return void
 */
function mankai_session_reassign_confirm_lede( $session_id, $from_id ) {
	$title = '<strong>' . esc_html( get_the_title( $session_id ) ) . '</strong>';
	$to    = '<strong data-cp-session-reassign-to></strong>';
	$text  = $from_id
		/* translators: 1: the session's name, 2: the client it is under now, 3: the client it will move to. */
		? sprintf( esc_html__( 'Move %1$s from %2$s to %3$s?', 'mankai-crm' ), $title, '<strong>' . esc_html( mankai_session_reassign_name( $from_id ) ) . '</strong>', $to )
		/* translators: 1: the session's name, 2: the client it will move to. */
		: sprintf( esc_html__( 'Move %1$s to %2$s?', 'mankai-crm' ), $title, $to );
	echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped above; the two tags are fixed.
}

/**
 * The confirm step's body: what stays and what moves, and the choice to email the client their booking confirmation.
 * It is on when the session comes from a placeholder (that client never had one) and off otherwise.
 *
 * @param int $from_id The client the session is under now.
 * @return void
 */
function mankai_session_reassign_confirm_body( $from_id ) {
	$on = $from_id && mankai_bf_claim_is_holder( $from_id );
	echo '<p class="cp-choice-dialog__note">' . esc_html__( 'The payments, gift cards and activity of this session go with it. Amounts and balances do not change. The new client sees it in their portal; the old one no longer does.', 'mankai-crm' ) . '</p>';
	echo '<label class="crm-switch cp-sv-reassign-email"><span class="crm-switch__text">' . esc_html__( 'Email them their booking confirmation', 'mankai-crm' ) . '</span>';
	echo '<input class="crm-switch__input" type="checkbox" role="switch" name="send_email" value="1" form="cp-sv-reassign-form"' . checked( $on, true, false ) . ' />';
	echo '<span class="crm-switch__track" aria-hidden="true"></span></label>';
	echo '<p class="cp-choice-dialog__note" role="alert" data-cp-session-reassign-error hidden></p>';
}

/**
 * The confirm step's footer: Back, and the move (the form's submit button).
 *
 * @return void
 */
function mankai_session_reassign_confirm_footer() {
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the icons are fixed SVG strings.
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-go="pick">' . mankai_admin_portal_choice_dialog_icon( 'chevron-left' ) . '<span>' . esc_html__( 'Back', 'mankai-crm' ) . '</span></button>';
	echo '<button type="submit" form="cp-sv-reassign-form" class="crm-btn crm-btn--success" data-cp-session-reassign-go data-cp-session-reassign-busy="' . esc_attr__( 'Moving…', 'mankai-crm' ) . '">' . mankai_admin_portal_choice_dialog_icon( 'check' ) . '<span>' . esc_html__( 'Move session', 'mankai-crm' ) . '</span></button>';
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * The dialog's script, with its words, printed where the menu item is (the session view arrives over AJAX).
 *
 * @return void
 */
function mankai_session_reassign_print_script() {
	if ( ! function_exists( 'mankai_portal_print_script_file_inline' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$picker = 'assets/js/client-picker.js';
	mankai_portal_print_script_file_inline(
		'mankai-session-reassign',
		'assets/js/session-reassign.js',
		array(
			'mankaiSessionReassign' => array(
				'pickerUrl' => function_exists( 'mankai_static_url' ) ? mankai_static_url( $picker, (string) mankai_portal_get_asset_version( $picker ) ) : trailingslashit( MANKAI_PORTAL_URL ) . $picker . '?ver=' . rawurlencode( (string) mankai_portal_get_asset_version( $picker ) ),
				'error'     => __( 'The session could not be moved. Try again.', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Move a session to another client. Everything that has to hold is here, so the AJAX handler is only the gate.
 *
 * @param int  $session_id Session post ID.
 * @param int  $to_id      The client it goes to: on the Clients list, not staff, not a placeholder, not its client now.
 * @param bool $send_email Whether to email the new client their booking confirmation.
 * @return array{from:int,to:int,posts:int[]}|WP_Error What moved.
 */
function mankai_session_reassign_client( $session_id, $to_id, $send_email = false ) {
	$session_id = absint( $session_id );
	$to         = get_userdata( absint( $to_id ) );
	if ( $to instanceof WP_User && mankai_session_reassign_has_staff_access( $to ) ) {
		return new WP_Error( 'cp_reassign_staff', __( 'That account is part of your studio, not a client.', 'mankai-crm' ) );
	}
	if ( ! $to instanceof WP_User || mankai_portal_user_is_studio_account( $to ) || mankai_bf_claim_is_holder( $to->ID ) || ! mankai_session_reassign_is_client( $to ) ) {
		return new WP_Error( 'cp_reassign_client', __( 'Choose a client from your Clients list.', 'mankai-crm' ) );
	}
	$from_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	if ( $from_id === (int) $to->ID ) {
		return new WP_Error( 'cp_reassign_same', __( 'This session is already this client’s.', 'mankai-crm' ) );
	}
	// Two requests at once: only one moves it.
	if ( ! add_post_meta( $session_id, '_mankai_reassigning', time(), true ) ) {
		return new WP_Error( 'cp_reassign_busy', __( 'This session is being moved. Try again in a moment.', 'mankai-crm' ) );
	}
	$from_name = mankai_session_reassign_name( $from_id );
	// The emails that waited for the client (a receipt, a gift card's balance) follow the same switch as the confirmation.
	$posts = mankai_bf_claim_move_session( $session_id, $from_id, $to, (bool) $send_email );
	delete_post_meta( $session_id, '_mankai_reassigning' );
	if ( absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ) !== (int) $to->ID ) {
		return new WP_Error( 'cp_reassign_failed', __( 'The session could not be moved.', 'mankai-crm' ) );
	}
	mankai_session_reassign_log( $session_id, $from_name, $to );
	/**
	 * Fires when staff moved a session to another client.
	 *
	 * @param int   $session_id Session post ID.
	 * @param int   $from_id    The client it was under (0 for none).
	 * @param int   $to_id      The client it is under now.
	 * @param int[] $posts      Post ids moved, the session first.
	 */
	do_action( 'mankai_session_client_changed', $session_id, $from_id, (int) $to->ID, $posts );
	if ( $send_email && function_exists( 'mankai_portal_session_send_booking_confirmed_once' ) ) {
		// The confirmation is once per session, for the client it was sent to: the new client has not had one.
		delete_post_meta( $session_id, '_mankai_booking_confirmed_sent_at' );
		mankai_portal_session_send_booking_confirmed_once( (int) $to->ID, (string) get_the_title( $session_id ), $session_id, array() );
	}
	return array(
		'from'  => $from_id,
		'to'    => (int) $to->ID,
		'posts' => $posts,
	);
}

/**
 * The activity line: "Moved from X to Y by staff", on the session and for the new client, with who did it.
 *
 * @param int     $session_id Session post ID.
 * @param string  $from_name  The old client's name, before it may have been removed.
 * @param WP_User $to         The new client.
 * @return void
 */
function mankai_session_reassign_log( $session_id, $from_name, WP_User $to ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	mankai_portal_log_activity(
		array(
			'type'           => 'session_client_changed',
			/* translators: 1: the old client's name, 2: the new client's name. */
			'title'          => sprintf( __( 'Moved from %1$s to %2$s by staff', 'mankai-crm' ), $from_name, mankai_session_reassign_name( $to->ID ) ),
			'session_id'     => $session_id,
			'actor_type'     => 'user',
			'actor_user_id'  => get_current_user_id(),
			'client_user_id' => (int) $to->ID,
			'object_type'    => 'session',
			'object_id'      => $session_id,
		)
	);
}

/**
 * AJAX: move a session to another client (the dialog's confirm step).
 *
 * @return void
 */
function mankai_session_reassign_ajax() {
	check_ajax_referer( 'mankai_session_reassign_client', 'cp_sr_nonce' );
	$session_id = isset( $_POST['session_id'] ) ? absint( wp_unslash( $_POST['session_id'] ) ) : 0;
	if ( ! mankai_session_reassign_allowed( $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You can’t move this session.', 'mankai-crm' ) ), 403 );
	}
	$to_id = isset( $_POST['client_user_id'] ) ? absint( wp_unslash( $_POST['client_user_id'] ) ) : 0;
	$mail  = ! empty( $_POST['send_email'] );
	$moved = mankai_session_reassign_client( $session_id, $to_id, $mail );
	if ( is_wp_error( $moved ) ) {
		wp_send_json_error( array( 'message' => $moved->get_error_message() ), 400 );
	}
	wp_send_json_success( array( 'message' => mankai_session_reassign_moved_message( $moved['to'] ) ) );
}

/**
 * What the studio is told once the session has moved.
 *
 * @param int $to_id The client it is under now.
 * @return string
 */
function mankai_session_reassign_moved_message( $to_id ) {
	/* translators: %s: the new client's name. */
	return sprintf( __( 'Session moved to %s.', 'mankai-crm' ), mankai_session_reassign_name( $to_id ) );
}
