<?php
/**
 * The unsaved-changes guard's words, and the attributes an editor puts on its root.
 *
 * The script assets/js/cp-portal-unsaved-guard.js asks "Leave without saving?" whenever someone leaves an editor,
 * panel or modal that has edits. It reads the words from window.mankaiPortalUnsavedGuardLabels, printed just before
 * it on every page that enqueues it, so every screen asks in the same words.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The guard's dialog words, by the key the script asks for.
 *
 * @return array<string, string>
 */
function mankai_portal_unsaved_guard_labels() {
	return array(
		'title'   => __( 'Leave without saving?', 'mankai-crm' ),
		'message' => __( 'You have unsaved changes. If you leave now, they will be lost.', 'mankai-crm' ),
		'confirm' => __( 'Leave', 'mankai-crm' ),
		'cancel'  => __( 'Keep editing', 'mankai-crm' ),
	);
}

/**
 * Hand the words to the script just before the page prints it.
 *
 * @return void
 */
function mankai_portal_unsaved_guard_print_labels() {
	if ( ! wp_script_is( 'mankai-portal-unsaved-guard', 'enqueued' ) ) {
		return;
	}
	wp_localize_script( 'mankai-portal-unsaved-guard', 'mankaiPortalUnsavedGuardLabels', mankai_portal_unsaved_guard_labels() );
}

add_action( 'wp_print_scripts', 'mankai_portal_unsaved_guard_print_labels', 1 );
add_action( 'admin_print_scripts', 'mankai_portal_unsaved_guard_print_labels', 1 );

/**
 * The attributes that turn an element into a guarded root (escaped, ready to echo inside a tag).
 *
 * @param array<string, mixed> $args Optional: 'exit' and 'save' and 'ignore' (extra selectors), 'backdrop'
 *                                   (a modal backdrop selector), 'links' (false: do not guard nav links),
 *                                   'esc' (Esc closes this root), 'save_event' (an AJAX save: clean only
 *                                   when the script reports a successful save), 'compare' (dirty only while a
 *                                   field differs from where it started), 'restore' (Leave also puts the fields
 *                                   back as they were).
 * @return string Attributes with a leading space.
 */
function mankai_portal_unsaved_guard_attrs( $args = array() ) {
	$out = '';
	foreach ( mankai_portal_unsaved_guard_attr_map( $args ) as $name => $value ) {
		$out .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}
	return $out;
}

/**
 * The same attributes as name => value (not escaped), for markup the browser draws.
 *
 * @param array<string, mixed> $args As for mankai_portal_unsaved_guard_attrs().
 * @return array<string,string>
 */
function mankai_portal_unsaved_guard_attr_map( $args = array() ) {
	$out = array( 'data-cp-unsaved-guard' => '1' );
	foreach ( array( 'exit', 'backdrop', 'save', 'ignore' ) as $key ) {
		if ( ! empty( $args[ $key ] ) ) {
			$out[ 'data-cp-guard-' . $key ] = (string) $args[ $key ];
		}
	}
	if ( isset( $args['links'] ) && ! $args['links'] ) {
		$out['data-cp-guard-links'] = '0';
	}
	foreach ( array(
		'esc'        => 'esc',
		'save_event' => 'save-event',
		'compare'    => 'compare',
		'restore'    => 'restore',
	) as $key => $attr ) {
		if ( ! empty( $args[ $key ] ) ) {
			$out[ 'data-cp-guard-' . $attr ] = '1';
		}
	}
	return $out;
}

/**
 * Print an attribute string such as the ones above (` name="value"` pairs, leading space), escaping each value as
 * it is printed. A name is cut down to letters, digits, colon, dot, dash and underscore.
 *
 * @param string $attrs Attributes with a leading space, values already escaped (escaping again changes nothing).
 * @return void
 */
function mankai_portal_print_attrs( $attrs ) {
	if ( ! preg_match_all( '/\s+([A-Za-z_:][A-Za-z0-9_:.\-]*)(?:="([^"]*)")?/', (string) $attrs, $found, PREG_SET_ORDER ) ) {
		return;
	}
	foreach ( $found as $pair ) {
		echo ' ' . esc_attr( $pair[1] );
		if ( isset( $pair[2] ) ) {
			echo '="' . esc_attr( $pair[2] ) . '"';
		}
	}
}

/**
 * The attributes for a panel or modal that its close control, its backdrop and Esc all close: it asks before
 * any of them throw away edits, and before the page is left.
 *
 * @param string               $close    Selector of the close / cancel control(s).
 * @param string               $backdrop Selector of the backdrop (a click on it closes the panel).
 * @param array<string, mixed> $more     More options for mankai_portal_unsaved_guard_attrs().
 * @return string Attributes with a leading space.
 */
function mankai_portal_unsaved_guard_panel_attrs( $close, $backdrop, array $more = array() ) {
	return mankai_portal_unsaved_guard_attrs(
		array_merge(
			array(
				'exit'     => $close,
				'backdrop' => $backdrop,
				'esc'      => true,
				'compare'  => true,
			),
			$more
		)
	);
}

/**
 * The attributes for a plain form that saves with AJAX: dirty while a field differs from where it was when
 * the user first touched it, clean only when the script reports a successful save.
 *
 * @return string Attributes with a leading space.
 */
function mankai_portal_unsaved_guard_ajax_form_attrs() {
	return mankai_portal_unsaved_guard_attrs(
		array(
			'save_event' => true,
			'compare'    => true,
		)
	);
}
