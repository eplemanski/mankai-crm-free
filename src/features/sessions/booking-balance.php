<?php
/**
 * The Balance group of the session view's Booking details card, computed apart from its markup: the header row (what
 * is owed, or what was paid, with its pill) and the rows under it (the retainer and the remainder, or one row per
 * phase). The rows come from mankai_portal_session_booking_balance_rows() and what is owed is always the shared
 * ledger ($remaining, mankai_portal_calc_remaining()); nothing here adds or subtracts money. Every amount, word and
 * date is finished text. The PHP page prints the group from this data, and a screen that draws the group itself gets
 * the same data (src/app/resources/sessions-parts.php) and draws it with the booking row (assets/js/src/app/screens/
 * sessions/view/balance.js). The choice dialog the header opens (balance-choice.php) stays server-made.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the group is shown: the session has a value, has been paid something, or owes something.
 *
 * @param float $total     The billable total.
 * @param float $paid      What has been paid.
 * @param float $remaining What the ledger says is owed.
 * @param float $tol       Money tolerance.
 * @return bool
 */
function mankai_portal_session_balance_has_value( $total, $paid, $remaining, $tol ) {
	return (float) $total > $tol || (float) $paid > $tol || (float) $remaining > $tol;
}

/**
 * The header's pill: Overdue, Due soon, Due, or Paid.
 *
 * @param int  $session_id The session.
 * @param bool $due        Whether anything is owed.
 * @return array{class:string,label:string}
 */
function mankai_portal_session_balance_pill( $session_id, $due ) {
	$late = $due && function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $session_id );
	$soon = $due && ! $late && function_exists( 'mankai_portal_is_payment_due_soon' ) && mankai_portal_is_payment_due_soon( $session_id );
	if ( $late ) {
		return array(
			'class' => 'cp-admin-status--danger',
			'label' => __( 'Overdue', 'mankai-crm' ),
		);
	}
	if ( $soon ) {
		return array(
			'class' => 'cp-admin-status--warning',
			'label' => __( 'Due soon', 'mankai-crm' ),
		);
	}
	if ( $due ) {
		return array(
			'class' => 'cp-admin-status--warning',
			'label' => __( 'Due', 'mankai-crm' ),
		);
	}
	return array(
		'class' => 'cp-admin-status--success',
		'label' => __( 'Paid', 'mankai-crm' ),
	);
}

/**
 * The money as the page shows it.
 *
 * @param float  $amount   The amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_portal_session_balance_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_session_format_workspace_money' ) ) {
		return (string) mankai_portal_session_format_workspace_money( $amount, $currency );
	}
	return $currency . ' ' . number_format( (float) $amount, 2 );
}

/**
 * The Balance group's data, or null when the session has no value to show.
 *
 * @param int                 $session_id The session.
 * @param array<string,mixed> $ctx        tol, total, paid, remaining (floats, the ledger's), currency, retainer_display,
 *                                        needs_retainer (bool), actions (mankai_portal_session_booking_row_actions()).
 * @return array{label:string,calc_remaining:string,head:array<string,mixed>,rows:array<int,array<string,mixed>>,dialog:array{reminder:array<string,mixed>,last_reminded:string}}|null
 *         head and rows are mankai_portal_session_booking_row_data(); `dialog` is for the PHP page's choice dialog (the
 *         reminder button's own data) and is not handed to a screen.
 */
function mankai_portal_session_balance_data( $session_id, array $ctx ) {
	$tol       = (float) $ctx['tol'];
	$total     = (float) $ctx['total'];
	$paid      = (float) $ctx['paid'];
	$remaining = (float) $ctx['remaining'];
	$currency  = (string) $ctx['currency'];
	if ( ! mankai_portal_session_balance_has_value( $total, $paid, $remaining, $tol ) ) {
		return null;
	}
	$due    = $remaining > $tol;
	$pill   = mankai_portal_session_balance_pill( $session_id, $due );
	$amount = $due ? $remaining : ( $paid > $tol ? $paid : $total );
	$title  = $due ? __( 'Balance due', 'mankai-crm' ) : __( 'Payments', 'mankai-crm' );

	$head   = mankai_portal_session_booking_row_with_action(
		isset( $ctx['actions'] ) && is_array( $ctx['actions'] ) ? $ctx['actions'] : array(),
		! empty( $ctx['needs_retainer'] ) ? 'retainer' : 'remainder',
		array(
			'icon'         => 'dashicons-money-alt',
			'icon_mod'     => 'cp-sv-bd-row__icon--remainder',
			'title'        => $title,
			'meta'         => array( 'text' => mankai_portal_session_balance_money( $amount, $currency ) ),
			'status_class' => $pill['class'],
			'status_label' => $pill['label'],
			'dialog'       => 'cp-sv-balance-choice',
			'class'        => 'cp-sv-quick-payment',
		)
	);
	$remind = isset( $head['cta'] ) && is_array( $head['cta'] ) ? $head['cta'] : array();
	unset( $head['cta'] );

	$rows = function_exists( 'mankai_portal_session_booking_balance_rows' )
		? mankai_portal_session_booking_balance_rows(
			$session_id,
			array(
				'tol'              => $tol,
				'total'            => $total,
				'currency'         => $currency,
				'retainer_display' => (float) $ctx['retainer_display'],
			)
		)
		: array();
	foreach ( $rows as $i => $row ) {
		$row['sub_row'] = true;
		$row['static']  = true;
		$rows[ $i ]     = mankai_portal_session_booking_row_data( $row );
	}

	return array(
		'label'          => $title,
		'calc_remaining' => (string) $remaining,
		'head'           => mankai_portal_session_booking_row_data( $head ),
		'rows'           => array_values( $rows ),
		'dialog'         => array(
			'reminder'      => $remind,
			'last_reminded' => (string) ( $head['sub'] ?? '' ),
		),
	);
}

/**
 * The Balance group's markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_balance_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_balance_group( array $data ) {
	$html  = '<div class="cp-sv-bd-group cp-sv-bd-group--balance" role="group" aria-label="' . esc_attr( $data['label'] ) . '" data-cp-calc-remaining="' . esc_attr( $data['calc_remaining'] ) . '">';
	$html .= mankai_portal_session_render_booking_row( $data['head'] );
	if ( ! empty( $data['rows'] ) ) {
		$html .= '<div class="cp-sv-bd-subrows">';
		foreach ( $data['rows'] as $row ) {
			$html .= mankai_portal_session_render_booking_row( $row );
		}
		$html .= '</div>';
	}
	return $html . '</div>';
}
