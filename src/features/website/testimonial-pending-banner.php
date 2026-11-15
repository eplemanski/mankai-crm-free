<?php
/**
 * The Testimonials list's pending-review banner: how many testimonials wait for approval, in the words the list
 * prints, and the address that shows them. The PHP list prints it as HTML; the browser-drawn list draws the same
 * parts (src/app/resources/website-lists-testimonials.php).
 *
 * Loaded from testimonials.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the banner says, or null when no testimonial waits.
 *
 * @return array{count:int,text:string,link_label:string,link_url:string}|null
 */
function mankai_website_testimonial_pending_banner_parts() {
	$count = mankai_testimonial_incentive_pending_count();
	if ( $count < 1 ) {
		return null;
	}
	return array(
		'count'      => $count,
		'text'       => sprintf(
			/* translators: %d: pending testimonial count */
			_n( '%d testimonial pending review', '%d testimonials pending review', $count, 'mankai-crm' ),
			$count
		),
		'link_label' => __( 'Show pending', 'mankai-crm' ),
		'link_url'   => function_exists( 'mankai_website_testimonials_url' )
			? mankai_website_testimonials_url( array( 'cp_filter_status' => 'pending' ) )
			: '',
	);
}
