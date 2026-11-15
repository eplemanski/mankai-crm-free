<?php
/**
 * GET forms on staff pages keep the page they belong to.
 *
 * A GET form replaces its action's query string with its own fields. Every CRM page lives at
 * admin.php?page=mankai&route=…, so a search or filter form whose action is the page URL landed on
 * admin.php?cp_…_search=… (a blank page) unless it carried page and route as fields of its own.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo a GET form's opening tag followed by hidden inputs for its action's query args.
 *
 * @param string   $action The form's action URL (not HTML-escaped).
 * @param string   $class  The form's class attribute.
 * @param string[] $own    Args the form sets with its own fields (its search box, its filter).
 * @param string   $role   Optional role attribute ('search').
 * @param string   $id     Optional id attribute.
 * @param string   $attrs  Optional attributes, escaped, with a leading space (e.g. a form that
 *                         submits in place: mankai_admin_portal_live_form_attrs(), src/shell/live-list.php).
 * @return void
 */
function mankai_portal_echo_get_form_open( $action, $class, array $own = array(), $role = '', $id = '', $attrs = '' ) {
	echo '<form method="get" action="' . esc_url( (string) $action ) . '" class="' . esc_attr( (string) $class ) . '"';
	if ( '' !== (string) $role ) {
		echo ' role="' . esc_attr( (string) $role ) . '"';
	}
	if ( '' !== (string) $id ) {
		echo ' id="' . esc_attr( (string) $id ) . '"';
	}
	mankai_portal_print_attrs( $attrs );
	echo '>';
	mankai_portal_echo_action_query_fields( $action, $own );
}

/**
 * Echo hidden inputs for the query args of a GET form's action URL, so submitting keeps them.
 *
 * @param string   $action The form's action URL (not HTML-escaped).
 * @param string[] $own    Args the form sets with its own fields.
 * @return void
 */
function mankai_portal_echo_action_query_fields( $action, array $own = array() ) {
	$query = wp_parse_url( (string) $action, PHP_URL_QUERY );
	if ( ! is_string( $query ) || '' === $query ) {
		return;
	}
	$args = array();
	wp_parse_str( $query, $args );
	foreach ( $args as $name => $value ) {
		if ( in_array( (string) $name, $own, true ) || ! is_scalar( $value ) ) {
			continue;
		}
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
	}
}
