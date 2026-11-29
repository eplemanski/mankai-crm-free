<?php
/**
 * Settings > Booking > Booking page, built as nodes (settings-nodes.php): the PHP page prints them, and the
 * browser-drawn page draws the same list. The cards a module adds (an add-on's "Online changes" card) arrive as nodes
 * through the mankai_admin_portal_settings_booking_card_nodes filter; their `cps[...]` fields post with the page's
 * form and are saved on mankai_admin_portal_settings_booking_page_saved. What a callback still on the old
 * mankai_admin_portal_settings_booking_cards action prints comes after them, as a server-made piece.
 *
 * Availability and Golden hour are booking.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking page: what it says, and where clients go after booking.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_booking_page() {
	mankai_settings_print( mankai_admin_portal_settings_booking_page_nodes() );
}

/**
 * Booking page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_booking_page_nodes() {
	$pf      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$booking = is_array( $pf['booking'] ?? null ) ? $pf['booking'] : array();
	$title   = function_exists( 'mankai_fb_booking_services_title' ) ? mankai_fb_booking_services_title() : sanitize_text_field( (string) ( $booking['services_title'] ?? '' ) );
	$intro   = function_exists( 'mankai_fb_booking_services_intro' ) ? mankai_fb_booking_services_intro() : sanitize_textarea_field( (string) ( $booking['services_intro'] ?? '' ) );
	$slug    = sanitize_title( (string) ( $booking['base_slug'] ?? 'book' ) );
	$url     = home_url( '/' . ( '' !== $slug ? $slug : 'book' ) . '/' );

	$nodes = array(
		mankai_settings_n_card(
			'cps-sec-booking-page',
			__( 'Booking page', 'mankai-crm' ),
			array(
				'desc' => __( 'The page where clients pick a session type and book it.', 'mankai-crm' ),
				'icon' => 'calendar',
				'tone' => 'amber',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Heading', 'mankai-crm' ),
						'hint'  => __( 'Shown above your session types.', 'mankai-crm' ),
						'for'   => 'cps-bk-svc-title',
						'stack' => true,
					),
					array(
						mankai_settings_n_input(
							array(
								'id'          => 'cps-bk-svc-title',
								'name'        => 'cps[booking][services_title]',
								'value'       => $title,
								'placeholder' => __( 'Book a session', 'mankai-crm' ),
								'attrs'       => array( 'aria-describedby' => 'cps-bk-svc-title-hint' ),
							)
						),
					)
				),
				mankai_settings_n_row(
					array(
						'label' => __( 'Intro', 'mankai-crm' ),
						'hint'  => __( 'A line or two under the heading.', 'mankai-crm' ),
						'for'   => 'cps-bk-svc-intro',
						'stack' => true,
						'tag'   => __( 'Optional', 'mankai-crm' ),
					),
					array(
						mankai_settings_n_input(
							array(
								'type'        => 'textarea',
								'id'          => 'cps-bk-svc-intro',
								'name'        => 'cps[booking][services_intro]',
								'value'       => $intro,
								'placeholder' => __( 'Pick the session that fits, then choose a day and time that works for you.', 'mankai-crm' ),
								'rows'        => 2,
								'attrs'       => array( 'aria-describedby' => 'cps-bk-svc-intro-hint' ),
							)
						),
					)
				),
			),
			array(
				mankai_settings_n_el(
					'a',
					array(
						'class'  => 'crm-btn crm-btn--secondary crm-btn--sm',
						'href'   => esc_url_raw( $url ),
						'target' => '_blank',
						'rel'    => 'noopener',
					),
					array( __( 'View page', 'mankai-crm' ) )
				),
			)
		),
		mankai_admin_portal_settings_booking_after_node( $booking ),
	);
	/**
	 * More cards on the Booking page (an add-on's "Online changes" card), as nodes (settings-nodes.php). Their `cps[...]`
	 * fields post with the page's form; read them on mankai_admin_portal_settings_booking_page_saved.
	 *
	 * @param array<int,array<string,mixed>> $cards Nodes, empty without a module.
	 */
	$cards = apply_filters( 'mankai_admin_portal_settings_booking_card_nodes', array() );
	return array_merge(
		$nodes,
		is_array( $cards ) ? array_values( $cards ) : array(),
		mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_booking_cards' )
	);
}

/**
 * Booking page: where clients go after booking.
 *
 * @param array<string,mixed> $booking The foundation settings' booking group.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_booking_after_node( array $booking ) {
	return mankai_settings_n_card(
		'cps-sec-booking-after',
		__( 'After booking', 'mankai-crm' ),
		array(
			'desc' => __( 'What clients see once they’ve booked.', 'mankai-crm' ),
			'icon' => 'check',
			'tone' => 'amber',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Send clients to', 'mankai-crm' ),
					'hint'  => __( 'A thank-you page on your site. Leave it empty to show the confirmation on the booking page.', 'mankai-crm' ),
					'for'   => 'cps-bk-redirect',
					'stack' => true,
					'tag'   => __( 'Optional', 'mankai-crm' ),
				),
				array(
					mankai_settings_n_input(
						array(
							'type'        => 'url',
							'id'          => 'cps-bk-redirect',
							'name'        => 'cps[booking][default_redirect]',
							'value'       => esc_url( (string) ( $booking['default_redirect'] ?? '' ) ),
							'placeholder' => home_url( '/thank-you/' ),
							'attrs'       => array( 'aria-describedby' => 'cps-bk-redirect-hint' ),
						)
					),
				)
			),
		)
	);
}
