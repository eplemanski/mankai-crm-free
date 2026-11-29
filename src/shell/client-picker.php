<?php
/**
 * Client picker: the way every dialog asks "who is this for?". A search box over a list of people in
 * the dialog's own flow, each row an avatar, name, status pill and email, in the look of the New
 * session wizard's client step. Typing narrows the list, the arrow keys and Enter pick, and a chosen
 * person shows in a box with Change beside it.
 *
 * How a dialog uses it:
 *   1. Print mankai_admin_portal_client_picker_html() where the people go. Its root is a flex column, so
 *      put it in a flex column body and the list takes the room that is left and scrolls alone.
 *   2. For the people, pass rows (id, name, email, kind, type_label, and anything else the dialog wants
 *      back when one is picked) or load them later: window.MankaiClientPicker.setPeople( root, rows ).
 *      A list that is asked of the server as the person types (remote) calls setRows() with each answer.
 *   3. Listen for cp-client-picker:pick on the root (detail.row is the person, null when cleared).
 *      With mode "choose" the picked person stays in the box and the hidden input holds their id;
 *      with mode "go" the dialog moves on at once and there is no box.
 * Behaviour: assets/js/client-picker.js (listeners on the document, so a picker in a dialog loaded
 * later works). Styles: components/client-picker.css. Variants: the default boxed list (the wizard)
 * and "flat", a list that runs the full width of its pane with a chevron on each row (the choosers), and
 * "compact", the few rows of a column filter's pop-up (a table's column asks for one person).
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words the picker's script shows. A %d is replaced by a count.
 *
 * @return array<string,string>
 */
function mankai_admin_portal_client_picker_strings() {
	return array(
		'empty'   => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
		'noMatch' => __( 'No matches. Try a different spelling.', 'mankai-crm' ),
		/* translators: %d: how many more people match than the list shows */
		'more'    => __( '%d more. Keep typing to narrow.', 'mankai-crm' ),
		'change'  => __( 'Change', 'mankai-crm' ),
		'clear'   => __( 'Choose someone else', 'mankai-crm' ),
	);
}

/**
 * Print-ready markup of a client picker.
 *
 * @param array<string,mixed> $args {
 *     The picker.
 *
 *     @type string                          $id          Id of the search field; the list is "<id>-list". Required.
 *     @type string                          $name        Name of the hidden input a form posts the chosen id with.
 *     @type string                          $value       The person chosen when it first shows (an id from $people).
 *     @type array<int,array<string,mixed>>  $people      Rows: id, name, email, kind (client or lead), type_label,
 *                                                        trailing (a word on the row's right), avatar_url, palette.
 *     @type string                          $mode        "choose" (a box shows who was picked) or "go" (default: choose).
 *     @type string                          $variant     "" (boxed list), "flat", or "compact" (the list of a column filter's panel).
 *     @type bool                            $remote      The list comes from the server, not from $people.
 *     @type bool                            $first_active Highlight the first row as soon as a list shows.
 *     @type bool                            $icon        Magnifier in the search field (default true).
 *     @type bool                            $autofocus   Mark the search field for the dialog to focus first.
 *     @type string                          $placeholder Search field placeholder.
 *     @type string                          $label       Accessible name of the search field.
 *     @type string                          $list_label  Accessible name of the list.
 *     @type array<string,string>            $strings     Words that replace the defaults (see ..._strings()).
 *     @type string                          $class       Extra classes on the root.
 * }
 * @return string Escaped markup.
 */
function mankai_admin_portal_client_picker_html( array $args ) {
	$id      = sanitize_html_class( (string) ( $args['id'] ?? '' ), 'cp-client-picker-field' );
	$people  = isset( $args['people'] ) && is_array( $args['people'] ) ? array_values( $args['people'] ) : array();
	$mode    = 'go' === ( $args['mode'] ?? '' ) ? 'go' : 'choose';
	$variant = in_array( $args['variant'] ?? '', array( 'flat', 'compact' ), true ) ? (string) $args['variant'] : '';
	$strings = array_merge( mankai_admin_portal_client_picker_strings(), isset( $args['strings'] ) && is_array( $args['strings'] ) ? $args['strings'] : array() );
	$value   = (string) ( $args['value'] ?? '' );
	$class   = trim( 'cp-client-picker' . ( '' !== $variant ? ' cp-client-picker--' . $variant : '' ) . ' ' . (string) ( $args['class'] ?? '' ) );

	mankai_admin_portal_client_picker_enqueue();

	$attrs  = ' data-cp-client-picker data-cp-client-picker-mode="' . esc_attr( $mode ) . '"';
	$attrs .= ! empty( $args['remote'] ) ? ' data-cp-client-picker-remote' : '';
	$attrs .= ! empty( $args['first_active'] ) ? ' data-cp-client-picker-first-active' : '';
	$attrs .= ' data-cp-client-picker-strings="' . esc_attr( (string) wp_json_encode( $strings ) ) . '"';
	$attrs .= $people ? ' data-cp-client-picker-people="' . esc_attr( (string) wp_json_encode( $people ) ) . '"' : '';
	$attrs .= '' !== $value ? ' data-cp-client-picker-value="' . esc_attr( $value ) . '"' : '';

	$html = '<div class="' . esc_attr( $class ) . '"' . $attrs . '>';
	if ( '' !== (string) ( $args['name'] ?? '' ) ) {
		$html .= '<input type="hidden" class="cp-client-picker__value" name="' . esc_attr( (string) $args['name'] ) . '" value="" />';
	}
	$html .= '<div class="cp-client-picker__search">';
	$html .= ( $args['icon'] ?? true ) ? mankai_admin_portal_client_picker_icon() : '';
	$html .= '<input type="search" id="' . esc_attr( $id ) . '" class="crm-field__input cp-client-picker__input" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="' . esc_attr( $id . '-list' ) . '" autocomplete="off" spellcheck="false"';
	$html .= ! empty( $args['autofocus'] ) ? ' data-a11y-autofocus' : '';
	$html .= ' placeholder="' . esc_attr( (string) ( $args['placeholder'] ?? __( 'Search by name or email…', 'mankai-crm' ) ) ) . '" aria-label="' . esc_attr( (string) ( $args['label'] ?? __( 'Search clients by name or email', 'mankai-crm' ) ) ) . '" />';
	$html .= '</div>';
	$html .= 'choose' === $mode ? '<div class="cp-client-picker__picked" hidden></div>' : '';
	$html .= '<div class="cp-client-picker__results">';
	$html .= '<p class="cp-client-picker__label" hidden></p>';
	$html .= '<ul class="cp-client-picker__list" id="' . esc_attr( $id . '-list' ) . '" role="listbox" aria-label="' . esc_attr( (string) ( $args['list_label'] ?? __( 'Clients', 'mankai-crm' ) ) ) . '"></ul>';
	$html .= '<p class="cp-client-picker__note" role="status" hidden></p>';
	$html .= '</div>';
	return $html . '</div>';
}

/**
 * The magnifier at the left of the search field (a fixed drawing, nothing from the request).
 *
 * @return string SVG markup.
 */
function mankai_admin_portal_client_picker_icon() {
	return '<svg class="cp-client-picker__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>';
}

/**
 * Everyone on the Clients list who has an account, as picker rows: the people the Clients list's own
 * rule lets through (mankai_admin_portal_person_picker_clients()), each marked "Client".
 *
 * @param int $include_id A user kept on the list even when the Clients list leaves them out.
 * @return array<int,array<string,mixed>> Rows: id, name, email, kind, type_label.
 */
function mankai_admin_portal_client_picker_clients( $include_id = 0 ) {
	if ( ! function_exists( 'mankai_admin_portal_person_picker_clients' ) ) {
		return array();
	}
	$rows = array();
	foreach ( mankai_admin_portal_person_picker_clients( $include_id ) as $user_id => $person ) {
		$rows[] = array(
			'id'         => (string) $user_id,
			'user_id'    => (int) $user_id,
			'name'       => '' !== (string) $person['name'] ? (string) $person['name'] : (string) $person['email'],
			'email'      => (string) $person['email'],
			'kind'       => 'client',
			'type_label' => __( 'Client', 'mankai-crm' ),
		);
	}
	return $rows;
}

/**
 * Register the picker's script (a script that needs it names the handle "cp-client-picker" as a dependency).
 *
 * @return void
 */
function mankai_admin_portal_client_picker_register() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_register_script' ) || wp_script_is( 'mankai-client-picker', 'registered' ) ) {
		return;
	}
	$js = 'assets/js/client-picker.js';
	wp_register_script( 'mankai-client-picker', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}

/**
 * Load the picker's script (once per page; the markup helper calls this).
 *
 * @return void
 */
function mankai_admin_portal_client_picker_enqueue() {
	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	mankai_admin_portal_client_picker_register();
	wp_enqueue_script( 'mankai-client-picker' );
}
