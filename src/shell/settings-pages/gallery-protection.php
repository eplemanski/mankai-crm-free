<?php
/**
 * Settings > Gallery > Image protection: the watermark (a live preview on a sample photo, with its image, position,
 * opacity and size), copy protection, and when galleries close. Built as nodes (settings-nodes.php): the PHP page
 * prints them, and the browser-drawn page draws the same list. The preview is assets/js/settings-watermark.js and
 * the image picker settings.js; "Apply package access" is assets/js/gallery-expiry.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image protection page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_gallery_protection() {
	$nodes = mankai_admin_portal_settings_gallery_protection_nodes();
	mankai_settings_print( array( $nodes[0] ) );
	mankai_admin_portal_settings_print_watermark_script();
	mankai_settings_print( array_slice( $nodes, 1 ) );
	if ( mankai_admin_portal_settings_gallery_backfill_count() > 0 ) {
		mankai_admin_portal_settings_print_gallery_expiry_script();
	}
}

/**
 * Image protection page, as nodes: the watermark, copy protection, then when galleries close.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_gallery_protection_nodes() {
	$wm = function_exists( 'mankai_portal_get_watermark_settings' ) ? mankai_portal_get_watermark_settings() : get_option( 'mankai_portal_watermark_settings', array() );
	$wm = is_array( $wm ) ? $wm : array();

	$legacy = get_option( 'mankai_portal_foundation', array() );
	$legacy = is_array( $legacy ) ? $legacy : array();
	return array(
		mankai_admin_portal_settings_watermark_node( $wm ),
		mankai_settings_n_card(
			'cps-sec-gal-protection',
			__( 'Copy protection', 'mankai-crm' ),
			array(
				'desc' => __( 'Makes casual saving of gallery photos harder. No website can stop screenshots or a determined person, and you are never blocked.', 'mankai-crm' ),
				'icon' => 'shield',
				'tone' => 'rose',
			),
			array(
				mankai_settings_n_switch_row(
					'cps[gal_protect]',
					! empty( $legacy['gallery_global_protection'] ?? '1' ),
					__( 'Block right-click and dragging', 'mankai-crm' ),
					__( 'Stops right-click, long-press and drag saving and printing of gallery photos. Downloads you allow still work.', 'mankai-crm' ),
					array( 'id' => 'cps-gal-protect' )
				),
				mankai_settings_n_switch_row(
					'cps[gal_devtools]',
					! empty( $legacy['gallery_devtools_protection'] ?? '1' ),
					__( 'Block saving shortcuts', 'mankai-crm' ),
					__( 'Also blocks the shortcuts for saving the page, viewing its source and opening developer tools, and blurs photos when the screenshot key is pressed.', 'mankai-crm' ),
					array( 'id' => 'cps-gal-devtools' )
				),
			)
		),
		mankai_admin_portal_settings_gallery_expiry_node(),
	);
}

/**
 * Delivered galleries with no closing date whose package sets one.
 *
 * @return int
 */
function mankai_admin_portal_settings_gallery_backfill_count() {
	return function_exists( 'mankai_portal_gallery_expiry_backfill_count' ) ? (int) mankai_portal_gallery_expiry_backfill_count() : 0;
}

/**
 * When galleries close: what a gallery shows after its closing date (option mankai_portal_gallery_expired_mode),
 * the reminders, and, for galleries delivered before closing dates were set on delivery, "Apply package access"
 * (src/features/galleries/expiry-backfill.php).
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_gallery_expiry_node() {
	$mode  = function_exists( 'mankai_portal_gallery_expired_mode' ) ? mankai_portal_gallery_expired_mode() : 'closed';
	$count = mankai_admin_portal_settings_gallery_backfill_count();
	$rows  = array(
		mankai_settings_n_row(
			array(
				'label' => __( 'After the closing date', 'mankai-crm' ),
				'stack' => true,
			),
			array(
				mankai_settings_n_options(
					'cps[gallery_expired_mode]',
					$mode,
					array(
						'closed'    => array(
							'title' => _x( 'Closed', 'expired gallery mode: the page is closed', 'mankai-crm' ),
							'desc'  => __( 'Clients see a closed page and can ask you for more time. The photos stay in your storage.', 'mankai-crm' ),
						),
						'view_only' => array(
							'title' => __( 'View only', 'mankai-crm' ),
							'desc'  => __( 'Clients can still look through their photos, but can’t download, pick or order prints.', 'mankai-crm' ),
						),
					),
					array(
						'id'    => 'cps-gal-expired-mode',
						'label' => __( 'After the closing date', 'mankai-crm' ),
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Reminders', 'mankai-crm' ),
				'hint'  => __( 'Clients get an email 7 days and 1 day before their gallery closes. Change or turn off that email in Emails.', 'mankai-crm' ),
			),
			array(
				mankai_settings_n_el(
					'a',
					array(
						'class' => 'crm-btn crm-btn--secondary crm-btn--sm',
						'href'  => esc_url_raw( mankai_admin_portal_url( 'email-customizer' ) ),
					),
					array( __( 'Open Emails', 'mankai-crm' ) )
				),
			)
		),
	);
	if ( $count > 0 ) {
		$rows[] = mankai_admin_portal_settings_gallery_backfill_node( $count );
	}
	return mankai_settings_n_card(
		'cps-sec-gallery-expiry',
		__( 'When galleries close', 'mankai-crm' ),
		array(
			'desc' => __( 'Each gallery closes after the date in its Access panel. Delivering a gallery sets that date from its session’s package.', 'mankai-crm' ),
			'icon' => 'clock',
			'tone' => 'rose',
		),
		$rows
	);
}

/**
 * "Apply package access to N delivered galleries" (assets/js/gallery-expiry.js runs it, after a confirmation that
 * says how many and that closing reminders follow within hours).
 *
 * @param int $count Delivered galleries with no closing date whose package sets one.
 * @return array<string,mixed> The row.
 */
function mankai_admin_portal_settings_gallery_backfill_node( $count ) {
	/* translators: %d: number of delivered galleries */
	$confirm = sprintf( _n( 'This gives %d delivered gallery the closing date its package promised. If its time is up, or nearly, it gets a week from today, and its client gets a closing reminder email within a few hours.', 'This gives %d delivered galleries the closing date their package promised. Any whose time is up, or nearly, get a week from today, and their clients get a closing reminder email within a few hours.', $count, 'mankai-crm' ), $count );
	return mankai_settings_n_row(
		array(
			'label' => __( 'Galleries delivered before', 'mankai-crm' ),
			'hint'  => __( 'Give each one the closing date its package promised, counted from its delivery. Any whose time is up, or nearly, get a week from today, and those clients get the closing reminder within a few hours.', 'mankai-crm' ),
			'for'   => 'cps-gal-expiry-backfill',
		),
		array(
			mankai_settings_n_el(
				'span',
				array(
					'id'        => 'cps-gal-expiry-backfill-msg',
					'class'     => 'cps-field-status',
					'aria-live' => 'polite',
				)
			),
			mankai_settings_n_el(
				'button',
				array(
					'type'                       => 'button',
					'id'                         => 'cps-gal-expiry-backfill',
					'class'                      => 'crm-btn crm-btn--secondary crm-btn--sm',
					'data-cp-gexp-backfill'      => true,
					'data-cp-gexp-confirm'       => $confirm,
					'data-cp-gexp-confirm-title' => __( 'Apply package access?', 'mankai-crm' ),
					'data-cp-gexp-confirm-label' => __( 'Apply', 'mankai-crm' ),
				),
				/* translators: %d: number of delivered galleries */
				array( sprintf( _n( 'Apply package access to %d delivered gallery', 'Apply package access to %d delivered galleries', $count, 'mankai-crm' ), $count ) )
			),
		)
	);
}
