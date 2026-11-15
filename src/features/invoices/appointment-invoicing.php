<?php
/**
 * Phase 3: Appointment ↔ invoice line items (write path).
 *
 * Related touchpoints (payment / invoice sync across the app):
 * - Portal bill-pay / gateways: `includes/portal/bill-pay.php`, `includes/integrations/stripe.php`, `includes/integrations/jetformbuilder.php`
 * - Ledger + plans: `src/shared/ledger.php`
 * - Line items UI: `includes/domain/invoicing.php`, admin session panels
 * - Booking capture: `includes/portal/booking-form.php`, print/extras flows
 *
 * Policy (defaults; override via filters):
 * - Reschedule (date/time changes only): fee amount unchanged; label updates to reflect the new date.
 * - Cancelled: appointment fee line is removed (not a credit memo - line disappears; balance drops).
 * - Completed / delivered: fee line remains (booking fee treated as earned).
 *
 * Idempotency: stable line id `appointment_session`; each save replaces that row only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appointment-fee-target.php';

/**
 * Read raw invoice line items array from post meta (unfiltered).
 *
 * @param int $post_id Post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_get_raw_invoice_line_items_array( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return array();
	}
	$key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
	$raw = get_post_meta( $post_id, $key, true );
	if ( is_string( $raw ) ) {
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}
	return is_array( $raw ) ? $raw : array();
}

/**
 * Persist line items; other rows are preserved; rows with matching `id` are replaced.
 *
 * @param int   $post_id Post ID.
 * @param array $rows    List of line arrays.
 * @return void
 */
function mankai_portal_save_invoice_line_items_array( $post_id, $rows ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return;
	}
	$key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
	update_post_meta( $post_id, $key, array_values( $rows ) );

	mankai_portal_snapshot_tax_rate_on_save( $post_id );

	if ( null !== mankai_portal_get_billable_total_snapshot( $post_id ) ) {
		mankai_portal_invalidate_ledger_cache( $post_id );
		mankai_portal_lock_entity_billable_total( $post_id, true );
	}

	mankai_portal_maybe_log_invoice_tax_inconsistency_after_save( $post_id );
	/**
	 * After invoice line items meta is saved.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $rows    Stored rows.
	 */
	do_action( 'mankai_portal_invoice_line_items_saved', $post_id, array_values( $rows ) );
}

/**
 * Remove one line by id and optionally append a replacement row.
 *
 * @param array      $rows    Raw rows.
 * @param string     $line_id Stable id.
 * @param array|null $replace New row or null to only remove.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_invoice_line_items_merge_by_line_id( $rows, $line_id, $replace = null ) {
	$line_id = sanitize_key( (string) $line_id );
	$out     = array();
	foreach ( (array) $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		if ( isset( $r['id'] ) && sanitize_key( (string) $r['id'] ) === $line_id ) {
			continue;
		}
		$out[] = $r;
	}
	if ( null !== $replace && is_array( $replace ) ) {
		$out[] = $replace;
	}
	return $out;
}

/**
 * Base fee from meta + filters.
 *
 * @param int    $post_id Session ID.
 * @param string $kind    'session'.
 * @return float
 */
function mankai_portal_get_appointment_fee_amount_for_entity( $post_id, $kind ) {
	$post_id = absint( $post_id );
	$key     = defined( 'MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY' ) ? MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY : 'mankai_appointment_fee_amount';
	$fee     = mankai_portal_to_float( get_post_meta( $post_id, $key, true ) );
	if ( $fee < 0 ) {
		$fee = 0.0;
	}

	/**
	 * Filters the appointment fee amount for a session.
	 *
	 * @param float  $fee     Fee amount.
	 * @param int    $post_id Session post ID.
	 * @param string $kind    session.
	 */
	return (float) apply_filters( 'mankai_portal_appointment_fee_for_entity', $fee, $post_id, $kind );
}

/**
 * Statuses that remove the appointment fee line (cancelled booking).
 *
 * @param string $kind session.
 * @return string[]
 */
function mankai_portal_get_appointment_fee_removal_statuses( $kind ) {
	$defaults = array( 'cancelled', 'canceled' );

	/**
	 * Filters the booking statuses that remove the appointment fee line.
	 *
	 * @param array  $statuses Lowercase status slugs.
	 * @param string $kind     session.
	 */
	return apply_filters( 'mankai_portal_appointment_fee_remove_statuses', $defaults, $kind );
}

/**
 * CRM Settings policy: where appointment fee rows sync onto entity invoices.
 *
 * @return string both|session_only|none
 */
function mankai_portal_get_appointment_fee_line_sync_policy() {
	$defaults = function_exists( 'mankai_portal_get_portal_foundation_defaults' ) ? mankai_portal_get_portal_foundation_defaults() : array();
	$def_mode = isset( $defaults['invoicing']['appointment_fee_line_mode'] ) ? sanitize_key( (string) $defaults['invoicing']['appointment_fee_line_mode'] ) : 'both';
	$pf       = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$inv      = isset( $pf['invoicing'] ) && is_array( $pf['invoicing'] ) ? $pf['invoicing'] : array();
	$mode     = sanitize_key( (string) ( $inv['appointment_fee_line_mode'] ?? $def_mode ) );
	return function_exists( 'mankai_portal_appointment_fee_line_mode_normalize' )
		? mankai_portal_appointment_fee_line_mode_normalize( $mode )
		: ( in_array( $mode, array( 'both', 'session_only', 'none' ), true ) ? $mode : 'both' );
}

/**
 * Remove the appointment fee line from an entity invoice if present.
 *
 * @param int    $post_id Session ID.
 * @param string $kind    session.
 * @return string removed|noop
 */
function mankai_portal_appointment_fee_remove_line_item( $post_id, $kind ) {
	$post_id = absint( $post_id );
	$kind    = sanitize_key( (string) $kind );
	if ( ! $post_id || 'session' !== $kind ) {
		return 'noop';
	}

	$line_id = defined( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION' ) ? MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION : 'appointment_session';

	$rows   = mankai_portal_get_raw_invoice_line_items_array( $post_id );
	$merged = mankai_portal_invoice_line_items_merge_by_line_id( $rows, $line_id, null );

	if ( md5( wp_json_encode( $rows ) ) === md5( wp_json_encode( $merged ) ) ) {
		return 'noop';
	}

	mankai_portal_save_invoice_line_items_array( $post_id, $merged );
	return 'removed';
}

/**
 * Whether the entity has a scheduled slot (fee line only applies when true, unless removed for cancel).
 *
 * @param int    $post_id Session ID.
 * @param string $kind    session.
 * @return bool
 */
function mankai_portal_entity_has_appointment_schedule_meta( $post_id, $kind ) {
	$post_id = absint( $post_id );
	if ( 'session' !== $kind ) {
		return false;
	}
	$d = trim( (string) get_post_meta( $post_id, 'mankai_session_date', true ) );
	if ( '' !== $d ) {
		return true;
	}
	return '' !== trim( (string) get_post_meta( $post_id, '_mankai_bf_appt_date', true ) );
}

/**
 * Sync appointment fee line item for a session.
 *
 * @param int    $post_id Session ID.
 * @param string $kind    'session'.
 * @param array  $args {
 *     Optional. @type float|null $override_fee             Use this amount instead of meta.
 *     @type int|null           $appointment_source_id    External CPT post ID (for hooks / label).
 *     @type bool               $force_remove             Remove line regardless of fee.
 *     @type bool               $ignore_schedule_check    True when schedule lives on external appointment only.
 *     @type string             $override_label           Replace default line label (e.g. appointment subject).
 * }
 * @return string 'updated'|'removed'|'noop'
 */
function mankai_portal_sync_entity_appointment_invoice_line( $post_id, $kind, $args = array() ) {
	$post_id = absint( $post_id );
	$kind    = sanitize_key( (string) $kind );
	if ( ! $post_id || 'session' !== $kind ) {
		return 'noop';
	}

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $post_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		return 'noop';
	}

	$policy = mankai_portal_get_appointment_fee_line_sync_policy();
	if ( 'none' === $policy ) {
		return mankai_portal_appointment_fee_remove_line_item( $post_id, $kind );
	}

	$line_id = defined( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION' ) ? MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION : 'appointment_session';

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;

	$override_fee          = isset( $args['override_fee'] ) && is_numeric( $args['override_fee'] ) ? (float) $args['override_fee'] : null;
	$force_remove          = ! empty( $args['force_remove'] );
	$ignore_schedule_check = ! empty( $args['ignore_schedule_check'] );
	$source_appt_id        = isset( $args['appointment_source_id'] ) ? absint( $args['appointment_source_id'] ) : 0;
	$override_label        = isset( $args['override_label'] ) ? sanitize_text_field( (string) $args['override_label'] ) : '';

	$fee = null !== $override_fee ? max( 0.0, (float) $override_fee ) : mankai_portal_get_appointment_fee_amount_for_entity( $post_id, $kind );

	$status = strtolower( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );

	$remove_statuses = array_map( 'strtolower', (array) mankai_portal_get_appointment_fee_removal_statuses( $kind ) );
	$cancelled       = in_array( $status, $remove_statuses, true );

	$has_schedule = $ignore_schedule_check ? true : mankai_portal_entity_has_appointment_schedule_meta( $post_id, $kind );

	$should_remove = $force_remove || $cancelled || $fee <= $tol || ! $has_schedule;

	/**
	 * Final gate before add/remove.
	 *
	 * @param bool   $should_remove Whether to remove the appointment line.
	 * @param int    $post_id       Session ID.
	 * @param string $kind          session.
	 * @param array  $args          Context args.
	 */
	$should_remove = (bool) apply_filters(
		'mankai_portal_appointment_fee_should_remove_line',
		$should_remove,
		$post_id,
		$kind,
		array_merge(
			$args,
			array(
				'fee'          => $fee,
				'status'       => $status,
				'has_schedule' => $has_schedule,
				'cancelled'    => $cancelled,
			)
		)
	);

	$rows = mankai_portal_get_raw_invoice_line_items_array( $post_id );

	$currency = mankai_portal_get_currency( $post_id );

	$label = '';
	$sd    = (string) get_post_meta( $post_id, 'mankai_session_date', true );
	if ( $sd ) {
		$ts    = strtotime( $sd );
		$label = $ts
			? sprintf(
				/* translators: %s: formatted session date */
				__( 'Appointment fee (%s)', 'mankai-crm' ),
				wp_date( get_option( 'date_format', 'M j, Y' ), $ts )
			)
			: __( 'Appointment fee', 'mankai-crm' );
	} else {
		$label = __( 'Appointment fee', 'mankai-crm' );
	}

	if ( '' !== $override_label ) {
		$label = $override_label;
	}

	/**
	 * Filters the display label of an appointment fee line.
	 *
	 * @param string $label            Display label.
	 * @param int    $post_id          Session ID.
	 * @param string $kind             session.
	 * @param int    $source_appt_id   External appointment post ID if any.
	 */
	$label = (string) apply_filters( 'mankai_portal_appointment_fee_line_label', $label, $post_id, $kind, $source_appt_id );

	$new_row = null;
	if ( ! $should_remove ) {
		$new_row = array(
			'id'      => $line_id,
			'label'   => $label,
			'amount'  => mankai_portal_round_money( $fee ),
			'source'  => 'appointment',
			'taxable' => 1,
		);
	}

	$merged = mankai_portal_invoice_line_items_merge_by_line_id( $rows, $line_id, $new_row );

	$before_hash = md5( wp_json_encode( $rows ) );
	$after_hash  = md5( wp_json_encode( $merged ) );
	if ( $before_hash === $after_hash ) {
		return 'noop';
	}

	mankai_portal_save_invoice_line_items_array( $post_id, $merged );

	$action = $should_remove ? 'removed' : 'updated';
	update_post_meta(
		$post_id,
		'mankai_appointment_invoice_last_sync',
		wp_json_encode(
			array(
				'time'   => time(),
				'action' => $action,
				'kind'   => $kind,
				'amount' => $new_row ? (float) ( $new_row['amount'] ?? 0 ) : 0.0,
			)
		)
	);

	/**
	 * After invoice line sync from appointment rules.
	 *
	 * @param int    $post_id Session ID.
	 * @param string $kind    session.
	 * @param string $action  updated|removed|noop.
	 * @param array  $context Extra context.
	 */
	do_action(
		'mankai_portal_after_appointment_invoice_sync',
		$post_id,
		$kind,
		$action,
		array(
			'line_id'               => $line_id,
			'fee'                   => $fee,
			'should_remove'         => $should_remove,
			'appointment_source_id' => $source_appt_id,
		)
	);

	return $should_remove ? 'removed' : 'updated';
}

/**
 * External appointment CPT saved: push fee to linked session.
 *
 * @param int $appointment_post_id Appointment post ID.
 * @return void
 */
function mankai_portal_sync_entity_appointment_invoice_line_from_external( $appointment_post_id ) {
	$appointment_post_id = absint( $appointment_post_id );
	if ( ! $appointment_post_id ) {
		return;
	}

	$link_key = defined( 'MANKAI_PORTAL_APPOINTMENTS_LINKED_SESSION_META_KEY' ) ? (string) MANKAI_PORTAL_APPOINTMENTS_LINKED_SESSION_META_KEY : '';
	if ( '' === $link_key ) {
		return;
	}

	$session_id = absint( get_post_meta( $appointment_post_id, $link_key, true ) );
	if ( ! $session_id ) {
		return;
	}

	$fee_key = defined( 'MANKAI_PORTAL_APPOINTMENTS_FEE_META_KEY' ) ? (string) MANKAI_PORTAL_APPOINTMENTS_FEE_META_KEY : '';

	$status_key = defined( 'MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY' ) ? (string) MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY : '';
	$st         = $status_key ? strtolower( (string) get_post_meta( $appointment_post_id, $status_key, true ) ) : '';
	$ext_cancel = in_array( $st, array( 'cancelled', 'canceled', 'refunded' ), true );

	$args = array(
		'appointment_source_id' => $appointment_post_id,
		'force_remove'          => $ext_cancel,
		'ignore_schedule_check' => true,
	);
	if ( '' !== $fee_key ) {
		$args['override_fee'] = mankai_portal_to_float( get_post_meta( $appointment_post_id, $fee_key, true ) );
	}

	mankai_portal_sync_entity_appointment_invoice_line( $session_id, 'session', $args );
}

/**
 * Write the existing appointment fee onto a session (meta + appointment_session line).
 *
 * Photographer retainer/session billing is unchanged: this only sets
 * `mankai_appointment_fee_amount` and syncs the existing appointment line.
 *
 * @param int    $session_id Session post ID.
 * @param float  $amount     Positive fee amount.
 * @param string $line_label Optional line label.
 * @param array  $extra      Unused extra from the lead invoice caller (currency/due_days stay on leftover standalone).
 * @return int|\WP_Error Session ID on success.
 */
function mankai_portal_apply_appointment_fee_to_session( $session_id, $amount, $line_label = '', $extra = array() ) {
	unset( $extra );
	$session_id = absint( $session_id );
	$amount     = is_numeric( $amount ) ? (float) $amount : 0.0;
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( $session_id < 1 || $amount <= $tol ) {
		return new WP_Error( 'bad_args', __( 'Invalid session or amount for appointment fee.', 'mankai-crm' ) );
	}

	$expected_pt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( function_exists( 'get_post_type' ) && get_post_type( $session_id ) !== $expected_pt ) {
		return new WP_Error( 'not_session', __( 'Appointment fees apply to session records.', 'mankai-crm' ) );
	}

	$fee_key = function_exists( 'mankai_portal_appointment_fee_meta_key' )
		? mankai_portal_appointment_fee_meta_key()
		: ( defined( 'MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY' ) ? MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY : 'mankai_appointment_fee_amount' );
	update_post_meta( $session_id, $fee_key, $amount );

	$sync_args = array(
		'override_fee' => $amount,
	);
	$label     = sanitize_text_field( (string) $line_label );
	if ( '' !== $label ) {
		$sync_args['override_label'] = $label;
	}
	mankai_portal_sync_entity_appointment_invoice_line( $session_id, 'session', $sync_args );

	/**
	 * After an appointment fee is written onto a session record.
	 *
	 * @param int   $session_id Session post ID.
	 * @param float $amount     Fee amount.
	 */
	do_action( 'mankai_portal_appointment_fee_applied_to_session', $session_id, $amount );

	return $session_id;
}

/**
 * Save handler (save_post): sessions and the optional external appointment CPT.
 *
 * @param int          $post_id Post ID.
 * @param WP_Post|null $post    Post object.
 * @param bool         $update  Whether this is an existing post.
 * @return void
 */
function mankai_portal_maybe_sync_appointment_invoice_on_save( $post_id, $post, $update ) {
	unset( $update );
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! $post instanceof WP_Post ) {
		return;
	}

	$pt = $post->post_type;

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		mankai_portal_sync_entity_appointment_invoice_line( $post_id, 'session' );
		return;
	}

	$ext = defined( 'MANKAI_PORTAL_APPOINTMENTS_POST_TYPE' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_POST_TYPE ) : '';
	if ( $ext && $pt === $ext ) {
		mankai_portal_sync_entity_appointment_invoice_line_from_external( $post_id );
	}
}

/**
 * Attach an appointment fee for a lead appointment.
 *
 * Prefers the migrated session (Prompt 14 `migrated_from_lead_id`) and writes
 * the existing fee meta + `appointment_session` line. Leftover: standalone
 * `mankai_crm_invoice` account when no session exists (calendar still creates leads).
 *
 * @param int    $lead_id    Lead post ID.
 * @param float  $amount     Positive fee amount.
 * @param string $line_label Primary line label (e.g. appointment subject).
 * @param array  $extra {
 *     Optional currency and due-date fields.
 *     @type string $currency Optional ISO 4217 code (default USD).
 *     @type int    $due_days Days after creation for `next_due_date_override` (default 7).
 * }
 * @return int|\WP_Error Session ID when applied to a session, leftover invoice post ID, or error.
 */
function mankai_portal_create_appointment_invoice_account_for_lead( $lead_id, $amount, $line_label, $extra = array() ) {
	$lead_id = absint( $lead_id );
	$amount  = is_numeric( $amount ) ? (float) $amount : 0.0;
	$tol     = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( $lead_id < 1 || $amount <= $tol ) {
		return new WP_Error( 'bad_args', __( 'Invalid lead or amount for appointment invoice.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_fb_get_lead' ) ) {
		return new WP_Error( 'no_leads', __( 'Lead system is not available.', 'mankai-crm' ) );
	}
	$lead = mankai_fb_get_lead( $lead_id );
	if ( ! $lead ) {
		return new WP_Error( 'no_lead', __( 'Lead not found.', 'mankai-crm' ) );
	}
	$client_uid = absint( $lead['client_user_id'] ?? 0 );
	if ( $client_uid < 1 ) {
		return new WP_Error( 'no_client', __( 'A client account must be linked to the lead before creating an invoice.', 'mankai-crm' ) );
	}

	$label = trim( (string) $line_label );
	if ( '' === $label ) {
		$label = sanitize_text_field( (string) ( $lead['post_title'] ?? __( 'Appointment', 'mankai-crm' ) ) );
	} else {
		$label = sanitize_text_field( $label );
	}

	$session_id = function_exists( 'mankai_portal_session_id_for_migrated_lead' )
		? mankai_portal_session_id_for_migrated_lead( $lead_id )
		: 0;
	if ( $session_id > 0 ) {
		return mankai_portal_apply_appointment_fee_to_session( $session_id, $amount, $label, $extra );
	}

	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return new WP_Error( 'no_invoice_cpt', __( 'Invoice accounts are not available.', 'mankai-crm' ) );
	}

	$post_title = sprintf(
		/* translators: %s: appointment line label */
		__( 'Appointment - %s', 'mankai-crm' ),
		$label
	);

	$invoice_id = wp_insert_post(
		array(
			'post_type'    => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'  => 'publish',
			'post_title'   => $post_title,
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $invoice_id ) || ! $invoice_id ) {
		return is_wp_error( $invoice_id )
			? $invoice_id
			: new WP_Error( 'insert_failed', __( 'Could not create invoice.', 'mankai-crm' ) );
	}

	update_post_meta( $invoice_id, 'mankai_client_user_id', $client_uid );

	$currency = isset( $extra['currency'] ) ? (string) $extra['currency'] : mankai_portal_get_default_currency();
	$currency = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $currency ), 0, 3 ) );
	if ( strlen( $currency ) !== 3 ) {
		$currency = mankai_portal_get_default_currency();
	}
	update_post_meta( $invoice_id, 'mankai_currency', $currency );
	update_post_meta( $invoice_id, 'mankai_payment_mode', 'pay_in_full' );
	update_post_meta( $invoice_id, 'mankai_deposit_percent', 25 );
	update_post_meta( $invoice_id, 'mankai_plan_months', 0 );
	update_post_meta( $invoice_id, 'mankai_finance_charge_percent', '0' );
	update_post_meta( $invoice_id, 'mankai_billing_start_date', '' );
	update_post_meta( $invoice_id, 'mankai_billing_due_day', 0 );

	$due_days = isset( $extra['due_days'] ) ? absint( $extra['due_days'] ) : 7;
	if ( $due_days < 1 ) {
		$due_days = 7;
	}
	$due_ymd = '';
	if ( class_exists( 'DateTimeImmutable' ) && function_exists( 'wp_timezone' ) ) {
		try {
			$due_ymd = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+' . $due_days . ' days' )->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			$due_ymd = '';
		}
	}
	if ( '' === $due_ymd ) {
		$due_ymd = mankai_portal_local_ymd_plus_days( $due_days );
	}
	update_post_meta( $invoice_id, 'mankai_next_due_date_override', $due_ymd );

	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL' ) ) {
		update_post_meta( $invoice_id, 'mankai_invoice_account_category', MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL );
	}
	update_post_meta( $invoice_id, 'mankai_invoice_status', 'open' );

	/*
	 * Initial tax toggle for leftover standalone appointment invoices:
	 * Prefer folded session type taxes_enabled (Prompt 13 pointer), then leftover
	 * appointment type row. Invoice meta is authoritative after save.
	 */
	$atype_tax = false;
	if ( defined( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY' ) ) {
		$tid = sanitize_key( (string) get_post_meta( $lead_id, MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY, true ) );
		if ( $tid ) {
			$atype_tax = mankai_portal_appointment_type_taxes_enabled( $tid );
		}
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ) {
		update_post_meta( $invoice_id, MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY, $atype_tax ? 1 : 0 );
	} else {
		update_post_meta( $invoice_id, 'mankai_invoice_taxes_enabled', $atype_tax ? 1 : 0 );
	}

	$kind_key = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY : 'mankai_invoice_account_kind';
	$kind_val = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT : 'appointment';
	update_post_meta( $invoice_id, $kind_key, $kind_val );
	update_post_meta( $invoice_id, 'mankai_invoice_source_lead_id', $lead_id );

	$rows_raw = array(
		array(
			'id'      => 'appointment_fee',
			'label'   => $label,
			'amount'  => $amount,
			'source'  => 'appointment',
			'taxable' => 1,
		),
	);
	$norm     = mankai_portal_normalize_invoice_line_items_list( $rows_raw );
	update_post_meta( $invoice_id, 'mankai_invoice_line_items', $norm );

	$sum = 0.0;
	foreach ( (array) $norm as $r ) {
		$sum += isset( $r['amount'] ) ? (float) $r['amount'] : 0.0;
	}
	$sum = mankai_portal_round_money( $sum );
	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		update_post_meta( $invoice_id, 'mankai_total_amount', mankai_portal_sanitize_decimal( (string) $sum ) );
	} else {
		update_post_meta( $invoice_id, 'mankai_total_amount', (string) $sum );
	}

	mankai_portal_invalidate_ledger_cache( $invoice_id );

	/**
	 * After creating a standalone appointment invoice account for a lead.
	 *
	 * @param int $invoice_id Invoice account post ID.
	 * @param int $lead_id    Lead post ID.
	 * @param array $extra    Args passed to create.
	 */
	do_action( 'mankai_portal_appointment_invoice_account_created', $invoice_id, $lead_id, $extra );

	return (int) $invoice_id;
}

add_action( 'save_post', 'mankai_portal_maybe_sync_appointment_invoice_on_save', 25, 3 );
