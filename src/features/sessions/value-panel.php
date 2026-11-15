<?php
/**
 * The Edit value panel's own pieces (session view > Actions > Edit value):
 * its Tax group and the payment plan preset it posts back.
 *
 * The panel itself is mankai_portal_admin_session_render_value_panel()
 * (edit-panels.php, which loads this file); its Summary is
 * mankai_portal_admin_session_render_value_summary() (value-summary.php), its
 * script assets/js/session-value-panel.js (loaded by panel-scripts.php) and its
 * CSS assets/css/surfaces/sessions-value.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The payment plan preset the panel posts back unchanged: the session's own
 * while it still exists, else Pay in full, else the first preset.
 *
 * @param array<string, mixed> $meta Session meta from the panel context.
 * @return string Preset key.
 */
function mankai_portal_admin_session_value_plan_preset( array $meta ) {
	$stored = sanitize_key( (string) ( $meta['payment_plan_preset'] ?? '' ) );
	if ( $stored && function_exists( 'mankai_portal_get_payment_plan_preset_by_key' ) && mankai_portal_get_payment_plan_preset_by_key( $stored ) ) {
		return $stored;
	}
	$presets = function_exists( 'mankai_portal_get_payment_plan_presets' ) ? (array) mankai_portal_get_payment_plan_presets() : array();
	foreach ( $presets as $preset ) {
		if ( is_array( $preset ) && 'pay_in_full' === sanitize_key( (string) ( $preset['key'] ?? '' ) ) ) {
			return 'pay_in_full';
		}
	}
	$first = ( ! empty( $presets[0] ) && is_array( $presets[0] ) ) ? sanitize_key( (string) ( $presets[0]['key'] ?? '' ) ) : '';
	return '' !== $first ? $first : 'pay_in_full';
}

/**
 * The Tax group: the rate the session keeps and since when, and a switch to
 * move it to today's rate.
 *
 * Shown when the session's type charges tax and the session has a locked
 * rate. The switch is the mankai_tax_allow_recalculation flag that
 * mankai_portal_persist_session_edit_from_post() saves; it shows while today's
 * rate differs, or while the flag is on so it can be turned off. Without the
 * switch nothing is posted and the flag stays as it is.
 *
 * @param int    $session_id Session post ID.
 * @param string $type_key   Session type key.
 * @return void
 */
function mankai_portal_admin_session_render_value_tax( $session_id, $type_key ) {
	$locked = function_exists( 'mankai_portal_get_locked_tax_rate' ) ? mankai_portal_get_locked_tax_rate( $session_id ) : null;
	if ( null === $locked || '' === (string) $type_key || ! function_exists( 'mankai_portal_session_type_taxes_enabled' ) || ! mankai_portal_session_type_taxes_enabled( $type_key ) ) {
		return;
	}
	$today     = function_exists( 'mankai_portal_get_sales_tax_rate_percent' ) ? (float) mankai_portal_get_sales_tax_rate_percent() : 0.0;
	$locked_at = function_exists( 'mankai_portal_get_locked_tax_rate_at' ) ? mankai_portal_get_locked_tax_rate_at( $session_id ) : null;
	$recalc    = function_exists( 'mankai_portal_entity_tax_recalculation_allowed' ) && mankai_portal_entity_tax_recalculation_allowed( $session_id );

	echo '<section class="cp-sv-details__group cp-se-value-tax">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Tax', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-se-value-tax__row">';
	echo '<p class="cp-se-value-tax__rate"><strong class="cp-se-value-tax__percent">' . esc_html( mankai_portal_admin_session_value_tax_percent( (float) $locked ) ) . '</strong>';
	echo '<span class="cp-se-value-tax__since">' . esc_html( mankai_portal_admin_session_value_tax_since( $locked_at ) ) . '</span></p>';
	if ( $recalc || abs( $today - (float) $locked ) > 0.001 ) {
		// The hidden 0 comes first so an unticked switch posts 0 and a ticked one posts 1.
		echo '<input type="hidden" name="cp_portal_session_meta[mankai_tax_allow_recalculation]" value="0" />';
		echo '<label class="crm-switch">';
		/* translators: %s: today's sales tax rate, e.g. 8.5% */
		echo '<span class="crm-switch__text">' . esc_html( sprintf( __( 'Use today’s rate (%s)', 'mankai-crm' ), mankai_portal_admin_session_value_tax_percent( $today ) ) ) . '</span>';
		echo '<input class="crm-switch__input" type="checkbox" role="switch" name="cp_portal_session_meta[mankai_tax_allow_recalculation]" value="1"' . checked( $recalc, true, false ) . ' />';
		echo '<span class="crm-switch__track" aria-hidden="true"></span>';
		echo '</label>';
	}
	echo '</div></section>';
}

/**
 * A tax rate as a short percentage: 7%, 8.5%, 8.25%.
 *
 * @param float $rate Rate in percent.
 * @return string
 */
function mankai_portal_admin_session_value_tax_percent( $rate ) {
	$number = rtrim( rtrim( number_format( (float) $rate, 3, '.', '' ), '0' ), '.' );
	/* translators: %s: a tax rate number, e.g. 8.25 */
	return sprintf( __( '%s%%', 'mankai-crm' ), $number );
}

/**
 * When the rate was locked, short: "Locked Sep 3" (with the year when it
 * isn't this year), or just "Locked" when the date is missing.
 *
 * @param string|null $locked_at Site-time MySQL datetime from mankai_portal_get_locked_tax_rate_at().
 * @return string
 */
function mankai_portal_admin_session_value_tax_since( $locked_at ) {
	if ( ! $locked_at || ! function_exists( 'mysql2date' ) ) {
		return __( 'Locked', 'mankai-crm' );
	}
	$format = mysql2date( 'Y', $locked_at, false ) === current_time( 'Y' ) ? 'M j' : 'M j, Y';
	/* translators: %s: the date the tax rate was locked, e.g. Sep 3 */
	return sprintf( __( 'Locked %s', 'mankai-crm' ), mysql2date( $format, $locked_at ) );
}
