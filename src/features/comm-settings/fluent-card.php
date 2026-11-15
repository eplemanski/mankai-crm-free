<?php
/**
 * Settings > Email delivery: the FluentSMTP card (what it is, how to set it up)
 * and, for a site that saved a sending account of the CRM's own, that account
 * read-only so its details can be copied into FluentSMTP. The CRM never installs
 * FluentSMTP or writes to it; core/mail-move.php switches the old account off
 * once a test email goes through FluentSMTP. Where FluentSMTP stands and the
 * link that moves it along are in fluent-addon.php.
 *
 * Both cards are nodes (src/shell/settings-nodes.php), read from FluentSMTP's state and the stored account in PHP:
 * the browser-drawn page draws them as they are. The old account's password is never read.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/fluent-addon.php';

/**
 * The FluentSMTP card, unless a mail plugin already sends.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return array<string,mixed>|null The card, or null when a mail plugin already sends.
 */
function mankai_comm_fluent_card_node( array $status ) {
	$state = mankai_comm_fluent_state( $status );
	if ( 'sending' === $state || 'other' === $state ) {
		return null;
	}
	$body = array();
	$cta  = mankai_comm_fluent_cta( $state );
	if ( 'idle' === $state ) {
		$body[] = mankai_settings_n_notice( __( 'FluentSMTP is installed but not set up yet, so it doesn’t send anything.', 'mankai-crm' ), 'warn' );
	}
	if ( $cta ) {
		$body[] = mankai_settings_n_el(
			'p',
			array( 'class' => 'cp-cs-status-actions' ),
			array(
				mankai_settings_n_el(
					'a',
					array(
						'class' => 'crm-btn crm-btn--primary crm-btn--sm',
						'href'  => esc_url_raw( $cta['url'] ),
					),
					array( $cta['label'] )
				),
			)
		);
	} else {
		$body[] = mankai_settings_n_notice( __( 'Ask whoever manages this site to install FluentSMTP.', 'mankai-crm' ), 'info' );
	}
	$body[] = mankai_comm_fluent_steps_node();
	return mankai_settings_n_card(
		'cps-sec-comm-fluent',
		__( 'Send with FluentSMTP', 'mankai-crm' ),
		array(
			'desc' => __( 'FluentSMTP is a free WordPress plugin that sends your site’s email through a proper email service. It keeps working when a host blocks or rewrites outgoing mail.', 'mankai-crm' ),
			'icon' => 'send',
			'tone' => 'teal',
		),
		$body
	);
}

/**
 * The setup steps, as a numbered list.
 *
 * @return array<string,mixed>
 */
function mankai_comm_fluent_steps_node() {
	$steps   = mankai_comm_fluent_setup_steps();
	$steps[] = __( 'Come back here and click Send test email. When it arrives, you’re done.', 'mankai-crm' );
	return mankai_settings_n_el(
		'ol',
		array( 'class' => 'cp-cs-steps' ),
		array_map(
			static function ( $step ) {
				return mankai_settings_n_el( 'li', array(), array( (string) $step ) );
			},
			$steps
		)
	);
}

/**
 * The CRM's own sending account, read-only, for a site that saved one.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return array<string,mixed>|null The card, or null when no account is saved.
 */
function mankai_comm_old_account_node( array $status ) {
	if ( ! mankai_mail_has_account() ) {
		return null;
	}
	$stored = (array) get_option( 'mankai_mail_settings', array() );
	$enc    = array(
		'tls'  => __( 'TLS', 'mankai-crm' ),
		'ssl'  => __( 'SSL', 'mankai-crm' ),
		'none' => __( 'None', 'mankai-crm' ),
	);
	$items  = array(
		__( 'SMTP host', 'mankai-crm' )  => (string) $stored['smtp_host'],
		__( 'Port', 'mankai-crm' )       => (string) ( absint( $stored['smtp_port'] ?? 0 ) ? absint( $stored['smtp_port'] ) : 587 ),
		__( 'Encryption', 'mankai-crm' ) => $enc[ (string) ( $stored['smtp_encryption'] ?? 'tls' ) ] ?? $enc['tls'],
		__( 'Username', 'mankai-crm' )   => (string) ( $stored['smtp_username'] ?? '' ),
		__( 'Password', 'mankai-crm' )   => __( 'Use the same password you used before.', 'mankai-crm' ),
		__( 'From email', 'mankai-crm' ) => (string) ( $stored['from_email'] ?? '' ),
		__( 'From name', 'mankai-crm' )  => (string) ( $stored['from_name'] ?? '' ),
	);
	$rows   = array();
	foreach ( $items as $label => $value ) {
		if ( '' === $value ) {
			continue;
		}
		$rows[] = mankai_settings_n_el(
			'div',
			array( 'class' => 'cp-cs-account__item' ),
			array(
				mankai_settings_n_el( 'dt', array(), array( (string) $label ) ),
				mankai_settings_n_el( 'dd', array(), array( $value ) ),
			)
		);
	}
	return mankai_settings_n_card(
		'cps-sec-comm-account',
		__( 'Your current sending account', 'mankai-crm' ),
		array(
			'desc' => mankai_comm_old_account_state_text( $status ),
			'icon' => 'mail',
			'tone' => 'slate',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Copy these into FluentSMTP', 'mankai-crm' ),
					'hint'  => __( 'In FluentSMTP, add a connection, choose Other SMTP, and fill it in with these details. They can’t be changed here any more.', 'mankai-crm' ),
					'stack' => true,
				),
				array( mankai_settings_n_el( 'dl', array( 'class' => 'cp-cs-account' ), $rows ) )
			),
		)
	);
}

/**
 * What the old account is doing now, in one or two sentences.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return string
 */
function mankai_comm_old_account_state_text( array $status ) {
	$retired = get_option( 'mankai_mail_settings_retired', array() );
	if ( is_array( $retired ) && ! empty( $retired['at'] ) ) {
		$on = wp_date( get_option( 'date_format' ), (int) $retired['at'] );
		if ( ! empty( $retired['password_removed'] ) ) {
			/* translators: %s: date. */
			return sprintf( __( 'Switched off on %s, when a test email went through FluentSMTP. Its password has been removed.', 'mankai-crm' ), $on );
		}
		/* translators: %s: date. */
		return sprintf( __( 'Switched off on %s, when a test email went through FluentSMTP. Its saved password is removed once FluentSMTP has sent two more emails and 7 days have passed.', 'mankai-crm' ), $on );
	}
	if ( 'account' === $status['mode'] ) {
		return __( 'The CRM still sends through this account. It keeps doing so until FluentSMTP is set up and a test email goes through it; then this account is switched off. Nothing is deleted.', 'mankai-crm' );
	}
	if ( 'plugin' === $status['mode'] && 'fluent-smtp' === ( $status['plugin']['slug'] ?? '' ) ) {
		return __( 'FluentSMTP sends your email now. Click Send test email: when it goes through FluentSMTP, this account is switched off. Until then, it takes over again if FluentSMTP is turned off.', 'mankai-crm' );
	}
	return __( 'This account isn’t sending right now: “Who sends your email” above says why.', 'mankai-crm' );
}
