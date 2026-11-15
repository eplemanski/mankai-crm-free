<?php
/**
 * Add-ons on a session whose total a payment has locked.
 *
 * The ledger bills a session's locked total (mankai_billable_total_snapshot, set at
 * the first payment), not its lines. An add-on put on the session after that
 * used to change the lines only, so it was never billed. From now on every
 * add-on change moves the locked total by what changed: the add-on's line
 * amount (already after a session or "both" coupon) plus sales tax at the
 * session's own rate when its locked total carries tax. Only the change moves
 * it: the rest of the locked total is never recomputed.
 *
 * Add-ons that were already sitting unbilled when this shipped are not billed
 * by themselves. They show on the value card as "not billed", with one action
 * that adds them to the balance (mankai_portal_session_bill_unbilled_addons()).
 *
 * Loaded by value-summary.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_portal_bill_session_addons', 'mankai_portal_handle_bill_session_addons' );

/**
 * The booked add-on rows of an invoice line list, as label and pre-tax amount.
 *
 * @param mixed $lines Line rows (mankai_invoice_line_items meta, or the list after its filters).
 * @return array<int, array{label:string, amount:float}>
 */
function mankai_portal_session_addon_lines( $lines ) {
	$out = array();
	foreach ( is_array( $lines ) ? $lines : array() as $row ) {
		if ( ! is_array( $row ) || ( 'booking_addon' !== ( $row['source'] ?? '' ) && 0 !== strpos( (string) ( $row['id'] ?? '' ), 'booking_addon_' ) ) ) {
			continue;
		}
		$amount = (float) ( $row['amount'] ?? 0 );
		if ( $amount > 0 ) {
			$out[] = array(
				'label'  => (string) ( $row['label'] ?? '' ),
				'amount' => $amount,
			);
		}
	}
	return $out;
}

/**
 * The sales tax rate a locked session charges on an add-on: its own rate when
 * the locked total carries tax, none when the session was booked untaxed (a
 * rate the studio set later is not applied to it).
 *
 * @param int $session_id Session post ID.
 * @return float Percent.
 */
function mankai_portal_session_addon_tax_rate( $session_id ) {
	$tol  = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$snap = function_exists( 'mankai_portal_get_tax_total_snapshot' ) ? mankai_portal_get_tax_total_snapshot( $session_id ) : null;
	if ( null === $snap || (float) $snap <= $tol || ! function_exists( 'mankai_portal_get_effective_tax_rate' ) ) {
		return 0.0;
	}
	return max( 0.0, (float) mankai_portal_get_effective_tax_rate( $session_id ) );
}

/**
 * Pre-tax amount and sales tax of a set of add-on rows, taxed line by line as
 * the ledger taxes lines.
 *
 * @param array<int, array{label:string, amount:float}> $addons mankai_portal_session_addon_lines().
 * @param float                                         $rate   Tax percent.
 * @return array{amount:float, tax:float}
 */
function mankai_portal_session_addon_lines_cost( array $addons, $rate ) {
	$amount = 0.0;
	$tax    = 0.0;
	foreach ( $addons as $row ) {
		$amount += $row['amount'];
		$tax    += $rate > 0 ? mankai_portal_round_money( $row['amount'] * $rate / 100 ) : 0.0;
	}
	return array(
		'amount' => mankai_portal_round_money( $amount ),
		'tax'    => mankai_portal_round_money( $tax ),
	);
}

/**
 * Pre-tax dollars of a session's lines that its locked total does not hold:
 * the package price plus every line, less the locked total without its tax and
 * payment plan fee. 0 when nothing is locked, for phase billing, or when the
 * lines fit.
 *
 * @param int   $session_id Session post ID.
 * @param float $lines_sum  Pre-tax sum of the invoice lines to measure against.
 * @return float
 */
function mankai_portal_session_locked_gap( $session_id, $lines_sum ) {
	$snap = function_exists( 'mankai_portal_get_billable_total_snapshot' ) ? mankai_portal_get_billable_total_snapshot( $session_id ) : null;
	if ( null === $snap || ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) ) {
		return 0.0;
	}
	$tax  = function_exists( 'mankai_portal_get_tax_total_snapshot' ) ? (float) mankai_portal_get_tax_total_snapshot( $session_id ) : 0.0;
	$fee  = function_exists( 'mankai_portal_calc_finance_charge_amount' ) ? (float) mankai_portal_calc_finance_charge_amount( $session_id ) : 0.0;
	$base = function_exists( 'mankai_portal_get_total_amount' ) ? (float) mankai_portal_get_total_amount( $session_id ) : 0.0;
	return max( 0.0, mankai_portal_round_money( $base + (float) $lines_sum - ( (float) $snap - $tax - $fee ) ) );
}

/**
 * Move a session's locked total by an amount and its tax (negative to take it
 * back off). Nothing else in the locked total is recomputed. A session that
 * was paid in full and owes again is no longer marked fully received.
 *
 * @param int   $session_id Session post ID.
 * @param float $amount     Pre-tax dollars.
 * @param float $tax        Sales tax on them.
 * @return void
 */
function mankai_portal_session_move_locked_total( $session_id, $amount, $tax ) {
	$snap = function_exists( 'mankai_portal_get_billable_total_snapshot' ) ? mankai_portal_get_billable_total_snapshot( $session_id ) : null;
	if ( null === $snap ) {
		return;
	}
	$tax_snap = (float) mankai_portal_get_tax_total_snapshot( $session_id );
	update_post_meta( $session_id, 'mankai_billable_total_snapshot', (string) max( 0.0, mankai_portal_round_money( (float) $snap + (float) $amount + (float) $tax ) ) );
	update_post_meta( $session_id, 'mankai_tax_total_snapshot', (string) max( 0.0, mankai_portal_round_money( $tax_snap + (float) $tax ) ) );
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $session_id );
	}
	if ( function_exists( 'mankai_portal_calc_remaining' ) && mankai_portal_calc_remaining( $session_id ) > 0 ) {
		delete_post_meta( $session_id, 'mankai_payment_fully_received' );
		delete_post_meta( $session_id, 'mankai_payment_fully_received_at' );
	}
}

/**
 * Bill a change to a locked session's add-ons: what was added goes on the
 * locked total with its tax, what was removed comes back off.
 *
 * Add-ons the locked total never held (put on before this existed) are not
 * part of it, so removing add-ons first uses up that unbilled amount and only
 * the rest comes off what is owed. A session with no locked total is left
 * alone: its ledger adds the lines up as they are. Calling this twice with the
 * same lines changes nothing the second time.
 *
 * @param int   $session_id Session post ID.
 * @param mixed $old_lines  Invoice lines before the change.
 * @param mixed $new_lines  Invoice lines after it.
 * @return float What was added to (or, negative, taken off) the amount owed, tax included.
 */
function mankai_portal_session_bill_addon_change( $session_id, $old_lines, $new_lines ) {
	$session_id = absint( $session_id );
	$snap       = function_exists( 'mankai_portal_get_billable_total_snapshot' ) ? mankai_portal_get_billable_total_snapshot( $session_id ) : null;
	if ( null === $snap || ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) ) {
		return 0.0;
	}
	$tol  = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$rate = mankai_portal_session_addon_tax_rate( $session_id );
	$old  = mankai_portal_session_addon_lines_cost( mankai_portal_session_addon_lines( $old_lines ), $rate );
	$new  = mankai_portal_session_addon_lines_cost( mankai_portal_session_addon_lines( $new_lines ), $rate );
	$pre  = mankai_portal_round_money( $new['amount'] - $old['amount'] );
	if ( abs( $pre ) <= $tol ) {
		return 0.0;
	}
	$tax = mankai_portal_round_money( $new['tax'] - $old['tax'] );
	if ( $pre < 0 ) {
		// What the old lines held unbilled goes first: it was never part of what is owed.
		$old_sum = array_sum( array_map( 'floatval', array_column( is_array( $old_lines ) ? $old_lines : array(), 'amount' ) ) );
		$gap     = mankai_portal_session_locked_gap( $session_id, $old_sum );
		if ( $gap > $tol ) {
			$pre = -max( 0.0, mankai_portal_round_money( abs( $pre ) - $gap ) );
			$tax = -mankai_portal_round_money( abs( $pre ) * $rate / 100 );
		}
		if ( abs( $pre ) <= $tol ) {
			return 0.0;
		}
	}
	mankai_portal_session_move_locked_total( $session_id, $pre, $tax );
	return mankai_portal_round_money( $pre + $tax );
}

/**
 * After a session's add-ons were written (mankai_portal_session_write_booking_addons(), src/pro/session-addons/save.php):
 * the tax-rate lock as before, what a locked total owes for the change, and the
 * list counts.
 *
 * @param int   $session_id Session post ID.
 * @param mixed $old_lines  Invoice lines before the write.
 * @param mixed $new_lines  Invoice lines after it.
 * @return void
 */
function mankai_portal_session_addons_written( $session_id, $old_lines, $new_lines ) {
	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $session_id, true );
	}
	mankai_portal_session_bill_addon_change( $session_id, $old_lines, $new_lines );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'session' );
	}
}

/**
 * Add-ons on the session that its locked total does not hold: put on after the
 * first payment, before add-on changes were billed. Empty unless the lines the
 * locked total is missing are add-ons (anything else stays the invoice's
 * "Adjustment").
 *
 * @param int $session_id Session post ID.
 * @return array{amount:float, tax:float, labels:array<int, string>} amount 0.0 when there are none.
 */
function mankai_portal_session_unbilled_addons( $session_id ) {
	$none = array(
		'amount' => 0.0,
		'tax'    => 0.0,
		'labels' => array(),
	);
	$tol  = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( ! function_exists( 'mankai_portal_get_invoice_line_items' ) || ! function_exists( 'mankai_portal_sum_invoice_line_items' ) ) {
		return $none;
	}
	$addons = mankai_portal_session_addon_lines( mankai_portal_get_invoice_line_items( $session_id ) );
	$gap    = $addons ? mankai_portal_session_locked_gap( $session_id, (float) mankai_portal_sum_invoice_line_items( $session_id ) ) : 0.0;
	$all    = array_sum( array_column( $addons, 'amount' ) );
	if ( $gap <= $tol || $gap > $all + $tol ) {
		return $none;
	}

	// Which add-ons make up the missing amount: all of them, or the few whose prices add up to it.
	$picked = abs( $gap - $all ) <= $tol ? $addons : array();
	$count  = count( $addons );
	for ( $mask = 1; ! $picked && $count <= 10 && $mask < ( 1 << $count ); $mask++ ) {
		$set = array();
		foreach ( $addons as $i => $row ) {
			if ( $mask & ( 1 << $i ) ) {
				$set[] = $row;
			}
		}
		if ( abs( array_sum( array_column( $set, 'amount' ) ) - $gap ) <= $tol ) {
			$picked = $set;
		}
	}
	$labels = $picked ? array_values( array_filter( array_column( $picked, 'label' ) ) ) : array();
	return array(
		'amount' => $gap,
		'tax'    => mankai_portal_round_money( $gap * mankai_portal_session_addon_tax_rate( $session_id ) / 100 ),
		'labels' => $labels ? $labels : array( __( 'Add-ons', 'mankai-crm' ) ),
	);
}

/**
 * Put a session's unbilled add-ons on its balance: the locked total goes up by
 * their amount and tax, and the session's Activity says so.
 *
 * @param int $session_id Session post ID.
 * @return float What was added to the amount owed, tax included (0.0 when nothing was unbilled).
 */
function mankai_portal_session_bill_unbilled_addons( $session_id ) {
	$session_id = absint( $session_id );
	$unbilled   = mankai_portal_session_unbilled_addons( $session_id );
	if ( $unbilled['amount'] <= 0 ) {
		return 0.0;
	}
	mankai_portal_session_move_locked_total( $session_id, $unbilled['amount'], $unbilled['tax'] );
	$added = mankai_portal_round_money( $unbilled['amount'] + $unbilled['tax'] );
	if ( function_exists( 'mankai_portal_log_activity' ) ) {
		$currency = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $session_id ) : 'USD';
		$money    = static function ( $amount ) use ( $currency ) {
			return function_exists( 'mankai_portal_format_money_plain' ) ? (string) mankai_portal_format_money_plain( $amount, $currency ) : number_format( (float) $amount, 2 );
		};
		mankai_portal_log_activity(
			array(
				'session_id'  => $session_id,
				'type'        => 'payment_addon_billed',
				/* translators: %s: add-on names */
				'title'       => sprintf( __( 'Added to the balance: %s', 'mankai-crm' ), implode( ', ', $unbilled['labels'] ) ),
				/* translators: 1: amount added, 2: balance now due */
				'description' => sprintf( __( '%1$s added. The balance is now %2$s.', 'mankai-crm' ), $money( $added ), $money( function_exists( 'mankai_portal_calc_remaining' ) ? mankai_portal_calc_remaining( $session_id ) : 0 ) ),
				'metadata'    => array(
					'amount' => $unbilled['amount'],
					'tax'    => $unbilled['tax'],
				),
			)
		);
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'session' );
	}
	return $added;
}

/**
 * Whether the signed-in user may put a session's unbilled add-ons on its balance: an administrator with money
 * rights, who may open this session. The record check is the per-record one in src/shared/users.php; a missing
 * helper refuses instead of skipping the clause.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_user_can_bill_session_addons( $session_id ) {
	return current_user_can( 'manage_options' )
		&& ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || mankai_portal_user_can_manage_finance() )
		&& function_exists( 'mankai_portal_user_can_staff_access_entity' )
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), $session_id );
}

/**
 * Admin-post: the value card's "Add to balance" (the confirm dialog's form).
 *
 * @return void
 */
function mankai_portal_handle_bill_session_addons() {
	$session_id = isset( $_POST['session_id'] ) ? absint( wp_unslash( $_POST['session_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line; the action is per session.
	check_admin_referer( 'mankai_portal_bill_session_addons_' . $session_id, 'cp_portal_bill_addons_nonce' );
	if ( ! mankai_portal_user_can_bill_session_addons( $session_id ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}
	mankai_portal_session_bill_unbilled_addons( $session_id );
	$back = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) )
		: admin_url( 'admin.php?page=cp-ledger-portal-sessions&cp_session_id=' . $session_id );
	wp_safe_redirect( $back );
	exit;
}

/**
 * What the value card's "Add to balance" says: the sentence about what the client will then owe (every amount as the
 * page prints it), and the id its confirm dialog goes by. Null when there is nothing unbilled or the signed-in person
 * has no money rights.
 *
 * @param int    $session_id Session post ID.
 * @param string $currency   Display currency.
 * @return array{dialog:string, text:string}|null
 */
function mankai_portal_session_unbilled_card_data( $session_id, $currency ) {
	$unbilled = mankai_portal_session_unbilled_addons( $session_id );
	if ( $unbilled['amount'] <= 0 || ( function_exists( 'mankai_portal_user_can_manage_finance' ) && ! mankai_portal_user_can_manage_finance() ) ) {
		return null;
	}
	$money = static function ( $amount ) use ( $currency ) {
		return mankai_portal_session_format_workspace_money( $amount, $currency );
	};
	$owed  = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $session_id ) : 0.0;
	$added = mankai_portal_round_money( $unbilled['amount'] + $unbilled['tax'] );
	$names = implode( ', ', $unbilled['labels'] );
	$text  = $unbilled['tax'] > 0
		/* translators: 1: add-on names, 2: amount added, 3: price before tax, 4: sales tax, 5: balance after, 6: balance now */
		? sprintf( __( '%1$s was never billed. Adding it puts %2$s on the balance (%3$s plus %4$s sales tax): the client will owe %5$s instead of %6$s.', 'mankai-crm' ), $names, $money( $added ), $money( $unbilled['amount'] ), $money( $unbilled['tax'] ), $money( $owed + $added ), $money( $owed ) )
		/* translators: 1: add-on names, 2: amount added, 3: balance after, 4: balance now */
		: sprintf( __( '%1$s was never billed. Adding it puts %2$s on the balance: the client will owe %3$s instead of %4$s.', 'mankai-crm' ), $names, $money( $added ), $money( $owed + $added ), $money( $owed ) );
	return array(
		'dialog' => 'cp-sv-bill-addons-' . absint( $session_id ),
		'text'   => $text,
	);
}

/**
 * Under the value card's rows: "Add to balance" and its confirm dialog, which says what the client will then owe and
 * that nobody is emailed (src/shell/choice-dialog.php).
 *
 * @param int                                    $session_id Session post ID.
 * @param array{dialog:string, text:string}|null $data       mankai_portal_session_unbilled_card_data().
 * @return string Escaped markup, '' when there is nothing to offer.
 */
function mankai_portal_session_unbilled_markup( $session_id, $data ) {
	if ( ! is_array( $data ) || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return '';
	}
	$text = $data['text'];
	ob_start();
	echo '<div class="cp-sv-summary__unbilled"><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" data-cp-choice-dialog-open="' . esc_attr( $data['dialog'] ) . '">' . esc_html__( 'Add to balance', 'mankai-crm' ) . '</button></div>';
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => $data['dialog'],
			'label' => __( 'Add to balance', 'mankai-crm' ),
			'panes' => array(
				'confirm' => array(
					'title'  => __( 'Add this to what the client owes?', 'mankai-crm' ),
					'lede'   => static function () use ( $text ) {
						echo esc_html( $text );
					},
					'body'   => static function () {
						echo '<p class="cp-choice-dialog__note">' . esc_html__( 'The client is not emailed now. Their invoice and the next payment reminder show the new balance.', 'mankai-crm' ) . '</p>';
					},
					'footer' => static function () use ( $session_id ) {
						// The form wraps only the buttons: its fields and its two buttons are the footer bar (display: contents).
						echo '<form class="cp-choice-dialog__footer-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
						echo '<input type="hidden" name="action" value="mankai_portal_bill_session_addons" /><input type="hidden" name="session_id" value="' . esc_attr( (string) absint( $session_id ) ) . '" />';
						wp_nonce_field( 'mankai_portal_bill_session_addons_' . absint( $session_id ), 'cp_portal_bill_addons_nonce', false );
						echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
						echo '<button type="submit" class="crm-btn crm-btn--primary">' . esc_html__( 'Add to balance', 'mankai-crm' ) . '</button>';
						echo '</form>';
					},
				),
			),
		)
	);
	return (string) ob_get_clean();
}
