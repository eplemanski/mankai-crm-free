<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Core constants and static config.

// ====== CONFIG ======
//

if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
	define( 'MANKAI_PORTAL_PAYMENT_CPT', 'mankai_crm_payment' );
}
if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
	define( 'MANKAI_PORTAL_SESSION_CPT', 'mankai_crm_session' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_CPT', 'mankai_crm_expense' );
}
/** Primitive cap for expense CPT; granted via user_has_cap when mankai_portal_user_can_manage_finance() is true. */
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CAP' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_CAP', 'mankai_portal_manage_expenses' );
}
/** Studio-wide staff portal cap for sessions, quotes and documents; the name is historical (narrower than edit_post). Not granted to subscribers. */
if ( ! defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT' ) ) {
	define( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT', 'mankai_portal_staff_access_project' );
}
/** Client portal “staff” path for general invoices (mankai_crm_invoice). */
if ( ! defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE' ) ) {
	define( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE', 'mankai_portal_staff_access_invoice' );
}
if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
	define( 'MANKAI_PORTAL_GALLERY_CPT', 'mankai_crm_gallery' );
}
/** The domain of a placeholder account's address (src/portal/booking-claim.php): reserved, so no mailbox is behind it. */
if ( ! defined( 'MANKAI_BF_CLAIM_DOMAIN' ) ) {
	define( 'MANKAI_BF_CLAIM_DOMAIN', 'claim.invalid' );
}

/**
 * Strategy B (Phase 6): first-class invoice CPT + payment `invoice_id`.
 * Stay false until [P-STOP] is confirmed and staging migration + SQL reconciliation pass.
 * See docs/PHASE-6-STRATEGY-B-GATE-AND-ROLLBACK.md
 */
if ( ! defined( 'MANKAI_PORTAL_STRATEGY_B_INVOICES_ENABLED' ) ) {
	define( 'MANKAI_PORTAL_STRATEGY_B_INVOICES_ENABLED', false );
}
if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_CPT', 'mankai_crm_invoice' );
}

/** Invoice account category meta (Strategy A standalone anchors). */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL', 'general' );
}
/**
 * Meta `mankai_invoice_account_category` for milestone-phase mankai_crm_invoice ({@see MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE}).
 * Distinct from {@see MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL} so DB exports and reports do not label them as generic general invoices.
 */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE', 'project_milestone' );
}
/** Option: post ID of the system default overhead invoice account (mankai_crm_invoice). */
if ( ! defined( 'MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID' ) ) {
	define( 'MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID', 'mankai_portal_overhead_invoice_account_id' );
}
/** Meta on invoice CPT: system role (e.g. overhead). */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY', 'mankai_invoice_account_system_role' );
}
/** Meta on mankai_crm_invoice: sub-type for bookkeeping (e.g. appointment vs general). */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY', 'mankai_invoice_account_kind' );
}
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT', 'appointment' );
}
/** Post meta `invoice_type` on mankai_crm_invoice: print-shop / catalog generated account. */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER', 'print_order' );
}
/** Post meta `invoice_type` on mankai_crm_invoice: session phase (milestone) billing; the value keeps its historical name. */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE', 'project_milestone' );
}
/** Lead meta: linked standalone appointment invoice account (mankai_crm_invoice post ID). */
if ( ! defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_INVOICE_ACCOUNT_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_LEAD_APPOINTMENT_INVOICE_ACCOUNT_META_KEY', 'mankai_appointment_invoice_account_id' );
}
if ( ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD', 'overhead' );
}
/** Post meta: Unix timestamp of last payment reminder (hub manual send or MiniBrain). */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_LAST_REMINDER_META' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_LAST_REMINDER_META', '_mankai_invoice_last_reminder_at' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_WATERMARK' ) ) {
	define( 'MANKAI_PORTAL_OPT_WATERMARK', 'mankai_portal_watermark_settings' );
}
/**
 * "Close enough" tolerance for comparing two money amounts, in major units.
 *
 * 0.01 is one cent - i.e. exactly one minor unit of a 2-decimal currency, which is
 * every currency the launch allowlist currently permits. It stays the default for
 * that reason, but read as a raw absolute it is wrong for any other currency: for a
 * zero-decimal one it is 1/100 of the smallest unit that currency can express.
 * Comparisons that know their currency should go through
 * {@see mankai_portal_amounts_match()}, which scales this constant by the currency's
 * decimal count (see src/shared/money-core.php).
 */
if ( ! defined( 'MANKAI_PORTAL_TOLERANCE' ) ) {
	define( 'MANKAI_PORTAL_TOLERANCE', 0.01 );
}


/**
 * Optional: Appointments integration.
 *
 * This plugin ships with a lightweight adapter you can configure via constants or filters.
 * Leave MANKAI_PORTAL_APPOINTMENTS_POST_TYPE empty to disable (default).
 */
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_POST_TYPE' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_POST_TYPE', '' ); // e.g. 'jet-appointments' (configure for your site)
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_USER_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_USER_META_KEY', '' ); // e.g. 'client_user_id'
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_START_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_START_META_KEY', '' ); // e.g. 'start_date' / 'appointment_date'
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY', '' ); // e.g. 'status'
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_SERVICE_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_SERVICE_META_KEY', '' ); // e.g. 'service' (optional)
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_URL_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_URL_META_KEY', '' ); // e.g. 'appointment_url' (optional)
}
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_LIMIT' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_LIMIT', 5 );
}


/**
 * If you want a fixed monthly amount (stored once in meta `original_monthly_amount`) instead of
 * re-amortized monthly minimums, set this true.
 */
if ( ! defined( 'MANKAI_PORTAL_USE_FIXED_MONTHLY_AMOUNT' ) ) {
	define( 'MANKAI_PORTAL_USE_FIXED_MONTHLY_AMOUNT', false );
}



// Settings option keys
if ( ! defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
	define( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS', 'mankai_portal_email_events_config' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID' ) ) {
	define( 'MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID', 'mankai_portal_paypal_client_id' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PAYPAL_SECRET' ) ) {
	define( 'MANKAI_PORTAL_OPT_PAYPAL_SECRET', 'mankai_portal_paypal_secret' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PAYPAL_MODE' ) ) {
	define( 'MANKAI_PORTAL_OPT_PAYPAL_MODE', 'mankai_portal_paypal_mode' );
}
/** PayPal Developer Dashboard Webhook ID (WH-…) for REST signature verification. */
if ( ! defined( 'MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID' ) ) {
	define( 'MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID', 'mankai_portal_paypal_webhook_id' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_STRIPE_PK' ) ) {
	define( 'MANKAI_PORTAL_OPT_STRIPE_PK', 'mankai_portal_stripe_publishable_key' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_STRIPE_SK' ) ) {
	define( 'MANKAI_PORTAL_OPT_STRIPE_SK', 'mankai_portal_stripe_secret_key' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_STRIPE_MODE' ) ) {
	define( 'MANKAI_PORTAL_OPT_STRIPE_MODE', 'mankai_portal_stripe_mode' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET' ) ) {
	define( 'MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET', 'mankai_portal_stripe_webhook_secret' );
}
/**
 * How long Stripe Checkout payloads (booking form, gift cards, carts) are kept.
 * Stripe retries webhooks for up to 3 days; 1 hour was dropping paid bookings.
 */
if ( ! defined( 'MANKAI_PORTAL_STRIPE_CHECKOUT_TTL' ) ) {
	define( 'MANKAI_PORTAL_STRIPE_CHECKOUT_TTL', defined( 'DAY_IN_SECONDS' ) ? ( 3 * DAY_IN_SECONDS ) : 259200 );
}

/** Stripe refund audit log on payment posts (array of rows; see stripe-refunds.php). */
if ( ! defined( 'MANKAI_PORTAL_STRIPE_REFUNDS_LOG_META' ) ) {
	define( 'MANKAI_PORTAL_STRIPE_REFUNDS_LOG_META', 'mankai_stripe_refunds' );
}
/** Cumulative refunded amount (currency units) subtracted from ledger paid_to_date. */
if ( ! defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ) {
	define( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META', 'mankai_stripe_refund_total' );
}

/** PayPal capture environment when payment was recorded (sandbox|live); used for refund mode checks. */
if ( ! defined( 'MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META' ) ) {
	define( 'MANKAI_PORTAL_PAYPAL_CAPTURE_MODE_META', 'mankai_paypal_api_mode' );
}
/** PayPal refund audit log on payment posts (array; see paypal-refunds.php). */
if ( ! defined( 'MANKAI_PORTAL_PAYPAL_REFUNDS_LOG_META' ) ) {
	define( 'MANKAI_PORTAL_PAYPAL_REFUNDS_LOG_META', 'mankai_paypal_refunds' );
}
/** Cumulative PayPal-refunded amount (currency units) subtracted in ledger SQL. */
if ( ! defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ) {
	define( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META', 'mankai_paypal_refund_total' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ) {
	define( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY', 'mankai_portal_payment_gateway' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ) {
	define( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION', 'mankai_portal_portal_foundation_settings' );
}

/**
 * USD launch lock. OFF by default since 2026-09-15: currency switching is unlocked and
 * {@see mankai_portal_get_supported_currencies()} returns the full list. The switch is kept
 * so a host can still pin a site to USD (wp-config: define( 'MANKAI_PORTAL_LAUNCH_USD_ONLY', true );
 * or add_filter( 'mankai_portal_launch_usd_only', '__return_true' )). Foundation `currency` and
 * per-entity `currency` meta are never bulk-rewritten by this toggle.
 */
if ( ! defined( 'MANKAI_PORTAL_LAUNCH_USD_ONLY' ) ) {
	define( 'MANKAI_PORTAL_LAUNCH_USD_ONLY', false );
}

/**
 * Curated currency launch allowlist: when true (default), only 2-decimal currencies are offered.
 *
 * WHY: the money engine is only correct for currencies with a 2-decimal minor unit. The
 * Stripe and PayPal amount conversions (and several other call sites) assume "x 100" /
 * "/ 100", and rounding, invoice totals and gateway refunds carry the same assumption.
 * A zero-decimal code (JPY, HUF, TWD, KRW, CLP, VND, IDR) is therefore charged 100x wrong,
 * and any three-decimal code (KWD, BHD, OMR, TND - none of which the currency table can
 * even express today) 10x wrong. Closing those gaps is tracked as its own follow-up phase
 * of the multi-currency work; until it lands, those codes must not be selectable, so no
 * site can create data the money engine will mis-charge.
 *
 * Applied at the single choke point {@see mankai_portal_get_storable_currencies()}, so every
 * currency select, the setup wizard and the meta sanitizer narrow together.
 *
 * How to disable (reversibility - restores the full currency table; existing option/post
 * meta stay as stored):
 *
 * 1) wp-config.php - must run before this file loads:
 *    define( 'MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY', false );
 *
 * 2) Runtime (e.g. must-use plugin), if you cannot edit the constant load order:
 *    add_filter( 'mankai_portal_launch_2_decimal_currencies_only', '__return_false' );
 *
 * Guardrail: keep this constant and default until the minor-unit phase is done and covered
 * by tests - flip false in dev/staging only, to confirm the full list repopulates every
 * currency select, then restore true for launch builds. This is a separate axis from
 * {@see MANKAI_PORTAL_LAUNCH_USD_ONLY}: this one is a correctness gate on what may be stored,
 * that one a commercial gate on what may be offered.
 */
if ( ! defined( 'MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY' ) ) {
	define( 'MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY', true );
}

if ( ! defined( 'MANKAI_PORTAL_OPT_MANAGED_PAGES' ) ) {
	define( 'MANKAI_PORTAL_OPT_MANAGED_PAGES', 'mankai_portal_managed_pages' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH' ) ) {
	define( 'MANKAI_PORTAL_OPT_MANAGED_SYNC_HASH', 'mankai_portal_managed_sync_hash' );
}
if ( ! defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ) {
	define( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES', 'mankai_manage_document_templates' );
}

if ( ! defined( 'MANKAI_PORTAL_OPT_DOC_TEMPLATES' ) ) {
	define( 'MANKAI_PORTAL_OPT_DOC_TEMPLATES', 'mankai_portal_document_templates' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED' ) ) {
	define( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED', 'mankai_portal_rewrite_flush_needed' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_WIZARD_DONE' ) ) {
	define( 'MANKAI_PORTAL_OPT_WIZARD_DONE', 'mankai_portal_wizard_completed' );
}

// Account routing (new structure).
if ( ! defined( 'MANKAI_PORTAL_PATH_DASHBOARD' ) ) {
	define( 'MANKAI_PORTAL_PATH_DASHBOARD', 'account' );
}
if ( ! defined( 'MANKAI_PORTAL_PATH_PROJECTS' ) ) {
	define( 'MANKAI_PORTAL_PATH_PROJECTS', 'account/projects' );
}
if ( ! defined( 'MANKAI_PORTAL_PATH_SUPPORT' ) ) {
	define( 'MANKAI_PORTAL_PATH_SUPPORT', 'account/support' );
}
if ( ! defined( 'MANKAI_PORTAL_PATH_BILL_PAY' ) ) {
	define( 'MANKAI_PORTAL_PATH_BILL_PAY', 'account/bill-pay' );
}

// Legacy slugs (fallback support).
if ( ! defined( 'MANKAI_PORTAL_SLUG_DASHBOARD' ) ) {
	define( 'MANKAI_PORTAL_SLUG_DASHBOARD', 'dashboard' );
}
if ( ! defined( 'MANKAI_PORTAL_SLUG_PROJECTS' ) ) {
	define( 'MANKAI_PORTAL_SLUG_PROJECTS', 'projects' );
}
if ( ! defined( 'MANKAI_PORTAL_SLUG_VIEW_PROJECT' ) ) {
	define( 'MANKAI_PORTAL_SLUG_VIEW_PROJECT', 'view-project' );
}
if ( ! defined( 'MANKAI_PORTAL_SLUG_SUPPORT' ) ) {
	define( 'MANKAI_PORTAL_SLUG_SUPPORT', 'support' );
}
if ( ! defined( 'MANKAI_PORTAL_SLUG_BILL_PAY' ) ) {
	define( 'MANKAI_PORTAL_SLUG_BILL_PAY', 'bill-pay' );
}

/**
 * Repeater-style invoice line items on sessions and invoices (appointment fees, add-ons, etc.).
 * Stored as an array of rows: id, label, amount, optional source. See includes/domain/invoicing.php.
 */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY', 'mankai_invoice_line_items' );
}

/**
 * Standalone general invoice (MANKAI_PORTAL_INVOICE_CPT): per-account sales tax toggle.
 *
 * Prompt 9: Stored as 0|1 (bool). Missing meta = off (backward compat). Rate/label are global
 * (CRM Settings). Optional portal foundation settings field (e.g. invoicing.default_new_general_invoice_taxes_enabled)
 * for default-new-manual-invoice behavior - only if product adds it; see
 * tests/prompt9-general-invoices-implementation-note.txt
 */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY', 'mankai_invoice_taxes_enabled' );
}

/**
 * Tax rate locking: snapshot of the tax rate at the time invoice lines were last saved.
 * Prevents retroactive changes to invoices when the global rate is updated.
 */
if ( ! defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY', 'mankai_tax_rate_locked_percent' );
}
if ( ! defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY', 'mankai_tax_rate_locked_at' );
}
if ( ! defined( 'MANKAI_PORTAL_TAX_RECALC_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_TAX_RECALC_META_KEY', 'mankai_tax_allow_recalculation' );
}

/** Stable invoice line id for session appointment fee rows (Phase 3). */
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION', 'appointment_session' );
}
/** Optional retainer row in invoice line meta (sessions). */
if ( ! defined( 'MANKAI_PORTAL_RETAINER_INVOICE_LINE_ID_SESSION' ) ) {
	define( 'MANKAI_PORTAL_RETAINER_INVOICE_LINE_ID_SESSION', 'session_retainer' );
}
/**
 * Portal invoice line group slug for form-driven fee rows (Strategy A - display grouping only).
 * Stored line `source` keys map to this group via `mankai_portal_invoice_line_items_assign_form_booking_group`.
 */
if ( ! defined( 'MANKAI_PORTAL_INVOICE_GROUP_FORM_BOOKING' ) ) {
	define( 'MANKAI_PORTAL_INVOICE_GROUP_FORM_BOOKING', 'form_booking' );
}
/** Optional per-session booking fee (number). */
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY', 'mankai_appointment_fee_amount' );
}
/**
 * External appointment CPT: meta key on the appointment post pointing to a mankai_crm_session post ID.
 * Leave empty if unused.
 */
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_LINKED_SESSION_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_LINKED_SESSION_META_KEY', '' );
}
/**
 * External appointment CPT: meta key for fee amount on the appointment post (optional).
 */
if ( ! defined( 'MANKAI_PORTAL_APPOINTMENTS_FEE_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENTS_FEE_META_KEY', '' );
}

//
// ====== META KEYS ======
//
// A6-46 - what these four arrays are, and what they are NOT.
//
// They are the *input to register_post_meta()*. core/meta.php:63 walks them and
// registers each key on its CPT with a type, a sanitize_callback and an
// auth_callback, which is what makes the key safe to expose over REST and safe
// when written through the register_post_meta() path.
//
// They are NOT an allowlist of legitimate meta keys, and an unlisted key does
// NOT silently fail to save: update_post_meta()/add_post_meta() write straight
// to the meta table and never consult a registration. Measured in 2026-09,
// before the client-project list went, 109 distinct keys were listed here while
// src/ wrote 254 distinct post-meta keys directly - 180 of them unlisted,
// including the financial rollup cache _mankai_fin_total / _mankai_fin_paid /
// _mankai_fin_due / _mankai_fin_synced. Those unlisted
// keys are not broken; they simply get no registered sanitizer and no REST
// exposure.
//
// So: add a key here when it must be REST-readable or must go through
// mankai_portal_sanitize_meta(). Do not treat the absence of a key here as
// evidence that nothing writes it, and do not audit meta usage from this list.
//

// Standalone invoices CPT (general and future categories; ledger uses payment project_id = invoice post ID).
const MANKAI_INVOICE_META_KEYS = array(
	'mankai_client_user_id'               => 'integer',
	'mankai_currency'                     => 'string',
	'mankai_total_amount'                 => 'number',
	'mankai_invoice_line_items'        => 'array',
	'mankai_payment_mode'                 => 'string',
	'mankai_payment_plan_preset'          => 'string', // optional; key from CRM payment plan presets when using Deposit + Plan.
	'mankai_deposit_percent'              => 'integer',
	'mankai_plan_months'                  => 'integer',
	'mankai_finance_charge_percent'       => 'number',
	'mankai_billing_start_date'           => 'string',
	'mankai_billing_due_day'              => 'integer',
	'mankai_next_due_date_override'       => 'string',
	'mankai_original_monthly_amount'      => 'number',
	'mankai_invoice_status'               => 'string',
	'mankai_invoice_type'                 => 'string', // e.g. print_order, project_milestone; see CP_PORTAL_INVOICE_TYPE_* constants.
	'mankai_invoice_account_category'  => 'string', // general | project_milestone | … (see CP_PORTAL_INVOICE_ACCOUNT_CATEGORY_*).
	// Phase invoices (optional): link one invoice to one session phase (milestone); empty/unset for ordinary general invoices.
	'mankai_invoice_source_project_id' => 'integer', // session post ID (historical key name)
	'mankai_invoice_milestone_id'      => 'string', // matches the phase object id on the session
);

// Payments CPT meta keys
const MANKAI_PAYMENT_META_KEYS = array(
	'mankai_project_id'                 => 'integer',
	'mankai_client_user_id'             => 'integer',
	'mankai_amount'                     => 'number',
	// Legacy duplicate of `amount`, written by every gateway for backward
	// compatibility and read only by mankai_portal_payment_get_display_gross_amount()
	// as a fallback for pre-`amount` rows. Registered so it gets the same
	// sanitize callback and auth callback as the key it mirrors — it was the one
	// money field on this CPT with no registration at all (audit A6-31).
	// `amount` remains the single source of truth: ledger SQL and refund caps
	// read it and nothing else.
	'mankai_payment_amount'             => 'number',
	'mankai_currency'                   => 'string',
	'mankai_paid_at'                    => 'string',
	'mankai_payment_status'             => 'string',
	'mankai_payment_method'             => 'string',
	'mankai_payment_type'               => 'string',
	'mankai_gateway_provider'           => 'string',
	'mankai_gateway_transaction_id'     => 'string',
	'mankai_payment_note'               => 'string',
	'mankai_stripe_refunds'          => 'array',
	'mankai_stripe_refund_total'     => 'number',
	'mankai_paypal_refunds'          => 'array',
	'mankai_paypal_refund_total'     => 'number',
	'mankai_paypal_api_mode'         => 'string',

	// Record-only / account-level transactions
	'mankai_applies_to_project_balance' => 'integer', // 1 counts toward ledger (default), 0 = record-only
	'mankai_client_username'            => 'string',  // username fallback for pre-user payments
	'mankai_payment_category'           => 'string',  // project_payment, planning_fee, manual_adjustment, etc.
);

// Sessions CPT meta keys
const MANKAI_SESSION_META_KEYS = array(
	'mankai_client_user_id'                 => 'integer',
	'mankai_session_type'                   => 'string',
	'mankai_session_status'                 => 'string',
	'mankai_session_date'                   => 'string',
	'mankai_session_duration'               => 'integer',
	'mankai_session_location'               => 'string',
	'mankai_session_notes'                  => 'string',
	'mankai_currency'                       => 'string',
	'mankai_total_amount'                   => 'number',
	/** Optional package lines on a session (e.g. quote conversion); see shared/pricing-lines.php. */
	'mankai_session_pricing_lines'          => 'array',
	'mankai_payment_mode'                   => 'string',
	'mankai_deposit_percent'                => 'number',
	'mankai_plan_months'                    => 'integer',
	'mankai_finance_charge_percent'         => 'number',
	'mankai_retainer_amount'                => 'number',
	'mankai_deposit_at_booking'             => 'string', // -1 = pay full session total at booking; else fixed deposit.
	'mankai_invoice_line_items'          => 'array',
	'mankai_appointment_fee_amount'      => 'number',
	'mankai_session_code'                   => 'string',
	'mankai_gallery_id'                     => 'integer',
	'mankai_questionnaire_completed'        => 'integer',
	'mankai_questionnaire_portal_completed' => 'integer',
	'mankai_booking_questionnaire_embedded' => 'integer',
	'mankai_contract_signed'                => 'integer',
	'mankai_delivered_files'                => 'array',   // serialised repeater of delivered file objects
	'mankai_included_images'                => 'integer', // how many edited images are included in the session package
	'mankai_additional_photo_rate'          => 'number',  // legacy session meta; ignored for pricing - use gallery meta or global default
);

// Galleries CPT meta keys
const MANKAI_GALLERY_META_KEYS = array(
	'mankai_session_id'             => 'integer',
	'mankai_client_user_id'         => 'integer',
	'gallery_status'         => 'string',   // draft | published | delivered | archived
	'gallery_mode'           => 'string',   // standard | soft_proof
	'gallery_cover_image'    => 'integer',  // attachment ID
	'gallery_cover_blob_id'  => 'integer',  // blob PK when cover was migrated / ingested
	'watermark_enabled'      => 'integer',  // boolean 0/1
	'protection_enabled'     => 'integer',  // right-click/download deterrent
	'selection_enabled'      => 'integer',  // client can favourite images
	'selection_limit'        => 'integer',  // 0 = unlimited
	'additional_photo_rate'  => 'number',   // per-photo extras; 0 = use portal global default
	'print_ordering_enabled' => 'integer',
	'expiry_date'            => 'string',   // YYYY-MM-DD optional
	'gallery_password'       => 'string',   // optional access password (wp_hash_password; legacy plaintext migrated on unlock)
	'gallery_public_token'   => 'string',   // URL-safe token for public (no-login) access
	'created_at'             => 'string',
	'published_at'           => 'string',
	'delivered_at'           => 'string',
	'gallery_images'         => 'array',    // serialised repeater - see galleries.php
	'source_proof_gallery'   => 'integer',  // delivery CPT: proof gallery this was built from
	'selections_locked'      => 'integer',  // 1 after delivery finalized from proof (standard flow)
);

// Option key for print products catalog.
define( 'MANKAI_PORTAL_OPT_PRINT_PRODUCTS', 'mankai_portal_print_products' );

/** Website testimonial incentive settings (enable, reward, approval). */
if ( ! defined( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE' ) ) {
	define( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE', 'mankai_portal_testimonial_incentive' );
}

// Workflow CPT.
if ( ! defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ) {
	define( 'MANKAI_PORTAL_WF_POST_TYPE', 'mankai_crm_workflow' );
}

// Automation engine.
define( 'MANKAI_PORTAL_OPT_AUTOMATION_QUEUE', 'mankai_portal_automation_queue' );
define( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE', 'mankai_portal_automation_email_retry_queue' );
define( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER', 'mankai_portal_automation_email_digest_buffer' );
define( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_LAST_SENT', 'mankai_portal_automation_email_digest_last_sent' );
define( 'MANKAI_PORTAL_AUTOMATION_CRON', 'mankai_portal_automation_cron' );
if ( ! defined( 'MANKAI_PORTAL_AUTOMATION_QUEUE_MAX_PENDING' ) ) {
	define( 'MANKAI_PORTAL_AUTOMATION_QUEUE_MAX_PENDING', 500 );
}
if ( ! defined( 'MANKAI_PORTAL_AUTOMATION_QUEUE_STALE_DAYS' ) ) {
	define( 'MANKAI_PORTAL_AUTOMATION_QUEUE_STALE_DAYS', 30 );
}

// Print order status values (production pipeline order).
const MANKAI_PRINT_ORDER_STATUSES = array(
	'pending'       => 'Pending',
	'paid'          => 'Paid',
	'processing'    => 'Processing',
	'printing'      => 'Printing',
	'ready_to_ship' => 'Ready to ship',
	'pickup'        => 'Ready for pickup',
	'shipped'       => 'Shipped',
	'delivered'     => 'Delivered',
	'cancelled'     => 'Cancelled',
);

// Print order fulfillment meta (orthogonal to pipeline status).
define( 'MANKAI_PRINT_ORDER_RUSH_META', 'mankai_print_order_rush' );
define( 'MANKAI_PRINT_ORDER_PROBLEM_META', 'mankai_print_order_problem' );
define( 'MANKAI_PRINT_ORDER_PROBLEM_NOTE_META', 'mankai_print_order_problem_note' );
define( 'MANKAI_PRINT_ORDER_ARCHIVED_META', 'mankai_print_order_archived' );
define( 'MANKAI_PRINT_ORDER_NOTES_META', 'mankai_print_order_admin_notes' );
define( 'MANKAI_PRINT_ORDER_ACTIVITY_META', 'mankai_print_order_activity' );

/** User-facing documentation base URL (Help links, dashboard hub, etc.). Filter: `mankai_portal_docs_url`. */
if ( ! defined( 'MANKAI_PORTAL_DOCS_URL' ) ) {
	define( 'MANKAI_PORTAL_DOCS_URL', 'https://mankaicrm.com/docs/' );
}

/**
 * Workspace switcher UI (Rev 2.1). Default true — Studio / Website / Money chrome ships live.
 * Override via constant or filter `mankai_admin_portal_workspace_switcher_ui_enabled`.
 *
 * @see mankai_admin_portal_is_workspace_switcher_ui_enabled()
 */
if ( ! defined( 'MANKAI_PORTAL_WORKSPACE_SWITCHER_UI' ) ) {
	define( 'MANKAI_PORTAL_WORKSPACE_SWITCHER_UI', true );
}
