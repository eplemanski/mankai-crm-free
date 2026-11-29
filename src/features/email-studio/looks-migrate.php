<?php
/**
 * The move from the email layout themes and the email palettes to Looks: each theme and palette the studio saved
 * becomes a Look of its own, and so does each brand an add-on offers through the filter
 * `mankai_email_looks_import_sources` (Mankai never reads an add-on's own options). The website design kit is already
 * the Brand, so nothing moves for it.
 *
 * Run once per migration version (the option `mankai_email_looks_migrated`), under a lock so two requests never run
 * it together, and again harmlessly: a source already moved is not moved twice. It only reads the old options; they
 * stay until the send path reads Looks (package 39).
 *
 * Loaded by looks.php when the move has not run.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run the move.
 *
 * @return bool True when this call moved the studio's looks (false: done before, or another request is on it).
 */
function mankai_email_looks_migrate() {
	$version = mankai_email_looks_migration_version();
	if ( (string) get_option( 'mankai_email_looks_migrated', '' ) === $version ) {
		return false;
	}
	$lock = 'mankai_email_looks_migrate';
	if ( ! mankai_portal_lock_acquire( $lock, 120 ) ) {
		return false;
	}
	try {
		if ( (string) get_option( 'mankai_email_looks_migrated', '' ) === $version ) {
			return false; // Another request finished it while this one waited for the lock.
		}
		$rows    = mankai_email_looks_custom_store();
		$changed = array();
		foreach ( mankai_email_looks_migration_sources() as $source ) {
			$id = mankai_email_looks_migrate_one( $rows, $source );
			if ( '' !== $id ) {
				$changed[] = $id;
			}
		}
		if ( $changed ) {
			mankai_email_looks_custom_write( $rows, $changed );
		}
		update_option( 'mankai_email_looks_migrated', $version, false );
		return true;
	} finally {
		mankai_portal_lock_release( $lock );
	}
}

/**
 * Everything that becomes a Look: the saved themes, the saved palettes, then the add-ons' brands.
 *
 * @return array<int,array{id:string,name:string,tokens:array<string,mixed>,hero:string,from:string}>
 */
function mankai_email_looks_migration_sources() {
	$sources = array_merge( mankai_email_looks_theme_sources(), mankai_email_looks_palette_sources() );

	/**
	 * Brands an add-on keeps of its own, offered to become the studio's Looks the first time Looks are set up. Each
	 * entry: `id` (the add-on's id for it), `name`, `tokens` (Look token names; missing ones take Classic's), `hero`
	 * (a public picture address, optional) and `from` (the add-on's slug, for example `reach`). Since API 1.2.
	 *
	 * @param array<int,array<string,mixed>> $sources Empty.
	 */
	$added = apply_filters( 'mankai_email_looks_import_sources', array() );
	foreach ( is_array( $added ) ? $added : array() as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$from      = sanitize_key( (string) ( $entry['from'] ?? '' ) );
		$sources[] = array(
			'id'     => sanitize_key( (string) ( $entry['id'] ?? '' ) ),
			'name'   => sanitize_text_field( (string) ( $entry['name'] ?? '' ) ),
			'tokens' => is_array( $entry['tokens'] ?? null ) ? $entry['tokens'] : array(),
			'hero'   => is_scalar( $entry['hero'] ?? null ) ? (string) $entry['hero'] : '',
			'from'   => '' === $from ? 'addon' : $from,
		);
	}
	return $sources;
}

/**
 * The email layout themes the studio saved.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_email_looks_theme_sources() {
	$out = array();
	if ( ! function_exists( 'mankai_portal_email_layout_themes' ) ) {
		return $out;
	}
	foreach ( mankai_portal_email_layout_themes() as $id => $theme ) {
		if ( ! empty( $theme['built_in'] ) ) {
			continue;
		}
		$tokens = (array) $theme['tokens'];
		$out[]  = array(
			'id'     => (string) $id,
			'name'   => (string) $theme['name'],
			'tokens' => array_merge( $tokens, mankai_email_look_extras_from_theme( $tokens ) ),
			'hero'   => '',
			'from'   => 'theme',
		);
	}
	return $out;
}

/**
 * The email palettes the studio saved, dressed with the Brand's main colour for buttons (a palette has no accent of
 * its own: the studio's branding gave it).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_email_looks_palette_sources() {
	$out = array();
	if ( ! function_exists( 'mankai_portal_email_palette_custom_store' ) ) {
		return $out;
	}
	$accent = function_exists( 'mankai_brand' ) ? mankai_brand()['main'] : '#262626';
	foreach ( mankai_portal_email_palette_custom_store() as $id => $raw ) {
		$id = sanitize_key( (string) $id );
		if ( '' === $id || ! is_array( $raw ) ) {
			continue;
		}
		$tokens = mankai_portal_email_layout_tokens_from_palette( mankai_portal_email_palette( $id ), $accent );
		$out[]  = array(
			'id'     => $id,
			'name'   => sanitize_text_field( (string) ( $raw['label'] ?? $id ) ),
			'tokens' => array_merge( $tokens, mankai_email_look_extras_from_theme( $tokens ) ),
			'hero'   => '',
			'from'   => 'palette',
		);
	}
	return $out;
}

/**
 * Add one source as a Look, under its own id when that is free. Nothing when it was moved before.
 *
 * @param array<string,array<string,mixed>> $rows   The studio's Looks, added to.
 * @param array<string,mixed>               $source One source.
 * @return string The new Look's id, or ''.
 */
function mankai_email_looks_migrate_one( array &$rows, array $source ) {
	$key = $source['from'] . ':' . $source['id'];
	foreach ( $rows as $row ) {
		if ( ( $row['source'] ?? '' ) === $key ) {
			return '';
		}
	}
	if ( count( $rows ) >= mankai_email_looks_max() ) {
		return '';
	}
	$name  = '' === $source['name'] ? $source['id'] : $source['name'];
	$taken = array_merge( array_keys( mankai_email_look_builtin_rows() ), array_keys( mankai_email_look_aliases() ), array_keys( $rows ) );
	$id    = '' !== $source['id'] && ! in_array( $source['id'], $taken, true ) ? $source['id'] : mankai_email_look_new_id( $name );
	while ( isset( $rows[ $id ] ) ) {
		$id .= '-2';
	}
	$rows[ $id ] = array(
		'name'   => '' === $name ? $id : $name,
		'tokens' => mankai_email_look_sanitize_tokens( $source['tokens'] ),
		'hero'   => mankai_email_look_hero_url( $source['hero'] ),
		'from'   => $source['from'],
		'source' => $key,
	);
	return $id;
}

/**
 * Whether this person should see the note "We used your brand colours and logo": the move made Looks from what the
 * studio had, and they have not seen the note.
 *
 * @param int $user_id Person.
 * @return bool
 */
function mankai_email_looks_note_due( $user_id ) {
	if ( (int) $user_id <= 0 || '' !== (string) get_user_meta( (int) $user_id, 'mankai_email_looks_note_seen', true ) ) {
		return false;
	}
	foreach ( mankai_email_looks_custom_store() as $row ) {
		if ( '' !== $row['from'] ) {
			return true;
		}
	}
	return false;
}
