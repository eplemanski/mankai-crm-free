<?php
/**
 * Settings > Connected apps: saving the page, and the new key shown once.
 *
 * The Settings save checked the form's nonce and that the person may manage the site before it runs this.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save the page: each connection's switches and areas, then a new app when one was named.
 *
 * @param array<string,mixed> $extra The page's fields outside `cps` (`mankai_api_conn`, `mankai_api_new`), unslashed.
 * @return void
 */
function mankai_api_apps_save( array $extra ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$posted = is_array( $extra['mankai_api_conn'] ?? null ) ? $extra['mankai_api_conn'] : array();
	foreach ( mankai_api_connections() as $id => $connection ) {
		$fields = $posted[ $id ] ?? null;
		if ( is_array( $fields ) && ! empty( $fields['present'] ) ) {
			mankai_api_apps_save_connection( $connection, $fields );
		}
	}
	$new = is_array( $extra['mankai_api_new'] ?? null ) ? $extra['mankai_api_new'] : array();
	if ( '' !== trim( (string) ( $new['name'] ?? '' ) ) ) {
		mankai_api_apps_add( $new );
	}
}

/**
 * Save one connection's fields.
 *
 * @param array<string,mixed> $connection The connection as stored.
 * @param array<string,mixed> $fields     Its posted fields.
 * @return void
 */
function mankai_api_apps_save_connection( array $connection, array $fields ) {
	if ( ! empty( $fields['remove'] ) ) {
		mankai_api_connection_remove( $connection['id'] );
		return;
	}
	$active = ! empty( $fields['active'] );
	$before = $connection;
	if ( $active && 'active' !== $connection['status'] ) {
		$connection['approved'] = time();
	}
	$connection['status'] = $active ? 'active' : ( 'pending' === $connection['status'] ? 'pending' : 'paused' );
	$connection['scopes'] = mankai_api_apps_posted_scopes( is_array( $fields['areas'] ?? null ) ? $fields['areas'] : array() );
	$connection           = mankai_api_apps_posted_rules( $connection, $fields );
	if ( $connection !== $before ) {
		$connection = mankai_api_connection_save( $connection );
	}
	mankai_api_apps_save_webhook( $connection, $fields );
}

/**
 * The scopes a page's area fields grant: `read` gives the area's read scope, `write` its write scope.
 *
 * @param array<string,mixed> $areas Area => '', `read` or `write`.
 * @return string[]
 */
function mankai_api_apps_posted_scopes( array $areas ) {
	$scopes = array();
	foreach ( $areas as $area => $level ) {
		if ( in_array( $level, array( 'read', 'write' ), true ) ) {
			$scopes[] = sanitize_key( (string) $area ) . '.' . $level;
		}
	}
	return mankai_api_clean_scopes( $scopes );
}

/**
 * Add an outside service or AI assistant: a new key for the person saving, shown once.
 *
 * @param array<string,mixed> $posted The posted `mankai_api_new` fields.
 * @return void
 */
function mankai_api_apps_add( array $posted ) {
	$user = wp_get_current_user();
	$made = mankai_api_connection_create(
		sanitize_text_field( (string) $posted['name'] ),
		'service' === ( $posted['kind'] ?? '' ) ? 'service' : 'assistant',
		mankai_api_apps_posted_scopes( is_array( $posted['areas'] ?? null ) ? $posted['areas'] : array() ),
		(int) $user->ID
	);
	if ( is_wp_error( $made ) ) {
		return;
	}
	mankai_api_apps_keep_new_key(
		array(
			'password' => $made['password'],
			'login'    => (string) $user->user_login,
		)
	);
}

/**
 * The transient a new key waits in, for the person who made it, until their next look at the page (five minutes at
 * most). WordPress keeps only a hash of the key itself; this copy is there only to be shown once.
 *
 * @return string
 */
function mankai_api_apps_new_key_name() {
	return 'mankai_api_new_key_' . get_current_user_id();
}

/**
 * Keep a new key to show once.
 *
 * @param array{password:string,login:string} $made The key and the user name it goes with.
 * @return void
 */
function mankai_api_apps_keep_new_key( array $made ) {
	set_transient( mankai_api_apps_new_key_name(), $made, 5 * MINUTE_IN_SECONDS );
	mankai_api_apps_new_key( $made );
}

/**
 * The key just made, shown on this request and then gone: read once from where it waits, and kept for this request
 * only (the browser-drawn page builds its nodes more than once while saving).
 *
 * @param array{password:string,login:string}|null $set A key just made, to keep for this request.
 * @return array{password:string,login:string}|null
 */
function mankai_api_apps_new_key( $set = null ) {
	static $made = null;
	if ( is_array( $set ) ) {
		$made = $set;
		return $made;
	}
	if ( is_array( $made ) ) {
		// Shown on the request that made it (the browser-drawn page): it need not wait for the next look.
		delete_transient( mankai_api_apps_new_key_name() );
	} elseif ( null === $made ) {
		$stored = get_transient( mankai_api_apps_new_key_name() );
		if ( is_array( $stored ) && isset( $stored['password'], $stored['login'] ) ) {
			delete_transient( mankai_api_apps_new_key_name() );
			$made = array(
				'password' => (string) $stored['password'],
				'login'    => (string) $stored['login'],
			);
		} else {
			$made = false;
		}
	}
	return is_array( $made ) ? $made : null;
}
