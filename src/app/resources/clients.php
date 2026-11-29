<?php
/**
 * Resource `clients`: the desktop Clients hub (route `users`, src/features/clients/list-hub.php) as data.
 *
 * `list` reads through the page's own functions, so the people, their order, the Type counts and the pages are the
 * page's for the same address: mankai_clients_get_list_data() over the address arguments (cp_type, cp_search,
 * cp_users_sort, cp_users_order, the legacy `filter`), then mankai_admin_portal_clients_hub_page_slice() for
 * cp_cl_page, and each row from mankai_admin_portal_clients_hub_row_data(). `open` is the drawer's data, the one the
 * page's pane asks its AJAX action for (mankai_admin_portal_clients_hub_read()). The writes call what the page's AJAX
 * actions call: `save` mankai_admin_portal_clients_hub_save(), `create` mankai_admin_portal_clients_hub_create(),
 * `grant` mankai_admin_portal_clients_hub_grant() (`invite` is its confirm's words), `reset`
 * mankai_portal_password_reset_send(). An account's own options have their own writes: `tag` adds or takes off one
 * tag (src/features/clients/tags.php), `keep_from_ai` is the Keep away from AI switch (src/api/privacy.php); both
 * need this person to be allowed to edit the account (mankai_app_clients_may_change()).
 *
 * Only a client or a lead is ever opened or changed (mankai_app_clients_may_touch()). The list never carries a phone
 * number, notes or anything of an account's beyond its name, its address and what the row shows; the drawer carries
 * one person's, and never a password, its hash or a session token.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/clients-shapes.php';

/**
 * Load the page's files: the list's (users-page.php) and the hub's (list-hub.php), as the route loads them.
 *
 * @return void
 */
function mankai_app_clients_load() {
	foreach ( array(
		'mankai_clients_get_list_data'             => 'features/clients/users-page.php',
		'mankai_admin_portal_clients_hub_row_data' => 'features/clients/list-hub.php',
		'mankai_portal_password_reset_send'        => 'features/clients/users-page.php',
		'mankai_admin_portal_clients_hub_refusal'  => 'features/clients/list-hub.php',
	) as $function => $file ) {
		if ( ! function_exists( $function ) && function_exists( 'mankai_portal_lazy_require' ) ) {
			mankai_portal_lazy_require( $file );
		}
	}
}

/**
 * Permission for the list, the words and New client: whoever may open the page.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_clients_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Permission for an operation on one person: staff, and the person is a client or a lead. An account the Clients
 * list never shows (another administrator, anyone who manages the site) is refused before anything is read. A person
 * who is not there at all passes here and is answered `not_found` by the operation.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_clients_may_touch( array $args ) {
	if ( ! mankai_app_is_staff() ) {
		return false;
	}
	$target = mankai_app_clients_target( $args );
	if ( ! $target['id'] ) {
		return true;
	}
	mankai_app_clients_load();
	$refusal = mankai_admin_portal_clients_hub_refusal( $target['kind'], $target['id'] );
	return ! $refusal || 'missing' === $refusal->get_error_code();
}

/**
 * The person an operation names: `kind` and `id`, or, for `open` with the page's address, the address keys the
 * page's pane opens from, in the page's order (cp_view_lead, cp_edit_user, cp_user_id). A lead is named by `id`
 * alone in `invite` and `grant`.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array{kind:string,id:int,edit:bool}
 */
function mankai_app_clients_target( array $args ) {
	if ( ! empty( $args['cp_view_lead'] ) ) {
		return array(
			'kind' => 'lead',
			'id'   => absint( $args['cp_view_lead'] ),
			'edit' => false,
		);
	}
	if ( ! empty( $args['cp_edit_user'] ) || ! empty( $args['cp_user_id'] ) ) {
		return array(
			'kind' => 'user',
			'id'   => absint( ! empty( $args['cp_edit_user'] ) ? $args['cp_edit_user'] : $args['cp_user_id'] ),
			'edit' => ! empty( $args['cp_edit_user'] ),
		);
	}
	$kind = (string) ( $args['kind'] ?? '' );
	return array(
		'kind' => 'user' === $kind ? 'user' : 'lead',
		'id'   => absint( $args['id'] ?? 0 ),
		'edit' => false,
	);
}

/**
 * A refusal from the page's functions, as the dispatcher's answer: not there is `not_found`, a name and email the
 * page asks for is `invalid`, the rest says what the page says.
 *
 * @param WP_Error $error What the page's function returned.
 * @return array<string,mixed>
 */
function mankai_app_clients_fail( WP_Error $error ) {
	$code = (string) $error->get_error_code();
	if ( 'missing' === $code ) {
		return mankai_app_fail( 'not_found', $error->get_error_message() );
	}
	if ( 'not_client' === $code ) {
		return mankai_app_fail( 'forbidden', $error->get_error_message() );
	}
	if ( in_array( $code, array( 'invalid', 'invalid_email', 'email_exists', 'exists', 'bad_email' ), true ) ) {
		return mankai_app_fail( 'invalid', $error->get_error_message(), array( 'email' => $error->get_error_message() ) );
	}
	return mankai_app_fail( 'invalid', $error->get_error_message(), array( 'person' => $error->get_error_message() ) );
}

/**
 * `list`: one page of the people, with what the page draws around them.
 *
 * @param array<string,mixed> $args The page's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_list( array $args ) {
	mankai_app_clients_load();
	$args  = mankai_app_list_memory_args( 'users', $args, (array) ( mankai_app_resources()['clients']['ops']['list']['args'] ?? array() ) );
	$page  = (int) ( $args['cp_cl_page'] ?? 1 );
	$query = array_map( 'strval', array_diff_key( $args, array( 'cp_cl_page' => 1 ) ) );
	// Slashed, as the page reads them from $_GET.
	$data  = mankai_clients_get_list_data( wp_slash( $query ) );
	$slice = mankai_admin_portal_clients_hub_page_slice( (array) $data['classified'], $page );
	$rows  = array();
	foreach ( $slice['rows'] as $entry ) {
		$row = is_array( $entry ) ? mankai_admin_portal_clients_hub_row_data( $entry, (array) $data['metrics_by_uid'] ) : null;
		if ( $row ) {
			$rows[] = mankai_app_shape_clients_row( $row );
		}
	}
	$meta            = mankai_app_shape_clients_meta( $data, $slice );
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['page'], $meta['filters'], $meta['type'] ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `open`: the drawer's person, from `kind` and `id`, or from the page's address (cp_user_id, cp_view_lead,
 * cp_edit_user). No person named: no data. `meta.edit` says the address opens the Edit pane over the drawer,
 * `meta.add` that it opens New client (cp_open_add_client).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_open( array $args ) {
	$target = mankai_app_clients_target( $args );
	$meta   = array(
		'edit' => $target['edit'],
		'add'  => ! empty( $args['cp_open_add_client'] ),
	);
	if ( ! $target['id'] ) {
		return mankai_app_ok( null, $meta + array( 'version' => '' ) );
	}
	mankai_app_clients_load();
	$pane = mankai_admin_portal_clients_hub_read( $target['kind'], $target['id'] );
	if ( is_wp_error( $pane ) ) {
		return mankai_app_clients_fail( $pane );
	}
	$shape = mankai_app_shape_clients_pane( $pane );
	return mankai_app_ok( $shape, $meta + array( 'version' => $shape['version'] ) );
}

/**
 * Check a write's version against the person as they now are.
 *
 * @param string              $kind user|lead.
 * @param int                 $id   The person.
 * @param array<string,mixed> $args The write's arguments (`version`).
 * @return array<string,mixed>|null A refusal, or null when the write may go ahead.
 */
function mankai_app_clients_refusal( $kind, $id, array $args ) {
	$pane = mankai_admin_portal_clients_hub_read( $kind, $id );
	if ( is_wp_error( $pane ) ) {
		return mankai_app_clients_fail( $pane );
	}
	if ( '' === (string) ( $args['version'] ?? '' ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_shape_clients_pane( $pane );
	return $now['version'] === (string) $args['version'] ? null : mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
}

/**
 * `save`: the Edit pane, through the page's own save. Answers the drawer as it now is.
 *
 * @param array<string,mixed> $args kind, id, version, first, last, email, phone, notes, password.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_save( array $args ) {
	mankai_app_clients_load();
	$kind    = 'lead' === ( $args['kind'] ?? '' ) ? 'lead' : 'user';
	$id      = absint( $args['id'] ?? 0 );
	$refused = mankai_app_clients_refusal( $kind, $id, $args );
	if ( $refused ) {
		return $refused;
	}
	$fields = array(
		'first' => (string) ( $args['first'] ?? '' ),
		'last'  => (string) ( $args['last'] ?? '' ),
		'email' => (string) ( $args['email'] ?? '' ),
		'phone' => (string) ( $args['phone'] ?? '' ),
		'notes' => array_key_exists( 'notes', $args ) ? (string) $args['notes'] : null,
	);
	if ( array_key_exists( 'language', $args ) ) {
		$fields['language'] = (string) $args['language']; // A lead's language (lead-locale.php); an account's is set on its edit screen.
	}
	if ( array_key_exists( 'password', $args ) ) {
		// As the page's form delivers it: slashed (WordPress hashes and checks passwords slashed).
		$fields['password'] = wp_slash( (string) $args['password'] );
	}
	$pane = mankai_admin_portal_clients_hub_save( $kind, $id, $fields );
	if ( is_wp_error( $pane ) ) {
		return mankai_app_clients_fail( $pane );
	}
	$shape = mankai_app_shape_clients_pane( $pane );
	return mankai_app_ok( $shape, array( 'version' => $shape['version'] ) );
}

/**
 * `create`: New client, through the page's own create. Nobody is emailed. Answers who was made.
 *
 * @param array<string,mixed> $args type, first, last, email, phone, notes.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_create( array $args ) {
	mankai_app_clients_load();
	$made = mankai_admin_portal_clients_hub_create(
		array(
			'type'  => (string) ( $args['type'] ?? 'client' ),
			'first' => (string) ( $args['first'] ?? '' ),
			'last'  => (string) ( $args['last'] ?? '' ),
			'email' => (string) ( $args['email'] ?? '' ),
			'phone' => (string) ( $args['phone'] ?? '' ),
			'notes' => (string) ( $args['notes'] ?? '' ),
		)
	);
	if ( is_wp_error( $made ) ) {
		return mankai_app_clients_fail( $made );
	}
	return mankai_app_ok(
		array(
			'kind' => (string) $made['kind'],
			'id'   => (int) $made['id'],
		)
	);
}

/**
 * `invite`: the confirm Give portal access asks first, in the page's words. Nothing is made or sent.
 *
 * @param array<string,mixed> $args id (the lead).
 * @return array<string,mixed>
 */
function mankai_app_clients_op_invite( array $args ) {
	mankai_app_clients_load();
	$asked = mankai_admin_portal_clients_hub_grant( absint( $args['id'] ?? 0 ), false );
	if ( is_wp_error( $asked ) ) {
		return mankai_app_clients_fail( $asked );
	}
	$words = (array) $asked['confirm'];
	return mankai_app_ok(
		array(
			'title'   => (string) $words['title'],
			'message' => (string) $words['message'],
			'ok'      => (string) $words['ok'],
			'cancel'  => (string) $words['cancel'],
			'danger'  => (bool) $words['danger'],
		)
	);
}

/**
 * `grant`: Give portal access, once confirmed: the account is made (and the person emailed, as the confirm said) or
 * the one the address has is linked. Answers the drawer of the account and the line to show.
 *
 * @param array<string,mixed> $args id (the lead), version.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_grant( array $args ) {
	mankai_app_clients_load();
	$id      = absint( $args['id'] ?? 0 );
	$refused = mankai_app_clients_refusal( 'lead', $id, $args );
	if ( $refused ) {
		return $refused;
	}
	$done = mankai_admin_portal_clients_hub_grant( $id, true );
	if ( is_wp_error( $done ) ) {
		return mankai_app_clients_fail( $done );
	}
	$pane = mankai_admin_portal_clients_hub_read( 'user', (int) $done['id'] );
	return mankai_app_ok(
		array(
			'message' => (string) $done['message'],
			'person'  => is_wp_error( $pane ) ? null : mankai_app_shape_clients_pane( $pane ),
		)
	);
}

/**
 * `reset`: email the person a password reset, through the page's own function.
 *
 * @param array<string,mixed> $args id (the account), version.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_reset( array $args ) {
	mankai_app_clients_load();
	$id      = absint( $args['id'] ?? 0 );
	$refused = mankai_app_clients_refusal( 'user', $id, $args );
	if ( $refused ) {
		return $refused;
	}
	$sent = mankai_portal_password_reset_send( $id );
	if ( is_wp_error( $sent ) ) {
		return mankai_app_clients_fail( $sent );
	}
	return mankai_app_ok( array( 'message' => (string) $sent ) );
}

/**
 * Permission for a change to an account's own options (tags, Keep away from AI): staff, the account is a client or a
 * lead the list shows, and this person may edit that account. The nonce is the door's (src/app/doors.php).
 *
 * @param array<string,mixed> $args The operation's arguments (`id`, the account).
 * @return bool
 */
function mankai_app_clients_may_change( array $args ) {
	$id = absint( $args['id'] ?? 0 );
	return $id > 0
		&& mankai_app_clients_may_touch(
			array(
				'kind' => 'user',
				'id'   => $id,
			)
		)
		&& current_user_can( 'edit_user', $id );
}

/**
 * `tag`: add one tag to an account, or take one off. Answers the drawer as it now is.
 *
 * @param array<string,mixed> $args id, version, add, remove.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_tag( array $args ) {
	mankai_app_clients_load();
	mankai_app_clients_load_options();
	$id      = absint( $args['id'] ?? 0 );
	$refused = mankai_app_clients_refusal( 'user', $id, $args );
	if ( $refused ) {
		return $refused;
	}
	$add    = mankai_client_tag_clean( (string) ( $args['add'] ?? '' ) );
	$remove = mankai_client_tag_clean( (string) ( $args['remove'] ?? '' ) );
	if ( '' === $add && '' === $remove ) {
		return mankai_app_fail( 'invalid', '', array( 'add' => __( 'Type a tag.', 'mankai-crm' ) ) );
	}
	$now = mankai_client_tags( $id );
	if ( '' !== $add && count( $now ) >= mankai_client_tags_max() && ! in_array( mankai_client_tag_key( $add ), array_map( 'mankai_client_tag_key', $now ), true ) ) {
		/* translators: %d: the most tags a client can have. */
		return mankai_app_fail( 'invalid', '', array( 'add' => sprintf( __( 'A client can have up to %d tags.', 'mankai-crm' ), mankai_client_tags_max() ) ) );
	}
	mankai_client_tags_change( $id, '' !== $add ? array( $add ) : array(), '' !== $remove ? array( $remove ) : array() );
	return mankai_app_clients_answer( $id );
}

/**
 * `keep_from_ai`: keep an account away from AI assistants, or stop. Answers the drawer as it now is.
 *
 * @param array<string,mixed> $args id, version, keep.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_keep_from_ai( array $args ) {
	mankai_app_clients_load();
	mankai_app_clients_load_options();
	$id      = absint( $args['id'] ?? 0 );
	$refused = mankai_app_clients_refusal( 'user', $id, $args );
	if ( $refused ) {
		return $refused;
	}
	mankai_api_set_client_kept_from_ai( $id, ! empty( $args['keep'] ) );
	return mankai_app_clients_answer( $id );
}

/**
 * The drawer of an account after a change to it.
 *
 * @param int $id The account.
 * @return array<string,mixed>
 */
function mankai_app_clients_answer( $id ) {
	$pane = mankai_admin_portal_clients_hub_read( 'user', (int) $id );
	if ( is_wp_error( $pane ) ) {
		return mankai_app_clients_fail( $pane );
	}
	$shape = mankai_app_shape_clients_pane( $pane );
	return mankai_app_ok( $shape, array( 'version' => $shape['version'] ) );
}
