<?php
/**
 * Resource `quotes`: the Quotes list (route `quotes`, the quotes workspace: src/features/quotes/workspace-*.php) as
 * data. The rail's rows are the workspace's own (mankai_quote_workspace_row_parts(), the snapshot the PHP page
 * reads), in its order; the selected quote's view and the panel root stay server-made (CONTRACT.md section 5e).
 *
 * The writes are the view's actions, each through mankai_quote_staff_action(), the function the view's admin-ajax
 * handlers call, with its rules and words. A write names the quote and carries the version its pane was drawn with;
 * an older one answers `conflict`. The screen asks for the list and the pane again in the same request.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every read: staff who may see money (quotes carry prices).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_quotes_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_portal_user_can_manage_finance();
}

/**
 * Permission for a write: as for reads, and access to that quote (a quote that is not there is the operation's own
 * `not_found`).
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_quotes_may_change( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_quotes_may_view( $args ) || $id < 1 ) {
		return false;
	}
	return ! mankai_app_quotes_post( $id ) || mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * The quotes workspace's provider.
 *
 * @return array<string,mixed>
 */
function mankai_app_quotes_provider() {
	// The parts of its pane the browser draws from data (src/app/workspace-parts.php).
	return array( 'part_shapers' => 'mankai_app_ws_part_shapers' ) + (array) mankai_workspace_get_provider( 'quote' );
}

/**
 * A quote's post, when the ID is one.
 *
 * @param int $id Post ID.
 * @return WP_Post|null
 */
function mankai_app_quotes_post( $id ) {
	$post = get_post( (int) $id );
	return ( $post instanceof WP_Post && MANKAI_QUOTE_CPT === $post->post_type ) ? $post : null;
}

/**
 * A quote's version: changes whenever anything its row or its view shows does.
 *
 * @param int $id Quote ID.
 * @return string
 */
function mankai_app_quote_version( $id ) {
	$post = mankai_app_quotes_post( (int) $id );
	return $post ? mankai_app_version_of( array( mankai_quote_workspace_snapshot_row( $post ), $post->post_modified_gmt ) ) : '';
}

/**
 * One row of the rail, from what the PHP row prints (mankai_quote_workspace_row_parts()).
 *
 * @param int                 $id    Quote ID.
 * @param array<string,mixed> $state Workspace state.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_quotes_row( $id, array $state ) {
	$rec = mankai_quote_workspace_snapshot_record( (int) $id );
	if ( ! $rec ) {
		return null;
	}
	$now  = time();
	$row  = mankai_quote_workspace_row_parts( $rec, $state, $now );
	$tile = mankai_quote_workspace_list_tile_parts( $row['tile'], $now );
	return array(
		'id'     => (int) $row['id'],
		'url'    => mankai_app_url( $row['url'] ),
		'title'  => (string) $row['title'],
		'client' => (string) $row['client'],
		'amount' => mankai_app_money_short( $rec['tot'], $rec['cur'] ),
		'line'   => array(
			'text' => (string) $row['status']['text'],
			'tone' => (string) $row['status']['tone'],
		),
		'tile'   => mankai_app_ws_tile( $row['tile'], $tile ),
		'status' => array(
			'key'   => (string) $rec['st'],
			'label' => (string) mankai_quote_status_label( $rec['st'] ),
		),
	);
}

/**
 * `list`: one page of the rail.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_list( array $args ) {
	return mankai_app_ws_list( mankai_app_quotes_provider(), $args, 'mankai_app_shape_quotes_row' );
}

/**
 * `pane`: the selected quote's view (or the first-run welcome), server-made.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_pane( array $args ) {
	return mankai_app_ws_pane( mankai_app_quotes_provider(), $args, 'mankai_app_quote_version' );
}

/**
 * `panels`: the panel root, server-made.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_panels( array $args ) {
	unset( $args );
	return mankai_app_ws_panels( mankai_app_quotes_provider() );
}

/**
 * Run one of the view's actions on a quote, after checking it is there and the screen saw it as it is now.
 *
 * @param string              $action send | resend | extend | accept | decline | delete.
 * @param array<string,mixed> $args   id, version.
 * @param array<string,mixed> $more   The action's own arguments.
 * @return array<string,mixed> `{ id, message, removed, undo, session_id }`, or the refusal.
 */
function mankai_app_quotes_write( $action, array $args, array $more = array() ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_quotes_post( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_quote_version( $id );
	if ( $now !== $version ) {
		return mankai_app_fail(
			'conflict',
			'',
			array(),
			array(
				'current' => array(
					'id'      => $id,
					'version' => $now,
				),
			)
		);
	}
	$outcome = mankai_quote_staff_action( $action, $id, $more );
	if ( ! $outcome['ok'] ) {
		$codes = array(
			404 => 'not_found',
			500 => 'server',
		);
		return mankai_app_fail( $codes[ $outcome['status'] ] ?? 'invalid', $outcome['message'] );
	}
	return mankai_app_ok(
		array(
			'id'         => $id,
			'message'    => (string) $outcome['message'],
			'removed'    => 'delete' === $action,
			'undo'       => $outcome['data']['undo'] ?? null,
			'session_id' => (int) ( $outcome['data']['session_id'] ?? 0 ),
		)
	);
}

/**
 * `send`: a draft (or a quote the client asked to change) to the client.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_send( array $args ) {
	return mankai_app_quotes_write( 'send', $args );
}

/**
 * `resend`: a sent quote again.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_resend( array $args ) {
	return mankai_app_quotes_write( 'resend', $args );
}

/**
 * `extend`: a fresh validity.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_extend( array $args ) {
	return mankai_app_quotes_write( 'extend', $args );
}

/**
 * `accept`: the client said yes outside the portal; the session is booked.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_accept( array $args ) {
	return mankai_app_quotes_write( 'accept', $args );
}

/**
 * `decline`: the client said no outside the portal.
 *
 * @param array<string,mixed> $args id, version, reason.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_decline( array $args ) {
	return mankai_app_quotes_write( 'decline', $args, array( 'reason' => (string) ( $args['reason'] ?? '' ) ) );
}

/**
 * `delete`: to the trash with an Undo offer where undo is on; a quote the client has needs `confirm`.
 *
 * @param array<string,mixed> $args id, version, confirm.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_delete( array $args ) {
	return mankai_app_quotes_write( 'delete', $args, array( 'confirm_sent_delete' => ! empty( $args['confirm'] ) ) );
}

/**
 * `strings`: the rail's words and the view's questions and messages (the ones quote-workspace.js shows).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_quotes_op_strings( array $args ) {
	unset( $args );
	$words = mankai_app_ws_strings( mankai_app_quotes_provider() );
	$asks  = mankai_quote_workspace_script_strings();
	foreach ( array( 'send', 'resend', 'extend', 'accept', 'decline', 'delete' ) as $action ) {
		$words[ $action . '_title' ]   = (string) $asks[ $action . 'Title' ];
		$words[ $action . '_message' ] = (string) $asks[ $action . 'Msg' ];
		$words[ $action . '_ok' ]      = (string) $asks[ $action . 'Ok' ];
	}
	$words['decline_note']        = (string) $asks['declineNote'];
	$words['delete_sent_title']   = (string) $asks['deleteSentTitle'];
	$words['delete_sent_message'] = (string) $asks['deleteSentMsg'];
	$words['cancel']              = (string) $asks['cancel'];
	$words['done']                = (string) $asks['done'];
	$words['error']               = (string) $asks['error'];
	return mankai_app_ok(
		$words,
		array(
			'writes' => mankai_app_resource_writes( 'quotes' ),
			// Where a delete can be undone, the view asks only about a quote the client has (quote-workspace.js).
			'undo'   => '' !== (string) $asks['undo'],
		)
	);
}
