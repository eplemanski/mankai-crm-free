<?php
/**
 * The shipped names in the print catalog follow the language a client reads.
 *
 * A studio that saved its print catalog has the English shipped names stored (Print, Canvas, Frame Type, Wood, Matte...).
 * A name that is still exactly the shipped English one reads as the shipped name of the language now in force; a name the
 * studio changed is never touched, and nothing is written back (mankai_i18n_stock_text()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shipped label of a catalog entry, in the language now in force (English inside mankai_i18n_in_english()).
 *
 * @param string $kind      Catalog list: product_types or variation_groups.
 * @param string $key       The entry's key.
 * @param string $option_of Key of the variation group whose option this is; '' for an entry of the list itself.
 * @return string '' when the shipped catalog has no such entry.
 */
function mankai_portal_print_catalog_shipped_label( $kind, $key, $option_of = '' ) {
	$shipped = mankai_portal_get_default_print_catalog();
	$entries = (array) ( $shipped[ $kind ] ?? array() );
	if ( '' !== $option_of ) {
		$entries = array();
		foreach ( (array) $shipped['variation_groups'] as $group ) {
			if ( (string) ( $group['key'] ?? '' ) === $option_of ) {
				$entries = (array) ( $group['options'] ?? array() );
			}
		}
	}
	foreach ( $entries as $entry ) {
		if ( is_array( $entry ) && (string) ( $entry['key'] ?? '' ) === (string) $key ) {
			return (string) ( $entry['label'] ?? '' );
		}
	}
	return '';
}

/**
 * A saved list of catalog entries with the shipped names the studio never changed read in the current language.
 *
 * @param mixed  $entries   The saved entries.
 * @param string $kind      Catalog list: product_types or variation_groups.
 * @param string $option_of Key of the variation group these are the options of; '' for the list itself.
 * @return mixed The entries.
 */
function mankai_portal_print_catalog_follow_entries( $entries, $kind, $option_of = '' ) {
	if ( ! is_array( $entries ) ) {
		return $entries;
	}
	foreach ( $entries as $i => $entry ) {
		if ( ! is_array( $entry ) || ! isset( $entry['key'], $entry['label'] ) || ! is_string( $entry['label'] ) ) {
			continue;
		}
		$key = (string) $entry['key'];
		if ( '' === $option_of && isset( $entry['options'] ) ) {
			$entries[ $i ]['options'] = mankai_portal_print_catalog_follow_entries( $entry['options'], $kind, $key );
		}
		$entries[ $i ]['label'] = mankai_i18n_stock_text(
			$entry['label'],
			static function () use ( $kind, $key, $option_of ) {
				return mankai_portal_print_catalog_shipped_label( $kind, $key, $option_of );
			}
		);
	}
	return $entries;
}

/**
 * A print catalog as a client reads it: the shipped names the studio never changed, in the client's language.
 *
 * @param array<string,mixed> $catalog The catalog from mankai_portal_get_print_catalog().
 * @return array<string,mixed>
 */
function mankai_portal_print_catalog_follow_stock( $catalog ) {
	if ( ! is_array( $catalog ) || ! function_exists( 'mankai_i18n_stock_text' ) ) {
		return $catalog;
	}
	$catalog['product_types']    = mankai_portal_print_catalog_follow_entries( $catalog['product_types'] ?? array(), 'product_types' );
	$catalog['variation_groups'] = mankai_portal_print_catalog_follow_entries( $catalog['variation_groups'] ?? array(), 'variation_groups' );
	return $catalog;
}
