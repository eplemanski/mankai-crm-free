<?php
/**
 * Data helpers of the Mankai Packages Elementor widget: which session-type
 * package cards a widget shows, and the control options it offers.
 *
 * Plain functions with no Elementor class in sight, so the widget file keeps
 * its class alone and these stay testable without Elementor loaded.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The offering the widget is standing on, or 0.
 *
 * `source=current` is only meaningful inside a `mankai_session` document; on an
 * ordinary page it resolves to nothing and the widget says so in the editor.
 *
 * @return int
 */
function mankai_elementor_packages_current_post_id() {
	$id = 0;
	if ( function_exists( 'get_the_ID' ) ) {
		$id = absint( get_the_ID() );
	}
	if ( $id < 1 && function_exists( 'get_queried_object_id' ) ) {
		$id = absint( get_queried_object_id() );
	}
	if ( $id < 1 ) {
		return 0;
	}
	if ( function_exists( 'get_post_type' ) && 'mankai_session' !== get_post_type( $id ) ) {
		return 0;
	}
	return $id;
}

/**
 * Active session-type categories as control options.
 *
 * @return array<string,string>
 */
function mankai_elementor_packages_category_options() {
	$options = array();
	if ( ! function_exists( 'mankai_session_type_categories' ) ) {
		return $options;
	}
	foreach ( mankai_session_type_categories( true ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$key = (string) ( $row['key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$name            = trim( (string) ( $row['name'] ?? '' ) );
		$options[ $key ] = ( '' !== $name ) ? $name : $key;
	}
	return $options;
}

/**
 * Session types as control options, in stored order.
 *
 * @return array<string,string>
 */
function mankai_elementor_packages_type_options() {
	$options = array();
	$types   = function_exists( 'mankai_portal_get_session_types_list' ) ? mankai_portal_get_session_types_list() : array();
	if ( ! is_array( $types ) ) {
		return $options;
	}
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		// Archived types are not offerable, so they are not pickable in the
		// widget's type list either (features/session-types/archive.php).
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );
		if ( '' === $key || isset( $options[ $key ] ) ) {
			continue;
		}
		$label = trim( (string) ( $st['label'] ?? '' ) );
		if ( '' === $label && function_exists( 'mankai_session_type_human_label' ) ) {
			$label = (string) mankai_session_type_human_label( $key );
		}
		$options[ $key ] = ( '' !== $label ) ? $label : $key;
	}
	return $options;
}

/**
 * Cards for one category row.
 *
 * @param string $category Category key.
 * @return array<int,array<string,mixed>>
 */
function mankai_elementor_packages_category_cards( $category ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $category ) : (string) $category;
	if ( '' === $key || ! function_exists( 'mankai_session_types_grouped_by_category' ) || ! function_exists( 'mankai_session_type_cards_for_keys' ) ) {
		return array();
	}

	$grouped = mankai_session_types_grouped_by_category( true );
	$rows    = ( is_array( $grouped ) && is_array( $grouped['rows'] ?? null ) ) ? $grouped['rows'] : array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || ! is_array( $row['category'] ?? null ) ) {
			continue;
		}
		if ( (string) ( $row['category']['key'] ?? '' ) !== $key ) {
			continue;
		}
		$keys = array();
		foreach ( (array) ( $row['types'] ?? array() ) as $st ) {
			if ( is_array( $st ) ) {
				$keys[] = (string) ( $st['key'] ?? '' );
			}
		}
		return mankai_session_type_cards_for_keys( $keys );
	}
	return array();
}

/**
 * Cards for the widget's settings. Three sources, one card shape.
 *
 * @param array<string,mixed> $settings Widget settings.
 * @return array<int,array<string,mixed>>
 */
function mankai_elementor_packages_cards( $settings ) {
	$settings = is_array( $settings ) ? $settings : array();
	$source   = isset( $settings['source'] ) ? (string) $settings['source'] : 'current';

	if ( 'category' === $source ) {
		return mankai_elementor_packages_category_cards( $settings['category'] ?? '' );
	}

	if ( 'types' === $source ) {
		if ( ! function_exists( 'mankai_session_type_cards_for_keys' ) ) {
			return array();
		}
		$keys = isset( $settings['types'] ) && is_array( $settings['types'] ) ? $settings['types'] : array();
		return mankai_session_type_cards_for_keys( $keys );
	}

	$post_id = mankai_elementor_packages_current_post_id();
	if ( $post_id < 1 || ! function_exists( 'mankai_website_offering_package_cards' ) ) {
		return array();
	}
	return mankai_website_offering_package_cards( $post_id );
}

/**
 * The editor-only sentence shown when a source resolves to nothing.
 *
 * Plain text; the widget escapes it where it prints it.
 *
 * @param array<string,mixed> $settings Widget settings.
 * @return string
 */
function mankai_elementor_packages_empty_hint( $settings ) {
	$settings = is_array( $settings ) ? $settings : array();
	$source   = isset( $settings['source'] ) ? (string) $settings['source'] : 'current';

	if ( 'current' === $source && mankai_elementor_packages_current_post_id() < 1 ) {
		return __( 'Mankai Packages: put this widget on a session group template, or pick a category or session types instead.', 'mankai-crm' );
	}
	if ( 'category' === $source ) {
		return __( 'Mankai Packages: that category has no bookable session types yet.', 'mankai-crm' );
	}
	if ( 'types' === $source ) {
		return __( 'Mankai Packages: choose one or more session types.', 'mankai-crm' );
	}
	return __( 'Mankai Packages: this session group has no packages yet.', 'mankai-crm' );
}
