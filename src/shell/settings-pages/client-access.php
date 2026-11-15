<?php
/**
 * Settings > Client Access: Client portal, Login page, and Links & embeds.
 *
 * Client portal decides who gets an account and what its menu shows; Login
 * page designs the sign-in screen (its on/off switch sits in the command bar);
 * Links & embeds holds every public address and embed code, each with Copy.
 *
 * Client portal and Links & embeds are built as nodes (settings-nodes.php): the PHP page prints them, and the
 * browser-drawn page draws the same list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client portal page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_portal() {
	mankai_settings_print( mankai_admin_portal_settings_portal_nodes() );
}

/**
 * Client portal page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_portal_nodes() {
	$pf        = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell     = is_array( $pf['shell'] ?? null ) ? $pf['shell'] : array();
	$login_cfg = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	$slug      = sanitize_title( (string) ( $pf['routing']['base_slug'] ?? 'account' ) );
	$portal    = home_url( '/' . ( '' !== $slug ? $slug : 'account' ) . '/' );

	return array(
		mankai_settings_n_card(
			'cps-sec-portal-address',
			__( 'Your client portal', 'mankai-crm' ),
			array(
				'desc' => __( 'Where clients sign in to see their sessions, invoices, galleries and messages.', 'mankai-crm' ),
				'icon' => 'users',
				'tone' => 'violet',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Portal address', 'mankai-crm' ),
						'hint'  => __( 'Change it on Links & embeds.', 'mankai-crm' ),
						'for'   => 'cps-portal-address',
						'stack' => true,
					),
					array(
						mankai_settings_n_copy(
							array(
								'id'          => 'cps-portal-address',
								'value'       => $portal,
								'describedby' => 'cps-portal-address-hint',
							)
						),
					)
				),
			)
		),
		mankai_settings_n_card(
			'cps-sec-portal-accounts',
			__( 'Client accounts', 'mankai-crm' ),
			array(
				'desc' => __( 'Who can get into the portal.', 'mankai-crm' ),
				'icon' => 'lock',
				'tone' => 'violet',
			),
			array(
				mankai_settings_n_el(
					'input',
					array(
						'type'  => 'hidden',
						'name'  => 'cps[login_registration_present]',
						'value' => '1',
					)
				),
				mankai_settings_n_switch_row(
					'cps[login_registration]',
					! empty( $login_cfg['registration_enabled'] ),
					__( 'Let clients create their own account', 'mankai-crm' ),
					__( 'Adds “Create an account” to your login page. When it’s off, only you can add clients, and they get an email to set their password.', 'mankai-crm' ),
					array( 'id' => 'cps-login-registration' )
				),
			)
		),
		mankai_settings_n_card(
			'cps-sec-portal-prefs',
			__( 'Portal menu', 'mankai-crm' ),
			array(
				'desc' => __( 'What clients see in the portal’s menu.', 'mankai-crm' ),
				'icon' => 'menu',
				'tone' => 'violet',
			),
			array(
				mankai_settings_n_switch_row(
					'cps[show_logout]',
					! empty( $shell['show_logout'] ?? 1 ),
					__( 'Show a Log out button', 'mankai-crm' ),
					__( 'Useful when clients share a computer.', 'mankai-crm' ),
					array( 'id' => 'cps-show-logout' )
				),
			)
		),
	);
}

/**
 * Links & embeds page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_links() {
	mankai_settings_print( mankai_admin_portal_settings_links_nodes() );
}

/**
 * Links & embeds page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_links_nodes() {
	$pf         = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$login_cfg  = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	$home       = home_url( '/' );
	$host       = preg_replace( '#^https?://#', '', $home );
	$portal     = sanitize_title( (string) ( $pf['routing']['base_slug'] ?? 'account' ) );
	$booking    = sanitize_title( (string) ( $pf['booking']['base_slug'] ?? 'book' ) );
	$login_slug = sanitize_title( (string) ( $login_cfg['login_slug'] ?? '' ) );

	$rows = array(
		array( 'cps-base-slug-r', 'cps[base_slug]', $portal, 'account', __( 'Client portal', 'mankai-crm' ), __( 'Where signed-in clients see their account.', 'mankai-crm' ) ),
		array( 'cps-login-slug', 'cps[login_slug]', $login_slug, 'access', __( 'Login page', 'mankai-crm' ), __( 'Where clients sign in. Leave it empty to use the standard WordPress login. It can’t be the same as the portal or booking address.', 'mankai-crm' ) ),
		array( 'cps-bk-slug', 'cps[booking][base_slug]', $booking, 'book', __( 'Booking page', 'mankai-crm' ), __( 'Built in, so there’s no WordPress page to create. Each session type’s own booking link is on Session types.', 'mankai-crm' ) ),
	);
	$body = array();
	foreach ( $rows as $row ) {
		$body[] = mankai_settings_n_row(
			array(
				'label' => $row[4],
				'hint'  => $row[5],
				'for'   => $row[0],
				'stack' => true,
			),
			array(
				mankai_settings_n_copy(
					array(
						'id'          => $row[0],
						'name'        => $row[1],
						'value'       => $row[2],
						'prefix'      => trailingslashit( $host ),
						'placeholder' => $row[3],
						'describedby' => $row[0] . '-hint',
						'template'    => trailingslashit( $home ) . '%s/',
					)
				),
			)
		);
	}
	return array(
		mankai_settings_n_card(
			'cps-sec-portal-url',
			__( 'Web addresses', 'mankai-crm' ),
			array(
				'desc' => __( 'The pages Mankai adds to your site. Put them in your website’s menu, or send them to clients.', 'mankai-crm' ),
				'icon' => 'link',
				'tone' => 'violet',
			),
			$body
		),
		mankai_admin_portal_settings_embeds_node(),
	);
}

/**
 * Embed codes: shortcodes that put Mankai forms on any page of the site.
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_embeds_node() {
	$embeds = array(
		array( 'booking', '[mankai_crm_booking_form]', __( 'Booking form', 'mankai-crm' ), __( 'Your booking form inside a page. Add form="your-session-type" to open one session type.', 'mankai-crm' ) ),
		array( 'contact', '[mankai_crm_contact_form]', __( 'Contact form', 'mankai-crm' ), __( 'An inquiry form. Each inquiry arrives as a new lead in Clients.', 'mankai-crm' ) ),
		array( 'gift-card', '[mankai_gift_card]', __( 'Gift cards', 'mankai-crm' ), __( 'Sells gift cards on the page. Buyers don’t need an account.', 'mankai-crm' ) ),
		array( 'testimonials', '[mankai_testimonials]', __( 'Testimonials', 'mankai-crm' ), __( 'Shows your published testimonials. Add layout="slider" for a carousel.', 'mankai-crm' ) ),
	);
	$body   = array();
	foreach ( $embeds as $embed ) {
		$id     = 'cps-embed-' . $embed[0];
		$body[] = mankai_settings_n_row(
			array(
				'label' => $embed[2],
				'hint'  => $embed[3],
				'for'   => $id,
				'stack' => true,
			),
			array(
				mankai_settings_n_copy(
					array(
						'id'          => $id,
						'value'       => $embed[1],
						'mono'        => true,
						'describedby' => $id . '-hint',
					)
				),
			)
		);
	}
	return mankai_settings_n_card(
		'cps-sec-booking-gc',
		__( 'Embeds', 'mankai-crm' ),
		array(
			'desc' => __( 'Paste a code into any page or post and the form shows up there.', 'mankai-crm' ),
			'icon' => 'code',
			'tone' => 'violet',
		),
		$body
	);
}
