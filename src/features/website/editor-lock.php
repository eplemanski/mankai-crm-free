<?php
/**
 * Keeps the two marketing post types out of page builders.
 *
 * Session groups (`mankai_session`) and public galleries (`mankai_portfolio`) are
 * edited through MkPortal, never through the block editor or Elementor. Elementor
 * widgets and dynamic tags still read their data on a page the studio builds; only
 * the editing of the two types themselves is locked.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types whose editing stays inside MkPortal (never Gutenberg/Elementor).
 *
 * @return array<int,string>
 */
function mankai_website_editor_lock_types() {
	return array( 'mankai_session', 'mankai_portfolio' );
}

/**
 * Whether a post belongs to a type MkPortal owns the editor for.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_website_editor_lock_is_locked_post( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 ) {
		return false;
	}
	$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
	if ( ! $post || ! isset( $post->post_type ) ) {
		return false;
	}
	return in_array( (string) $post->post_type, mankai_website_editor_lock_types(), true );
}

/**
 * Disable the block editor on offering and portfolio.
 *
 * @param bool    $use  Current value.
 * @param WP_Post $post Post.
 * @return bool
 */
function mankai_website_editor_lock_use_block_editor( $use, $post ) {
	$id = ( is_object( $post ) && isset( $post->ID ) ) ? (int) $post->ID : 0;
	if ( $id > 0 && mankai_website_editor_lock_is_locked_post( $id ) ) {
		return false;
	}
	return $use;
}

/**
 * Disable the block editor for offering and portfolio post types.
 *
 * @param bool   $use  Current value.
 * @param string $type Post type.
 * @return bool
 */
function mankai_website_editor_lock_use_block_editor_for_type( $use, $type ) {
	if ( in_array( (string) $type, mankai_website_editor_lock_types(), true ) ) {
		return false;
	}
	return $use;
}

/**
 * Tell Elementor these posts are not editable.
 *
 * @param bool  $supported Incoming.
 * @param int   $post_id   Post ID.
 * @param mixed $post_type Unused.
 * @return bool
 */
function mankai_website_editor_lock_elementor_post_support( $supported, $post_id, $post_type = '' ) {
	unset( $post_type );
	if ( mankai_website_editor_lock_is_locked_post( (int) $post_id ) ) {
		return false;
	}
	return $supported;
}

/**
 * Drop Elementor CPT support for owned types.
 *
 * @param array<int,string> $types Post types.
 * @return array<int,string>
 */
function mankai_website_editor_lock_elementor_cpt_support( $types ) {
	$types  = is_array( $types ) ? $types : array();
	$locked = mankai_website_editor_lock_types();
	return array_values(
		array_filter(
			$types,
			static function ( $type ) use ( $locked ) {
				return ! in_array( (string) $type, $locked, true );
			}
		)
	);
}

add_filter( 'use_block_editor_for_post', 'mankai_website_editor_lock_use_block_editor', 20, 2 );
add_filter( 'use_block_editor_for_post_type', 'mankai_website_editor_lock_use_block_editor_for_type', 20, 2 );
add_filter( 'elementor/utils/is_post_support', 'mankai_website_editor_lock_elementor_post_support', 20, 3 );
add_filter( 'option_elementor_cpt_support', 'mankai_website_editor_lock_elementor_cpt_support' );
