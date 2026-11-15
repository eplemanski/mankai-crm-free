<?php
/**
 * A record pane's parts the browser draws from data (CONTRACT.md 5e): the one capture, the one attribute filter and the
 * shapers of the pieces every record pane shares (the bar's Download link and Actions menu, its Edit and next-step
 * buttons, the quote's banner and the "no longer available" notice; docs/implementation/browser-app/screens/
 * invoice-quote-panes.md).
 *
 * A provider names its shapers (`part_shapers`: a function answering view => kind => shaper). While its pane renders,
 * mankai_app_ws_pane() turns those kinds on for their views (the filters of mankai_workspace_view_part(),
 * src/features/workspace/view-parts.php): the view hands each one's data over instead of printing its markup and prints
 * a placeholder in its place; the answer's `parts` holds the shaped data, in the pane's order, and the browser fills the
 * placeholders (kit/pane-host.js). A provider's list may merge in this file's `record` shapers, so a pane can carry the
 * record bar's parts and its own.
 *
 * Read with ./workspace.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/shared/part-names.php'; // The tags and attribute names a part may carry.

/**
 * The record pieces drawn from data, and the function that shapes each one's data for the browser.
 *
 * @return array<string,array<string,callable>> View => kind => shaper.
 */
function mankai_app_ws_part_shapers() {
	return array(
		'record' => array(
			'record-menu'    => 'mankai_app_shape_ws_part_menu',
			'record-buttons' => 'mankai_app_shape_ws_part_buttons',
			'record-alert'   => 'mankai_app_shape_ws_part_alert',
			'record-missing' => 'mankai_app_shape_ws_part_missing',
			'record-frame'   => 'mankai_app_shape_ws_part_frame',
		),
	);
}

/**
 * The attributes of an element a part carries, as the page prints them: only plain attribute names a page script or the
 * screen's actions read (class, id, type, role, title, an address, a link's target and rel, aria-*, data-*), each value
 * as the page holds it once parsed (an address through mankai_app_url(), a class list as class names). Anything else (an
 * event handler, a style, srcdoc, formaction) is dropped. The one attribute filter for parts, with the names the PHP
 * frame printer allows too (mankai_part_attr_name_allowed(), src/shared/part-names.php); the browser checks again
 * (kit/part-attrs.js).
 *
 * @param array<string,mixed> $attrs Attributes in print order.
 * @return array<string,string>
 */
function mankai_app_part_attrs( array $attrs ) {
	$out = array();
	foreach ( $attrs as $name => $value ) {
		$name = (string) $name;
		if ( ! mankai_part_attr_name_allowed( $name ) ) {
			continue;
		}
		if ( 'href' === $name ) {
			$out[ $name ] = mankai_app_url( (string) $value );
		} elseif ( 'class' === $name ) {
			$out[ $name ] = trim( (string) preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $value ) );
		} else {
			$out[ $name ] = html_entity_decode( esc_attr( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
	}
	return $out;
}

/**
 * One bar button (Edit, the next step) as the browser takes it.
 *
 * @param mixed $button mankai_workspace_bar_button(), or null.
 * @return array{label:string,variant:string,attrs:array<string,string>}|null
 */
function mankai_app_ws_part_button( $button ) {
	if ( ! is_array( $button ) ) {
		return null;
	}
	return array(
		'label'   => (string) $button['label'],
		'variant' => 'secondary' === $button['variant'] ? 'secondary' : 'primary',
		'attrs'   => mankai_app_part_attrs( (array) $button['attrs'] ),
	);
}

/**
 * The bar's Download link and Actions menu.
 *
 * @param array<string,mixed> $data mankai_workspace_record_menu_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_ws_part_menu( array $data ) {
	$items = array();
	foreach ( (array) $data['menu']['items'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			$items[] = array( 'kind' => 'sep' );
			continue;
		}
		$items[] = array(
			'kind'   => 'link' === $row['kind'] ? 'link' : 'button',
			'label'  => (string) $row['label'],
			'icon'   => sanitize_html_class( (string) $row['icon'] ),
			'danger' => (bool) $row['danger'],
			'attrs'  => mankai_app_part_attrs( (array) $row['attrs'] ),
		);
	}
	return array(
		'download' => is_array( $data['download'] ) ? array(
			'url'   => mankai_app_url( (string) $data['download']['url'] ),
			'label' => (string) $data['download']['label'],
		) : null,
		'menu'     => array(
			'label' => (string) $data['menu']['label'],
			'items' => $items,
		),
	);
}

/**
 * The bar's Edit and next-step buttons.
 *
 * @param array<string,mixed> $data { edit, next }.
 * @return array<string,mixed>
 */
function mankai_app_shape_ws_part_buttons( array $data ) {
	return array(
		'edit' => mankai_app_ws_part_button( $data['edit'] ?? null ),
		'next' => mankai_app_ws_part_button( $data['next'] ?? null ),
	);
}

/**
 * The quote's needs-attention banner: the words the page shows.
 *
 * @param array<string,mixed> $data mankai_quote_workspace_alert_data().
 * @return array<string,string>
 */
function mankai_app_shape_ws_part_alert( array $data ) {
	return array(
		'tone'  => 'warn' === $data['tone'] ? 'warn' : 'danger',
		'title' => (string) $data['title'],
		'quote' => (string) $data['quote'],
		'hint'  => (string) $data['hint'],
	);
}

/**
 * The "no longer available" notice.
 *
 * @param array<string,mixed> $data { entity, text }.
 * @return array<string,string>
 */
function mankai_app_shape_ws_part_missing( array $data ) {
	return array(
		'entity' => 'quote' === $data['entity'] ? 'quote' : 'invoice',
		'text'   => (string) $data['text'],
	);
}

/**
 * The tags a frame may hold: the same list the PHP frame printer allows (src/shared/part-names.php).
 *
 * @return string[]
 */
function mankai_app_frame_tags() {
	return mankai_part_frame_tags();
}

/**
 * One element of a frame as the browser takes it: a tag from the list above, its attributes through the one attribute
 * filter, and its kids (text, elements, slots); anything else is left out.
 *
 * @param array<string,mixed> $node An element of the tree (mankai_workspace_frame_el()).
 * @return array{tag:string,attrs:array<string,string>,kids:array<int,mixed>}
 */
function mankai_app_shape_frame_node( array $node ) {
	$tag  = in_array( $node['tag'] ?? '', mankai_app_frame_tags(), true ) ? (string) $node['tag'] : 'div';
	$kids = array();
	foreach ( (array) ( $node['kids'] ?? array() ) as $kid ) {
		if ( is_string( $kid ) ) {
			$kids[] = $kid;
		} elseif ( is_array( $kid ) && isset( $kid['slot'] ) ) {
			$kids[] = array( 'slot' => sanitize_key( (string) $kid['slot'] ) );
		} elseif ( is_array( $kid ) ) {
			$kids[] = mankai_app_shape_frame_node( $kid );
		}
	}
	return array(
		'tag'   => $tag,
		'attrs' => mankai_app_part_attrs( (array) ( $node['attrs'] ?? array() ) ),
		'kids'  => $kids,
	);
}

/**
 * A view's frame: the tree of its wrappers, with the slots the view's own markup goes in (src/features/workspace/
 * view-frame.php). The one shaper for every view's frame part.
 *
 * @param array<string,mixed> $data { tree }.
 * @return array{tree:array<string,mixed>}
 */
function mankai_app_shape_ws_part_frame( array $data ) {
	return array( 'tree' => mankai_app_shape_frame_node( (array) $data['tree'] ) );
}

/**
 * Runs a pane's render with the provider's parts drawn from data, and answers the parts it handed over. Each view's
 * kinds are turned on for that view only, so one view never turns another's parts on.
 *
 * @param array<string,array<string,callable>> $shapers View => kind => shaper (the provider's `part_shapers`).
 * @param callable                             $render  Draws the pane; its answer is returned.
 * @return array{0:mixed,1:array<int,array{kind:string,data:array<string,mixed>}>} The render's answer and the parts, in the pane's order.
 */
function mankai_app_capture_parts( array $shapers, $render ) {
	$parts = array();
	$kinds = static function ( $kinds, $view = '' ) use ( $shapers ) {
		return array_merge( (array) $kinds, array_keys( (array) ( $shapers[ $view ] ?? array() ) ) );
	};
	$take  = static function ( $data, $kind, $view = '' ) use ( &$parts, $shapers ) {
		if ( isset( $shapers[ $view ][ $kind ] ) ) {
			$parts[] = array(
				'kind' => (string) $kind,
				'data' => call_user_func( $shapers[ $view ][ $kind ], (array) $data ),
			);
		}
		return $data;
	};
	add_filter( 'mankai_workspace_view_data_parts', $kinds, 10, 2 );
	add_filter( 'mankai_workspace_view_part_data', $take, 10, 3 );
	try {
		$answer = call_user_func( $render );
	} finally {
		remove_filter( 'mankai_workspace_view_data_parts', $kinds, 10 );
		remove_filter( 'mankai_workspace_view_part_data', $take, 10 );
	}
	return array( $answer, $parts );
}

/**
 * The shapers a provider names (`part_shapers`), view => kind => shaper; none when it names none.
 *
 * @param array<string,mixed> $provider Provider config.
 * @return array<string,array<string,callable>>
 */
function mankai_app_provider_part_shapers( array $provider ) {
	$named = $provider['part_shapers'] ?? '';
	return ( '' !== $named && is_callable( $named ) ) ? (array) call_user_func( $named ) : array();
}
