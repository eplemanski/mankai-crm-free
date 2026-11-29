<?php
/**
 * FluentSMTP as an add-on: where it stands on this site, the one link that
 * moves it along (install, activate, connect), its card on Settings >
 * Integrations, and why the setup wizard recommends it. The CRM never installs
 * FluentSMTP or writes to it: every link opens WordPress's own installer or
 * FluentSMTP's own settings.
 *
 * Loaded by Settings > Integrations (shell/settings-pages/integrations.php),
 * Settings > Email delivery (fluent-card.php) and the setup wizard
 * (features/setup-wizard/addons.php).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_settings_integrations_card_nodes', 'mankai_comm_fluent_integrations_card_nodes', 5 );

/**
 * Where FluentSMTP stands on this site.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return string sending | other (another mail plugin sends) | idle (on, not set up) | inactive (installed, off) | missing.
 */
function mankai_comm_fluent_state( array $status ) {
	if ( 'plugin' === $status['mode'] ) {
		return 'fluent-smtp' === ( $status['plugin']['slug'] ?? '' ) ? 'sending' : 'other';
	}
	if ( in_array( 'fluent-smtp', mankai_mail_active_mail_plugins(), true ) ) {
		return 'idle';
	}
	return mankai_portal_plugin_installed( 'fluent-smtp/fluent-smtp.php' ) ? 'inactive' : 'missing';
}

/**
 * The link that moves FluentSMTP one step along, when this user may take it.
 *
 * @param string $state From mankai_comm_fluent_state().
 * @return array{label:string,url:string}|null Null when nothing is left to do, or this user can't do it.
 */
function mankai_comm_fluent_cta( $state ) {
	if ( 'idle' === $state ) {
		return array(
			'label' => __( 'Open FluentSMTP setup', 'mankai-crm' ),
			'url'   => mankai_mail_third_party_settings_url( 'fluent-smtp' ),
		);
	}
	if ( 'inactive' === $state && current_user_can( 'activate_plugins' ) ) {
		return array(
			'label' => __( 'Activate FluentSMTP', 'mankai-crm' ),
			'url'   => admin_url( 'plugins.php?s=FluentSMTP&plugin_status=all' ),
		);
	}
	if ( 'missing' === $state && current_user_can( 'install_plugins' ) ) {
		return array(
			'label' => __( 'Install FluentSMTP', 'mankai-crm' ),
			'url'   => admin_url( 'plugin-install.php?s=FluentSMTP&tab=search&type=term' ),
		);
	}
	return null;
}

/**
 * Settings > Email delivery: who sends, the test email, and the setup steps.
 *
 * @return string
 */
function mankai_comm_email_delivery_url() {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'comm-smtp' ) );
	}
	return admin_url( 'admin.php?page=mankai&route=settings&cps_tab=comm-smtp' );
}

/**
 * The first two setup steps, the same wherever they are listed.
 *
 * @return array<int,string>
 */
function mankai_comm_fluent_setup_steps() {
	return array(
		__( 'Install and activate FluentSMTP.', 'mankai-crm' ),
		__( 'In Settings > FluentSMTP, add a connection and pick your email service (Brevo, SendGrid, Amazon SES, Mailgun, Postmark, Gmail or Outlook). Paste the API key from that service, or sign in where it asks.', 'mankai-crm' ),
	);
}

/**
 * The email card on Settings > Integrations: FluentSMTP, or the mail plugin
 * that already sends (two mail plugins would fight over one send).
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return array<string,mixed> Card for mankai_admin_portal_settings_integration_link_card_node().
 */
function mankai_comm_fluent_integration_card( array $status ) {
	$state    = mankai_comm_fluent_state( $status );
	$cta      = mankai_comm_fluent_cta( $state );
	$delivery = mankai_comm_email_delivery_url();
	$short    = array(
		'missing'  => __( 'Install', 'mankai-crm' ),
		'inactive' => __( 'Activate', 'mankai-crm' ),
		'idle'     => __( 'Finish setup', 'mankai-crm' ),
	);
	$card     = array(
		'mark'    => trailingslashit( MANKAI_PORTAL_URL ) . 'assets/img/integrations/fluent-smtp.svg',
		'kind'    => __( 'Email', 'mankai-crm' ),
		'name'    => 'FluentSMTP',
		'tagline' => __( 'Free plugin that sends your invoices, reminders and replies through a real email service, so they reach the inbox.', 'mankai-crm' ),
		'status'  => __( 'Not set up', 'mankai-crm' ),
		'on'      => false,
		'button'  => array(
			'label' => __( 'How to set it up', 'mankai-crm' ),
			'url'   => $delivery,
		),
	);
	if ( $cta ) {
		// The name is on the card, so the button only says what it does.
		$card['button'] = array(
			'label' => $short[ $state ] ?? $cta['label'],
			'aria'  => $cta['label'],
			'url'   => $cta['url'],
		);
	}

	if ( 'sending' === $state || 'other' === $state ) {
		$card['tagline'] = __( 'Sends your CRM’s email: booking confirmations, invoices, reminders and replies.', 'mankai-crm' );
		$card['status']  = __( 'Connected', 'mankai-crm' );
		$card['on']      = true;
		$card['button']  = array(
			'label' => __( 'Email delivery', 'mankai-crm' ),
			'url'   => $delivery,
		);
	} elseif ( 'idle' === $state ) {
		$card['tagline'] = __( 'Installed, with no email service connected yet, so it sends nothing.', 'mankai-crm' );
		$card['status']  = __( 'Not connected', 'mankai-crm' );
	} elseif ( 'inactive' === $state ) {
		$card['tagline'] = __( 'Installed but switched off. Turn it on, then connect your email service.', 'mankai-crm' );
		$card['status']  = __( 'Switched off', 'mankai-crm' );
	}
	if ( 'other' === $state ) {
		// Another plugin's card: its name, and no FluentSMTP logo over it.
		$card['name'] = (string) ( $status['plugin']['label'] ?? '' );
		$card['mark'] = '';
	}
	return $card;
}

/**
 * Filter mankai_admin_portal_settings_integrations_card_nodes: the email card in the Settings > Integrations grid.
 *
 * @param mixed $cards Nodes the grid has so far.
 * @return array<int,array<string,mixed>>
 */
function mankai_comm_fluent_integrations_card_nodes( $cards ) {
	$cards = is_array( $cards ) ? $cards : array();
	if ( ! function_exists( 'mankai_admin_portal_settings_integration_link_card_node' ) || ! function_exists( 'mankai_mail_delivery_status' ) || ! current_user_can( 'manage_options' ) ) {
		return $cards;
	}
	$cards[] = mankai_admin_portal_settings_integration_link_card_node( mankai_comm_fluent_integration_card( mankai_mail_delivery_status() ) );
	return $cards;
}

/**
 * FluentSMTP for the setup wizard's add-on step: why it matters, where it
 * stands, and what to click.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return array<string,mixed> Add-on for mankai_portal_setup_wizard_addons().
 */
function mankai_comm_fluent_addon( array $status ) {
	$state = mankai_comm_fluent_state( $status );
	$steps = mankai_comm_fluent_setup_steps();

	$steps[] = __( 'Send a test from Settings > Email delivery in Mankai. When it arrives, you’re done.', 'mankai-crm' );

	return array_merge(
		array(
			'id'      => 'fluent-smtp',
			'name'    => 'FluentSMTP',
			'mark'    => trailingslashit( MANKAI_PORTAL_URL ) . 'assets/img/integrations/fluent-smtp.svg',
			// Never beside a mail plugin that already sends: two would fight over one send.
			'offer'   => 'other' !== $state,
			'needed'  => ! in_array( $state, array( 'sending', 'other' ), true ),
			'cta'     => mankai_comm_fluent_cta( $state ),
			'step'    => array(
				'title' => __( 'Email delivery', 'mankai-crm' ),
				'sub'   => __( 'FluentSMTP add-on', 'mankai-crm' ),
				'icon'  => 'mail',
			),
			'title'   => __( 'Make sure your emails arrive', 'mankai-crm' ),
			'lead'    => __( 'Invoices, contracts and booking confirmations reach your clients by email. FluentSMTP, a free plugin, makes sure they land in the inbox.', 'mankai-crm' ),
			'reasons' => array(
				array( 'mail', 'amber', __( 'Inbox, not spam', 'mankai-crm' ), __( 'Email a web host sends for you is often marked as spam. Sent through an email service, your invoices and reminders show up where clients look.', 'mankai-crm' ) ),
				array( 'clock', 'blue', __( 'No daily limit in your way', 'mankai-crm' ), __( 'Some hosts stop a site at as few as 50 emails a day. A busy booking week won’t leave confirmations unsent.', 'mankai-crm' ) ),
				array( 'check', 'green', __( 'Works with the email you have', 'mankai-crm' ), __( 'Connect Gmail, Outlook, Brevo, SendGrid, Amazon SES, Mailgun or Postmark. FluentSMTP itself costs nothing.', 'mankai-crm' ) ),
			),
			'next'    => $steps,
		),
		mankai_comm_fluent_addon_state_words( $state, $status )
	);
}

/**
 * The words that change with FluentSMTP's state on the wizard's add-on step.
 *
 * @param string              $state  From mankai_comm_fluent_state().
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return array{status:string,tone:string,note:string}
 */
function mankai_comm_fluent_addon_state_words( $state, array $status ) {
	if ( 'sending' === $state ) {
		return array(
			'status' => __( 'Sending your email', 'mankai-crm' ),
			'tone'   => 'on',
			'note'   => __( 'FluentSMTP sends your CRM’s email now. Send a test from Settings > Email delivery to be sure it arrives.', 'mankai-crm' ),
		);
	}
	if ( 'other' === $state ) {
		$plugin = (string) ( $status['plugin']['label'] ?? '' );
		return array(
			'status' => __( 'Not needed', 'mankai-crm' ),
			'tone'   => 'on',
			/* translators: %s: mail plugin name, e.g. WP Mail SMTP. */
			'note'   => sprintf( __( '%s already sends your CRM’s email, so you don’t need FluentSMTP.', 'mankai-crm' ), $plugin ),
		);
	}
	if ( 'idle' === $state ) {
		return array(
			'status' => __( 'Needs a connection', 'mankai-crm' ),
			'tone'   => 'warn',
			'note'   => __( 'It’s installed and on. Connect your email service in FluentSMTP and your CRM’s email goes through it.', 'mankai-crm' ),
		);
	}
	if ( 'inactive' === $state ) {
		return array(
			'status' => __( 'Switched off', 'mankai-crm' ),
			'tone'   => 'warn',
			'note'   => current_user_can( 'activate_plugins' )
				? __( 'It’s installed. Turn it on in the Plugins screen, which opens in a new tab, then come back here.', 'mankai-crm' )
				: __( 'It’s installed but switched off. Ask whoever manages this site to turn FluentSMTP on.', 'mankai-crm' ),
		);
	}
	return array(
		'status' => __( 'Not installed', 'mankai-crm' ),
		'tone'   => 'off',
		'note'   => current_user_can( 'install_plugins' )
			? __( 'Opens the WordPress plugin installer in a new tab. Install it, activate it, then come back here.', 'mankai-crm' )
			: __( 'Ask whoever manages this site to install FluentSMTP.', 'mankai-crm' ),
	);
}
