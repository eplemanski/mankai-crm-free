<?php
/**
 * Durable gateway reconciliation queue (PAY-006, invariant I7).
 *
 * When an external charge succeeds but WordPress persistence fails (payment
 * post insert failure, process death between capture and commit, refused
 * refund), a durable event row is written so the money can be reconciled by
 * cron replay or by an operator. Replay is idempotent by gateway transaction
 * id. Events are autoload-`no` option rows: durable with or without a
 * persistent object cache, bounded per run, resumable.
 *
 * Operator runbook: see docs/hardening/agent-1-revenue-integration-manifest.md §8.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PI_RECON_CRON_HOOK' ) ) {
	define( 'MANKAI_PI_RECON_CRON_HOOK', 'mankai_pi_recon_cron' );
}
if ( ! defined( 'MANKAI_PI_RECON_MAX_ATTEMPTS' ) ) {
	define( 'MANKAI_PI_RECON_MAX_ATTEMPTS', 5 );
}
if ( ! defined( 'MANKAI_PI_RECON_BATCH' ) ) {
	define( 'MANKAI_PI_RECON_BATCH', 10 );
}

add_action( MANKAI_PI_RECON_CRON_HOOK, 'mankai_pi_recon_run' );

/**
 * Queue a durable reconciliation event and schedule the worker.
 *
 * @param array $event array{
 *     type:string      'payment_record'|'refund_required' (both replay; a capture nothing can match is recorded
 *                      with mankai_pi_recon_record_unmatched_capture() instead, which never replays),
 *     gateway:string   'paypal'|'stripe'|'gift_card',
 *     txn_id:string    Gateway transaction/capture id,
 *     amount:float, currency:string,
 *     recipe?:array    Meta recipe to recreate a payment post (payment_record),
 *     note?:string,
 * }.
 * @return string Event id ('' on failure).
 */
function mankai_pi_recon_enqueue( array $event ) {
	$id = 'r' . time() . substr( md5( (string) wp_rand() . microtime() ), 0, 10 );

	$event['v']            = 1;
	$event['id']           = $id;
	$event['attempts']     = 0;
	$event['next_attempt'] = time();
	$event['created']      = time();
	$event['state']        = 'queued';

	if ( ! add_option( 'mankai_pi_recon_evt_' . $id, $event, '', false ) ) {
		return '';
	}

	if ( function_exists( 'do_action' ) ) {
		do_action( 'mankai_pi_reconciliation_event_queued', $id, $event );
	}

	mankai_pi_recon_alert_admin( $event, __( 'A gateway payment needs reconciliation. Automatic replay is scheduled; details below.', 'mankai-crm' ) );
	mankai_pi_recon_schedule( 120 );

	return $id;
}

/**
 * Schedule the worker if it is not already pending.
 *
 * @param int $delay Seconds until run.
 */
function mankai_pi_recon_schedule( $delay = 300 ) {
	if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
		return;
	}
	if ( ! wp_next_scheduled( MANKAI_PI_RECON_CRON_HOOK ) ) {
		wp_schedule_single_event( time() + max( 30, (int) $delay ), MANKAI_PI_RECON_CRON_HOOK );
	}
}

/**
 * List queued event option names (bounded, prepared).
 *
 * @param int $limit Max rows.
 * @return string[] Option names.
 */
function mankai_pi_recon_list_event_options( $limit = MANKAI_PI_RECON_BATCH ) {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return array();
	}
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT %d",
			$wpdb->esc_like( 'mankai_pi_recon_evt_' ) . '%',
			max( 1, (int) $limit )
		)
	);
	return is_array( $names ) ? $names : array();
}

/**
 * Cron worker: bounded, resumable, claim-per-event.
 */
function mankai_pi_recon_run() {
	$names   = mankai_pi_recon_list_event_options( MANKAI_PI_RECON_BATCH );
	$pending = false;

	foreach ( $names as $name ) {
		$event = get_option( $name, null );
		if ( ! is_array( $event ) ) {
			delete_option( $name );
			continue;
		}
		if ( 'needs_operator' === ( $event['state'] ?? '' ) ) {
			continue; // Operator-owned; keep for audit, do not retry.
		}
		if ( (int) ( $event['next_attempt'] ?? 0 ) > time() ) {
			$pending = true;
			continue;
		}

		// Atomic claim so overlapping cron runs cannot double-process an event. add_option() is not one (it overwrites
		// a concurrent claim and still says yes), so the claim is an INSERT IGNORE.
		$claim = 'mankai_pi_recon_claim_' . sanitize_key( (string) ( $event['id'] ?? md5( $name ) ) );
		if ( ! mankai_pi_option_add_exclusive( $claim, time() ) ) {
			$claim_ts = (int) mankai_pi_option_get_uncached( $claim );
			if ( $claim_ts && ( time() - $claim_ts ) > 900 ) {
				delete_option( $claim ); // Abandoned claim (worker died mid-event).
			}
			$pending = true;
			continue;
		}

		try {
			// Another run may have finished this event, and removed it, after it was listed above: work from the stored row.
			$event = mankai_pi_option_get_uncached( $name );
			if ( ! is_array( $event ) ) {
				continue;
			}
			$done = mankai_pi_recon_process_event( $event );
			if ( true === $done ) {
				delete_option( $name );
			} else {
				$event['attempts']   = (int) ( $event['attempts'] ?? 0 ) + 1;
				$event['last_error'] = is_wp_error( $done ) ? $done->get_error_code() : 'retry';
				if ( $event['attempts'] >= MANKAI_PI_RECON_MAX_ATTEMPTS ) {
					$event['state'] = 'needs_operator';
					mankai_pi_recon_alert_admin( $event, __( 'Automatic reconciliation gave up after repeated failures. Operator action required.', 'mankai-crm' ) );
				} else {
					// Exponential backoff: 5, 10, 20, 40 minutes.
					$event['next_attempt'] = time() + ( 300 * (int) pow( 2, max( 0, $event['attempts'] - 1 ) ) );
					$pending               = true;
				}
				update_option( $name, $event, false );
			}
		} finally {
			delete_option( $claim );
		}
	}

	if ( $pending || count( $names ) >= MANKAI_PI_RECON_BATCH ) {
		mankai_pi_recon_schedule( 300 );
	}
}

/**
 * Process one event. Idempotent by gateway_transaction_id.
 *
 * @param array $event Event payload.
 * @return true|false|WP_Error true = done, false/WP_Error = retry.
 */
function mankai_pi_recon_process_event( array $event ) {
	$type   = sanitize_key( (string) ( $event['type'] ?? '' ) );
	$txn_id = sanitize_text_field( (string) ( $event['txn_id'] ?? '' ) );

	if ( '' === $txn_id ) {
		return true; // Nothing actionable; drop.
	}

	// Replay guard: if a payment post already carries this txn, the money is on file.
	if ( function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$existing = mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id );
		if ( $existing ) {
			return true;
		}
	}

	if ( 'payment_record' === $type ) {
		return mankai_pi_recon_replay_payment_record( $event );
	}

	if ( 'refund_required' === $type ) {
		$gateway = sanitize_key( (string) ( $event['gateway'] ?? '' ) );
		if ( 'paypal' === $gateway && function_exists( 'mankai_pi_paypal_refund_capture' ) ) {
			$res = mankai_pi_paypal_refund_capture( $txn_id, (float) ( $event['amount'] ?? 0 ), (string) ( $event['currency'] ?? '' ), 'Automatic reconciliation refund' );
			return is_wp_error( $res ) ? $res : true;
		}
		if ( 'stripe' === $gateway && function_exists( 'mankai_portal_stripe_api_request' ) ) {
			$res = mankai_portal_stripe_api_request(
				'refunds',
				array( 'payment_intent' => $txn_id ),
				'POST',
				array( 'Idempotency-Key' => 'cp1r-' . md5( $txn_id ) )
			);
			return is_wp_error( $res ) ? $res : true;
		}
		return new WP_Error( 'cp_pi_recon_gateway', 'No refund handler for gateway ' . $gateway );
	}

	// 'orphan_capture' and unknown types cannot be replayed automatically:
	// keep them for the operator (treat as terminal failure path).
	return new WP_Error( 'cp_pi_recon_manual', 'Manual reconciliation required' );
}

/**
 * Recreate a payment post from a stored recipe (idempotent by txn id).
 *
 * @param array $event Event with recipe: array{post_title:string, meta:array<string,mixed>}.
 * @return true|WP_Error
 */
function mankai_pi_recon_replay_payment_record( array $event ) {
	$recipe = isset( $event['recipe'] ) && is_array( $event['recipe'] ) ? $event['recipe'] : array();
	$meta   = isset( $recipe['meta'] ) && is_array( $recipe['meta'] ) ? $recipe['meta'] : array();
	if ( empty( $meta ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return new WP_Error( 'cp_pi_recon_recipe', 'Missing replay recipe' );
	}

	$pay_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => sanitize_text_field( (string) ( $recipe['post_title'] ?? 'Recovered payment' ) ),
		),
		true
	);
	if ( is_wp_error( $pay_id ) || ! $pay_id ) {
		return is_wp_error( $pay_id ) ? $pay_id : new WP_Error( 'cp_pi_recon_insert', 'Insert failed' );
	}

	foreach ( $meta as $k => $v ) {
		update_post_meta( $pay_id, mankai_portal_meta_key( sanitize_key( (string) $k ) ), $v );
	}
	update_post_meta( $pay_id, '_mankai_pi_reconciled', 1 );
	update_post_meta( $pay_id, '_mankai_pi_recon_event', sanitize_text_field( (string) ( $event['id'] ?? '' ) ) );

	$entity_id = absint( $meta['project_id'] ?? 0 );
	if ( $entity_id && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}
	if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_payment' ) ) {
		mankai_portal_sync_paid_amount_meta_for_payment( $pay_id );
	}
	do_action( 'mankai_portal_payment_recorded', $pay_id, $entity_id, absint( $meta['client_user_id'] ?? 0 ) );

	return true;
}

/**
 * Record a captured payment that cannot be matched to anything on this site, and tell the studio once.
 *
 * Nothing can replay this (the gateway moved the money, and no record says whose it is), so it does not go in the
 * replay queue: no cron is scheduled, no retry runs and no "gave up" email follows. One option row per gateway and
 * capture id is made with an atomic insert-if-absent (mankai_pi_option_add_exclusive(): a unique key on the option
 * name decides), and only the request that made the row sends the email, so a redelivery, or two deliveries at the
 * same moment, cannot send it twice. The row (mankai_pi_unmatched_<hash>, autoload no) stays as the operator's record.
 *
 * @param array<string,mixed> $event gateway ('paypal'|'stripe'), txn_id (the capture id), amount, currency, note.
 * @return string Option name of the new row, or '' when this capture was already recorded or has no id.
 */
function mankai_pi_recon_record_unmatched_capture( array $event ) {
	$txn_id  = sanitize_text_field( (string) ( $event['txn_id'] ?? '' ) );
	$gateway = sanitize_key( (string) ( $event['gateway'] ?? '' ) );
	if ( '' === $txn_id || '' === $gateway || ! function_exists( 'mankai_pi_option_add_exclusive' ) ) {
		return '';
	}
	$hash = md5( $gateway . '|' . $txn_id );
	$name = 'mankai_pi_unmatched_' . $hash;
	$row  = array(
		'v'        => 1,
		'id'       => substr( $hash, 0, 12 ),
		'type'     => 'unmatched_capture',
		'gateway'  => $gateway,
		'txn_id'   => $txn_id,
		'amount'   => (float) ( $event['amount'] ?? 0 ),
		'currency' => strtoupper( sanitize_text_field( (string) ( $event['currency'] ?? '' ) ) ),
		'note'     => sanitize_text_field( (string) ( $event['note'] ?? '' ) ),
		'state'    => 'needs_operator',
		'created'  => time(),
	);
	if ( ! mankai_pi_option_add_exclusive( $name, $row ) ) {
		return '';
	}
	$label = 'paypal' === $gateway ? 'PayPal' : ( 'stripe' === $gateway ? 'Stripe' : ucfirst( $gateway ) );
	mankai_pi_recon_alert_admin(
		$row,
		sprintf(
			/* translators: 1: payment gateway name, 2: amount, 3: currency, 4: the gateway's capture id. */
			__( 'A %1$s payment of %2$s %3$s (capture %4$s) was received but could not be matched to a record. Check reconciliation.', 'mankai-crm' ),
			$label,
			number_format( $row['amount'], 2 ),
			$row['currency'],
			$txn_id
		)
	);
	return $name;
}

/**
 * Plain-text operator alert. Never includes secrets or gateway payload PII —
 * only ids, amounts, and the admin next step.
 *
 * @param array  $event Event payload.
 * @param string $lead  First line of the message.
 */
function mankai_pi_recon_alert_admin( array $event, $lead ) {
	if ( ! function_exists( 'wp_mail' ) || ! function_exists( 'get_option' ) ) {
		return;
	}
	$admin = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : sanitize_email( (string) get_option( 'admin_email' ) );
	if ( ! is_email( $admin ) ) {
		return;
	}
	$subject = sprintf(
		/* translators: %s: site name. */
		__( '[%s] Payment reconciliation required', 'mankai-crm' ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
	);
	$body = $lead . "\n\n"
		. 'Event ID: ' . sanitize_text_field( (string) ( $event['id'] ?? '-' ) ) . "\n"
		. 'Type: ' . sanitize_key( (string) ( $event['type'] ?? '-' ) ) . "\n"
		. 'Gateway: ' . sanitize_key( (string) ( $event['gateway'] ?? '-' ) ) . "\n"
		. 'Transaction: ' . sanitize_text_field( (string) ( $event['txn_id'] ?? '-' ) ) . "\n"
		. 'Amount: ' . number_format( (float) ( $event['amount'] ?? 0 ), 2 ) . ' ' . sanitize_text_field( (string) ( $event['currency'] ?? '' ) ) . "\n"
		. 'Note: ' . sanitize_text_field( (string) ( $event['note'] ?? '-' ) ) . "\n\n"
		. ( 'unmatched_capture' === ( $event['type'] ?? '' )
			? __( 'Nothing will retry this: it cannot be matched on its own. Find the payment in the gateway dashboard, then record it against the right invoice or session by hand, or refund it. This is the only email about it.', 'mankai-crm' )
			: __( 'Reconciliation events are stored as wp_options rows prefixed mankai_pi_recon_evt_. Replay is automatic; events that reach needs_operator state require manual review (verify the charge in the gateway dashboard, then either record the payment manually or refund it).', 'mankai-crm' ) ) . "\n";
	wp_mail( $admin, $subject, $body );
}
