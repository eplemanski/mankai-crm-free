<?php
/**
 * Session-type archive: "Delete" on a session type hides the row instead of
 * removing it. Select on the Session types list archives several at once, in
 * one write (bulk-archive.php).
 *
 * Session types are option rows, not posts, so WordPress' trash is unavailable.
 * The row therefore grows two fields - `archived` (bool) and `archived_at`
 * (unix timestamp) - and every screen that lists types *for use* (the `/book/`
 * picker, the services-page grouping, package cards, the wizard, the CRM's own
 * "pick a session type" dropdowns, the Elementor Packages widget) filters them
 * out through {@see mankai_session_types_exclude_archived()}.
 *
 * Resolving a *single* type by key deliberately keeps finding archived rows:
 * sessions, quotes and bookings store the key, and a session booked last year
 * must still render its type's name, colour and duration after the studio
 * retires it. That asymmetry - filter the lists, never the lookups - is the
 * whole design.
 *
 * Permanent removal stays available, but only from the Archive screen and only
 * for a type that is archived ({@see mankai_session_type_delete()}, which the
 * admin-post handler and the Archive resource both call).
 *
 * Core, not staff-only: the booking route is a public request and reads these
 * helpers, exactly like features/session-types/categories.php beside it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option latched once existing installs carry the archive keys. */
if ( ! defined( 'MANKAI_PORTAL_OPT_ST_ARCHIVE_UPGRADED' ) ) {
	define( 'MANKAI_PORTAL_OPT_ST_ARCHIVE_UPGRADED', 'mankai_portal_st_archive_upgraded' );
}

/**
 * Is this session-type row archived?
 *
 * @param mixed $st Session type row.
 * @return bool
 */
function mankai_session_type_is_archived( $st ) {
	return is_array( $st ) && ! empty( $st['archived'] );
}

/**
 * When a row was archived.
 *
 * @param mixed $st Session type row.
 * @return int Unix timestamp, or 0 when unknown / never archived.
 */
function mankai_session_type_archived_at( $st ) {
	if ( ! is_array( $st ) ) {
		return 0;
	}
	return max( 0, (int) ( $st['archived_at'] ?? 0 ) );
}

/**
 * Drop archived rows from a session-type list.
 *
 * The one chokepoint every picker goes through. Keys are preserved as a list
 * (array_values), because callers index the result positionally.
 *
 * @param mixed $types Session type rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_session_types_exclude_archived( $types ) {
	if ( ! is_array( $types ) ) {
		return array();
	}
	$out = array();
	foreach ( $types as $st ) {
		if ( is_array( $st ) && mankai_session_type_is_archived( $st ) ) {
			continue;
		}
		$out[] = $st;
	}
	return array_values( $out );
}

/**
 * Only the archived rows, newest first.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_session_types_archived_rows() {
	$settings = function_exists( 'mankai_session_type_categories_settings' )
		? mankai_session_type_categories_settings()
		: array();
	$types    = is_array( $settings['session_types'] ?? null ) ? array_values( $settings['session_types'] ) : array();

	$rows = array();
	foreach ( $types as $st ) {
		if ( is_array( $st ) && mankai_session_type_is_archived( $st ) ) {
			$rows[] = $st;
		}
	}

	usort(
		$rows,
		static function ( $a, $b ) {
			$cmp = mankai_session_type_archived_at( $b ) <=> mankai_session_type_archived_at( $a );
			if ( 0 !== $cmp ) {
				return $cmp;
			}
			return strnatcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
		}
	);

	return $rows;
}

/**
 * The price an Archive row shows: the default currency's symbol and whole units.
 *
 * @param mixed $price Stored base price.
 * @return string
 */
function mankai_session_type_archive_price_text( $price ) {
	$code = function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD';
	$raw  = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( $code ) : '$';
	$sym  = $raw . ( ( function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $raw ) ) ? ' ' : '' );
	return $sym . number_format( (float) $price, 0 );
}

/**
 * The date an Archive row shows for when a type was archived.
 *
 * @param int $when Unix timestamp (0 when unknown).
 * @return string The date in the site's date format, or "-".
 */
function mankai_session_type_archive_date_text( $when ) {
	if ( (int) $when < 1 ) {
		return '-';
	}
	$format = (string) get_option( 'date_format' );
	$format = '' === $format ? 'Y-m-d' : $format;
	return function_exists( 'wp_date' ) ? (string) wp_date( $format, (int) $when ) : (string) date_i18n( $format, (int) $when );
}

/**
 * What the Archive screen shows of one archived type, as text and numbers: the PHP page prints it and the
 * Archive resource sends it, so the two agree.
 *
 * @param array<string, mixed> $st Stored session type row.
 * @return array<string, mixed> key, label, category, amount (the base price), price, when (the stamp),
 *                              archived and confirm (all text); empty when the row has no key.
 */
function mankai_session_type_archive_row_data( array $st ) {
	$key = sanitize_key( (string) ( $st['key'] ?? '' ) );
	if ( '' === $key ) {
		return array();
	}
	$label = sanitize_text_field( (string) ( $st['label'] ?? $key ) );
	$label = '' === trim( $label ) ? $key : $label;

	$cat_key  = function_exists( 'mankai_session_type_category_slug' ) ? mankai_session_type_category_slug( $st['category'] ?? '' ) : sanitize_key( (string) ( $st['category'] ?? '' ) );
	$cat_row  = ( '' !== $cat_key && function_exists( 'mankai_session_type_category' ) ) ? mankai_session_type_category( $cat_key ) : null;
	$cat_name = is_array( $cat_row ) ? (string) $cat_row['name'] : $cat_key;

	$when   = mankai_session_type_archived_at( $st );
	$amount = (float) ( $st['base_price'] ?? 0 );
	return array(
		'key'      => $key,
		'label'    => $label,
		'category' => '' !== $cat_name ? $cat_name : '-',
		'amount'   => $amount,
		'price'    => mankai_session_type_archive_price_text( $amount ),
		'when'     => $when,
		'archived' => mankai_session_type_archive_date_text( $when ),
		'confirm'  => sprintf(
			/* translators: %s: session type name */
			__( 'Delete “%s” permanently? This cannot be undone. Sessions that used it will lose its name and pricing.', 'mankai-crm' ),
			$label
		),
	);
}

/**
 * Is this session type archived, live, or not stored at all?
 *
 * @param string $key Session type key.
 * @return string `archived`, `live` (also when another stored row of that key is live), or `none`.
 */
function mankai_session_type_archive_state( $key ) {
	$key      = sanitize_key( (string) $key );
	$existing = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$types    = is_array( $existing ) && is_array( $existing['session_types'] ?? null ) ? $existing['session_types'] : array();
	$state    = 'none';
	foreach ( $types as $t ) {
		if ( '' === $key || ! is_array( $t ) || sanitize_key( (string) ( $t['key'] ?? '' ) ) !== $key ) {
			continue;
		}
		if ( ! mankai_session_type_is_archived( $t ) ) {
			return 'live';
		}
		$state = 'archived';
	}
	return $state;
}

/**
 * The nonced admin-post address of a row action on the Archive screen, bound to the type's key.
 *
 * @param string $action `restore` or `delete`.
 * @param string $key    Session type key.
 * @return string The address, HTML-escaped as wp_nonce_url() returns it.
 */
function mankai_session_type_archive_action_url( $action, $key ) {
	$name = 'delete' === $action ? 'mankai_portal_delete_session_type' : 'mankai_portal_restore_session_type';
	$url  = add_query_arg(
		array(
			'action'    => $name,
			'cp_st_key' => $key,
		),
		admin_url( 'admin-post.php' )
	);
	return wp_nonce_url( $url, $name . '_' . $key, 'delete' === $action ? 'cp_portal_delete_st_nonce' : 'cp_portal_restore_st_nonce' );
}

/**
 * Delete an archived session type for good (the Archive screen's "Delete permanently").
 *
 * A type that is not archived is never deleted here: live types are in use by sessions, quotes and booking
 * pages, and only the Archive screen offers this. Callers check the person's permission first.
 *
 * @param string $key Session type key.
 * @return string `deleted`, `not_found` (no such type), or `not_archived` (it is live; nothing changed).
 */
function mankai_session_type_delete( $key ) {
	$key   = sanitize_key( (string) $key );
	$state = mankai_session_type_archive_state( $key );
	if ( 'archived' !== $state ) {
		return 'live' === $state ? 'not_archived' : 'not_found';
	}
	$existing = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$existing = is_array( $existing ) ? $existing : array();
	$types    = is_array( $existing['session_types'] ?? null ) ? $existing['session_types'] : array();

	$types = array_values(
		array_filter(
			$types,
			static function ( $t ) use ( $key ) {
				return sanitize_key( (string) ( $t['key'] ?? '' ) ) !== $key;
			}
		)
	);

	$existing['session_types'] = $types;
	if ( empty( $types ) ) {
		$existing['_session_types_user_cleared'] = 1;
	} else {
		unset( $existing['_session_types_user_cleared'] );
	}
	$to_save = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
		? mankai_portal_sanitize_portal_foundation_settings( $existing )
		: $existing;
	update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $to_save, false );
	mankai_portal_invalidate_foundation_option_cache();
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}
	return 'deleted';
}

/**
 * Add the archive keys to a stored option array, without touching anything else.
 *
 * Pure: the caller decides whether anything is worth writing. Idempotent by
 * construction - a second pass finds every key present and returns the input
 * unchanged. Mirrors {@see mankai_session_type_categories_upgrade_shape()}.
 *
 * @param array<string, mixed> $raw Stored portal foundation option.
 * @return array<string, mixed>
 */
function mankai_session_type_archive_upgrade_shape( array $raw ) {
	if ( ! is_array( $raw['session_types'] ?? null ) ) {
		return $raw;
	}

	foreach ( $raw['session_types'] as $idx => $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( ! array_key_exists( 'archived', $st ) ) {
			$raw['session_types'][ $idx ]['archived'] = 0;
		}
		if ( ! array_key_exists( 'archived_at', $st ) ) {
			$raw['session_types'][ $idx ]['archived_at'] = 0;
		}
	}

	return $raw;
}

/**
 * Existing installs: add the archive keys once, then latch.
 *
 * @return bool True when this request ran the upgrade (including a no-op).
 */
function mankai_session_type_archive_maybe_upgrade() {
	$stamp = MANKAI_PORTAL_OPT_ST_ARCHIVE_UPGRADED;
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}

	$opt = function_exists( 'mankai_session_type_categories_option_key' )
		? mankai_session_type_categories_option_key()
		: 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, false );
	if ( ! is_array( $raw ) ) {
		// Nothing stored yet: a fresh install gets the seeded defaults instead.
		update_option( $stamp, '1', false );
		return true;
	}

	$upgraded = mankai_session_type_archive_upgrade_shape( $raw );
	if ( $upgraded !== $raw ) {
		update_option( $opt, $upgraded, false );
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
 * MkPortal URL of the Archive screen.
 *
 * @param array<string, mixed> $args Extra query args.
 * @return string
 */
function mankai_session_type_archive_admin_url( array $args = array() ) {
	return mankai_admin_portal_url( 'session-type-archive', $args );
}

/**
 * Flip the archive flag on stored session types (one from the editor, several from Select).
 *
 * Pure enough to test: takes and returns the rows, so the option write stays in
 * mankai_session_type_archive_store_many(). A type already in the target state counts as done and
 * keeps its stamp; a key that names no type fails.
 *
 * @param array<int, array<string, mixed>> $types    Stored rows.
 * @param array<int, string>               $keys     Session type keys.
 * @param bool                             $archived Target state.
 * @param int                              $now      Timestamp to stamp with (0 = time()).
 * @return array{types: array<int, array<string, mixed>>, changed: bool, done: string[], failed: string[]}
 */
function mankai_session_types_set_archived_many( array $types, array $keys, $archived, $now = 0 ) {
	$archived = (bool) $archived;
	$now      = (int) $now > 0 ? (int) $now : time();
	$rows     = array();
	foreach ( $types as $i => $st ) {
		$st_key = is_array( $st ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : '';
		if ( '' !== $st_key && ! isset( $rows[ $st_key ] ) ) {
			$rows[ $st_key ] = $i;
		}
	}

	$out = array(
		'types'   => $types,
		'changed' => false,
		'done'    => array(),
		'failed'  => array(),
	);
	foreach ( array_unique( array_map( 'sanitize_key', array_map( 'strval', $keys ) ) ) as $key ) {
		if ( ! isset( $rows[ $key ] ) ) {
			$out['failed'][] = $key;
			continue;
		}
		$i = $rows[ $key ];
		if ( mankai_session_type_is_archived( $types[ $i ] ) !== $archived ) {
			$out['types'][ $i ]['archived']    = $archived ? 1 : 0;
			$out['types'][ $i ]['archived_at'] = $archived ? $now : 0;
			$out['changed']                    = true;
		}
		$out['done'][] = $key;
	}

	return $out;
}

/**
 * Write the session type rows into the settings option and bust the foundation caches.
 *
 * @param string                           $opt   Option name.
 * @param array<string, mixed>             $raw   The option as stored.
 * @param array<int, array<string, mixed>> $types The rows to store.
 * @return bool Whether the option was written.
 */
function mankai_session_types_save_rows( $opt, array $raw, array $types ) {
	$raw['session_types'] = $types;
	unset( $raw['_session_types_user_cleared'] );

	$to_save = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
		? mankai_portal_sanitize_portal_foundation_settings( $raw )
		: $raw;
	$saved   = update_option( $opt, $to_save, false );

	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}
	return (bool) $saved;
}

/**
 * Archive or restore session types in one option write, then bust the foundation caches.
 *
 * @param array<int, string> $keys     Session type keys.
 * @param bool               $archived Target state.
 * @return array{done: string[], failed: string[]} Keys now in that state, and keys that name no
 *                                                 type (every key when the write fails).
 */
function mankai_session_type_archive_store_many( array $keys, $archived ) {
	$opt = function_exists( 'mankai_session_type_categories_option_key' )
		? mankai_session_type_categories_option_key()
		: 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, array() );
	$raw = is_array( $raw ) ? $raw : array();

	$types = is_array( $raw['session_types'] ?? null ) ? array_values( $raw['session_types'] ) : array();
	$res   = mankai_session_types_set_archived_many( $types, $keys, $archived );
	if ( ! $res['changed'] ) {
		return array(
			'done'   => $res['done'],
			'failed' => $res['failed'],
		);
	}

	$saved = mankai_session_types_save_rows( $opt, $raw, $res['types'] );

	return array(
		'done'   => $saved ? $res['done'] : array(),
		'failed' => $saved ? $res['failed'] : array_merge( $res['done'], $res['failed'] ),
	);
}

/**
 * Archive or restore one session type (the editor's Archive, the Archive screen's Restore).
 *
 * @param string $key      Session type key.
 * @param bool   $archived Target state.
 * @return bool True when the type exists and is now in that state.
 */
function mankai_session_type_archive_store( $key, $archived ) {
	return array() !== mankai_session_type_archive_store_many( array( (string) $key ), $archived )['done'];
}

/**
 * Archive the type the editor's Archive named, and say where to look next: the Undo offer where the site can
 * undo it, the "archived" notice where it cannot.
 *
 * @param string $key Session type key ('' names nothing).
 * @return array<string,string> Query arguments of the page the editor returns to.
 */
function mankai_session_type_archive_from_editor( $key ) {
	$notice = array( 'cp_st_saved' => 'archived' );
	if ( '' === $key ) {
		return $notice;
	}
	if ( ! function_exists( 'mankai_session_types_archive_keys_with_undo' ) ) {
		mankai_session_type_archive_store( $key, true );
		return $notice;
	}
	$out  = mankai_session_types_archive_keys_with_undo( array( $key ), mankai_session_type_archive_undo_label( $key ) );
	$undo = mankai_undo_url_args( $out['undo'] );
	return $undo ? $undo : $notice;
}

/**
 * The words of the Undo toast after the editor archives a type: its name, then "archived".
 *
 * @param string $key Session type key.
 * @return string
 */
function mankai_session_type_archive_undo_label( $key ) {
	$type = function_exists( 'mankai_portal_get_session_type_by_key' ) ? mankai_portal_get_session_type_by_key( $key ) : null;
	$name = is_array( $type ) && '' !== trim( (string) ( $type['label'] ?? '' ) ) ? trim( (string) $type['label'] ) : mankai_session_type_human_label( $key );
	/* translators: %s: session type name */
	return sprintf( __( '%s archived', 'mankai-crm' ), $name );
}

/**
 * Admin-post handler: archive one session type (the editor's Archive).
 */
function mankai_portal_handle_archive_session_type() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_archive_session_type', 'cp_portal_archive_st_nonce' );

	$key   = isset( $_REQUEST['cp_st_key'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['cp_st_key'] ) ) : '';
	$redir = mankai_admin_portal_url( 'session-types', mankai_session_type_archive_from_editor( $key ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redir );
	}
	wp_safe_redirect( $redir );
	exit;
}

/**
 * Admin-post handler: restore one archived session type.
 */
function mankai_portal_handle_restore_session_type() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}

	$key = isset( $_REQUEST['cp_st_key'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['cp_st_key'] ) ) : '';
	check_admin_referer( 'mankai_portal_restore_session_type_' . $key, 'cp_portal_restore_st_nonce' );

	$ok = ( '' !== $key ) ? mankai_session_type_archive_store( $key, false ) : false;

	$redir = mankai_session_type_archive_admin_url( array( 'cp_st_arch' => $ok ? 'restored' : 'error' ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redir );
	}
	wp_safe_redirect( $redir );
	exit;
}

if ( function_exists( 'add_action' ) ) {
	// Public requests too: the booking route answers a public URL and reads the
	// archive flag off every row (same reasoning as categories.php).
	add_action( 'init', 'mankai_session_type_archive_maybe_upgrade', 3 );
	add_action( 'admin_post_mankai_portal_archive_session_type', 'mankai_portal_handle_archive_session_type' );
	add_action( 'admin_post_mankai_portal_restore_session_type', 'mankai_portal_handle_restore_session_type' );
}
