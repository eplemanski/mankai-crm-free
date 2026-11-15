<?php
/**
 * Settings > Testimonials > Google review: the Google review link and when the review request email goes, built as
 * nodes (src/shell/settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same list.
 * Saved by the `testimonials` step of src/shell/settings-save.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings > Testimonials > Google review.
 *
 * @return void
 */
function mankai_website_render_testimonial_google_review_settings_tab() {
	mankai_settings_print( mankai_website_testimonial_google_review_nodes() );
}

/**
 * Google review page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_website_testimonial_google_review_nodes() {
	$s = mankai_testimonial_incentive_settings();

	return array(
		mankai_settings_n_card(
			'cps-sec-tm-google',
			__( 'Google review', 'mankai-crm' ),
			array(
				'desc' => __( 'Invite happy clients to review you on Google too. The link shows on their session page after the shoot. It isn’t part of the thank-you reward.', 'mankai-crm' ),
				'icon' => 'star',
				'tone' => 'amber',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Your Google review link', 'mankai-crm' ),
						'hint'  => __( 'In your Google Business Profile, choose “Ask for reviews” and copy the link. Leave it empty to hide the invite.', 'mankai-crm' ),
						'for'   => 'cps-tm-inc-google',
						'stack' => true,
						'tag'   => __( 'Optional', 'mankai-crm' ),
					),
					array(
						mankai_settings_n_input(
							array(
								'type'        => 'url',
								'id'          => 'cps-tm-inc-google',
								'name'        => 'cps[tm_inc][google_review_url]',
								'value'       => (string) $s['google_review_url'],
								'placeholder' => 'https://g.page/r/…',
								'attrs'       => array( 'aria-describedby' => 'cps-tm-inc-google-hint' ),
							)
						),
					)
				),
			)
		),
		mankai_website_testimonial_review_email_node( $s ),
	);
}

/**
 * The review request email's send day (src/features/website/review-request.php).
 *
 * @param array<string,mixed> $s Incentive settings.
 * @return array<string,mixed> The card.
 */
function mankai_website_testimonial_review_email_node( array $s ) {
	return mankai_settings_n_card(
		'cps-sec-tm-review-email',
		__( 'Review request email', 'mankai-crm' ),
		array(
			'desc' => __( 'After a gallery is delivered, the client gets one email asking for a review. Its button opens the review form on their session page, or your Google review link when you don’t offer a reward. Clients who already reviewed don’t get it.', 'mankai-crm' ),
			'icon' => 'send',
			'tone' => 'amber',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'When to send it', 'mankai-crm' ),
					'hint'  => __( 'Between 1 and 60 days. A request more than 30 days late is skipped.', 'mankai-crm' ),
					'for'   => 'cps-tm-inc-review-days',
				),
				array(
					mankai_settings_n_input(
						array(
							'type'        => 'number',
							'id'          => 'cps-tm-inc-review-days',
							'name'        => 'cps[tm_inc][review_email_days]',
							'value'       => (string) $s['review_email_days'],
							'placeholder' => '7',
							'suffix'      => __( 'days after delivery', 'mankai-crm' ),
							'size'        => 'medium', // The number and its unit, like Billing & Tax's "days after issue".
							'attrs'       => array(
								'min'              => 1,
								'max'              => 60,
								'step'             => 1,
								'aria-describedby' => 'cps-tm-inc-review-days-hint',
							),
						)
					),
				)
			),
		)
	);
}
