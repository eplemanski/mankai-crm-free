<?php
/**
 * Settings > Billing & Tax > Invoices & quotes and Tax & currency, built as nodes (settings-nodes.php): the PHP page
 * prints them, and the browser-drawn page draws the same list. Their save is the `invoicing` step of
 * settings-save.php (mankai_admin_portal_settings_merge_posted_invoicing(), settings-invoicing-panel.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "number of days" row: the number and its unit in one box.
 *
 * @param array<string,mixed> $args id, name, value, label, hint, unit, max, placeholder (what an empty box means; default 0).
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_days_row_node( array $args ) {
	return mankai_settings_n_row(
		array(
			'label' => (string) $args['label'],
			'hint'  => (string) $args['hint'],
			'for'   => (string) $args['id'],
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'number',
					'id'          => $args['id'],
					'name'        => $args['name'],
					'value'       => (string) $args['value'],
					'placeholder' => (string) ( $args['placeholder'] ?? '0' ),
					'suffix'      => (string) $args['unit'],
					'size'        => 'medium',
					'attrs'       => array(
						'min'              => 0,
						'max'              => (int) ( $args['max'] ?? 365 ),
						'step'             => 1,
						'inputmode'        => 'numeric',
						'aria-describedby' => $args['id'] . '-hint',
					),
				)
			),
		)
	);
}

/**
 * Invoices & quotes page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_invoices_quotes() {
	mankai_settings_print( mankai_admin_portal_settings_invoices_quotes_nodes() );
}

/**
 * Invoices & quotes page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_invoices_quotes_nodes() {
	$pf  = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$inv = is_array( $pf['invoicing'] ?? null ) ? $pf['invoicing'] : array();

	return array(
		mankai_settings_n_card(
			'cps-sec-invoice-due',
			__( 'Invoices', 'mankai-crm' ),
			array(
				'desc' => __( 'When an invoice is due if it doesn’t have its own due date. A date set on the invoice always wins.', 'mankai-crm' ),
				'icon' => 'invoice',
				'tone' => 'green',
			),
			array(
				mankai_admin_portal_settings_days_row_node(
					array(
						'id'          => 'cps-invoice-due-days',
						'name'        => 'cps[invoicing][invoice_due_days]',
						'value'       => mankai_portal_sanitize_invoice_due_days( $inv['invoice_due_days'] ?? null, 14 ),
						'label'       => __( 'Invoices are due', 'mankai-crm' ),
						'hint'        => __( 'A payment plan’s deposit is due on the same day. Use 0 for due on receipt.', 'mankai-crm' ),
						'unit'        => __( 'days after issue', 'mankai-crm' ),
						'placeholder' => '14',
					)
				),
				mankai_admin_portal_settings_days_row_node(
					array(
						'id'    => 'cps-ms-invoice-net-due',
						'name'  => 'cps[invoicing][milestone_invoice_net_due_days]',
						'value' => max( 0, min( 3650, absint( $inv['milestone_invoice_net_due_days'] ?? 30 ) ) ),
						'label' => __( 'Milestone invoices are due', 'mankai-crm' ),
						'hint'  => __( 'For invoices a session’s payment milestones create. Use 0 to follow the rule above. Only new invoices change.', 'mankai-crm' ),
						'unit'  => __( 'days after creation', 'mankai-crm' ),
						'max'   => 3650,
					)
				),
			)
		),
		mankai_settings_n_card(
			'cps-sec-quote-valid',
			__( 'Quotes', 'mankai-crm' ),
			array(
				'desc' => __( 'How long a client can accept a quote that doesn’t have its own valid-until date.', 'mankai-crm' ),
				'icon' => 'quote',
				'tone' => 'green',
			),
			array(
				mankai_admin_portal_settings_days_row_node(
					array(
						'id'          => 'cps-quote-valid-days',
						'name'        => 'cps[invoicing][quote_valid_days]',
						'value'       => mankai_portal_sanitize_invoice_due_days( $inv['quote_valid_days'] ?? null, 30 ),
						'label'       => __( 'Quotes stay open for', 'mankai-crm' ),
						'hint'        => __( 'Counted from the day you send it, and sending it again starts over. Use 0 for quotes that never expire. You can reopen an expired quote.', 'mankai-crm' ),
						'unit'        => __( 'days after sending', 'mankai-crm' ),
						'placeholder' => '30',
					)
				),
			)
		),
	);
}

/**
 * Tax & currency page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_tax_currency() {
	mankai_settings_print( mankai_admin_portal_settings_tax_currency_nodes() );
}

/**
 * Tax & currency page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_tax_currency_nodes() {
	$pf   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$inv  = is_array( $pf['invoicing'] ?? null ) ? $pf['invoicing'] : array();
	$rate = isset( $inv['sales_tax_rate_percent'] ) ? (string) $inv['sales_tax_rate_percent'] : '0';
	$on   = (float) $rate > 0;

	$rows = array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Tax rate', 'mankai-crm' ),
				'for'   => 'cps-sales-tax-rate',
			),
			array(
				mankai_settings_n_input(
					array(
						'type'   => 'number',
						'id'     => 'cps-sales-tax-rate',
						'name'   => 'cps[invoicing][sales_tax_rate_percent]',
						'value'  => $on ? $rate : '',
						'suffix' => '%',
						'size'   => 'short',
						'attrs'  => array(
							'min'       => 0,
							'max'       => 100,
							'step'      => 0.001,
							'inputmode' => 'decimal',
						),
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Name on invoices', 'mankai-crm' ),
				'hint'  => __( 'What the tax line is called, like Sales tax, VAT or GST.', 'mankai-crm' ),
				'for'   => 'cps-sales-tax-label',
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => 'cps-sales-tax-label',
						'name'        => 'cps[invoicing][sales_tax_label]',
						'value'       => (string) ( $inv['sales_tax_label'] ?? __( 'Sales tax', 'mankai-crm' ) ),
						'placeholder' => __( 'Sales tax', 'mankai-crm' ),
						'size'        => 'medium',
						'attrs'       => array( 'aria-describedby' => 'cps-sales-tax-label-hint' ),
					)
				),
			)
		),
	);
	return array(
		mankai_settings_n_card(
			'cps-sec-sales-tax',
			__( 'Sales tax', 'mankai-crm' ),
			array(
				'desc' => __( 'Added to the items you mark taxable on invoices and bookings.', 'mankai-crm' ),
				'icon' => 'percent',
				'tone' => 'green',
			),
			array(
				mankai_settings_n_switch_row(
					'cps[invoicing][sales_tax_on]',
					$on,
					__( 'Charge sales tax', 'mankai-crm' ),
					__( 'When it’s off, nothing is taxed, even items marked taxable.', 'mankai-crm' ),
					array(
						'id'    => 'cps-sales-tax-on',
						'attrs' => array( 'data-cps-reveal' => 'cps-sales-tax-rows' ),
					)
				),
				mankai_settings_n_el(
					'div',
					array(
						'id'     => 'cps-sales-tax-rows',
						'class'  => 'cps-reveal',
						'hidden' => ! $on,
					),
					$rows
				),
			)
		),
		mankai_admin_portal_settings_currency_node( strtoupper( sanitize_text_field( (string) ( $pf['currency'] ?? 'USD' ) ) ) ),
	);
}

/**
 * The store currency, or USD locked while mankai_portal_launch_usd_only() holds.
 *
 * @param string $current Stored currency code.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_currency_node( $current ) {
	$locked  = function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only();
	$options = array();
	foreach ( ( function_exists( 'mankai_portal_get_supported_currencies' ) ? mankai_portal_get_supported_currencies() : array() ) as $code => $info ) {
		$options[ $code ] = $code . ' · ' . ( is_array( $info ) && isset( $info['name'] ) ? $info['name'] : $code );
	}
	if ( $locked ) {
		$options = array( 'USD' => $options['USD'] ?? 'USD · ' . __( 'US Dollar', 'mankai-crm' ) );
		$current = 'USD';
	} elseif ( '' !== $current && ! isset( $options[ $current ] ) ) {
		$options = array( $current => $current ) + $options;
	}

	$control = array();
	if ( $locked ) {
		$control[] = mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'name'  => 'cps[currency]',
				'value' => 'USD',
			)
		);
	}
	$control[] = mankai_settings_n_select(
		array(
			'id'      => 'cps-currency',
			'name'    => $locked ? '' : 'cps[currency]',
			'value'   => $current,
			'options' => $options,
			'attrs'   => array(
				'disabled'         => $locked,
				'aria-describedby' => 'cps-currency-hint',
			),
		)
	);
	return mankai_settings_n_card(
		'cps-sec-currency',
		__( 'Currency', 'mankai-crm' ),
		array(
			'desc' => __( 'The money your prices, quotes, invoices and payments are in.', 'mankai-crm' ),
			'icon' => 'currency',
			'tone' => 'green',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Currency', 'mankai-crm' ),
					'hint'  => $locked ? __( 'Locked to US dollars for now.', 'mankai-crm' ) : __( 'Change it before you start billing: amounts already sent keep the currency they were sent in.', 'mankai-crm' ),
					'for'   => 'cps-currency',
				),
				$control
			),
		)
	);
}
