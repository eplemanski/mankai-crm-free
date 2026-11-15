<?php
/**
 * Shared KPI summary cards for hub list pages (icon + label + value + optional sub).
 *
 * One cohesive look across every list table (Invoices, Sessions, Projects,
 * Session Types, Coupons, Gift Cards, Expenses, Payment Records, Print Orders).
 * Solid-color icon tiles (no glassmorphism). Styled by assets/css/desktop/_table-shell.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_ap_render_kpi_cards' ) ) {
	/**
	 * Echo a row of KPI summary cards above a list table.
	 *
	 * @param array<int,array<string,mixed>> $cards {
	 *     One entry per card.
	 *
	 *     @type string $label    Card label (e.g. "Total Invoices").
	 *     @type string $value    Pre-formatted main value (number_format_i18n / money string).
	 *     @type string $icon     Dashicon slug (with or without the "dashicons-" prefix).
	 *     @type string $tone     Icon tile color: blue|green|orange|purple|red|slate|teal. Default slate.
	 *     @type string $sub      Optional secondary line (e.g. dollar total).
	 *     @type string $sub_tone Optional sub color: success|danger|muted.
	 * }
	 * @param array<string,mixed>            $args { Optional aria-label and reporting-window caption.
	 *     @type string $aria_label   Region aria-label.
	 *     @type string $window_label Visible caption naming the reporting window
	 *                                these figures cover, e.g. "Last 6 months".
	 *                                B5-14: hubs that window their KPI query MUST
	 *                                pass this — an aria-label is disclosure for
	 *                                screen readers only, and a sighted user sees
	 *                                "Total Quotes: 14" sitting directly above 90
	 *                                unwindowed rows with nothing to explain it.
	 * }
	 */
	function mankai_ap_render_kpi_cards( array $cards, array $args = array() ) {
		$cards = array_values( array_filter( $cards, 'is_array' ) );
		if ( empty( $cards ) ) {
			return;
		}

		$aria          = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : __( 'Summary', 'mankai-crm' );
		$window        = isset( $args['window_label'] ) ? trim( (string) $args['window_label'] ) : '';
		$allowed_tones = array( 'blue', 'green', 'orange', 'purple', 'red', 'slate', 'teal' );
		$allowed_sub   = array( 'success', 'danger', 'muted' );

		if ( '' !== $window ) {
			// Typography is inlined rather than added to
			// assets/css/desktop/_table-shell.css because the shipped bundles in
			// assets/css/dist/ are generated artifacts that this change cannot
			// rebuild; the values mirror .cp-ap-kpi-card__label exactly so the
			// caption reads as part of the same card row.
			echo '<p class="cp-ap-kpi-cards__window" style="margin:0 0 6px;font-size:12px;font-weight:500;line-height:1.3;color:var(--ts-text-2, #64748b);">' . esc_html( $window ) . '</p>';
		}

		echo '<div class="cp-ap-kpi-cards" role="region" aria-label="' . esc_attr( $aria ) . '">';
		foreach ( $cards as $card ) {
			$label    = isset( $card['label'] ) ? (string) $card['label'] : '';
			$value    = isset( $card['value'] ) ? (string) $card['value'] : '';
			$icon     = isset( $card['icon'] ) ? sanitize_html_class( str_replace( 'dashicons-', '', (string) $card['icon'] ) ) : 'chart-bar';
			$tone     = ( isset( $card['tone'] ) && in_array( $card['tone'], $allowed_tones, true ) ) ? (string) $card['tone'] : 'slate';
			$sub      = isset( $card['sub'] ) ? (string) $card['sub'] : '';
			$sub_tone = ( isset( $card['sub_tone'] ) && in_array( $card['sub_tone'], $allowed_sub, true ) ) ? (string) $card['sub_tone'] : '';

			echo '<article class="cp-ap-kpi-card">';
			echo '<span class="cp-ap-kpi-card__icon cp-ap-kpi-card__icon--' . esc_attr( $tone ) . '" aria-hidden="true"><span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span></span>';
			echo '<div class="cp-ap-kpi-card__body">';
			echo '<span class="cp-ap-kpi-card__label">' . esc_html( $label ) . '</span>';
			echo '<span class="cp-ap-kpi-card__value">' . esc_html( $value ) . '</span>';
			if ( '' !== $sub ) {
				echo '<span class="cp-ap-kpi-card__sub' . ( $sub_tone ? ' cp-ap-kpi-card__sub--' . esc_attr( $sub_tone ) : '' ) . '">' . esc_html( $sub ) . '</span>';
			}
			echo '</div></article>';
		}
		echo '</div>';
	}
}

if ( ! function_exists( 'mankai_ap_kpi_window_start_ts' ) ) {
	/**
	 * Unix timestamp for the start of the standard KPI rolling window (last 6 months).
	 *
	 * @param int $months Months back (default 6).
	 * @return int
	 */
	function mankai_ap_kpi_window_start_ts( $months = 6 ) {
		$months = max( 1, (int) $months );
		return (int) strtotime( '-' . $months . ' months', current_time( 'timestamp' ) );
	}
}
