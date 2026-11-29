<?php
/**
 * Portal foundation settings: the sanitizer's sections.
 *
 * Sweep 5 split mankai_portal_sanitize_portal_foundation_settings() (core/settings.php) into one function per
 * group of settings, called in the order the one function ran them. Every rule is unchanged. The session
 * type rows are in core/settings-sanitize-session-types.php.
 *
 * Loaded from settings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitizes the site currency.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return string The clean currency code.
 */
function mankai_portal_sanitize_foundation_currency( $settings, $defaults ) {
	if ( function_exists( 'mankai_portal_sanitize_currency_meta' ) ) {
		return mankai_portal_sanitize_currency_meta( $settings['currency'] ?? $defaults['currency'] );
	}
	$raw_currency = strtoupper( sanitize_text_field( (string) ( $settings['currency'] ?? $defaults['currency'] ) ) );
	$supported    = function_exists( 'mankai_portal_get_supported_currencies' ) ? mankai_portal_get_supported_currencies() : array( 'USD' => true );
	$currency     = isset( $supported[ $raw_currency ] ) ? $raw_currency : $defaults['currency'];
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}
	return $currency;
}

/**
 * Reads the stored currency and says whether the site currency is changing.
 *
 * A booking form snapshots the site currency on the day it is saved. When the site currency changes, forms
 * still mirroring the OLD site currency follow it; a form deliberately set to some other currency is left
 * alone.
 *
 * @param string $currency The clean currency the settings being saved carry.
 * @return array{current:string,old:string,changed:bool} The new currency, the stored one, and whether they differ.
 */
function mankai_portal_foundation_currency_change( $currency ) {
	$stored_pf        = get_option( defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings', array() );
	$old_currency     = is_array( $stored_pf ) ? strtoupper( sanitize_text_field( (string) ( $stored_pf['currency'] ?? '' ) ) ) : '';
	$currency_changed = '' !== $old_currency && $old_currency !== $currency;
	return array(
		'current' => $currency,
		'old'     => $old_currency,
		'changed' => $currency_changed,
	);
}

/**
 * Sanitizes the `theme` group: colors, status pill colors, typography, shell sizing, layout, radius and spacing.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return array<string,mixed> The clean `theme` group.
 */
function mankai_portal_sanitize_foundation_theme( $settings, $defaults ) {
	$theme = $defaults['theme'];

	$theme_colors = is_array( $settings['theme']['colors'] ?? null ) ? $settings['theme']['colors'] : array();
	foreach ( $defaults['theme']['colors'] as $key => $default_color ) {
		$theme['colors'][ $key ] = mankai_portal_portal_foundation_sanitize_color( $theme_colors[ $key ] ?? $default_color, $default_color );
	}

	$status_colors = is_array( $settings['theme']['status_pills'] ?? null ) ? $settings['theme']['status_pills'] : array();
	foreach ( $defaults['theme']['status_pills'] as $key => $default_color ) {
		$theme['status_pills'][ $key ] = mankai_portal_portal_foundation_sanitize_color( $status_colors[ $key ] ?? $default_color, $default_color );
	}

	$typography                                 = is_array( $settings['theme']['typography'] ?? null ) ? $settings['theme']['typography'] : array();
	$theme['typography']['heading_font_family'] = mankai_portal_portal_foundation_sanitize_font_stack( $typography['heading_font_family'] ?? $defaults['theme']['typography']['heading_font_family'], $defaults['theme']['typography']['heading_font_family'] );
	$theme['typography']['body_font_family']    = mankai_portal_portal_foundation_sanitize_font_stack( $typography['body_font_family'] ?? $defaults['theme']['typography']['body_font_family'], $defaults['theme']['typography']['body_font_family'] );
	$theme['typography']['button_font_family']  = mankai_portal_portal_foundation_sanitize_font_stack( $typography['button_font_family'] ?? $defaults['theme']['typography']['button_font_family'], $defaults['theme']['typography']['button_font_family'] );
	$theme['typography']['base_font_size']      = max( 12, min( 24, absint( $typography['base_font_size'] ?? $defaults['theme']['typography']['base_font_size'] ) ) );
	$theme['typography']['heading_weight']      = max( 100, min( 900, (int) ( round( absint( $typography['heading_weight'] ?? $defaults['theme']['typography']['heading_weight'] ) / 100 ) * 100 ) ) );
	$theme['typography']['body_weight']         = max( 100, min( 900, (int) ( round( absint( $typography['body_weight'] ?? $defaults['theme']['typography']['body_weight'] ) / 100 ) * 100 ) ) );
	$theme['typography']['button_weight']       = max( 100, min( 900, (int) ( round( absint( $typography['button_weight'] ?? $defaults['theme']['typography']['button_weight'] ) / 100 ) * 100 ) ) );

	$shell_sizing                           = is_array( $settings['theme']['shell_sizing'] ?? null ) ? $settings['theme']['shell_sizing'] : array();
	$theme['shell_sizing']['sidebar_width'] = max( 180, min( 420, absint( $shell_sizing['sidebar_width'] ?? $defaults['theme']['shell_sizing']['sidebar_width'] ) ) );
	$theme['shell_sizing']['topbar_height'] = max( 44, min( 180, absint( $shell_sizing['topbar_height'] ?? $defaults['theme']['shell_sizing']['topbar_height'] ) ) );
	$theme['shell_sizing']['footer_height'] = max( 36, min( 180, absint( $shell_sizing['footer_height'] ?? $defaults['theme']['shell_sizing']['footer_height'] ) ) );

	$theme['layout']['full_height_app_shell'] = 1;

	$radius                           = is_array( $settings['theme']['radius'] ?? null ) ? $settings['theme']['radius'] : array();
	$theme['radius']['global_radius'] = max( 0, min( 40, absint( $radius['global_radius'] ?? $defaults['theme']['radius']['global_radius'] ) ) );
	$theme['radius']['card_radius']   = max( 0, min( 48, absint( $radius['card_radius'] ?? $defaults['theme']['radius']['card_radius'] ) ) );
	$theme['radius']['input_radius']  = max( 0, min( 48, absint( $radius['input_radius'] ?? $defaults['theme']['radius']['input_radius'] ) ) );
	$theme['radius']['pill_radius']   = max( 0, min( 999, absint( $radius['pill_radius'] ?? $defaults['theme']['radius']['pill_radius'] ) ) );

	$spacing       = is_array( $settings['theme']['spacing'] ?? null ) ? $settings['theme']['spacing'] : array();
	$spacing_scale = sanitize_key( (string) ( $spacing['scale'] ?? $defaults['theme']['spacing']['scale'] ) );
	if ( ! in_array( $spacing_scale, array( 'compact', 'comfortable', 'spacious' ), true ) ) {
		$spacing_scale = $defaults['theme']['spacing']['scale'];
	}
	$theme['spacing']['scale'] = $spacing_scale;

	return $theme;
}

/**
 * Sanitizes the `booking` group: the public booking and gift card slugs, the services page copy and the
 * balance-due lead time.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return array<string,mixed> The clean `booking` group.
 */
function mankai_portal_sanitize_foundation_booking( $settings, $defaults ) {
	$clean_booking = $defaults['booking'];

	$booking                           = is_array( $settings['booking'] ?? null ) ? $settings['booking'] : array();
	$clean_booking['base_slug']        = sanitize_title( (string) ( $booking['base_slug'] ?? $defaults['booking']['base_slug'] ) );
	$clean_booking['default_redirect'] = esc_url_raw( (string) ( $booking['default_redirect'] ?? $defaults['booking']['default_redirect'] ) );
	if ( '' === $clean_booking['base_slug'] ) {
		$clean_booking['base_slug'] = 'book';
	}
	$gc_slug                  = sanitize_title( (string) ( $booking['gc_slug'] ?? 'gift-cards' ) );
	$clean_booking['gc_slug'] = '' !== $gc_slug ? $gc_slug : 'gift-cards';

	// Services page copy. The title never sanitizes away to nothing - an empty
	// h1 on the public `/book/` page would read as a broken site - but the intro
	// is genuinely optional.
	$services_title                  = sanitize_text_field( (string) ( $booking['services_title'] ?? $defaults['booking']['services_title'] ) );
	$clean_booking['services_title'] = '' !== trim( $services_title ) ? trim( $services_title ) : (string) $defaults['booking']['services_title'];
	$clean_booking['services_intro'] = trim( sanitize_textarea_field( (string) ( $booking['services_intro'] ?? $defaults['booking']['services_intro'] ) ) );

	$def_due_days = isset( $defaults['booking']['pay_in_full_balance_due_days_before_session'] )
		? absint( $defaults['booking']['pay_in_full_balance_due_days_before_session'] )
		: 14;
	$due_days_raw = isset( $booking['pay_in_full_balance_due_days_before_session'] )
		? absint( $booking['pay_in_full_balance_due_days_before_session'] )
		: $def_due_days;
	$clean_booking['pay_in_full_balance_due_days_before_session'] = min( 365, max( 0, $due_days_raw ) );

	return $clean_booking;
}

/**
 * Sanitizes the `features` group: one on/off flag for each feature the defaults list.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return array<string,mixed> The clean `features` group.
 */
function mankai_portal_sanitize_foundation_features( $settings, $defaults ) {
	$features       = $defaults['features'];
	$feature_values = is_array( $settings['features'] ?? null ) ? $settings['features'] : array();
	foreach ( $defaults['features'] as $feature_key => $default_state ) {
		$features[ $feature_key ] = mankai_portal_portal_foundation_sanitize_bool( $feature_values[ $feature_key ] ?? $default_state );
	}
	return $features;
}

/**
 * Sanitizes the `shell` group: branding, logos, the sidebar and support calls to action, the avatar choice
 * and the menu items.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return array<string,mixed> The clean `shell` group.
 */
function mankai_portal_sanitize_foundation_shell( $settings, $defaults ) {
	$clean_shell = $defaults['shell'];

	$shell = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	// Empty brand_text is allowed - UI resolves to site title via mankai_portal_get_resolved_shell_brand_text().
	$clean_shell['brand_text']       = sanitize_text_field( (string) ( $shell['brand_text'] ?? $defaults['shell']['brand_text'] ) );
	$clean_shell['logo_url']         = esc_url_raw( (string) ( $shell['logo_url'] ?? $defaults['shell']['logo_url'] ) );
	$clean_shell['logo_url_light']   = esc_url_raw( (string) ( $shell['logo_url_light'] ?? $defaults['shell']['logo_url_light'] ) );
	$clean_shell['show_menu_labels'] = mankai_portal_portal_foundation_sanitize_bool( $shell['show_menu_labels'] ?? $defaults['shell']['show_menu_labels'] );
	$clean_shell['show_logout']      = mankai_portal_portal_foundation_sanitize_bool( $shell['show_logout'] ?? $defaults['shell']['show_logout'] );

	$clean_shell['sidebar_cta_enabled'] = mankai_portal_portal_foundation_sanitize_bool( $shell['sidebar_cta_enabled'] ?? $defaults['shell']['sidebar_cta_enabled'] );
	$clean_shell['sidebar_cta_text']    = sanitize_text_field( (string) ( $shell['sidebar_cta_text'] ?? $defaults['shell']['sidebar_cta_text'] ) );
	$clean_shell['sidebar_cta_url']     = esc_url_raw( (string) ( $shell['sidebar_cta_url'] ?? $defaults['shell']['sidebar_cta_url'] ) );
	$clean_shell['sidebar_cta_subtext'] = sanitize_text_field( (string) ( $shell['sidebar_cta_subtext'] ?? $defaults['shell']['sidebar_cta_subtext'] ) );
	$clean_shell['support_cta_kicker']  = sanitize_text_field( (string) ( $shell['support_cta_kicker'] ?? $defaults['shell']['support_cta_kicker'] ) );
	$clean_shell['support_cta_heading'] = sanitize_text_field( (string) ( $shell['support_cta_heading'] ?? $defaults['shell']['support_cta_heading'] ) );
	$clean_shell['support_cta_subtext'] = sanitize_text_field( (string) ( $shell['support_cta_subtext'] ?? $defaults['shell']['support_cta_subtext'] ) );
	$clean_shell['support_cta_btn']     = sanitize_text_field( (string) ( $shell['support_cta_btn'] ?? $defaults['shell']['support_cta_btn'] ) );
	$clean_shell['support_cta_image']   = esc_url_raw( (string) ( $shell['support_cta_image'] ?? $defaults['shell']['support_cta_image'] ) );

	$avatar_behavior = sanitize_key( (string) ( $shell['avatar_behavior'] ?? $defaults['shell']['avatar_behavior'] ) );
	if ( ! in_array( $avatar_behavior, array( 'initials', 'gravatar', 'none' ), true ) ) {
		$avatar_behavior = $defaults['shell']['avatar_behavior'];
	}
	$clean_shell['avatar_behavior'] = $avatar_behavior;

	$clean_shell['menu_items'] = mankai_portal_sanitize_foundation_menu_items( $shell );

	return $clean_shell;
}

/**
 * Sanitizes the shell menu items: the shipped items, overlaid with the posted ones, in order.
 *
 * @param array<string,mixed> $shell The raw `shell` group (already known to be an array).
 * @return array<int,array<string,mixed>> The clean menu items.
 */
function mankai_portal_sanitize_foundation_menu_items( $shell ) {
	$default_menu_items = mankai_i18n_with( 'client', 'mankai_portal_portal_foundation_default_shell_menu_items' );
	$menu_map           = array();
	foreach ( $default_menu_items as $default_item ) {
		$key = (string) ( $default_item['key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$menu_map[ $key ] = $default_item;
	}

	$posted_menu_items = is_array( $shell['menu_items'] ?? null ) ? $shell['menu_items'] : array();
	foreach ( $posted_menu_items as $index => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$key = mankai_portal_portal_foundation_sanitize_machine_key( $item['key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}

		$existing = isset( $menu_map[ $key ] ) && is_array( $menu_map[ $key ] ) ? $menu_map[ $key ] : array(
			'key'     => $key,
			'label'   => ucwords( str_replace( '_', ' ', $key ) ),
			'icon'    => '',
			'order'   => ( (int) $index + 1 ) * 10,
			'enabled' => 1,
		);

		$icon = strtolower( sanitize_text_field( (string) ( $item['icon'] ?? ( $existing['icon'] ?? '' ) ) ) );
		$icon = preg_replace( '/[^a-z0-9\-_ ]+/', '', $icon );
		$icon = trim( (string) preg_replace( '/\s+/', ' ', (string) $icon ) );

		$label = sanitize_text_field( (string) ( $item['label'] ?? ( $existing['label'] ?? '' ) ) );
		if ( '' === $label ) {
			$label = ucwords( str_replace( '_', ' ', $key ) );
		}

		$menu_map[ $key ] = array(
			'key'     => $key,
			'label'   => $label,
			'icon'    => $icon,
			'order'   => isset( $item['order'] ) ? (int) $item['order'] : (int) ( $existing['order'] ?? 0 ),
			'enabled' => mankai_portal_portal_foundation_sanitize_bool( $item['enabled'] ?? ( $existing['enabled'] ?? 1 ) ),
		);
	}

	$menu_items = array_values( $menu_map );
	usort(
		$menu_items,
		function ( $a, $b ) {
			$cmp = ( (int) ( $a['order'] ?? 0 ) ) <=> ( (int) ( $b['order'] ?? 0 ) );
			if ( 0 !== $cmp ) {
				return $cmp;
			}
			return strnatcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
		}
	);
	return $menu_items;
}

/**
 * Sanitizes the payment plan presets (portal foundation settings). Values map to existing session meta keys.
 * No usable preset falls back to the shipped list.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @return array<int,array<string,mixed>> The clean presets.
 */
function mankai_portal_sanitize_foundation_payment_presets( $settings ) {
	$raw_pp        = is_array( $settings['payment_plan_presets'] ?? null ) ? $settings['payment_plan_presets'] : array();
	$clean_presets = array();
	foreach ( $raw_pp as $pr ) {
		if ( ! is_array( $pr ) ) {
			continue;
		}
		$pkey = sanitize_key( (string) ( $pr['key'] ?? '' ) );
		if ( '' === $pkey ) {
			continue;
		}
		$pmode = sanitize_key( (string) ( $pr['payment_mode'] ?? 'pay_in_full' ) );
		if ( ! in_array( $pmode, array( 'pay_in_full', 'deposit_and_plan' ), true ) ) {
			$pmode = 'pay_in_full';
		}
		$clean_presets[] = array(
			'key'                    => $pkey,
			'label'                  => sanitize_text_field( (string) ( $pr['label'] ?? '' ) ),
			'payment_mode'           => $pmode,
			'deposit_percent'        => mankai_portal_sanitize_decimal( $pr['deposit_percent'] ?? '0' ),
			'plan_months'            => max( 0, absint( $pr['plan_months'] ?? 0 ) ),
			'finance_charge_percent' => mankai_portal_sanitize_decimal( $pr['finance_charge_percent'] ?? '0' ),
		);
	}
	if ( empty( $clean_presets ) && function_exists( 'mankai_portal_get_default_payment_plan_presets' ) ) {
		$clean_presets = array_values( mankai_portal_get_default_payment_plan_presets() );
	}
	return $clean_presets;
}

/**
 * Sanitizes the `form_styles` group: the booking form accent color, corner radius and button style.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @return array<string,string> The clean `form_styles` group.
 */
function mankai_portal_sanitize_foundation_form_styles( $settings ) {
	$fs = is_array( $settings['form_styles'] ?? null ) ? $settings['form_styles'] : array();
	return array(
		'accent_color'  => mankai_portal_portal_foundation_sanitize_color( $fs['accent_color'] ?? '', '' ),
		'border_radius' => (string) max( 0, min( 24, absint( $fs['border_radius'] ?? 8 ) ) ),
		'button_style'  => in_array( $fs['button_style'] ?? '', array( 'filled', 'rounded' ), true ) ? $fs['button_style'] : 'filled',
	);
}

/**
 * Sanitizes the `support_page` group. Only the login escape-hatch email is kept; the support form copy is
 * retired.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @return array<string,string> The clean `support_page` group.
 */
function mankai_portal_sanitize_foundation_support_page( $settings ) {
	$sp_raw = isset( $settings['support_page'] ) && is_array( $settings['support_page'] ) ? $settings['support_page'] : array();
	return array(
		'support_email' => sanitize_email( (string) ( $sp_raw['support_email'] ?? '' ) ),
	);
}

/**
 * Sanitizes the `gift_cards` group: the gift card accent color.
 *
 * @param array<string,mixed> $settings Raw settings being sanitized.
 * @param array<string,mixed> $defaults Foundation defaults.
 * @return array<string,string> The clean `gift_cards` group.
 */
function mankai_portal_sanitize_foundation_gift_cards( $settings, $defaults ) {
	$gc_raw = is_array( $settings['gift_cards'] ?? null ) ? $settings['gift_cards'] : array();
	$gc_def = $defaults['gift_cards'] ?? array( 'accent' => '#0a0a0a' );
	return array(
		'accent' => mankai_portal_portal_foundation_sanitize_color( $gc_raw['accent'] ?? ( $gc_def['accent'] ?? '#0a0a0a' ), (string) ( $gc_def['accent'] ?? '#0a0a0a' ) ),
	);
}
