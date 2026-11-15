<?php
/**
 * Resource `print-orders`: the Print Shop list (route `print-orders`, the print orders workspace:
 * src/features/print-orders/workspace-*.php) as data. The rail's rows are the workspace's own
 * (mankai_workspace_porders_row_parts(), from the snapshot the PHP page reads), in its order; the selected order's
 * view, its side panels and the panel root stay server-made (CONTRACT.md section 5e).
 *
 * The writes are the view's own actions, each through the function its admin-ajax handler calls, with its rules and
 * words: mankai_portal_print_order_set_status(), mankai_workspace_porders_set_flag(), the panel's
 * mankai_workspace_porders_persist_*() and mankai_portal_print_order_save_notes(). A write names the order and
 * carries the version its pane was drawn with; an older one answers `conflict`. The screen asks for the list and the
 * pane again in the same request.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every read: staff (mankai_app_is_staff(), the PHP page's own manage_options check) who may see money (the rows
 * and the view show what the client paid).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_print_orders_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_portal_user_can_manage_finance();
}

/**
 * Permission for a write and a side panel: as for reads, and access to that order (an order that is not there is the
 * operation's own `not_found`).
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_print_orders_may_change( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_print_orders_may_view( $args ) || $id < 1 ) {
		return false;
	}
	return ! mankai_app_print_orders_is_order( $id ) || mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * The print orders workspace's provider.
 *
 * @return array<string,mixed>
 */
function mankai_app_print_orders_provider() {
	// The parts of its pane the browser draws from data (src/app/workspace-parts.php).
	return array( 'part_shapers' => 'mankai_app_print_orders_part_shapers' ) + (array) mankai_workspace_get_provider( 'print_order' );
}

/**
 * Whether an ID is a print order the workspace shows.
 *
 * @param int $id Post ID.
 * @return bool
 */
function mankai_app_print_orders_is_order( $id ) {
	return (int) $id > 0 && mankai_workspace_porders_validate_record( (int) $id );
}

/**
 * An order's version: changes whenever anything its row, its view or its panels show does (they read its meta).
 *
 * @param int $id Order ID.
 * @return string
 */
function mankai_app_print_order_version( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post instanceof WP_Post || ! mankai_app_print_orders_is_order( (int) $id ) ) {
		return '';
	}
	return mankai_app_version_of( array( get_post_meta( (int) $id ), $post->post_modified_gmt ) );
}

/**
 * One row of the rail, from what the PHP row prints (mankai_workspace_porders_row_parts()). The money is the row's
 * gross (net applied plus refunds) in minor units, with its words from mankai_workspace_money_short(); the thumbnail
 * is the plugin's own (signed) address.
 *
 * @param int                 $id    Order ID.
 * @param array<string,mixed> $state Workspace state.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_print_orders_row( $id, array $state ) {
	$rec = mankai_workspace_porders_snapshot_record( (int) $id );
	if ( ! $rec ) {
		return null;
	}
	$row   = mankai_workspace_porders_row_parts( $rec, $state );
	$money = mankai_app_money( $row['gross'], (string) $rec['cur'] );
	$flags = array();
	foreach ( $row['flags'] as $key => $label ) {
		$flags[] = array(
			'key'   => (string) $key,
			'label' => (string) $label,
		);
	}
	return array(
		'id'     => (int) $row['id'],
		'url'    => mankai_app_url( $row['url'] ),
		'thumb'  => '' !== $row['thumb'] ? mankai_app_url( $row['thumb'] ) : '',
		'client' => (string) $row['client'],
		'amount' => array(
			'raw'      => (int) $money['raw'],
			'currency' => (string) $money['currency'],
			'text'     => (string) $row['money'],
		),
		'sub'    => (string) $row['sub'],
		'date'   => array(
			'raw'  => (string) wp_date( 'Y-m-d', $rec['paidts'] > 0 ? (int) $rec['paidts'] : (int) $rec['crt'] ),
			'text' => (string) $row['date'],
		),
		'status' => array(
			'key'   => (string) $rec['st'],
			'label' => (string) $row['pill']['label'],
			'tones' => mankai_app_pill_tones( (string) $row['pill']['classes'] ),
		),
		'flags'  => $flags,
		'story'  => array(
			'text' => (string) $row['story']['text'],
			'tone' => (string) $row['story']['tone'],
		),
	);
}

/**
 * `list`: one page of the rail.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_list( array $args ) {
	return mankai_app_ws_list( mankai_app_print_orders_provider(), $args, 'mankai_app_shape_print_orders_row' );
}

/**
 * `pane`: the selected order's view (or the first-run welcome), server-made except the parts the browser draws from
 * data (`data.parts`, each with an empty placeholder in the markup; print-orders-parts.php, captured by
 * mankai_app_ws_pane()).
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_pane( array $args ) {
	return mankai_app_ws_pane( mankai_app_print_orders_provider(), $args, 'mankai_app_print_order_version' );
}

/**
 * `panels`: the panel root, server-made.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_panels( array $args ) {
	unset( $args );
	return mankai_app_ws_panels( mankai_app_print_orders_provider() );
}

/**
 * `panel`: one side panel of an order: what the `mankai_portal_entity_panel_html` handler answers for it
 * (mankai_portal_entity_panel_render_print_order()), without the panel form's save script (the screen saves it). A panel
 * drawn from data (tracking, shipping, problem, notes) is an empty placeholder in the markup and its data is in `parts`.
 *
 * @param array<string,mixed> $args id, panel.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_panel( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_print_orders_is_order( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	list( $answer, $parts ) = mankai_app_capture_parts(
		mankai_app_print_orders_part_shapers(),
		static function () use ( $id, $args ) {
			return mankai_app_ws_side_panel( 'print_order', $id, (string) ( $args['panel'] ?? '' ) );
		}
	);
	if ( is_array( $answer ) && ! empty( $answer['ok'] ) ) {
		$answer['data']['parts'] = $parts;
	}
	return $answer;
}

/**
 * Checks a write's order and version before it runs.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>|null The refusal, or null when the write may run.
 */
function mankai_app_print_orders_check( array $args ) {
	// The route's files (the status handler's function is in renderer.php), as the old handlers' requests load them.
	mankai_app_ws_prepare( mankai_app_print_orders_provider() );
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_print_orders_is_order( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_print_order_version( $id );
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
 * A write's answer from what the shared function returned: its refusal as the contract's code and the function's
 * words, or `{ id, message }`.
 *
 * @param int            $id      Order ID.
 * @param array|WP_Error $outcome What the shared function returned.
 * @param string         $message The words a success shows.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_answer( $id, $outcome, $message ) {
	if ( is_wp_error( $outcome ) ) {
		$code = in_array( $outcome->get_error_code(), array( 'not_found', 'not_order' ), true ) ? 'not_found' : 'invalid';
		return mankai_app_fail( $code, $outcome->get_error_message() );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}
	return mankai_app_ok(
		array(
			'id'      => (int) $id,
			'message' => (string) $message,
		)
	);
}

/**
 * `set_status`: the order's stage (the stage picker, the next step, Cancel order), through
 * mankai_portal_print_order_set_status(): the client is emailed when the status email is on.
 *
 * @param array<string,mixed> $args id, version, status.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_set_status( array $args ) {
	$refused = mankai_app_print_orders_check( $args );
	if ( $refused ) {
		return $refused;
	}
	$id      = (int) $args['id'];
	$outcome = mankai_portal_print_order_set_status( $id, (string) ( $args['status'] ?? '' ) );
	$words   = mankai_workspace_porders_script_strings();
	$message = is_array( $outcome ) ? sprintf( $words['porderStaged'], (string) $outcome['label'] ) : '';
	return mankai_app_print_orders_answer( $id, $outcome, $message );
}

/**
 * `set_flag`: rush, problem or archived on or off, through mankai_workspace_porders_set_flag().
 *
 * @param array<string,mixed> $args id, version, flag, value, note.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_set_flag( array $args ) {
	$refused = mankai_app_print_orders_check( $args );
	if ( $refused ) {
		return $refused;
	}
	$id      = (int) $args['id'];
	$outcome = mankai_workspace_porders_set_flag( $id, (string) ( $args['flag'] ?? '' ), ! empty( $args['value'] ), (string) ( $args['note'] ?? '' ) );
	return mankai_app_print_orders_answer( $id, $outcome, (string) mankai_app_print_orders_provider()['labels']['saved'] );
}

/**
 * `save_panel`: a side panel's form (tracking, shipping address, problem note), through the panel's own
 * mankai_workspace_porders_persist_*(), as the `mankai_portal_save_print_order_panel` handler saves it.
 *
 * @param array<string,mixed> $args id, version, panel and the panel's fields.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_save_panel( array $args ) {
	$refused = mankai_app_print_orders_check( $args );
	if ( $refused ) {
		return $refused;
	}
	$id     = (int) $args['id'];
	$panel  = (string) ( $args['panel'] ?? '' );
	$fields = mankai_workspace_porders_panel_fields();
	if ( ! isset( $fields[ $panel ] ) ) {
		return mankai_app_fail( 'invalid', __( 'Invalid request.', 'mankai-crm' ), array( 'panel' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}
	$in = array();
	foreach ( $fields[ $panel ] as $field ) {
		$in[ $field ] = (string) ( $args[ $field ] ?? '' );
	}
	$outcome = call_user_func( 'mankai_workspace_porders_persist_' . $panel, $id, $in );
	$notice  = is_array( $outcome ) && ! empty( $outcome['notice'] ) ? (string) $outcome['notice'] : __( 'Order updated.', 'mankai-crm' );
	return mankai_app_print_orders_answer( $id, $outcome, $notice );
}

/**
 * `save_notes`: the order's internal notes, through mankai_portal_print_order_save_notes(), as the
 * `mankai_portal_save_internal_notes` handler saves them.
 *
 * @param array<string,mixed> $args id, version, notes.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_save_notes( array $args ) {
	$refused = mankai_app_print_orders_check( $args );
	if ( $refused ) {
		return $refused;
	}
	$id = (int) $args['id'];
	mankai_portal_print_order_save_notes( $id, (string) ( $args['notes'] ?? '' ) );
	return mankai_app_print_orders_answer( $id, array(), __( 'Notes saved.', 'mankai-crm' ) );
}

/**
 * `strings`: the rail's words, the side panels' titles, and the view's questions and messages (the ones
 * cp-workspace.js and print-order-panels.js show).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_print_orders_op_strings( array $args ) {
	unset( $args );
	$provider = mankai_app_print_orders_provider();
	$words    = mankai_app_ws_strings( $provider ) + mankai_app_print_orders_view_words();
	$asks     = mankai_workspace_porders_script_strings();
	$panel    = mankai_portal_print_order_panel_words();
	foreach ( (array) $provider['panel_titles'] as $key => $title ) {
		$words[ 'panel_' . $key ] = (string) $title;
	}
	return mankai_app_ok(
		$words + array(
			'staged'         => (string) $asks['porderStaged'],
			'cancel_title'   => (string) $asks['porderCancelTitle'],
			'cancel_message' => (string) $asks['porderCancelMsg'],
			'cancel_ok'      => (string) $asks['porderCancel'],
			'problem_title'  => (string) $asks['porderProblemTitle'],
			'problem_text'   => (string) $asks['porderProblemMsg'],
			'problem_hint'   => (string) $asks['porderProblemPh'],
			'problem_ok'     => (string) $asks['porderProblemSave'],
			'saved'          => (string) $provider['labels']['saved'],
			'done'           => __( 'Done', 'mankai-crm' ),
			'error'          => __( 'Error', 'mankai-crm' ),
			'cancel'         => __( 'Cancel', 'mankai-crm' ),
			'keep'           => __( 'Keep editing', 'mankai-crm' ),
			'loading'        => __( 'Loading…', 'mankai-crm' ),
			'network'        => __( 'Network error. Please try again.', 'mankai-crm' ),
			'open_full_page' => __( 'Open the full page', 'mankai-crm' ),
			'panel_saved'    => (string) $panel['saved'],
			'panel_error'    => (string) $panel['error'],
			'panel_failed'   => (string) $panel['failed'],
		),
		array( 'writes' => mankai_app_resource_writes( 'print-orders' ) )
	);
}

require_once __DIR__ . '/print-orders-parts.php';
