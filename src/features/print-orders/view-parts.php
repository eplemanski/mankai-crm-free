<?php
/**
 * The print order view's parts that are computed apart from their markup: each has a function that reads its data
 * and a function that prints markup from that data, and the view asks mankai_workspace_porders_view_part() for it.
 * The PHP page prints the markup; a screen that draws a part itself gets an empty placeholder in its place.
 *
 * Moved so far: the Notes and Activity cards (the side column), the delivery box (the hero's right half), the cancelled
 * note and the Order card's items list with the order total (the main column), and the hero's client half with the
 * Rush chip, the Order card's stage picker, and the side column's next-step and Problem cards. The plan for the rest is
 * docs/implementation/browser-app/screens/print-orders-view-data.md. The printer is the shared one for view `porder`
 * (mankai_workspace_view_part(), src/features/workspace/view-parts.php).
 *
 * Loaded from workspace-provider.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/workspace/view-parts.php'; // The shared part printer.

/**
 * One part of the order view: its markup, or, for a screen that draws the part itself, a placeholder.
 *
 * @param string              $kind   The part (notes|activity|delivery|cancelled|items|client|stage|next|problem).
 * @param array<string,mixed> $data   The part's data (its data function).
 * @param callable            $render ( array $data ): string, the part's markup.
 * @return string Escaped markup.
 */
function mankai_workspace_porders_view_part( $kind, array $data, $render ) {
	return mankai_workspace_view_part( 'porder', $kind, $data, $render );
}

/**
 * The Notes card's data: the internal notes as shown (tags stripped, trimmed), '' when there are none.
 *
 * @param string $notes_display mankai_workspace_porders_detail_display()['notes_display'].
 * @return array{text:string}
 */
function mankai_workspace_porders_notes_card_data( $notes_display ) {
	return array( 'text' => (string) $notes_display );
}

/**
 * The Notes card's markup.
 *
 * @param array{text:string} $data mankai_workspace_porders_notes_card_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_notes_card( array $data ) {
	$text  = (string) $data['text'];
	$html  = '<section class="cp-po-side-card cp-po-side-card--notes" aria-labelledby="cp-po-side-notes-heading">';
	$html .= '<div class="cp-po-side-card__head">';
	$html .= '<h2 id="cp-po-side-notes-heading" class="cp-po-side-card__title">' . esc_html__( 'Notes', 'mankai-crm' ) . '</h2>';
	$html .= '' !== $text ? mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), 'cp-sv-panel-trigger', array( 'data-cp-panel' => 'notes' ) ) : '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="notes">' . esc_html__( '+ Add a note', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="cp-po-side-card__body">';
	if ( '' !== $text ) {
		// esc_html() then nl2br(), which only ever adds <br> tags.
		$html .= '<p class="cp-po-side-notes__text">' . nl2br( esc_html( $text ) ) . '</p>';
	} else {
		$html .= '<p class="cp-po-side-card__muted">' . esc_html__( 'No notes yet.', 'mankai-crm' ) . '</p>';
	}
	return $html . '</div></section>';
}

/**
 * The activity list's icon and colour family for each event type ('default' for any other type).
 *
 * @return array<string, array{icon: string, fam: string}>
 */
function mankai_workspace_porders_detail_activity_icons() {
	return array(
		'payment'  => array(
			'icon' => 'dashicons-money-alt',
			'fam'  => 'money',
		),
		'status'   => array(
			'icon' => 'dashicons-update',
			'fam'  => 'schedule',
		),
		'tracking' => array(
			'icon' => 'dashicons-location',
			'fam'  => 'gallery',
		),
		'problem'  => array(
			'icon' => 'dashicons-warning',
			'fam'  => 'task',
		),
		'default'  => array(
			'icon' => 'dashicons-marker',
			'fam'  => 'task',
		),
	);
}

/**
 * The Activity card's data: each event as the card shows it. The relative time is made here, once, and joined with the
 * event's detail into the one line under the title ('' when it has neither).
 *
 * @param array<int, array<string, mixed>> $events mankai_workspace_porders_detail_events().
 * @return array{rows:array<int,array{title:string,meta:string,icon:string,family:string}>}
 */
function mankai_workspace_porders_activity_card_data( array $events ) {
	$icons = mankai_workspace_porders_detail_activity_icons();
	$rows  = array();
	foreach ( $events as $ev ) {
		$type_key = sanitize_key( (string) ( $ev['type'] ?? 'default' ) );
		if ( ! isset( $icons[ $type_key ] ) ) {
			$type_key = 'default';
		}
		$detail = trim( (string) ( $ev['detail'] ?? '' ) );
		$rel    = '';
		if ( ! empty( $ev['t'] ) && function_exists( 'mankai_portal_format_relative_time' ) ) {
			$rel = (string) mankai_portal_format_relative_time( (int) $ev['t'] );
		} elseif ( ! empty( $ev['t'] ) ) {
			$rel = mankai_portal_client_date_wall( 'short_year', (int) $ev['t'] );
		}
		$bits = array();
		if ( '' !== $rel ) {
			$bits[] = $rel;
		}
		if ( '' !== $detail ) {
			$bits[] = $detail;
		}
		$rows[] = array(
			'title'  => (string) ( $ev['label'] ?? '' ),
			'meta'   => implode( ' · ', $bits ),
			'icon'   => $icons[ $type_key ]['icon'],
			'family' => $icons[ $type_key ]['fam'],
		);
	}
	return array( 'rows' => $rows );
}

/**
 * The Activity card's markup.
 *
 * @param array{rows:array<int,array<string,string>>} $data mankai_workspace_porders_activity_card_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_activity_card( array $data ) {
	$html  = '<section class="cp-po-side-card cp-po-side-card--activity" aria-labelledby="cp-po-side-activity-heading">';
	$html .= '<div class="cp-po-side-card__head">';
	$html .= '<h2 id="cp-po-side-activity-heading" class="cp-po-side-card__title">' . esc_html__( 'Activity', 'mankai-crm' ) . '</h2>';
	$html .= '</div>';
	$html .= '<div class="cp-po-side-card__body">';
	if ( empty( $data['rows'] ) ) {
		$html .= '<p class="cp-po-side-card__muted">' . esc_html__( 'No activity yet.', 'mankai-crm' ) . '</p>';
	} else {
		$html .= '<ul class="cp-po-side-activity" role="list">';
		foreach ( $data['rows'] as $row ) {
			$html .= '<li class="cp-po-side-activity__row">';
			$html .= '<span class="cp-po-side-activity__icon cp-po-side-activity__icon--' . esc_attr( $row['family'] ) . '" aria-hidden="true"><span class="dashicons ' . esc_attr( $row['icon'] ) . '"></span></span>';
			$html .= '<div class="cp-po-side-activity__main">';
			$html .= '<p class="cp-po-side-activity__title">' . esc_html( $row['title'] ) . '</p>';
			if ( '' !== $row['meta'] ) {
				$html .= '<p class="cp-po-side-activity__time">' . esc_html( $row['meta'] ) . '</p>';
			}
			$html .= '</div></li>';
		}
		$html .= '</ul>';
	}
	return $html . '</div></section>';
}

/**
 * The delivery box's data: how the order reaches the client, the address as the lines the page shows (joined by line
 * breaks, '' when there is none) and the tracking line. The tracking `kind` is `link` (a valid address: the link and,
 * beside it, the note), `text` (an address that is not a link: shown as text, then the note), `note` (only a note) or
 * '' (nothing).
 *
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return array{method:string,address:string,track:array{kind:string,url:string,note:string}}
 */
function mankai_workspace_porders_delivery_box_data( array $view ) {
	$tracking = $view['tracking'];
	$kind     = '';
	if ( $view['track_is_link'] ) {
		$kind = 'link';
	} elseif ( '' !== $tracking['url'] ) {
		$kind = 'text';
	} elseif ( '' !== $tracking['note'] ) {
		$kind = 'note';
	}
	return array(
		'method'  => (string) $view['mode_label'],
		'address' => ( $view['has_addr'] && ! empty( $view['addr_lines'] ) ) ? implode( "\n", $view['addr_lines'] ) : '',
		'track'   => array(
			'kind' => $kind,
			'url'  => (string) $tracking['url'],
			'note' => (string) $tracking['note'],
		),
	);
}

/**
 * The delivery box's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_delivery_box_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_delivery_box( array $data ) {
	$track = $data['track'];
	$note  = '' !== $track['note'] ? '<span class="cp-po-identity-ship__sep" aria-hidden="true">·</span><span>' . esc_html( $track['note'] ) . '</span>' : '';
	$html  = '<div class="cp-po-identity-ship">';
	$html .= '<p class="cp-po-identity-ship__method">' . esc_html( $data['method'] ) . '</p>';
	if ( '' !== $data['address'] ) {
		$html .= '<p class="cp-po-identity-ship__addr">' . esc_html( $data['address'] ) . '</p>';
	}
	if ( 'link' === $track['kind'] ) {
		$html .= '<p class="cp-po-identity-ship__track"><a href="' . esc_url( $track['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Track shipment', 'mankai-crm' ) . '</a>' . $note . '</p>';
	} elseif ( 'text' === $track['kind'] ) {
		$html .= '<p class="cp-po-identity-ship__track">' . esc_html( $track['url'] ) . $note . '</p>';
	} elseif ( 'note' === $track['kind'] ) {
		$html .= '<p class="cp-po-identity-ship__track">' . esc_html( $track['note'] ) . '</p>';
	}
	return $html . '</div>';
}

/**
 * The cancelled note's data: the sentence the card shows.
 *
 * @return array{text:string}
 */
function mankai_workspace_porders_cancelled_note_data() {
	return array( 'text' => __( 'This order was cancelled.', 'mankai-crm' ) );
}

/**
 * The cancelled note's markup.
 *
 * @param array{text:string} $data mankai_workspace_porders_cancelled_note_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_cancelled_note( array $data ) {
	return '<div class="crm-card cp-ws-pod__card"><div class="crm-card__body"><p class="cp-ws-pod__cancelled-note">' . esc_html( $data['text'] ) . '</p></div></div>';
}

/**
 * The Order card body's data: each line item as the card shows it (the picture's finished address, the name, the one line
 * of size, options and quantity, the line price as money text) and the order total as money text. No rows: the card
 * shows its note instead.
 *
 * @param array<int, array<string, mixed>> $items Line items (mankai_workspace_porders_items()).
 * @param callable                         $money Formats an amount in the order's currency.
 * @param float                            $gross The order total.
 * @return array{rows:array<int,array{thumb:string,name:string,meta:string,price:string}>,total:string}
 */
function mankai_workspace_porders_items_card_data( array $items, $money, $gross ) {
	$rows = array();
	foreach ( $items as $it ) {
		$bits = array();
		if ( '' !== $it['size'] ) {
			$bits[] = $it['size'];
		}
		if ( '' !== $it['vars'] ) {
			$bits[] = $it['vars'];
		}
		$bits[] = sprintf( /* translators: %d: quantity */ __( 'Qty %d', 'mankai-crm' ), $it['qty'] );
		$rows[] = array(
			'thumb' => (string) $it['thumb'],
			'name'  => (string) $it['name'],
			'meta'  => implode( ' · ', $bits ),
			'price' => (string) $money( $it['total'] ),
		);
	}
	return array(
		'rows'  => $rows,
		'total' => $rows ? (string) $money( $gross ) : '',
	);
}

/**
 * The Order card body's markup: the list and the total, or the note when the order has no line items.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_items_card_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_items_card( array $data ) {
	if ( empty( $data['rows'] ) ) {
		return '<p class="cp-ws-pod__empty-note">' . esc_html__( 'No line items were recorded on this order.', 'mankai-crm' ) . '</p>';
	}
	$html = '<div class="cp-ws-pod__order-panel"><ul class="cp-ws-pod__items">';
	foreach ( $data['rows'] as $row ) {
		$html .= '<li class="cp-ws-pod__item">';
		if ( '' !== $row['thumb'] ) {
			$html .= '<span class="cp-ws-pod__item-thumb"><img src="' . esc_url( $row['thumb'] ) . '" alt="" loading="lazy" /></span>';
		} else {
			$html .= '<span class="cp-ws-pod__item-thumb cp-ws-pod__item-thumb--empty" aria-hidden="true"><span class="dashicons dashicons-format-image"></span></span>';
		}
		$html .= '<span class="cp-ws-pod__item-main"><span class="cp-ws-pod__item-name">' . esc_html( $row['name'] ) . '</span>';
		$html .= '<span class="cp-ws-pod__item-meta">' . esc_html( $row['meta'] ) . '</span></span>';
		$html .= '<span class="cp-ws-pod__item-price">' . esc_html( $row['price'] ) . '</span></li>';
	}
	$html .= '</ul><div class="cp-ws-pod__items-total"><span>' . esc_html__( 'Order total', 'mankai-crm' ) . '</span><span class="cp-ws-pod__items-total-amount">' . esc_html( $data['total'] ) . '</span></div></div>';
	return $html;
}

/**
 * The Rush chip's data: whether the flag is on and the attributes the chip's press is read from (the page's script and
 * the browser-drawn screen's actions both act on `data-cp-ws-porder-flag`, with the value the press sets, the order and
 * the nonce of the `set_flag` write).
 *
 * @param int    $pid   Order ID.
 * @param bool   $on    Whether the order is rush now.
 * @param string $nonce The flag handler's nonce (mankai_workspace_porders_detail_values()['flag_nonce']).
 * @return array{on:bool,attrs:array<string,string>}
 */
function mankai_workspace_porders_rush_chip_data( $pid, $on, $nonce ) {
	return array(
		'on'    => (bool) $on,
		'attrs' => array(
			'data-cp-ws-porder-flag' => 'rush',
			'data-cp-flag-value'     => $on ? '0' : '1',
			'data-cp-porder'         => (string) $pid,
			'data-cp-nonce'          => (string) $nonce,
			'aria-pressed'           => $on ? 'true' : 'false',
		),
	);
}

/**
 * The hero's client half: the avatar's parts, the name (and the client's page when there is a client), the email line
 * when there is one, the Rush chip and whether the Archived chip shows.
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values()).
 * @return array{avatar:array<string,mixed>,name:string,href:string,email:string,chip:array<string,mixed>,archived:bool}
 */
function mankai_workspace_porders_hero_client_data( $pid, array $view ) {
	$uid = (int) $view['uid'];
	return array(
		'avatar'   => mankai_ui_person_avatar_user_parts( $uid, (string) $view['cname'], 'lg' ),
		'name'     => (string) $view['cname'],
		'href'     => $uid > 0 ? (string) mankai_workspace_url(
			array(
				'entity' => 'client',
				'route'  => 'users',
			),
			array( 'cp_user_id' => $uid )
		) : '',
		'email'    => (string) $view['cmail'],
		'chip'     => mankai_workspace_porders_rush_chip_data( $pid, $view['live']['rush'], (string) $view['flag_nonce'] ),
		'archived' => (bool) $view['live']['arch'],
	);
}

/**
 * The hero's client half's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_hero_client_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_hero_client( array $data ) {
	$name  = '' !== $data['href'] ? '<a class="cp-ws-pod__client-link" href="' . esc_url( $data['href'] ) . '">' . esc_html( $data['name'] ) . '</a>' : esc_html( $data['name'] );
	$attrs = '';
	foreach ( $data['chip']['attrs'] as $key => $value ) {
		$attrs .= ' ' . $key . '="' . esc_attr( $value ) . '"';
	}
	$html  = '<div class="cp-po-identity__who">';
	$html .= '<span class="cp-ws-pod__avatar" aria-hidden="true">' . mankai_ui_person_avatar_html_from_parts( $data['avatar'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html_from_parts().
	$html .= '<div class="cp-ws-pod__who-main"><h2 class="cp-ws-pod__title">' . $name . '</h2>';
	if ( '' !== $data['email'] ) {
		$html .= '<p class="cp-ws-pod__head-meta"><span>' . esc_html( $data['email'] ) . '</span></p>';
	}
	$html .= '<div class="cp-ws-pod__chips">';
	$html .= '<button type="button" class="cp-ws-row__flag cp-ws-row__flag--rush cp-po-rush-chip' . ( $data['chip']['on'] ? ' is-on' : ' is-off' ) . '"' . $attrs . '>' . esc_html__( 'Rush', 'mankai-crm' ) . '</button>';
	if ( $data['archived'] ) {
		$html .= '<span class="cp-ws-row__flag cp-ws-row__flag--muted">' . esc_html__( 'Archived', 'mankai-crm' ) . '</span>';
	}
	return $html . '</div></div></div>';
}

/**
 * Prints an element's attributes from data: each name with its escaped value, in the order given.
 *
 * @param array<string,string> $attrs Attribute names and values.
 * @param string[]             $skip  Names left out (printed by the caller).
 * @return string Escaped markup, each attribute after a space.
 */
function mankai_workspace_porders_part_attrs( array $attrs, array $skip = array() ) {
	$html = '';
	foreach ( $attrs as $name => $value ) {
		if ( ! in_array( $name, $skip, true ) ) {
			$html .= ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}
	return $html;
}

/**
 * The stage picker's data: the stage the order is in (its pill), and every stage on offer (PHP decides which: a paid
 * order no longer offers "awaiting payment"), each with its pill and the attributes of the button that moves the order
 * there (the stage, the order, the write's nonce, the stage again, whether it is the current one). No options: no picker.
 *
 * @param int    $pid   Order ID.
 * @param string $st    Current stage.
 * @param string $nonce The stage write's nonce (mankai_workspace_porders_detail_values()['status_nonce']).
 * @return array{status:string,current:array{label:string,classes:string},options:array<int,array{label:string,classes:string,attrs:array<string,string>}>}
 */
function mankai_workspace_porders_stage_picker_data( $pid, $st, $nonce ) {
	$pid  = absint( $pid );
	$st   = sanitize_key( (string) $st );
	$data = array(
		'status'  => $st,
		'current' => array(
			'label'   => '',
			'classes' => '',
		),
		'options' => array(),
	);
	if ( $pid < 1 ) {
		return $data;
	}
	$statuses = function_exists( 'mankai_workspace_porders_picker_statuses' )
		? mankai_workspace_porders_picker_statuses( $pid, $st )
		: ( function_exists( 'mankai_get_print_order_statuses_translated' ) ? mankai_get_print_order_statuses_translated() : ( defined( 'MANKAI_PRINT_ORDER_STATUSES' ) ? MANKAI_PRINT_ORDER_STATUSES : array() ) );
	if ( empty( $statuses ) ) {
		return $data;
	}
	$cur             = function_exists( 'mankai_workspace_porders_status_pill' )
		? mankai_workspace_porders_status_pill( $st )
		: array(
			'label'   => $st,
			'classes' => 'cp-admin-status',
		);
	$data['current'] = array(
		'label'   => (string) $cur['label'],
		'classes' => (string) $cur['classes'],
	);
	foreach ( $statuses as $slug => $opt_label ) {
		$slug              = sanitize_key( (string) $slug );
		$pill              = function_exists( 'mankai_workspace_porders_status_pill' )
			? mankai_workspace_porders_status_pill( $slug )
			: array(
				'label'   => $opt_label,
				'classes' => 'cp-admin-status',
			);
		$data['options'][] = array(
			'label'   => (string) $pill['label'],
			'classes' => (string) $pill['classes'],
			'attrs'   => array(
				'data-cp-ws-porder-stage' => $slug,
				'data-cp-porder'          => (string) $pid,
				'data-cp-nonce'           => (string) $nonce,
				'data-status'             => $slug,
				'aria-selected'           => ( $slug === $st ) ? 'true' : 'false',
			),
		);
	}
	return $data;
}

/**
 * The stage picker's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_stage_picker_data(), with options.
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_stage_picker( array $data ) {
	$html  = '<div class="cp-sv-status-bar cp-po-status-bar" data-cp-porder-status-picker data-status="' . esc_attr( (string) $data['status'] ) . '">';
	$html .= '<details class="cp-sv-status-picker">';
	$html .= '<summary class="cp-sv-status-picker__current" aria-label="' . esc_attr__( 'Order stage', 'mankai-crm' ) . '">';
	$html .= '<span class="' . esc_attr( (string) $data['current']['classes'] ) . '">' . esc_html( (string) $data['current']['label'] ) . '</span>';
	$html .= '<span class="cp-po-status-bar__chevron" aria-hidden="true"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg></span>';
	$html .= '</summary>';
	$html .= '<ul class="cp-sv-status-picker__list" role="listbox">';
	foreach ( $data['options'] as $option ) {
		$attrs = (array) $option['attrs'];
		$html .= '<li>';
		$html .= '<button type="button" class="cp-sv-status-picker__opt"' . mankai_workspace_porders_part_attrs( $attrs, array( 'aria-selected' ) ) . ' role="option" aria-selected="' . esc_attr( (string) $attrs['aria-selected'] ) . '">';
		$html .= '<span class="' . esc_attr( (string) $option['classes'] ) . '">' . esc_html( (string) $option['label'] ) . '</span>';
		$html .= '</button>';
		$html .= '</li>';
	}
	return $html . '</ul></details></div>';
}
/**
 * The next-step card's data: nothing (`kind` '') when the order is archived or has no next stage; `wait` while the order
 * waits on payment; `step` with the guided step's title, its line, the button's words and the button's attributes (the
 * stage it moves the order to, the order and the write's nonce).
 *
 * @param int                  $pid   Order ID.
 * @param array<string, mixed> $live  The order's live stage and flags (mankai_workspace_porders_live()).
 * @param array|null           $step  mankai_workspace_porders_next_step() (a pending order has none).
 * @param string               $nonce The stage write's nonce.
 * @return array{kind:string,title:string,lede:string,cta:string,attrs:array<string,string>}
 */
function mankai_workspace_porders_next_card_data( $pid, array $live, $step, $nonce ) {
	$data = array(
		'kind'  => '',
		'title' => '',
		'lede'  => '',
		'cta'   => '',
		'attrs' => array(),
	);
	if ( $live['arch'] ) {
		return $data;
	}
	if ( 'pending' === $live['st'] ) {
		$data['kind']  = 'wait';
		$data['title'] = __( 'Waiting on payment', 'mankai-crm' );
		$data['lede']  = __( 'Nothing to fulfill yet. Once the payment clears, the next step will appear here.', 'mankai-crm' );
	} elseif ( is_array( $step ) ) {
		$data['kind']  = 'step';
		$data['title'] = (string) $step['lead'];
		$data['lede']  = (string) $step['desc'];
		$data['cta']   = (string) $step['cta'];
		$data['attrs'] = array(
			'data-cp-ws-porder-stage' => (string) $step['key'],
			'data-cp-porder'          => (string) $pid,
			'data-cp-nonce'           => (string) $nonce,
		);
	}
	return $data;
}

/**
 * The next-step card's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_next_card_data(), with a kind.
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_next_card( array $data ) {
	$wait  = 'wait' === $data['kind'];
	$html  = '<section class="cp-po-side-card cp-po-side-card--next' . ( $wait ? ' cp-po-side-card--wait' : '' ) . '" aria-labelledby="cp-po-side-next-heading">';
	$html .= '<div class="cp-po-side-card__head">';
	$html .= '<h2 id="cp-po-side-next-heading" class="cp-po-side-card__title">' . esc_html( (string) $data['title'] ) . '</h2>';
	$html .= '</div>';
	$html .= '<div class="cp-po-side-card__body">';
	if ( '' !== $data['lede'] ) {
		$html .= '<p class="cp-po-side-card__lede">' . esc_html( (string) $data['lede'] ) . '</p>';
	}
	if ( ! $wait ) {
		$html .= '<div class="cp-po-side-card__acts">';
		$html .= '<button type="button" class="crm-btn crm-btn--primary crm-btn--sm"' . mankai_workspace_porders_part_attrs( (array) $data['attrs'] ) . '>' . esc_html( (string) $data['cta'] ) . '</button>';
		$html .= '</div>';
	}
	return $html . '</div></section>';
}

/**
 * The Problem card's data: whether the order is flagged, the note as shown ("Needs attention." when the flag has none),
 * the attributes of the button that opens the problem panel (its panel and the panel's title, which differs between
 * Edit and + Flag a problem) and, when flagged, the attributes of Resolve (the flag, the value it sets, the order, the
 * write's nonce).
 *
 * @param int                  $pid        Order ID.
 * @param array<string, mixed> $live       The order's live stage and flags (mankai_workspace_porders_live()).
 * @param string               $flag_nonce Nonce for the flag toggles (mankai_ws_porder_action).
 * @return array{flagged:bool,text:string,trigger:array<string,string>,resolve:array<string,string>}
 */
function mankai_workspace_porders_problem_card_data( $pid, array $live, $flag_nonce ) {
	$note    = trim( (string) $live['pnote'] );
	$flagged = (bool) $live['prob'];
	return array(
		'flagged' => $flagged,
		'text'    => $flagged ? ( '' !== $note ? $note : __( 'Needs attention.', 'mankai-crm' ) ) : '',
		'trigger' => array(
			'data-cp-panel'       => 'problem',
			'data-cp-panel-title' => $flagged ? __( 'Problem', 'mankai-crm' ) : __( 'Flag a problem', 'mankai-crm' ),
		),
		'resolve' => $flagged ? array(
			'data-cp-ws-porder-flag' => 'problem',
			'data-cp-flag-value'     => '0',
			'data-cp-porder'         => (string) $pid,
			'data-cp-nonce'          => (string) $flag_nonce,
		) : array(),
	);
}

/**
 * The Problem card's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_problem_card_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_problem_card( array $data ) {
	$flagged = (bool) $data['flagged'];
	$html    = '<section class="cp-po-side-card cp-po-side-card--problem' . ( $flagged ? ' is-flagged' : '' ) . '" aria-labelledby="cp-po-side-problem-heading">';
	$html   .= '<div class="cp-po-side-card__head">';
	$html   .= '<h2 id="cp-po-side-problem-heading" class="cp-po-side-card__title">' . esc_html__( 'Problem', 'mankai-crm' ) . '</h2>';
	if ( $flagged ) {
		$html .= '<div class="cp-po-side-card__head-acts">';
		$html .= mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), 'cp-sv-panel-trigger', (array) $data['trigger'] );
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm"' . mankai_workspace_porders_part_attrs( (array) $data['resolve'] ) . '>' . esc_html__( 'Resolve', 'mankai-crm' ) . '</button>';
		$html .= '</div>';
	} else {
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger"' . mankai_workspace_porders_part_attrs( (array) $data['trigger'] ) . '>' . esc_html__( '+ Flag a problem', 'mankai-crm' ) . '</button>';
	}
	$html .= '</div>';
	$html .= '<div class="cp-po-side-card__body">';
	if ( $flagged ) {
		$html .= '<p class="cp-po-side-notes__text">' . esc_html( (string) $data['text'] ) . '</p>';
	} else {
		$html .= '<p class="cp-po-side-card__muted">' . esc_html__( 'No problem flagged.', 'mankai-crm' ) . '</p>';
	}
	return $html . '</div></section>';
}

/**
 * The Payment card's rows, in the order the card shows them, and the words of each (the card's own labels).
 *
 * @return array<string,string> Row kind => its label.
 */
function mankai_workspace_porders_payment_row_labels() {
	return array(
		'amount'   => __( 'Amount', 'mankai-crm' ),
		'refunded' => __( 'Refunded', 'mankai-crm' ),
		'paid_on'  => __( 'Paid on', 'mankai-crm' ),
		'method'   => __( 'Method', 'mankai-crm' ),
		'txn'      => __( 'Transaction', 'mankai-crm' ),
	);
}

/**
 * The Payment card's data: the receipt's address and each row as the text the card shows. The figures are the order's
 * ledger amounts, read once by mankai_workspace_porders_detail_values() (the gross payment and what was refunded of it,
 * from the payment ledger's own functions) and formatted there in the order's currency; nothing here computes or
 * formats a number. A row is left out when the card leaves it out (no refund, not paid yet, no method, no transaction).
 *
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return array{receipt_url:string,rows:array<int,array{kind:string,value:string}>}
 */
function mankai_workspace_porders_payment_card_data( array $view ) {
	$money = $view['money'];
	$rows  = array(
		array(
			'kind'  => 'amount',
			'value' => (string) $money( $view['gross'] ),
		),
	);
	if ( $view['refunded'] > 0.009 ) {
		$rows[] = array(
			'kind'  => 'refunded',
			'value' => (string) $money( $view['refunded'] ),
		);
	}
	if ( $view['paid_ts'] > 0 ) {
		$rows[] = array(
			'kind'  => 'paid_on',
			'value' => mankai_portal_client_date_wall( 'short_year', $view['paid_ts'] ),
		);
	}
	if ( '' !== $view['method_label'] ) {
		$rows[] = array(
			'kind'  => 'method',
			'value' => (string) $view['method_label'],
		);
	}
	if ( '' !== $view['txn'] ) {
		$rows[] = array(
			'kind'  => 'txn',
			'value' => (string) $view['txn'],
		);
	}
	return array(
		'receipt_url' => (string) $view['receipt_url'],
		'rows'        => $rows,
	);
}

/**
 * The Payment card's markup.
 *
 * @param array<string,mixed> $data mankai_workspace_porders_payment_card_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_payment_card( array $data ) {
	$labels = mankai_workspace_porders_payment_row_labels();
	$html   = '<section class="cp-po-side-card cp-po-side-card--payment" aria-labelledby="cp-po-side-payment-heading">';
	$html  .= '<div class="cp-po-side-card__head">';
	$html  .= '<h2 id="cp-po-side-payment-heading" class="cp-po-side-card__title">' . esc_html__( 'Payment', 'mankai-crm' ) . '</h2>';
	$html  .= '<a class="cp-po-side-card__link" href="' . esc_url( (string) $data['receipt_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Receipt', 'mankai-crm' ) . '</a>';
	$html  .= '</div>';
	$html  .= '<div class="cp-po-side-card__body">';
	$html  .= '<dl class="cp-ws-pod__kv">';
	foreach ( (array) $data['rows'] as $row ) {
		$class = '';
		if ( 'refunded' === $row['kind'] ) {
			$class = ' class="cp-ws-pod__kv-danger"';
		} elseif ( 'txn' === $row['kind'] ) {
			$class = ' class="cp-ws-pod__kv-mono"';
		}
		$html .= '<div class="cp-ws-pod__kv-row"><dt>' . esc_html( $labels[ $row['kind'] ] ) . '</dt><dd' . $class . '>' . esc_html( (string) $row['value'] ) . '</dd></div>';
	}
	$html .= '</dl>';
	return $html . '</div></section>';
}
