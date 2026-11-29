<?php
/**
 * Shared “real invoice” layout for admin + client portal (PDF download).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/business-details.php';

/**
 * Global + email settings for the “From” block, plus the legal details that
 * are set (business-details.php): legal_name, address_lines, phone, tax_line.
 * Those keys are present only when set.
 *
 * @return array{name:string,email:string,logo_url:string,legal_name?:string,address_lines?:array<int,string>,phone?:string,tax_line?:string}
 */
function mankai_portal_invoice_document_get_issuer() {
	$name = get_bloginfo( 'name' );
	$mail = sanitize_email( (string) get_option( 'admin_email', '' ) );
	$logo = '';

	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$cfg = mankai_portal_email_events_get_config();
		$n   = sanitize_text_field( (string) ( $cfg['global']['email_business_name'] ?? '' ) );
		$m   = sanitize_email( (string) ( $cfg['global']['admin_test_email'] ?? '' ) );
		$l   = esc_url_raw( (string) ( $cfg['global']['email_logo_url'] ?? '' ) );
		if ( $n ) {
			$name = $n;
		}
		if ( is_email( $m ) ) {
			$mail = $m;
		}
		if ( $l ) {
			$logo = $l;
		}
	}

	if ( ! $logo && function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		$u = mankai_portal_get_client_logo_url( 'light' );
		if ( $u ) {
			$logo = $u;
		}
	} elseif ( ! $logo && function_exists( 'mankai_portal_get_setting' ) && defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ) {
		$pf = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
		$s  = isset( $pf['shell'] ) && is_array( $pf['shell'] ) ? $pf['shell'] : array();
		$u  = esc_url_raw( (string) ( $s['logo_url'] ?? '' ) );
		if ( $u ) {
			$logo = $u;
		}
	}

	// No site title and no email business name: the studio name from Settings > General.
	if ( '' === trim( (string) $name ) && function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$pf   = mankai_portal_get_portal_foundation_settings();
		$name = sanitize_text_field( (string) ( $pf['shell']['brand_text'] ?? '' ) );
	}

	return array_merge(
		array(
			'name'     => $name,
			'email'    => $mail,
			'logo_url' => $logo,
		),
		mankai_portal_business_legal_details()
	);
}

/**
 * Client block for the entity (WordPress user).
 *
 * @param int $entity_id Post ID (session / invoice).
 * @return array{name:string,email:string}
 */
function mankai_portal_invoice_document_get_recipient( $entity_id ) {
	$entity_id = absint( $entity_id );
	$uid       = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
	if ( $uid <= 0 ) {
		return array(
			'name'  => __( 'Client', 'mankai-crm' ),
			'email' => '',
		);
	}
	$user = get_userdata( $uid );
	if ( ! $user ) {
		return array(
			'name'  => sprintf( /* translators: %d: user ID */ __( 'User #%d', 'mankai-crm' ), $uid ),
			'email' => '',
		);
	}
	return array(
		'name'  => (string) $user->display_name,
		'email' => sanitize_email( (string) $user->user_email ),
	);
}

/**
 * Payment terms label, from the payment mode the ledger bills by.
 *
 * The ledger sends every mode except exactly `pay_in_full` down the deposit
 * path (deposit, then plan installments), so those all read "Deposit + plan".
 * Pay in full with a session retainer is "Retainer + balance": the ledger
 * treats an unpaid retainer as due now and the rest as due by the session
 * date (mankai_portal_session_balance_urgency()). The session's
 * booking settings (booking_payment_mode, deposit_at_booking) are not read:
 * the ledger ignores them, so they could name terms the invoice isn't billed by.
 *
 * @param int $entity_id Post ID.
 * @return string
 */
function mankai_portal_invoice_document_payment_mode_label( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( 'pay_in_full' !== mankai_portal_get_payment_mode( $entity_id ) ) {
		return __( 'Deposit + plan', 'mankai-crm' );
	}
	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id );
	if ( $is_session && (float) get_post_meta( $entity_id, 'mankai_retainer_amount', true ) > 0 ) {
		return __( 'Retainer + balance', 'mankai-crm' );
	}
	return __( 'Pay in full', 'mankai-crm' );
}

/**
 * “Due” label for display.
 *
 * @param int $entity_id Post ID.
 * @return string
 */
function mankai_portal_invoice_document_format_due( $entity_id ) {
	$next = mankai_portal_calc_next_due_date( $entity_id );
	if ( ! empty( $next['date'] ) && $next['date'] instanceof DateTimeInterface ) {
		return mankai_portal_date_i18n( $next['date'] );
	}
	return (string) ( $next['label'] ?? '-' );
}

/**
 * Base row label for line table (session vs general).
 *
 * @param int $entity_id Post ID.
 * @return string
 */
function mankai_portal_invoice_document_base_row_label( $entity_id ) {
	$pt = get_post_type( $entity_id );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		return __( 'Charges', 'mankai-crm' );
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return __( 'Session package', 'mankai-crm' );
	}
	return __( 'Subtotal', 'mankai-crm' );
}

/**
 * Whether a payment's applies_to_project_balance flag makes it count toward
 * the invoice-account balance.
 *
 * MIRRORS src/shared/ledger.php, mankai_portal_get_ledger_summary(), which adds a
 * completed payment to paid_to_date when
 *     mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1'
 * (IS NULL is the absent key). ledger.php exposes no predicate to call, so the
 * rule is restated here; change both together.
 *
 * The payment history used to list only absent or '1', so a payment stored
 * with '' raised paid-to-date yet appeared in no history at all, while the
 * print-order block beside it (print-orders/invoice-history.php) lists only
 * flags other than '' and '1'. With this rule the two lists are exact
 * complements: everything the ledger counts appears once, in the history.
 *
 * @param mixed $flag Raw meta value; get_post_meta( $id, $key, true ) gives '' for an absent key.
 * @return bool
 */
function mankai_portal_invoice_history_flag_counts_toward_balance( $flag ) {
	// The rule lives in shared/ledger.php, which the manifest loads first.
	return mankai_portal_ledger_balance_flag_counts( $flag );
}

/**
 * The currency ONE payment record is denominated in.
 *
 * MIRRORS src/shared/ledger.php, mankai_portal_get_currency(): the record's own
 * `currency` postmeta, and the literal 'USD' when it has none.
 *
 * A payment is money that already moved through a gateway in one currency, so
 * the invoice's *current* currency is never the right answer for it. The site
 * default can change between an invoice's deposit and a later installment -
 * the case mankai_portal_get_ledger_summary() reports as `currency_mismatch_count`
 * rather than blending - and the history used to stamp every row with the
 * invoice's currency, mislabelling that payment's symbol and decimal count on
 * a document the client sees. Missing meta means USD (the literal every
 * creation path writes today), never "inherit whatever the invoice says".
 *
 * @param int $payment_id Payment post ID.
 * @return string Uppercase ISO code.
 */
function mankai_portal_invoice_history_payment_currency( $payment_id ) {
	// The rule lives in shared/ledger.php, which the manifest loads first.
	return (string) mankai_portal_get_currency( $payment_id );
}

/**
 * The "method · type" caption for one payment history row.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $method     Sanitized payment_method slug.
 * @param string $type       Sanitized payment_type slug.
 * @return string Plain text; escape on output. Empty when neither is known.
 */
function mankai_portal_invoice_history_payment_meta_line( $payment_id, $method, $type ) {
	$meta_bits = array();
	if ( $method ) {
		// Audit B2-17: payment_method is stored as a slug (`gift_card`,
		// `bank_transfer`), so ucfirst() printed "Gift_card" here. Reuse the
		// existing label map rather than adding a fourth one.
		$meta_bits[] = function_exists( 'mankai_portal_transaction_payment_method_label' )
			? mankai_portal_transaction_payment_method_label( $method )
			: ucwords( str_replace( '_', ' ', $method ) );
	}
	// What the payment was (Retainer, Partial payment, Final payment, Paid in full): a payment's type used to
	// copy its invoice's mode, so every payment on a pay-in-full invoice said "Pay In Full" (shared/payment-kind.php).
	$kind = mankai_portal_payment_kind_label( $payment_id, $type );
	if ( '' !== $kind ) {
		$meta_bits[] = $kind;
	}
	return implode( ' · ', $meta_bits );
}

/**
 * Payment history rows for an invoice entity (same query rules as compact renderer).
 *
 * Each row's `currency` is that PAYMENT's own currency (see
 * {@see mankai_portal_invoice_history_payment_currency()}), not the entity's, so a
 * caller formatting a row must pass the row's code and not the invoice's.
 *
 * @param int $entity_id Ledger entity ID.
 * @param int $viewer_id 0 = admin / no client filter; else must match payment visibility rules.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_invoice_entity_payment_history_rows( $entity_id, $viewer_id = 0 ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return array();
	}

	$viewer_id = absint( $viewer_id );

	// Every payment the balance ledger counts, once (see the flag predicate
	// below). No meta_key ordering: it INNER JOINs paid_at and silently dropped
	// counted payments without that key. No 80-row cap: the totals include all.
	$args = array(
		'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
		'post_status'            => 'publish',
		'posts_per_page'         => -1,
		'orderby'                => 'ID',
		'order'                  => 'DESC',
		'no_found_rows'          => true,
		'meta_query'             => array(
			array(
				'key'     => 'mankai_project_id',
				'value'   => $entity_id,
				'compare' => '=',
			),
			array(
				'key'     => 'mankai_payment_status',
				'value'   => 'completed',
				'compare' => '=',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_applies_to_project_balance',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'mankai_applies_to_project_balance',
					'value'   => '1',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_applies_to_project_balance',
					'value'   => '',
					'compare' => '=',
				),
			),
		),
		'update_post_meta_cache' => true,
		'update_post_term_cache' => false,
	);

	$q = new WP_Query( $args );

	$visible_posts = array();
	$sort_basis    = array();
	foreach ( (array) $q->posts as $pay ) {
		$payment_id = (int) $pay->ID;
		// The SQL above only narrows; the balance rule itself is this predicate.
		if ( ! mankai_portal_invoice_history_flag_counts_toward_balance( get_post_meta( $payment_id, 'mankai_applies_to_project_balance', true ) ) ) {
			continue;
		}
		if ( $viewer_id > 0 ) {
			$puid = (int) get_post_meta( $payment_id, 'mankai_client_user_id', true );
			if ( $puid && $puid !== $viewer_id ) {
				continue;
			}
		}
		$visible_posts[] = $pay;
	}

	// No entity-wide currency here: every figure on a row belongs to that one
	// payment and is resolved per row below.
	$alloc_map = mankai_portal_get_project_payment_allocation_map( $entity_id );

	$rows = array();
	foreach ( $visible_posts as $pay ) {
		$payment_id = $pay->ID;

		$amount = mankai_portal_payment_get_net_applied_amount( $payment_id );
		// This payment's own currency, never the invoice's: $amount and $fa are
		// both parts of one gateway charge and are denominated in it.
		$currency = mankai_portal_invoice_history_payment_currency( $payment_id );
		$method   = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) );
		$type     = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_type', true ) );
		$note     = mankai_gc_redact_codes_in_text( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_note', true ) ) );
		$txn_id   = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );
		$paid_at  = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paid_at', true ) );
		$fa       = isset( $alloc_map[ $payment_id ] ) ? (float) $alloc_map[ $payment_id ]['finance_applied'] : 0.0;

		$date_display = $paid_at ? mankai_portal_client_date_wall( 'long', (int) mysql2date( 'U', $paid_at ) ) : mankai_portal_client_date( 'long', (int) get_post_timestamp( $payment_id ) );
		$meta_line    = mankai_portal_invoice_history_payment_meta_line( $payment_id, $method, $type );

		$rows[]       = array(
			'payment_id'      => $payment_id,
			'amount'          => $amount,
			'method'          => $method,
			'type'            => $type,
			'note'            => $note,
			'txn_id'          => $txn_id,
			'paid_at'         => $paid_at,
			'date_display'    => $date_display,
			'meta_line'       => $meta_line,
			'finance_applied' => $fa,
			'currency'        => $currency,
		);
		$sort_basis[] = array(
			'at' => '' !== $paid_at ? $paid_at : (string) ( $pay->post_date ?? '' ),
			'id' => (int) $payment_id,
		);
	}

	// Newest first by the date each card shows (paid_at, else the post date);
	// the newer payment first when those are equal.
	$order = array_keys( $rows );
	usort(
		$order,
		static function ( $a, $b ) use ( $sort_basis ) {
			$c = strcmp( $sort_basis[ $b ]['at'], $sort_basis[ $a ]['at'] );
			return 0 !== $c ? $c : ( $sort_basis[ $b ]['id'] <=> $sort_basis[ $a ]['id'] );
		}
	);
	$sorted = array();
	foreach ( $order as $i ) {
		$sorted[] = $rows[ $i ];
	}

	return $sorted;
}

/**
 * Numbered table rows for the invoice document, built from the breakdown parts.
 *
 * Order: base package, line items, payment plan fee, sales tax, then any
 * coupon credit as a negative amount.
 *
 * @param int                 $entity_id Post ID.
 * @param array<string,mixed> $parts     mankai_portal_get_invoice_breakdown_parts() result.
 * @return array<int, array{num:string,desc:string,amt:float,class:string}>
 */
function mankai_portal_invoice_document_line_rows( $entity_id, array $parts ) {
	$tol  = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	$rows = array();
	$n    = 0;

	$base       = (float) ( $parts['base_amount'] ?? 0 );
	$fin        = (float) ( $parts['finance_charge'] ?? 0 );
	$item_lines = isset( $parts['line_items'] ) && is_array( $parts['line_items'] ) ? $parts['line_items'] : array();

	if ( $base > $tol ) {
		++$n;
		$rows[] = array(
			'num'   => (string) $n,
			'desc'  => mankai_portal_invoice_document_base_row_label( $entity_id ),
			'amt'   => $base,
			'class' => 'cp-inv-doc-table__desc',
		);
	}

	foreach ( $item_lines as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$lab = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
		$amt = isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
		if ( '' === $lab && abs( $amt ) <= $tol ) {
			continue;
		}
		++$n;
		$rows[] = array(
			'num'   => (string) $n,
			'desc'  => $lab ? $lab : __( 'Line item', 'mankai-crm' ),
			'amt'   => $amt,
			'class' => 'cp-inv-doc-table__desc',
		);
	}

	if ( $fin > $tol ) {
		++$n;
		$rows[] = array(
			'num'   => (string) $n,
			'desc'  => __( 'Payment plan fee', 'mankai-crm' ),
			'amt'   => $fin,
			'class' => 'cp-inv-doc-table__muted',
		);
	}

	$tax_ex = isset( $parts['extras_tax_total'] ) ? (float) $parts['extras_tax_total'] : 0.0;
	if ( $tax_ex > $tol ) {
		$tax_lbl = isset( $parts['sales_tax_label'] ) ? (string) $parts['sales_tax_label'] : __( 'Sales tax', 'mankai-crm' );
		++$n;
		$rows[] = array(
			'num'   => (string) $n,
			'desc'  => $tax_lbl,
			'amt'   => $tax_ex,
			'class' => 'cp-inv-doc-table__muted',
		);
	}

	$coupon_credit = isset( $parts['coupon_credit'] ) ? (float) $parts['coupon_credit'] : 0.0;
	if ( $coupon_credit > $tol ) {
		++$n;
		$coupon_lbl = isset( $parts['coupon_label'] ) ? (string) $parts['coupon_label'] : __( 'Coupon', 'mankai-crm' );
		$rows[]     = array(
			'num'   => (string) $n,
			'desc'  => $coupon_lbl,
			'amt'   => -1 * $coupon_credit,
			'class' => 'cp-inv-doc-table__muted',
		);
	}

	return $rows;
}

/**
 * Structured invoice data model shared by the on-screen renderer and the PDF
 * export, so both always show identical figures.
 *
 * @param int $entity_id Post ID.
 * @param int $viewer_id 0 = admin/no filter; else client visibility filter for payment history.
 * @return array<string,mixed>|null
 */
function mankai_portal_invoice_document_get_model( $entity_id, $viewer_id = 0 ) {
	$entity_id = absint( $entity_id );
	$post      = $entity_id ? get_post( $entity_id ) : null;
	if ( ! $entity_id || ! $post ) {
		return null;
	}

	$currency = mankai_portal_get_currency( $entity_id );
	$issuer   = mankai_portal_invoice_document_get_issuer();
	$to       = mankai_portal_invoice_document_get_recipient( $entity_id );

	$inv_title = get_the_title( $entity_id );
	$inv_no    = (string) $entity_id;

	$issued = mankai_portal_client_date( 'long', (int) get_post_timestamp( $entity_id ) );
	$due    = mankai_portal_invoice_document_format_due( $entity_id );
	$mode_l = mankai_portal_invoice_document_payment_mode_label( $entity_id );

	$type_lbl = '';
	if ( function_exists( 'mankai_portal_admin_bookkeeping_invoice_entity_label' ) ) {
		$type_lbl = mankai_portal_admin_bookkeeping_invoice_entity_label( $entity_id );
	} else {
		$pt = get_post_type( $entity_id );
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
			$type_lbl = __( 'General invoice', 'mankai-crm' );
		} elseif ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
			$type_lbl = __( 'Session', 'mankai-crm' );
		}
	}

	$billable = (float) mankai_portal_get_billable_total_amount( $entity_id );
	$paid     = (float) mankai_portal_calc_paid_to_date( $entity_id );
	$remain   = (float) mankai_portal_calc_remaining( $entity_id );

	$parts = mankai_portal_get_invoice_breakdown_parts( $entity_id );
	$tol   = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	$rows  = is_array( $parts ) ? mankai_portal_invoice_document_line_rows( $entity_id, $parts ) : array();

	if ( empty( $rows ) && $billable > $tol ) {
		$rows[] = array(
			'num'   => '1',
			'desc'  => __( 'Invoice total', 'mankai-crm' ),
			'amt'   => $billable,
			'class' => 'cp-inv-doc-table__desc',
		);
	}

	return array(
		'entity_id'       => $entity_id,
		'post_type'       => $post->post_type,
		'currency'        => $currency,
		'issuer'          => $issuer,
		'to'              => $to,
		'inv_no'          => $inv_no,
		'inv_title'       => $inv_title,
		'issued'          => $issued,
		'due'             => $due,
		'mode_label'      => $mode_l,
		'type_label'      => $type_lbl ? $type_lbl : __( 'Invoice', 'mankai-crm' ),
		'billable'        => $billable,
		'paid'            => $paid,
		'remain'          => $remain,
		'rows'            => $rows,
		'payment_history' => mankai_portal_get_invoice_entity_payment_history_rows( $entity_id, absint( $viewer_id ) ),
	);
}
