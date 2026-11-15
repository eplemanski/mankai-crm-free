<?php
/**
 * Settings > Billing & Tax: Invoices & quotes, Payment plans, Tax & currency,
 * and the save step for every `cps[invoicing]` field they post.
 *
 * Invoices & quotes: `invoicing.invoice_due_days` (an invoice with no due date
 * of its own, shared/invoice-due-date.php), `invoicing.milestone_invoice_net_due_days`
 * and `invoicing.quote_valid_days` (quotes/validity.php). Payment plans: the
 * pay-in-full and deposit balance (`booking.pay_in_full_balance_due_days_before_session`),
 * payment reminders (`invoicing.reminders`) and the payment plan presets.
 * Tax & currency: `invoicing.sales_tax_*` and the store currency. Required by
 * shell/settings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remember, for the page the save returns to, which typed late days weren't kept.
 *
 * @param mixed $typed The posted `cps[invoicing][reminders][late_days]`.
 * @return void
 */
function mankai_admin_portal_settings_note_late_days( $typed ) {
	$left = function_exists( 'mankai_portal_reminder_late_days_left_out' ) ? mankai_portal_reminder_late_days_left_out( $typed ) : array();
	if ( $left ) {
		set_transient( 'mankai_portal_pay_reminders_late_note', $left, 10 * MINUTE_IN_SECONDS );
	} else {
		delete_transient( 'mankai_portal_pay_reminders_late_note' );
	}
}

/**
 * Merge the posted `cps[invoicing]` fields onto the stored group (Billing & Tax save).
 *
 * Each Billing & Tax page posts only its own fields, so every field is
 * isset()-guarded and saving one page never blanks another's. "Charge sales
 * tax" switched off saves a rate of 0. mankai_portal_sanitize_portal_foundation_settings()
 * runs over the whole option afterwards.
 *
 * @param array<string,mixed> $stored The stored `invoicing` group.
 * @param array<string,mixed> $posted The posted `cps[invoicing]` fields, already unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_merge_posted_invoicing( array $stored, array $posted ) {
	if ( isset( $posted['sales_tax_on'] ) && empty( $posted['sales_tax_on'] ) ) {
		$stored['sales_tax_rate_percent'] = '0';
	} elseif ( isset( $posted['sales_tax_rate_percent'] ) && function_exists( 'mankai_portal_to_float' ) ) {
		$stored['sales_tax_rate_percent'] = mankai_portal_sanitize_decimal( (string) $posted['sales_tax_rate_percent'] );
	}
	if ( isset( $posted['sales_tax_label'] ) ) {
		$stored['sales_tax_label'] = sanitize_text_field( (string) $posted['sales_tax_label'] );
	}
	if ( isset( $posted['milestone_invoice_net_due_days'] ) ) {
		$stored['milestone_invoice_net_due_days'] = max( 0, min( 3650, absint( $posted['milestone_invoice_net_due_days'] ) ) );
	}
	if ( isset( $posted['invoice_due_days'] ) ) {
		$stored['invoice_due_days'] = mankai_portal_sanitize_invoice_due_days( $posted['invoice_due_days'], $stored['invoice_due_days'] ?? 14 );
	}
	if ( isset( $posted['quote_valid_days'] ) ) {
		$stored['quote_valid_days'] = mankai_portal_sanitize_invoice_due_days( $posted['quote_valid_days'], $stored['quote_valid_days'] ?? 30 );
	}
	// Payment reminders (Payment plans page); the sanitizer checks every field.
	if ( isset( $posted['reminders'] ) && is_array( $posted['reminders'] ) ) {
		$stored['reminders'] = array_merge( is_array( $stored['reminders'] ?? null ) ? $stored['reminders'] : array(), $posted['reminders'] );
	}

	return $stored;
}
