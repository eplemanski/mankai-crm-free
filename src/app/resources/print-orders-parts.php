<?php
/**
 * Resource `print-orders`: the parts of the order's view the browser draws from data (docs/implementation/
 * browser-app/screens/print-orders-view-data.md), view `porder`. The provider names these shapers (`part_shapers`,
 * mankai_app_print_orders_provider()); mankai_app_ws_pane() captures them (mankai_app_capture_parts(),
 * src/app/workspace-parts.php): the view prints each part through mankai_workspace_porders_view_part()
 * (src/features/print-orders/view-parts.php), which hands its data over and prints a placeholder; the answer's `parts`
 * holds the shaped data, and the browser fills the placeholders (kit/pane-host.js).
 *
 * Read with ./print-orders.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts drawn from data, and the function that shapes each one's data for the browser.
 *
 * @return array<string,array<string,callable>> View => kind => shaper.
 */
function mankai_app_print_orders_part_shapers() {
	return array(
		'porder' => array(
			'porder-frame'       => 'mankai_app_shape_ws_part_frame',
			'porder-notes'       => 'mankai_app_shape_print_orders_part_notes',
			'porder-activity'    => 'mankai_app_shape_print_orders_part_activity',
			'delivery'           => 'mankai_app_shape_print_orders_part_delivery',
			'cancelled'          => 'mankai_app_shape_print_orders_part_cancelled',
			'items'              => 'mankai_app_shape_print_orders_part_items',
			'client'             => 'mankai_app_shape_print_orders_part_client',
			'stage'              => 'mankai_app_shape_print_orders_part_stage',
			'next'               => 'mankai_app_shape_print_orders_part_next',
			'problem'            => 'mankai_app_shape_print_orders_part_problem',
			'payment'            => 'mankai_app_shape_print_orders_part_payment',
			'porder-menu'        => 'mankai_app_shape_print_orders_part_menu',
			'porder-panel-form'  => 'mankai_app_shape_print_orders_part_panel_form',
			'porder-panel-notes' => 'mankai_app_shape_print_orders_part_panel_notes',
		),
	);
}

/**
 * Text as the page shows it: what esc_html() printed, with its entities read back (the browser sets text, not markup).
 *
 * @param string $text Text as the data function made it.
 * @return string
 */
function mankai_app_print_orders_part_text( $text ) {
	return html_entity_decode( esc_html( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * The Notes card: the text the page shows (the browser puts the line breaks back).
 *
 * @param array<string,mixed> $data mankai_workspace_porders_notes_card_data().
 * @return array{text:string}
 */
function mankai_app_shape_print_orders_part_notes( array $data ) {
	return array( 'text' => mankai_app_print_orders_part_text( (string) $data['text'] ) );
}

/**
 * The Activity card: the rows as text, with the icon's class and the colour family.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_activity_card_data().
 * @return array{rows:array<int,array<string,string>>}
 */
function mankai_app_shape_print_orders_part_activity( array $data ) {
	$rows = array();
	foreach ( (array) $data['rows'] as $row ) {
		$rows[] = array(
			'title'  => mankai_app_print_orders_part_text( (string) $row['title'] ),
			'meta'   => mankai_app_print_orders_part_text( (string) $row['meta'] ),
			'icon'   => sanitize_html_class( (string) $row['icon'] ),
			'family' => sanitize_key( (string) $row['family'] ),
		);
	}
	return array( 'rows' => $rows );
}

/**
 * The delivery box: the method, the address lines (joined by line breaks), and the tracking line as text, with the
 * link's address when it is one (the finished address the page prints; the browser links to it as given).
 *
 * @param array<string,mixed> $data mankai_workspace_porders_delivery_box_data().
 * @return array{method:string,address:string,track:array{kind:string,url:string,note:string}}
 */
function mankai_app_shape_print_orders_part_delivery( array $data ) {
	$track = (array) $data['track'];
	$kind  = in_array( $track['kind'], array( 'link', 'text', 'note' ), true ) ? (string) $track['kind'] : '';
	return array(
		'method'  => mankai_app_print_orders_part_text( (string) $data['method'] ),
		'address' => mankai_app_print_orders_part_text( (string) $data['address'] ),
		'track'   => array(
			'kind' => $kind,
			'url'  => 'link' === $kind ? esc_url_raw( (string) $track['url'] ) : mankai_app_print_orders_part_text( (string) $track['url'] ),
			'note' => mankai_app_print_orders_part_text( (string) $track['note'] ),
		),
	);
}

/**
 * The cancelled note: its sentence as text.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_cancelled_note_data().
 * @return array{text:string}
 */
function mankai_app_shape_print_orders_part_cancelled( array $data ) {
	return array( 'text' => mankai_app_print_orders_part_text( (string) $data['text'] ) );
}

/**
 * The Order card's items and total: each line as text, the picture's finished address as PHP made it (signed there; the
 * browser never builds or changes one), and every money figure as the text the page shows.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_items_card_data().
 * @return array{rows:array<int,array<string,string>>,total:string}
 */
function mankai_app_shape_print_orders_part_items( array $data ) {
	$rows = array();
	foreach ( (array) $data['rows'] as $row ) {
		$rows[] = array(
			'thumb' => esc_url_raw( (string) $row['thumb'] ),
			'name'  => mankai_app_print_orders_part_text( (string) $row['name'] ),
			'meta'  => mankai_app_print_orders_part_text( (string) $row['meta'] ),
			'price' => mankai_app_print_orders_part_text( (string) $row['price'] ),
		);
	}
	return array(
		'rows'  => $rows,
		'total' => mankai_app_print_orders_part_text( (string) $data['total'] ),
	);
}

/**
 * The attribute names the Rush chip may carry: the ones the PHP page prints on it. Any other name in the data is dropped.
 *
 * @return string[]
 */
function mankai_app_print_orders_chip_attribute_names() {
	return array( 'data-cp-ws-porder-flag', 'data-cp-flag-value', 'data-cp-porder', 'data-cp-nonce', 'aria-pressed' );
}

/**
 * The hero's client half: the avatar's parts, the name and the client's page address, the email line, the Rush chip
 * (whether it is on, and its attributes by the fixed list above, as the page prints them: the write's nonce is the
 * one the page prints for the same handler) and whether the Archived chip shows.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_hero_client_data().
 * @return array{avatar:array<string,string>,name:string,href:string,email:string,chip:array{on:bool,attrs:array<string,string>},archived:bool}
 */
function mankai_app_shape_print_orders_part_client( array $data ) {
	$chip  = (array) $data['chip'];
	$attrs = array();
	foreach ( mankai_app_print_orders_chip_attribute_names() as $name ) {
		if ( isset( $chip['attrs'][ $name ] ) ) {
			$attrs[ $name ] = mankai_app_print_orders_part_text( (string) $chip['attrs'][ $name ] );
		}
	}
	return array(
		'avatar'   => mankai_app_shape_person_avatar( (array) $data['avatar'] ),
		'name'     => mankai_app_print_orders_part_text( (string) $data['name'] ),
		'href'     => mankai_app_url( (string) $data['href'] ),
		'email'    => mankai_app_print_orders_part_text( (string) $data['email'] ),
		'chip'     => array(
			'on'    => (bool) $chip['on'],
			'attrs' => $attrs,
		),
		'archived' => (bool) $data['archived'],
	);
}

/**
 * The attributes of a control a part carries, by a fixed list of names: any other name in the data is dropped, and each
 * value is text.
 *
 * @param array<string,mixed> $attrs The attributes in the data.
 * @param string[]            $names The names that may be drawn.
 * @return array<string,string>
 */
function mankai_app_print_orders_fixed_attrs( array $attrs, array $names ) {
	$out = array();
	foreach ( $names as $name ) {
		if ( isset( $attrs[ $name ] ) ) {
			$out[ $name ] = mankai_app_print_orders_part_text( (string) $attrs[ $name ] );
		}
	}
	return $out;
}

/**
 * The attribute names the stage picker's buttons, the next-step button, the problem panel's buttons and Resolve may
 * carry: the ones the PHP page prints on them.
 *
 * @return array<string,string[]> Control => names.
 */
function mankai_app_print_orders_control_attribute_names() {
	return array(
		'stage'   => array( 'data-cp-ws-porder-stage', 'data-cp-porder', 'data-cp-nonce', 'data-status', 'aria-selected' ),
		'next'    => array( 'data-cp-ws-porder-stage', 'data-cp-porder', 'data-cp-nonce' ),
		'trigger' => array( 'data-cp-panel', 'data-cp-panel-title' ),
		'resolve' => array( 'data-cp-ws-porder-flag', 'data-cp-flag-value', 'data-cp-porder', 'data-cp-nonce' ),
	);
}


/**
 * The stage picker: the current stage's pill and every stage on offer (its pill and the attributes of the button that
 * moves the order there, from the fixed list). PHP decides which stages are offered and what each is called.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_stage_picker_data().
 * @return array{status:string,current:array{label:string,tones:string[]},options:array<int,array{label:string,tones:string[],attrs:array<string,string>}>}
 */
function mankai_app_shape_print_orders_part_stage( array $data ) {
	$names   = mankai_app_print_orders_control_attribute_names();
	$options = array();
	foreach ( (array) $data['options'] as $option ) {
		$options[] = array(
			'label' => mankai_app_print_orders_part_text( (string) $option['label'] ),
			'tones' => mankai_app_pill_tones( (string) $option['classes'] ),
			'attrs' => mankai_app_print_orders_fixed_attrs( (array) $option['attrs'], $names['stage'] ),
		);
	}
	return array(
		'status'  => mankai_app_print_orders_part_text( (string) $data['status'] ),
		'current' => array(
			'label' => mankai_app_print_orders_part_text( (string) $data['current']['label'] ),
			'tones' => mankai_app_pill_tones( (string) $data['current']['classes'] ),
		),
		'options' => $options,
	);
}

/**
 * The next-step card: its kind (`wait` or `step`), its title, its line, and for a step the button's words and attributes.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_next_card_data().
 * @return array{kind:string,title:string,lede:string,cta:string,attrs:array<string,string>}
 */
function mankai_app_shape_print_orders_part_next( array $data ) {
	$names = mankai_app_print_orders_control_attribute_names();
	return array(
		'kind'  => 'wait' === $data['kind'] ? 'wait' : 'step',
		'title' => mankai_app_print_orders_part_text( (string) $data['title'] ),
		'lede'  => mankai_app_print_orders_part_text( (string) $data['lede'] ),
		'cta'   => mankai_app_print_orders_part_text( (string) $data['cta'] ),
		'attrs' => mankai_app_print_orders_fixed_attrs( (array) $data['attrs'], $names['next'] ),
	);
}

/**
 * The Problem card: whether it is flagged, the note, and the attributes of the panel button and of Resolve, from the
 * fixed lists.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_problem_card_data().
 * @return array{flagged:bool,text:string,trigger:array<string,string>,resolve:array<string,string>}
 */
function mankai_app_shape_print_orders_part_problem( array $data ) {
	$names = mankai_app_print_orders_control_attribute_names();
	return array(
		'flagged' => (bool) $data['flagged'],
		'text'    => mankai_app_print_orders_part_text( (string) $data['text'] ),
		'trigger' => mankai_app_print_orders_fixed_attrs( (array) $data['trigger'], $names['trigger'] ),
		'resolve' => mankai_app_print_orders_fixed_attrs( (array) $data['resolve'], $names['resolve'] ),
	);
}

/**
 * The Payment card: the receipt's finished address and each row as the text the page shows (the amount and the refund as
 * the money text PHP formatted in the order's currency, the date as PHP worded it). A row's kind is one of the card's
 * own; any other row is dropped. No raw number is sent: nothing here is decided from a figure.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_payment_card_data().
 * @return array{receipt_url:string,rows:array<int,array{kind:string,value:string}>}
 */
function mankai_app_shape_print_orders_part_payment( array $data ) {
	$kinds = array_keys( mankai_workspace_porders_payment_row_labels() );
	$rows  = array();
	foreach ( (array) $data['rows'] as $row ) {
		if ( in_array( $row['kind'], $kinds, true ) ) {
			$rows[] = array(
				'kind'  => (string) $row['kind'],
				'value' => mankai_app_print_orders_part_text( (string) $row['value'] ),
			);
		}
	}
	return array(
		'receipt_url' => esc_url_raw( (string) $data['receipt_url'] ),
		'rows'        => $rows,
	);
}

/**
 * The Actions menu: its label and its rows (a link, a button or a divider) with the attributes the page prints on each
 * (names through mankai_app_part_attrs()).
 *
 * @param array<string,mixed> $data mankai_workspace_porders_actions_menu_data().
 * @return array{label:string,items:array<int,array<string,mixed>>}
 */
function mankai_app_shape_print_orders_part_menu( array $data ) {
	$items = array();
	foreach ( (array) $data['items'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			$items[] = array( 'kind' => 'sep' );
			continue;
		}
		$items[] = array(
			'kind'   => 'link' === $row['kind'] ? 'link' : 'button',
			'label'  => mankai_app_print_orders_part_text( (string) $row['label'] ),
			'icon'   => sanitize_html_class( (string) $row['icon'] ),
			'danger' => (bool) $row['danger'],
			'attrs'  => mankai_app_part_attrs( (array) $row['attrs'] ),
		);
	}
	return array(
		'label' => mankai_app_print_orders_part_text( (string) $data['label'] ),
		'items' => $items,
	);
}

/**
 * A side panel's form (tracking, shipping address, problem note): the order, its words and each text field with the value
 * the order holds. The save nonce and the page's admin-ajax address are the PHP page's own and do not travel: the screen
 * saves through its own write.
 *
 * @param array<string,mixed> $data mankai_portal_admin_print_order_panel_form_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_print_orders_part_panel_form( array $data ) {
	$fields = array();
	foreach ( (array) $data['fields'] as $field ) {
		$fields[] = array(
			'id'          => sanitize_html_class( (string) $field['id'] ),
			'name'        => sanitize_key( (string) $field['name'] ),
			'label'       => mankai_app_print_orders_part_text( (string) $field['label'] ),
			'value'       => mankai_app_print_orders_part_text( (string) $field['value'] ),
			'placeholder' => mankai_app_print_orders_part_text( (string) $field['placeholder'] ),
		);
	}
	return array(
		'panel'    => sanitize_key( (string) $data['panel'] ),
		'order_id' => (int) $data['order_id'],
		'title'    => mankai_app_print_orders_part_text( (string) $data['title'] ),
		'lede'     => mankai_app_print_orders_part_text( (string) $data['lede'] ),
		'fields'   => $fields,
		'submit'   => mankai_app_print_orders_part_text( (string) $data['submit'] ),
	);
}

/**
 * The internal notes panel: the order, its words and the stored notes. The save nonce does not travel.
 *
 * @param array<string,mixed> $data mankai_portal_entity_internal_notes_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_print_orders_part_panel_notes( array $data ) {
	return array(
		'order_id'    => (int) $data['entity_id'],
		'title'       => mankai_app_print_orders_part_text( (string) $data['title'] ),
		'lede'        => mankai_app_print_orders_part_text( (string) $data['lede'] ),
		'label'       => mankai_app_print_orders_part_text( (string) $data['label'] ),
		'value'       => mankai_app_print_orders_part_text( (string) $data['value'] ),
		'placeholder' => mankai_app_print_orders_part_text( (string) $data['placeholder'] ),
		'submit'      => mankai_app_print_orders_part_text( (string) $data['submit'] ),
	);
}

/**
 * What the view's parts say (the cards the browser draws from data: src/features/print-orders/view-parts.php prints the
 * same words).
 *
 * @return array<string,string>
 */
function mankai_app_print_orders_view_words() {
	return array(
		'notes_title'        => __( 'Notes', 'mankai-crm' ),
		'notes_edit'         => __( 'Edit', 'mankai-crm' ),
		'notes_add'          => __( '+ Add a note', 'mankai-crm' ),
		'notes_none'         => __( 'No notes yet.', 'mankai-crm' ),
		'activity_title'     => __( 'Activity', 'mankai-crm' ),
		'activity_none'      => __( 'No activity yet.', 'mankai-crm' ),
		'track_link'         => __( 'Track shipment', 'mankai-crm' ),
		'items_none'         => __( 'No line items were recorded on this order.', 'mankai-crm' ),
		'items_total'        => __( 'Order total', 'mankai-crm' ),
		'rush'               => __( 'Rush', 'mankai-crm' ),
		'archived'           => __( 'Archived', 'mankai-crm' ),
		'stage_label'        => __( 'Order stage', 'mankai-crm' ),
		'edit'               => __( 'Edit', 'mankai-crm' ),
		'problem_card_title' => __( 'Problem', 'mankai-crm' ),
		'problem_resolve'    => __( 'Resolve', 'mankai-crm' ),
		'problem_flag'       => __( '+ Flag a problem', 'mankai-crm' ),
		'problem_none'       => __( 'No problem flagged.', 'mankai-crm' ),
		'payment_title'      => __( 'Payment', 'mankai-crm' ),
		'payment_receipt'    => __( 'Receipt', 'mankai-crm' ),
		'payment_amount'     => __( 'Amount', 'mankai-crm' ),
		'payment_refunded'   => __( 'Refunded', 'mankai-crm' ),
		'payment_paid_on'    => __( 'Paid on', 'mankai-crm' ),
		'payment_method'     => __( 'Method', 'mankai-crm' ),
		'payment_txn'        => __( 'Transaction', 'mankai-crm' ),
	);
}
