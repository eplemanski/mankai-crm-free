<?php
/**
 * Settings > Communications > Email delivery: who sends this site's email, a
 * test email, and how to set up FluentSMTP. The CRM's own sending account can't
 * be created or edited any more; a site that has one sees it read-only
 * (fluent-card.php) until stage 2 removes it.
 *
 * The page is a list of nodes (src/shell/settings-nodes.php): the PHP page prints them and the browser-drawn page
 * (assets/js/src/app/screens/settings/) draws the same list from the `settings` resource. Nothing on it is saved.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/fluent-card.php';

/**
 * The Email delivery page, as nodes: the delivery card with Send test email, the FluentSMTP card, the CRM's old
 * sending account read-only, who unsubscribed or bounced, and the link to the Delivery log.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_comm_settings_smtp_nodes() {
	$status = mankai_mail_delivery_status();
	$nodes  = array( mankai_comm_delivery_card_node( $status ) );
	$fluent = mankai_comm_fluent_card_node( $status );
	if ( null !== $fluent ) {
		$nodes[] = $fluent;
	}
	$old = mankai_comm_old_account_node( $status );
	if ( null !== $old ) {
		$nodes[] = $old;
	}
	// Who unsubscribed or bounced (src/features/consent/staff-list.php): only once the list has a row.
	$suppressed = function_exists( 'mankai_suppression_staff_card_node' ) ? mankai_suppression_staff_card_node() : null;
	if ( null !== $suppressed ) {
		$nodes[] = $suppressed;
	}
	$log_url = mankai_comm_settings_tab_url( 'comm-log' );
	if ( '' !== $log_url ) {
		$nodes[] = mankai_settings_n_el(
			'p',
			array( 'class' => 'cps-page__foot' ),
			array(
				mankai_settings_n_el(
					'a',
					array(
						'class' => 'cps-link',
						'href'  => esc_url_raw( $log_url ),
					),
					array( __( 'See everything that has been sent', 'mankai-crm' ) )
				),
			)
		);
	}
	return $nodes;
}

/**
 * The delivery card inside the form's wrapper (#cp-cs-form): the nonce and address the Send test email script reads
 * (wp_nonce_field() and the address field), then who sends the email and the test button.
 *
 * @param array<string,mixed>|null $status mankai_mail_delivery_status().
 * @return array<string,mixed>
 */
function mankai_comm_delivery_card_node( $status ) {
	$hidden = static function ( array $attrs ) {
		return mankai_settings_n_el( 'input', array_merge( array( 'type' => 'hidden' ), $attrs ) );
	};
	$body   = array();
	$row    = mankai_comm_delivery_status_row_node( $status );
	if ( null !== $row ) {
		$body[] = $row;
	}
	$body[] = mankai_settings_n_row(
		array(
			'label' => __( 'Send a test email', 'mankai-crm' ),
			/* translators: %s: the signed-in user's email address. */
			'hint'  => sprintf( __( 'Sends a real email to you (%s) the way every CRM email goes, then says which account and From it went out with, or the exact error.', 'mankai-crm' ), (string) wp_get_current_user()->user_email ),
			'for'   => 'cp-cs-send-test-btn',
		),
		array(
			mankai_settings_n_el(
				'button',
				array(
					'type'  => 'button',
					'id'    => 'cp-cs-send-test-btn',
					'class' => 'crm-btn crm-btn--secondary crm-btn--sm',
				),
				array( __( 'Send test email', 'mankai-crm' ) )
			),
		)
	);
	$body[] = mankai_settings_n_el(
		'p',
		array(
			'class'     => 'cps-field-status cp-cs-test-result',
			'id'        => 'cp-cs-send-result',
			'role'      => 'status',
			'aria-live' => 'polite',
		)
	);
	return mankai_settings_n_el(
		'div',
		array(
			'id'    => 'cp-cs-form',
			'class' => 'cp-cs-form',
		),
		array(
			$hidden(
				array(
					'id'    => 'cp_comm_settings_nonce',
					'name'  => 'cp_comm_settings_nonce',
					'value' => wp_create_nonce( 'mankai_comm_save_settings' ),
				)
			),
			$hidden(
				array(
					'name'  => '_wp_http_referer',
					'value' => wp_make_link_relative( mankai_comm_settings_tab_url( 'comm-smtp' ) ),
				)
			),
			$hidden(
				array(
					'id'    => 'cp-cs-ajax-url',
					'value' => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				)
			),
			mankai_settings_n_card(
				'cps-sec-comm-smtp',
				__( 'Email delivery', 'mankai-crm' ),
				array(
					'desc' => __( 'How your CRM’s email goes out: booking confirmations, invoices, reminders and replies.', 'mankai-crm' ),
					'icon' => 'mail',
					'tone' => 'teal',
				),
				$body
			),
		)
	);
}

/**
 * Email delivery: who really sends this site's email, and why.
 *
 * @param array<string,mixed>|null $status mankai_mail_delivery_status().
 * @return array<string,mixed>|null The row, or null when the status is not known.
 */
function mankai_comm_delivery_status_row_node( $status ) {
	if ( ! is_array( $status ) ) {
		return null;
	}
	$text = mankai_mail_delivery_status_text( $status );
	$kids = array( mankai_settings_n_notice( $text['text'], $text['ok'] ? 'info' : 'warn' ) );
	if ( 'plugin' === $status['mode'] ) {
		$kids[] = mankai_settings_n_el(
			'p',
			array( 'class' => 'cp-cs-status-actions' ),
			array(
				mankai_settings_n_el(
					'a',
					array(
						'class' => 'crm-btn crm-btn--secondary crm-btn--sm',
						'href'  => esc_url_raw( $status['plugin']['url'] ),
					),
					/* translators: %s: mail plugin name. */
					array( sprintf( __( 'Open %s settings', 'mankai-crm' ), $status['plugin']['label'] ) )
				),
			)
		);
	}
	return mankai_settings_n_row(
		array(
			'label' => __( 'Who sends your email', 'mankai-crm' ),
			'hint'  => __( 'Checked each time this page opens. The Delivery log shows how each email really went.', 'mankai-crm' ),
			'stack' => true,
		),
		$kids
	);
}

/**
 * The words Email delivery's script prints, and the window property it reads them from.
 *
 * @return array<string,array<string,array<string,string>>>
 */
function mankai_comm_connection_script_data() {
	return array(
		'mankaiCommSettings' => array(
			'i18n' => array(
				'sendingTest' => __( 'Sending…', 'mankai-crm' ),
				'sendTest'    => __( 'Send test email', 'mankai-crm' ),
				'testFailed'  => __( 'The test didn’t run. Refresh the page and try again.', 'mankai-crm' ),
			),
		),
	);
}

/**
 * Email delivery: the page's script and its words.
 *
 * @return void
 */
function mankai_comm_print_connection_form_script() {
	mankai_portal_print_script_file( 'mankai-comm-connection-form', 'assets/js/comm-connection-form.js', mankai_comm_connection_script_data() );
}

/**
 * Email delivery's script for a browser-drawn page: queued on every app page load, with its words, and started
 * with the page (it registers its start in window.mankaiPageScripts).
 *
 * @return void
 */
function mankai_comm_connection_enqueue_script() {
	$rel  = 'assets/js/comm-connection-form.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	wp_enqueue_script( 'mankai-comm-connection-form', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ), true );
	wp_add_inline_script( 'mankai-comm-connection-form', mankai_portal_script_globals_js( mankai_comm_connection_script_data() ), 'before' );
}
