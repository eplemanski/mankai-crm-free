<?php
/**
 * Email Looks: how an email is dressed (colours, type, shape, spacing), one model for the studio's emails and for
 * campaigns. It replaces three: the email layout themes, the email palettes and Mankai Reach's starter looks.
 *
 * A Look is { name, about, built_in, tokens, hero }: the tokens of looks-builtins.php, complete on every Look. The
 * built-ins are fixed; the studio's own Looks live in the option `mankai_email_looks_custom` and are created, renamed
 * and deleted through the `email-looks` app resource (src/app/resources/email-looks.php). Every save fires
 * `mankai_email_look_saved` with the Look's id.
 *
 * The studio's Look today is the theme its email layout chose, else its email palette: choosing a Look here changes
 * nothing any studio email sends until the send path reads Looks (package 39). Old ids still resolve through
 * mankai_email_look_aliases().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/looks-builtins.php';

add_action( 'admin_init', 'mankai_email_looks_maybe_migrate' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_email_looks' );

/**
 * The most Looks of its own a studio keeps.
 *
 * @return int
 */
function mankai_email_looks_max() {
	return 50;
}

/**
 * Old ids that name a Look: the email palettes' style packs before the palettes (a site may still hold one). A Look
 * merged into another after the owner's side-by-side adds its id here, so a stored choice keeps resolving.
 *
 * @return array<string,string> Old id => Look id.
 */
function mankai_email_look_aliases() {
	return array(
		'card'    => 'classic',
		'letter'  => 'paper',
		'studio'  => 'band',
		'minimal' => 'plain',
	);
}

/**
 * Every Look: the built-ins, then the studio's own, keyed by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_email_looks() {
	$out = array();
	foreach ( mankai_email_look_builtin_rows() as $id => $row ) {
		$out[ $id ] = $row + array( 'hero' => '' );
	}
	foreach ( mankai_email_looks_custom_store() as $id => $row ) {
		if ( isset( $out[ $id ] ) ) {
			continue; // A built-in always keeps its id.
		}
		$out[ $id ] = array(
			'name'     => $row['name'],
			'about'    => '',
			'built_in' => false,
			'tokens'   => mankai_email_look_sanitize_tokens( $row['tokens'] ),
			'hero'     => mankai_email_look_hero_url( $row['hero'] ),
		);
	}
	return $out;
}

/**
 * One Look by its id or an old id, with its id; null when nothing has that id.
 *
 * @param string $id Look id or an alias.
 * @return array<string,mixed>|null
 */
function mankai_email_look( $id ) {
	$id    = mankai_email_look_resolve_id( $id );
	$looks = mankai_email_looks();
	return '' !== $id && isset( $looks[ $id ] ) ? array( 'id' => $id ) + $looks[ $id ] : null;
}

/**
 * The Look id an id stands for: itself, or the Look an old id was merged into.
 *
 * @param mixed $id Raw id.
 * @return string
 */
function mankai_email_look_resolve_id( $id ) {
	$id      = is_scalar( $id ) ? sanitize_key( (string) $id ) : '';
	$aliases = mankai_email_look_aliases();
	return isset( $aliases[ $id ] ) ? $aliases[ $id ] : $id;
}

/**
 * The studio's Look id: the theme its email layout chose when a layout is stored, else its email palette, else
 * Classic.
 *
 * @return string
 */
function mankai_email_look_current() {
	$id = '';
	if ( function_exists( 'mankai_portal_email_layout_is_stored' ) && mankai_portal_email_layout_is_stored() ) {
		$layout = get_option( MANKAI_PORTAL_OPT_EMAIL_LAYOUT, array() );
		$id     = is_array( $layout ) ? (string) ( $layout['theme_id'] ?? '' ) : '';
	}
	if ( '' === $id && function_exists( 'mankai_portal_email_active_palette_id' ) ) {
		$id = (string) mankai_portal_email_active_palette_id();
	}
	$look = mankai_email_look( $id );
	return null === $look ? 'classic' : (string) $look['id'];
}

/**
 * Tokens checked against their specs; anything missing or out of bounds takes Classic's value.
 *
 * @param mixed $tokens Raw tokens.
 * @return array<string,mixed> Every token, in order.
 */
function mankai_email_look_sanitize_tokens( $tokens ) {
	$tokens   = is_array( $tokens ) ? $tokens : array();
	$builtins = mankai_email_look_builtin_rows();
	$fallback = $builtins['classic']['tokens'] ?? array();
	$stacks   = array_values( mankai_email_look_font_stacks() );
	$out      = array();
	foreach ( mankai_email_look_token_specs() as $name => $spec ) {
		$value        = mankai_email_look_sanitize_token( $tokens[ $name ] ?? null, $spec, $stacks );
		$out[ $name ] = null === $value ? ( $fallback[ $name ] ?? null ) : $value;
	}
	return $out;
}

/**
 * One token's value checked against its spec, or null.
 *
 * @param mixed               $raw    Raw value.
 * @param array<string,mixed> $spec   The token's kind and bounds.
 * @param string[]            $stacks The stacks a Look may use.
 * @return mixed
 */
function mankai_email_look_sanitize_token( $raw, array $spec, array $stacks ) {
	if ( ! is_scalar( $raw ) ) {
		return null;
	}
	$kind = (string) ( $spec['kind'] ?? '' );
	if ( 'colour' === $kind ) {
		$hex = sanitize_hex_color( trim( (string) $raw ) );
		return is_string( $hex ) && 7 === strlen( $hex ) ? strtolower( $hex ) : null;
	}
	if ( 'int' === $kind ) {
		$n = is_numeric( (string) $raw ) ? (int) $raw : null;
		return null !== $n && $n >= (int) $spec['min'] && $n <= (int) $spec['max'] ? $n : null;
	}
	if ( 'choice' === $kind ) {
		return in_array( (string) $raw, (array) $spec['values'], true ) ? (string) $raw : null;
	}
	return in_array( trim( (string) $raw ), $stacks, true ) ? trim( (string) $raw ) : null;
}

/**
 * The hero picture a Look may carry: only a plain address in the public uploads folder, never a private-media or
 * signed one (those stop working, or let anyone who has the email open a client's photo).
 *
 * @param mixed $url Candidate address.
 * @return string The address, or ''.
 */
function mankai_email_look_hero_url( $url ) {
	$url = is_scalar( $url ) ? esc_url_raw( trim( (string) $url ) ) : '';
	if ( '' === $url || ! function_exists( 'mankai_portal_email_hero_url_is_public_uploads' ) ) {
		return '';
	}
	return mankai_portal_email_hero_url_is_public_uploads( $url ) ? $url : '';
}

/**
 * The studio's own Looks as stored, each row cleaned: { name, tokens, hero, from, source } (`from` and `source`: what
 * the move to Looks made it from, '' for one made here).
 *
 * @return array<string,array{name:string,tokens:array<string,mixed>,hero:string,from:string,source:string}>
 */
function mankai_email_looks_custom_store() {
	$raw = get_option( 'mankai_email_looks_custom', array() );
	$out = array();
	foreach ( is_array( $raw ) ? $raw : array() as $id => $row ) {
		$id = sanitize_key( (string) $id );
		if ( '' === $id || ! is_array( $row ) || count( $out ) >= mankai_email_looks_max() ) {
			continue;
		}
		$name       = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		$out[ $id ] = array(
			'name'   => '' === $name ? $id : $name,
			'tokens' => is_array( $row['tokens'] ?? null ) ? $row['tokens'] : array(),
			'hero'   => is_scalar( $row['hero'] ?? null ) ? (string) $row['hero'] : '',
			'from'   => sanitize_key( (string) ( $row['from'] ?? '' ) ),
			'source' => sanitize_text_field( (string) ( $row['source'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * Store the studio's own Looks and say which one changed.
 *
 * @param array<string,array<string,mixed>> $rows    Id => row.
 * @param string[]                          $changed Ids saved.
 * @return void
 */
function mankai_email_looks_custom_write( array $rows, array $changed ) {
	update_option( 'mankai_email_looks_custom', $rows, false );
	foreach ( $changed as $id ) {
		/**
		 * A Look was saved (created, renamed or changed): whatever was drawn with it may be drawn again.
		 *
		 * @param string $look_id The Look's id.
		 */
		do_action( 'mankai_email_look_saved', (string) $id );
	}
}

/**
 * A new Look of the studio's own.
 *
 * @param string $name   Its name.
 * @param mixed  $tokens Its tokens (missing ones take Classic's), or null to copy the Look `$from`.
 * @param string $from   The Look it starts from, when no tokens are given.
 * @return string|WP_Error The new Look's id.
 */
function mankai_email_look_create( $name, $tokens = null, $from = '' ) {
	$name = sanitize_text_field( (string) $name );
	if ( '' === $name ) {
		return new WP_Error( 'look_name', __( 'Give the look a name.', 'mankai-crm' ) );
	}
	$rows = mankai_email_looks_custom_store();
	if ( count( $rows ) >= mankai_email_looks_max() ) {
		return new WP_Error( 'look_limit', __( 'You have the most looks you can keep. Delete one first.', 'mankai-crm' ) );
	}
	$base = mankai_email_look( $from );
	if ( ! is_array( $tokens ) ) {
		$tokens = null === $base ? array() : $base['tokens'];
	}
	$id          = mankai_email_look_new_id( $name );
	$rows[ $id ] = array(
		'name'   => $name,
		'tokens' => mankai_email_look_sanitize_tokens( $tokens ),
		'hero'   => null === $base ? '' : (string) $base['hero'],
		'from'   => '',
		'source' => '',
	);
	mankai_email_looks_custom_write( $rows, array( $id ) );
	return $id;
}

/**
 * Rename one of the studio's own Looks.
 *
 * @param string $id   Look id.
 * @param string $name New name.
 * @return true|WP_Error
 */
function mankai_email_look_rename( $id, $name ) {
	$id   = sanitize_key( (string) $id );
	$name = sanitize_text_field( (string) $name );
	$rows = mankai_email_looks_custom_store();
	if ( ! isset( $rows[ $id ] ) ) {
		return new WP_Error( 'look_missing', __( 'That look is not one of yours.', 'mankai-crm' ) );
	}
	if ( '' === $name ) {
		return new WP_Error( 'look_name', __( 'Give the look a name.', 'mankai-crm' ) );
	}
	$rows[ $id ]['name'] = $name;
	mankai_email_looks_custom_write( $rows, array( $id ) );
	return true;
}

/**
 * Delete one of the studio's own Looks; never a built-in, and never the studio's Look while it is in use.
 *
 * @param string $id Look id.
 * @return true|WP_Error
 */
function mankai_email_look_delete( $id ) {
	$id   = sanitize_key( (string) $id );
	$rows = mankai_email_looks_custom_store();
	if ( ! isset( $rows[ $id ] ) ) {
		return new WP_Error( 'look_missing', __( 'That look is not one of yours.', 'mankai-crm' ) );
	}
	if ( mankai_email_look_current() === $id ) {
		return new WP_Error( 'look_in_use', __( 'Your emails use this look. Choose another one first.', 'mankai-crm' ) );
	}
	unset( $rows[ $id ] );
	mankai_email_looks_custom_write( $rows, array() );
	return true;
}

/**
 * A new Look id from its name, taken by no Look and no alias.
 *
 * @param string $name The Look's name.
 * @return string
 */
function mankai_email_look_new_id( $name ) {
	$base  = substr( sanitize_key( str_replace( ' ', '-', strtolower( (string) $name ) ) ), 0, 40 );
	$base  = '' === $base ? 'look' : $base;
	$taken = array_merge( array_keys( mankai_email_looks() ), array_keys( mankai_email_look_aliases() ) );
	$id    = $base;
	$n     = 2;
	while ( in_array( $id, $taken, true ) ) {
		$id = $base . '-' . $n;
		++$n;
	}
	return $id;
}

/**
 * A Look as the themes' 16 tokens, for the email layout renderer of today
 * (mankai_portal_email_layout_overlay_style_tokens()), which knows only the themes' nine stacks.
 *
 * @param array<string,mixed> $look A Look from mankai_email_look().
 * @return array<string,mixed>
 */
function mankai_email_look_legacy_theme( array $look ) {
	$tokens    = is_array( $look['tokens'] ?? null ) ? $look['tokens'] : array();
	$stacks    = mankai_email_look_font_stacks();
	$fallbacks = mankai_email_look_stack_fallbacks();
	foreach ( array( 'headfont', 'bodyfont' ) as $role ) {
		$key = array_search( (string) ( $tokens[ $role ] ?? '' ), $stacks, true );
		if ( is_string( $key ) && isset( $fallbacks[ $key ] ) ) {
			$tokens[ $role ] = $stacks[ $fallbacks[ $key ] ];
		}
	}
	$out = array();
	foreach ( mankai_portal_email_layout_theme_token_names() as $name ) {
		$out[ $name ] = $tokens[ $name ] ?? null;
	}
	return mankai_portal_email_layout_sanitize_theme( $out );
}

/**
 * The version of the move from themes and palettes to Looks.
 *
 * @return string
 */
function mankai_email_looks_migration_version() {
	return '1';
}

/**
 * Move saved themes and palettes into Looks once, on the first admin load after this version.
 *
 * @return void
 */
function mankai_email_looks_maybe_migrate() {
	if ( mankai_email_looks_migration_version() === (string) get_option( 'mankai_email_looks_migrated', '' ) ) {
		return;
	}
	require_once __DIR__ . '/looks-migrate.php';
	mankai_email_looks_migrate();
}

/**
 * The `email-looks` app resource: the Looks for the editor's Styles card and the Look page, their create, rename and
 * delete, and the Brand's save.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_email_looks( $resources ) {
	$resources                = is_array( $resources ) ? $resources : array();
	$read                     = 'mankai_app_email_looks_may_read';
	$edit                     = 'mankai_app_email_looks_may_edit';
	$resources['email-looks'] = array(
		'file' => dirname( __DIR__, 2 ) . '/app/resources/email-looks.php',
		'ops'  => array(
			'list'       => array(
				'callback'   => 'mankai_app_email_looks_op_list',
				'permission' => $read,
			),
			'for-editor' => array(
				'callback'   => 'mankai_app_email_looks_op_for_editor',
				'permission' => $read,
				'args'       => array(
					'kind'    => 'key',
					'look_id' => 'key',
				),
			),
			'create'     => array(
				'callback'   => 'mankai_app_email_looks_op_create',
				'permission' => $edit,
				'write'      => true,
				'args'       => array(
					'name' => array(
						'type'     => 'text',
						'required' => true,
						'max'      => 80,
					),
					'from' => 'key',
				),
			),
			'rename'     => array(
				'callback'   => 'mankai_app_email_looks_op_rename',
				'permission' => $edit,
				'write'      => true,
				'args'       => array(
					'id'   => array(
						'type'     => 'key',
						'required' => true,
					),
					'name' => array(
						'type'     => 'text',
						'required' => true,
						'max'      => 80,
					),
				),
			),
			'delete'     => array(
				'callback'   => 'mankai_app_email_looks_op_delete',
				'permission' => $edit,
				'write'      => true,
				'args'       => array(
					'id' => array(
						'type'     => 'key',
						'required' => true,
					),
				),
			),
			'note-seen'  => array(
				'callback'   => 'mankai_app_email_looks_op_note_seen',
				'permission' => $read,
				'write'      => true,
			),
			'brand-save' => array(
				'callback'   => 'mankai_app_email_looks_op_brand_save',
				'permission' => $read,
				'write'      => true,
				'args'       => array(
					'main'         => array(
						'type' => 'text',
						'max'  => 7,
					),
					'accent'       => array(
						'type' => 'text',
						'max'  => 7,
					),
					'background'   => array(
						'type' => 'text',
						'max'  => 7,
					),
					'heading_font' => array(
						'type' => 'text',
						'max'  => 60,
					),
					'body_font'    => array(
						'type' => 'text',
						'max'  => 60,
					),
				),
			),
		),
	);
	return $resources;
}
