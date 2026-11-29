<?php
/**
 * Session view: prioritized “Next Action” for admin (session-specific rules).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outstanding booking-detail actions, keyed by row. Unlike next-action, this
 * returns every open item so each row can carry its own copy and CTA.
 *
 * Booking details show what is already done; the Actions menu holds what you
 * can do. So rows only carry follow-ups on things already sent (reminders, the
 * client's form link) - attaching a questionnaire or a contract lives in
 * Actions, never on a row.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $ctx        Same context as next-action, plus optional `documents`.
 * @return array<string, array<string, mixed>> Keyed questionnaire|retainer|remainder|documents.
 */
function mankai_portal_session_booking_row_actions( $session_id, array $ctx ) {
	$session_id = absint( $session_id );
	$out        = array();
	if ( $session_id < 1 ) {
		return $out;
	}

	$current_status = isset( $ctx['current_status'] ) ? sanitize_key( (string) $ctx['current_status'] ) : '';
	if ( in_array( $current_status, array( 'canceled', 'cancelled', 'no_show', 'delivered' ), true ) ) {
		return $out;
	}

	$tol        = isset( $ctx['tol'] ) ? (float) $ctx['tol'] : ( defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01 );
	$remaining  = isset( $ctx['remaining'] ) ? (float) $ctx['remaining'] : 0.0;
	$q_done     = ! empty( $ctx['questionnaire_done'] );
	$q_form_ref = isset( $ctx['questionnaire_form_ref'] ) ? (string) $ctx['questionnaire_form_ref'] : '';
	$q_fill_url = isset( $ctx['questionnaire_fill_url'] ) ? (string) $ctx['questionnaire_fill_url'] : '';
	$needs_ret  = ! empty( $ctx['needs_retainer'] );
	$documents  = isset( $ctx['documents'] ) && is_array( $ctx['documents'] ) ? $ctx['documents'] : array();

	if ( '' !== $q_form_ref && '0' !== $q_form_ref && ! $q_done ) {
		$q_cta = array(
			'label' => __( 'Send reminder', 'mankai-crm' ),
			'kind'  => 'q_reminder',
			'id'    => 'cp-sv-q-send-reminder',
		);
		if ( function_exists( 'wp_create_nonce' ) ) {
			$q_cta['session_id'] = $session_id;
			$q_cta['nonce']      = wp_create_nonce( 'mankai_send_q_reminder_' . $session_id );
		}
		$q_rem_state          = function_exists( 'mankai_portal_session_apply_reminder_cta' )
			? mankai_portal_session_apply_reminder_cta( $q_cta, 'questionnaire', $session_id )
			: array();
		$out['questionnaire'] = array(
			'status_label' => __( 'Pending', 'mankai-crm' ),
			'status_class' => 'cp-admin-status--warning',
			'cta'          => $q_cta,
		);
		if ( function_exists( 'mankai_portal_obligation_reminder_row_sub' ) ) {
			$q_sub = mankai_portal_obligation_reminder_row_sub( '', $q_rem_state );
			if ( '' !== $q_sub ) {
				$out['questionnaire']['sub'] = $q_sub;
			}
		}
	} elseif ( '' !== $q_fill_url && ! $q_done ) {
		$out['questionnaire'] = array(
			'cta' => array(
				'label' => __( 'Open form', 'mankai-crm' ),
				'kind'  => 'link',
				'href'  => $q_fill_url,
			),
		);
	}

	// The contract is one of the session's documents: an unsigned contract is
	// covered by the Documents reminder below, and attaching one is an Action.

	if ( $needs_ret ) {
		$r_cta = array(
			'label'    => __( 'Send reminder', 'mankai-crm' ),
			'kind'     => 'pay_reminder',
			'pay_type' => 'retainer',
		);
		if ( function_exists( 'wp_create_nonce' ) ) {
			$r_cta['entity_id'] = $session_id;
			$r_cta['nonce']     = wp_create_nonce( 'mankai_portal_invoice_reminder' );
		}
		$r_rem_state     = function_exists( 'mankai_portal_session_apply_reminder_cta' )
			? mankai_portal_session_apply_reminder_cta( $r_cta, 'pay', $session_id, array( 'pay_type' => 'retainer' ) )
			: array();
		$out['retainer'] = array(
			'cta' => $r_cta,
		);
		if ( function_exists( 'mankai_portal_obligation_reminder_row_sub' ) ) {
			$r_sub = mankai_portal_obligation_reminder_row_sub( '', $r_rem_state );
			if ( '' !== $r_sub ) {
				$out['retainer']['sub'] = $r_sub;
			}
		}
	}

	$remainder_urgent = false;
	if ( $remaining > $tol ) {
		$pay_urgency      = function_exists( 'mankai_portal_session_balance_urgency' )
			? mankai_portal_session_balance_urgency( $session_id )
			: '';
		$remainder_urgent = in_array( $pay_urgency, array( 'due_now', 'due_soon', 'overdue' ), true );
	}
	if ( $remainder_urgent ) {
		$b_cta = array(
			'label'    => __( 'Send reminder', 'mankai-crm' ),
			'kind'     => 'pay_reminder',
			'pay_type' => 'balance',
		);
		if ( function_exists( 'wp_create_nonce' ) ) {
			$b_cta['entity_id'] = $session_id;
			$b_cta['nonce']     = wp_create_nonce( 'mankai_portal_invoice_reminder' );
		}
		$b_rem_state      = function_exists( 'mankai_portal_session_apply_reminder_cta' )
			? mankai_portal_session_apply_reminder_cta( $b_cta, 'pay', $session_id, array( 'pay_type' => 'balance' ) )
			: array();
		$out['remainder'] = array(
			'cta' => $b_cta,
		);
		if ( function_exists( 'mankai_portal_obligation_reminder_row_sub' ) ) {
			$b_sub = mankai_portal_obligation_reminder_row_sub( '', $b_rem_state );
			if ( '' !== $b_sub ) {
				$out['remainder']['sub'] = $b_sub;
			}
		}
	}

	$unsigned = 0;
	foreach ( $documents as $inst ) {
		if ( ! is_array( $inst ) ) {
			continue;
		}
		$signed = function_exists( 'mankai_portal_doc_is_signed' )
			? mankai_portal_doc_is_signed( $inst )
			: ( ! empty( $inst['signed'] ) || ! empty( $inst['signed_at'] ) );
		if ( ! $signed ) {
			++$unsigned;
		}
	}
	if ( $unsigned > 0 ) {
		$d_cta = array(
			'label' => __( 'Send reminder', 'mankai-crm' ),
			'kind'  => 'doc_reminder',
		);
		if ( function_exists( 'wp_create_nonce' ) ) {
			$d_cta['entity_id'] = $session_id;
			$d_cta['nonce']     = wp_create_nonce( 'mankai_portal_contract_reminder' );
		}
		$d_rem_state      = function_exists( 'mankai_portal_session_apply_reminder_cta' )
			? mankai_portal_session_apply_reminder_cta( $d_cta, 'sign', $session_id )
			: array();
		$out['documents'] = array(
			'status_label' => sprintf(
				/* translators: %d: unsigned document count */
				_n( '%d unsigned', '%d unsigned', $unsigned, 'mankai-crm' ),
				$unsigned
			),
			'status_class' => 'cp-admin-status--warning',
			'cta'          => $d_cta,
		);
		if ( function_exists( 'mankai_portal_obligation_reminder_row_sub' ) ) {
			$d_sub = mankai_portal_obligation_reminder_row_sub( '', $d_rem_state );
			if ( '' !== $d_sub ) {
				$out['documents']['sub'] = $d_sub;
			}
		}
	}

	return $out;
}

/**
 * Short date for booking-detail pills: "Sep 3" this year, "Sep 3, 2025" otherwise.
 *
 * Stored dates are site-local wall clock (current_time( 'mysql' ) or a Y-m-d
 * date), so they are formatted as such rather than converted from UTC.
 *
 * @param mixed $when Local date string, DateTimeInterface, or a timestamp from strtotime() of one.
 * @return string Empty when the date cannot be read.
 */
function mankai_portal_session_booking_pill_date( $when ) {
	if ( $when instanceof DateTimeInterface ) {
		$ts = strtotime( $when->format( 'Y-m-d H:i:s' ) );
	} elseif ( is_int( $when ) || ( is_string( $when ) && ctype_digit( $when ) ) ) {
		$ts = (int) $when;
	} else {
		$raw = is_scalar( $when ) ? trim( (string) $when ) : '';
		$ts  = '' !== $raw ? strtotime( $raw ) : false;
	}
	if ( ! $ts ) {
		return '';
	}
	$same_year = date_i18n( 'Y', $ts ) === date_i18n( 'Y' );
	return mankai_portal_client_date_wall( $same_year ? 'short' : 'short_year', (int) $ts );
}

/**
 * When a session's ledger payments first added up to an amount, and when the
 * newest one landed. Reads the payment history the invoice screens use, so it
 * lists exactly what the balance ledger counts.
 *
 * @param int    $session_id Session post ID.
 * @param float  $threshold  Amount to reach; 0 skips the running total.
 * @param string $currency   Session currency. Payments in another currency are not added up.
 * @return array{covered:string,last:string} Local date strings, '' when unknown.
 */
function mankai_portal_session_booking_payment_dates( $session_id, $threshold = 0.0, $currency = '' ) {
	$out        = array(
		'covered' => '',
		'last'    => '',
	);
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'mankai_portal_get_invoice_entity_payment_history_rows' ) ) {
		return $out;
	}
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$currency = strtoupper( trim( (string) $currency ) );
	$dated    = array();
	// Newest first from the builder; walk oldest first for the running total.
	foreach ( array_reverse( (array) mankai_portal_get_invoice_entity_payment_history_rows( $session_id, 0 ) ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( '' !== $currency && strtoupper( (string) ( $row['currency'] ?? '' ) ) !== $currency ) {
			continue;
		}
		$raw = (string) ( $row['paid_at'] ?? '' );
		if ( '' === $raw && ! empty( $row['payment_id'] ) ) {
			$raw = (string) get_post_field( 'post_date', absint( $row['payment_id'] ) );
		}
		$dated[] = array(
			'amount' => (float) ( $row['amount'] ?? 0 ),
			'raw'    => $raw,
		);
	}
	if ( empty( $dated ) ) {
		return $out;
	}
	$newest      = end( $dated );
	$out['last'] = (string) $newest['raw'];
	if ( (float) $threshold > $tol ) {
		$sum = 0.0;
		foreach ( $dated as $pay ) {
			$sum += $pay['amount'];
			if ( $sum >= (float) $threshold - $tol ) {
				$out['covered'] = (string) $pay['raw'];
				break;
			}
		}
	}
	return $out;
}

/**
 * Balance sub-rows for Booking details.
 *
 * Pay in full and deposit + plan: a Retainer row when the session has one,
 * then the rest of the price (Remainder; the payment mode names it when there
 * is no retainer). Phase billing: one row per phase with a quiet link to its
 * invoice. Amounts are the scheduled parts. What is still owed comes from the
 * shared ledger (mankai_portal_calc_remaining(), via the workspace payment facts),
 * never total minus paid.
 *
 * Nested rows print their state as text, not a pill: `sub` carries details
 * ("$100.00 left"), `status_label` the state ("Paid Sep 15", "Due Sep 20").
 * Only an overdue state is danger (red). The ledger's overdue flag belongs to
 * what is owed first: the retainer while it is unpaid, otherwise the rest.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $ctx        Optional: tol, total, currency, retainer_display (retainer incl. tax).
 * @return array<int, array<string, mixed>> Row specs for mankai_portal_session_render_booking_detail_row().
 */
function mankai_portal_session_booking_balance_rows( $session_id, array $ctx = array() ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'mankai_portal_session_workspace_payment_facts' ) ) {
		return array();
	}

	$tol        = isset( $ctx['tol'] ) ? (float) $ctx['tol'] : ( defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01 );
	$currency   = ! empty( $ctx['currency'] )
		? (string) $ctx['currency']
		: ( function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $session_id ) : 'USD' );
	$facts      = mankai_portal_session_workspace_payment_facts( $session_id );
	$plain      = static function ( $amount ) use ( $currency ) {
		if ( function_exists( 'mankai_portal_session_format_workspace_money' ) ) {
			return (string) mankai_portal_session_format_workspace_money( $amount, $currency );
		}
		return function_exists( 'mankai_portal_format_money_plain' )
			? (string) mankai_portal_format_money_plain( $amount, $currency )
			: $currency . ' ' . number_format( (float) $amount, 2 );
	};
	$row        = static function ( $key, $title, $sub, $amount_text, $tone, $label ) {
		return array(
			'key'          => $key,
			'title'        => $title,
			'sub'          => $sub,
			'meta'         => array( 'text' => $amount_text ),
			'status_class' => 'cp-admin-status--' . $tone,
			'status_label' => $label,
		);
	};
	$paid_label = static function ( $when ) {
		$on = mankai_portal_session_booking_pill_date( $when );
		return '' !== $on
			? sprintf(
				/* translators: %s: date the payment landed */
				__( 'Paid %s', 'mankai-crm' ),
				$on
			)
			: __( 'Paid', 'mankai-crm' );
	};
	$due_label  = static function ( $date, $late, $fallback, $soon = false ) {
		$on = $date instanceof DateTimeInterface ? mankai_portal_session_booking_pill_date( $date ) : '';
		if ( $late ) {
			return '' !== $on
				? sprintf(
					/* translators: %s: date the payment was due */
					__( 'Overdue since %s', 'mankai-crm' ),
					$on
				)
				: __( 'Overdue', 'mankai-crm' );
		}
		if ( $soon ) {
			return __( 'Payment required soon', 'mankai-crm' );
		}
		return '' !== $on
			? sprintf(
				/* translators: %s: due date */
				__( 'Due %s', 'mankai-crm' ),
				$on
			)
			: $fallback;
	};
	$left_label = static function ( $amount ) use ( $plain ) {
		return sprintf(
			/* translators: %s: amount still owed */
			__( '%s left', 'mankai-crm' ),
			$plain( $amount )
		);
	};
	$next_date  = static function ( $entity_id ) {
		if ( ! function_exists( 'mankai_portal_calc_next_due_date' ) ) {
			return null;
		}
		$next = mankai_portal_calc_next_due_date( $entity_id );
		return ( isset( $next['date'] ) && $next['date'] instanceof DateTimeInterface ) ? $next['date'] : null;
	};
	$is_late    = static function ( $entity_id ) {
		return function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $entity_id );
	};
	$is_soon    = static function ( $entity_id ) {
		return function_exists( 'mankai_portal_is_payment_due_soon' ) && mankai_portal_is_payment_due_soon( $entity_id );
	};
	$rows       = array();

	if ( ! empty( $facts['uses_phases'] ) ) {
		$n = 0;
		foreach ( (array) $facts['phases'] as $phase ) {
			if ( ! is_array( $phase ) ) {
				continue;
			}
			++$n;
			$title = sanitize_text_field( (string) ( $phase['title'] ?? '' ) );
			if ( '' === $title ) {
				$title = sprintf(
					/* translators: %d: phase ordinal */
					__( 'Phase %d', 'mankai-crm' ),
					$n
				);
			}
			$state = sanitize_key( (string) ( $phase['status'] ?? 'not_invoiced' ) );
			$iid   = isset( $phase['invoice_id'] ) ? absint( $phase['invoice_id'] ) : 0;
			if ( 'paid' === $state ) {
				$paid  = $iid > 0 ? mankai_portal_session_booking_payment_dates( $iid ) : array( 'last' => '' );
				$tone  = 'success';
				$label = $paid_label( $paid['last'] );
			} elseif ( 'invoiced' === $state ) {
				$late  = $iid > 0 && $is_late( $iid );
				$tone  = $late ? 'danger' : 'warning';
				$label = $due_label( $iid > 0 ? $next_date( $iid ) : null, $late, __( 'Invoiced', 'mankai-crm' ) );
			} else {
				$tone  = 'neutral';
				$label = __( 'Not invoiced yet', 'mankai-crm' );
			}
			$amount = ( isset( $phase['amount'] ) ? (float) $phase['amount'] : 0.0 ) + mankai_portal_phase_row_tax( $session_id, $phase ); // With its sales tax, on a plan that carries it.
			$spec   = $row( 'phase', $title, '', $plain( $amount ), $tone, $label );
			if ( $iid > 0 && function_exists( 'mankai_portal_get_admin_invoices_page_url' ) ) {
				$inv_url = (string) mankai_portal_get_admin_invoices_page_url( array( 'cp_invoice_id' => $iid ) );
				if ( '' !== $inv_url ) {
					$spec['cta'] = array(
						'label'   => __( 'Invoice', 'mankai-crm' ),
						'kind'    => 'link',
						'href'    => $inv_url,
						'new_tab' => false,
					);
				}
			}
			$rows[] = $spec;
		}
		return $rows;
	}

	$total     = isset( $ctx['total'] )
		? (float) $ctx['total']
		: ( function_exists( 'mankai_portal_get_billable_total_amount' ) ? (float) mankai_portal_get_billable_total_amount( $session_id ) : 0.0 );
	$remaining = max( 0.0, (float) $facts['remaining'] );
	$late_now  = $remaining > $tol && $is_late( $session_id );
	$soon_now  = $remaining > $tol && ! $late_now && $is_soon( $session_id );
	$ret       = mankai_portal_session_booking_retainer_figures( $session_id, $facts, $ctx, $tol );
	$ret_amt   = $ret['amount'];
	$ret_left  = $ret['left'];

	if ( $ret['has'] && $ret_amt > $tol ) {
		if ( $ret_left > $tol ) {
			// Owed first, so the ledger's overdue flag is the retainer's.
			$rows[] = $row(
				'retainer',
				__( 'Retainer', 'mankai-crm' ),
				$ret_left < $ret_amt - $tol ? $left_label( $ret_left ) : '',
				$plain( $ret_amt ),
				$late_now ? 'danger' : 'warning',
				$late_now ? __( 'Overdue', 'mankai-crm' ) : __( 'Due now', 'mankai-crm' )
			);
		} else {
			$paid_raw = (string) get_post_meta( $session_id, 'mankai_retainer_paid_at', true );
			if ( '' === $paid_raw ) {
				$dates    = mankai_portal_session_booking_payment_dates( $session_id, $ret_amt, $currency );
				$paid_raw = $dates['covered'];
			}
			/* translators: %s: coupon amount taken off the retainer */
			$ret_sub = $ret['relief'] > $tol ? sprintf( __( '%s off', 'mankai-crm' ), $plain( $ret['relief'] ) ) : '';
			$rows[]  = $row( 'retainer', __( 'Retainer', 'mankai-crm' ), $ret_sub, $plain( $ret_amt ), 'success', $paid_label( $paid_raw ) );
		}
	}

	$rest_amt  = max( 0.0, $total - $ret_amt );
	$rest_left = max( 0.0, $remaining - $ret_left );
	$is_plan   = 'deposit_and_plan' === $facts['mode'];
	$bits      = array();
	if ( $rest_left <= $tol ) {
		$dates = mankai_portal_session_booking_payment_dates( $session_id, 0.0, $currency );
		$tone  = 'success';
		$label = $paid_label( $dates['last'] );
	} else {
		$late     = $late_now && $ret_left <= $tol;
		$soon     = $soon_now && $ret_left <= $tol;
		$due_date = $next_date( $session_id );
		$tone     = $late ? 'danger' : 'warning';
		if ( $is_plan ) {
			$months = max( 0, (int) $facts['plan_months'] );
			$bits[] = $months > 0
				? sprintf(
					/* translators: %d: number of monthly installments */
					_n( '%d monthly payment', '%d monthly payments', $months, 'mankai-crm' ),
					$months
				)
				: __( 'Monthly payments', 'mankai-crm' );
		}
		if ( $rest_left < $rest_amt - $tol ) {
			$bits[] = $left_label( $rest_left );
		}
		$due_on = $due_date ? mankai_portal_session_booking_pill_date( $due_date ) : '';
		if ( $is_plan && ! $late && '' !== $due_on ) {
			$label = sprintf(
				/* translators: %s: next installment due date */
				__( 'Next due %s', 'mankai-crm' ),
				$due_on
			);
		} else {
			$label = $due_label( $due_date, $late, __( 'Not paid yet', 'mankai-crm' ), $soon );
		}
	}
	$rest_title = ( $ret['has'] && $ret_amt > $tol ) ? __( 'Remainder', 'mankai-crm' ) : (string) $facts['mode_label'];
	$rows[]     = $row( 'remainder', $rest_title, implode( ' · ', $bits ), $plain( $rest_amt ), $tone, $label );

	return $rows;
}

/**
 * Session payment_mode values surfaced in this pack (no milestone mode, no second plan engine).
 *
 * @param mixed $mode Raw meta or calculator value.
 * @return string pay_in_full|deposit_and_plan
 */
function mankai_portal_session_normalize_payment_mode( $mode ) {
	$mode = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $mode ) : strtolower( (string) $mode );
	return 'deposit_and_plan' === $mode ? 'deposit_and_plan' : 'pay_in_full';
}

/**
 * Returns the label for a session payment mode.
 *
 * @param mixed $mode Raw or normalized payment_mode.
 * @return string
 */
function mankai_portal_session_payment_mode_label( $mode ) {
	if ( 'deposit_and_plan' === mankai_portal_session_normalize_payment_mode( $mode ) ) {
		return __( 'Deposit + payment plan', 'mankai-crm' );
	}
	return __( 'Pay in full', 'mankai-crm' );
}

/**
 * Staff workspace money facts. Remaining is always the shared ledger.
 *
 * @param int $session_id Session post ID.
 * @return array{mode:string,mode_label:string,plan_months:int,retainer:float,remaining:float,phases:array<int,array<string,mixed>>,uses_phases:bool}
 */
function mankai_portal_session_workspace_payment_facts( $session_id ) {
	$session_id  = absint( $session_id );
	$uses_phases = function_exists( 'mankai_portal_project_entity_uses_milestone_billing' )
		&& mankai_portal_project_entity_uses_milestone_billing( $session_id );
	$mode        = function_exists( 'mankai_portal_get_payment_mode' )
		? mankai_portal_session_normalize_payment_mode( mankai_portal_get_payment_mode( $session_id ) )
		: mankai_portal_session_normalize_payment_mode( get_post_meta( $session_id, 'mankai_payment_mode', true ) );
	$remaining   = function_exists( 'mankai_portal_calc_remaining' )
		? max( 0.0, (float) mankai_portal_calc_remaining( $session_id ) )
		: 0.0;
	$retainer    = function_exists( 'mankai_portal_sanitize_decimal' )
		? (float) mankai_portal_sanitize_decimal( (string) get_post_meta( $session_id, 'mankai_retainer_amount', true ) )
		: (float) get_post_meta( $session_id, 'mankai_retainer_amount', true );
	$phases      = ( $uses_phases && function_exists( 'mankai_portal_get_project_milestones' ) )
		? (array) mankai_portal_get_project_milestones( $session_id )
		: array();

	return array(
		'mode'        => $uses_phases ? 'milestones' : $mode,
		'mode_label'  => $uses_phases ? __( 'Phase billing', 'mankai-crm' ) : mankai_portal_session_payment_mode_label( $mode ),
		'plan_months' => (int) get_post_meta( $session_id, 'mankai_plan_months', true ),
		'retainer'    => $uses_phases ? 0.0 : $retainer,
		'remaining'   => $remaining,
		'phases'      => $phases,
		'uses_phases' => $uses_phases,
	);
}

/**
 * Edit / Add Session: billing type + phase list (photography copy).
 *
 * Remaining on milestone Sessions is never total_amount − paid; the caller must
 * stamp `data-cp-calc-remaining` from {@see mankai_portal_calc_remaining()}.
 *
 * @param int  $session_id Session post ID (0 on add).
 * @param bool $locked     When true, billing type cannot leave phase billing.
 * @return void
 */
function mankai_portal_session_render_edit_phase_billing_fields( $session_id = 0, $locked = false ) {
	$session_id = absint( $session_id );
	$mode       = 'pay_in_full';
	if ( $session_id && function_exists( 'mankai_portal_project_get_billing_mode' ) ) {
		$resolved = mankai_portal_project_get_billing_mode( $session_id );
		if ( 'milestones' === $resolved ) {
			$mode = 'milestones';
		}
	}
	if ( $locked ) {
		$mode = 'milestones';
	}
	$phases = ( $session_id && function_exists( 'mankai_portal_get_project_milestones' ) )
		? (array) mankai_portal_get_project_milestones( $session_id )
		: array();
	$show   = ( 'milestones' === $mode );

	$ms_max = defined( 'MANKAI_PORTAL_PROJECT_MILESTONES_MAX' ) ? (int) MANKAI_PORTAL_PROJECT_MILESTONES_MAX : 30;
	if ( $ms_max < 1 ) {
		$ms_max = 30;
	}

	echo '<div class="cp-ep-field cp-se-billing-type">';
	echo '<label class="cp-ep-field__label" for="cp-se-billing-mode">' . esc_html__( 'Billing type', 'mankai-crm' ) . '</label>';
	if ( $locked ) {
		echo '<input type="hidden" name="cp_portal_session_meta[mankai_project_billing_mode]" value="milestones" />';
		echo '<select id="cp-se-billing-mode" class="cp-ep-input" disabled="disabled">';
	} else {
		echo '<select id="cp-se-billing-mode" class="cp-ep-input" name="cp_portal_session_meta[mankai_project_billing_mode]">';
	}
	echo '<option value="pay_in_full"' . selected( $mode, 'pay_in_full', false ) . '>' . esc_html__( 'Pay in full', 'mankai-crm' ) . '</option>';
	echo '<option value="milestones"' . selected( $mode, 'milestones', false ) . '>' . esc_html__( 'Phase billing', 'mankai-crm' ) . '</option>';
	echo '</select></div>';
	if ( $locked ) {
		echo '<p class="cp-se-value-help">' . esc_html__( 'Phase billing is locked because a phase invoice has a payment.', 'mankai-crm' ) . '</p>';
	}

	echo '<div id="cp-se-phases-wrap" class="cp-se-ms-wrap"' . ( $show ? '' : ' hidden' ) . ' data-cp-session-phases="1" data-cp-ms-max="' . esc_attr( (string) $ms_max ) . '">';
	echo '<div id="cp-se-phases-list" class="cp-se-ms-list">';
	$pi = 0;
	foreach ( $phases as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		mankai_portal_session_render_edit_phase_row( $pi, $row, $session_id );
		++$pi;
	}
	echo '</div>';
	echo '<p id="cp-se-ms-max-note" class="cp-se-value-help" hidden>' . esc_html(
		sprintf(
			/* translators: %d: max phase count */
			__( 'Maximum %d phases.', 'mankai-crm' ),
			$ms_max
		)
	) . '</p>';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm crm-btn--pill-outline" id="cp-se-add-phase">' . esc_html__( '+ Add phase', 'mankai-crm' ) . '</button>';
	mankai_portal_print_script_file(
		'mankai-session-milestones',
		'assets/js/session-milestones.js',
		array(
			'mankaiSeMsCfg' => array(
				'max'                  => $ms_max,
				'phTitle'              => __( 'e.g. Booking · Gallery', 'mankai-crm' ),
				'phDesc'               => __( 'Extra detail on the invoice', 'mankai-crm' ),
				'lblTitle'             => __( 'Title', 'mankai-crm' ),
				'lblTitleAria'         => __( 'Phase title', 'mankai-crm' ),
				'lblAmount'            => __( 'Amount', 'mankai-crm' ),
				'lblDesc'              => __( 'Description', 'mankai-crm' ),
				'strUp'                => __( 'Move up', 'mankai-crm' ),
				'strDown'              => __( 'Move down', 'mankai-crm' ),
				'strRemove'            => __( 'Remove phase', 'mankai-crm' ),
				'strToolbar'           => __( 'Reorder phase', 'mankai-crm' ),
				'strStatusNotInvoiced' => __( 'Not invoiced', 'mankai-crm' ),
			),
		)
	);
	echo '</div>';
}

/**
 * One Edit Session phase card (title + amount + optional description).
 *
 * @param int                  $index      Row index.
 * @param array<string, mixed> $row        Sanitized milestone row.
 * @param int                  $session_id Session post ID (0 on add).
 * @return void
 */
function mankai_portal_session_render_edit_phase_row( $index, array $row, $session_id = 0 ) {
	$index       = absint( $index );
	$session_id  = absint( $session_id );
	$mid         = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
	$title       = isset( $row['title'] ) ? (string) $row['title'] : '';
	$amount      = isset( $row['amount'] ) ? (string) $row['amount'] : '0.00';
	$row_desc    = isset( $row['description'] ) ? (string) $row['description'] : '';
	$iid         = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
	$sort        = isset( $row['sort'] ) ? absint( $row['sort'] ) : ( $index * 10 );
	$status      = isset( $row['status'] ) ? sanitize_key( (string) $row['status'] ) : 'not_invoiced';
	$uid         = 'cp-se-ph-' . $index;
	$base        = 'cp_portal_session_meta[mankai_project_milestones][' . $index . ']';
	$persisted   = ( $session_id > 0 ) ? '1' : '0';
	$show_remove = ( 0 === $session_id );

	$pill = array(
		'slug'  => 'not_invoiced',
		'label' => __( 'Not invoiced', 'mankai-crm' ),
	);
	if ( $iid > 0 && function_exists( 'mankai_portal_admin_milestone_invoice_pill_data' ) ) {
		$pill = mankai_portal_admin_milestone_invoice_pill_data( $iid );
	} elseif ( 'paid' === $status ) {
		$pill = array(
			'slug'  => 'paid',
			'label' => __( 'Paid', 'mankai-crm' ),
		);
	} elseif ( 'invoiced' === $status ) {
		$pill = array(
			'slug'  => 'open',
			'label' => __( 'Invoiced', 'mankai-crm' ),
		);
	}
	$pill_css = function_exists( 'mankai_portal_admin_milestone_invoice_status_css_slug' )
		? mankai_portal_admin_milestone_invoice_status_css_slug( (string) ( $pill['slug'] ?? '' ) )
		: 'muted';

	echo '<div class="cp-se-ms-card" data-cp-phase-row="1" data-cp-phase-status="' . esc_attr( $status ) . '" data-cp-ms-persisted="' . esc_attr( $persisted ) . '">';
	echo '<div class="cp-se-ms-card__row cp-se-ms-card__row--title-amt">';
	echo '<div class="cp-se-ms-card__title-wrap">';
	echo '<label class="cp-se-ms-card__field-label" for="' . esc_attr( $uid ) . '-title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input id="' . esc_attr( $uid ) . '-title" class="cp-se-ms-field cp-se-ms-title cp-se-ms-card__title-input" type="text" name="' . esc_attr( $base ) . '[title]" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr__( 'e.g. Booking · Gallery', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Phase title', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-se-ms-card__amount-wrap">';
	echo '<label class="cp-se-ms-card__field-label" for="' . esc_attr( $uid ) . '-amt">' . esc_html__( 'Amount', 'mankai-crm' ) . '</label>';
	echo '<input id="' . esc_attr( $uid ) . '-amt" class="cp-se-ms-field cp-se-ms-amt cp-se-ms-card__amount-input" type="number" step="0.01" min="0" name="' . esc_attr( $base ) . '[amount]" value="' . esc_attr( $amount ) . '" />';
	echo '</div>';
	echo '</div>';
	echo '<details class="cp-se-ms-desc-fold">';
	echo '<summary class="cp-se-ms-desc-fold__summary"><span class="cp-se-ms-card__desc-label">' . esc_html__( 'Description', 'mankai-crm' ) . '</span><span class="cp-se-ms-desc-fold__chev" aria-hidden="true">›</span></summary>';
	echo '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-desc">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<textarea id="' . esc_attr( $uid ) . '-desc" class="cp-se-ms-field cp-se-ms-desc cp-se-ms-card__desc" rows="2" name="' . esc_attr( $base ) . '[description]" placeholder="' . esc_attr__( 'Extra detail on the invoice', 'mankai-crm' ) . '">' . esc_textarea( $row_desc ) . '</textarea>';
	echo '</details>';
	echo '<input type="hidden" class="cp-se-ms-field cp-se-ms-id" name="' . esc_attr( $base ) . '[id]" value="' . esc_attr( $mid ) . '" />';
	echo '<input type="hidden" class="cp-se-ms-field cp-se-ms-invoice" name="' . esc_attr( $base ) . '[invoice_id]" value="' . esc_attr( (string) $iid ) . '" />';
	echo '<input type="hidden" class="cp-se-ms-field cp-se-ms-sort" name="' . esc_attr( $base ) . '[sort]" value="' . esc_attr( (string) $sort ) . '" />';
	echo '<footer class="cp-se-ms-card__footer">';
	echo '<div class="cp-se-ms-toolbar" role="toolbar" aria-label="' . esc_attr__( 'Reorder phase', 'mankai-crm' ) . '">';
	echo '<button type="button" class="crm-btn crm-btn--sm cp-se-ms-icon-btn cp-se-ms-field cp-se-ms-up" aria-label="' . esc_attr__( 'Move up', 'mankai-crm' ) . '"><span aria-hidden="true">↑</span></button>';
	echo '<button type="button" class="crm-btn crm-btn--sm cp-se-ms-icon-btn cp-se-ms-field cp-se-ms-down" aria-label="' . esc_attr__( 'Move down', 'mankai-crm' ) . '"><span aria-hidden="true">↓</span></button>';
	if ( $show_remove ) {
		echo '<button type="button" class="crm-btn crm-btn--danger crm-btn--sm cp-se-ms-icon-btn cp-se-ms-field cp-se-ms-remove" aria-label="' . esc_attr__( 'Remove phase', 'mankai-crm' ) . '"><span aria-hidden="true">×</span></button>';
	}
	echo '</div>';
	echo '<div class="cp-se-ms-footer-end">';
	echo '<span class="cp-admin-status cp-admin-status--' . esc_attr( $pill_css ) . '" role="status" data-cp-phase-status="' . esc_attr( $status ) . '">' . esc_html( (string) ( $pill['label'] ?? '' ) ) . '</span>';
	if ( $iid > 0 && function_exists( 'mankai_portal_get_admin_invoices_page_url' ) ) {
		$iurl = mankai_portal_get_admin_invoices_page_url( array( 'cp_invoice_id' => $iid ) );
		if ( $iurl ) {
			echo '<a class="cp-se-ms-inv-link" href="' . esc_url( $iurl ) . '">' . esc_html__( 'View invoice', 'mankai-crm' ) . '</a>';
		}
	}
	echo '</div>';
	echo '</footer>';
	echo '</div>';
}

/**
 * Format money for the session value sheet.
 *
 * @param mixed  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_portal_session_format_workspace_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( $amount, $currency );
	}
	return number_format( (float) $amount, 2, '.', ',' );
}

/**
 * Color tone for the client + session value card: paid, due, due soon, or overdue.
 *
 * @param int   $session_id Session post ID.
 * @param float $remaining  Ledger remaining.
 * @param float $tol        Money tolerance.
 * @return string paid|due|due_soon|overdue
 */
function mankai_portal_session_value_card_tone( $session_id, $remaining, $tol = 0.01 ) {
	$session_id = absint( $session_id );
	$remaining  = (float) $remaining;
	$tol        = (float) $tol;
	if ( $remaining <= $tol ) {
		return 'paid';
	}
	if ( $session_id > 0 && function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $session_id ) ) {
		return 'overdue';
	}
	if ( $session_id > 0 && function_exists( 'mankai_portal_is_payment_due_soon' ) && mankai_portal_is_payment_due_soon( $session_id ) ) {
		return 'due_soon';
	}
	return 'due';
}

/**
 * Session workspace value card: the PHP page's markup, from the card's data
 * (src/features/sessions/value-card.php).
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_session_render_workspace_time_log( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return;
	}
	echo mankai_portal_session_render_value_card( mankai_portal_session_value_card_data( $session_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * Open Add-action cards that belong to a session. Card table only — not action items.
 *
 * Belonging: card.project_id or card.session_id is the session; or object is the
 * session; or the object is a document / invoice / gallery parented to it.
 *
 * @param int $session_id Session post ID.
 * @return array<int, array<string, mixed>> Open card rows, oldest first.
 */
function mankai_portal_session_open_action_cards( $session_id ) {
	global $wpdb;

	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return array();
	}
	$remembered = mankai_portal_session_open_cards_memo( $session_id );
	if ( null !== $remembered ) {
		return $remembered;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && function_exists( 'get_post_type' ) && MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	if ( ! function_exists( 'mankai_conv_card_open_states' ) || ! function_exists( 'mankai_conv_cards_table' ) ) {
		return array();
	}

	$table = mankai_conv_cards_table();
	$open  = mankai_conv_card_open_states();
	if ( ! $open ) {
		return array();
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE state IN (' . implode( ',', array_fill( 0, count( $open ), '%s' ) ) . ') AND ( project_id = %d OR session_id = %d OR ( object_type = %s AND object_id = %d ) OR object_id = %d ) ORDER BY id ASC',
			array_merge( array( $table ), $open, array( $session_id, $session_id, 'session', $session_id, $session_id ) )
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		$rows = array();
	}

	$child_ids = mankai_portal_session_action_card_child_ids( $session_id );
	$rows      = array_merge( $rows, mankai_portal_session_child_action_card_rows( $table, $open, $child_ids ) );

	$out  = array();
	$seen = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = absint( $row['id'] ?? 0 );
		if ( ! $id || isset( $seen[ $id ] ) ) {
			continue;
		}
		if ( ! mankai_portal_session_action_card_belongs( $row, $session_id, $child_ids ) ) {
			continue;
		}
		$seen[ $id ] = true;
		$out[]       = $row;
	}

	return mankai_portal_session_open_cards_memo( $session_id, $out );
}

/**
 * Document / invoice / gallery post IDs parented to a session.
 *
 * @param int $session_id Session post ID.
 * @return int[]
 */
function mankai_portal_session_action_card_child_ids( $session_id ) {
	$session_id = absint( $session_id );
	$ids        = array();
	if ( $session_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return $ids;
	}

	$gallery_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $gallery_id ) {
		$ids[] = $gallery_id;
	}

	if ( ! function_exists( 'get_posts' ) ) {
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	if ( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		$gals = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => 'mankai_session_id',
				'meta_value'     => $session_id,
			)
		);
		foreach ( (array) $gals as $gid ) {
			$ids[] = absint( $gid );
		}
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
		$invs = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_INVOICE_CPT,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => 'mankai_invoice_source_project_id',
						'value' => $session_id,
					),
					array(
						'key'   => 'mankai_project_id',
						'value' => $session_id,
					),
					array(
						'key'   => 'mankai_session_id',
						'value' => $session_id,
					),
				),
			)
		);
		foreach ( (array) $invs as $iid ) {
			$ids[] = absint( $iid );
		}
	}

	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Whether an open card row belongs to a session.
 *
 * @param array<string, mixed> $card      Card row.
 * @param int                  $session_id Session post ID.
 * @param int[]                $child_ids Optional precomputed child object IDs.
 * @return bool
 */
function mankai_portal_session_action_card_belongs( array $card, $session_id, array $child_ids = array() ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return false;
	}

	if ( absint( $card['project_id'] ?? 0 ) === $session_id || absint( $card['session_id'] ?? 0 ) === $session_id ) {
		return true;
	}

	$object_type = sanitize_key( (string) ( $card['object_type'] ?? '' ) );
	$object_id   = absint( $card['object_id'] ?? 0 );
	if ( $object_id === $session_id && ( 'session' === $object_type || in_array( $object_type, array( 'document', 'invoice', 'gallery' ), true ) ) ) {
		return true;
	}

	if ( $object_id && in_array( $object_type, array( 'document', 'invoice', 'gallery' ), true ) ) {
		if ( in_array( $object_id, $child_ids, true ) ) {
			return true;
		}
		if ( function_exists( 'get_post_meta' ) ) {
			if ( absint( get_post_meta( $object_id, 'mankai_session_id', true ) ) === $session_id ) {
				return true;
			}
			if ( 'invoice' === $object_type && absint( get_post_meta( $object_id, 'mankai_invoice_source_project_id', true ) ) === $session_id ) {
				return true;
			}
			if ( in_array( $object_type, array( 'document', 'invoice' ), true ) && absint( get_post_meta( $object_id, 'mankai_project_id', true ) ) === $session_id ) {
				return true;
			}
			if ( 'gallery' === $object_type && absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) ) === $object_id ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * SQL IN-list of open card states (pending / viewed / in_progress).
 *
 * @return string Quoted, comma-separated states.
 */
function mankai_portal_open_custom_card_state_sql() {
	$open = function_exists( 'mankai_conv_card_open_states' )
		? mankai_conv_card_open_states()
		: array( 'pending', 'viewed', 'in_progress' );
	$open = array_values( array_filter( array_map( 'sanitize_key', (array) $open ) ) );
	if ( ! $open ) {
		$open = array( 'pending' );
	}
	return "'" . implode( "','", array_map( 'esc_sql', $open ) ) . "'";
}

/**
 * Returns whether the custom card schema and table helper are available.
 *
 * @return bool Card table is usable.
 */
function mankai_portal_open_custom_cards_ready() {
	return function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready()
		&& function_exists( 'mankai_conv_cards_table' );
}

/**
 * Session / project post IDs that have at least one open custom card.
 *
 * @return int[]
 */
function mankai_portal_post_ids_with_open_custom_cards() {
	global $wpdb;
	if ( ! mankai_portal_open_custom_cards_ready() || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return array();
	}
	$table = mankai_conv_cards_table();
	$in    = mankai_portal_open_custom_card_state_sql();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( "SELECT session_id, project_id FROM {$table} WHERE action_type = 'custom' AND state IN ({$in})", ARRAY_A );
	$ids  = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$sid = absint( $row['session_id'] ?? 0 );
		$pid = absint( $row['project_id'] ?? 0 );
		if ( $sid ) {
			$ids[ $sid ] = $sid;
		}
		if ( $pid ) {
			$ids[ $pid ] = $pid;
		}
	}
	return array_values( $ids );
}

/**
 * Whether this session/project has an open custom task card.
 *
 * @param int $post_id Session or project ID.
 * @return bool
 */
function mankai_portal_post_has_open_custom_card( $post_id ) {
	global $wpdb;
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! mankai_portal_open_custom_cards_ready() || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return false;
	}
	$table = mankai_conv_cards_table();
	$in    = mankai_portal_open_custom_card_state_sql();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$found = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM %i WHERE action_type = 'custom' AND state IN ({$in}) AND ( session_id = %d OR project_id = %d ) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is the quoted, esc_sql()ed fixed open states from mankai_portal_open_custom_card_state_sql().
			$table,
			$post_id,
			$post_id
		)
	);
	return absint( $found ) > 0;
}

/**
 * Title / due / thread-url teasers for a session's open custom cards.
 *
 * @param int $session_id Session post ID.
 * @param int $limit      Max rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_session_open_custom_card_teasers( $session_id, $limit = 8 ) {
	$session_id = absint( $session_id );
	$limit      = max( 1, absint( $limit ) );
	if ( $session_id < 1 || ! function_exists( 'mankai_portal_session_open_action_cards' ) ) {
		return array();
	}
	$out = array();
	foreach ( mankai_portal_session_open_action_cards( $session_id ) as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		if ( 'custom' !== sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ) {
			continue;
		}
		$due  = (string) ( $card['due_at'] ?? '' );
		$date = '';
		if ( '' !== $due ) {
			$ts = strtotime( $due );
			if ( $ts ) {
				$date = function_exists( 'wp_date' ) ? (string) mankai_portal_client_date( 'short_year', $ts ) : gmdate( 'M j, Y', $ts );
			}
		}
		$cid   = absint( $card['conversation_id'] ?? 0 );
		$url   = ( $cid && function_exists( 'mankai_conv_staff_thread_url' ) )
			? (string) mankai_conv_staff_thread_url( $cid )
			: '';
		$out[] = array(
			'id'              => absint( $card['id'] ?? 0 ),
			'title'           => (string) ( $card['title'] ?? '' ),
			'date'            => $date,
			'url'             => $url,
			'status'          => '',
			'due_at'          => $due,
			'conversation_id' => $cid,
		);
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}
