<?php
/**
 * The plugin's old, unprefixed shortcode tags ([cp_dashboard], [booking_form] ...) in an older site's stored content.
 *
 * No old tag is registered. On a site that had the plugin before its names were prefixed, the stored content is looked
 * through once (posts and pages of any type and status, their meta, where page builders keep their layouts, and the
 * options, where widgets and theme settings are) and each old tag it holds is rewritten to the plugin's prefixed tag,
 * once, so the pages keep showing the same booking form, portal or list. A tag another theme or plugin registered is
 * left as it is: the content is theirs. A new install never looks and never rewrites anything.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the old tags found in this site's stored content, saved once. */
if ( ! defined( 'MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION' ) ) {
	define( 'MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION', 'mankai_legacy_shortcodes' );
}

/**
 * The bare form tags the plugin used before its form shortcodes were prefixed.
 *
 * @return string[]
 */
function mankai_portal_legacy_bare_form_tags() {
	return array_keys( mankai_portal_legacy_bare_form_prefixed() );
}

/**
 * The bare form tags => the prefixed tags that replaced them.
 *
 * @return array<string,string>
 */
function mankai_portal_legacy_bare_form_prefixed() {
	return array(
		'booking_form' => 'mankai_crm_booking_form',
		'intake_form'  => 'mankai_crm_intake_form',
		'contact_form' => 'mankai_crm_contact_form',
	);
}

/**
 * The old tags this site's stored content uses: none on a site that is not older, otherwise what the one look through
 * its content found (looked for now and saved, the first time).
 *
 * @return string[]
 */
function mankai_portal_legacy_shortcodes_in_use() {
	if ( ! function_exists( 'mankai_portal_prefixed_names_legacy_site' ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return array();
	}
	$saved = get_option( MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION, false );
	if ( is_array( $saved ) ) {
		return array_values( array_filter( array_map( 'strval', $saved ) ) );
	}
	$found = mankai_portal_legacy_shortcodes_scan();
	update_option( MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION, $found, true );
	return $found;
}

/**
 * Look through the stored content for the old tags: post content, post meta and options (transients left out).
 *
 * @return string[] The old tags found, sorted.
 */
function mankai_portal_legacy_shortcodes_scan() {
	global $wpdb;
	if ( ! is_object( $wpdb ) ) {
		return array();
	}
	$like  = array_map(
		static function ( $tag ) use ( $wpdb ) {
			return '%' . $wpdb->esc_like( '[' . $tag ) . '%';
		},
		array_merge( array( 'cp_' ), mankai_portal_legacy_bare_form_tags() )
	);
	$found = array();
	mankai_portal_legacy_shortcodes_collect(
		static function ( $after, $limit ) use ( $wpdb, $like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- looked through once per older site, in pages.
			return $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_content AS body FROM {$wpdb->posts} WHERE ID > %d AND post_type <> 'revision' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT %d", $after, $like[0], $like[1], $like[2], $like[3], $limit ), ARRAY_A );
		},
		$found
	);
	mankai_portal_legacy_shortcodes_collect(
		static function ( $after, $limit ) use ( $wpdb, $like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- looked through once per older site, in pages.
			return $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS id, meta_value AS body FROM {$wpdb->postmeta} WHERE meta_id > %d AND ( meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) ORDER BY meta_id LIMIT %d", $after, $like[0], $like[1], $like[2], $like[3], $limit ), ARRAY_A );
		},
		$found
	);
	mankai_portal_legacy_shortcodes_collect(
		static function ( $after, $limit ) use ( $wpdb, $like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- looked through once per older site, in pages.
			return $wpdb->get_results( $wpdb->prepare( "SELECT option_id AS id, option_value AS body FROM {$wpdb->options} WHERE option_id > %d AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s ) ORDER BY option_id LIMIT %d", $after, $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $like[0], $like[1], $like[2], $like[3], $limit ), ARRAY_A );
		},
		$found
	);
	$found = array_keys( $found );
	sort( $found );
	return $found;
}

/**
 * Read one source page by page and note each old tag its rows hold.
 *
 * @param callable           $page  function( int $after_id, int $limit ): array of rows with id and body.
 * @param array<string,bool> $found Old tags found so far (updated).
 * @return void
 */
function mankai_portal_legacy_shortcodes_collect( callable $page, array &$found ) {
	$limit = 200;
	$after = 0;
	do {
		$rows = (array) $page( $after, $limit );
		$seen = count( $rows );
		foreach ( $rows as $row ) {
			$row   = (array) $row;
			$after = max( $after, (int) ( $row['id'] ?? 0 ) );
			foreach ( mankai_portal_legacy_shortcodes_in_text( (string) ( $row['body'] ?? '' ) ) as $tag ) {
				$found[ $tag ] = true;
			}
		}
	} while ( $seen >= $limit );
}

/**
 * The old tags a piece of text holds: a cp_ tag the plugin had (prefixed-names-list.php) or one of the bare form tags,
 * written as a shortcode ("[tag]", "[tag attr", "[tag/]").
 *
 * @param string $text Text.
 * @return string[]
 */
function mankai_portal_legacy_shortcodes_in_text( $text ) {
	if ( '' === $text || ! preg_match_all( '/\[(cp_[a-z0-9_]+|booking_form|intake_form|contact_form)(?=[\s\]\/])/i', $text, $m ) ) {
		return array();
	}
	$names = mankai_portal_prefixed_names();
	$bare  = mankai_portal_legacy_bare_form_tags();
	$out   = array();
	foreach ( array_unique( array_map( 'strtolower', $m[1] ) ) as $tag ) {
		if ( in_array( $tag, $bare, true ) || isset( $names[ $tag ] ) ) {
			$out[] = $tag;
		}
	}
	return $out;
}

/**
 * Old tag => prefixed tag for each old tag this site's content holds that can be rewritten: the prefixed tag is
 * registered and no theme or plugin registered the old one.
 *
 * @return array<string,string>
 */
function mankai_portal_legacy_shortcode_rewrites() {
	$names = mankai_portal_prefixed_names();
	$bare  = mankai_portal_legacy_bare_form_prefixed();
	$map   = array();
	foreach ( mankai_portal_legacy_shortcodes_in_use() as $old ) {
		$new = $bare[ $old ] ?? ( 0 === strpos( $old, 'cp_' ) ? (string) ( $names[ $old ] ?? '' ) : '' );
		if ( '' !== $new && ! shortcode_exists( $old ) && shortcode_exists( $new ) ) {
			$map[ $old ] = $new;
		}
	}
	return $map;
}

/**
 * A stored value with each old tag of the map written as its prefixed tag ("[booking_form id=2]", "[/cp_x]", and the
 * "[\/cp_x]" a JSON layout holds). Arrays are walked; anything else is returned as it is.
 *
 * @param mixed                $value Stored value, unserialized.
 * @param array<string,string> $map   Old tag => prefixed tag.
 * @return mixed
 */
function mankai_portal_legacy_shortcodes_replace( $value, array $map ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = mankai_portal_legacy_shortcodes_replace( $item, $map );
		}
		return $value;
	}
	if ( ! is_string( $value ) || '' === $value || ! $map ) {
		return $value;
	}
	$tags = implode( '|', array_map( 'preg_quote', array_keys( $map ) ) );
	return (string) preg_replace_callback(
		'/\[(\\\\?\/)?(' . $tags . ')(?=[\s\]\/\\\\])/i',
		static function ( $m ) use ( $map ) {
			return '[' . $m[1] . $map[ strtolower( $m[2] ) ];
		},
		$value
	);
}

/**
 * Rewrite the old tags of the map in the stored content: post content, post meta and options (transients left out).
 *
 * @param array<string,string> $map Old tag => prefixed tag.
 * @return int How many rows changed.
 */
function mankai_portal_legacy_shortcodes_rewrite_rows( array $map ) {
	global $wpdb;
	$changed = 0;
	foreach ( array_keys( $map ) as $old ) {
		$like = '%' . $wpdb->esc_like( '[' . $old ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per older site; each changed row's cache is cleared below.
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_content AS body FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s", $like ), ARRAY_A );
		$meta  = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS id, meta_value AS body FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ), ARRAY_A );
		$opts  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name AS id, option_value AS body FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_value LIKE %s", $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $like ), ARRAY_A );
		foreach ( (array) $posts as $row ) {
			$body = mankai_portal_legacy_shortcodes_replace( (string) $row['body'], $map );
			if ( $body !== (string) $row['body'] && false !== $wpdb->update( $wpdb->posts, array( 'post_content' => $body ), array( 'ID' => (int) $row['id'] ) ) ) {
				clean_post_cache( (int) $row['id'] );
				++$changed;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $meta as $row ) {
			$value = maybe_unserialize( (string) $row['body'] );
			$new   = mankai_portal_legacy_shortcodes_replace( $value, $map );
			if ( $new !== $value && update_metadata_by_mid( 'post', (int) $row['id'], $new ) ) {
				++$changed;
			}
		}
		foreach ( (array) $opts as $row ) {
			$value = maybe_unserialize( (string) $row['body'] );
			$new   = mankai_portal_legacy_shortcodes_replace( $value, $map );
			if ( $new !== $value && update_option( (string) $row['id'], $new ) ) {
				++$changed;
			}
		}
	}
	return $changed;
}

/**
 * Once on an older site, after themes and plugins registered their tags: the old tags its stored content holds are
 * rewritten to the prefixed tags. What it did is kept in the prefixed-names move's state (shortcodes_rewritten), and
 * the old tags left in the content (another theme or plugin owns them) in MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION.
 *
 * @return void
 */
function mankai_portal_legacy_shortcodes_rewrite() {
	if ( ! function_exists( 'mankai_portal_prefixed_names_legacy_site' ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return;
	}
	$state = get_option( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, array() );
	if ( ! is_array( $state ) || isset( $state['shortcodes_rewritten'] ) ) {
		return;
	}
	$map                           = mankai_portal_legacy_shortcode_rewrites();
	$state['shortcodes_rewritten'] = $map ? mankai_portal_legacy_shortcodes_rewrite_rows( $map ) : 0;
	update_option( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, $state, true );
	update_option( MANKAI_PORTAL_LEGACY_SHORTCODES_OPTION, array_values( array_diff( mankai_portal_legacy_shortcodes_in_use(), array_keys( $map ) ) ), false );
}
add_action( 'init', 'mankai_portal_legacy_shortcodes_rewrite', 99 );
