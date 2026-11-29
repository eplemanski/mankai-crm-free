<?php
/**
 * Add-ons that use the API: a plugin on the same site (Mankai Marketing first) declares itself once, says which
 * version of the API it needs and what it wants to touch, and then calls the API as its own connection.
 *
 * For example:
 *
 *     add_action( 'mankai_api_ready', function () {
 *         if ( ! mankai_api_register_addon( 'mankai-marketing', array(
 *             'name'         => 'Mankai Marketing',
 *             'file'         => __FILE__,
 *             'requires_api' => '1.0',
 *             'scopes'       => array( 'galleries.read', 'marketing.write' ),
 *         ) ) ) {
 *             return; // Mankai said why, to the studio.
 *         }
 *         // ... start; call mankai_api( 'galleries.list', $input, array( 'connection' => 'mankai-marketing' ) ).
 *     } );
 *
 * The add-on's connection, `addon-<slug>` (connections.php), starts as asking to connect: the studio approves it on
 * Connected apps and chooses what it may touch (decision 3: any add-on the studio approves can connect). An add-on
 * Mankai's makers verified (mankai_api_verified_addons()) is approved for what it asks, and the studio can still pause
 * it or take a scope away. Its sends to clients are not held in Approvals either (`send_without_asking`), because a
 * verified add-on has its own review step; the studio can still set an area to Ask first or Off on its card.
 *
 * Once it declared itself on the request (mankai_api_register_addon()), an add-on calling mankai_api() with its
 * connection acts as itself (connections.php): its scopes decide, not the person signed in, so it works on a visitor's
 * inquiry and on the hourly tick.
 *
 * Mankai refuses an add-on that needs a newer API, or another major version, and says why on the Plugins screen.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The add-ons that declared themselves on this request, and those refused.
 *
 * @return array{addons:array<string,array<string,mixed>>,refused:array<string,string>}
 */
function &mankai_api_addon_store() {
	static $store = array(
		'addons'  => array(),
		'refused' => array(),
	);
	return $store;
}

/**
 * The add-ons verified by Mankai's makers: slug => the plugin file they ship as (folder/file.php).
 *
 * @return array<string,string>
 */
function mankai_api_verified_addons() {
	return array(
		'mankai-marketing' => 'mankai-marketing/mankai-marketing.php',
		'mankai-reach'     => 'mankai-reach/mankai-reach.php',
	);
}

/**
 * Declare an add-on (see the head of this file).
 *
 * @param string              $slug The add-on's slug, its plugin folder's name.
 * @param array<string,mixed> $args `name`, `file` (its main plugin file), `requires_api`, `scopes` (what it asks for).
 * @return bool Whether it may start.
 */
function mankai_api_register_addon_now( $slug, array $args ) {
	$store = &mankai_api_addon_store();
	$slug  = sanitize_key( (string) $slug );
	$name  = sanitize_text_field( (string) ( $args['name'] ?? $slug ) );
	$why   = mankai_api_addon_version_problem( (string) ( $args['requires_api'] ?? '' ) );
	if ( '' === $slug || '' !== $why ) {
		$store['refused'][ '' !== $slug ? $slug : 'unnamed' ] = sprintf(
			/* translators: 1: the add-on's name, 2: why it cannot start. */
			__( '%1$s did not start: %2$s', 'mankai-crm' ),
			'' !== $name ? $name : __( 'An add-on', 'mankai-crm' ),
			'' !== $why ? $why : __( 'it gave no name.', 'mankai-crm' )
		);
		return false;
	}
	$verified                 = mankai_api_addon_is_verified( $slug, (string) ( $args['file'] ?? '' ) );
	$store['addons'][ $slug ] = array(
		'slug'         => $slug,
		'name'         => $name,
		'requires_api' => (string) $args['requires_api'],
		'verified'     => $verified,
	);
	mankai_api_addon_sync_connection( $slug, $name, mankai_api_clean_scopes( $args['scopes'] ?? array() ), $verified );
	return true;
}

/**
 * Why an add-on that needs this API version cannot start, or ''.
 *
 * @param string $requires The version it needs, `1.0`.
 * @return string
 */
function mankai_api_addon_version_problem( $requires ) {
	if ( 1 !== preg_match( '/^\d+\.\d+$/', $requires ) ) {
		return __( 'it did not say which version of the Mankai API it needs.', 'mankai-crm' );
	}
	$have = mankai_api_version();
	if ( strtok( $requires, '.' ) !== strtok( $have, '.' ) || version_compare( $requires, $have, '>' ) ) {
		return sprintf(
			/* translators: 1: the API version the add-on needs, 2: the version this Mankai has. */
			__( 'it needs version %1$s of the Mankai API, and this Mankai has %2$s. Update Mankai, or the add-on.', 'mankai-crm' ),
			$requires,
			$have
		);
	}
	return '';
}

/**
 * Whether an add-on is one Mankai's makers verified, installed from its own plugin file.
 *
 * @param string $slug Its slug.
 * @param string $file Its main plugin file, as it says.
 * @return bool
 */
function mankai_api_addon_is_verified( $slug, $file ) {
	$verified = mankai_api_verified_addons();
	if ( ! isset( $verified[ $slug ] ) || '' === $file || ! function_exists( 'plugin_basename' ) ) {
		return false;
	}
	return plugin_basename( $file ) === $verified[ $slug ];
}

/**
 * Keep an add-on's connection in step with what it asks for: made when new (asking, or approved when verified), and
 * written only when something changed.
 *
 * @param string   $slug      Its slug.
 * @param string   $name      Its name.
 * @param string[] $requested What it asks for.
 * @param bool     $verified  Whether it is verified.
 * @return void
 */
function mankai_api_addon_sync_connection( $slug, $name, array $requested, $verified ) {
	$id  = 'addon-' . $slug;
	$row = mankai_api_connection( $id );
	if ( null === $row ) {
		$now = time();
		mankai_api_connection_save(
			array(
				'id'                  => $id,
				'kind'                => 'addon',
				'name'                => $name,
				'status'              => $verified ? 'active' : 'pending',
				'scopes'              => $verified ? $requested : array(),
				'requested'           => $requested,
				// A verified add-on reviews its own sends to clients (Reach's "ask me before sending").
				'send_without_asking' => $verified,
				'created'             => $now,
				'approved'            => $verified ? $now : 0,
			)
		);
		return;
	}
	if ( $row['requested'] === $requested && $row['name'] === $name ) {
		return;
	}
	$row['name']      = $name;
	$row['requested'] = $requested;
	// A verified add-on that now asks for more gets it (an update of Mankai's own add-on); anyone else's waits.
	if ( $verified && 'pending' !== $row['status'] ) {
		$row['scopes'] = mankai_api_clean_scopes( array_merge( $row['scopes'], $requested ) );
	}
	mankai_api_connection_save( $row );
}

/**
 * The add-ons that declared themselves on this request.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_addons() {
	return mankai_api_addon_store()['addons'];
}

/**
 * Whether an add-on declared itself on this request (mankai_api_register_addon()) and may start.
 *
 * @param string $slug Its slug.
 * @return bool
 */
function mankai_api_addon_declared( $slug ) {
	return isset( mankai_api_addon_store()['addons'][ sanitize_key( (string) $slug ) ] );
}

/**
 * Tell the studio which add-ons did not start, and why (Plugins screen and Mankai's own screens).
 *
 * @return void
 */
function mankai_api_addon_notices() {
	$refused = mankai_api_addon_store()['refused'];
	if ( ! $refused || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	foreach ( $refused as $message ) {
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
	}
}
add_action( 'admin_notices', 'mankai_api_addon_notices' );
