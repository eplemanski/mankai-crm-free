<?php
/**
 * Portal foundation settings: the `invoicing` group (Settings > Billing & Tax,
 * plus the legal details edited on Settings > General).
 *
 * Split out of mankai_portal_sanitize_portal_foundation_settings() in
 * core/settings.php, which calls it on every settings read and save.
 * Defaults: mankai_portal_get_default_invoicing_settings() in core/defaults.php.
 * Loaded right after core/settings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize the `invoicing` settings group.
 *
 * @param mixed               $raw      Stored or posted `invoicing` array.
 * @param array<string,mixed> $defaults The group's defaults.
 * @return array{appointment_fee_line_mode:string,sales_tax_rate_percent:string,sales_tax_label:string,milestone_invoice_net_due_days:int,invoice_due_days:int,quote_valid_days:int,reminders:array<string,mixed>,business:array<string,string>}
 */
function mankai_portal_sanitize_foundation_invoicing( $raw, array $defaults ) {
	$inv_in  = is_array( $raw ) ? $raw : array();
	$inv_def = $defaults + array( 'appointment_fee_line_mode' => 'both' );
	$af_mode = sanitize_key( (string) ( $inv_in['appointment_fee_line_mode'] ?? $inv_def['appointment_fee_line_mode'] ) );
	if ( ! in_array( $af_mode, array( 'both', 'session_only', 'none' ), true ) ) {
		$af_mode = 'both';
	}
	$st_rate = isset( $inv_in['sales_tax_rate_percent'] ) ? mankai_portal_to_float( (string) $inv_in['sales_tax_rate_percent'] ) : mankai_portal_to_float( (string) ( $inv_def['sales_tax_rate_percent'] ?? '0' ) );
	if ( $st_rate < 0 ) {
		$st_rate = 0.0;
	}
	if ( $st_rate > 100 ) {
		$st_rate = 100.0;
	}
	$st_lbl = isset( $inv_in['sales_tax_label'] ) ? sanitize_text_field( (string) $inv_in['sales_tax_label'] ) : (string) ( $inv_def['sales_tax_label'] ?? __( 'Sales tax', 'mankai-crm' ) );
	if ( '' === trim( $st_lbl ) ) {
		$st_lbl = __( 'Sales tax', 'mankai-crm' );
	}
	$ms_net_days = isset( $inv_in['milestone_invoice_net_due_days'] ) ? absint( $inv_in['milestone_invoice_net_due_days'] ) : absint( $inv_def['milestone_invoice_net_due_days'] ?? 30 );
	$ms_net_days = max( 0, min( 3650, $ms_net_days ) );

	return array(
		'appointment_fee_line_mode'      => $af_mode,
		'sales_tax_rate_percent'         => function_exists( 'mankai_portal_sanitize_decimal' ) ? mankai_portal_sanitize_decimal( (string) $st_rate ) : (string) $st_rate,
		'sales_tax_label'                => $st_lbl,
		'milestone_invoice_net_due_days' => $ms_net_days,
		'invoice_due_days'               => mankai_portal_sanitize_invoice_due_days( $inv_in['invoice_due_days'] ?? null, $inv_def['invoice_due_days'] ?? 14 ),
		'quote_valid_days'               => mankai_portal_sanitize_invoice_due_days( $inv_in['quote_valid_days'] ?? null, $inv_def['quote_valid_days'] ?? 30 ),
		'reminders'                      => mankai_portal_sanitize_invoicing_reminders( $inv_in['reminders'] ?? null, (array) ( $inv_def['reminders'] ?? array() ) ),
		'business'                       => mankai_portal_sanitize_invoicing_business( $inv_in['business'] ?? null ),
	);
}

/**
 * The `invoicing.reminders` group: automatic payment reminders on or off, the
 * days before the due date the first one goes (0 = none; 30 at most) and the
 * days after it the late ones go (mankai_portal_sanitize_reminder_late_days()).
 *
 * @param mixed               $raw      Stored or posted `invoicing.reminders` array.
 * @param array<string,mixed> $defaults Its defaults.
 * @return array{enabled:int,days_before:int,late_days:array<int,int>}
 */
function mankai_portal_sanitize_invoicing_reminders( $raw, array $defaults ) {
	$in  = is_array( $raw ) ? $raw : array();
	$def = $defaults + array(
		'enabled'     => 1,
		'days_before' => 3,
		'late_days'   => array( 3, 7, 14 ),
	);

	return array(
		'enabled'     => empty( $in['enabled'] ?? $def['enabled'] ) ? 0 : 1,
		'days_before' => min( 30, max( 0, absint( $in['days_before'] ?? $def['days_before'] ) ) ),
		'late_days'   => mankai_portal_sanitize_reminder_late_days( array_key_exists( 'late_days', $in ) ? $in['late_days'] : $def['late_days'] ),
	);
}

/**
 * The days after the due date the late reminders go: whole days from 1 to 30
 * (nothing is reminded once it's more than 30 days late), each once, smallest
 * first, and at most three, the cap on automatic reminders per due date.
 *
 * @param mixed $raw "3, 7, 14" as typed, or the stored list.
 * @return array<int,int>
 */
function mankai_portal_sanitize_reminder_late_days( $raw ) {
	$parts = is_array( $raw ) ? $raw : preg_split( '/[^0-9]+/', (string) $raw );
	$days  = array();
	foreach ( (array) $parts as $part ) {
		$day = is_scalar( $part ) ? absint( $part ) : 0;
		if ( $day >= 1 && $day <= 30 ) {
			$days[ $day ] = $day;
		}
	}
	ksort( $days );

	return array_slice( array_values( $days ), 0, 3 );
}

/**
 * The numbers typed for the late days that mankai_portal_sanitize_reminder_late_days()
 * doesn't keep (past three, above 30, or 0), in the order typed, so Settings can
 * say what was left out instead of dropping it silently.
 *
 * @param mixed $raw "2, 3, 7, 14" as typed, or a list.
 * @return array<int,int>
 */
function mankai_portal_reminder_late_days_left_out( $raw ) {
	$parts = is_array( $raw ) ? $raw : preg_split( '/[^0-9]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
	$kept  = mankai_portal_sanitize_reminder_late_days( $raw );
	$left  = array();
	foreach ( (array) $parts as $part ) {
		$day = is_scalar( $part ) ? absint( $part ) : 0;
		if ( ! in_array( $day, $kept, true ) && ! in_array( $day, $left, true ) ) {
			$left[] = $day;
		}
	}
	return $left;
}

/**
 * The `invoicing.business` group: the legal business name and the tax ID
 * (its name, like EIN or VAT, and the number) that invoices, quotes and the
 * money reports print. Empty means "leave it off".
 *
 * @param mixed $raw Stored or posted `invoicing.business` array.
 * @return array{legal_name:string,tax_id_label:string,tax_id:string}
 */
function mankai_portal_sanitize_invoicing_business( $raw ) {
	$in = is_array( $raw ) ? $raw : array();

	return array(
		'legal_name'   => sanitize_text_field( (string) ( $in['legal_name'] ?? '' ) ),
		'tax_id_label' => sanitize_text_field( (string) ( $in['tax_id_label'] ?? '' ) ),
		'tax_id'       => sanitize_text_field( (string) ( $in['tax_id'] ?? '' ) ),
	);
}

/**
 * A number of whole days, 0-365: "Invoices are due N days after they're
 * issued" and "Quotes are valid for N days after they're sent".
 *
 * @param mixed $value    Stored or posted value.
 * @param mixed $fallback Used when the value is missing or not a number.
 * @return int
 */
function mankai_portal_sanitize_invoice_due_days( $value, $fallback = 14 ) {
	$days = is_numeric( $value ) ? (int) $value : ( is_numeric( $fallback ) ? (int) $fallback : 14 );

	return min( 365, max( 0, $days ) );
}
