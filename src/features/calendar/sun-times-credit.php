<?php
/**
 * The credit link sunrise-sunset.org's terms ask for wherever its sun times are shown
 * (the calendar's golden hour card and the session page's golden hour row; the public
 * booking page shows golden hour labels, not times). The times themselves come from
 * mankai_cal_fetch_sunrise_sunset_results() in features/calendar/domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Times by sunrise-sunset.org" link as data: its words, its address and its class.
 *
 * @param string $extra_class Extra CSS class for the surface that prints it (the page's own styling hook).
 * @return array{text:string,href:string,class:string}
 */
function mankai_cal_sun_times_credit_data( $extra_class = '' ) {
	return array(
		'text'  => __( 'Times by sunrise-sunset.org', 'mankai-crm' ),
		'href'  => 'https://sunrise-sunset.org/',
		'class' => trim( 'cp-sun-times-credit ' . $extra_class ),
	);
}

/**
 * The "Times by sunrise-sunset.org" link, as escaped HTML.
 *
 * @param string $extra_class Extra CSS class for the surface that prints it (the page's own styling hook).
 * @return string An <a> that opens sunrise-sunset.org in a new tab.
 */
function mankai_cal_sun_times_credit_link( $extra_class = '' ) {
	$credit = mankai_cal_sun_times_credit_data( $extra_class );
	return sprintf(
		'<a class="%1$s" href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
		esc_attr( $credit['class'] ),
		esc_url( $credit['href'] ),
		esc_html( $credit['text'] )
	);
}

/**
 * The note under the calendar's golden hour card, as escaped HTML: where the times come from, then the credit link.
 * The calendar script prints it as is.
 *
 * @return string
 */
function mankai_cal_golden_hour_note_html() {
	return esc_html__( 'Times use your studio or home coordinates and your site timezone.', 'mankai-crm' ) . ' ' . mankai_cal_sun_times_credit_link( 'cp-cal-gh-modal__credit' );
}
