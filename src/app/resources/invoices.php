<?php
/**
 * Resource `invoices`: the Invoices list (route `invoices`, the invoices workspace: src/features/invoices/
 * workspace-*.php and list-labels.php) as data. The rail's rows are the workspace's own
 * (mankai_workspace_invoices_row_parts(), from the snapshot the PHP page reads: invoices and session and job
 * accounts, their money from the ledger), in its order; every amount is the row's own words
 * (mankai_workspace_money_short()) with its minor units, so the browser computes and formats none. The selected
 * invoice's view and the panel root stay server-made (CONTRACT.md section 5e).
 *
 * Every operation needs the finance permission; a record also needs access to it (the per-invoice staff check for
 * an invoice, the per-entity one for a session account). The writes are the view's actions, each through the
 * function the old admin-ajax handlers call, with its rules and words: mankai_invoice_staff_action() (cancel,
 * reopen, delete) and mankai_portal_invoice_reminder_send() (remind). A write names the record and carries the
 * version its pane was drawn with; an older one answers `conflict`. The screen asks for the list and the pane again
 * in the same request.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every read: staff who may see money.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_invoices_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_portal_user_can_manage_finance();
}

/**
 * Whether this person may see one billing record: the per-invoice staff check for an invoice, the per-entity one
 * for a session account.
 *
 * @param int $id Record ID.
 * @return bool
 */
function mankai_app_invoices_may_see( $id ) {
	$id   = (int) $id;
	$user = get_current_user_id();
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $id ) ) {
		return mankai_portal_user_can_staff_access_invoice( $user, $id );
	}
	return mankai_portal_user_can_staff_access_entity( $user, $id );
}

/**
 * Permission for a write: as for reads, and access to that record (a record that is not there is the operation's
 * own `not_found`).
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_invoices_may_change( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_invoices_may_view( $args ) || $id < 1 ) {
		return false;
	}
	return ! get_post_type( $id ) || mankai_app_invoices_may_see( $id );
}

/**
 * The invoices workspace's provider.
 *
 * @return array<string,mixed>
 */
function mankai_app_invoices_provider() {
	// The parts of its pane the browser draws from data (src/app/workspace-parts.php).
	return array( 'part_shapers' => 'mankai_app_ws_part_shapers' ) + (array) mankai_workspace_get_provider( 'invoice' );
}

/**
 * A billing record's version: changes whenever anything its row or its view shows does (its post, its stored and
 * worked-out status, what was paid and what is left).
 *
 * @param int $id Record ID.
 * @return string '' when it is not a billing record.
 */
function mankai_app_invoice_version( $id ) {
	$id   = (int) $id;
	$post = get_post( $id );
	if ( ! $post || ! mankai_workspace_invoices_validate_record( $id ) ) {
		return '';
	}
	return mankai_app_version_of(
		array(
			$post->post_modified_gmt,
			$post->post_status,
			(string) get_post_meta( $id, 'mankai_invoice_status', true ),
			mankai_workspace_invoices_live_status( $id ),
			(float) mankai_portal_calc_paid_to_date( $id ),
			(float) mankai_portal_calc_remaining( $id ),
		)
	);
}

/**
 * One row of the rail, from what the PHP row prints (mankai_workspace_invoices_row_parts()). A record this person
 * may not see is left out.
 *
 * @param int                 $id    Record ID.
 * @param array<string,mixed> $state Workspace state.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_invoices_row( $id, array $state ) {
	$rec = mankai_workspace_invoices_snapshot_record( (int) $id );
	if ( ! $rec || ! mankai_app_invoices_may_see( (int) $id ) ) {
		return null;
	}
	$now   = time();
	$row   = mankai_workspace_invoices_row_parts( $rec, $state, $now );
	$tile  = mankai_workspace_invoices_list_tile_parts( $row['tile'], $now );
	$money = mankai_app_money( $row['amount'], (string) $rec['cur'] );
	return array(
		'id'     => (int) $row['id'],
		'url'    => mankai_app_url( $row['url'] ),
		'title'  => (string) $row['title'],
		'client' => (string) $row['client'],
		'amount' => array(
			'raw'      => $money['raw'],
			'currency' => $money['currency'],
			'text'     => (string) $row['money'],
		),
		'line'   => array(
			'text' => (string) $row['status']['text'],
			'tone' => (string) $row['status']['tone'],
		),
		'tile'   => mankai_app_ws_tile( $row['tile'], $tile ),
		'status' => array(
			'key'   => (string) $rec['st'],
			'label' => (string) mankai_workspace_invoices_status_pill( (string) $rec['st'] )['label'],
		),
	);
}

/**
 * `list`: one page of the rail.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_list( array $args ) {
	return mankai_app_ws_list( mankai_app_invoices_provider(), $args, 'mankai_app_shape_invoices_row' );
}

/**
 * `pane`: the selected record's view (or the first-run welcome), server-made. The record it opens on is checked
 * there (mankai_portal_user_can_staff_access_entity(), which asks the per-invoice check for an invoice).
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_pane( array $args ) {
	return mankai_app_ws_pane( mankai_app_invoices_provider(), $args, 'mankai_app_invoice_version' );
}

/**
 * `panels`: the panel root, server-made.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_panels( array $args ) {
	unset( $args );
	return mankai_app_ws_panels( mankai_app_invoices_provider() );
}

/**
 * Check that the record is there and the screen saw it as it is now.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>|null A refusal, or null to go on.
 */
function mankai_app_invoices_check( array $args ) {
	$id  = (int) ( $args['id'] ?? 0 );
	$now = mankai_app_invoice_version( $id );
	if ( '' === $now ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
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
	return null;
}

/**
 * A write's answer from the action's outcome; the workspace's cached counts and rows are dropped first.
 *
 * @param int                                                               $id      Record ID.
 * @param array{ok:bool,message:string,data:array<string,mixed>,status:int} $outcome The action's outcome.
 * @param bool                                                              $removes The action takes the record away.
 * @return array<string,mixed> `{ id, message, removed, undo, status }`, or the refusal.
 */
function mankai_app_invoices_answer( $id, array $outcome, $removes = false ) {
	mankai_workspace_invalidate_counts( 'invoice' );
	if ( ! $outcome['ok'] ) {
		return mankai_app_fail( 500 === (int) $outcome['status'] ? 'server' : 'invalid', $outcome['message'] );
	}
	return mankai_app_ok(
		array(
			'id'      => (int) $id,
			'message' => (string) $outcome['message'],
			'removed' => (bool) $removes,
			'undo'    => $outcome['data']['undo'] ?? null,
			'status'  => (string) ( $outcome['data']['status'] ?? '' ),
		)
	);
}

/**
 * Cancel, reopen or delete a standalone invoice (the view's Actions menu).
 *
 * @param string              $action cancel | reopen | delete.
 * @param array<string,mixed> $args   id, version.
 * @return array<string,mixed>
 */
function mankai_app_invoices_staff_write( $action, array $args ) {
	$refused = mankai_app_invoices_check( $args );
	if ( $refused ) {
		return $refused;
	}
	// The page's file loads it on the page and for its handlers; a request to the door loads it here.
	require_once dirname( __DIR__, 2 ) . '/features/invoices/workspace-actions.php';
	$id = (int) $args['id'];
	return mankai_app_invoices_answer( $id, mankai_invoice_staff_action( $action, $id ), 'delete' === $action );
}

/**
 * `cancel`: collection stops; where Undo is on the answer carries its offer.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_cancel( array $args ) {
	return mankai_app_invoices_staff_write( 'cancel', $args );
}

/**
 * `reopen`: collectable again, the status worked out from the ledger.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_reopen( array $args ) {
	return mankai_app_invoices_staff_write( 'reopen', $args );
}

/**
 * `delete`: an invoice with no payments, to the trash with an Undo offer where that is safe.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_delete( array $args ) {
	return mankai_app_invoices_staff_write( 'delete', $args );
}

/**
 * `remind`: email the client a reminder about what is left to pay.
 *
 * @param array<string,mixed> $args id, version, pay_type.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_remind( array $args ) {
	$refused = mankai_app_invoices_check( $args );
	if ( $refused ) {
		return $refused;
	}
	require_once dirname( __DIR__, 2 ) . '/features/invoices/reminder-send.php';
	$id = (int) $args['id'];
	return mankai_app_invoices_answer( $id, mankai_portal_invoice_reminder_send( $id, (string) ( $args['pay_type'] ?? '' ) ) );
}

/**
 * `strings`: the rail's words and the view's questions and messages (the ones cp-workspace.js shows).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_invoices_op_strings( array $args ) {
	unset( $args );
	$words = mankai_app_ws_strings( mankai_app_invoices_provider() ) + array(
		'remind_title'   => __( 'Send payment reminder', 'mankai-crm' ),
		'remind_message' => __( 'Email the client a reminder about this overdue balance?', 'mankai-crm' ),
		'remind_ok'      => __( 'Send reminder', 'mankai-crm' ),
		'cancel_title'   => __( 'Cancel invoice', 'mankai-crm' ),
		'cancel_message' => __( 'Stop collecting on this invoice? The record and its payment history are kept.', 'mankai-crm' ),
		'cancel_ok'      => __( 'Cancel invoice', 'mankai-crm' ),
		'reopen_title'   => __( 'Reopen invoice', 'mankai-crm' ),
		'reopen_message' => __( 'Make this invoice collectable again? Its status is recalculated from payments.', 'mankai-crm' ),
		'reopen_ok'      => __( 'Reopen', 'mankai-crm' ),
		'delete_title'   => __( 'Delete invoice', 'mankai-crm' ),
		'delete_message' => __( 'Permanently delete this invoice? This cannot be undone.', 'mankai-crm' ),
		'delete_ok'      => __( 'Delete', 'mankai-crm' ),
		'keep'           => __( 'Keep editing', 'mankai-crm' ),
		'cancel'         => __( 'Cancel', 'mankai-crm' ),
		'done'           => __( 'Done', 'mankai-crm' ),
		'error'          => __( 'Error', 'mankai-crm' ),
	);
	return mankai_app_ok( $words, array( 'writes' => mankai_app_resource_writes( 'invoices' ) ) );
}
