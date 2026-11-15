<?php
/**
 * Portal shell menu from module dimmers (Prompt 25).
 *
 * Does not call apply_defaults. Client projects are removed; photographer
 * installs from before August 2026 stored their Sessions row under the key
 * `projects`, so a stored `projects` row becomes `sessions` (relabelled
 * Sessions when it still says Projects) and is never shown as its own item
 * (decision 8.1).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_MENU_SESSIONS_KEY_MIGRATED' ) ) {
	define( 'MANKAI_PORTAL_OPT_MENU_SESSIONS_KEY_MIGRATED', 'mankai_portal_menu_sessions_key_migrated' );
}

/**
 * Module flags for portal shell menu construction.
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return array<string, bool>
 */
function mankai_portal_portal_menu_modules( $mods = null ) {
	$passed = is_array( $mods );
	if ( ! $passed ) {
		if ( function_exists( 'mankai_portal_module_enabled' ) ) {
			$mods = array(
				'sessions'  => (bool) mankai_portal_module_enabled( 'sessions' ),
				'galleries' => (bool) mankai_portal_module_enabled( 'galleries' ),
				'print'     => (bool) mankai_portal_module_enabled( 'print' ),
			);
		} else {
			$photo = function_exists( 'mankai_portal_is_mode' ) && mankai_portal_is_mode( 'photographer' );
			$mods  = array(
				'sessions'  => (bool) $photo,
				'galleries' => (bool) $photo,
				'print'     => (bool) $photo,
			);
		}
	}

	$out = array(
		'sessions' => ! empty( $mods['sessions'] ),
	);
	if ( $passed ) {
		if ( array_key_exists( 'galleries', $mods ) ) {
			$out['galleries'] = ! empty( $mods['galleries'] );
		}
		if ( array_key_exists( 'print', $mods ) ) {
			$out['print'] = ! empty( $mods['print'] );
		}
	} else {
		$out['galleries'] = ! empty( $mods['galleries'] );
		$out['print']     = ! empty( $mods['print'] );
	}

	return $out;
}

/**
 * Whether a stored menu label is the default Projects noun.
 *
 * @param string $label Menu label.
 * @return bool
 */
function mankai_portal_menu_label_is_projects( $label ) {
	return 'projects' === strtolower( trim( (string) $label ) );
}

/**
 * Relabel a remapped Sessions row that still says Projects.
 *
 * @param array<string, mixed> $item Menu row.
 * @return array<string, mixed>
 */
function mankai_portal_menu_normalize_sessions_row_from_projects( $item ) {
	if ( ! is_array( $item ) ) {
		return array();
	}
	$label = (string) ( $item['label'] ?? '' );
	if ( '' === trim( $label ) || mankai_portal_menu_label_is_projects( $label ) ) {
		$item['label'] = 'Sessions';
	}
	$icon = (string) ( $item['icon'] ?? '' );
	if ( '' === $icon || 'dashicons-admin-site-alt3' === $icon ) {
		$item['icon'] = 'dashicons-camera';
	}
	return $item;
}

/**
 * Remap stored `projects` rows (the pre-August Sessions key) to `sessions`.
 *
 * Does not inject rows. Does not call apply_defaults.
 *
 * @param array<int, array<string, mixed>>                       $items Stored menu rows.
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods  Optional override.
 * @return array{items: array<int, array<string, mixed>>, changed: bool}
 */
function mankai_portal_migrate_stored_menu_session_keys( $items, $mods = null ) {
	$mods    = mankai_portal_portal_menu_modules( $mods );
	$items   = is_array( $items ) ? $items : array();
	$out     = array();
	$changed = false;

	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $item['key'] ?? '' ) ) : strtolower( (string) ( $item['key'] ?? '' ) );
		if ( 'projects' === $key && ! empty( $mods['sessions'] ) ) {
			$item        = mankai_portal_menu_normalize_sessions_row_from_projects( $item );
			$item['key'] = 'sessions';
			$changed     = true;
		}
		$out[] = $item;
	}

	return array(
		'items'   => $out,
		'changed' => $changed,
	);
}

/**
 * Default portal menu row for a module key.
 *
 * @param string $key sessions|galleries|print_shop.
 * @return array<string, mixed>|null
 */
function mankai_portal_shell_menu_default_row( $key ) {
	$key  = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : strtolower( (string) $key );
	$rows = array(
		'sessions'   => array(
			'key'     => 'sessions',
			'label'   => 'Sessions',
			'icon'    => 'dashicons-camera',
			'order'   => 20,
			'enabled' => 1,
		),
		'galleries'  => array(
			'key'     => 'galleries',
			'label'   => 'Galleries',
			'icon'    => 'dashicons-images-alt2',
			'order'   => 30,
			'enabled' => 1,
		),
		'print_shop' => array(
			'key'     => 'print_shop',
			'label'   => 'Print Orders',
			'icon'    => 'dashicons-printer',
			'order'   => 40,
			'enabled' => 1,
		),
	);

	return isset( $rows[ $key ] ) ? $rows[ $key ] : null;
}

/**
 * Insert a menu row after the first item with $after_key, or after dashboard.
 *
 * @param array<int, array<string, mixed>> $items     Menu rows.
 * @param string                           $after_key Key to insert after.
 * @param array<string, mixed>             $row       New row.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_shell_menu_insert_after_key( $items, $after_key, $row ) {
	$items     = is_array( $items ) ? $items : array();
	$after_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $after_key ) : strtolower( (string) $after_key );
	$out       = array();
	$inserted  = false;

	foreach ( $items as $item ) {
		$out[] = $item;
		if ( $inserted || ! is_array( $item ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $item['key'] ?? '' ) ) : strtolower( (string) ( $item['key'] ?? '' ) );
		if ( $after_key === $key ) {
			$out[]    = $row;
			$inserted = true;
		}
	}

	if ( ! $inserted && 'dashboard' !== $after_key ) {
		return mankai_portal_shell_menu_insert_after_key( $items, 'dashboard', $row );
	}

	if ( ! $inserted ) {
		$out[] = $row;
	}

	return array_values( $out );
}

/**
 * Build portal shell menu items from stored rows + module flags.
 *
 * @param array<int, array<string, mixed>>                       $items Stored menu rows.
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods  Optional override.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_shell_menu_items_from_modules( $items, $mods = null ) {
	$mods     = mankai_portal_portal_menu_modules( $mods );
	$migrated = mankai_portal_migrate_stored_menu_session_keys( $items, $mods );
	$items    = $migrated['items'];
	$out      = array();
	$has      = array();

	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $item['key'] ?? '' ) ) : strtolower( (string) ( $item['key'] ?? '' ) );
		if ( '' === $key ) {
			continue;
		}
		if ( 'sessions' === $key && empty( $mods['sessions'] ) ) {
			continue;
		}
		if ( 'sessions' === $key && mankai_portal_menu_label_is_projects( (string) ( $item['label'] ?? '' ) ) ) {
			$item = mankai_portal_menu_normalize_sessions_row_from_projects( $item );
		}
		// A stored `projects` row left unmigrated (Sessions off) is never shown.
		if ( 'projects' === $key ) {
			continue;
		}
		if ( 'galleries' === $key ) {
			continue;
		}
		if ( 'documents' === $key ) {
			continue;
		}
		if ( 'print_shop' === $key && array_key_exists( 'print', $mods ) && empty( $mods['print'] ) ) {
			continue;
		}
		$out[]       = $item;
		$has[ $key ] = true;
	}

	if ( ! empty( $mods['sessions'] ) && empty( $has['sessions'] ) ) {
		$row = mankai_portal_shell_menu_default_row( 'sessions' );
		if ( $row ) {
			$out             = mankai_portal_shell_menu_insert_after_key( $out, 'dashboard', $row );
			$has['sessions'] = true;
		}
	}
	if ( ! empty( $mods['print'] ) && empty( $has['print_shop'] ) ) {
		$row = mankai_portal_shell_menu_default_row( 'print_shop' );
		if ( $row ) {
			$after = ! empty( $has['sessions'] ) ? 'sessions' : 'dashboard';
			$out   = mankai_portal_shell_menu_insert_after_key( $out, $after, $row );
		}
	}

	return array_values( $out );
}

/**
 * One-shot: persist photographer Sessions menu key without apply_defaults.
 *
 * @return bool True when stored menu_items were written this request.
 */
function mankai_portal_maybe_migrate_portal_menu_session_keys() {
	$stamp = MANKAI_PORTAL_OPT_MENU_SESSIONS_KEY_MIGRATED;
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return false;
	}

	$opt = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, false );
	if ( ! is_array( $raw ) ) {
		update_option( $stamp, '1', false );
		return false;
	}

	$items  = isset( $raw['shell']['menu_items'] ) && is_array( $raw['shell']['menu_items'] ) ? $raw['shell']['menu_items'] : array();
	$result = mankai_portal_migrate_stored_menu_session_keys( $items );
	update_option( $stamp, '1', false );

	if ( empty( $result['changed'] ) ) {
		return false;
	}

	if ( ! isset( $raw['shell'] ) || ! is_array( $raw['shell'] ) ) {
		$raw['shell'] = array();
	}
	$raw['shell']['menu_items'] = $result['items'];
	update_option( $opt, $raw );

	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	} elseif ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $opt, 'options' );
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}

	return true;
}
