<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Transactions should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_txn_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Display label for a payment_method meta value.
 *
 * @param string $method Raw method key.
 * @return string
 */
function mankai_portal_transaction_payment_method_label( $method ) {
	$m   = strtolower( trim( (string) $method ) );
	$map = array(
		'stripe'        => __( 'Stripe', 'mankai-crm' ),
		'paypal'        => __( 'PayPal', 'mankai-crm' ),
		'card'          => __( 'Card', 'mankai-crm' ),
		'gift_card'     => __( 'Gift card', 'mankai-crm' ),
		'manual'        => __( 'Manual', 'mankai-crm' ),
		'check'         => __( 'Check', 'mankai-crm' ),
		'cash'          => __( 'Cash', 'mankai-crm' ),
		'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
		'ach'           => __( 'ACH', 'mankai-crm' ),
		'wire'          => __( 'Wire transfer', 'mankai-crm' ),
	);
	return isset( $map[ $m ] ) ? $map[ $m ] : ( $m ? ucfirst( $m ) : '' );
}

/**
 * Display label for a payment_type meta value.
 *
 * @param string $type Raw type key.
 * @return string
 */
function mankai_portal_transaction_payment_type_label( $type ) {
	$t   = strtolower( str_replace( '-', '_', trim( (string) $type ) ) );
	$map = array(
		'retainer'        => __( 'Retainer', 'mankai-crm' ),
		'pay_in_full'     => __( 'Pay in full', 'mankai-crm' ),
		'session_payment' => __( 'Session payment', 'mankai-crm' ),
		'planning_fee'    => __( 'Planning fee', 'mankai-crm' ),
		'balance'         => __( 'Balance', 'mankai-crm' ),
		'deposit'         => __( 'Deposit', 'mankai-crm' ),
		'invoice'         => __( 'Invoice', 'mankai-crm' ),
		'adjustment'      => __( 'Adjustment', 'mankai-crm' ),
		'tip'             => __( 'Tip', 'mankai-crm' ),
	);
	return isset( $map[ $t ] ) ? $map[ $t ] : ( $t ? mankai_get_payment_type_label( $t ) : '' );
}

/**
 * What one payment was, for the client's payments list: a balance payment by what it did (Partial payment, Final
 * payment, Paid in full), as on the invoice; any other type by the list's own words.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $type       Its payment_type.
 * @return string
 */
function mankai_portal_transaction_kind_label( $payment_id, $type ) {
	if ( in_array( sanitize_key( (string) $type ), array( 'pay_in_full', 'installment', 'payoff' ), true ) && function_exists( 'mankai_portal_payment_kind_label' ) ) {
		return mankai_portal_payment_kind_label( $payment_id, $type );
	}
	return mankai_portal_transaction_payment_type_label( $type );
}

/**
 * Same brand glyphs as admin Payment records (staff renderer is not loaded here).
 *
 * @param string $method Raw payment_method meta.
 * @return string
 */
function mankai_portal_transaction_method_icon_html( $method ) {
	if ( function_exists( 'mankai_portal_admin_finance_pr_payment_method_icon_html' ) ) {
		return mankai_portal_admin_finance_pr_payment_method_icon_html( $method );
	}

	$m       = strtolower( sanitize_key( (string) $method ) );
	$aliases = array(
		'credit_card' => 'card',
		'creditcard'  => 'card',
		'cc'          => 'card',
		'ach'         => 'bank_transfer',
		'wire'        => 'bank_transfer',
		'bank'        => 'bank_transfer',
		'cheque'      => 'check',
		'giftcard'    => 'gift_card',
		'gift'        => 'gift_card',
		'stripe_card' => 'stripe',
		'stripe_ach'  => 'stripe',
	);
	if ( isset( $aliases[ $m ] ) ) {
		$m = $aliases[ $m ];
	}
	if ( '' === $m ) {
		return '';
	}

	$stripe = '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<rect width="24" height="24" rx="6" fill="#635BFF"/>'
		. '<svg x="5" y="5" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">'
		. '<path fill="#fff" d="M13.976 9.15c-2.172-.806-3.356-1.426-3.356-2.409 0-.831.683-1.305 1.901-1.305 2.227 0 4.515.858 6.09 1.631l.89-5.494C18.252.975 15.697 0 12.165 0 9.667 0 7.589.654 6.104 1.872 4.56 3.147 3.757 4.992 3.757 7.218c0 4.039 2.467 5.76 6.476 7.219 2.585.92 3.445 1.574 3.445 2.583 0 .98-.84 1.545-2.354 1.545-1.875 0-4.965-.921-6.99-2.109l-.9 5.555C5.175 22.99 8.385 24 11.714 24c2.641 0 4.843-.624 6.328-1.813 1.664-1.305 2.525-3.236 2.525-5.732 0-4.128-2.524-5.851-6.594-7.305z"/>'
		. '</svg></svg>';
	$paypal = '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<rect width="24" height="24" rx="6" fill="#F0F4F8"/>'
		. '<svg x="5" y="3.25" width="14" height="17.5" viewBox="0 0 256 302" aria-hidden="true">'
		. '<path fill="#253B80" d="M217.168 23.507C203.234 7.625 178.046.816 145.823.816h-93.52A13.39 13.39 0 0 0 39.076 12.11L.136 259.077c-.774 4.87 2.997 9.28 7.933 9.28h57.736l14.5-91.971l-.45 2.88c1.033-6.501 6.593-11.296 13.177-11.296h27.436c53.898 0 96.101-21.892 108.429-85.221c.366-1.873.683-3.696.957-5.477q-2.334-1.236 0 0c3.671-23.407-.025-39.34-12.686-53.765"/><path fill="#253B80" d="M102.397 68.84a11.7 11.7 0 0 1 5.053-1.14h73.318c8.682 0 16.78.565 24.18 1.756a102 102 0 0 1 6.177 1.182a90 90 0 0 1 8.59 2.347c3.638 1.215 7.026 2.63 10.14 4.287c3.671-23.416-.026-39.34-12.687-53.765C203.226 7.625 178.046.816 145.823.816H52.295C45.71.816 40.108 5.61 39.076 12.11L.136 259.068c-.774 4.878 2.997 9.282 7.925 9.282h57.744L95.888 77.58a11.72 11.72 0 0 1 6.509-8.74"/><path fill="#179BD7" d="M228.897 82.749c-12.328 63.32-54.53 85.221-108.429 85.221H93.024c-6.584 0-12.145 4.795-13.168 11.296L61.817 293.621c-.674 4.262 2.622 8.124 6.934 8.124h48.67a11.71 11.71 0 0 0 11.563-9.88l.474-2.48l9.173-58.136l.591-3.213a11.71 11.71 0 0 1 11.562-9.88h7.284c47.147 0 84.064-19.154 94.852-74.55c4.503-23.15 2.173-42.478-9.739-56.054c-3.613-4.112-8.1-7.508-13.327-10.28c-.283 1.79-.59 3.604-.957 5.477"/><path fill="#222D65" d="M216.952 72.128a90 90 0 0 0-5.818-1.49a110 110 0 0 0-6.177-1.174c-7.408-1.199-15.5-1.765-24.19-1.765h-73.309a11.6 11.6 0 0 0-5.053 1.149a11.68 11.68 0 0 0-6.51 8.74l-15.582 98.798l-.45 2.88c1.025-6.501 6.585-11.296 13.17-11.296h27.444c53.898 0 96.1-21.892 108.428-85.221c.367-1.873.675-3.688.958-5.477q-4.682-2.47-10.14-4.279a83 83 0 0 0-2.77-.865"/>'
		. '</svg></svg>';
	$svgs   = array(
		'stripe'        => $stripe,
		'paypal'        => $paypal,
		'card'          => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#1e293b"/><rect x="4.5" y="7" width="15" height="10" rx="1.75" fill="#fff"/><rect x="4.5" y="9.25" width="15" height="2.25" fill="#334155"/><rect x="6.25" y="13.5" width="4.5" height="1.5" rx="0.4" fill="#94a3b8"/></svg>',
		'bank_transfer' => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#334155"/><path fill="#fff" d="M12 5.5L19 9v1.5H5V9l7-3.5zm-5 6h1.75v4.25H7V11.5zm3.25 0H12v4.25h-1.75V11.5zm3.25 0h1.75v4.25H13.5V11.5zm3.25 0H18.5v4.25H16.75V11.5zM5.5 17.25h13V19h-13v-1.75z"/></svg>',
		'cash'          => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#15803d"/><rect x="4.75" y="7.5" width="14.5" height="9" rx="1.5" fill="#fff"/><circle cx="12" cy="12" r="2.35" fill="none" stroke="#15803d" stroke-width="1.5"/><circle cx="7.35" cy="12" r="0.9" fill="#86efac"/><circle cx="16.65" cy="12" r="0.9" fill="#86efac"/></svg>',
		'check'         => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#475569"/><rect x="4.75" y="7" width="14.5" height="10" rx="1.25" fill="#fff"/><path fill="none" stroke="#475569" stroke-width="1.25" stroke-linecap="round" d="M7 10h6.5M7 12.5h10M7 15h4"/><path fill="none" stroke="#16a34a" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" d="M14.2 14.1l1.35 1.35 2.55-2.7"/></svg>',
		'manual'        => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#64748b"/><path fill="#fff" d="M14.85 6.35a1.6 1.6 0 0 1 2.26 2.26l-.7.7-2.26-2.26.7-.7zm-1.41 1.41l2.26 2.26-5.66 5.66H7.78v-2.26l5.66-5.66z"/></svg>',
		'gift_card'     => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#be185d"/><path fill="#fff" d="M7 10.25h10c.7 0 1.25.55 1.25 1.25v6c0 .7-.55 1.25-1.25 1.25H7c-.7 0-1.25-.55-1.25-1.25v-6c0-.7.55-1.25 1.25-1.25zm4.25 0v8.5h1.5v-8.5h-1.5zM5.75 12.5h12.5v1.5H5.75v-1.5zm6.25-2.25c-1.15-1.7-2.85-1.85-2.85-.75 0 .7.7 1.15 1.45 1.6.35.2.85.45 1.4.7.55-.25 1.05-.5 1.4-.7.75-.45 1.45-.9 1.45-1.6 0-1.1-1.7-.95-2.85.75z"/></svg>',
		'other'         => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#94a3b8"/><circle cx="8" cy="12" r="1.35" fill="#fff"/><circle cx="12" cy="12" r="1.35" fill="#fff"/><circle cx="16" cy="12" r="1.35" fill="#fff"/></svg>',
	);
	if ( ! isset( $svgs[ $m ] ) ) {
		$m = 'other';
	}

	return '<span class="cp-pr-method-icon cp-pr-method-icon--' . esc_attr( $m ) . '">' . $svgs[ $m ] . '</span>';
}

/**
 * Method glyph + label for portal rows (same marks as admin Payment records).
 *
 * @param string $method_key   Raw payment_method meta.
 * @param string $method_label Already-translated label.
 * @return string
 */
function mankai_portal_transaction_method_cell_html( $method_key, $method_label ) {
	$icon  = $method_key ? mankai_portal_transaction_method_icon_html( $method_key ) : '';
	$label = $method_label ? $method_label : '-';
	return '<span class="cp-pr-method-cell">' . $icon . '<span class="cp-pr-method-label">' . esc_html( $label ) . '</span></span>';
}

// Transactions page renderers.

/**
 * Distinct filter values for the transactions table columns.
 *
 * @param int[] $payment_ids Payment post IDs already loaded.
 * @return array{methods:array<string,string>,types:array<string,string>,accounts:array<string,string>}
 */
function mankai_portal_transactions_filter_options( array $payment_ids ) {
	$methods  = array();
	$types    = array();
	$accounts = array();

	foreach ( $payment_ids as $pid ) {
		$m      = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_method', true ) );
		$t      = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_type', true ) );
		$linked = absint( get_post_meta( $pid, 'mankai_project_id', true ) );
		if ( $m ) {
			$methods[ $m ] = mankai_portal_transaction_payment_method_label( $m );
		}
		if ( $t ) {
			$types[ $t ] = mankai_portal_transaction_payment_type_label( $t );
		}
		if ( $linked ) {
			$can_access = false;
			if ( function_exists( 'mankai_portal_user_can_access_session' ) && mankai_portal_user_can_access_session( get_current_user_id(), $linked ) ) {
				$can_access = true;
			} elseif ( function_exists( 'mankai_portal_user_can_access_general_invoice' ) && mankai_portal_user_can_access_general_invoice( get_current_user_id(), $linked ) ) {
				$can_access = true;
			}
			if ( $can_access ) {
				$title = get_the_title( $linked );
				if ( $title ) {
					$accounts[ (string) $linked ] = $title;
				}
			}
		} else {
			$cat = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_category', true ) );
			$lbl = __( 'Account', 'mankai-crm' );
			if ( 'planning_fee' === $cat ) {
				$lbl = __( 'Planning fee', 'mankai-crm' );
			} elseif ( 'manual_adjustment' === $cat ) {
				$lbl = __( 'Manual adjustment', 'mankai-crm' );
			} elseif ( 'selection_extras' === $cat ) {
				$lbl = __( 'Additional image selections', 'mankai-crm' );
			} elseif ( 'print_order' === $cat ) {
				$lbl = __( 'Print order', 'mankai-crm' );
			} elseif ( $cat ) {
				$lbl = mankai_portal_transaction_payment_type_label( $cat );
			}
			$accounts[ 'cat_' . ( $cat ? $cat : 'none' ) ] = $lbl;
		}
	}
	ksort( $methods );
	ksort( $types );
	asort( $accounts );

	return array(
		'methods'  => $methods,
		'types'    => $types,
		'accounts' => $accounts,
	);
}

/**
 * Column header that is itself the filter dropdown (admin payment-records pattern).
 *
 * @param string               $key        Filter key: account|method|type.
 * @param string               $label      Default column label.
 * @param string               $all_label  Empty-value option label.
 * @param array<string,string> $options    Value => label.
 * @return string
 */
function mankai_portal_transactions_th_filter( $key, $label, $all_label, array $options ) {
	$key   = sanitize_key( (string) $key );
	$html  = '<div class="cp-txn-th-filter" data-cp-txn-th-filter="' . esc_attr( $key ) . '">';
	$html .= '<button type="button" class="cp-txn-th-filter__btn" aria-expanded="false" aria-haspopup="listbox">';
	$html .= '<span class="cp-txn-th-filter__label" data-default="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</span>';
	$html .= '<span class="cp-txn-th-filter__chevron" aria-hidden="true"></span>';
	$html .= '</button>';
	$html .= '<div class="cp-txn-th-filter__panel" hidden>';
	$html .= '<ul class="cp-txn-th-filter__options" role="listbox">';
	$html .= '<li><button type="button" class="cp-txn-th-filter__option is-selected" data-value="" role="option" aria-selected="true">' . esc_html( $all_label ) . '</button></li>';
	foreach ( $options as $k => $v ) {
		$html .= '<li><button type="button" class="cp-txn-th-filter__option" data-value="' . esc_attr( (string) $k ) . '" role="option" aria-selected="false">' . esc_html( $v ) . '</button></li>';
	}
	$html .= '</ul></div></div>';
	return $html;
}

/**
 * The "all of them" choice of the record column's filter, one whole phrase per kind of record.
 *
 * @param string $context_label Record column label.
 * @return string
 */
function mankai_portal_transactions_all_records_label( $context_label ) {
	if ( __( 'Session', 'mankai-crm' ) === $context_label ) {
		return __( 'All sessions', 'mankai-crm' );
	}
	if ( __( 'Invoice', 'mankai-crm' ) === $context_label ) {
		return __( 'All invoices', 'mankai-crm' );
	}
	if ( __( 'Account', 'mankai-crm' ) === $context_label ) {
		return __( 'All accounts', 'mankai-crm' );
	}
	if ( __( 'Record', 'mankai-crm' ) === $context_label ) {
		return __( 'All records', 'mankai-crm' );
	}
	/* translators: %s: the name of the record column, such as "Booking" */
	return sprintf( __( 'All: %s', 'mankai-crm' ), $context_label );
}

/**
 * Transactions table: column labels are the filters, rows open a detail popup.
 *
 * @param int[]  $payment_ids   Payment post IDs.
 * @param string $context_label Record column label.
 * @param string $rows_html     tbody row markup.
 * @return string
 */
function mankai_portal_render_transactions_table( array $payment_ids, $context_label, $rows_html ) {
	if ( '' === $context_label ) {
		$context_label = __( 'Record', 'mankai-crm' );
	}
	$opts    = mankai_portal_transactions_filter_options( $payment_ids );
	$all_rec = mankai_portal_transactions_all_records_label( $context_label );
	$html    = '<div class="cp-txn-table-wrap">';
	$html   .= '<table class="cp-txn-table">';
	$html   .= '<thead><tr>';
	$html   .= '<th scope="col" class="cp-txn-th">' . esc_html__( 'Date', 'mankai-crm' ) . '</th>';
	$html   .= '<th scope="col" class="cp-txn-th cp-txn-th--record">' . mankai_portal_transactions_th_filter( 'account', $context_label, $all_rec, $opts['accounts'] ) . '</th>';
	$html   .= '<th scope="col" class="cp-txn-th cp-txn-th--method">' . mankai_portal_transactions_th_filter( 'method', __( 'Method', 'mankai-crm' ), __( 'All methods', 'mankai-crm' ), $opts['methods'] ) . '</th>';
	$html   .= '<th scope="col" class="cp-txn-th cp-txn-th--type">' . mankai_portal_transactions_th_filter( 'type', __( 'Type', 'mankai-crm' ), __( 'All types', 'mankai-crm' ), $opts['types'] ) . '</th>';
	$html   .= '<th scope="col" class="cp-txn-th cp-txn-th-amt">' . esc_html__( 'Amount', 'mankai-crm' ) . '</th>';
	$html   .= '</tr></thead><tbody>';
	$html   .= $rows_html;
	$html   .= '</tbody></table>';
	$html   .= '<p class="cp-txn-empty-filter" id="cp-txn-empty-filter">' . esc_html__( 'Nothing in this view.', 'mankai-crm' ) . '</p>';
	$html   .= '</div>';
	$html   .= mankai_portal_render_transaction_detail_overlay();
	return $html;
}

/**
 * Client-safe payment detail popup shell (one per page).
 *
 * @return string
 */
function mankai_portal_render_transaction_detail_overlay() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done  = true;
	$html  = '<div id="cp-txn-detail-overlay" class="cp-txn-detail-overlay" hidden>';
	$html .= '<div class="cp-txn-detail-backdrop" data-cp-txn-detail-dismiss></div>';
	$html .= '<div class="cp-txn-detail-modal" role="dialog" aria-modal="true" aria-labelledby="cp-txn-detail-title">';
	$html .= '<div class="cp-txn-detail-handle" aria-hidden="true"></div>';
	$html .= '<div class="cp-txn-detail-modal__head">';
	$html .= '<h2 id="cp-txn-detail-title">' . esc_html__( 'Payment', 'mankai-crm' ) . '</h2>';
	$html .= '<button type="button" class="cp-txn-detail-close" data-cp-txn-detail-dismiss aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	$html .= '</div>';
	$html .= '<div class="cp-txn-detail-modal__body" id="cp-txn-detail-body"></div>';
	$html .= '</div></div>';
	$html .= mankai_portal_transactions_page_js();
	return $html;
}

/**
 * Column filters + payment detail popup. Printed once.
 *
 * @return string
 */
function mankai_portal_transactions_page_js() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-transactions-page', 'assets/js/portal-transactions.js' );
	return (string) ob_get_clean();
}

/**
 * Shortcode: the logged-in client's full payment history.
 *
 * @return string
 */
function mankai_portal_shortcode_all_transactions() {
	mankai_portal_set_active_route_hint( 'transactions' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	return mankai_portal_wrap_portal( mankai_portal_render_all_transactions_page_sessions( get_current_user_id() ) );
}

// ====== PHOTOGRAPHER MODE: session-based transactions ======

/**
 * Renders payment history for account charges and for sessions and invoices the user can access.
 *
 * @param int $user_id Client user ID.
 * @return string Transactions markup, or an empty string when the user ID is empty.
 */
function mankai_portal_render_all_transactions_page_sessions( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}
	// Fetch all completed payments for this user; include session-linked,
	// standalone-invoice-linked (print orders, general, appointments), and account-level.
	$all_ids = mankai_portal_query_user_payment_ids( $user_id, 9999 );

	$ids = array();
	if ( ! empty( $all_ids ) ) {
		update_meta_cache( 'post', $all_ids );
		foreach ( $all_ids as $pid ) {
			$linked_to = absint( get_post_meta( $pid, 'mankai_project_id', true ) );
			if ( ! $linked_to ) {
				$ids[] = $pid;
				continue;
			}
			$pt = get_post_type( $linked_to );
			if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt
				&& function_exists( 'mankai_portal_user_can_access_session' )
				&& mankai_portal_user_can_access_session( $user_id, $linked_to ) ) {
				$ids[] = $pid;
				continue;
			}
			if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt
				&& function_exists( 'mankai_portal_user_can_access_general_invoice' )
				&& mankai_portal_user_can_access_general_invoice( $user_id, $linked_to ) ) {
				$ids[] = $pid;
			}
		}
	}

	$bill_pay_url = function_exists( 'mankai_portal_get_bill_pay_page_url' ) ? mankai_portal_get_bill_pay_page_url() : '';

	$html  = '<div class="cp-txn cp-transactions-page' . ( mankai_portal_txn_is_pwa_surface() ? ' cp-txn--pwa' : '' ) . '">';
	$html .= '<div class="cp-txn-page">';
	$html .= '<header class="cp-txn-intro">';
	$html .= '<h1 class="cp-txn-title">' . esc_html__( 'Transactions', 'mankai-crm' ) . '</h1>';
	$html .= '<p class="cp-txn-lead">' . esc_html__( 'Payment history for your account: sessions, invoices, and other charges.', 'mankai-crm' ) . '</p>';
	$html .= '</header>';

	if ( empty( $ids ) ) {
		$html .= '<div class="cp-txn-empty"><p>' . esc_html__( 'No transactions yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Payment records will appear here after your first payment.', 'mankai-crm' ) . '</p></div>';
		$html .= '</div></div>';
		return $html;
	}

	update_meta_cache( 'post', $ids );

	$rows = '';

	foreach ( $ids as $payment_id ) {
		$payment_id = absint( $payment_id );

		$amount   = mankai_portal_payment_get_net_applied_amount( $payment_id );
		$currency = strtoupper( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_currency', true ) ) );
		$currency = $currency ? $currency : mankai_portal_get_default_currency();

		$paid_at_raw  = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paid_at', true ) );
		$date_display = '';
		if ( $paid_at_raw ) {
			$dt = mankai_portal_parse_datetime_flexible( $paid_at_raw, false );
			if ( $dt ) {
				$date_display = esc_html( mankai_portal_date_i18n( $dt ) );
			} else {
				$date_display = esc_html( mankai_portal_client_date_wall( 'long', (int) strtotime( $paid_at_raw ) ) );
			}
		}
		if ( '' === $date_display ) {
			$date_display = esc_html( mankai_portal_client_date( 'long', (int) get_post_timestamp( $payment_id ) ) );
		}

		$method = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) );
		$type   = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_type', true ) );
		$note   = mankai_gc_redact_codes_in_text( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_note', true ) ) );
		$txn_id = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );

		$linked_id     = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
		$context_label = __( 'Account', 'mankai-crm' );
		$context_html  = '-';

		if ( ! $linked_id ) {
			$cat = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) );
			if ( 'planning_fee' === $cat ) {
				$context_html = esc_html__( 'Planning fee', 'mankai-crm' );
			} elseif ( 'selection_extras' === $cat ) {
				$note         = mankai_gc_redact_codes_in_text( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_note', true ) ) );
				$context_html = $note ? esc_html( $note ) : esc_html__( 'Additional image selections', 'mankai-crm' );
			} elseif ( 'print_order' === $cat ) {
				$context_html = esc_html__( 'Print order', 'mankai-crm' );
			} elseif ( $cat ) {
				$context_html = esc_html( mankai_portal_transaction_payment_type_label( $cat ) );
			} else {
				$context_html = esc_html__( 'Account', 'mankai-crm' );
			}
		} else {
			$lpt = get_post_type( $linked_id );
			if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $lpt ) {
				$context_label = __( 'Session', 'mankai-crm' );
				$sess_title    = get_the_title( $linked_id );
				$sess_url      = function_exists( 'mankai_portal_get_view_session_url' ) ? mankai_portal_get_view_session_url( $linked_id ) : '';
				$context_html  = $sess_url
					? '<a href="' . esc_url( $sess_url ) . '">' . esc_html( $sess_title ) . '</a>'
					: esc_html( $sess_title );
			} elseif ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $lpt
				&& function_exists( 'mankai_portal_user_can_access_general_invoice' )
				&& mankai_portal_user_can_access_general_invoice( $user_id, $linked_id ) ) {
				$context_label = __( 'Invoice', 'mankai-crm' );
				$inv_url       = $bill_pay_url ? add_query_arg( 'cp_bill_project', $linked_id, $bill_pay_url ) : '';
				$context_html  = $inv_url
					? '<a href="' . esc_url( $inv_url ) . '">' . esc_html( get_the_title( $linked_id ) ) . '</a>'
					: esc_html( get_the_title( $linked_id ) );
			} else {
				$context_html = esc_html( get_the_title( $linked_id ) ?: '-' );
			}
		}

		$txn_html = '-';
		if ( $txn_id ) {
			$txn_html = '<span title="' . esc_attr( $txn_id ) . '">' . esc_html( $txn_id ) . '</span>';
		}

		$account_key = $linked_id ? (string) $linked_id : 'cat_' . sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) ? (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) : 'none' );
		$rows       .= mankai_portal_render_transaction_row_html(
			array(
				'date_html'      => $date_display,
				'amount_html'    => wp_kses_post( mankai_portal_format_money( $amount, $currency ) ),
				'context_label'  => $context_label,
				'context_html'   => $context_html,
				'method'         => $method ? mankai_portal_transaction_payment_method_label( $method ) : '-',
				'type'           => $type ? mankai_portal_transaction_kind_label( $payment_id, $type ) : '-',
				'note'           => $note ? $note : '-',
				'txn_html'       => $txn_html,
				'filter_method'  => $method,
				'filter_type'    => $type,
				'filter_account' => $account_key,
			)
		);
	}

	$html .= mankai_portal_render_transactions_table( $ids, __( 'Record', 'mankai-crm' ), $rows );
	$html .= '</div></div>';
	return $html;
}

/**
 * One table row for the transactions page.
 *
 * @param array $args {
 *     Payment facts for one row.
 *
 *     @type string $date_html     Escaped date HTML.
 *     @type string $amount_html   Formatted amount (may include finance sub HTML).
 *     @type string $context_label Row label, e.g. "Invoice" / "Session". Empty = omit row.
 *     @type string $context_html  Value HTML (links allowed).
 *     @type string $method        Plain text.
 *     @type string $type          Plain text.
 *     @type string $note          Plain text.
 *     @type string $txn_html      HTML or "-" for transaction id.
 *     @type string $filter_method Raw method key for filtering.
 *     @type string $filter_type   Raw type key for filtering.
 *     @type string $filter_account Raw account key for filtering.
 * }
 * @return string
 */
function mankai_portal_render_transaction_row_html( $args ) {
	$defaults = array(
		'date_html'      => '',
		'amount_html'    => '',
		'context_label'  => '',
		'context_html'   => '',
		'method'         => '-',
		'type'           => '-',
		'note'           => '-',
		'txn_html'       => '-',
		'filter_method'  => '',
		'filter_type'    => '',
		'filter_account' => '',
	);
	$a        = wp_parse_args( $args, $defaults );

	$data_attrs = ' data-cp-txn-detail tabindex="0" role="button"';
	if ( $a['filter_method'] ) {
		$data_attrs .= ' data-method="' . esc_attr( $a['filter_method'] ) . '"';
	}
	if ( $a['filter_type'] ) {
		$data_attrs .= ' data-type="' . esc_attr( $a['filter_type'] ) . '"';
	}
	if ( $a['filter_account'] ) {
		$data_attrs .= ' data-account="' . esc_attr( $a['filter_account'] ) . '"';
	}

	$record = $a['context_html'] ? $a['context_html'] : esc_html( '-' );
	if ( '' !== $a['context_label'] && '-' !== $a['context_html'] && '' !== $a['context_html'] ) {
		$record = '<span class="cp-txn-kind">' . esc_html( $a['context_label'] ) . '</span> ' . $a['context_html'];
	}

	$aria = trim( wp_strip_all_tags( $a['date_html'] . ' ' . wp_strip_all_tags( (string) $a['amount_html'] ) ) );
	if ( $aria ) {
		$data_attrs .= ' aria-label="' . esc_attr(
			sprintf(
				/* translators: %s: date and amount */
				__( 'View payment %s', 'mankai-crm' ),
				$aria
			)
		) . '"';
	}

	$method_cell = mankai_portal_transaction_method_cell_html( $a['filter_method'], $a['method'] );

	$html  = '<tr class="cp-txn-row"' . $data_attrs . '>';
	$html .= '<td class="cp-txn-td-date">' . $a['date_html'] . '</td>';
	$html .= '<td class="cp-txn-td-record">' . $record . '</td>';
	$html .= '<td class="cp-txn-td-method">' . $method_cell . '</td>';
	$html .= '<td class="cp-txn-td-type">' . ( 'tip' === $a['filter_type'] ? '<span class="cp-txn-tip">' . esc_html( $a['type'] ) . '</span>' : esc_html( $a['type'] ) ) . '</td>';
	$html .= '<td class="cp-txn-td-amt">' . $a['amount_html'] . '<div class="cp-txn-detail-src" hidden>' . mankai_portal_render_transaction_detail_html( $a ) . '</div></td>';
	$html .= '</tr>';
	return $html;
}

/**
 * Full payment facts for the row popup (client-safe).
 *
 * @param array $a Same keys as mankai_portal_render_transaction_row_html.
 * @return string
 */
function mankai_portal_render_transaction_detail_html( $a ) {
	$record = $a['context_html'] ? $a['context_html'] : esc_html( '-' );
	$note   = ( '-' === $a['note'] || '' === $a['note'] ) ? esc_html( '-' ) : esc_html( $a['note'] );
	$txn    = ( '-' === $a['txn_html'] || '' === $a['txn_html'] ) ? esc_html( '-' ) : wp_kses_post( $a['txn_html'] );

	$html  = '<div class="cp-txn-detail">';
	$html .= '<div class="cp-txn-detail__hero">';
	$html .= '<div class="cp-txn-detail__amount">' . $a['amount_html'] . '</div>';
	$html .= '<div class="cp-txn-detail__meta">' . mankai_portal_transaction_method_cell_html( $a['filter_method'], $a['method'] ) . '</div>';
	$html .= '</div>';
	$html .= '<dl class="cp-txn-detail__dl">';
	$html .= '<dt>' . esc_html__( 'Date', 'mankai-crm' ) . '</dt><dd>' . $a['date_html'] . '</dd>';
	if ( '' !== $a['context_label'] ) {
		$html .= '<dt>' . esc_html( $a['context_label'] ) . '</dt><dd>' . $record . '</dd>';
	} else {
		$html .= '<dt>' . esc_html__( 'Record', 'mankai-crm' ) . '</dt><dd>' . $record . '</dd>';
	}
	$html .= '<dt>' . esc_html__( 'Method', 'mankai-crm' ) . '</dt><dd>' . mankai_portal_transaction_method_cell_html( $a['filter_method'], $a['method'] ) . '</dd>';
	$html .= '<dt>' . esc_html__( 'Type', 'mankai-crm' ) . '</dt><dd>' . esc_html( $a['type'] ) . '</dd>';
	$html .= '<dt>' . esc_html__( 'Note', 'mankai-crm' ) . '</dt><dd>' . $note . '</dd>';
	$html .= '<dt>' . esc_html__( 'Transaction ID', 'mankai-crm' ) . '</dt><dd class="cp-txn-detail__mono">' . $txn . '</dd>';
	$html .= '</dl></div>';
	return $html;
}
