<?php
/**
 * Settings > Booking > Booking page: the "Marketing emails" card, where staff turn the marketing box on the contact
 * and booking forms on (consent-box.php) and change its words. The page asks for cards through the
 * mankai_admin_portal_settings_booking_card_nodes filter (src/shell/settings-pages/booking-page.php): the PHP page
 * prints the nodes and the browser-drawn page draws the same ones. The fields post with the page's form under
 * cps[consent_box] and are saved on mankai_admin_portal_settings_booking_page_saved, after the page's handler checked
 * the nonce and manage_options.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_settings_booking_card_nodes', 'mankai_consent_box_settings_card_nodes' );
add_action( 'mankai_admin_portal_settings_booking_page_saved', 'mankai_consent_box_settings_save_posted' );

/**
 * Filter mankai_admin_portal_settings_booking_card_nodes: the "Marketing emails" card.
 *
 * @param mixed $cards Nodes the page has so far.
 * @return array<int,array<string,mixed>>
 */
function mankai_consent_box_settings_card_nodes( $cards ) {
	$cards    = is_array( $cards ) ? $cards : array();
	$settings = mankai_consent_box_settings();
	$cards[]  = mankai_settings_n_card(
		'cps-sec-booking-marketing-emails',
		__( 'Marketing emails', 'mankai-crm' ),
		array(
			'desc' => __( 'A box on your contact and booking forms that lets people ask for your news and offers by email. It is never ticked for anyone.', 'mankai-crm' ),
			'icon' => 'mail',
			'tone' => 'amber',
		),
		array_merge(
			array(
				mankai_settings_n_switch_row(
					'cps[consent_box][enabled]',
					$settings['enabled'],
					__( 'Show the box', 'mankai-crm' ),
					__( 'It goes after the last field, just above the button.', 'mankai-crm' ),
					array( 'id' => 'cps-bk-consent-enabled' )
				),
				mankai_settings_n_switch_row(
					'cps[consent_box][forms][inquiry]',
					$settings['forms']['inquiry'],
					__( 'On the contact form', 'mankai-crm' ),
					'',
					array( 'id' => 'cps-bk-consent-inquiry' )
				),
				mankai_settings_n_switch_row(
					'cps[consent_box][forms][booking]',
					$settings['forms']['booking'],
					__( 'On the booking form', 'mankai-crm' ),
					'',
					array( 'id' => 'cps-bk-consent-booking' )
				),
			),
			mankai_consent_box_settings_word_rows( $settings )
		)
	);
	return $cards;
}

/**
 * The card's rows for the words: the box's label, the opt-out notice's switch and the notice.
 *
 * @param array<string,mixed> $settings mankai_consent_box_settings().
 * @return array<int,array<string,mixed>>
 */
function mankai_consent_box_settings_word_rows( array $settings ) {
	return array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Words next to the box', 'mankai-crm' ),
				'hint'  => __( 'Leave it empty to use the words shown here.', 'mankai-crm' ),
				'for'   => 'cps-bk-consent-label',
				'stack' => true,
				'tag'   => __( 'Optional', 'mankai-crm' ),
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => 'cps-bk-consent-label',
						'name'        => 'cps[consent_box][label]',
						'value'       => $settings['label'],
						'placeholder' => mankai_consent_box_stock_label(),
						'attrs'       => array( 'aria-describedby' => 'cps-bk-consent-label-hint' ),
					)
				),
			)
		),
		mankai_settings_n_switch_row(
			'cps[consent_box][show_notice]',
			$settings['show_notice'],
			__( 'Show an opt-out notice under the box', 'mankai-crm' ),
			__( 'In the UK and the EU, emailing past clients and people who asked about your work without a ticked box needs this notice where they gave their address.', 'mankai-crm' ),
			array( 'id' => 'cps-bk-consent-notice-on' )
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Opt-out notice', 'mankai-crm' ),
				'hint'  => __( 'Leave it empty to use the words shown here.', 'mankai-crm' ),
				'for'   => 'cps-bk-consent-notice',
				'stack' => true,
				'tag'   => __( 'Optional', 'mankai-crm' ),
			),
			array(
				mankai_settings_n_input(
					array(
						'type'        => 'textarea',
						'id'          => 'cps-bk-consent-notice',
						'name'        => 'cps[consent_box][notice]',
						'value'       => $settings['notice'],
						'placeholder' => mankai_consent_box_stock_notice(),
						'rows'        => 2,
						'attrs'       => array( 'aria-describedby' => 'cps-bk-consent-notice-hint' ),
					)
				),
			)
		),
	);
}

/**
 * Action mankai_admin_portal_settings_booking_page_saved: stores the card's fields when the page posted them.
 *
 * @param mixed $data Posted `cps` fields, unslashed.
 * @return void
 */
function mankai_consent_box_settings_save_posted( $data ) {
	$raw = is_array( $data ) && is_array( $data['consent_box'] ?? null ) ? $data['consent_box'] : null;
	if ( null === $raw ) {
		return;
	}
	$forms = is_array( $raw['forms'] ?? null ) ? $raw['forms'] : array();
	mankai_consent_box_save(
		array(
			'enabled'     => ! empty( $raw['enabled'] ),
			'label'       => (string) ( $raw['label'] ?? '' ),
			'notice'      => (string) ( $raw['notice'] ?? '' ),
			'show_notice' => ! empty( $raw['show_notice'] ),
			'forms'       => array(
				'inquiry' => ! empty( $forms['inquiry'] ),
				'booking' => ! empty( $forms['booking'] ),
			),
		)
	);
}
