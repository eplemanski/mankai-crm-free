<?php
/**
 * Every name the plugin stores or registers in WordPress carries its own prefix (November 2026): options, transients,
 * post, user and term meta, custom tables, cron hooks and schedules, cookies, shortcodes, query variables, post types,
 * the folder taxonomy, the REST namespace and script and style handles. Before, many began with cp_, _cp_, mk_ or _mk_,
 * which other plugins use too.
 *
 * This file maps the old names to the new ones (the old ones are listed in prefixed-names-list.php). It only defines
 * functions, so the uninstall registry and the tests can load it on its own. What keeps an older site's outside
 * contracts working (shortcodes in its pages, cookies in its visitors' browsers, REST addresses in emails) is in
 * prefixed-names-legacy.php; the move of its data is in prefixed-names-migration.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the move's state and what it did (src/core/prefixed-names-migration.php). */
if ( ! defined( 'MANKAI_PORTAL_PREFIXED_NAMES_OPTION' ) ) {
	define( 'MANKAI_PORTAL_PREFIXED_NAMES_OPTION', 'mankai_prefixed_names' );
}

/** The REST namespace, and the one an older site's links and webhooks still use. */
if ( ! defined( 'MANKAI_PORTAL_REST_NAMESPACE' ) ) {
	define( 'MANKAI_PORTAL_REST_NAMESPACE', 'mankai-crm/v1' );
}
if ( ! defined( 'MANKAI_PORTAL_LEGACY_REST_NAMESPACE' ) ) {
	define( 'MANKAI_PORTAL_LEGACY_REST_NAMESPACE', 'cp-portal/v1' );
}

/**
 * The post types under their old names => new names.
 *
 * @return array<string,string>
 */
function mankai_portal_prefixed_post_types() {
	return array(
		'cp-invoices'       => 'mankai_crm_invoice',
		'cp-quotes'         => 'mankai_crm_quote',
		'cp-leads'          => 'mankai_crm_lead',
		'cp-intake-forms'   => 'mankai_crm_form',
		'cp-portal-expense' => 'mankai_crm_expense',
		'cp-portal-trip'    => 'mankai_crm_trip',
		'cp_workflow'       => 'mankai_crm_workflow',
	);
}

/**
 * The folder taxonomy under its old name => new name.
 *
 * @return array<string,string>
 */
function mankai_portal_prefixed_taxonomies() {
	return array( 'cp_file_folder' => 'mankai_file_folder' );
}

/**
 * The prefixed name of an old one: cp_x is mankai_x, _cp_x and _mk_x are _mankai_x (cp_mankai_x is mankai_x). Any
 * other name is returned as it is.
 *
 * @param string $old Old name.
 * @return string
 */
function mankai_portal_prefixed_name( $old ) {
	$old   = (string) $old;
	$rules = array(
		'_cp_mankai_' => '_mankai_',
		'cp_mankai_'  => 'mankai_',
		'_cp_'        => '_mankai_',
		'_mk_'        => '_mankai_',
		'cp_'         => 'mankai_',
		'mk_'         => 'mankai_',
	);
	foreach ( $rules as $from => $to ) {
		if ( 0 === strpos( $old, $from ) ) {
			return $to . substr( $old, strlen( $from ) );
		}
	}
	return $old;
}

/**
 * Old => new for every whole name (options, transients, meta, cron hooks, cookies, shortcodes, query variables).
 *
 * @return array<string,string>
 */
function mankai_portal_prefixed_names() {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( MANKAI_PORTAL_PREFIXED_OLD_NAMES as $old ) {
			$map[ $old ] = mankai_portal_prefixed_name( $old );
		}
	}
	return $map;
}

/**
 * Old => new for the prefixes of names built with an ID, a date or a hash, longest first.
 *
 * @return array<string,string>
 */
function mankai_portal_prefixed_families() {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( MANKAI_PORTAL_PREFIXED_OLD_FAMILIES as $old ) {
			$map[ $old ] = mankai_portal_prefixed_name( $old );
		}
		uksort(
			$map,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
	}
	return $map;
}

/**
 * Old => new for the custom tables, without the WordPress table prefix.
 *
 * @return array<string,string>
 */
function mankai_portal_prefixed_tables() {
	$map = array();
	foreach ( MANKAI_PORTAL_PREFIXED_OLD_TABLES as $old ) {
		$map[ $old ] = mankai_portal_prefixed_name( $old );
	}
	return $map;
}

/**
 * The new name of a stored name, whole or built from an old prefix; '' when it is not one of the old names.
 *
 * @param string $old Old name.
 * @return string
 */
function mankai_portal_prefixed_new_name( $old ) {
	$old   = (string) $old;
	$names = mankai_portal_prefixed_names();
	if ( isset( $names[ $old ] ) ) {
		return $names[ $old ];
	}
	foreach ( mankai_portal_prefixed_families() as $from => $to ) {
		if ( 0 === strpos( $old, $from ) && strlen( $old ) > strlen( $from ) ) {
			return $to . substr( $old, strlen( $from ) );
		}
	}
	return '';
}

/**
 * The old name of a renamed option or meta key, whole or built from a prefix; '' when the name was never renamed.
 *
 * @param string $name New name.
 * @return string
 */
function mankai_portal_prefixed_legacy_name( $name ) {
	static $reverse = null;
	if ( null === $reverse ) {
		$reverse = array_flip( mankai_portal_prefixed_names() );
	}
	$name = (string) $name;
	if ( isset( $reverse[ $name ] ) ) {
		return $reverse[ $name ];
	}
	foreach ( mankai_portal_prefixed_families() as $from => $to ) {
		if ( 0 === strpos( $name, $to ) && strlen( $name ) > strlen( $to ) ) {
			return $from . substr( $name, strlen( $to ) );
		}
	}
	return '';
}

/**
 * A list of old names (or LIKE prefixes) with each one's prefixed name added: what uninstall clears.
 *
 * @param array<int,string> $names Names.
 * @return array<int,string>
 */
function mankai_portal_prefixed_names_both( array $names ) {
	$out = array();
	foreach ( $names as $name ) {
		$out[] = (string) $name;
		$new   = mankai_portal_prefixed_name( (string) $name );
		if ( 'mankai' !== trim( $new, '_' ) ) { // cp_mankai_ is not the whole mankai_ namespace.
			$out[] = $new;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Whether this site had the plugin before its names were prefixed, so the old cookies, REST routes, links and webhook
 * addresses its emails and phones already hold keep working. Only stored evidence says yes: the move found this site
 * older and renamed rows the earlier version wrote under the old names (its counts are in its stored state). A new
 * install says no, and so does a site the move has not decided yet or that held no row under an old name.
 *
 * @return bool
 */
function mankai_portal_prefixed_names_legacy_site() {
	$state = get_option( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, array() );
	if ( ! is_array( $state ) || 'existing' !== (string) ( $state['site'] ?? '' ) ) {
		return false;
	}
	return mankai_portal_prefixed_names_moved_rows( $state ) > 0;
}

/**
 * How many rows the move renamed from an old name, as its stored state counts them.
 *
 * @param array<string,mixed> $state The move's state.
 * @return int
 */
function mankai_portal_prefixed_names_moved_rows( array $state ) {
	$rows = 0;
	foreach ( array( 'tables', 'options', 'user_meta', 'term_meta', 'cron', 'terms', 'posts', 'post_meta', 'dropped' ) as $key ) {
		$rows += max( 0, (int) ( $state[ $key ] ?? 0 ) );
	}
	return $rows;
}

/**
 * The shortcode tags that mean $tag: the tag, and on an older site its old name too. For code that looks for the
 * plugin's shortcodes in page content.
 *
 * @param string $tag Prefixed tag.
 * @return string[]
 */
function mankai_portal_shortcode_tags( $tag ) {
	$tag  = (string) $tag;
	$tags = array( $tag );
	$old  = mankai_portal_prefixed_names_legacy_site() ? mankai_portal_prefixed_legacy_name( $tag ) : '';
	if ( '' !== $old ) {
		$tags[] = $old;
	}
	return $tags;
}

/**
 * The address PayPal sends this site's webhooks to, under the REST namespace an older site already gave PayPal.
 *
 * @return string
 */
function mankai_portal_paypal_webhook_url() {
	$namespace = mankai_portal_prefixed_names_legacy_site() ? MANKAI_PORTAL_LEGACY_REST_NAMESPACE : MANKAI_PORTAL_REST_NAMESPACE;
	return rest_url( $namespace . '/paypal-webhook' ); // Right with Plain permalinks too (?rest_route=).
}

/**
 * The tags that mean each of these (mankai_portal_shortcode_tags() for a list).
 *
 * @param string[] $tags Prefixed tags.
 * @return string[]
 */
function mankai_portal_shortcode_tag_list( array $tags ) {
	$out = array();
	foreach ( $tags as $tag ) {
		foreach ( mankai_portal_shortcode_tags( $tag ) as $one ) {
			$out[] = $one;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Whether text holds one of the plugin's shortcodes under its prefixed tag or, on an older site, its old one: as a
 * shortcode WordPress would run, or as "[tag" in text it does not parse (a page builder's data).
 *
 * @param string $text Text.
 * @param string $tag  Prefixed tag.
 * @return bool
 */
function mankai_portal_text_has_shortcode( $text, $tag ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return false;
	}
	foreach ( mankai_portal_shortcode_tags( $tag ) as $one ) {
		if ( ( function_exists( 'has_shortcode' ) && has_shortcode( $text, $one ) ) || false !== stripos( $text, '[' . $one ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether text holds a shortcode's markup ("[mankai_dashboard]"), or on an older site the same markup under the old
 * tag ("[cp_dashboard]").
 *
 * @param string $text   Text.
 * @param string $markup Shortcode markup with the prefixed tag.
 * @return bool
 */
function mankai_portal_text_has_shortcode_markup( $text, $markup ) {
	$text   = (string) $text;
	$markup = trim( (string) $markup );
	if ( '' === $markup || '' === $text ) {
		return false;
	}
	if ( false !== strpos( $text, $markup ) ) {
		return true;
	}
	if ( ! preg_match( '/^\[([a-z0-9_\-]+)/i', $markup, $m ) ) {
		return false;
	}
	foreach ( mankai_portal_shortcode_tags( $m[1] ) as $one ) {
		if ( $one !== $m[1] && false !== strpos( $text, '[' . $one . substr( $markup, strlen( $m[1] ) + 1 ) ) ) {
			return true;
		}
	}
	return false;
}
