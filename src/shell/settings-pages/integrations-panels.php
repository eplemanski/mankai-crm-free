<?php
/**
 * Settings > Integrations, the panels as nodes: PayPal, Stripe and Calendar sync, and the hidden form behind
 * "Create a new link". No secret is ever in a node: a secret field is empty, and its placeholder says whether one is
 * stored (a blank secret field keeps the stored one when the page is saved). "Test connection" is drawn, and run by
 * settings.js against the saved keys.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "which mode" choice inside a processor panel.
 *
 * @param string                             $name    Field name.
 * @param string                             $current Stored mode.
 * @param array<string,array<string,string>> $options Mode => { title, desc }.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integration_mode_nodes( $name, $current, array $options ) {
	return array(
		mankai_settings_n_drawer_section( __( 'Mode', 'mankai-crm' ) ),
		mankai_settings_n_options(
			$name,
			$current,
			$options,
			array(
				'label'   => __( 'Mode', 'mankai-crm' ),
				'columns' => 2,
			)
		),
	);
}

/**
 * "Test connection" for a processor: checks the saved keys with the processor.
 *
 * @param string $which paypal|stripe.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_test_node( $which ) {
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-dtest' ),
		array(
			mankai_settings_n_el(
				'button',
				array(
					'type'                     => 'button',
					'class'                    => 'crm-btn crm-btn--secondary crm-btn--sm',
					'data-cps-test-connection' => $which,
				),
				array( __( 'Test connection', 'mankai-crm' ) )
			),
			mankai_settings_n_el(
				'p',
				array(
					'class'                => 'cps-dfield__hint',
					'data-cps-test-result' => true,
					'role'                 => 'status',
				),
				array( __( 'Checks the saved keys. Save first if you changed them.', 'mankai-crm' ) )
			),
		)
	);
}

/**
 * A secret key field: always empty, its placeholder saying whether a secret is stored.
 *
 * @param string $id          Input id.
 * @param string $name        Field name.
 * @param bool   $stored      A secret is stored.
 * @param string $placeholder Placeholder while none is stored.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_secret_input_node( $id, $name, $stored, $placeholder ) {
	return mankai_settings_n_input(
		array(
			'type'        => 'password',
			'id'          => $id,
			'name'        => $name,
			'value'       => '',
			'placeholder' => $stored ? __( 'Saved. Leave empty to keep it.', 'mankai-crm' ) : $placeholder,
			'mono'        => true,
			'attrs'       => array(
				'autocomplete' => 'new-password',
				'spellcheck'   => 'false',
			),
		)
	);
}

/**
 * The warning over a gateway's keys when this server could only save them as readable text.
 *
 * @param array<string,mixed> $ctx Non-secret view data.
 * @param string              $key Context key: paypal_secret_plain or stripe_secret_plain.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_plain_secret_nodes( array $ctx, $key ) {
	if ( empty( $ctx[ $key ] ) ) {
		return array();
	}
	return array(
		mankai_settings_n_notice(
			__( 'This server can’t encrypt your keys, so they are saved as plain text in the database. Make sure the security keys in your site’s wp-config.php are filled in (your host can help), then save the keys again.', 'mankai-crm' ),
			'warn',
			array( 'id' => 'cps-' . str_replace( '_', '-', $key ) . '-warning' )
		),
	);
}

/**
 * A panel's opening line with a link to the processor's dashboard (a translated line with markup), kept as it prints.
 *
 * @param string $html The line, from __().
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_lead_node( $html ) {
	return mankai_settings_n_piece(
		static function () use ( $html ) {
			echo '<p class="cps-drawer__lead">' . wp_kses(
				$html,
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			) . '</p>';
		}
	);
}

/**
 * A text field inside a panel, with the processor's own codes in it.
 *
 * @param string $id          Input id.
 * @param string $name        Field name.
 * @param string $value       Stored value.
 * @param string $placeholder Placeholder.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_code_node( $id, $name, $value, $placeholder ) {
	return mankai_settings_n_input(
		array(
			'id'          => $id,
			'name'        => $name,
			'value'       => $value,
			'placeholder' => $placeholder,
			'mono'        => true,
			'attrs'       => array( 'spellcheck' => 'false' ),
		)
	);
}

/**
 * PayPal panel.
 *
 * @param array<string,mixed> $ctx Non-secret view data.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integration_paypal_nodes( array $ctx ) {
	return array_merge(
		array(
			mankai_admin_portal_settings_integration_lead_node( __( 'Use your PayPal business account. The keys are in the <a href="https://developer.paypal.com/dashboard/applications" target="_blank" rel="noopener">PayPal Developer Dashboard</a>, under Apps &amp; Credentials.', 'mankai-crm' ) ),
			mankai_settings_n_drawer_section( __( 'Keys', 'mankai-crm' ) ),
		),
		mankai_admin_portal_settings_plain_secret_nodes( $ctx, 'paypal_secret_plain' ),
		array(
			mankai_settings_n_drawer_field( __( 'Client ID', 'mankai-crm' ), 'cps-paypal-id', array( mankai_admin_portal_settings_integration_code_node( 'cps-paypal-id', 'cps[paypal_client_id]', (string) $ctx['paypal_client_id'], __( 'Paste your Client ID', 'mankai-crm' ) ) ) ),
			mankai_settings_n_drawer_field( __( 'Secret', 'mankai-crm' ), 'cps-paypal-secret', array( mankai_admin_portal_settings_secret_input_node( 'cps-paypal-secret', 'cps[paypal_secret]', ! empty( $ctx['paypal_secret_set'] ), __( 'Paste your Secret', 'mankai-crm' ) ) ) ),
		),
		mankai_admin_portal_settings_integration_mode_nodes(
			'cps[paypal_mode]',
			(string) $ctx['paypal_mode'],
			array(
				'sandbox' => array(
					'title' => __( 'Sandbox', 'mankai-crm' ),
					'desc'  => __( 'Practice with PayPal test accounts. No real money moves.', 'mankai-crm' ),
				),
				'live'    => array(
					'title' => __( 'Live', 'mankai-crm' ),
					'desc'  => __( 'Real payments from your clients.', 'mankai-crm' ),
				),
			)
		),
		array(
			mankai_settings_n_drawer_section( __( 'Payment updates', 'mankai-crm' ), __( 'Tells Mankai the moment a payment goes through.', 'mankai-crm' ) ),
			// The address an older site already gave PayPal, there.
			mankai_settings_n_drawer_field( __( 'Webhook address', 'mankai-crm' ), 'cps-paypal-webhook-url', array( mankai_settings_n_copy( array( 'id' => 'cps-paypal-webhook-url', 'value' => mankai_portal_paypal_webhook_url(), 'mono' => true ) ) ), __( 'In your PayPal app, add a webhook with this address for the event “Payment capture completed”.', 'mankai-crm' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short field.
			mankai_settings_n_drawer_field( __( 'Webhook ID', 'mankai-crm' ), 'cps-paypal-webhook-id', array( mankai_admin_portal_settings_integration_code_node( 'cps-paypal-webhook-id', 'cps[paypal_webhook_id]', (string) $ctx['paypal_webhook_id'], 'WH-…' ) ), __( 'PayPal shows it once the webhook is added.', 'mankai-crm' ) ),
			mankai_admin_portal_settings_integration_test_node( 'paypal' ),
		)
	);
}

/**
 * Stripe panel. The missing-signing-secret note is display only: the Stripe webhook address rejects every delivery
 * while that option is blank, so bookings wait for the 3-hourly reconcile (src/integrations/webhooks-cron.php).
 *
 * @param array<string,mixed> $ctx Non-secret view data.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integration_stripe_nodes( array $ctx ) {
	$warning = empty( $ctx['stripe_webhook_secret_set'] )
		? array( mankai_settings_n_notice( __( 'No signing secret yet, so bookings paid by card only update every 3 hours. Add the webhook below to make it instant.', 'mankai-crm' ), 'warn', array( 'id' => 'cps-stripe-wh-warning' ) ) )
		: array();
	return array_merge(
		array(
			mankai_admin_portal_settings_integration_lead_node( __( 'The keys are in your <a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">Stripe Dashboard</a>, under Developers and API keys.', 'mankai-crm' ) ),
			mankai_settings_n_drawer_section( __( 'Keys', 'mankai-crm' ) ),
		),
		mankai_admin_portal_settings_plain_secret_nodes( $ctx, 'stripe_secret_plain' ),
		array(
			mankai_settings_n_drawer_field( __( 'Publishable key', 'mankai-crm' ), 'cps-stripe-pk', array( mankai_admin_portal_settings_integration_code_node( 'cps-stripe-pk', 'cps[stripe_pk]', (string) $ctx['stripe_pk'], 'pk_live_…' ) ), __( 'Starts with pk_live_ or pk_test_.', 'mankai-crm' ) ),
			mankai_settings_n_drawer_field( __( 'Secret key', 'mankai-crm' ), 'cps-stripe-sk', array( mankai_admin_portal_settings_secret_input_node( 'cps-stripe-sk', 'cps[stripe_sk]', ! empty( $ctx['stripe_sk_set'] ), 'sk_live_…' ) ), __( 'Starts with sk_live_ or sk_test_.', 'mankai-crm' ) ),
		),
		mankai_admin_portal_settings_integration_mode_nodes(
			'cps[stripe_mode]',
			(string) $ctx['stripe_mode'],
			array(
				'test' => array(
					'title' => __( 'Test', 'mankai-crm' ),
					'desc'  => __( 'Practice with Stripe’s test cards. No real money moves.', 'mankai-crm' ),
				),
				'live' => array(
					'title' => __( 'Live', 'mankai-crm' ),
					'desc'  => __( 'Real payments from your clients.', 'mankai-crm' ),
				),
			)
		),
		array( mankai_settings_n_drawer_section( __( 'Payment updates', 'mankai-crm' ), __( 'Tells Mankai the moment a payment goes through.', 'mankai-crm' ) ) ),
		$warning,
		array(
			mankai_settings_n_drawer_field( __( 'Webhook address', 'mankai-crm' ), 'cps-stripe-webhook-url', array( mankai_settings_n_copy( array( 'id' => 'cps-stripe-webhook-url', 'value' => mankai_portal_stripe_webhook_url(), 'mono' => true ) ) ), __( 'In Stripe, add an endpoint with this address, then copy its signing secret below.', 'mankai-crm' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short field.
			mankai_settings_n_drawer_field( __( 'Signing secret', 'mankai-crm' ), 'cps-stripe-wh', array( mankai_admin_portal_settings_secret_input_node( 'cps-stripe-wh', 'cps[stripe_webhook_secret]', ! empty( $ctx['stripe_webhook_secret_set'] ), 'whsec_…' ) ) ),
			mankai_admin_portal_settings_integration_test_node( 'stripe' ),
		)
	);
}

/**
 * Calendar sync panel: the private subscribe link, privacy, and a new link. The privacy switch writes option
 * mankai_cal_ics_busy_only; cps[cal_ics_present] tells the save this panel was on the form. "Create a new link"
 * submits the separate form after the settings form (forms cannot nest).
 *
 * @param array<string,mixed> $ctx Non-secret view data.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integration_calendar_nodes( array $ctx ) {
	$url   = (string) ( $ctx['calendar_ics_feed_url'] ?? '' );
	$nodes = array( mankai_settings_n_el( 'p', array( 'class' => 'cps-drawer__lead' ), array( __( 'Subscribe to your Mankai calendar from Google Calendar, Apple Calendar or Outlook, and new bookings show up there on their own.', 'mankai-crm' ) ) ) );
	if ( '' === $url ) {
		$nodes[] = mankai_settings_n_notice( __( 'The calendar isn’t loaded, so there’s no link yet.', 'mankai-crm' ), 'warn' );
		return $nodes;
	}
	return array_merge(
		$nodes,
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'cps[cal_ics_present]',
					'value' => '1',
				)
			),
			mankai_settings_n_drawer_field( __( 'Your calendar link', 'mankai-crm' ), 'cps-cal-ics-feed-url', array( mankai_settings_n_copy( array( 'id' => 'cps-cal-ics-feed-url', 'value' => $url, 'mono' => true ) ) ), __( 'In your calendar app, choose “Add calendar from URL” or “Subscribe”, and paste it. Keep it private: anyone with the link can see your calendar.', 'mankai-crm' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short field.
			mankai_settings_n_drawer_switch( 'cps[cal_ics_busy_only]', ! empty( $ctx['calendar_ics_busy_only'] ), __( 'Hide the details', 'mankai-crm' ), __( 'Every event shows as Busy, with no names or notes.', 'mankai-crm' ), array( 'id' => 'cps-cal-ics-busy-only' ) ),
			mankai_settings_n_drawer_section( __( 'Link shared by mistake?', 'mankai-crm' ), __( 'Make a new link. The old one stops working, so calendars that use it need the new one.', 'mankai-crm' ) ),
			mankai_settings_n_el(
				'p',
				array(),
				array(
					mankai_settings_n_el(
						'button',
						array(
							'type'  => 'submit',
							'form'  => 'cps-cal-ics-regen-form',
							'class' => 'crm-btn crm-btn--secondary crm-btn--sm',
						),
						array( __( 'Create a new link', 'mankai-crm' ) )
					),
				)
			),
		)
	);
}

/**
 * The form behind "Create a new link", after the settings form: what it posts and asks (null when the calendar has
 * no link). The PHP page prints it (mankai_admin_portal_settings_render_calendar_regen_form()) and the browser-drawn
 * page draws it from this.
 *
 * @return array<string,string>|null
 */
function mankai_admin_portal_settings_calendar_regen_form_data() {
	if ( ! function_exists( 'mankai_cal_get_ics_subscribe_feed_url' ) || '' === (string) mankai_cal_get_ics_subscribe_feed_url() ) {
		return null;
	}
	return array(
		'url'     => admin_url( 'admin-post.php' ),
		'nonce'   => wp_create_nonce( 'mankai_cal_regenerate_ics_token' ),
		'action'  => 'mankai_cal_regenerate_ics_token',
		'return'  => mankai_admin_portal_get_settings_tab_url( 'payments' ),
		'confirm' => __( 'Calendars using the current link will stop updating until you give them the new one.', 'mankai-crm' ),
		'title'   => __( 'Create a new calendar link?', 'mankai-crm' ),
		'ok'      => __( 'Create new link', 'mankai-crm' ),
	);
}
