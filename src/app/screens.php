<?php
/**
 * The screens the free plugin registers for the browser, one file each under screens/: each registers its screen
 * (the `mankai_app_screens` filter), its resource and the resource's words (the `mankai_app_resources` filter).
 * They are read the first time either filter is asked (mankai_app_load_screen_files()), not on every request.
 *
 * Adding a screen adds one line to this list (CONTRACT.md section 4, "How to add a screen").
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens' registration files.
 *
 * @return string[] Paths.
 */
function mankai_app_screen_files() {
	return array(
		__DIR__ . '/screens/activity.php',
		__DIR__ . '/screens/session-type-categories.php',
		__DIR__ . '/screens/session-type-archive.php',
		__DIR__ . '/screens/quotes.php',
		__DIR__ . '/screens/website-lists.php',
		__DIR__ . '/screens/_dashboard.php',
		__DIR__ . '/screens/settings.php',
		__DIR__ . '/screens/forms.php',
		__DIR__ . '/screens/doc-templates.php',
		__DIR__ . '/screens/doc-templates-edit.php',
		__DIR__ . '/screens/forms-edit.php',
		__DIR__ . '/screens/coupons.php',
		__DIR__ . '/screens/gift-cards.php',
		__DIR__ . '/screens/calendar.php',
		__DIR__ . '/screens/invoices.php',
		__DIR__ . '/screens/print-orders.php',
		__DIR__ . '/screens/sessions.php',
		__DIR__ . '/screens/money-review.php',
		__DIR__ . '/screens/website-analytics.php',
		__DIR__ . '/screens/users.php',
		__DIR__ . '/screens/payment-records.php',
		__DIR__ . '/screens/expenses.php',
		__DIR__ . '/screens/files.php',
		__DIR__ . '/screens/workflows.php',
		__DIR__ . '/screens/quick-emails.php',
		__DIR__ . '/screens/system-health.php',
		__DIR__ . '/screens/email-customizer.php',
		__DIR__ . '/screens/galleries.php',
		__DIR__ . '/screens/invoices-edit.php',
		__DIR__ . '/screens/quotes-edit.php',
		__DIR__ . '/screens/tasks.php',
		__DIR__ . '/screens/session-types.php',
		__DIR__ . '/screens/print-products.php',
		__DIR__ . '/screens/conversations.php',
		__DIR__ . '/screens/conversations-archive.php',
		// Registers at priority 20, after the Settings pages it adds to: last, so the list keeps the registration order.
		__DIR__ . '/screens/settings-comm.php',
	);
}

/**
 * Read the screens' registration files, once.
 *
 * @return void
 */
function mankai_app_load_screen_files() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	foreach ( mankai_app_screen_files() as $file ) {
		require_once $file;
	}
}
