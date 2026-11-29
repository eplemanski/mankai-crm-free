<?php
/**
 * Admin AJAX: client-payment detail modal (staff portal / wp-admin).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/payment-detail-data.php';
require_once __DIR__ . '/payment-detail-sections.php';

add_action( 'wp_ajax_mankai_admin_payment_detail', 'mankai_portal_ajax_admin_payment_detail' );
add_action( 'wp_ajax_mankai_admin_expense_detail', 'mankai_portal_ajax_admin_expense_detail' );
add_action( 'admin_enqueue_scripts', 'mankai_portal_admin_payment_detail_enqueue', 20 );
add_action( 'wp_enqueue_scripts', 'mankai_portal_admin_payment_detail_enqueue', 20 );
add_action( 'admin_footer', 'mankai_portal_admin_payment_detail_print_modal_shell', 30 );
add_action( 'wp_footer', 'mankai_portal_admin_payment_detail_print_modal_shell', 30 );

/**
 * Whether the current request is Bookkeeping or Invoices (wp-admin submenu or mkportal route).
 *
 * @return bool
 */
function mankai_portal_admin_payment_detail_is_finance_screen() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		return false;
	}

	$finance_page_slugs = array(
		'mankai-crm-menu-bookkeeping',
		'mankai-crm-menu-expenses',
		'mankai-crm-menu-invoices',
		'mankai-crm-menu-payment-records',
	);

	// wp-admin: `$_GET['page']` is set before `get_current_screen()` in some loads; without this,
	// enqueue/footer can skip the modal + script on Expenses (hidden submenu) and other finance pages.
	if ( is_admin() && isset( $_GET['page'] ) ) {
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
		if ( in_array( $page, $finance_page_slugs, true ) ) {
			return true;
		}
		if ( 'mankai' === $page && ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
			$early = trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' );
			$ebase = '' === $early ? '' : strtolower( (string) explode( '/', $early )[0] );
			if ( in_array( $ebase, array( 'bookkeeping', 'expenses', 'invoices', 'payment-records' ), true ) ) {
				return true;
			}
		}
	}

	if ( is_admin() && function_exists( 'get_current_screen' ) ) {
		$screen = get_current_screen();
		if ( $screen && isset( $screen->id ) ) {
			$sid = (string) $screen->id;
			if ( false !== strpos( $sid, 'mankai-crm-menu-bookkeeping' )
				|| false !== strpos( $sid, 'mankai-crm-menu-expenses' )
				|| false !== strpos( $sid, 'mankai-crm-menu-invoices' )
				|| false !== strpos( $sid, 'mankai-crm-menu-payment-records' ) ) {
				return true;
			}
		}
	}
	$route = trim( (string) get_query_var( 'mankai_admin_route', '' ), '/' );
	// Staff portal: during the isolated shell's wp_head()/wp_footer, `mankai_admin_route` is sometimes
	// not available from get_query_var() even though template_redirect already resolved the route.
	if ( '' === $route && ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' );
	}
	if ( '' !== $route ) {
		$parts = explode( '/', strtolower( $route ) );
		$base  = $parts[0] ?? '';
		if ( in_array( $base, array( 'bookkeeping', 'expenses', 'invoices', 'payment-records' ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Enqueue modal script on finance screens (wp-admin + staff portal).
 */
function mankai_portal_admin_payment_detail_enqueue() {
	if ( ! mankai_portal_admin_payment_detail_is_finance_screen() ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! defined( 'MANKAI_PORTAL_VERSION' ) ) {
		return;
	}
	$dialog_js   = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-dialog.js';
	$detail_deps = array();
	if ( file_exists( $dialog_js ) ) {
		wp_enqueue_script(
			'mankai-portal-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-dialog.js',
			array(),
			MANKAI_PORTAL_VERSION . '.' . filemtime( $dialog_js ),
			false
		);
		$detail_deps[] = 'mankai-portal-dialog';
	}
	// P4.40: cp-portal-dialog.css MOVED to assets/css/popups/dialog.css; CSS handle renamed cp-portal-dialog -> cp-popups-dialog. JS handle cp-portal-dialog UNCHANGED (JS file not moved).
	$dialog_css = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/dialog.css';
	if ( file_exists( $dialog_css ) ) {
		wp_enqueue_style(
			'mankai-popups-dialog',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/dialog.css',
			array(),
			MANKAI_PORTAL_VERSION . '.' . filemtime( $dialog_css )
		);
	}
	// P4.44: M14 cp-pay-detail-overlay MOVED to assets/css/popups/payment-detail-overlay.css;
	// CSS handle renamed cp-admin-payment-detail -> cp-popups-payment-detail-overlay.
	// SHA256 verified IDENTICAL post-copy (152A1581...2C0B). 9 R14 violations from
	// P4.40 STAGED markers (.cp-pay-detail-modal__foot .crm-btn) ABSORBED at end of file.
	// JS handle cp-admin-payment-detail UNCHANGED (JS file NOT moved).
	$pay_detail_css = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/popups/payment-detail-overlay.css';
	if ( file_exists( $pay_detail_css ) ) {
		$pay_detail_deps = file_exists( $dialog_css ) ? array( 'mankai-popups-dialog' ) : array();
		wp_enqueue_style(
			'mankai-popups-payment-detail-overlay',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/css/popups/payment-detail-overlay.css',
			$pay_detail_deps,
			MANKAI_PORTAL_VERSION . '.' . filemtime( $pay_detail_css )
		);
	}
	wp_enqueue_script(
		'mankai-admin-payment-detail',
		plugins_url( 'assets/js/admin-payment-detail.js', MANKAI_PORTAL_FILE ),
		$detail_deps,
		MANKAI_PORTAL_VERSION,
		true
	);
	wp_localize_script(
		'mankai-admin-payment-detail',
		'mankaiAdminPaymentDetail',
		array(
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'mankai_admin_payment_detail' ),
			'expenseNonce'      => wp_create_nonce( 'mankai_admin_expense_detail' ),
			'refundNonce'       => wp_create_nonce( 'mankai_portal_stripe_admin_refund' ),
			'paypalRefundNonce' => wp_create_nonce( 'mankai_portal_paypal_admin_refund' ),
			'i18n'              => array(
				'loading'              => __( 'Loading…', 'mankai-crm' ),
				'error'                => __( 'Unable to load this payment.', 'mankai-crm' ),
				'expenseError'         => __( 'Unable to load this expense.', 'mankai-crm' ),
				'close'                => __( 'Close', 'mankai-crm' ),
				'refundSubmit'         => __( 'Refund via Stripe', 'mankai-crm' ),
				'paypalRefundSubmit'   => __( 'Refund via PayPal', 'mankai-crm' ),
				'refundWorking'        => __( 'Processing…', 'mankai-crm' ),
				'refundOk'             => __( 'Refund applied.', 'mankai-crm' ),
				'refundFail'           => __( 'Refund failed.', 'mankai-crm' ),
				'paypalRefundConfirm'  => __( 'Refund the full amount through PayPal? This cannot be undone.', 'mankai-crm' ),
				'stripeRefundConfirm'  => __( 'Process this refund through Stripe? This cannot be undone.', 'mankai-crm' ),
				'refundTitle'          => __( 'Refund', 'mankai-crm' ),
				'refundVerify'         => __( 'Refresh the page and try again. The refund form could not be verified.', 'mankai-crm' ),
				'refundMissingId'      => __( 'Missing payment or request id.', 'mankai-crm' ),
				'refundProcessedTitle' => __( 'Refund processed', 'mankai-crm' ),
				'refundDone'           => __( 'Refund completed successfully.', 'mankai-crm' ),
				'refundFailedTitle'    => __( 'Refund failed', 'mankai-crm' ),
				'refundTryAgain'       => __( 'Try again or contact support.', 'mankai-crm' ),
				'refundOffline'        => __( 'Check your connection and try again.', 'mankai-crm' ),
				'refundConfirm'        => __( 'Process refund', 'mankai-crm' ),
				'refundCancel'         => __( 'Cancel', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Print modal shell once on finance screens (styles: cp-portal-dialog + cp-admin-payment-detail).
 */
function mankai_portal_admin_payment_detail_print_modal_shell() {
	if ( ! mankai_portal_admin_payment_detail_is_finance_screen() ) {
		return;
	}
	?>
	<div id="cp-pay-detail-overlay" class="cp-pay-detail-overlay cp-shell-overlay" hidden aria-hidden="true">
		<div class="cp-pay-detail-backdrop" data-cp-pay-detail-dismiss tabindex="-1" aria-hidden="true"></div>
		<div class="cp-pay-detail-modal cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-pay-detail-title">
			<div class="cp-pay-detail-modal__head cp-shell-popup__header">
				<h2 id="cp-pay-detail-title" class="cp-shell-popup__title"><?php echo esc_html__( 'Payment details', 'mankai-crm' ); ?></h2>
				<button type="button" class="cp-pay-detail-close cp-sv-side-panel__close cp-shell-popup__close" data-cp-pay-detail-dismiss aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-pay-detail-modal__body cp-shell-popup__body" id="cp-pay-detail-body">
				<div class="cp-finance-ajax-shell cp-finance-ajax-shell--loading" role="status" aria-live="polite">
					<p class="cp-pay-detail-loading"><?php echo esc_html__( 'Loading…', 'mankai-crm' ); ?></p>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Whether the user has had too many failed detail loads lately (payment and expense detail).
 *
 * @param int $user_id User ID.
 * @return bool True if too many recent failures (soft rate limit).
 */
function mankai_portal_admin_payment_detail_is_rate_limited( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return false;
	}
	$key = 'mankai_admin_paydet_fail_' . $user_id;
	return (int) get_transient( $key ) > 80;
}

/**
 * Counts one failed detail load for the user, kept for 15 minutes.
 *
 * @param int $user_id User ID.
 */
function mankai_portal_admin_payment_detail_bump_failures( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return;
	}
	$key = 'mankai_admin_paydet_fail_' . $user_id;
	$n   = (int) get_transient( $key );
	set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
}

/**
 * Forgets the user's failed detail loads once one succeeds.
 *
 * @param int $user_id User ID.
 */
function mankai_portal_admin_payment_detail_clear_failures( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return;
	}
	delete_transient( 'mankai_admin_paydet_fail_' . $user_id );
}

/**
 * Validate payment post for admin detail view.
 *
 * @param int $payment_id Payment post ID.
 * @return WP_Post|null
 */
function mankai_portal_admin_get_payment_post_for_detail( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return null;
	}
	$post = get_post( $payment_id );
	if ( ! ( $post instanceof WP_Post ) ) {
		return null;
	}
	if ( MANKAI_PORTAL_PAYMENT_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
		return null;
	}
	return $post;
}

/**
 * Minor-unit scale for a refundable cap: decimals, divisor, and input step.
 *
 * Multi-currency audit phase 3. Both refund boxes below divided the cap by a
 * hardcoded 100 and offered `step="0.01"`, which is only correct for a
 * 2-decimal currency. For a 0-decimal one a JPY 10,000 cap rendered as "¥100"
 * with the amount input capped at 100 - 100x too small. A *full* refund still
 * went through, because assets/js/admin-payment-detail.js multiplied the typed
 * amount back up by the same wrong 100 and the two errors cancelled; every
 * *partial* refund forced the admin to type a figure 100x smaller than intended
 * with nothing on screen explaining why.
 *
 * The scale must come from the currency the cap was already scaled by - the one
 * cp_portal_{stripe,paypal}_refunds_get_payment_currency() reads straight off
 * the payment with no fallback - and NOT from the $currency this file computes
 * for display. That one runs through mankai_portal_admin_effective_display_currency()
 * and falls back to the entity's or the site's currency, i.e. it is exactly the
 * guess phase 2 removed from the cap itself. Resolving the currency a second
 * time, a second way, is the bug class this audit is closing; this file only
 * scales and shows the cap those modules return.
 *
 * A cap of 0 hides the refund form entirely (both modules fail closed on a
 * payment with no recorded currency), so '' can only reach here from a caller
 * with no resolver available at all; 2 keeps that degenerate path on the
 * behaviour it has today.
 *
 * @param string $currency Uppercase ISO code as the refund module resolved it, or ''.
 * @return array{decimals:int,divisor:float,step:string} Scale of one minor unit.
 */
function mankai_portal_admin_refund_minor_unit_scale( $currency ) {
	$code     = is_string( $currency ) ? strtoupper( trim( $currency ) ) : '';
	$decimals = 2;
	if ( '' !== $code ) {
		$decimals = max( 0, (int) mankai_portal_get_currency_decimals( $code ) );
	}
	$divisor = (float) pow( 10, $decimals );

	return array(
		'decimals' => $decimals,
		'divisor'  => $divisor,
		// One minor unit, as the `min`/`step` of a number input: "0.01" for a
		// 2-decimal currency (byte-identical to the old hardcoded pair), "1" for
		// a 0-decimal one, "0.001" for a 3-decimal one.
		'step'     => number_format( 1 / $divisor, $decimals, '.', '' ),
	);
}

/**
 * Build escaped HTML for the payment detail modal body: the summary, then the Stripe and PayPal refunds and
 * refund forms (payment-detail-data.php, payment-detail-sections.php).
 *
 * @param int $payment_id Valid mankai_crm_payment post ID.
 * @return string
 */
function mankai_portal_admin_render_payment_detail_html( $payment_id ) {
	$payment_id = absint( $payment_id );
	$facts      = mankai_portal_admin_payment_detail_facts( $payment_id );
	$currency   = $facts['currency'];

	ob_start();
	mankai_portal_admin_payment_detail_echo_summary( $payment_id, $facts );
	mankai_portal_admin_payment_detail_echo_stripe_refund_log( $payment_id, $currency );
	mankai_portal_admin_payment_detail_echo_stripe_refund_form( $payment_id, $currency );
	mankai_portal_admin_payment_detail_echo_paypal_refund_log( $payment_id, $currency );
	mankai_portal_admin_payment_detail_echo_paypal_refund_form( $payment_id, $currency );

	$html = (string) ob_get_clean();

	return '<div class="cp-finance-ajax-shell cp-pay-detail-ajax-root" data-cp-finance-ajax="payment-detail">' . $html . '</div>';
}

/**
 * AJAX handler: return modal body HTML for a payment post.
 */
function mankai_portal_ajax_admin_payment_detail() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}

	$uid = get_current_user_id();
	if ( mankai_portal_admin_payment_detail_is_rate_limited( $uid ) ) {
		wp_send_json_error( array( 'message' => __( 'Too many attempts. Please wait a few minutes.', 'mankai-crm' ) ), 429 );
	}

	if ( ! check_ajax_referer( 'mankai_admin_payment_detail', 'nonce', false ) ) {
		mankai_portal_admin_payment_detail_bump_failures( $uid );
		wp_send_json_error( array( 'message' => __( 'Session expired. Reload the page.', 'mankai-crm' ) ), 403 );
	}

	$payment_id = isset( $_POST['payment_id'] ) ? absint( $_POST['payment_id'] ) : 0;
	$post       = mankai_portal_admin_get_payment_post_for_detail( $payment_id );

	if ( ! $post ) {
		mankai_portal_admin_payment_detail_bump_failures( $uid );
		wp_send_json_error( array( 'message' => __( 'Unable to load this payment.', 'mankai-crm' ) ), 404 );
	}

	mankai_portal_admin_payment_detail_clear_failures( $uid );

	$html = mankai_portal_admin_render_payment_detail_html( $payment_id );

	wp_send_json_success(
		array(
			'title' => sprintf(
				/* translators: %d: payment post ID. */
				__( 'Payment #%d', 'mankai-crm' ),
				$payment_id
			),
			'html'  => $html,
		)
	);
}

/**
 * Validate expense post for admin detail view.
 *
 * @param int $expense_id Expense post ID.
 * @return WP_Post|null
 */
function mankai_portal_admin_get_expense_post_for_detail( $expense_id ) {
	$expense_id = absint( $expense_id );
	if ( ! $expense_id || ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) ) {
		return null;
	}
	$post = get_post( $expense_id );
	if ( ! ( $post instanceof WP_Post ) ) {
		return null;
	}
	if ( MANKAI_PORTAL_EXPENSE_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
		return null;
	}
	return $post;
}

/**
 * When an expense was added, as the staff language writes a date and a time.
 *
 * @param int $expense_id Expense post ID.
 * @return string '' when the post has no date.
 */
function mankai_portal_admin_expense_added_text( $expense_id ) {
	$stamp = (int) get_post_timestamp( $expense_id );
	return $stamp > 0 ? mankai_portal_client_date( 'long', $stamp ) . ' ' . mankai_portal_client_date( 'time', $stamp ) : '';
}

/**
 * Build escaped HTML for the expense detail modal body.
 *
 * @param int $expense_id Valid expense post ID.
 * @return string
 */
function mankai_portal_admin_render_expense_detail_html( $expense_id ) {
	$expense_id = absint( $expense_id );
	$acc        = absint( get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
	$amt        = get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true );
	$amt_f      = mankai_portal_to_float( $amt );
	$edate      = sanitize_text_field( (string) get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) );
	$edate_disp = $edate ? mankai_portal_client_date_wall( 'long', (int) strtotime( $edate . ' 12:00:00' ) ) : '-';
	$cat        = sanitize_key( (string) get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) );
	$notes      = (string) get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_NOTES, true );
	$title      = get_the_title( $expense_id );

	$rn_raw = ( defined( 'MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE' ) )
		? sanitize_text_field( (string) get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE, true ) )
		: '';

	$acc_title = $acc ? get_the_title( $acc ) : '';
	$cur       = $acc ? mankai_portal_get_currency( $acc ) : mankai_portal_get_default_currency();
	$cur       = mankai_portal_admin_effective_display_currency( $cur );

	$raw_json = get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, true );
	$rids     = array();
	if ( is_string( $raw_json ) ) {
		$decoded = json_decode( $raw_json, true );
		$rids    = is_array( $decoded ) ? array_map( 'absint', $decoded ) : array(); // Receipt ids: whole numbers as they are decoded.
	}

	$account_html = '-';
	if ( $acc && $acc_title ) {
		$detail_url = function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' )
			? mankai_portal_get_admin_invoice_account_detail_url( $acc )
			: '';
		if ( $detail_url ) {
			$account_html = '<a href="' . esc_url( $detail_url ) . '">' . esc_html( $acc_title ) . '</a> <span class="cp-pay-detail-inline-meta">#' . esc_html( (string) $acc ) . '</span>';
		} else {
			$account_html = esc_html( $acc_title ) . ' <span class="cp-pay-detail-inline-meta">#' . esc_html( (string) $acc ) . '</span>';
		}
	}

	$mig_src_key   = defined( 'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_SOURCE' ) ? MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_SOURCE : '_mankai_legacy_migration_source';
	$mig_batch_key = defined( 'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_BATCH' ) ? MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_BATCH : '_mankai_legacy_migration_batch';
	$mig_src       = sanitize_text_field( (string) get_post_meta( $expense_id, $mig_src_key, true ) );
	$mig_batch     = sanitize_text_field( (string) get_post_meta( $expense_id, $mig_batch_key, true ) );

	$cat_disp = ( $cat && function_exists( 'mankai_portal_admin_expenses_category_label' ) )
		? mankai_portal_admin_expenses_category_label( $cat )
		: $cat;

	ob_start();
	echo '<div class="cp-pay-detail-hero cp-exp-detail-hero">';
	$amt_html = wp_kses_post( mankai_portal_format_money( $amt_f, $cur ) );
	echo '<div class="cp-pay-detail-hero__amount">' . $amt_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_portal_admin_render_expense_detail_html().
	echo '<div class="cp-pay-detail-hero__meta">';
	echo '<span class="cp-pay-detail-hero__status">' . esc_html( $edate_disp ) . '</span>';
	if ( $cat_disp ) {
		echo '<span class="cp-pay-detail-hero__sep" aria-hidden="true">·</span>';
		echo '<span class="cp-pay-detail-hero__method">' . esc_html( $cat_disp ) . '</span>';
	}
	echo '</div>';
	echo '</div>';

	echo '<dl class="cp-pay-detail-dl">';
	echo '<dt>' . esc_html__( 'Invoice account', 'mankai-crm' ) . '</dt><dd class="cp-exp-detail-account">' . $account_html . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_portal_admin_render_expense_detail_html().
	echo '<dt>' . esc_html__( 'Title', 'mankai-crm' ) . '</dt><dd>' . esc_html( $title ? $title : '-' ) . '</dd>';
	if ( $rn_raw ) {
		echo '<dt>' . esc_html__( 'Related note', 'mankai-crm' ) . '</dt><dd>' . esc_html( $rn_raw ) . '</dd>';
	}
	if ( $notes ) {
		echo '<dt>' . esc_html__( 'Notes', 'mankai-crm' ) . '</dt><dd>' . nl2br( esc_html( $notes ) ) . '</dd>';
	}
	if ( $mig_src || $mig_batch ) {
		echo '<dt>' . esc_html__( 'Migration', 'mankai-crm' ) . '</dt><dd>';
		if ( $mig_src ) {
			echo esc_html( $mig_src );
		}
		if ( $mig_batch ) {
			echo ( $mig_src ? ' · ' : '' ) . esc_html( $mig_batch );
		}
		echo '</dd>';
	}
	$post_local = mankai_portal_admin_expense_added_text( $expense_id );
	echo '<dt>' . esc_html__( 'Added', 'mankai-crm' ) . '</dt><dd>' . esc_html( $post_local ? $post_local : '-' ) . '</dd>';
	echo '</dl>';

	if ( ! empty( $rids ) ) {
		echo '<div class="cp-pay-detail-refunds">';
		echo '<p class="cp-pay-detail-refunds__title">' . esc_html__( 'Receipts & files', 'mankai-crm' ) . '</p>';
		echo '<ul class="cp-pay-detail-refunds__list">';
		foreach ( $rids as $rid ) {
			$url = function_exists( 'mankai_private_media_delivery_url' )
				? mankai_private_media_delivery_url( absint( $rid ) )
				: wp_get_attachment_url( $rid );
			if ( $url ) {
				echo '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html(
					sprintf(
						/* translators: %d: attachment ID */
						__( 'File #%d', 'mankai-crm' ),
						(int) $rid
					)
				) . '</a></li>';
			}
		}
		echo '</ul></div>';
	}

	$edit_url = function_exists( 'mankai_portal_get_admin_expenses_page_url' )
		? mankai_portal_get_admin_expenses_page_url( array( 'cp_ex_edit' => (string) $expense_id ) )
		: add_query_arg(
			array(
				'page'       => 'mankai-crm-menu-expenses',
				'cp_ex_edit' => (string) $expense_id,
			),
			admin_url( 'admin.php' )
		);

	echo '<div class="cp-exp-detail-actions">';
	echo '<a class="crm-btn crm-btn--primary crm-btn--sm" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit expense', 'mankai-crm' ) . '</a>';
	if ( current_user_can( 'delete_post', $expense_id ) ) {
		mankai_portal_expense_delete_form( $expense_id );
	}
	echo '</div>';

	$html = (string) ob_get_clean();

	return '<div class="cp-finance-ajax-shell cp-pay-detail-ajax-root" data-cp-finance-ajax="expense-detail">' . $html . '</div>';
}

/**
 * AJAX handler: return modal body HTML for an expense post.
 */
function mankai_portal_ajax_admin_expense_detail() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}

	$uid = get_current_user_id();
	if ( mankai_portal_admin_payment_detail_is_rate_limited( $uid ) ) {
		wp_send_json_error( array( 'message' => __( 'Too many attempts. Please wait a few minutes.', 'mankai-crm' ) ), 429 );
	}

	if ( ! check_ajax_referer( 'mankai_admin_expense_detail', 'nonce', false ) ) {
		mankai_portal_admin_payment_detail_bump_failures( $uid );
		wp_send_json_error( array( 'message' => __( 'Session expired. Reload the page.', 'mankai-crm' ) ), 403 );
	}

	$expense_id = isset( $_POST['expense_id'] ) ? absint( $_POST['expense_id'] ) : 0;
	$post       = mankai_portal_admin_get_expense_post_for_detail( $expense_id );

	if ( ! $post ) {
		mankai_portal_admin_payment_detail_bump_failures( $uid );
		wp_send_json_error( array( 'message' => __( 'Unable to load this expense.', 'mankai-crm' ) ), 404 );
	}

	mankai_portal_admin_payment_detail_clear_failures( $uid );

	$html = mankai_portal_admin_render_expense_detail_html( $expense_id );

	wp_send_json_success(
		array(
			'title' => sprintf(
				/* translators: %d: expense post ID. */
				__( 'Expense #%d', 'mankai-crm' ),
				$expense_id
			),
			'html'  => $html,
		)
	);
}
