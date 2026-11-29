<?php
/**
 * Today's Tasks: its list is the Overview To do card's, every row of it, in the card's order.
 *
 * The list is the card's sources (src/features/dashboard/overview-todo*.php, plus whatever a module adds through
 * `mankai_dashboard_overview_todo_groups`: the add-on checklists add the session tasks), every row of them, in the
 * order the card takes its rows. So the card's five rows are the list's first five, the number in the card's
 * heading is the number of items in the list, and the badge on the Today's Tasks button counts the same. The card
 * reads the sources cached for ten minutes, and so does this list.
 *
 * What each card says and offers is made in minibrain-items.php and minibrain-options.php. On the phone only the
 * kinds of work the phone can finish are listed (a quote or a gallery waits for the computer).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The chip each kind of item wears, by the item's category.
 *
 * @return array<string,string> Category => label.
 */
function mankai_minibrain_category_labels() {
	return array(
		'comm'     => __( 'Inbox', 'mankai-crm' ),
		'finance'  => __( 'Finance', 'mankai-crm' ),
		'session'  => __( 'Session', 'mankai-crm' ),
		'document' => __( 'Document', 'mankai-crm' ),
		'quote'    => _x( 'Quote', 'price quote document', 'mankai-crm' ),
		'gallery'  => __( 'Gallery', 'mankai-crm' ),
		'calendar' => __( 'Calendar', 'mankai-crm' ),
		'client'   => __( 'Client', 'mankai-crm' ),
		'lead'     => __( 'Lead', 'mankai-crm' ),
	);
}

/**
 * What each of the card's kinds is in the deck: the category of its chip and the button that opens it.
 *
 * @return array<string,array<string,bool|string>>
 */
function mankai_minibrain_todo_kinds() {
	$labels = mankai_minibrain_category_labels();
	return array(
		'outcomes'      => array(
			'category' => 'session',
			'label'    => $labels['session'],
			'open'     => __( 'Open Session', 'mankai-crm' ),
			'phone'    => true,
		),
		'tasks'         => array(
			'category' => 'session',
			'label'    => __( 'Session task', 'mankai-crm' ),
			'open'     => __( 'Open Session', 'mankai-crm' ),
			'phone'    => true,
		),
		'replies'       => array(
			'category' => 'comm',
			'label'    => $labels['comm'],
			'open'     => __( 'Open Thread', 'mankai-crm' ),
			'phone'    => true,
		),
		'inquiries'     => array(
			'category' => 'lead',
			'label'    => $labels['lead'],
			'open'     => __( 'Open Lead', 'mankai-crm' ),
			'phone'    => true,
		),
		'prep'          => array(
			'category' => 'session',
			'label'    => $labels['session'],
			'open'     => __( 'Open Session', 'mankai-crm' ),
			'phone'    => true,
		),
		'payments'      => array(
			'category' => 'finance',
			'label'    => $labels['finance'],
			'open'     => __( 'View Session', 'mankai-crm' ),
			'phone'    => true,
		),
		'offers'        => array(
			'category' => 'finance',
			'label'    => $labels['finance'],
			'open'     => __( 'Open Settings', 'mankai-crm' ),
			'phone'    => true,
		),
		'quotes'        => array(
			'category' => 'quote',
			'label'    => $labels['quote'],
			'open'     => __( 'Open Quote', 'mankai-crm' ),
			'phone'    => false,
		),
		'gallery'       => array(
			'category' => 'gallery',
			'label'    => $labels['gallery'],
			'open'     => __( 'Open Gallery', 'mankai-crm' ),
			'phone'    => false,
		),
		'quote_waiting' => array(
			'category' => 'quote',
			'label'    => $labels['quote'],
			'open'     => __( 'Open Quote', 'mankai-crm' ),
			'phone'    => false,
		),
		'lead_cold'     => array(
			'category' => 'lead',
			'label'    => $labels['lead'],
			'open'     => __( 'Open Lead', 'mankai-crm' ),
			'phone'    => false,
		),
	);
}

/**
 * What to do, said as the deck says it: the card's row names who or what, this says what to do about it.
 *
 * @param string              $kind Source key.
 * @param array<string,mixed> $row  The card's row.
 * @return string
 */
function mankai_minibrain_todo_title( $kind, array $row ) {
	$who   = trim( (string) ( $row['who'] ?? '' ) );
	$title = (string) ( $row['title'] ?? '' );
	if ( 'tasks' === $kind && '' !== $title ) {
		/* translators: %s: the name of a step on a session's checklist */
		return sprintf( __( 'Did you finish “%s”?', 'mankai-crm' ), $title );
	}
	if ( '' === $who ) {
		return $title;
	}
	switch ( $kind ) {
		case 'inquiries':
			/* translators: %s: the person who asked about the studio's work */
			return sprintf( __( 'Reach out to %s', 'mankai-crm' ), $who );
		case 'payments':
			/* translators: %s: the client who owes the payment */
			return sprintf( __( 'Follow up on the payment from %s', 'mankai-crm' ), $who );
		case 'quotes':
			/* translators: %s: the client who asked for changes to a quote */
			return sprintf( __( 'Address %s\'s requested changes', 'mankai-crm' ), $who );
	}
	return $title;
}

/**
 * The line under the title: what the card prints under it, then how long it has been waiting or when it is due.
 *
 * @param array<string,mixed> $row The card's row.
 * @return string
 */
function mankai_minibrain_todo_detail( array $row ) {
	$pill  = isset( $row['pill'] ) && is_array( $row['pill'] ) ? (string) ( $row['pill'][1] ?? '' ) : '';
	$parts = array( trim( (string) ( $row['sub'] ?? '' ) ), $pill );
	return implode( ' · ', array_diff( $parts, array( '' ) ) );
}

/**
 * The button a card carries besides the one that opens it, or nothing.
 *
 * A source describes its own button (the add-on checklists' "Mark done" does, through the handler the session page
 * ticks with): its label, what it says while it works, what to tell the viewer afterwards (`ok`) or when it
 * fails (`fail`, with the reason in its %s), the nonce its handler wants (none: Today's Tasks' own), the
 * fields to post, `action` among them, and optionally `undo`: the fields an Undo posts differently.
 *
 * @param string              $kind Source key.
 * @param array<string,mixed> $row  The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_todo_button( $kind, array $row ) {
	unset( $kind );
	$button = isset( $row['button'] ) && is_array( $row['button'] ) ? $row['button'] : array();
	$fields = array();
	foreach ( (array) ( $button['fields'] ?? array() ) as $name => $value ) {
		if ( is_scalar( $value ) ) {
			$fields[ (string) $name ] = (string) $value;
		}
	}
	if ( empty( $fields['action'] ) || '' === (string) ( $button['label'] ?? '' ) ) {
		return array();
	}
	// A source whose change can be taken back names the fields that differ (`undo`): Undo is the same call with those.
	$undo = array();
	foreach ( (array) ( $button['undo'] ?? array() ) as $name => $value ) {
		if ( is_scalar( $value ) ) {
			$undo[ (string) $name ] = (string) $value;
		}
	}
	$undo = $undo ? $undo + $fields : array();
	return array(
		'label'  => (string) $button['label'],
		'busy'   => (string) ( $button['busy'] ?? $button['label'] ),
		'ok'     => (string) ( $button['ok'] ?? '' ),
		'fail'   => (string) ( $button['fail'] ?? '' ),
		'nonce'  => (string) ( $button['nonce'] ?? '' ),
		'fields' => $fields,
		'undo'   => $undo,
	);
}

/**
 * Initials for the circle on a card: the first letters of the first two words of a name.
 *
 * @param string $name A person's name.
 * @return string
 */
function mankai_minibrain_initials( $name ) {
	$out = '';
	foreach ( array_slice( preg_split( '/\s+/u', trim( (string) $name ) ), 0, 2 ) as $word ) {
		$out .= mb_strtoupper( mb_substr( (string) $word, 0, 1 ) );
	}
	return $out;
}

/**
 * The colour a card's pill takes: the card's tones, plain being a quiet slate.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array{tone:string,text:string}|null
 */
function mankai_minibrain_item_pill( array $row ) {
	if ( ! isset( $row['pill'] ) || ! is_array( $row['pill'] ) || '' === (string) ( $row['pill'][1] ?? '' ) ) {
		return null;
	}
	$tone = (string) ( $row['pill'][0] ?? '' );
	return array(
		'tone' => in_array( $tone, array( 'red', 'amber', 'green', 'blue' ), true ) ? $tone : 'slate',
		'text' => (string) $row['pill'][1],
	);
}

/**
 * One of the card's rows as a card of the deck.
 *
 * The item key is the row's `id` (the keys the deck always used: comm_reply_12, fin_overdue_34, lead_new_5,
 * quote_changes_6, task_<step>_<session>), so what the viewer snoozed before still holds. A row without one
 * cannot be put aside, which is the one way it differs.
 *
 * @param array<string,mixed> $row     The card's row, with its `kind` (the source's key).
 * @param string              $surface desk or phone.
 * @return array<string,mixed>
 */
function mankai_minibrain_todo_item( array $row, $surface = 'desk' ) {
	$kind  = (string) ( $row['kind'] ?? '' );
	$known = mankai_minibrain_todo_kinds();
	$meta  = $known[ $kind ] ?? array(
		'category' => '',
		'label'    => '',
		'open'     => __( 'Open', 'mankai-crm' ),
	);
	$id    = (string) ( $row['id'] ?? '' );
	$body  = mankai_minibrain_item_body( $kind, $row );
	$title = mankai_minibrain_todo_title( $kind, $row );
	return array(
		'id'             => '' !== $id ? $id : $kind . '_' . substr( md5( (string) ( $row['title'] ?? '' ) . (string) ( $row['url'] ?? '' ) ), 0, 10 ),
		'kind'           => $kind,
		'category'       => $meta['category'],
		'category_label' => $meta['label'],
		'verb'           => $body['verb'],
		'pill'           => mankai_minibrain_item_pill( $row ),
		'title'          => $title,
		'detail'         => '' !== $body['detail'] || isset( $known[ $kind ] ) ? $body['detail'] : mankai_minibrain_todo_detail( $row ),
		'initials'       => mankai_minibrain_initials( (string) ( $row['who'] ?? '' ) ),
		'meta'           => $body['meta'],
		'quote'          => $body['quote'],
		'big'            => $body['big'],
		'facts'          => $body['facts'],
		'list'           => $body['list'],
		'why'            => $body['why'],
		'url'            => mankai_minibrain_surface_url( (string) ( $row['url'] ?? '' ), $surface ),
		'removable'      => (bool) $body['removable'],
		'snoozeable'     => '' !== $id,
		'flow_title'     => '' !== $body['flow_title'] ? $body['flow_title'] : $title,
		'flow_sub'       => $body['flow_sub'],
		'options'        => mankai_minibrain_item_options( $kind, $row, $surface ),
		'entity_type'    => (string) ( $row['entity_type'] ?? '' ),
		'entity_id'      => (int) ( $row['entity_id'] ?? 0 ),
	);
}

/**
 * The card's sources for one surface, each row marked with its kind. The phone gets only the kinds of work it can
 * finish.
 *
 * @param string $surface desk or phone.
 * @return array<int|string,array<string,mixed>>
 */
function mankai_minibrain_todo_groups( $surface = 'desk' ) {
	if ( ! function_exists( 'mankai_dashboard_overview_todo_groups' ) ) {
		return array();
	}
	$known  = mankai_minibrain_todo_kinds();
	$groups = mankai_dashboard_overview_todo_groups( mankai_dashboard_overview_todo_deck_rows() );
	foreach ( $groups as $key => $group ) {
		$kind = is_array( $group ) ? (string) ( $group['key'] ?? $key ) : '';
		if ( 'phone' === $surface && empty( $known[ $kind ]['phone'] ) && 'tasks' !== $kind ) {
			unset( $groups[ $key ] );
			continue;
		}
		foreach ( (array) ( $group['rows'] ?? array() ) as $i => $row ) {
			if ( is_array( $row ) ) {
				$groups[ $key ]['rows'][ $i ]['kind'] = $kind;
			}
		}
	}
	return $groups;
}

/**
 * The card's items in the card's order, and how many are waiting.
 *
 * It asks the sources for all their rows and takes them by the card's own rule, so the first five are the
 * card's five. `waiting` is the sources' count: the number in the card's heading.
 *
 * @param string $surface desk or phone.
 * @param int    $max     Most items to make (each one is made with its options, so the deck asks for what it can show).
 * @return array{items:array<int,array<string,mixed>>,waiting:int}
 */
function mankai_minibrain_todo_list( $surface = 'desk', $max = 120 ) {
	$groups = mankai_minibrain_todo_groups( $surface );
	if ( ! $groups || ! function_exists( 'mankai_dashboard_overview_todo_pick' ) ) {
		return array(
			'items'   => array(),
			'waiting' => 0,
		);
	}
	$picked = mankai_dashboard_overview_todo_pick( $groups, PHP_INT_MAX );
	$items  = array();
	foreach ( array_slice( $picked['rows'], 0, max( 1, (int) $max ) ) as $row ) {
		$items[] = mankai_minibrain_todo_item( $row, $surface );
	}
	return array(
		'items'   => $items,
		'waiting' => $picked['waiting'],
	);
}
