<?php
/**
 * A paid booking payment that never became a booking, and that the gateway still holds, is told to the studio.
 *
 * The return page, the gateway webhooks and the reconcile cron (stripe-pending.php) finish a paid Stripe or PayPal
 * booking, and give the money back when the booking can never be made. If none of them gets through (a webhook never
 * set up, a gateway that gave up retrying, a refusal nobody foresaw), the payment would sit with the studio: paid, no
 * session, and nobody told. Once a day this check looks for booking payments the plugin knows were paid, once the
 * gateways have stopped resending their notices (about three days), that still have no booking and no payment record.
 * It asks the gateway how much of each is still held: a payment refunded in full is marked refunded and left alone; one
 * still held, in full or in part, is emailed to the studio once (who paid, how much is still held, when, and what to
 * do, starting with whether the studio already booked the client by hand). A payment the gateway cannot tell about
 * (unreachable, or it no longer knows the payment, as after an account change) is asked about again on later days,
 * least recently asked first, and after a week of no answer the studio is told once to look it up. It never refunds by
 * itself. Checkouts it has told about are removed a month later, and finished or abandoned ones after the same two
 * weeks the reconcile cron uses.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a paid booking payment may wait for its booking: the gateways resend their notices for up to three days. */
if ( ! defined( 'MANKAI_PI_STUCK_PAID_AFTER' ) ) {
	define( 'MANKAI_PI_STUCK_PAID_AFTER', 280800 ); // 3 days 6 hours in seconds, written out so the file loads before WordPress's time constants exist.
}

/** Days a payment's gateway may go without an answer before the studio is asked to look it up. */
if ( ! defined( 'MANKAI_PI_STUCK_PAID_TRIES' ) ) {
	define( 'MANKAI_PI_STUCK_PAID_TRIES', 7 );
}

/**
 * Every booking checkout row, oldest first, a page at a time (the table can hold thousands of abandoned checkouts).
 *
 * @param callable $visit Called with ( option name, row array ) for each row.
 * @return void
 */
function mankai_pi_stuck_paid_each_row( callable $visit ) {
	global $wpdb;
	$after = 0;
	for ( $page = 0; $page < 200; $page++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the booking checkout rows are options under one prefix, read in pages once a day.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d ORDER BY option_id ASC LIMIT %d", $wpdb->esc_like( 'mankai_stp_booking_' ) . '%', $after, 500 ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$after = (int) $r['option_id'];
			$row   = maybe_unserialize( $r['option_value'] );
			if ( is_array( $row ) ) {
				$visit( (string) $r['option_name'], $row );
			}
		}
		if ( count( (array) $rows ) < 500 ) {
			return;
		}
	}
}

/**
 * Whether a checkout row is a payment the plugin knows was paid, long enough ago that no gateway notice will finish it,
 * with no booking, no payment record and no notice yet.
 *
 * @param array<string,mixed> $row Checkout row.
 * @param int                 $now Unix time to judge ages by.
 * @return bool
 */
function mankai_pi_stuck_paid_is_candidate( array $row, $now ) {
	$token  = sanitize_text_field( (string) ( $row['_token'] ?? '' ) );
	$status = sanitize_key( (string) ( $row['status'] ?? '' ) );
	$paid   = in_array( $status, array( 'paid', 'completed' ), true ) || ( 'completed' === ( $row['payment_status'] ?? '' ) && ! in_array( $status, array( 'refunded', 'cancelled' ), true ) );
	if ( '' === $token || ! $paid || ! empty( $row['_stuck_notified'] ) || (int) $now - (int) ( $row['_created'] ?? $now ) < MANKAI_PI_STUCK_PAID_AFTER ) {
		return false;
	}
	if ( mankai_pi_stripe_booking_completed_id( $token ) > 0 ) {
		return false;
	}
	$txn   = sanitize_text_field( (string) ( $row['txn_id'] ?? '' ) );
	$order = sanitize_text_field( (string) ( $row['paypal_order_id'] ?? '' ) );
	return ! ( ( '' !== $txn && mankai_portal_find_payment_id_by_gateway_transaction_id( $txn ) ) || ( '' !== $order && mankai_portal_find_payment_id_by_paypal_order_id( $order ) ) );
}

/**
 * Whether a checkout row should be removed: told about a month ago, or finished or abandoned two weeks ago.
 *
 * @param array<string,mixed> $row Checkout row.
 * @param int                 $now Unix time.
 * @return bool
 */
function mankai_pi_stuck_paid_is_prunable( array $row, $now ) {
	if ( ! empty( $row['_stuck_notified'] ) ) {
		return (int) $now - (int) $row['_stuck_notified'] > 30 * DAY_IN_SECONDS;
	}
	$status = sanitize_key( (string) ( $row['status'] ?? 'pending_payment' ) );
	return in_array( $status, array( 'pending_payment', 'cancelled', 'refunded' ), true ) && (int) $now - (int) ( $row['_created'] ?? $now ) > MANKAI_PI_STRIPE_PENDING_MAX_AGE;
}

/**
 * What PayPal says about an order's payment now.
 *
 * @param string $order PayPal order id.
 * @return array{state:string,held:float|null,currency:string} held is the amount still held (null when PayPal does not say).
 */
function mankai_pi_stuck_paid_paypal_state( $order ) {
	$oauth = mankai_pi_paypal_oauth();
	$body  = is_wp_error( $oauth ) ? $oauth : mankai_pi_paypal_get_order( $oauth, $order );
	if ( is_wp_error( $body ) || empty( $body ) ) {
		return array(
			'state'    => 'unknown',
			'held'     => null,
			'currency' => '',
		);
	}
	$capture = mankai_pi_paypal_extract_capture( $body );
	if ( ! $capture || '' === $capture['id'] ) {
		return array(
			'state'    => 'unknown',
			'held'     => null,
			'currency' => '',
		); // No capture PayPal knows of: ask again.
	}
	if ( 'REFUNDED' === $capture['status'] ) {
		return array(
			'state'    => 'refunded',
			'held'     => 0.0,
			'currency' => $capture['currency'],
		);
	}
	if ( ! in_array( $capture['status'], array( 'COMPLETED', 'PARTIALLY_REFUNDED' ), true ) ) {
		return array(
			'state'    => 'unknown',
			'held'     => null,
			'currency' => $capture['currency'],
		);
	}
	$refunds  = (array) ( $body['purchase_units'][0]['payments']['refunds'] ?? array() );
	$refunded = 0.0;
	foreach ( $refunds as $refund ) {
		if ( is_array( $refund ) && 'COMPLETED' === strtoupper( (string) ( $refund['status'] ?? 'COMPLETED' ) ) ) {
			$refunded += (float) ( $refund['amount']['value'] ?? 0 );
		}
	}
	$held = round( $capture['amount'] - $refunded, 2 );
	if ( 'PARTIALLY_REFUNDED' === $capture['status'] && ! $refunds ) {
		$held = null; // Part was refunded, PayPal did not list how much.
	}
	return array(
		'state'    => ( null !== $held && $held <= 0.0 ) ? 'refunded' : 'held',
		'held'     => $held,
		'currency' => $capture['currency'],
	);
}

/**
 * What Stripe says about a payment intent now: what was received against what was refunded.
 *
 * @param string $pi Payment intent id.
 * @return array{state:string,held:float|null,currency:string}
 */
function mankai_pi_stuck_paid_stripe_state( $pi ) {
	$intent  = mankai_portal_stripe_api_request( 'payment_intents/' . rawurlencode( $pi ), array(), 'GET' );
	$refunds = is_wp_error( $intent ) ? $intent : mankai_portal_stripe_api_request( 'refunds?payment_intent=' . rawurlencode( $pi ) . '&limit=100', array(), 'GET' );
	if ( is_wp_error( $refunds ) || ! is_array( $intent ) || ! is_array( $refunds ) || ! isset( $refunds['data'] ) ) {
		return array(
			'state'    => 'unknown',
			'held'     => null,
			'currency' => '',
		);
	}
	$currency = strtoupper( (string) ( $intent['currency'] ?? '' ) );
	$received = (int) ( $intent['amount_received'] ?? 0 );
	if ( $received <= 0 ) {
		return array(
			'state'    => 'unknown',
			'held'     => null,
			'currency' => $currency,
		);
	}
	$refunded = 0;
	foreach ( (array) $refunds['data'] as $refund ) {
		if ( is_array( $refund ) && in_array( (string) ( $refund['status'] ?? '' ), array( 'succeeded', 'pending' ), true ) ) {
			$refunded += (int) ( $refund['amount'] ?? 0 );
		}
	}
	$held = $received - $refunded;
	return array(
		'state'    => $held <= 0 ? 'refunded' : 'held',
		'held'     => max( 0, $held ) / pow( 10, mankai_portal_money_decimals( $currency ) ),
		'currency' => $currency,
	);
}

/**
 * What the gateway says about a paid booking payment now.
 *
 * @param array<string,mixed> $row Checkout row.
 * @return array{state:string,held:float|null,currency:string} state: held (in full or in part), refunded (in full), or
 *                                                              unknown (no answer, or the gateway does not know it).
 */
function mankai_pi_stuck_paid_gateway_state( array $row ) {
	$order = sanitize_text_field( (string) ( $row['paypal_order_id'] ?? '' ) );
	if ( '' !== $order ) {
		return mankai_pi_stuck_paid_paypal_state( $order );
	}
	$pi = sanitize_text_field( (string) ( $row['txn_id'] ?? '' ) );
	return '' === $pi ? array(
		'state'    => 'unknown',
		'held'     => null,
		'currency' => '',
	) : mankai_pi_stuck_paid_stripe_state( $pi );
}

/**
 * The studio's email about one payment: still held (in full or in part), or one the gateway would not tell about.
 *
 * @param array<string,mixed>                                 $row   Paid checkout row.
 * @param array{state:string,held:float|null,currency:string} $state What the gateway said.
 * @return array{subject:string,body:string}
 */
function mankai_pi_stuck_paid_notice( array $row, array $state ) {
	$post   = is_array( $row['post_data'] ?? null ) ? $row['post_data'] : array();
	$user   = absint( $row['user_id'] ?? 0 ) ? get_userdata( absint( $row['user_id'] ) ) : false;
	$email  = $user ? (string) $user->user_email : sanitize_email( (string) ( $post['client_email'] ?? '' ) );
	$name   = $user ? (string) $user->display_name : trim( sanitize_text_field( (string) ( $post['client_fname'] ?? '' ) ) . ' ' . sanitize_text_field( (string) ( $post['client_lname'] ?? '' ) ) );
	$order  = sanitize_text_field( (string) ( $row['paypal_order_id'] ?? '' ) );
	$ctx    = '' !== $order ? mankai_pi_paypal_order_ctx_get( $order ) : null;
	$amount = isset( $row['amount'] ) ? (float) $row['amount'] : (float) ( $ctx['amount'] ?? 0 );
	$curr   = strtoupper( (string) ( $row['currency'] ?? ( $ctx['currency'] ?? $state['currency'] ) ) );
	$where  = '' !== $order ? 'PayPal' : 'Stripe';
	$ref    = '' !== $order ? $order : sanitize_text_field( (string) ( $row['txn_id'] ?? ( $row['cs_id'] ?? '' ) ) );
	$held   = $state['held'];
	if ( 'held' !== $state['state'] ) {
		/* translators: 1: Stripe or PayPal, 2: Stripe or PayPal. */
		$intro = sprintf( __( 'A client paid for a booking on %1$s more than ten days ago. The CRM has no booking and no payment on record for it, and for a week %2$s could not tell the CRM whether the money is still held (it did not answer, or it no longer knows this payment, for example after the account was changed). Please look it up yourself.', 'mankai-crm' ), $where, $where );
	} elseif ( null === $held || $held < $amount - 0.005 ) {
		/* translators: 1: Stripe or PayPal, 2: Stripe or PayPal. */
		$intro = sprintf( __( 'A client paid for a booking on %1$s more than three days ago. The CRM has no booking and no payment on record for it, and %2$s shows part of it refunded and the rest still kept.', 'mankai-crm' ), $where, $where );
	} else {
		/* translators: 1: Stripe or PayPal, 2: Stripe or PayPal. */
		$intro = sprintf( __( 'A client paid for a booking on %1$s more than three days ago. The CRM has no booking and no payment on record for it, and %2$s still shows the money as kept (not refunded).', 'mankai-crm' ), $where, $where );
	}
	$lines = array(
		$intro,
		'',
		/* translators: %s: client name and email. */
		sprintf( __( 'Client: %s', 'mankai-crm' ), trim( $name . ( '' !== $email ? ' <' . $email . '>' : '' ) ) ),
		/* translators: 1: amount, 2: currency. */
		sprintf( __( 'Amount paid: %1$s %2$s', 'mankai-crm' ), number_format( $amount, 2 ), $curr ),
	);
	if ( 'held' === $state['state'] ) {
		$lines[] = null === $held
			/* translators: %s: Stripe or PayPal. */
			? sprintf( __( 'Still held: part of it (%s did not say how much)', 'mankai-crm' ), $where )
			/* translators: 1: amount, 2: currency. */
			: sprintf( __( 'Still held: %1$s %2$s', 'mankai-crm' ), number_format( (float) $held, 2 ), $curr );
	}
	/* translators: %s: date and time. */
	$lines[] = sprintf( __( 'Checkout started: %s', 'mankai-crm' ), mankai_portal_client_date( 'long', (int) ( $row['_created'] ?? time() ) ) . ' ' . mankai_portal_client_date( 'time', (int) ( $row['_created'] ?? time() ) ) );
	/* translators: 1: Stripe or PayPal, 2: payment reference. */
	$lines[] = sprintf( __( '%1$s reference: %2$s', 'mankai-crm' ), $where, $ref );
	$lines[] = '';
	$lines[] = __( 'What to do: first check whether you already booked this client by hand. If you did, this should be the payment recorded on that session: record it there if it is not, and if the client also paid for that session another way, refund one of the two.', 'mankai-crm' );
	/* translators: %s: Stripe or PayPal. */
	$lines[] = sprintf( __( 'If you did not, either add the session for them in the CRM and record this payment, or refund what is still held in %s. The CRM will not refund it by itself, and will not email about this payment again.', 'mankai-crm' ), $where );
	return array(
		'subject' => __( 'A paid booking was never made: please check this payment', 'mankai-crm' ),
		'body'    => implode( "\n", $lines ),
	);
}

/**
 * Ask the gateway about one candidate and act on the answer.
 *
 * @param string              $token  Checkout token.
 * @param array<string,mixed> $row    Checkout row.
 * @param int                 $now    Unix time.
 * @param string              $studio Studio email ('' = none).
 * @return int 1 when the studio was emailed.
 */
function mankai_pi_stuck_paid_handle( $token, array $row, $now, $studio ) {
	$state = mankai_pi_stuck_paid_gateway_state( $row );
	if ( 'refunded' === $state['state'] ) {
		mankai_pi_stripe_pending_put(
			'booking',
			$token,
			array(
				'status'         => 'refunded',
				'payment_status' => 'refunded',
				'refunded_at'    => $now,
			)
		);
		return 0;
	}
	$tries = (int) ( $row['_stuck_tries'] ?? 0 ) + ( 'held' === $state['state'] ? 0 : 1 );
	mankai_pi_stripe_pending_put(
        'booking',
        $token,
        array(
			'_stuck_checked' => $now,
			'_stuck_tries'   => $tries,
        )
    );
	if ( '' === $studio || ( 'held' !== $state['state'] && $tries < MANKAI_PI_STUCK_PAID_TRIES ) ) {
		return 0; // Asked again on a later day, after the payments asked about less recently.
	}
	$notice = mankai_pi_stuck_paid_notice( $row, $state );
	if ( ! wp_mail( $studio, $notice['subject'], $notice['body'] ) ) {
		return 0;
	}
	mankai_pi_stripe_pending_put( 'booking', $token, array( '_stuck_notified' => $now ) );
	return 1;
}

/**
 * The daily check: tell the studio once about each paid booking payment the gateway still holds, and tidy old rows.
 *
 * @param int|string|null $now Unix time (anything else = now: the cron hook passes nothing, a bare do_action() '').
 * @return int Notices sent.
 */
function mankai_pi_stuck_paid_check( $now = null ) {
	$now  = is_numeric( $now ) && (int) $now > 0 ? (int) $now : time();
	$last = (int) get_option( 'mankai_pi_stuck_paid_checked', 0 );
	if ( $now - $last < DAY_IN_SECONDS - HOUR_IN_SECONDS ) {
		return 0; // Runs with the webhook cron every few hours; looks once a day.
	}
	update_option( 'mankai_pi_stuck_paid_checked', $now, false );
	$found = array();
	mankai_pi_stuck_paid_each_row(
		static function ( $name, array $row ) use ( $now, &$found ) {
			if ( mankai_pi_stuck_paid_is_prunable( $row, $now ) ) {
				delete_option( $name );
			} elseif ( mankai_pi_stuck_paid_is_candidate( $row, $now ) ) {
				$found[ (string) $row['_token'] ] = $row;
			}
		}
	);
	// Least recently asked first, and a bounded number of gateway look-ups a day.
	uasort(
		$found,
		static function ( $a, $b ) {
			return (int) ( $a['_stuck_checked'] ?? 0 ) <=> (int) ( $b['_stuck_checked'] ?? 0 );
		}
	);
	$studio = mankai_portal_studio_email();
	$sent   = 0;
	foreach ( array_slice( $found, 0, 25, true ) as $token => $row ) {
		$sent += mankai_pi_stuck_paid_handle( (string) $token, $row, $now, $studio );
	}
	return $sent;
}
add_action( 'mankai_portal_webhook_cron', 'mankai_pi_stuck_paid_check', 20 );
