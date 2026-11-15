<?php
/**
 * The wp-config.php constants a site owner can set, under the names they had before the 1.1.0 prefix rename.
 *
 * A site owner puts these in wp-config.php (or a must-use plugin), so each name is a contract with the owner's
 * site, like an option name: the CP_ spelling must keep working or a site silently loses its setting. The worst
 * case is CP_PORTAL_SECRET_KEY, the key the stored gateway and SMTP secrets are sealed with: read under the new
 * name only, every sealed secret would stop decrypting. The plugin reads MANKAI_*; where a site still defines
 * the CP_ spelling and not the new one, the value is copied across here, before anything reads it.
 *
 * Permanent, not a one-release shim, and part of the free build. A site can move to the new spelling whenever it
 * likes; defining both is fine (the new one wins). The list is every constant the plugin reads that a site can
 * define first: one the plugin never defines, or defines only `if ( ! defined() )` as a default (switches, keys,
 * limits, lifetimes, route paths, the appointments mapping). Not in it: names of stored data (options, meta, post
 * types, capabilities, tables, hooks), schema versions, and the plugin's own location.
 * The Pro modules' own constants are adopted by src/pro/wp-config-constants.php, so this file names no Pro code.
 * tests/LegacyWpConfigConstantsTest.php keeps both lists complete.
 *
 * Loaded from mankai-crm.php before the Freemius bootstrap and the module bootstrap, so no file reads a constant
 * before it is adopted.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keys and switches, under their current names. The old spelling swaps MANKAI_ for CP_.
 *
 * @return string[]
 */
function mankai_portal_wp_config_switch_names() {
	return array(
		'MANKAI_PORTAL_SECRET_KEY',
		'MANKAI_PORTAL_DEBUG',
		'MANKAI_PORTAL_MONOLITHIC_BOOT',
		'MANKAI_PORTAL_BOOTSTRAP_MANIFEST_ONLY',
		'MANKAI_PORTAL_LOGIN_SLUG_OFF',
		'MANKAI_PORTAL_QUOTE_CPT',
		'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_BATCH',
		'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_SOURCE',
		'MANKAI_PORTAL_UPDATER_BACKEND',
		'MANKAI_PORTAL_DOCS_URL',
		'MANKAI_PORTAL_HOME_BILL_PHOTO',
		// Off switch for the phone app's expired-nonce recovery (src/phone-app/phone-nonces/).
		'MANKAI_PORTAL_PHONE_NONCE_RECOVERY',
		// The site's off switch for the browser-drawn screens (src/app/site-switch.php).
		'MANKAI_APP_OFF',
	);
}

/**
 * The staff door and the client portal addresses, under their current names. The old spelling swaps MANKAI_ for CP_.
 *
 * @return string[]
 */
function mankai_portal_wp_config_route_names() {
	return array(
		'MANKAI_ADMIN_PORTAL_HOST',
		'MANKAI_ADMIN_PORTAL_SLUG',
		'MANKAI_PORTAL_PATH_DASHBOARD',
		'MANKAI_PORTAL_PATH_PROJECTS',
		'MANKAI_PORTAL_PATH_SUPPORT',
		'MANKAI_PORTAL_PATH_BILL_PAY',
		'MANKAI_PORTAL_SLUG_DASHBOARD',
		'MANKAI_PORTAL_SLUG_PROJECTS',
		'MANKAI_PORTAL_SLUG_VIEW_PROJECT',
		'MANKAI_PORTAL_SLUG_SUPPORT',
		'MANKAI_PORTAL_SLUG_BILL_PAY',
	);
}

/**
 * The appointments another booking plugin keeps (post type and meta key names), under their current names. The old spelling swaps MANKAI_ for CP_.
 *
 * @return string[]
 */
function mankai_portal_wp_config_appointment_names() {
	return array(
		'MANKAI_PORTAL_APPOINTMENTS_POST_TYPE',
		'MANKAI_PORTAL_APPOINTMENTS_USER_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_START_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_SERVICE_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_URL_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_LINKED_SESSION_META_KEY',
		'MANKAI_PORTAL_APPOINTMENTS_FEE_META_KEY',
	);
}

/**
 * Limits, lifetimes and feature switches the plugin defaults in code, under their current names. The old spelling swaps MANKAI_ for CP_.
 *
 * @return string[]
 */
function mankai_portal_wp_config_limit_names() {
	return array(
		'MANKAI_CONV_ABANDON_AFTER',
		'MANKAI_CONV_COOKIE_ABSOLUTE',
		'MANKAI_CONV_COOKIE_IDLE',
		'MANKAI_CONV_CSAT_DELAY',
		'MANKAI_CONV_ESCALATION_MAX',
		'MANKAI_CONV_HANDOFF_TTL',
		'MANKAI_CONV_MEDIA_TTL',
		'MANKAI_CONV_MUTE_DURATION',
		'MANKAI_CONV_NOTIFY_CAP_24H',
		'MANKAI_CONV_NOTIFY_COOLDOWN',
		'MANKAI_CONV_NOTIFY_PRESENT_WINDOW',
		'MANKAI_CONV_NUDGE_INTERVAL',
		'MANKAI_CONV_PRESENCE_THROTTLE',
		'MANKAI_CONV_PRESENCE_WINDOW',
		'MANKAI_CONV_PUBLIC_BODY_MAX',
		'MANKAI_CONV_PUBLIC_CONVOS_PER_DAY',
		'MANKAI_CONV_PUBLIC_MIN_FIRST_MS',
		'MANKAI_CONV_PUBLIC_MSGS_PER_HOUR',
		'MANKAI_CONV_STAFF_SEEN_FRESH',
		'MANKAI_CONV_STAFF_SEEN_TTL',
		'MANKAI_CONV_TOKEN_ACCESS_TTL',
		'MANKAI_CONV_TOKEN_CSAT_TTL',
		'MANKAI_CONV_TOKEN_GRACE',
		'MANKAI_CONV_TOKEN_MIN_RESPONSE_MS',
		'MANKAI_CONV_TOKEN_VERIFY_TTL',
		'MANKAI_CONV_WIDGET_Z_INDEX',
		'MANKAI_COUPON_LOCK_TTL',
		'MANKAI_MAIL_LOG_RETENTION_DAYS',
		'MANKAI_MINIBRAIN_CACHE_TTL',
		'MANKAI_PI_AMOUNT_TOLERANCE',
		'MANKAI_PI_CHECKOUT_SESSION_MINUTES',
		'MANKAI_PI_PP_CTX_TTL',
		'MANKAI_PI_RECON_BATCH',
		'MANKAI_PI_RECON_MAX_ATTEMPTS',
		'MANKAI_PI_SLOT_HOLD_TTL',
		'MANKAI_PI_STRIPE_PENDING_MAX_AGE',
		'MANKAI_PORTAL_ACTIVITY_BACKFILL_BATCH',
		'MANKAI_PORTAL_APPOINTMENTS_LIMIT',
		'MANKAI_PORTAL_AUTOMATION_QUEUE_MAX_PENDING',
		'MANKAI_PORTAL_AUTOMATION_QUEUE_STALE_DAYS',
		'MANKAI_PORTAL_EMAIL_THEMES_MAX',
		'MANKAI_PORTAL_LAUNCH_2_DECIMAL_CURRENCIES_ONLY',
		'MANKAI_PORTAL_LAUNCH_USD_ONLY',
		'MANKAI_PORTAL_LOCK_DEFAULT_TTL',
		'MANKAI_PORTAL_LOGIN_CODE_TRIES',
		'MANKAI_PORTAL_LOGIN_CODE_TTL',
		'MANKAI_PORTAL_LOGIN_ENTRY_LIFE',
		'MANKAI_PORTAL_LOGIN_LOCKOUT_SECONDS',
		'MANKAI_PORTAL_LOGIN_MAX_FAILURES',
		'MANKAI_PORTAL_MILEAGE_KM_PER_MILE',
		'MANKAI_PORTAL_PROJECT_MILESTONES_MAX',
		'MANKAI_PORTAL_STORAGE_CLEAN_MAX',
		'MANKAI_PORTAL_STORAGE_LEFT_AFTER',
		'MANKAI_PORTAL_STORAGE_THUMB_MAX_BYTES',
		'MANKAI_PORTAL_STORAGE_THUMB_MIN_SIDE',
		'MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST',
		'MANKAI_PORTAL_STRATEGY_B_INVOICES_ENABLED',
		'MANKAI_PORTAL_STRIPE_CHECKOUT_TTL',
		'MANKAI_PORTAL_TOLERANCE',
		'MANKAI_PORTAL_USE_FIXED_MONTHLY_AMOUNT',
		'MANKAI_PORTAL_WF_QUEUE_CONTEXT_MAX_BYTES',
		'MANKAI_PORTAL_WORKSPACE_SWITCHER_UI',
		'MANKAI_PRINT_CARD_EDGE',
		'MANKAI_PRINT_CARD_QUALITY',
		'MANKAI_PRINT_FULFILL_EDGE',
		'MANKAI_PRINT_FULFILL_QUALITY',
		'MANKAI_WEBSITE_BUILDER_PREVIEW_TTL',
		'MANKAI_WEBSITE_PROJECT_FACTS_MAX',
	);
}

/**
 * Every constant a site owner can define for the free plugin, under its current name. The old spelling swaps MANKAI_ for CP_.
 *
 * @return string[]
 */
function mankai_portal_wp_config_constant_names() {
	return array_merge(
		mankai_portal_wp_config_switch_names(),
		mankai_portal_wp_config_route_names(),
		mankai_portal_wp_config_appointment_names(),
		mankai_portal_wp_config_limit_names(),
	);
}

/**
 * Defines each named MANKAI_ constant from its CP_ spelling when only the old one is defined.
 *
 * @param string[] $names Constants, under their current names.
 * @return int How many constants were adopted.
 */
function mankai_portal_adopt_legacy_wp_config_constants( array $names ) {
	$adopted = 0;
	foreach ( $names as $new_name ) {
		$old_name = 'CP_' . substr( $new_name, strlen( 'MANKAI_' ) );
		if ( defined( $old_name ) && ! defined( $new_name ) ) {
			define( $new_name, constant( $old_name ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- every name in the lists starts with MANKAI_; the old spelling is only read.
			++$adopted;
		}
	}
	return $adopted;
}

mankai_portal_adopt_legacy_wp_config_constants( mankai_portal_wp_config_constant_names() );
