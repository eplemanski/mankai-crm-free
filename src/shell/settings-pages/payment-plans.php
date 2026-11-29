<?php
/**
 * Settings > Billing & Tax > Payment plans: when the balance is due, payment reminders, and the payment plan
 * presets, built as nodes (settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same
 * list. The presets' Add and Remove and the reminders' card switch are settings.js. Saved by the `invoicing` step
 * of settings-save.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment plans page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_payment_plans() {
	mankai_settings_print( mankai_admin_portal_settings_payment_plans_nodes() );
}

/**
 * Payment plans page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_payment_plans_nodes() {
	$pf      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$booking = is_array( $pf['booking'] ?? null ) ? $pf['booking'] : array();
	$default = function_exists( 'mankai_portal_get_portal_foundation_defaults' ) ? (int) ( mankai_portal_get_portal_foundation_defaults()['booking']['pay_in_full_balance_due_days_before_session'] ?? 14 ) : 14;
	$days    = isset( $booking['pay_in_full_balance_due_days_before_session'] ) ? min( 365, max( 0, absint( $booking['pay_in_full_balance_due_days_before_session'] ) ) ) : $default;

	$nodes = array();
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) {
		$nodes[] = mankai_settings_n_card(
			'cps-sec-balance-due',
			__( 'Balance due', 'mankai-crm' ),
			array(
				'desc' => __( 'For sessions paid in full or with a deposit: when the rest is due. Sessions billed in milestones use their own dates.', 'mankai-crm' ),
				'icon' => 'clock',
				'tone' => 'green',
			),
			array(
				mankai_admin_portal_settings_days_row_node(
					array(
						'id'    => 'cps-bk-payinfull-due',
						'name'  => 'cps[booking][pay_in_full_balance_due_days_before_session]',
						'value' => $days,
						'label' => __( 'The balance is due', 'mankai-crm' ),
						'hint'  => __( 'Clients are reminded from then on. It only counts as late after the session date. Use 0 for the session date.', 'mankai-crm' ),
						'unit'  => __( 'days before the session', 'mankai-crm' ),
					)
				),
			)
		);
	}
	$nodes[] = mankai_admin_portal_settings_payment_reminders_node();
	$nodes[] = mankai_admin_portal_settings_payment_plan_presets_node( is_array( $pf['payment_plan_presets'] ?? null ) ? $pf['payment_plan_presets'] : array() );
	return $nodes;
}

/**
 * Payment reminders: on or off, and when they go (`invoicing.reminders`, sent by
 * src/shared/payment-reminder-runner.php).
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_payment_reminders_node() {
	$cfg  = function_exists( 'mankai_portal_pay_reminders_settings' ) ? mankai_portal_pay_reminders_settings() : array();
	$on   = ! empty( $cfg['enabled'] );
	$body = array(
		mankai_admin_portal_settings_days_row_node(
			array(
				'id'    => 'cps-pay-reminders-before',
				'name'  => 'cps[invoicing][reminders][days_before]',
				'value' => (int) ( $cfg['days_before'] ?? 3 ),
				'label' => __( 'Before the due date', 'mankai-crm' ),
				'hint'  => __( 'Use 0 to skip this one. There’s always one on the due date.', 'mankai-crm' ),
				'unit'  => __( 'days before', 'mankai-crm' ),
				'max'   => 30,
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'After the due date', 'mankai-crm' ),
				'hint'  => __( 'Up to three, like 3, 7, 14. Leave it empty for none.', 'mankai-crm' ),
				'for'   => 'cps-pay-reminders-late',
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => 'cps-pay-reminders-late',
						'name'        => 'cps[invoicing][reminders][late_days]',
						'value'       => implode( ', ', array_map( 'intval', (array) ( $cfg['late_days'] ?? array() ) ) ),
						'placeholder' => '3, 7, 14',
						'suffix'      => __( 'days late', 'mankai-crm' ),
						'size'        => 'medium',
						'attrs'       => array(
							'inputmode'        => 'numeric',
							'aria-describedby' => 'cps-pay-reminders-late-hint',
						),
					)
				),
			)
		),
	);
	// Said once, after a save: which late days were left out and why.
	$left = get_transient( 'mankai_portal_pay_reminders_late_note' );
	if ( is_array( $left ) && $left ) {
		if ( empty( $GLOBALS['mankai_app_settings_reading'] ) ) { // The drawn page reads it and leaves it (it expires).
			delete_transient( 'mankai_portal_pay_reminders_late_note' );
		}
		/* translators: %s: the days left out, like "14" or "14, 21" */
		$body[] = mankai_settings_n_notice( sprintf( __( 'Left out %s. Up to three late reminders go per due date, each 1 to 30 days late.', 'mankai-crm' ), implode( ', ', array_map( 'intval', $left ) ) ), 'warn' );
	}
	return mankai_settings_n_card(
		'cps-sec-pay-reminders',
		__( 'Payment reminders', 'mankai-crm' ),
		array(
			'desc'  => __( 'Emails your clients about payments that are coming up or late, and posts the reminder in Messages. They stop once it’s paid, and nothing due more than 30 days ago is reminded.', 'mankai-crm' ),
			'icon'  => 'bell',
			'tone'  => 'green',
			'class' => $on ? '' : 'is-off',
		),
		$body,
		array(
			mankai_settings_n_switch(
				'cps[invoicing][reminders][enabled]',
				$on,
				array(
					'id'    => 'cps-pay-reminders-on',
					'label' => __( 'Send payment reminders', 'mankai-crm' ),
					'attrs' => array( 'data-cps-card-switch' => true ),
				)
			),
		)
	);
}

/**
 * Payment plan presets: ready-made ways to split a bill, each a row to edit or remove. Rows post as
 * cps[payment_plan_presets][n][...]; cps[payment_plan_presets_present] tells the save "every row removed" apart
 * from "not on this page". The template's row (index __INDEX__) is what Add puts in.
 *
 * @param array<int,array<string,mixed>> $presets Stored presets.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_payment_plan_presets_node( array $presets ) {
	$rows = array();
	foreach ( array_values( $presets ) as $idx => $preset ) {
		$rows[] = mankai_admin_portal_settings_payment_plan_preset_node( (string) $idx, is_array( $preset ) ? $preset : array() );
	}
	return mankai_settings_n_card(
		'cps-sec-payment-plans',
		__( 'Payment plan presets', 'mankai-crm' ),
		array(
			'desc' => __( 'Ready-made ways to split a bill. You pick one when you set up a session or an invoice.', 'mankai-crm' ),
			'icon' => 'layers',
			'tone' => 'green',
		),
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'cps[payment_plan_presets_present]',
					'value' => '1',
				)
			),
			mankai_settings_n_el(
				'div',
				array(
					'class'                     => 'cps-presets',
					'data-cp-payment-plan-body' => '1',
					'data-next-index'           => (string) count( $presets ),
				),
				$rows
			),
			mankai_settings_n_el(
				'p',
				array(
					'class'                  => 'cps-presets__empty',
					'data-cps-presets-empty' => true,
					'hidden'                 => (bool) $presets,
				),
				array( __( 'No presets. Saving with none brings back the standard ones.', 'mankai-crm' ) )
			),
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-presets__foot' ),
				array(
					mankai_settings_n_el(
						'button',
						array(
							'type'                         => 'button',
							'class'                        => 'crm-btn crm-btn--secondary crm-btn--sm',
							'data-cp-add-payment-plan-row' => '1',
						),
						array( __( 'Add a preset', 'mankai-crm' ) )
					),
				)
			),
			mankai_settings_n_el(
				'template',
				array( 'id' => 'cp-portal-payment-plan-row-template' ),
				array( mankai_admin_portal_settings_payment_plan_preset_node( '__INDEX__', array() ) )
			),
		)
	);
}

/**
 * One payment plan preset. A pay-in-full preset has no deposit or monthly payments, so those fields are switched
 * off for it.
 *
 * @param string              $index Row index ('__INDEX__' in the template).
 * @param array<string,mixed> $item  Stored preset.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_payment_plan_preset_node( $index, array $item ) {
	$index   = preg_replace( '/[^A-Za-z0-9_\-]+/', '', (string) $index );
	$index   = '' !== $index ? $index : '0';
	$n       = 'cps[payment_plan_presets][' . $index . ']';
	$mode    = 'deposit_and_plan' === ( $item['payment_mode'] ?? '' ) ? 'deposit_and_plan' : 'pay_in_full';
	$full    = 'pay_in_full' === $mode;
	$numbers = array(
		array( 'deposit_percent', (string) ( $item['deposit_percent'] ?? '0' ), __( '% deposit', 'mankai-crm' ), __( 'Deposit percent', 'mankai-crm' ), 100, 1 ),
		array( 'plan_months', (string) (int) ( $item['plan_months'] ?? 0 ), __( 'months', 'mankai-crm' ), __( 'Number of monthly payments', 'mankai-crm' ), 120, 1 ),
		array( 'finance_charge_percent', (string) ( $item['finance_charge_percent'] ?? '0' ), __( '% plan fee', 'mankai-crm' ), __( 'Payment plan fee percent', 'mankai-crm' ), 100, 0.01 ),
	);
	$terms   = array(
		mankai_settings_n_select(
			array(
				'name'    => $n . '[payment_mode]',
				'value'   => $mode,
				'size'    => 'full',
				'options' => array(
					'pay_in_full'      => __( 'Pay in full', 'mankai-crm' ),
					'deposit_and_plan' => __( 'Deposit and monthly', 'mankai-crm' ),
				),
				'attrs'   => array(
					'data-cps-preset-mode' => true,
					'aria-label'           => __( 'How it’s paid', 'mankai-crm' ),
				),
			)
		),
	);
	foreach ( $numbers as $num ) {
		$terms[] = mankai_settings_n_input(
			array(
				'type'   => 'number',
				'name'   => $n . '[' . $num[0] . ']',
				'value'  => $num[1],
				'suffix' => $num[2],
				'attrs'  => array(
					'min'                 => 0,
					'max'                 => $num[4],
					'step'                => $num[5],
					'aria-label'          => $num[3],
					'disabled'            => $full,
					'data-cps-preset-num' => true,
				),
			)
		);
	}
	// Pay in full has no deposit, months or fee: this line stands in for those boxes.
	$terms[] = mankai_settings_n_el( 'span', array( 'class' => 'cps-preset__full-note' ), array( __( 'The whole amount in one payment.', 'mankai-crm' ) ) );

	return mankai_settings_n_el(
		'div',
		array(
			'class'           => 'cps-preset' . ( $full ? ' is-full' : '' ),
			'data-cps-preset' => true,
		),
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => $n . '[key]',
					'value' => sanitize_key( (string) ( $item['key'] ?? '' ) ),
					'class' => 'cp-pp-key-hidden',
				)
			),
			mankai_admin_portal_settings_payment_plan_preset_name_node( $n, $item ),
			mankai_settings_n_el( 'div', array( 'class' => 'cps-preset__terms' ), $terms ),
		)
	);
}

/**
 * A preset's name and its Remove button.
 *
 * @param string              $n    The row's field name prefix.
 * @param array<string,mixed> $item Stored preset.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_payment_plan_preset_name_node( $n, array $item ) {
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-preset__name' ),
		array(
			mankai_settings_n_input(
				array(
					'name'        => $n . '[label]',
					'value'       => sanitize_text_field( (string) ( $item['label'] ?? '' ) ),
					'placeholder' => __( 'Preset name, like 50% deposit + 6 months', 'mankai-crm' ),
					'attrs'       => array(
						'data-cp-pp-label' => true,
						'aria-label'       => __( 'Preset name', 'mankai-crm' ),
					),
				)
			),
			mankai_settings_n_el(
				'button',
				array(
					'type'                   => 'button',
					'class'                  => 'cps-preset__remove',
					'data-cps-preset-remove' => true,
					'aria-label'             => __( 'Remove this preset', 'mankai-crm' ),
				),
				array(
					mankai_settings_n_el(
						'svg',
						array(
							'viewBox'        => '0 0 24 24',
							'width'          => '16',
							'height'         => '16',
							'fill'           => 'none',
							'stroke'         => 'currentColor',
							'stroke-width'   => '2',
							'stroke-linecap' => 'round',
							'aria-hidden'    => 'true',
							'focusable'      => 'false',
						),
						array( mankai_settings_n_el( 'path', array( 'd' => 'M18 6L6 18M6 6l12 12' ) ) )
					),
				)
			),
		)
	);
}
