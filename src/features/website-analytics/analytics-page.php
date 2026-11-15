<?php
/**
 * Website analytics (route `website-analytics`): a walk-through of the website's
 * numbers, drawn with the shared walk-through page (src/shared/deck.php). A
 * centred title with the PDF report and CSV export under it; a row with where
 * the numbers come from and the date range (switched in place, no reload); then
 * one slide per finding: how many visited, where they came from, what they
 * looked at, and how many went from the booking page to a booking.
 * Slides: analytics-slides.php. Report: report.php.
 * Styles: assets/css/surfaces/deck.css and website-analytics.css.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page as parts (src/shared/deck.php): the header, the row above the slides
 * (only with Koko) and the slides, every figure and word worked out. The PHP
 * page prints it and the browser-drawn page (src/app/resources/website-analytics.php)
 * sends it. Only for staff; the callers check.
 *
 * @param int $days 7, 30 or 365.
 * @return array<string,mixed> days, head, toolbar (null without Koko), slides.
 */
function mankai_portal_analytics_deck( $days ) {
	$days      = mankai_portal_analytics_requested_days( $days );
	$connected = mankai_portal_analytics_connected();
	$summary   = $connected ? mankai_portal_analytics_summary( $days, true ) : null;
	$words     = mankai_portal_analytics_period_words( $days );
	return array(
		'days'    => $days,
		'head'    => array(
			'eyebrow'   => $connected ? $words['eyebrow'] : __( 'Your website', 'mankai-crm' ),
			'title'     => __( 'Website analytics', 'mankai-crm' ),
			'sub'       => __( 'How people found your site, what they looked at, and how many of them booked.', 'mankai-crm' ),
			'downloads' => $connected ? mankai_portal_analytics_downloads( $days, $summary ) : null,
		),
		'toolbar' => $connected ? mankai_portal_deck_toolbar_parts(
			mankai_portal_analytics_source( $summary ),
			array(
				7   => __( '7 days', 'mankai-crm' ),
				30  => __( '30 days', 'mankai-crm' ),
				365 => __( '12 months', 'mankai-crm' ),
			),
			$days,
			mankai_portal_analytics_page_url()
		) : null,
		'slides'  => mankai_portal_deck_capture( 'mankai_portal_analytics_render_slides', $summary ),
	);
}

/**
 * Everything under the header: the install card, a note, or the slides.
 *
 * @param array<string,mixed>|null $summary From mankai_portal_analytics_summary().
 * @return void
 */
function mankai_portal_analytics_render_slides( $summary ) {
	if ( ! mankai_portal_analytics_connected() ) {
		mankai_portal_analytics_render_install();
		return;
	}
	if ( null === $summary ) {
		mankai_portal_deck_note( __( "Mankai couldn't read Koko's numbers", 'mankai-crm' ), __( "Check that your account can open Koko's dashboard, then come back.", 'mankai-crm' ) );
		return;
	}
	if ( $summary['visitors'] < 1 ) {
		mankai_portal_deck_note( __( 'Your first visitors are on their way', 'mankai-crm' ), __( 'Koko is counting. Share your site, and the numbers show up here as people arrive.', 'mankai-crm' ) );
		return;
	}
	$pages = ! empty( $summary['pages'] );
	mankai_portal_deck_slide( 1, __( 'Visitors', 'mankai-crm' ), 'mankai_portal_analytics_render_count', $summary );
	mankai_portal_deck_slide( 2, __( 'Where they came from', 'mankai-crm' ), 'mankai_portal_analytics_render_sources', $summary );
	if ( $pages ) {
		mankai_portal_deck_slide( 3, __( 'What they looked at', 'mankai-crm' ), 'mankai_portal_analytics_render_pages', $summary );
	}
	mankai_portal_deck_slide( $pages ? 4 : 3, __( 'From visit to booking', 'mankai-crm' ), 'mankai_portal_analytics_render_funnel', $summary );
	mankai_portal_analytics_render_finale( $summary );
}

/**
 * The range asked for, snapped to 7, 30 or 365 days.
 *
 * @param int $days Requested days.
 * @return int
 */
function mankai_portal_analytics_requested_days( $days ) {
	return in_array( (int) $days, array( 7, 30, 365 ), true ) ? (int) $days : 30;
}

/**
 * Words for a range: the eyebrow, "in the last 30 days", and the recap heading.
 *
 * @param int $days 7, 30 or 365.
 * @return array{eyebrow:string,period:string,recap:string}
 */
function mankai_portal_analytics_period_words( $days ) {
	if ( 7 === (int) $days ) {
		return array(
			'eyebrow' => __( 'Your website · last 7 days', 'mankai-crm' ),
			'period'  => __( 'in the last 7 days', 'mankai-crm' ),
			'recap'   => __( 'The last 7 days in one line', 'mankai-crm' ),
		);
	}
	if ( 365 === (int) $days ) {
		return array(
			'eyebrow' => __( 'Your website · last 12 months', 'mankai-crm' ),
			'period'  => __( 'in the last 12 months', 'mankai-crm' ),
			'recap'   => __( 'The last 12 months in one line', 'mankai-crm' ),
		);
	}
	return array(
		'eyebrow' => __( 'Your website · last 30 days', 'mankai-crm' ),
		'period'  => __( 'in the last 30 days', 'mankai-crm' ),
		'recap'   => __( 'The last 30 days in one line', 'mankai-crm' ),
	);
}

/**
 * "From Koko Analytics · Open Koko", with "7 page views in the last hour" under it.
 *
 * @param array<string,mixed>|null $summary Summary.
 * @return array<string,mixed> From mankai_portal_deck_source().
 */
function mankai_portal_analytics_source( $summary ) {
	$sub = '';
	if ( is_array( $summary ) && null !== $summary['last_hour'] ) {
		/* translators: %s: page views in the last hour */
		$sub = sprintf( _n( '%s page view in the last hour', '%s page views in the last hour', (int) $summary['last_hour'], 'mankai-crm' ), number_format_i18n( (int) $summary['last_hour'] ) );
	}
	return mankai_portal_deck_source( __( 'From Koko Analytics', 'mankai-crm' ), __( 'Open Koko', 'mankai-crm' ), mankai_portal_analytics_koko_dashboard_url(), $sub );
}

/**
 * Download PDF report / Export CSV, hidden while there is nothing to report.
 * Both stay links to the report handler (report.php).
 *
 * @param int                      $days    Range.
 * @param array<string,mixed>|null $summary Summary.
 * @return array{shown:bool,links:array<int,array<string,string>>}|null Null without the report handler.
 */
function mankai_portal_analytics_downloads( $days, $summary ) {
	if ( ! function_exists( 'mankai_portal_analytics_report_url' ) ) {
		return null;
	}
	return array(
		'shown' => is_array( $summary ) && $summary['visitors'] > 0,
		'links' => array(
			array(
				'key'   => 'pdf',
				'label' => __( 'Download PDF report', 'mankai-crm' ),
				'url'   => mankai_portal_analytics_report_url( $days, 'pdf' ),
				'icon'  => 'download',
			),
			array(
				'key'   => 'csv',
				'label' => __( 'Export CSV', 'mankai-crm' ),
				'url'   => mankai_portal_analytics_report_url( $days, 'csv' ),
				'icon'  => 'table',
			),
		),
	);
}

/**
 * Without Koko: what it adds and the button that gets it.
 *
 * @return void
 */
function mankai_portal_analytics_render_install() {
	$state   = mankai_portal_analytics_koko_state();
	$cta     = mankai_portal_analytics_install_cta( $state );
	$missing = 'missing' === $state;
	mankai_portal_deck_offer(
		array(
			'title'       => __( 'See who visits your site', 'mankai-crm' ),
			'lead'        => mankai_portal_analytics_install_lead( $state ),
			'checks'      => $missing ? mankai_portal_analytics_install_benefits() : array(),
			'button'      => array(
				'label' => $cta['label'],
				'url'   => $cta['url'],
			),
			'button_note' => $missing ? __( 'Free · about a minute', 'mankai-crm' ) : '',
			'note'        => __( "Pick Cookieless in Koko's settings and you won't need a cookie banner.", 'mankai-crm' ),
		)
	);
}

/**
 * AJAX: the slides, header words and download links for another range.
 *
 * @return void
 */
function mankai_portal_analytics_ajax_range() {
	check_ajax_referer( 'mankai_portal_analytics', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to view this page.', 'mankai-crm' ) ), 403 );
	}
	$days = mankai_portal_analytics_requested_days( isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 30 );
	wp_send_json_success( mankai_portal_deck_range_answer( mankai_portal_analytics_deck( $days ) ) );
}
add_action( 'wp_ajax_mankai_portal_analytics_range', 'mankai_portal_analytics_ajax_range' );
