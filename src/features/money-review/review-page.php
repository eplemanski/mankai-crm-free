<?php
/**
 * Money review (route `money-review`): a walk-through of the studio's money,
 * drawn with the shared walk-through page (src/shared/deck.php) like Website
 * analytics. A centred title with the PDF report and CSV export under it; a row
 * with where the numbers come from and the date range (switched in place, no
 * reload); then one slide per finding: what came in, what went out, what sells,
 * who pays and how, what's still owed, discounts and gift cards, inquiry to
 * paid, and the reports to keep (monthly statements, the year-end summary).
 * Numbers: summary.php over ledger.php. Slides: review-slides.php.
 * Reports: reports.php. Styles: assets/css/surfaces/deck.css and money-review.css.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may see the studio's money: whoever manages its finances.
 *
 * @return bool
 */
function mankai_portal_money_review_can_view() {
	return function_exists( 'mankai_portal_user_can_manage_finance' ) ? mankai_portal_user_can_manage_finance() : current_user_can( 'manage_options' );
}

/**
 * The page as parts (src/shared/deck.php): the header, the row above the slides
 * and the slides, every figure and word worked out. The browser-drawn page
 * (src/app/resources/money-review.php) sends it. Only for
 * someone who passes mankai_portal_money_review_can_view(); the callers check.
 *
 * @param int $days 30, 90 or 365.
 * @return array<string,mixed> days, head, toolbar, slides.
 */
function mankai_portal_money_review_deck( $days ) {
	$days    = mankai_portal_money_review_requested_days( $days );
	$summary = mankai_portal_money_review_summary( $days );
	$words   = mankai_portal_money_review_period_words( $days );
	return array(
		'days'    => $days,
		'head'    => array(
			'eyebrow'   => $words['eyebrow'],
			'title'     => __( 'Money review', 'mankai-crm' ),
			'sub'       => __( 'What came in, what went out, and the reports to keep for tax time.', 'mankai-crm' ),
			'downloads' => mankai_portal_money_review_downloads( $days, $summary ),
		),
		'toolbar' => mankai_portal_deck_toolbar_parts(
			mankai_portal_money_review_source( $summary ),
			array(
				30  => __( '30 days', 'mankai-crm' ),
				90  => __( '3 months', 'mankai-crm' ),
				365 => __( '12 months', 'mankai-crm' ),
			),
			$days,
			mankai_portal_money_review_url()
		),
		'slides'  => mankai_portal_deck_capture( 'mankai_portal_money_review_render_slides', $summary ),
	);
}

/**
 * The range asked for, snapped to 30, 90 or 365 days (12 months to start).
 *
 * @param int $days Requested days.
 * @return int
 */
function mankai_portal_money_review_requested_days( $days ) {
	return in_array( (int) $days, array( 30, 90, 365 ), true ) ? (int) $days : 365;
}

/**
 * Words for a range: the eyebrow, "in the last 3 months", and the recap heading.
 *
 * @param int $days 30, 90 or 365.
 * @return array{eyebrow:string,period:string,recap:string}
 */
function mankai_portal_money_review_period_words( $days ) {
	if ( 30 === (int) $days ) {
		return array(
			'eyebrow' => __( 'Your money · last 30 days', 'mankai-crm' ),
			'period'  => __( 'in the last 30 days', 'mankai-crm' ),
			'recap'   => __( 'The last 30 days in one line', 'mankai-crm' ),
		);
	}
	if ( 90 === (int) $days ) {
		return array(
			'eyebrow' => __( 'Your money · last 3 months', 'mankai-crm' ),
			'period'  => __( 'in the last 3 months', 'mankai-crm' ),
			'recap'   => __( 'The last 3 months in one line', 'mankai-crm' ),
		);
	}
	return array(
		'eyebrow' => __( 'Your money · last 12 months', 'mankai-crm' ),
		'period'  => __( 'in the last 12 months', 'mankai-crm' ),
		'recap'   => __( 'The last 12 months in one line', 'mankai-crm' ),
	);
}

/**
 * "From your payments and expenses · Open Payments", with the latest payment under it.
 *
 * @param array<string,mixed> $summary From mankai_portal_money_review_summary().
 * @return array<string,mixed> From mankai_portal_deck_source().
 */
function mankai_portal_money_review_source( array $summary ) {
	$sub  = '';
	$last = $summary['last'];
	if ( is_array( $last ) ) {
		$sub = '' !== (string) $last['client_name']
			/* translators: 1: amount, 2: client name, 3: date */
			? sprintf( __( 'Latest payment: %1$s from %2$s, %3$s', 'mankai-crm' ), mankai_portal_money_review_money( (float) $last['net'], (string) $last['cur'] ), (string) $last['client_name'], mankai_portal_deck_day( (string) $last['date'], 'M j' ) )
			/* translators: 1: amount, 2: date */
			: sprintf( __( 'Latest payment: %1$s, %2$s', 'mankai-crm' ), mankai_portal_money_review_money( (float) $last['net'], (string) $last['cur'] ), mankai_portal_deck_day( (string) $last['date'], 'M j' ) );
	}
	$url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'payment-records' ) : admin_url( 'admin.php?page=mankai&route=payment-records' );
	return mankai_portal_deck_source( __( 'From your payments and expenses', 'mankai-crm' ), __( 'Open Payments', 'mankai-crm' ), $url, $sub );
}

/**
 * Download PDF report / Export CSV, hidden while there is nothing to report.
 * Both stay links to the report handler (reports.php).
 *
 * @param int                 $days    Range.
 * @param array<string,mixed> $summary From mankai_portal_money_review_summary().
 * @return array{shown:bool,links:array<int,array<string,string>>}
 */
function mankai_portal_money_review_downloads( $days, array $summary ) {
	return array(
		'shown' => mankai_portal_money_review_has_numbers( $summary ),
		'links' => array(
			array(
				'key'   => 'pdf',
				'label' => __( 'Download PDF report', 'mankai-crm' ),
				'url'   => mankai_portal_money_review_report_url( 'review', 'pdf', (string) $days ),
				'icon'  => 'download',
			),
			array(
				'key'   => 'csv',
				'label' => __( 'Export CSV', 'mankai-crm' ),
				'url'   => mankai_portal_money_review_report_url( 'review', 'csv', (string) $days ),
				'icon'  => 'table',
			),
		),
	);
}

/**
 * Whether a range has anything to show.
 *
 * @param array<string,mixed> $summary From mankai_portal_money_review_summary().
 * @return bool
 */
function mankai_portal_money_review_has_numbers( array $summary ) {
	return $summary['in']['count'] > 0 || $summary['out']['count'] > 0 || $summary['owed']['count'] > 0;
}

/**
 * Everything under the header: a note, or the slides.
 *
 * @param array<string,mixed> $summary From mankai_portal_money_review_summary().
 * @return void
 */
function mankai_portal_money_review_render_slides( array $summary ) {
	if ( ! mankai_portal_money_review_has_numbers( $summary ) ) {
		mankai_portal_deck_note( __( 'Nothing to review yet', 'mankai-crm' ), __( 'Once payments come in and expenses go down, this page shows where your money comes from and where it goes.', 'mankai-crm' ) );
		mankai_portal_deck_slide( 1, __( 'Reports to keep', 'mankai-crm' ), 'mankai_portal_money_review_render_reports', $summary );
		return;
	}
	$n      = 0;
	$slides = array(
		array( __( 'Money in', 'mankai-crm' ), 'mankai_portal_money_review_render_in', true ),
		array( __( 'In and out', 'mankai-crm' ), 'mankai_portal_money_review_render_in_out', true ),
		array( __( "What's selling", 'mankai-crm' ), 'mankai_portal_money_review_render_selling', ! empty( $summary['types'] ) ),
		array( __( "Who's paying", 'mankai-crm' ), 'mankai_portal_money_review_render_clients', ! empty( $summary['clients'] ) ),
		array( __( 'How clients pay', 'mankai-crm' ), 'mankai_portal_money_review_render_methods', ! empty( $summary['methods'] ) ),
		array( __( 'Still to come in', 'mankai-crm' ), 'mankai_portal_money_review_render_owed', true ),
		array( __( 'Discounts and gift cards', 'mankai-crm' ), 'mankai_portal_money_review_render_credit', ! empty( $summary['coupons'] ) || $summary['gift']['sold'] > 0 || $summary['gift']['redeemed'] > 0 || $summary['gift']['balance'] > 0 ),
		array( empty( $summary['funnel']['visitors'] ) ? __( 'From inquiry to booking', 'mankai-crm' ) : __( 'From visit to booking', 'mankai-crm' ), 'mankai_portal_money_review_render_funnel', $summary['funnel']['inquiries'] > 0 || ! empty( $summary['funnel']['visitors'] ) ),
		array( __( 'Reports to keep', 'mankai-crm' ), 'mankai_portal_money_review_render_reports', true ),
	);
	foreach ( $slides as $slide ) {
		if ( $slide[2] ) {
			mankai_portal_deck_slide( ++$n, $slide[0], $slide[1], $summary );
		}
	}
	mankai_portal_money_review_render_finale( $summary );
}

/**
 * AJAX: the slides, header words and download links for another range.
 *
 * @return void
 */
function mankai_portal_money_review_ajax_range() {
	check_ajax_referer( 'mankai_portal_money_review', 'nonce' );
	if ( ! mankai_portal_money_review_can_view() ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to view this page.', 'mankai-crm' ) ), 403 );
	}
	$days = mankai_portal_money_review_requested_days( isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 0 );
	wp_send_json_success( mankai_portal_deck_range_answer( mankai_portal_money_review_deck( $days ) ) );
}
add_action( 'wp_ajax_mankai_portal_money_review_range', 'mankai_portal_money_review_ajax_range' );
