<?php
/**
 * Koko Analytics for the setup wizard's add-on step: why it matters, where it
 * stands on this site, and the one link that moves it along (once it counts,
 * that link is the cookie setting, while it still sets one). Its state and
 * links are providers.php's; its Integrations card is settings-card.php.
 *
 * Loaded by the setup wizard (features/setup-wizard/addons.php).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Koko Analytics as a wizard add-on.
 *
 * @return array<string,mixed> Add-on for mankai_portal_setup_wizard_addons().
 */
function mankai_portal_analytics_koko_addon() {
	$state = mankai_portal_analytics_koko_state();
	$cta   = mankai_portal_analytics_install_cta( $state );
	if ( 'active' === $state ) {
		$cta = mankai_portal_analytics_koko_cookieless() ? null : array(
			'label' => __( 'Tracking settings', 'mankai-crm' ),
			'url'   => mankai_portal_analytics_koko_settings_url(),
		);
	}

	return array_merge(
		array(
			'id'      => 'koko-analytics',
			'name'    => 'Koko Analytics',
			'mark'    => trailingslashit( MANKAI_PORTAL_URL ) . 'assets/img/integrations/koko-analytics.svg',
			'needed'  => 'active' !== $state,
			'cta'     => $cta,
			'step'    => array(
				'title' => __( 'Website visitors', 'mankai-crm' ),
				'sub'   => __( 'Koko Analytics add-on', 'mankai-crm' ),
				'icon'  => 'chart',
			),
			'title'   => __( 'See who visits your website', 'mankai-crm' ),
			'lead'    => __( 'Koko Analytics, a free plugin, counts the people who visit your site. Mankai shows the numbers on your Overview.', 'mankai-crm' ),
			'reasons' => array(
				array( 'chart', 'teal', __( 'Know what brings people in', 'mankai-crm' ), __( 'See whether visitors find you through Instagram, Google or Pinterest, so you know where your effort pays off.', 'mankai-crm' ) ),
				array( 'calendar', 'blue', __( 'Visits that turn into bookings', 'mankai-crm' ), __( 'Mankai sets your booking page visits beside the bookings you get, so you can tell if the page is doing its job.', 'mankai-crm' ) ),
				array( 'shield', 'green', __( 'Private by design', 'mankai-crm' ), __( 'Every number stays on your own site, and it can count visits without cookies, so you need no cookie banner.', 'mankai-crm' ) ),
			),
			'next'    => array(
				__( 'Install and activate Koko Analytics. It starts counting right away, with nothing to connect.', 'mankai-crm' ),
				__( 'Your visitor numbers show up on the Overview and on the Analytics page as visits come in.', 'mankai-crm' ),
				__( 'To skip the cookie banner, pick Cookieless in its tracking settings.', 'mankai-crm' ),
			),
		),
		mankai_portal_analytics_koko_addon_state_words( $state )
	);
}

/**
 * The words that change with Koko's state on the wizard's add-on step.
 *
 * @param string $state From mankai_portal_analytics_koko_state().
 * @return array{status:string,tone:string,note:string}
 */
function mankai_portal_analytics_koko_addon_state_words( $state ) {
	if ( 'active' === $state ) {
		return array(
			'status' => __( 'Counting visits', 'mankai-crm' ),
			'tone'   => 'on',
			'note'   => mankai_portal_analytics_koko_cookieless()
				? __( 'It’s counting your visitors without cookies, so your site needs no cookie banner. The numbers are on your Overview.', 'mankai-crm' )
				: __( 'It’s counting your visitors, and it sets a cookie right now. Pick Cookieless in its tracking settings and your site needs no cookie banner.', 'mankai-crm' ),
		);
	}
	if ( 'outdated' === $state ) {
		return array(
			'status' => __( 'Needs an update', 'mankai-crm' ),
			'tone'   => 'warn',
			/* translators: %s: minimum Koko Analytics version. */
			'note'   => sprintf( __( 'It’s installed, but Mankai reads version %s or newer. Update it on the Plugins screen, which opens in a new tab.', 'mankai-crm' ), MANKAI_PORTAL_ANALYTICS_KOKO_MIN_VERSION ),
		);
	}
	if ( 'inactive' === $state ) {
		return array(
			'status' => __( 'Switched off', 'mankai-crm' ),
			'tone'   => 'warn',
			'note'   => __( 'It’s installed. Turn it on in the Plugins screen, which opens in a new tab, and visits start counting.', 'mankai-crm' ),
		);
	}

	$note  = current_user_can( 'install_plugins' )
		? __( 'Opens the WordPress plugin installer in a new tab. Install it, activate it, then come back here.', 'mankai-crm' )
		: __( 'Opens its WordPress.org page in a new tab. Ask whoever manages this site to install it.', 'mankai-crm' );
	$other = mankai_portal_analytics_other_active();
	if ( '' !== $other ) {
		/* translators: %s: another analytics plugin's name, e.g. Site Kit by Google. */
		$note .= ' ' . sprintf( __( '%s is active too. Mankai reads Koko Analytics only, and the two run fine side by side.', 'mankai-crm' ), $other );
	}
	return array(
		'status' => __( 'Not installed', 'mankai-crm' ),
		'tone'   => 'off',
		'note'   => $note,
	);
}
