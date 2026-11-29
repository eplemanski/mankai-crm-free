<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client's invoice page (route billing, bill-pay.php): the invoice sheet,
 * the same document as its PDF (features/invoices/sheet-html.php), on the
 * left, and the pay panel on the right (below it on a phone), in the client
 * document frame (sheet-page.php). The panel's amount chips and gift card
 * dialog are assets/js/portal-invoice-pay.js; paying itself is bill-pay.php's
 * gateway script. Styles: assets/css/portal-invoice-view.css.
 */

/**
 * Whether Invoice view should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_iv_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Money as the portal shows it.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_portal_iv_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_home_money' ) ) {
		return (string) mankai_portal_home_money( $amount, $currency );
	}
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( (float) $amount, (string) $currency );
	}
	return number_format( (float) $amount, 2 );
}

/**
 * The day the invoice's next payment is due (Y-m-d), '' when none.
 *
 * @param int $entity_id Ledger post ID.
 * @return string
 */
function mankai_portal_iv_due_ymd( $entity_id ) {
	if ( function_exists( 'mankai_portal_inv_list_due_ymd' ) ) {
		return (string) mankai_portal_inv_list_due_ymd( $entity_id );
	}
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_calc_next_due_date' ) ) {
		return '';
	}
	$next = mankai_portal_calc_next_due_date( $entity_id );
	$dt   = $next['date'] ?? null;
	if ( $dt instanceof DateTimeImmutable ) {
		return $dt->format( 'Y-m-d' );
	}
	return '';
}

/**
 * Whether the ledger post is a session or a standalone invoice.
 *
 * @param int $entity_id Ledger post ID.
 * @return string session|invoice
 */
function mankai_portal_iv_kind( $entity_id ) {
	$pt = get_post_type( $entity_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return 'session';
	}
	return 'invoice';
}

/**
 * Where the invoice stands for the pay panel: open, overdue, paid or cancelled.
 *
 * @param float  $remaining What is left to pay.
 * @param string $status    The post's status.
 * @param bool   $overdue   Whether a payment is past due.
 * @return array<string,string> key, label, kicker, tally, pill.
 */
function mankai_portal_iv_status( $remaining, $status, $overdue ) {
	$status    = sanitize_key( (string) $status );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = (float) $remaining;
	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		return array(
			'key'    => 'cancelled',
			'label'  => __( 'Cancelled', 'mankai-crm' ),
			'kicker' => __( 'Cancelled', 'mankai-crm' ),
			'tally'  => __( 'Balance', 'mankai-crm' ),
			'pill'   => '',
		);
	}
	if ( $remaining <= $tol || 'paid' === $status ) {
		return array(
			'key'    => 'paid',
			'label'  => __( 'Paid', 'mankai-crm' ),
			'kicker' => __( 'Paid in full', 'mankai-crm' ),
			'tally'  => __( 'Balance', 'mankai-crm' ),
			'pill'   => 'cp-iv-pill--ok',
		);
	}
	if ( $overdue ) {
		return array(
			'key'    => 'overdue',
			'label'  => __( 'Overdue', 'mankai-crm' ),
			'kicker' => __( 'Past due', 'mankai-crm' ),
			'tally'  => __( 'Still due', 'mankai-crm' ),
			'pill'   => 'cp-iv-pill--wait',
		);
	}
	return array(
		'key'    => 'open',
		'label'  => __( 'Open', 'mankai-crm' ),
		'kicker' => __( 'Still due', 'mankai-crm' ),
		'tally'  => __( 'Still due', 'mankai-crm' ),
		'pill'   => '',
	);
}

/**
 * The client's gift cards with a balance, and what each would take off.
 *
 * @param int   $user_id   Client.
 * @param float $remaining What is left to pay.
 * @return array<int,array{code:string,bal:float,apply:float}>
 */
function mankai_portal_iv_gift_cards( $user_id, $remaining ) {
	$user_id   = absint( $user_id );
	$remaining = (float) $remaining;
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( $user_id < 1 || $remaining <= $tol || ! function_exists( 'mankai_gc_get_cards_for_user' ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) mankai_gc_get_cards_for_user( $user_id ) as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		$bal  = (float) ( $card['balance'] ?? 0 );
		$code = (string) ( $card['code'] ?? '' );
		if ( $bal <= $tol || '' === $code ) {
			continue;
		}
		$out[] = array(
			'code'  => $code,
			'bal'   => $bal,
			'apply' => min( $bal, $remaining ),
		);
	}
	return $out;
}

/**
 * The gift card dialog: the client's cards, or a code to enter, then a confirm.
 *
 * @param int    $entity_id   Ledger post ID.
 * @param float  $remaining   What is left to pay.
 * @param string $entity_type session|invoice.
 * @param string $currency    ISO code.
 * @param int    $user_id     Client (default: the current user).
 * @return string
 */
function mankai_portal_iv_gift_html( $entity_id, $remaining, $entity_type, $currency = '', $user_id = 0 ) {
	$entity_id   = absint( $entity_id );
	$remaining   = (float) $remaining;
	$entity_type = sanitize_key( $entity_type );
	$currency    = (string) $currency;
	$user_id     = absint( $user_id );
	$tol         = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( $entity_id < 1 || $remaining <= $tol || ! function_exists( 'mankai_gc_validate' ) ) {
		return '';
	}
	if ( ! in_array( $entity_type, array( 'session', 'invoice' ), true ) ) {
		$entity_type = 'session';
	}
	if ( $user_id < 1 && function_exists( 'get_current_user_id' ) ) {
		$user_id = absint( get_current_user_id() );
	}
	$cards = mankai_portal_iv_gift_cards( $user_id, $remaining );

	$html  = '<div class="cp-iv-gc-modal" hidden data-cp-iv-gc-modal>';
	$html .= '<div class="cp-iv-gc-modal-scrim" data-cp-iv-gc-close></div>';
	$html .= '<div class="cp-iv-gc-modal-panel" role="dialog" aria-modal="true" aria-labelledby="cp-iv-gc-title">';
	$html .= '<p class="cp-iv-settle-kicker" id="cp-iv-gc-title">' . esc_html__( 'Use a gift card', 'mankai-crm' ) . '</p>';
	$html .= '<p class="cp-iv-settle-lead">' . esc_html(
		$cards
			? __( 'Choose a card on your account.', 'mankai-crm' )
			: __( 'Enter a code', 'mankai-crm' )
	) . '</p>';
	if ( $cards ) {
		$html .= '<div class="cp-iv-gc-cards">';
		foreach ( $cards as $card ) {
			$html .= '<button type="button" class="cp-iv-gc-pick" data-cp-iv-gc-pick="' . esc_attr( $card['code'] ) . '">';
			$html .= '<span class="cp-iv-gc-pick-code">' . esc_html( $card['code'] ) . '</span>';
			$html .= '<span class="cp-iv-gc-pick-bal">' . esc_html( mankai_portal_iv_money( $card['bal'], $currency ) ) . '</span>';
			$html .= '</button>';
		}
		$html .= '</div>';
		$html .= '<button type="button" class="cp-iv-gc-enter" data-cp-iv-gc-enter aria-expanded="false">';
		$html .= '<span>' . esc_html__( 'Enter a code', 'mankai-crm' ) . '</span>';
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
		$html .= '</button>';
	}
	$html .= '<div class="cp-iv-gc-manual" data-cp-iv-gc-manual' . ( $cards ? ' hidden' : '' ) . '>';
	$html .= '<div class="cp-iv-field cp-iv-field--gift">';
	$html .= '<input type="text" spellcheck="false" autocomplete="off" inputmode="text" maxlength="19" placeholder="XXXX-XXXX-XXXX-XXXX" aria-label="' . esc_attr__( 'Gift card code', 'mankai-crm' ) . '" data-cp-iv-gc />';
	$html .= '<button type="button" data-cp-iv-gc-apply>' . esc_html__( 'Apply', 'mankai-crm' ) . '</button>';
	$html .= '</div></div>';
	$html .= '<div class="cp-iv-gift-confirm" data-cp-iv-gc-confirm hidden>';
	$html .= '<strong>' . esc_html__( 'Apply this gift card to the balance?', 'mankai-crm' ) . '</strong>';
	$html .= '<p>' . esc_html__( 'This deducts from the card and records a payment here.', 'mankai-crm' ) . '</p>';
	$html .= '<div class="cp-iv-gift-confirm-actions">';
	$html .= '<button type="button" data-cp-iv-gc-yes>' . esc_html__( 'Yes, apply', 'mankai-crm' ) . '</button>';
	$html .= '<button type="button" data-cp-iv-gc-no>' . esc_html__( 'Not yet', 'mankai-crm' ) . '</button>';
	$html .= '</div></div>';
	$html .= '<div class="cp-iv-gift-err" data-cp-iv-gc-err hidden role="alert"></div>';
	$html .= '<button type="button" class="cp-iv-gc-modal-cancel" data-cp-iv-gc-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	$html .= '</div></div>';
	return $html;
}

/**
 * "Apply a gift card", the link that opens the dialog ('' when gift cards are off or nothing is due).
 *
 * @param int    $entity_id   Ledger post ID.
 * @param float  $remaining   What is left to pay.
 * @param string $entity_type session|invoice.
 * @param string $class_name  The button's class: the white link of the pay panel by default.
 * @return string
 */
function mankai_portal_iv_gift_ask_html( $entity_id, $remaining, $entity_type, $class_name = 'cp-iv-gc-link' ) {
	$entity_id   = absint( $entity_id );
	$remaining   = (float) $remaining;
	$entity_type = sanitize_key( $entity_type );
	$tol         = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( $entity_id < 1 || $remaining <= $tol || ! function_exists( 'mankai_gc_validate' ) ) {
		return '';
	}
	if ( ! in_array( $entity_type, array( 'session', 'invoice' ), true ) ) {
		$entity_type = 'session';
	}

	return '<button type="button" class="' . esc_attr( $class_name ) . '" data-cp-iv-gc-open>' . esc_html__( 'Apply a gift card', 'mankai-crm' ) . '</button>';
}

/**
 * The pay panel: what is due and the gateway's pay button; or "Paid in full";
 * or why the invoice can't be paid online.
 *
 * @param array<string,mixed> $opts mankai_portal_render_invoice_view() options.
 * @return string
 */
function mankai_portal_iv_settle_html( $opts ) {
	$can_pay        = ! empty( $opts['can_pay'] );
	$paid           = ! empty( $opts['paid_full'] );
	$blocked        = (string) ( $opts['blocked_html'] ?? '' );
	$min_due        = (float) ( $opts['min_due'] ?? 0 );
	$remaining      = (float) ( $opts['remaining'] ?? 0 );
	$currency       = (string) ( $opts['currency'] ?? '' );
	$entity_id      = absint( $opts['entity_id'] ?? 0 );
	$user_id        = absint( $opts['user_id'] ?? 0 );
	$pp_ready       = ! empty( $opts['pp_ready'] );
	$active_gw      = (string) ( $opts['active_gw'] ?? 'paypal' );
	$kind           = (string) ( $opts['kind'] ?? 'session' );
	$overdue        = ! empty( $opts['overdue'] );
	$due_label      = (string) ( $opts['due_label'] ?? '' );
	$sym            = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$';
	$tol            = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$retainer_due   = ( $entity_id && function_exists( 'mankai_portal_unpaid_retainer_amount' ) )
		? (float) mankai_portal_unpaid_retainer_amount( $entity_id )
		: 0.0;
	$pay_focus      = isset( $_GET['cp_pay'] ) ? sanitize_key( wp_unslash( $_GET['cp_pay'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$focus_retainer = ( $retainer_due > $tol && 'balance' !== $pay_focus );
	if ( $focus_retainer ) {
		$min_due = $retainer_due;
	}
	$hero_amt  = $focus_retainer ? $retainer_due : $remaining;
	$min_val   = number_format( $min_due > 0 ? $min_due : 1, 2, '.', '' );
	$max_val   = number_format( max( 0, $remaining ), 2, '.', '' );
	$min_lbl   = mankai_portal_iv_money( $min_due > 0 ? $min_due : 1, $currency );
	$rest_lbl  = mankai_portal_iv_money( $remaining, $currency );
	$split     = abs( (float) $min_val - (float) $max_val ) > $tol;
	$is_stripe = ( 'stripe' === $active_gw );
	$pay_lbl   = $is_stripe ? __( 'Pay via Stripe', 'mankai-crm' ) : __( 'Pay via PayPal', 'mankai-crm' );
	$gw_name   = $is_stripe ? __( 'Stripe', 'mankai-crm' ) : __( 'PayPal', 'mankai-crm' );

	// A panel of its own in place of this one (an add-on's tip page, ?cp_pay=tip).
	$custom = (string) apply_filters( 'mankai_portal_invoice_pay_panel_override', '', $opts );
	if ( '' !== $custom || $paid || ! $can_pay ) {
		return '' !== $custom ? $custom : mankai_portal_iv_settle_closed_html( $paid, $blocked );
	}
	if ( ! $pp_ready ) {
		return mankai_portal_iv_no_processor_panel_html( $opts );
	}

	$html  = '<aside class="cp-iv-panel cp-iv-panel--' . esc_attr( $is_stripe ? 'stripe' : 'paypal' ) . '" aria-labelledby="cp-iv-settle-title">';
	$html .= '<div class="cp-iv-panel-head">';
	$html .= '<p class="cp-iv-wm" aria-hidden="true">';
	$html .= $is_stripe
		? '<span class="cp-iv-wm-stripe">stripe</span>'
		: '<span class="cp-iv-wm-paypal"><i>Pay</i><i>Pal</i></span>';
	$html .= '</p>';
	if ( function_exists( 'mankai_illust_status_markup' ) ) {
		if ( $overdue ) {
			$html .= mankai_illust_status_markup( 'invoice-overdue' );
		} elseif ( $focus_retainer ) {
			$html .= mankai_illust_status_markup( 'retainer-due' );
		}
	}
	$html .= '</div>';

	$html .= '<div class="cp-iv-pay" data-cp-bp-form data-project-id="' . esc_attr( (string) $entity_id ) . '" data-min="' . esc_attr( $min_val ) . '" data-max="' . esc_attr( $max_val ) . '">';
	$html .= '<p class="cp-iv-panel-kicker" id="cp-iv-settle-title">' . esc_html( $focus_retainer ? __( 'Retainer due', 'mankai-crm' ) : __( 'Still due', 'mankai-crm' ) ) . '</p>';
	$html .= '<p class="cp-iv-panel-amount">' . esc_html( mankai_portal_iv_money( $hero_amt, $currency ) ) . '</p>';
	if ( $due_label ) {
		$html .= '<p class="cp-iv-panel-due">' . esc_html(
			$overdue
				? sprintf( /* translators: %s: due date */ __( 'Was due %s', 'mankai-crm' ), $due_label )
				: sprintf( /* translators: %s: due date */ __( 'Due %s', 'mankai-crm' ), $due_label )
		) . '</p>';
	}
	$html .= '<div class="cp-iv-field">';
	$html .= '<span class="cp-iv-field-pre">' . esc_html( $sym ) . '</span>';
	$html .= '<input type="text" inputmode="decimal" value="' . esc_attr( $min_val ) . '" placeholder="0.00" data-cp-bp-amount aria-label="' . esc_attr__( 'Payment amount', 'mankai-crm' ) . '" />';
	$html .= '</div>';
	$html .= '<span class="cp-iv-err" data-cp-bp-error hidden></span>';
	if ( $split ) {
		$html .= '<div class="cp-iv-chips" role="group" aria-label="' . esc_attr__( 'Suggested amounts', 'mankai-crm' ) . '">';
		$html .= '<button type="button" class="is-on" data-cp-iv-amt="' . esc_attr( $min_val ) . '">'
			. esc_html(
				$focus_retainer
					? sprintf( /* translators: %s: formatted money */ __( 'Retainer %s', 'mankai-crm' ), $min_lbl )
					: sprintf( /* translators: %s: formatted money */ __( 'Minimum %s', 'mankai-crm' ), $min_lbl )
			)
			. '</button>';
		$html .= '<button type="button" data-cp-iv-amt="' . esc_attr( $max_val ) . '">'
			. esc_html( sprintf( /* translators: %s: formatted money */ __( 'The rest %s', 'mankai-crm' ), $rest_lbl ) )
			. '</button>';
		$html .= '</div>';
	}
	// Fields that ride along with the payment ([data-cp-bp-extra], sent by portal-bill-pay-gateway.js): the tip picker.
	$html .= (string) apply_filters( 'mankai_portal_invoice_pay_form_extras', '', $opts );
	$html .= '<button type="button" class="cp-iv-paybtn" data-cp-bp-pay data-cp-sheet-page-primary data-gateway="' . esc_attr( $active_gw ) . '">' . esc_html( $pay_lbl ) . '</button>';
	$html .= '<div class="cp-bp-msg" data-cp-bp-msg hidden></div>';
	$html .= '</div>';
	$html .= mankai_portal_iv_gift_ask_html( $entity_id, $remaining, $kind );
	$html .= mankai_portal_iv_gift_html( $entity_id, $remaining, $kind, $currency, $user_id );
	$html .= mankai_portal_iv_panel_end_html( $gw_name );
	$html .= '</aside>';
	return $html;
}

/**
 * The line a client reads in place of the pay panel when no payment processor is connected
 * (pp_ready is the booking page's own check, mankai_portal_gateway_is_ready(): the active gateway has its credentials).
 *
 * @return string Escaped text.
 */
function mankai_portal_iv_no_processor_html() {
	$studio = function_exists( 'mankai_portal_get_studio_name' ) ? trim( (string) mankai_portal_get_studio_name() ) : '';
	if ( '' === $studio ) {
		$studio = __( 'the studio', 'mankai-crm' );
	}
	/* translators: %s: the studio's name */
	return esc_html( sprintf( __( 'Online payment is not set up yet. Please contact %s to pay this invoice.', 'mankai-crm' ), $studio ) );
}

/**
 * The panel with no payment processor connected: the line above, and the gift card entry (a card is
 * redeemed here without a processor).
 *
 * @param array<string,mixed> $opts mankai_portal_render_invoice_view() options.
 * @return string
 */
function mankai_portal_iv_no_processor_panel_html( $opts ) {
	$entity_id = absint( $opts['entity_id'] ?? 0 );
	$remaining = (float) ( $opts['remaining'] ?? 0 );
	$kind      = (string) ( $opts['kind'] ?? 'session' );
	$html      = '<aside class="cp-iv-panel cp-iv-panel--off">';
	$html     .= '<div class="cp-iv-panel-quiet">' . mankai_portal_iv_no_processor_html() . '</div>';
	$html     .= mankai_portal_iv_gift_ask_html( $entity_id, $remaining, $kind, 'cp-iv-gc-open' );
	$html     .= mankai_portal_iv_gift_html( $entity_id, $remaining, $kind, (string) ( $opts['currency'] ?? '' ), absint( $opts['user_id'] ?? 0 ) );
	$html     .= mankai_portal_iv_panel_end_html();
	$html     .= '</aside>';
	return $html;
}

/**
 * The pay panel when there is nothing to pay online: "Paid in full", or why
 * the invoice can't be paid online.
 *
 * @param bool   $paid    Whether the invoice is paid in full.
 * @param string $blocked Why it can't be paid online (studio-authored HTML), '' for the default line.
 * @return string
 */
function mankai_portal_iv_settle_closed_html( $paid, $blocked ) {
	if ( $paid ) {
		$html = '<aside class="cp-iv-panel cp-iv-panel--paid">';
		if ( function_exists( 'mankai_illust_status_markup' ) ) {
			$html .= mankai_illust_status_markup( 'payment-received' );
		}
		$html .= '<div class="cp-iv-panel-quiet"><strong>' . esc_html__( 'Paid in full.', 'mankai-crm' ) . '</strong>';
		$html .= '<p>' . esc_html__( 'Nothing left on this invoice. Thank you.', 'mankai-crm' ) . '</p></div>';
		$html .= mankai_portal_iv_panel_end_html();
		$html .= '</aside>';
		return $html;
	}

	$html  = '<aside class="cp-iv-panel cp-iv-panel--off">';
	$html .= '<div class="cp-iv-panel-quiet">';
	$html .= $blocked
		? wp_kses_post( $blocked )
		: esc_html__( 'Online payments are not available for this invoice right now.', 'mankai-crm' );
	$html .= '</div>';
	$html .= mankai_portal_iv_panel_end_html();
	$html .= '</aside>';
	return $html;
}

/**
 * The panel's foot: the Paid stamp and who handles the checkout.
 *
 * @param string $gw_name Stripe or PayPal ('' for no line).
 * @return string
 */
function mankai_portal_iv_panel_end_html( $gw_name = '' ) {
	$html  = '<div class="cp-iv-panel-end">';
	$html .= '<span class="cp-iv-stampmark cp-iv-stampmark--paid" aria-hidden="true">' . esc_html__( 'Paid', 'mankai-crm' ) . '</span>';
	if ( $gw_name ) {
		$html .= '<p class="cp-iv-panel-foot">';
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
		$html .= '<span>' . esc_html( sprintf( /* translators: %s: Stripe or PayPal */ __( 'Secure checkout handled by %s.', 'mankai-crm' ), $gw_name ) ) . '</span>';
		$html .= '</p>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * The page's script and its data (window.mankaiPortalInvoicePay), with the
 * document frame's own (sheet-page.php). The route renders before wp_head(),
 * so they are registered here; the `cp-portal-` prefix keeps them through
 * mankai_portal_strip_theme_assets().
 *
 * @param array<string,mixed> $opts mankai_portal_render_invoice_view() options.
 * @return void
 */
function mankai_portal_iv_enqueue( array $opts ) {
	if ( function_exists( 'mankai_portal_sheet_page_enqueue' ) ) {
		mankai_portal_sheet_page_enqueue();
	}
	$js = 'assets/js/portal-invoice-pay.js';
	wp_enqueue_script( 'mankai-portal-invoice-pay', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js, MANKAI_PORTAL_VERSION ), true );
	wp_localize_script(
		'mankai-portal-invoice-pay',
		'mankaiPortalInvoicePay',
		array(
			'ajaxUrl'   => (string) ( $opts['ajax_url'] ?? '' ),
			'nonce'     => (string) ( $opts['nonce'] ?? '' ),
			'entityId'  => absint( $opts['entity_id'] ?? 0 ),
			'kind'      => (string) ( $opts['kind'] ?? 'session' ),
			'remaining' => number_format( (float) ( $opts['remaining'] ?? 0 ), 2, '.', '' ),
			'i18n'      => array(
				'enterFullCode' => __( 'Enter the full gift card code.', 'mankai-crm' ),
				'networkError'  => __( 'Network error. Please try again.', 'mankai-crm' ),
				'applyFailed'   => __( 'Error applying gift card.', 'mankai-crm' ),
				'applying'      => __( 'Applying…', 'mankai-crm' ),
			),
		)
	);
}

/**
 * The invoice's name for the page: its number and title, as the sheet's own
 * reference line shows them.
 *
 * @param int                 $entity_id Ledger post ID.
 * @param array<string,mixed> $model     mankai_portal_invoice_sheet_model().
 * @return string
 */
function mankai_portal_iv_name( $entity_id, array $model ) {
	$no    = (string) ( $model['inv_no'] ?? $entity_id );
	$title = trim( (string) ( $model['inv_title'] ?? '' ) );
	/* translators: %s: invoice number, e.g. 512 */
	$name = sprintf( __( 'Invoice #%s', 'mankai-crm' ), $no );
	return '' !== $title ? $name . ' · ' . $title : $name;
}

/**
 * The line under the invoice and its pay panel: a way to ask about a charge,
 * and the client's payment history.
 *
 * @return string
 */
function mankai_portal_iv_foot_html() {
	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$tx_url      = function_exists( 'mankai_portal_get_transactions_page_url' ) ? (string) mankai_portal_get_transactions_page_url() : '';

	$html = '<p class="cp-iv-foot"><span class="cp-iv-foot__part">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: message the studio link */
			esc_html__( 'Questions about a charge? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Questions about a charge? Get in touch with the studio.', 'mankai-crm' );
	}
	$html .= '</span>';
	if ( $tx_url ) {
		$html .= '<span class="cp-iv-foot__sep" aria-hidden="true">·</span><span class="cp-iv-foot__part"><a href="' . esc_url( $tx_url ) . '">' . esc_html__( 'View transaction history', 'mankai-crm' ) . '</a></span>';
	}
	return $html . '</p>';
}

/**
 * The bar pinned to a phone's screen while there is something to pay: the
 * amount and a button down to the pay panel.
 *
 * @param array<string,mixed> $opts mankai_portal_render_invoice_view() options.
 * @return string
 */
function mankai_portal_iv_bar_html( array $opts ) {
	if ( empty( $opts['can_pay'] ) || empty( $opts['pp_ready'] ) || ! empty( $opts['paid_full'] ) || ! function_exists( 'mankai_portal_sheet_page_bar_html' ) ) {
		return '';
	}
	return mankai_portal_sheet_page_bar_html(
		__( 'Still due', 'mankai-crm' ),
		mankai_portal_iv_money( (float) $opts['remaining'], (string) $opts['currency'] ),
		__( 'Pay now', 'mankai-crm' )
	);
}

/**
 * Client invoice view (session / general invoice): the invoice sheet beside the pay panel.
 *
 * @param int                 $entity_id Ledger post ID.
 * @param int                 $user_id   Current user.
 * @param array<string,mixed> $opts      Payment + chrome options.
 * @return string
 */
function mankai_portal_render_invoice_view( $entity_id, $user_id, $opts = array() ) {
	$entity_id = absint( $entity_id );
	$user_id   = absint( $user_id );
	if ( $entity_id < 1 ) {
		return '';
	}

	$opts = wp_parse_args(
		$opts,
		array(
			'kind'         => '',
			'can_pay'      => false,
			'paid_full'    => false,
			'blocked_html' => '',
			'min_due'      => 0.0,
			'remaining'    => 0.0,
			'currency'     => '',
			'overdue'      => false,
			'status'       => '',
			'nonce'        => '',
			'ajax_url'     => '',
			'active_gw'    => 'paypal',
			'pp_ready'     => false,
			'capture_msg'  => '',
		)
	);

	$kind              = sanitize_key( (string) $opts['kind'] );
	$opts['kind']      = '' !== $kind ? $kind : mankai_portal_iv_kind( $entity_id );
	$opts['entity_id'] = $entity_id;
	$opts['user_id']   = $user_id;
	$due_ymd           = mankai_portal_iv_due_ymd( $entity_id );
	$due_ts            = $due_ymd ? strtotime( $due_ymd . ' 12:00:00' ) : 0;
	$opts['due_label'] = $due_ts ? mankai_portal_client_date( 'short', $due_ts ) : '';

	// Every payment, as on the PDF the client can download from the header (a client's own-payments filter would make the page disagree with it).
	$model = mankai_portal_invoice_sheet_model( $entity_id, 0 );
	$face  = mankai_portal_iv_status( (float) $opts['remaining'], (string) $opts['status'], ! empty( $opts['overdue'] ) );
	$name  = mankai_portal_iv_name( $entity_id, $model );
	mankai_portal_iv_enqueue( $opts );

	$top = '<h1 class="screen-reader-text">' . esc_html( $name ) . '</h1>';
	if ( ! empty( $opts['capture_msg'] ) ) {
		$top .= '<div class="cp-iv-note" role="status">' . wp_kses_post( (string) $opts['capture_msg'] ) . '</div>';
	}

	return mankai_portal_sheet_page_html(
		array(
			'class' => 'cp-iv' . ( mankai_portal_iv_is_pwa_surface() ? ' cp-iv--pwa' : '' ),
			'attrs' => ' data-cp-iv data-inv="' . esc_attr( $face['key'] ) . '"',
			'top'   => $top,
			'sheet' => mankai_portal_sheet_page_frame_html( mankai_portal_invoice_sheet_html( $model, 'embed' ), $name ),
			'panel' => mankai_portal_iv_settle_html( $opts ),
			'foot'  => mankai_portal_iv_foot_html(),
			'bar'   => mankai_portal_iv_bar_html( $opts ),
		)
	);
}
