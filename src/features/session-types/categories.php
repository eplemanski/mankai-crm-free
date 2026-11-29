<?php
/**
 * Session-type categories: a managed sibling list inside the portal foundation
 * option, used to sort session types into rows on the `/book/` services page.
 *
 * Session types are option rows, not posts, so a WordPress taxonomy cannot
 * attach to them. Categories therefore live at
 * `mankai_portal_portal_foundation_settings['session_type_categories']` as
 * `{ key, name, order, active }` rows. They only sort types into rows: no
 * blurb, no image. A category's `key` is a slug generated from its name on
 * create and NEVER re-slugged on rename, because `/book/?category=<key>` links
 * are copied out of the CRM and pasted into the studio's own site.
 *
 * Session type rows gain two fields alongside them: `category` (a category key
 * or '') and `portfolio_url` (the studio's own portfolio page, shown as
 * "See portfolio" on the card).
 *
 * Core, not staff-only: the services page is a public route and reads the
 * grouping helpers here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option latched once existing installs carry the new keys. */
if ( ! defined( 'MANKAI_PORTAL_OPT_ST_CATEGORIES_UPGRADED' ) ) {
	define( 'MANKAI_PORTAL_OPT_ST_CATEGORIES_UPGRADED', 'mankai_portal_st_categories_upgraded' );
}

/**
 * Portal foundation option key, resolved at call time.
 *
 * @return string
 */
function mankai_session_type_categories_option_key() {
	return defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' )
		? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION
		: 'mankai_portal_portal_foundation_settings';
}

/**
 * Slug for a category name.
 *
 * Runs sanitize_title() first (accent folding on a real install) and then
 * normalizes the shape itself, so the result is the same slug with or without
 * WordPress loaded.
 *
 * @param mixed $name Raw category name.
 * @return string Slug, or '' when nothing survives.
 */
function mankai_session_type_category_slug( $name ) {
	$raw = trim( (string) $name );
	if ( '' === $raw ) {
		return '';
	}
	if ( function_exists( 'sanitize_title' ) ) {
		$raw = (string) sanitize_title( $raw );
	}
	$slug = strtolower( $raw );
	$slug = (string) preg_replace( '/[^a-z0-9]+/', '-', $slug );
	$slug = trim( $slug, '-' );
	return $slug;
}

/**
 * Slug that does not collide with the keys already taken.
 *
 * @param mixed    $name  Raw category name.
 * @param string[] $taken Keys already in use.
 * @return string Unique slug, or '' when the name slugs away to nothing.
 */
function mankai_session_type_category_unique_slug( $name, array $taken = array() ) {
	$base = mankai_session_type_category_slug( $name );
	if ( '' === $base ) {
		return '';
	}
	$taken = array_flip( array_map( 'strval', $taken ) );
	if ( ! isset( $taken[ $base ] ) ) {
		return $base;
	}
	$n = 2;
	while ( isset( $taken[ $base . '-' . $n ] ) ) {
		++$n;
	}
	return $base . '-' . $n;
}

/**
 * Normalize a stored / posted category list.
 *
 * A row keeps the `key` it already has (immutable: renaming never re-slugs).
 * A row with no key gets one from its name. Duplicate keys collapse onto the
 * first row. Rows whose name and key are both empty are dropped. The result is
 * ordered by `order`, then name.
 *
 * @param mixed $raw Raw list.
 * @return array<int, array<string, mixed>>
 */
function mankai_session_type_categories_sanitize( $raw ): array {
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$clean = array();
	$taken = array();
	$index = 0;

	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$key  = isset( $row['key'] ) ? mankai_session_type_category_slug( $row['key'] ) : '';
		$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		$name = trim( $name );

		if ( '' === $key ) {
			$key = mankai_session_type_category_unique_slug( $name, array_keys( $taken ) );
		}
		if ( '' === $key ) {
			continue;
		}
		if ( isset( $taken[ $key ] ) ) {
			continue;
		}
		if ( '' === $name ) {
			$name = ucwords( str_replace( '-', ' ', $key ) );
		}

		$taken[ $key ] = true;
		$clean[]       = array(
			'key'    => $key,
			'name'   => $name,
			'order'  => array_key_exists( 'order', $row ) ? (int) $row['order'] : ( ( $index + 1 ) * 10 ),
			'active' => mankai_session_type_categories_bool( $row['active'] ?? 1 ),
		);
		++$index;
	}

	usort(
		$clean,
		static function ( $a, $b ) {
			$cmp = ( (int) $a['order'] ) <=> ( (int) $b['order'] );
			if ( 0 !== $cmp ) {
				return $cmp;
			}
			return strnatcasecmp( (string) $a['name'], (string) $b['name'] );
		}
	);

	return array_values( $clean );
}

/**
 * Bool cast matching the portal foundation sanitizer's.
 *
 * @param mixed $v Raw value.
 * @return int 1|0
 */
function mankai_session_type_categories_bool( $v ) {
	if ( function_exists( 'mankai_portal_portal_foundation_sanitize_bool' ) ) {
		return (int) mankai_portal_portal_foundation_sanitize_bool( $v );
	}
	if ( is_string( $v ) ) {
		$v = trim( strtolower( $v ) );
		if ( '' === $v || '0' === $v || 'false' === $v || 'no' === $v ) {
			return 0;
		}
		return 1;
	}
	return ! empty( $v ) ? 1 : 0;
}

/**
 * Read the portal foundation settings without forcing the staff stack.
 *
 * @return array<string, mixed>
 */
function mankai_session_type_categories_settings() {
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		return is_array( $settings ) ? $settings : array();
	}
	$raw = function_exists( 'get_option' ) ? get_option( mankai_session_type_categories_option_key(), array() ) : array();
	return is_array( $raw ) ? $raw : array();
}

/**
 * Managed session-type categories, in display order.
 *
 * @param bool $active_only Only categories with `active` set (default true).
 * @return array<int, array<string, mixed>>
 */
function mankai_session_type_categories( bool $active_only = true ): array {
	$settings = mankai_session_type_categories_settings();
	$rows     = mankai_session_type_categories_sanitize( $settings['session_type_categories'] ?? array() );
	// A shipped name the studio never changed reads in the language now in force; the saved name is not touched
	// (the save path reads the option itself, not this list).
	if ( function_exists( 'mankai_portal_category_name_for_client' ) ) {
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['name'] = mankai_portal_category_name_for_client( (string) $row['key'], (string) $row['name'] );
		}
	}
	if ( ! $active_only ) {
		return $rows;
	}
	$out = array();
	foreach ( $rows as $row ) {
		if ( ! empty( $row['active'] ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * One category row by key.
 *
 * @param string $key Category key.
 * @return array<string, mixed>|null Null when unknown.
 */
function mankai_session_type_category( string $key ): ?array {
	$key = mankai_session_type_category_slug( $key );
	if ( '' === $key ) {
		return null;
	}
	foreach ( mankai_session_type_categories( false ) as $row ) {
		if ( (string) $row['key'] === $key ) {
			return $row;
		}
	}
	return null;
}

/**
 * Category key stored on a session type.
 *
 * Kept separate from the category list so the session-type sanitizers never
 * have to load or validate the list (a type may legitimately point at a
 * category that was deleted afterwards; grouping treats it as uncategorised).
 *
 * @param mixed $raw Raw value.
 * @return string Slug or ''.
 */
function mankai_session_type_sanitize_category_key( $raw ) {
	return mankai_session_type_category_slug( $raw );
}

/**
 * Portfolio link stored on a session type.
 *
 * Only absolute http(s) URLs survive: this value is rendered as an anchor on a
 * public page, so a `javascript:` or `data:` scheme must never reach it.
 *
 * @param mixed $raw Raw value.
 * @return string URL or ''.
 */
function mankai_session_type_sanitize_portfolio_url( $raw ) {
	$url = trim( (string) $raw );
	if ( '' === $url ) {
		return '';
	}
	// Reject anything that is not an absolute http(s) URL, including
	// scheme-relative and control-character-padded schemes.
	$url = (string) preg_replace( '/[\x00-\x20]+/', '', $url );
	if ( ! preg_match( '#^https?://[^\s/?\#]+#i', $url ) ) {
		return '';
	}
	return function_exists( 'esc_url_raw' ) ? (string) esc_url_raw( $url ) : $url;
}

/**
 * Portfolio post stored on a session type.
 *
 * D15 (2026-09-16): a studio may pick a `mankai_portfolio` item instead of
 * typing a URL. This sanitiser only guards the stored shape — anything that
 * is not a real `mankai_portfolio` post becomes 0. Resolving the id to a live
 * link, and requiring it be published, happens where the card is built
 * (`mankai_session_type_package_card_data()`), not here, so a post that is later
 * unpublished or trashed does not need this value rewritten.
 *
 * @param mixed $raw Raw value.
 * @return int Post ID, or 0.
 */
function mankai_session_type_sanitize_portfolio_post_id( $raw ) {
	$id = function_exists( 'absint' ) ? absint( $raw ) : max( 0, (int) $raw );
	if ( $id < 1 || ! function_exists( 'get_post_type' ) ) {
		return 0;
	}
	return ( 'mankai_portfolio' === get_post_type( $id ) ) ? $id : 0;
}

/**
 * Portfolio galleries a session type can point "See portfolio" at.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_session_type_portfolio_link_choices() {
	if ( ! function_exists( 'mankai_website_session_get_portfolio_gallery_choices' ) ) {
		return array();
	}
	$out = array();
	foreach ( mankai_website_session_get_portfolio_gallery_choices() as $choice ) {
		if ( ! is_array( $choice ) ) {
			continue;
		}
		$status = (string) ( $choice['status'] ?? 'publish' );
		if ( 'publish' !== $status ) {
			continue;
		}
		$out[] = $choice;
	}
	return $out;
}

/**
 * Visible label for one portfolio choice.
 *
 * @param array<string, mixed> $choice Choice row from mankai_session_type_portfolio_link_choices().
 * @return string
 */
function mankai_session_type_portfolio_choice_label( array $choice ) {
	$label = trim( (string) ( $choice['title'] ?? '' ) );
	if ( '' === $label ) {
		$label = (string) ( $choice['id'] ?? '' );
	}
	$term = trim( (string) ( $choice['term_name'] ?? '' ) );
	if ( '' !== $term ) {
		$label .= ' (' . $term . ')';
	}
	$status        = (string) ( $choice['status'] ?? '' );
	$status_labels = array(
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'pending' => __( 'Pending', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
	);
	if ( 'publish' !== $status && isset( $status_labels[ $status ] ) ) {
		$label .= ' — ' . $status_labels[ $status ];
	}
	return $label;
}

/**
 * Editor mode for the combined portfolio-link field.
 *
 * @param array<string, mixed> $st Session type row.
 * @return string '' | 'custom' | portfolio post id as a string.
 */
function mankai_session_type_portfolio_link_mode( array $st ) {
	$id = mankai_session_type_sanitize_portfolio_post_id( $st['portfolio_post_id'] ?? 0 );
	if ( $id > 0 ) {
		return (string) $id;
	}
	$url = mankai_session_type_sanitize_portfolio_url( $st['portfolio_url'] ?? '' );
	return ( '' !== $url ) ? 'custom' : '';
}

/**
 * Apply the editor's portfolio-link mode onto a sanitized session type row.
 *
 * `custom` keeps the typed URL and clears the post. A numeric mode stores that
 * portfolio and clears the URL. Empty mode clears both.
 *
 * @param array<string, mixed> $st   Sanitized session type row.
 * @param mixed                $mode '' | 'custom' | portfolio post id.
 * @return array<string, mixed>
 */
function mankai_session_type_apply_portfolio_link_mode( array $st, $mode ) {
	$mode = is_scalar( $mode ) ? trim( (string) $mode ) : '';
	if ( 'custom' === $mode ) {
		$st['portfolio_post_id'] = 0;
		return $st;
	}
	if ( '' === $mode ) {
		$st['portfolio_post_id'] = 0;
		$st['portfolio_url']     = '';
		return $st;
	}
	$st['portfolio_post_id'] = mankai_session_type_sanitize_portfolio_post_id( $mode );
	$st['portfolio_url']     = '';
	return $st;
}

/**
 * Copyable services-page link for one category.
 *
 * @param string $key Category key.
 * @return string URL, or '' when the booking route helpers are unavailable.
 */
function mankai_session_type_category_booking_url( string $key ): string {
	$key = mankai_session_type_category_slug( $key );
	if ( '' === $key || ! function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
		return '';
	}
	$base = (string) mankai_fb_get_booking_page_permalink();
	if ( '' === $base ) {
		return '';
	}
	return function_exists( 'add_query_arg' ) ? (string) add_query_arg( 'category', $key, $base ) : $base . '?category=' . rawurlencode( $key );
}

/**
 * Group session types into category rows.
 *
 * Session types carry no sort field of their own, so the stored order (the
 * order the Session types list shows) is the order inside a row, with the label
 * as a deterministic tiebreak.
 *
 * @param array<int, array<string, mixed>> $types       Session type rows.
 * @param array<int, array<string, mixed>> $categories  Category rows, already ordered and filtered.
 * @param bool                             $active_only Drop inactive session types.
 * @return array{rows: array<int, array<string, mixed>>, uncategorised: array<int, array<string, mixed>>}
 */
function mankai_session_type_group_rows( array $types, array $categories, bool $active_only = true ): array {
	$buckets = array();
	foreach ( $categories as $cat ) {
		$buckets[ (string) $cat['key'] ] = array();
	}

	$loose = array();
	$i     = 0;
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		// Archived types are never grouped, whatever $active_only says: the
		// services page must not show a retired offering even when a caller asks
		// for "everything" (see features/session-types/archive.php).
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		if ( $active_only && isset( $st['active'] ) && empty( $st['active'] ) ) {
			continue;
		}
		$st['_cp_order'] = $i;
		++$i;
		$cat_key = mankai_session_type_category_slug( $st['category'] ?? '' );
		if ( '' !== $cat_key && array_key_exists( $cat_key, $buckets ) ) {
			$buckets[ $cat_key ][] = $st;
			continue;
		}
		$loose[] = $st;
	}

	$sorter = static function ( $a, $b ) {
		$cmp = ( (int) ( $a['_cp_order'] ?? 0 ) ) <=> ( (int) ( $b['_cp_order'] ?? 0 ) );
		if ( 0 !== $cmp ) {
			return $cmp;
		}
		return strnatcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
	};

	$strip = static function ( array $list ) use ( $sorter ) {
		usort( $list, $sorter );
		foreach ( $list as $idx => $row ) {
			unset( $list[ $idx ]['_cp_order'] );
		}
		return array_values( $list );
	};

	$rows = array();
	foreach ( $categories as $cat ) {
		$rows[] = array(
			'category' => $cat,
			'types'    => $strip( $buckets[ (string) $cat['key'] ] ),
		);
	}

	return array(
		'rows'          => $rows,
		'uncategorised' => $strip( $loose ),
	);
}

/**
 * Session types grouped into category rows, for the services page.
 *
 * Types pointing at a missing or (when $active_only) inactive category fall
 * into `uncategorised`.
 *
 * @param bool $active_only Active categories and active types only.
 * @return array{rows: array<int, array<string, mixed>>, uncategorised: array<int, array<string, mixed>>}
 */
function mankai_session_types_grouped_by_category( bool $active_only = true ): array {
	$settings = mankai_session_type_categories_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? array_values( $settings['session_types'] ) : array();
	return mankai_session_type_group_rows( $types, mankai_session_type_categories( $active_only ), $active_only );
}

/**
 * Add a category by name, or return the key of the one already carrying it.
 *
 * @param array<int, array<string, mixed>> $categories Existing rows.
 * @param mixed                            $name       Raw name.
 * @return array{categories: array<int, array<string, mixed>>, key: string}
 */
function mankai_session_type_categories_upsert_name( array $categories, $name ) {
	$categories = mankai_session_type_categories_sanitize( $categories );
	$name       = trim( function_exists( 'sanitize_text_field' ) ? (string) sanitize_text_field( (string) $name ) : (string) $name );
	if ( '' === $name ) {
		return array(
			'categories' => $categories,
			'key'        => '',
		);
	}

	$wanted = mankai_session_type_category_slug( $name );
	foreach ( $categories as $row ) {
		if ( (string) $row['key'] === $wanted || 0 === strcasecmp( (string) $row['name'], $name ) ) {
			return array(
				'categories' => $categories,
				'key'        => (string) $row['key'],
			);
		}
	}

	$keys = array();
	$max  = 0;
	foreach ( $categories as $row ) {
		$keys[] = (string) $row['key'];
		$max    = max( $max, (int) $row['order'] );
	}
	$key = mankai_session_type_category_unique_slug( $name, $keys );
	if ( '' === $key ) {
		return array(
			'categories' => $categories,
			'key'        => '',
		);
	}

	$categories[] = array(
		'key'    => $key,
		'name'   => $name,
		'order'  => $max + 10,
		'active' => 1,
	);

	return array(
		'categories' => mankai_session_type_categories_sanitize( $categories ),
		'key'        => $key,
	);
}

/**
 * Persist a category list onto the portal foundation option.
 *
 * Writes through the foundation sanitizer so the rest of the option is
 * normalized exactly as every other save path normalizes it.
 *
 * @param array<int, array<string, mixed>> $categories Rows to store.
 * @return bool
 */
function mankai_session_type_categories_save( array $categories ) {
	$opt = mankai_session_type_categories_option_key();
	$raw = get_option( $opt, array() );
	$raw = is_array( $raw ) ? $raw : array();

	$raw['session_type_categories'] = mankai_session_type_categories_sanitize( $categories );

	$to_save = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
		? mankai_portal_sanitize_portal_foundation_settings( $raw )
		: $raw;

	$wrote = update_option( $opt, $to_save, false );

	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}

	return (bool) $wrote;
}

/**
 * Add the new keys to a stored option array, without touching anything else.
 *
 * Pure: the caller decides whether anything is worth writing. Adds
 * `session_type_categories` as an empty list (an install that already had
 * session types must not get the shipped seed categories silently assigned to
 * them) and `category` / `portfolio_url` as '' on every stored type. Idempotent
 * by construction - a second pass finds every key present and returns the input
 * unchanged.
 *
 * @param array<string, mixed> $raw Stored portal foundation option.
 * @return array<string, mixed>
 */
function mankai_session_type_categories_upgrade_shape( array $raw ) {
	if ( ! array_key_exists( 'session_type_categories', $raw ) || ! is_array( $raw['session_type_categories'] ) ) {
		$raw['session_type_categories'] = array();
	}

	if ( is_array( $raw['session_types'] ?? null ) ) {
		foreach ( $raw['session_types'] as $idx => $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			if ( ! array_key_exists( 'category', $st ) ) {
				$raw['session_types'][ $idx ]['category'] = '';
			}
			if ( ! array_key_exists( 'portfolio_url', $st ) ) {
				$raw['session_types'][ $idx ]['portfolio_url'] = '';
			}
		}
	}

	return $raw;
}

/**
 * Existing installs: add the new keys once, then latch.
 *
 * @return bool True when this request ran the upgrade (including a no-op).
 */
function mankai_session_type_categories_maybe_upgrade() {
	$stamp = MANKAI_PORTAL_OPT_ST_CATEGORIES_UPGRADED;
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}

	$opt = mankai_session_type_categories_option_key();
	$raw = get_option( $opt, false );
	if ( ! is_array( $raw ) ) {
		// Nothing stored yet: a fresh install gets the seeded defaults instead.
		update_option( $stamp, '1', false );
		return true;
	}

	$upgraded = mankai_session_type_categories_upgrade_shape( $raw );
	$changed  = ( $upgraded !== $raw );
	$raw      = $upgraded;

	if ( $changed ) {
		update_option( $opt, $raw, false );
		if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
			mankai_portal_invalidate_foundation_option_cache();
		}
		if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
			mankai_portal_get_portal_foundation_settings( true );
		}
	}

	update_option( $stamp, '1', false );
	return true;
}

/**
 * Renumber a list to 10, 20, 30… so "move up" is always a clean swap.
 *
 * @param array<int, array<string, mixed>> $categories Ordered rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_session_type_categories_renumber( array $categories ) {
	$out = array();
	foreach ( array_values( $categories ) as $i => $row ) {
		$row['order'] = ( $i + 1 ) * 10;
		$out[]        = $row;
	}
	return $out;
}

/**
 * Clear a category key off every session type that points at it.
 *
 * Grouping already treats a dangling key as uncategorised, but a deleted
 * category must not linger in stored data either - the confirm promises the
 * types become uncategorised.
 *
 * @param array<int, array<string, mixed>> $types Session type rows.
 * @param string                           $key   Category key being removed.
 * @return array<int, array<string, mixed>>
 */
function mankai_session_type_categories_detach_types( array $types, $key ) {
	$key = mankai_session_type_category_slug( $key );
	if ( '' === $key ) {
		return $types;
	}
	foreach ( $types as $i => $st ) {
		if ( is_array( $st ) && mankai_session_type_category_slug( $st['category'] ?? '' ) === $key ) {
			$types[ $i ]['category'] = '';
		}
	}
	return $types;
}

/**
 * MkPortal URL of the Categories manager.
 *
 * Its own route since the Session Types nav item became a dropdown.
 *
 * @param array<string, mixed> $args Extra query args.
 * @return string
 */
function mankai_session_type_categories_admin_url( array $args = array() ) {
	return mankai_admin_portal_url( 'session-type-categories', $args );
}

/**
 * Apply one Categories manager request to a stored category list.
 *
 * Pure on purpose: no option read, no redirect, no superglobals - the handler
 * below hands it the unslashed request and writes what comes back, which is
 * what makes create / rename / reorder / delete testable without a WordPress
 * request.
 *
 * Recognised `$req` keys (all optional, all raw):
 *   `cp_stc_action`  save | delete | move  (absent = the historical bulk form)
 *   `cp_stc_key`     row being edited, '' to create
 *   `cp_stc_name`    new name
 *   `cp_stc_active`  1|0
 *   `cp_stc_delete`  key to remove
 *   `cp_stc_move`    up:<key> | down:<key>
 *   `cp_stc_new_name` legacy bulk-form "Add category" field
 *   `cp_stc`         legacy bulk-form per-row name/active map
 *
 * @param array<int, array<string, mixed>> $stored Sanitized stored rows.
 * @param array<string, mixed>             $req    Unslashed request vars.
 * @return array{categories: array<int, array<string, mixed>>, notice: string, delete_key: string}
 */
function mankai_session_type_categories_apply_request( array $stored, array $req ) {
	$stored = mankai_session_type_categories_sanitize( $stored );
	$posted = is_array( $req['cp_stc'] ?? null ) ? $req['cp_stc'] : array();

	$text = static function ( $v ) {
		return trim( (string) sanitize_text_field( (string) $v ) );
	};

	// Bulk form: apply the posted name / active on each stored row. Keys are
	// immutable, so a row the form did not carry is simply left as stored.
	$list = array();
	foreach ( $stored as $row ) {
		$key = (string) $row['key'];
		if ( isset( $posted[ $key ] ) && is_array( $posted[ $key ] ) ) {
			$name = $text( $posted[ $key ]['name'] ?? '' );
			if ( '' !== $name ) {
				$row['name'] = $name;
			}
			$row['active'] = mankai_session_type_categories_bool( $posted[ $key ]['active'] ?? 0 );
		}
		$list[] = $row;
	}

	$notice = 'saved';
	$action = function_exists( 'sanitize_key' )
		? sanitize_key( (string) ( $req['cp_stc_action'] ?? '' ) )
		: strtolower( trim( (string) ( $req['cp_stc_action'] ?? '' ) ) );

	// Single-row create / edit from the manager's popup modal. A row is addressed
	// by its key; an empty key means "create". The key is never editable -
	// renaming must not re-slug it, because `/book/?category=<key>` links are
	// already out in the world.
	if ( 'save' === $action ) {
		$row_key  = mankai_session_type_category_slug( $req['cp_stc_key'] ?? '' );
		$row_name = $text( $req['cp_stc_name'] ?? '' );
		$row_on   = mankai_session_type_categories_bool( $req['cp_stc_active'] ?? 0 );

		if ( '' === $row_key && '' !== $row_name ) {
			$res     = mankai_session_type_categories_upsert_name( $list, $row_name );
			$list    = $res['categories'];
			$row_key = (string) $res['key'];
			$notice  = 'added';
		}

		if ( '' !== $row_key ) {
			foreach ( $list as $i => $row ) {
				if ( (string) $row['key'] !== $row_key ) {
					continue;
				}
				if ( '' !== $row_name ) {
					$list[ $i ]['name'] = $row_name;
				}
				$list[ $i ]['active'] = $row_on;
				break;
			}
		}
	}

	$delete_key = mankai_session_type_category_slug( $req['cp_stc_delete'] ?? '' );
	if ( '' !== $delete_key ) {
		$list   = array_values(
			array_filter(
				$list,
				static function ( $row ) use ( $delete_key ) {
					return (string) $row['key'] !== $delete_key;
				}
			)
		);
		$notice = 'deleted';
	}

	$move = $text( $req['cp_stc_move'] ?? '' );
	if ( '' !== $move && false !== strpos( $move, ':' ) ) {
		list( $dir, $move_key ) = explode( ':', $move, 2 );
		$dir                    = ( 'up' === $dir ) ? 'up' : 'down';
		$move_key               = mankai_session_type_category_slug( $move_key );
		foreach ( $list as $i => $row ) {
			if ( (string) $row['key'] !== $move_key ) {
				continue;
			}
			$swap = ( 'up' === $dir ) ? $i - 1 : $i + 1;
			if ( isset( $list[ $swap ] ) ) {
				$tmp           = $list[ $swap ];
				$list[ $swap ] = $row;
				$list[ $i ]    = $tmp;
			}
			break;
		}
	}

	$list = mankai_session_type_categories_renumber( $list );

	$new_name = $text( $req['cp_stc_new_name'] ?? '' );
	if ( '' !== $new_name ) {
		$res  = mankai_session_type_categories_upsert_name( $list, $new_name );
		$list = mankai_session_type_categories_renumber( $res['categories'] );
		if ( 'deleted' !== $notice ) {
			$notice = 'added';
		}
	}

	return array(
		'categories' => $list,
		'notice'     => $notice,
		'delete_key' => $delete_key,
	);
}

/**
 * Handles every Categories manager write posted to admin-post, then redirects.
 *
 * One handler, four shapes, all guarded by the same nonce:
 *   - `cp_stc_action=save`   the modal's create (no key) or rename/show edit.
 *   - `cp_stc_action=delete` + `cp_stc_delete`  one row, types detached.
 *   - `cp_stc_action=move`   + `cp_stc_move=up|down:<key>`  one swap.
 *   - no action, `cp_stc[<key>][…]` posted: the historical bulk form.
 *
 * Reads $_REQUEST, not $_POST: the row's Delete / Move-up / Move-down controls
 * are nonced links (the records table has no form of its own), and
 * check_admin_referer() already validates a GET nonce the same way. All of the
 * list work lives in mankai_session_type_categories_apply_request().
 */
function mankai_session_type_categories_handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_session_type_categories_save', 'cp_stc_nonce' );

	$req = array();
	foreach ( array( 'cp_stc_action', 'cp_stc_key', 'cp_stc_name', 'cp_stc_active', 'cp_stc_delete', 'cp_stc_move', 'cp_stc_new_name', 'cp_stc' ) as $field ) {
		if ( isset( $_REQUEST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer() above.
			$req[ $field ] = map_deep( wp_unslash( $_REQUEST[ $field ] ), 'sanitize_text_field' ); // Cleaned again field by field inside apply_request().
		}
	}

	$res = mankai_session_type_categories_store_request( $req );

	// A request the checks refuse saves nothing and claims nothing.
	$redir = mankai_session_type_categories_admin_url( '' !== $res['error']['code'] ? array() : array( 'cp_stc_saved' => (string) $res['notice'] ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redir );
	}
	wp_safe_redirect( $redir );
	exit;
}

/**
 * Apply one Categories manager request to the stored list and write it: the deleted category's session types
 * are detached, and the option goes through the foundation sanitizer. The admin-post handler above and the
 * browser-drawn page (src/app/) both save through here. The caller has checked the nonce and the permission.
 * A request mankai_session_type_categories_request_error() refuses writes nothing.
 *
 * @param array<string, mixed> $req Unslashed request vars (mankai_session_type_categories_apply_request()).
 * @return array{categories: array<int, array<string, mixed>>, notice: string, delete_key: string, error: array{code: string, fields: array<string, string>}}
 */
function mankai_session_type_categories_store_request( array $req ) {
	$opt = mankai_session_type_categories_option_key();
	$raw = get_option( $opt, array() );
	$raw = is_array( $raw ) ? $raw : array();

	$error = mankai_session_type_categories_request_error( mankai_session_type_categories_sanitize( $raw['session_type_categories'] ?? array() ), $req );
	if ( '' !== $error['code'] ) {
		return array(
			'categories' => mankai_session_type_categories_sanitize( $raw['session_type_categories'] ?? array() ),
			'notice'     => '',
			'delete_key' => '',
			'error'      => $error,
		);
	}

	$res = mankai_session_type_categories_apply_request(
		is_array( $raw['session_type_categories'] ?? null ) ? $raw['session_type_categories'] : array(),
		$req
	);

	if ( '' !== (string) $res['delete_key'] && is_array( $raw['session_types'] ?? null ) ) {
		$raw['session_types'] = mankai_session_type_categories_detach_types( $raw['session_types'], (string) $res['delete_key'] );
	}

	$raw['session_type_categories'] = $res['categories'];

	$to_save = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
		? mankai_portal_sanitize_portal_foundation_settings( $raw )
		: $raw;
	update_option( $opt, $to_save, false );

	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}

	return $res + array( 'error' => $error );
}

if ( function_exists( 'add_action' ) ) {
	// Public requests too: the services page reads these keys, and the booking
	// route answers a public URL.
	add_action( 'init', 'mankai_session_type_categories_maybe_upgrade', 3 );
	add_action( 'admin_post_mankai_session_type_categories_save', 'mankai_session_type_categories_handle_save' );
}
