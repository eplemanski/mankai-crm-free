<?php
/**
 * Mankai in WordPress's own privacy tools.
 *
 * Tools > Export Personal Data and Tools > Erase Personal Data call every exporter and eraser that
 * is registered on the two filters below, once per request, with the email address on the request.
 * Mankai registers one of each per kind of data it keeps (account, inquiries, sessions, bookings left
 * unpaid, checkouts waiting for payment, invoices, quotes, payments, gift cards, galleries, messages,
 * files, testimonials, activity, drives, marketing consent), so a studio can answer "send me my data"
 * and "delete my data" for a client in one click.
 *
 * This file only registers. Each unit's code loads when WordPress first calls it, so a normal
 * admin request pays for nothing but the table in mankai_privacy_units(). Every screen that runs the
 * callbacks is a wp-admin screen WordPress itself protects (export and erase need the
 * export_others_personal_data and erase_others_personal_data capabilities), so Mankai adds no
 * endpoint of its own.
 *
 * Erasing money records never deletes them: invoices, quotes, payments and gift cards keep their
 * amounts and dates and lose the person (see post-specs.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'mankai_privacy_register_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'mankai_privacy_register_erasers' );
add_action( 'admin_init', 'mankai_privacy_add_policy_content' );
mankai_privacy_request_mail_register();

/**
 * The three emails WordPress sends a client for a privacy request, and how each one's filter names start
 * (each is followed by subject, content or headers). The words and the card are in request-mail.php.
 *
 * @return array<string,string> Start of the filter names => confirm, export_ready or erased.
 */
function mankai_privacy_request_mail_stages() {
	return array(
		'user_request_action_email_'      => 'confirm',
		'wp_privacy_personal_data_email_' => 'export_ready',
		'user_erasure_fulfillment_email_' => 'erased',
	);
}

/**
 * Hooks the studio's versions of those emails (subject, body and headers of each) onto WordPress's filters.
 *
 * @return void
 */
function mankai_privacy_request_mail_register() {
	foreach ( array_keys( mankai_privacy_request_mail_stages() ) as $start ) {
		foreach ( array( 'subject', 'content', 'headers' ) as $part ) {
			add_filter( $start . $part, 'mankai_privacy_request_mail_filter', 10, 5 );
		}
	}
}

/**
 * One of WordPress's privacy email filters: loads request-mail.php, which answers it for the requests the studio's
 * emails are for and hands back WordPress's own text for the rest.
 *
 * @param mixed $value Subject, body text or headers, as WordPress made them.
 * @param mixed ...$args The filter's other arguments.
 * @return mixed
 */
function mankai_privacy_request_mail_filter( $value, ...$args ) {
	mankai_privacy_load( 'request-mail.php' );
	return mankai_privacy_request_mail_apply( current_filter(), $value, $args );
}

/**
 * The kinds of data Mankai keeps about a person, in the order they are exported.
 *
 * Each unit names the file that holds it and its callbacks (a unit with no export has only an eraser:
 * see workflow-queue.php). The generic post units (inquiries, sessions, invoices, quotes, payments,
 * testimonials) share post-units.php and are described by post-specs.php.
 *
 * @return array<string,array{label:string,file:string,export?:string,erase:string}>
 */
function mankai_privacy_units() {
	return array_merge( mankai_privacy_units_people(), mankai_privacy_units_records() );
}

/**
 * The first units: the person's account, what waits to run for them, their inquiries, sessions, bookings and
 * checkouts left unpaid, and drives.
 *
 * @return array<string,array{label:string,file:string,export?:string,erase:string}>
 */
function mankai_privacy_units_people() {
	return array(
		'account'   => array(
			'label'  => __( 'Mankai account and contact details', 'mankai-crm' ),
			'file'   => 'account.php',
			'export' => 'mankai_privacy_export_account',
			'erase'  => 'mankai_privacy_erase_account',
		),
		'workflows' => array(
			'label' => __( 'Mankai workflow steps and email retries waiting to run', 'mankai-crm' ),
			'file'  => 'workflow-queue.php',
			'erase' => 'mankai_privacy_erase_workflows',
		),
		'leads'     => array(
			'label'  => __( 'Mankai inquiries and form answers', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_leads',
			'erase'  => 'mankai_privacy_erase_leads',
		),
		'sessions'  => array(
			'label'  => __( 'Mankai sessions and bookings', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_sessions',
			'erase'  => 'mankai_privacy_erase_sessions',
		),
		'abandoned' => array(
			'label'  => __( 'Mankai bookings left unpaid', 'mankai-crm' ),
			'file'   => 'abandoned-checkouts.php',
			'export' => 'mankai_privacy_export_abandoned_checkouts',
			'erase'  => 'mankai_privacy_erase_abandoned_checkouts',
		),
		'checkouts' => array(
			'label'  => __( 'Mankai checkouts waiting for payment', 'mankai-crm' ),
			'file'   => 'pending-checkouts.php',
			'export' => 'mankai_privacy_export_pending_checkouts',
			'erase'  => 'mankai_privacy_erase_pending_checkouts',
		),
		'trips'     => array(
			'label'  => __( 'Mankai drives (mileage log)', 'mankai-crm' ),
			'file'   => 'trips.php',
			'export' => 'mankai_privacy_export_trips',
			'erase'  => 'mankai_privacy_erase_trips',
		),
	);
}

/**
 * The other units: money records, gift cards, galleries, messages, files, testimonials, activity and consent.
 *
 * @return array<string,array{label:string,file:string,export?:string,erase:string}>
 */
function mankai_privacy_units_records() {
	return array(
		'invoices'     => array(
			'label'  => __( 'Mankai invoices', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_invoices',
			'erase'  => 'mankai_privacy_erase_invoices',
		),
		'quotes'       => array(
			'label'  => __( 'Mankai quotes', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_quotes',
			'erase'  => 'mankai_privacy_erase_quotes',
		),
		'payments'     => array(
			'label'  => __( 'Mankai payments and print orders', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_payments',
			'erase'  => 'mankai_privacy_erase_payments',
		),
		'gift-cards'   => array(
			'label'  => __( 'Mankai gift cards and coupons', 'mankai-crm' ),
			'file'   => 'gift-cards.php',
			'export' => 'mankai_privacy_export_gift_cards',
			'erase'  => 'mankai_privacy_erase_gift_cards',
		),
		'galleries'    => array(
			'label'  => __( 'Mankai galleries and photo picks', 'mankai-crm' ),
			'file'   => 'galleries.php',
			'export' => 'mankai_privacy_export_galleries',
			'erase'  => 'mankai_privacy_erase_galleries',
		),
		'messages'     => array(
			'label'  => __( 'Mankai messages and email history', 'mankai-crm' ),
			'file'   => 'messages.php',
			'export' => 'mankai_privacy_export_messages',
			'erase'  => 'mankai_privacy_erase_messages',
		),
		'files'        => array(
			'label'  => __( 'Mankai files', 'mankai-crm' ),
			'file'   => 'files.php',
			'export' => 'mankai_privacy_export_files',
			'erase'  => 'mankai_privacy_erase_files',
		),
		'testimonials' => array(
			'label'  => __( 'Mankai testimonials', 'mankai-crm' ),
			'file'   => 'post-units.php',
			'export' => 'mankai_privacy_export_testimonials',
			'erase'  => 'mankai_privacy_erase_testimonials',
		),
		'activity'     => array(
			'label'  => __( 'Mankai activity history', 'mankai-crm' ),
			'file'   => 'activity.php',
			'export' => 'mankai_privacy_export_activity',
			'erase'  => 'mankai_privacy_erase_activity',
		),
		'consent'      => array(
			'label'  => __( 'Marketing consent', 'mankai-crm' ),
			'file'   => 'consent.php',
			'export' => 'mankai_privacy_export_consent',
			'erase'  => 'mankai_privacy_erase_consent',
		),
	);
}

/**
 * The order the erasers run in.
 *
 * Files go first, while the records that say whose they are still point at them. Queued jobs come next,
 * because a job points at a record and the units after it make those records anonymous (a quote that
 * carries only her address loses it). The account goes last, because every other unit finds the person
 * through the account's email address and user id.
 *
 * @return string[] Unit ids.
 */
function mankai_privacy_erase_order() {
	return array( 'files', 'workflows', 'sessions', 'abandoned', 'checkouts', 'trips', 'invoices', 'quotes', 'payments', 'gift-cards', 'galleries', 'leads', 'messages', 'testimonials', 'activity', 'consent', 'account' );
}

/**
 * Loads a unit's file.
 *
 * @param string $file File name inside this folder.
 * @return void
 */
function mankai_privacy_load( $file ) {
	require_once __DIR__ . '/' . $file;
}

/**
 * Adds Mankai's exporters to WordPress's list.
 *
 * @param array<string,array<string,mixed>> $exporters Registered exporters.
 * @return array<string,array<string,mixed>>
 */
function mankai_privacy_register_exporters( $exporters ) {
	$exporters = is_array( $exporters ) ? $exporters : array();
	foreach ( mankai_privacy_units() as $id => $unit ) {
		if ( empty( $unit['export'] ) ) {
			continue;
		}
		$exporters[ 'mankai-crm-' . $id ] = array(
			'exporter_friendly_name' => $unit['label'],
			'callback'               => static function ( $email_address, $page = 1 ) use ( $id ) {
				return mankai_privacy_run( 'export', $id, $email_address, $page );
			},
		);
	}
	return $exporters;
}

/**
 * Adds Mankai's erasers to WordPress's list, in the order they must run.
 *
 * @param array<string,array<string,mixed>> $erasers Registered erasers.
 * @return array<string,array<string,mixed>>
 */
function mankai_privacy_register_erasers( $erasers ) {
	$erasers = is_array( $erasers ) ? $erasers : array();
	$units   = mankai_privacy_units();
	foreach ( mankai_privacy_erase_order() as $id ) {
		if ( ! isset( $units[ $id ] ) ) {
			continue;
		}
		$erasers[ 'mankai-crm-' . $id ] = array(
			'eraser_friendly_name' => $units[ $id ]['label'],
			'callback'             => static function ( $email_address, $page = 1 ) use ( $id ) {
				return mankai_privacy_run( 'erase', $id, $email_address, $page );
			},
		);
	}
	return $erasers;
}

/**
 * Runs one unit's exporter or eraser.
 *
 * @param string $kind          export or erase.
 * @param string $unit_id       Key of mankai_privacy_units().
 * @param string $email_address Address on the request.
 * @param int    $page          Page, starting at 1.
 * @return array<string,mixed> What WordPress expects back from that kind of callback.
 */
function mankai_privacy_run( $kind, $unit_id, $email_address, $page ) {
	$units = mankai_privacy_units();
	$empty = 'export' === $kind
		? array(
			'data' => array(),
			'done' => true,
		)
		: array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	if ( ! isset( $units[ $unit_id ][ $kind ] ) ) {
		return $empty;
	}
	mankai_privacy_load( 'subject.php' );
	mankai_privacy_load( $units[ $unit_id ]['file'] );
	$callback = $units[ $unit_id ][ $kind ];
	if ( ! is_callable( $callback ) ) {
		return $empty;
	}
	$result = call_user_func( $callback, (string) $email_address, max( 1, (int) $page ) );
	$result = is_array( $result ) ? $result : $empty;
	// A booking held under a placeholder account is the typed address's data too: the same unit runs for the placeholder.
	mankai_privacy_load( 'held-bookings.php' );
	foreach ( mankai_privacy_held_addresses( (string) $email_address ) as $held_address ) {
		$more   = call_user_func( $callback, $held_address, max( 1, (int) $page ) );
		$result = mankai_privacy_merge_results( $kind, $result, is_array( $more ) ? $more : $empty );
	}
	return $result;
}

/**
 * Adds the suggested privacy policy text to Settings > Privacy > Policy Guide.
 *
 * @return void
 */
function mankai_privacy_add_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	mankai_privacy_load( 'policy.php' );
	wp_add_privacy_policy_content( 'Mankai CRM', mankai_privacy_policy_text() );
}
