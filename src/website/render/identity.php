<?php
/**
 * Shared studio identity renderer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allowed identity field keys.
 *
 * @return array<int,string>
 */
function mankai_website_render_identity_field_keys() {
	if ( function_exists( 'mankai_website_identity_keys' ) ) {
		$keys = mankai_website_identity_keys();
		return is_array( $keys ) ? $keys : array();
	}
	return array(
		'studio_name',
		'logo_light_id',
		'logo_dark_id',
		'email',
		'phone',
		'address',
		'hours',
		'social_instagram',
		'social_facebook',
		'social_pinterest',
		'social_tiktok',
		'primary_cta_label',
		'primary_cta_url',
		'client_access_label',
		'client_access_url',
		'newsletter_url',
	);
}

/**
 * Studio identity block.
 *
 * @param array<string,mixed> $args fields, layout, show_social, lede.
 * @return string
 */
function mankai_website_render_identity( $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$args = is_array( $args ) ? $args : array();

	if ( array_key_exists( 'identity', $args ) && is_array( $args['identity'] ) ) {
		$identity = $args['identity'];
	} else {
		$identity = mankai_website_render_identity_data();
	}
	$allowed = mankai_website_render_identity_field_keys();
	$fields  = array();
	if ( array_key_exists( 'fields', $args ) && is_array( $args['fields'] ) ) {
		foreach ( $args['fields'] as $key ) {
			$key = (string) $key;
			if ( in_array( $key, $allowed, true ) ) {
				$fields[] = $key;
			}
		}
	} else {
		$fields = $allowed;
	}

	$layout = function_exists( 'mankai_website_identity_resolve_variant' )
		? mankai_website_identity_resolve_variant( isset( $args['layout'] ) ? (string) $args['layout'] : '', $args )
		: 'stack';
	if ( ! in_array( $layout, array( 'stack', 'inline', 'channels', 'card', 'map-adjacent' ), true ) ) {
		$layout = 'stack';
	}
	$show_social = array_key_exists( 'show_social', $args ) ? mankai_website_render_bool( $args['show_social'], true ) : true;
	$lede        = isset( $args['lede'] ) ? trim( (string) $args['lede'] ) : '';

	$name    = in_array( 'studio_name', $fields, true ) ? (string) ( $identity['studio_name'] ?? '' ) : '';
	$address = in_array( 'address', $fields, true ) ? (string) ( $identity['address'] ?? '' ) : '';
	$hours   = in_array( 'hours', $fields, true ) ? (string) ( $identity['hours'] ?? '' ) : '';
	$phone   = in_array( 'phone', $fields, true ) ? (string) ( $identity['phone'] ?? '' ) : '';
	$email   = in_array( 'email', $fields, true ) ? (string) ( $identity['email'] ?? '' ) : '';

	$social_keys     = array( 'social_instagram', 'social_facebook', 'social_pinterest', 'social_tiktok' );
	$explicit_fields = isset( $args['fields'] ) && is_array( $args['fields'] ) && $args['fields'];
	$social          = array();
	if ( $show_social ) {
		foreach ( $social_keys as $skey ) {
			if ( $explicit_fields && ! in_array( $skey, $fields, true ) ) {
				continue;
			}
			$href = isset( $identity[ $skey ] ) ? (string) $identity[ $skey ] : '';
			if ( '' !== $href ) {
				$social[ str_replace( 'social_', '', $skey ) ] = $href;
			}
		}
	}

	$has = ( '' !== $name || '' !== $address || '' !== $hours || '' !== $phone || '' !== $email || array() !== $social || '' !== $lede );
	if ( ! $has ) {
		return mankai_website_render_empty( __( 'Studio details will appear here.', 'mankai-crm' ) );
	}

	$html = '<div class="mk-identity mk-identity--' . mankai_website_render_esc_attr( $layout ) . '" data-mk-variant="' . mankai_website_render_esc_attr( $layout ) . '">';
	if ( 'card' === $layout ) {
		$html .= '<div class="mk-identity__card">';
	}
	if ( '' !== $name ) {
		$html .= '<p class="mk-identity__name">' . mankai_website_render_esc_html( $name ) . '</p>';
	}
	if ( '' !== $lede ) {
		$html .= '<p class="mk-identity__lede">' . mankai_website_render_esc_html( $lede ) . '</p>';
	}
	if ( 'channels' === $layout ) {
		$channels = array();
		if ( '' !== $email ) {
			$channels[] = array(
				'label' => __( 'Email', 'mankai-crm' ),
				'value' => $email,
				'url'   => 'mailto:' . $email,
			);
		}
		if ( '' !== $phone ) {
			$tel        = preg_replace( '/[^0-9+]/', '', $phone );
			$channels[] = array(
				'label' => __( 'Phone', 'mankai-crm' ),
				'value' => $phone,
				'url'   => '' !== (string) $tel ? 'tel:' . $tel : '',
			);
		}
		if ( '' !== $address ) {
			$channels[] = array(
				'label' => __( 'Studio', 'mankai-crm' ),
				'value' => $address,
				'url'   => '',
			);
		}
		if ( '' !== $hours ) {
			$channels[] = array(
				'label' => _x( 'Hours', 'business opening hours', 'mankai-crm' ),
				'value' => $hours,
				'url'   => '',
			);
		}
		if ( $channels ) {
			$html .= '<ul class="mk-identity__channels">';
			foreach ( $channels as $channel ) {
				$html .= '<li class="mk-identity__channel">';
				$html .= '<span class="mk-identity__channel-label">' . mankai_website_render_esc_html( (string) $channel['label'] ) . '</span>';
				if ( '' !== (string) $channel['url'] ) {
					$html .= '<a class="mk-identity__channel-value" href="' . mankai_website_render_esc_url( (string) $channel['url'] ) . '">' . mankai_website_render_esc_html( (string) $channel['value'] ) . '</a>';
				} else {
					$html .= '<span class="mk-identity__channel-value">' . nl2br( mankai_website_render_esc_html( (string) $channel['value'] ) ) . '</span>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
		}
	} elseif ( 'map-adjacent' === $layout ) {
		if ( '' !== $address ) {
			$html .= '<div class="mk-identity__place">';
			$html .= '<p class="mk-identity__place-label">' . mankai_website_render_esc_html( __( 'Studio address', 'mankai-crm' ) ) . '</p>';
			$html .= '<p class="mk-identity__address">' . nl2br( mankai_website_render_esc_html( $address ) ) . '</p>';
			$html .= '</div>';
		}
	} elseif ( '' !== $address ) {
		$safe  = mankai_website_render_esc_html( $address );
		$html .= '<p class="mk-identity__address">' . nl2br( $safe ) . '</p>';
	}
	if ( 'channels' !== $layout && 'map-adjacent' !== $layout ) {
		if ( '' !== $hours ) {
			$safe  = mankai_website_render_esc_html( $hours );
			$html .= '<p class="mk-identity__hours">' . nl2br( $safe ) . '</p>';
		}
		if ( '' !== $phone ) {
			$tel   = preg_replace( '/[^0-9+]/', '', $phone );
			$html .= '<p class="mk-identity__phone"><a href="' . mankai_website_render_esc_url( 'tel:' . $tel ) . '">' . mankai_website_render_esc_html( $phone ) . '</a></p>';
		}
		if ( '' !== $email ) {
			$html .= '<p class="mk-identity__email"><a href="' . mankai_website_render_esc_url( 'mailto:' . $email ) . '">' . mankai_website_render_esc_html( $email ) . '</a></p>';
		}
	}
	if ( array() !== $social ) {
		$html .= '<ul class="mk-identity__social">';
		foreach ( $social as $network => $href ) {
			$label = ucfirst( $network );
			$html .= '<li><a class="mk-identity__social-link mk-identity__social-link--' . mankai_website_render_esc_attr( $network ) . '" href="' . mankai_website_render_esc_url( $href ) . '" aria-label="' . mankai_website_render_esc_attr( $label ) . '">';
			$html .= '<span class="mk-identity__social-icon" aria-hidden="true"></span>';
			$html .= '<span class="mk-identity__social-text">' . mankai_website_render_esc_html( $label ) . '</span>';
			$html .= '</a></li>';
		}
		$html .= '</ul>';
	}
	if ( 'map-adjacent' === $layout ) {
		if ( '' !== $hours ) {
			$html .= '<p class="mk-identity__hours"><span class="mk-identity__place-label">' . mankai_website_render_esc_html( _x( 'Hours', 'business opening hours', 'mankai-crm' ) ) . '</span> ' . nl2br( mankai_website_render_esc_html( $hours ) ) . '</p>';
		}
		if ( '' !== $phone ) {
			$tel   = preg_replace( '/[^0-9+]/', '', $phone );
			$html .= '<p class="mk-identity__phone"><span class="mk-identity__place-label">' . mankai_website_render_esc_html( __( 'Phone', 'mankai-crm' ) ) . '</span> <a href="' . mankai_website_render_esc_url( 'tel:' . $tel ) . '">' . mankai_website_render_esc_html( $phone ) . '</a></p>';
		}
		if ( '' !== $email ) {
			$html .= '<p class="mk-identity__email"><span class="mk-identity__place-label">' . mankai_website_render_esc_html( __( 'Email', 'mankai-crm' ) ) . '</span> <a href="' . mankai_website_render_esc_url( 'mailto:' . $email ) . '">' . mankai_website_render_esc_html( $email ) . '</a></p>';
		}
	}
	if ( 'card' === $layout ) {
		$html .= '</div>';
	}
	$html .= '</div>';
	return $html;
}
