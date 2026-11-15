<?php
/**
 * One row of the session view's Booking details card, computed apart from its markup. A row is first a spec the
 * caller builds (what the row says and what it opens); mankai_portal_session_booking_row_data() turns the spec into
 * the row's data (every element, class and attribute the row prints, as plain text); the markup function prints
 * the row from that data. The PHP page prints it; a screen that draws the row itself gets the same data
 * (src/app/resources/sessions-parts.php) and draws the same elements (assets/js/src/app/screens/sessions/view/row.js).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A row's spec with the action a follow-up needs laid over it (a reminder button, the line saying when the last one
 * went out, a status word, a status colour).
 *
 * @param array<string,array<string,mixed>> $actions mankai_portal_session_booking_row_actions().
 * @param string                            $key     The row's key in $actions.
 * @param array<string,mixed>               $spec    The row's spec.
 * @return array<string,mixed> The spec.
 */
function mankai_portal_session_booking_row_with_action( array $actions, $key, array $spec ) {
	$act = isset( $actions[ $key ] ) && is_array( $actions[ $key ] ) ? $actions[ $key ] : array();
	if ( array() === $act ) {
		return $spec;
	}
	if ( ! empty( $act['sub'] ) ) {
		$spec['sub'] = (string) $act['sub'];
	}
	if ( ! empty( $act['status_label'] ) ) {
		$spec['status_label'] = (string) $act['status_label'];
	}
	if ( ! empty( $act['status_class'] ) ) {
		$spec['status_class'] = (string) $act['status_class'];
	}
	if ( ! empty( $act['cta'] ) && is_array( $act['cta'] ) ) {
		$spec['cta'] = $act['cta'];
	}
	return $spec;
}

/**
 * The button or link a Booking details row carries: a reminder (questionnaire, documents, payment), a link, or a
 * panel. Null for a kind it does not know.
 *
 * @param array<string,mixed> $cta Row spec cta: label, kind and that kind's data.
 * @return array{tag:string,label:string,attrs:array<string,string>}|null Plain text; `class` is the first attribute after `type`.
 */
function mankai_portal_session_booking_cta_data( array $cta ) {
	$label = isset( $cta['label'] ) ? (string) $cta['label'] : '';
	$kind  = isset( $cta['kind'] ) ? sanitize_key( (string) $cta['kind'] ) : '';
	$class = 'cp-sv-job-jump cp-sv-bd-row__cta';
	if ( ! empty( $cta['class'] ) ) {
		$class .= ' ' . preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $cta['class'] );
	}
	$title = ! empty( $cta['title'] ) ? (string) $cta['title'] : '';
	if ( 'q_reminder' === $kind ) {
		$attrs = array(
			'type'                        => 'button',
			'class'                       => $class,
			'id'                          => (string) ( $cta['id'] ?? 'cp-sv-q-send-reminder' ),
			'data-cp-bd-cta'              => 'q_reminder',
			'data-cp-sv-booking-reminder' => '1',
		);
		if ( ! empty( $cta['session_id'] ) ) {
			$attrs['data-session-id'] = (string) $cta['session_id'];
		}
		if ( ! empty( $cta['nonce'] ) ) {
			$attrs['data-nonce'] = (string) $cta['nonce'];
		}
	} elseif ( 'doc_reminder' === $kind ) {
		$attrs = array(
			'type'                         => 'button',
			'class'                        => $class . ' cp-sv-na-contract-reminder',
			'data-cp-bd-cta'               => 'doc_reminder',
			'data-cp-na-contract-reminder' => '1',
			'data-cp-sv-booking-reminder'  => '1',
			'data-cp-na-entity-type'       => 'session',
		);
		if ( ! empty( $cta['entity_id'] ) ) {
			$eid                           = (string) absint( $cta['entity_id'] );
			$attrs['data-cp-na-entity-id'] = $eid;
			$attrs['data-cp-na-project']   = $eid;
		}
		if ( ! empty( $cta['nonce'] ) ) {
			$attrs['data-cp-na-nonce'] = (string) $cta['nonce'];
		}
	} elseif ( 'pay_reminder' === $kind ) {
		$attrs = array(
			'type'                        => 'button',
			'class'                       => $class . ' cp-sv-na-pay-reminder',
			'data-cp-bd-cta'              => 'pay_reminder',
			'data-cp-na-pay-reminder'     => '1',
			'data-cp-sv-booking-reminder' => '1',
			'data-cp-na-entity-type'      => 'session',
		);
		if ( ! empty( $cta['entity_id'] ) ) {
			$attrs['data-cp-na-entity-id'] = (string) absint( $cta['entity_id'] );
		}
		if ( ! empty( $cta['pay_type'] ) ) {
			$attrs['data-cp-na-pay-type'] = sanitize_key( (string) $cta['pay_type'] );
		}
		if ( ! empty( $cta['nonce'] ) ) {
			$attrs['data-cp-na-nonce'] = (string) $cta['nonce'];
		}
	} elseif ( 'link' === $kind && ! empty( $cta['href'] ) ) {
		// Client-facing links (the questionnaire form) open in a new tab; staff links (a phase invoice) pass new_tab => false.
		$attrs = array(
			'href'  => (string) $cta['href'],
			'class' => $class,
		);
		if ( ! array_key_exists( 'new_tab', $cta ) || ! empty( $cta['new_tab'] ) ) {
			$attrs['target'] = '_blank';
			$attrs['rel']    = 'noopener noreferrer';
		}
	} elseif ( 'panel' === $kind && ! empty( $cta['panel'] ) ) {
		$attrs = array(
			'type'          => 'button',
			'class'         => $class . ' cp-sv-panel-trigger' . ( 'payment' === $cta['panel'] ? ' cp-sv-quick-payment' : '' ),
			'data-cp-panel' => sanitize_key( (string) $cta['panel'] ),
		);
		$title = '';
	} else {
		return null;
	}
	if ( '' !== $title ) {
		$attrs['title'] = $title;
	}
	return array(
		'tag'   => isset( $attrs['href'] ) ? 'a' : 'button',
		'label' => $label,
		'attrs' => $attrs,
	);
}

/**
 * An element's attributes as markup: each value escaped for its place (an address as a URL).
 *
 * @param array<string,string> $attrs Attribute name => value (names are the code's own, never a request's).
 * @return string Escaped markup, each attribute after a space.
 */
function mankai_portal_session_booking_attrs_html( array $attrs ) {
	$html = '';
	foreach ( $attrs as $name => $value ) {
		$name  = preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $name ) );
		$html .= ' ' . $name . '="' . ( 'href' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value ) ) . '"';
	}
	return $html;
}

/**
 * The button or link of a row, as markup.
 *
 * @param array<string,mixed>|null $data mankai_portal_session_booking_cta_data().
 * @return string Escaped markup ('' for none).
 */
function mankai_portal_session_booking_cta_html( $data ) {
	if ( ! is_array( $data ) ) {
		return '';
	}
	return '<' . $data['tag'] . mankai_portal_session_booking_attrs_html( $data['attrs'] ) . '>' . esc_html( $data['label'] ) . '</' . $data['tag'] . '>';
}

/**
 * Prints the button or link a Booking details row carries.
 *
 * @param array<string,mixed> $cta Row spec cta: label, kind and that kind's data.
 * @return void
 */
function mankai_portal_session_render_booking_detail_cta( array $cta ) {
	echo mankai_portal_session_booking_cta_html( mankai_portal_session_booking_cta_data( $cta ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * The attributes a row opens a side panel with.
 *
 * @param string $panel       The panel.
 * @param string $panel_arg   Its argument.
 * @param string $panel_title Its title.
 * @return array<string,string>
 */
function mankai_portal_session_booking_panel_attrs( $panel, $panel_arg, $panel_title ) {
	$attrs = array();
	if ( '' !== $panel ) {
		$attrs['data-cp-panel'] = $panel;
	}
	if ( '' !== $panel_arg ) {
		$attrs['data-cp-panel-arg'] = $panel_arg;
	}
	if ( '' !== $panel_title ) {
		$attrs['data-cp-panel-title'] = $panel_title;
	}
	return $attrs;
}

/**
 * The right-hand figure of a row: text, a link (the golden hour credit), or markup a caller already escaped (rows not
 * yet drawn from data).
 *
 * @param mixed $meta The spec's `meta`: a string of escaped markup, or array{text:string,href?:string,class?:string}.
 * @return array<string,string> Empty, array{html:string}, or array{text:string,href?:string,class?:string}.
 */
function mankai_portal_session_booking_meta_data( $meta ) {
	if ( is_array( $meta ) ) {
		$out = array( 'text' => (string) ( $meta['text'] ?? '' ) );
		if ( ! empty( $meta['href'] ) ) {
			$out['href']  = (string) $meta['href'];
			$out['class'] = (string) ( $meta['class'] ?? '' );
			if ( ! empty( $meta['in_app'] ) ) {
				$out['in_app'] = true; // A link inside the CRM opens in the same tab.
			}
		}
		return $out;
	}
	return '' !== (string) $meta ? array( 'html' => (string) $meta ) : array();
}

/**
 * The label of a row: its title, count and details. A nested row is one thin line (the details and the status as muted
 * text, a tooltip with the whole line); a top-level row keeps the details on a second line.
 *
 * @param array<string,mixed> $row Row spec.
 * @return array{title:string,attr_title:string,count:string,notes:array<int,array{text:string,class:string}>,small:string}
 */
function mankai_portal_session_booking_label_data( array $row ) {
	$title        = isset( $row['title'] ) ? (string) $row['title'] : '';
	$sub          = isset( $row['sub'] ) ? (string) $row['sub'] : '';
	$status_class = isset( $row['status_class'] ) ? (string) $row['status_class'] : 'cp-admin-status--neutral';
	$status_label = isset( $row['status_label'] ) ? (string) $row['status_label'] : '';
	$count        = ( isset( $row['count'] ) && is_numeric( $row['count'] ) ) ? absint( $row['count'] ) : null;
	$sub_row      = ! empty( $row['sub_row'] );
	$notes        = array();
	if ( $sub_row && '' !== $sub ) {
		$notes[] = array(
			'text'  => $sub,
			'class' => 'cp-sv-bd-row__note',
		);
	}
	if ( $sub_row && '' !== $status_label ) {
		$notes[] = array(
			'text'  => $status_label,
			'class' => ( false !== strpos( $status_class, '--danger' ) ) ? 'cp-sv-bd-row__note cp-sv-bd-row__note--alert' : 'cp-sv-bd-row__note',
		);
	}
	return array(
		'title'      => $title,
		'attr_title' => $sub_row ? implode( ' · ', array_merge( array( $title ), array_column( $notes, 'text' ) ) ) : '',
		'count'      => null !== $count ? '(' . number_format_i18n( $count ) . ')' : '',
		'notes'      => $notes,
		'small'      => ( ! $sub_row && '' !== $sub ) ? $sub : '',
	);
}

/**
 * One Booking details row's data: every element, class and attribute it prints, as plain text.
 *
 * Row spec keys:
 * - icon, icon_mod      Icon chip (group headers and top-level rows).
 * - title, count, sub   Label, optional "(n)" after it, and its details (a second line; on nested rows, the same line).
 * - meta                Right-hand figure: array{text,href?,class?} (a link opens in a new tab), or a string of
 *                       escaped markup for a row not yet drawn from data.
 * - status_label/_class Solid pill; no pill when the label is empty. Nested rows print it as text (--danger reads red).
 * - panel, panel_arg, panel_title  Side panel the row opens (data-cp-panel*).
 * - dialog              A choice dialog the row opens.
 * - href                Render the trigger as a link, so a modified click opens the full page (B2-02).
 * - static              Informational: no trigger, no chevron. May still carry a CTA. Rows without a panel are static.
 * - sub_row             Nested under a group header: one thin line, no pill, and a guide rail replaces the icon chip.
 * - role                Static rows only; default "status" for top-level rows.
 * - class, cta          Extra classes / action control.
 *
 * When a panel row has a `cta`, the row is a wrapper and a separate `hit` element opens the panel, so the reminder or
 * payment control is not nested inside the panel trigger.
 *
 * @param array<string,mixed> $row Row spec.
 * @return array<string,mixed> tag, attrs (class included), icon, label, cta, meta, status, chev, hit.
 */
function mankai_portal_session_booking_row_data( array $row ) {
	$panel       = isset( $row['panel'] ) ? sanitize_key( (string) $row['panel'] ) : '';
	$dialog      = isset( $row['dialog'] ) ? sanitize_key( (string) $row['dialog'] ) : '';
	$panel_arg   = isset( $row['panel_arg'] ) ? sanitize_key( (string) $row['panel_arg'] ) : '';
	$panel_title = isset( $row['panel_title'] ) ? (string) $row['panel_title'] : '';
	$href        = isset( $row['href'] ) ? (string) $row['href'] : '';
	$extra_class = isset( $row['class'] ) ? (string) $row['class'] : '';
	$sub_row     = ! empty( $row['sub_row'] );
	$static      = ! empty( $row['static'] ) || ( '' === $panel && '' === $dialog );
	$role        = array_key_exists( 'role', $row ) ? (string) $row['role'] : ( $sub_row ? '' : 'status' );
	$cta         = ( isset( $row['cta'] ) && is_array( $row['cta'] ) ) ? mankai_portal_session_booking_cta_data( $row['cta'] ) : null;
	$has_cta     = isset( $row['cta']['label'] ) && '' !== (string) $row['cta']['label'];
	$status      = isset( $row['status_label'] ) ? (string) $row['status_label'] : '';

	$row_class = 'cp-sv-bd-row' . ( $sub_row ? ' cp-sv-bd-row--sub' : '' ) . ( '' !== $extra_class ? ' ' . $extra_class : '' );
	if ( $static ) {
		$row_class .= ' cp-sv-bd-row--static';
	} elseif ( $has_cta ) {
		$row_class .= ' cp-sv-bd-row--action';
	}

	$icon = null;
	if ( ! $sub_row ) {
		$icon_mod = isset( $row['icon_mod'] ) ? (string) $row['icon_mod'] : '';
		$icon     = array(
			'class' => 'cp-sv-bd-row__icon' . ( '' !== $icon_mod ? ' ' . $icon_mod : '' ),
			'name'  => isset( $row['icon'] ) ? (string) $row['icon'] : 'dashicons-clipboard',
		);
	}
	$hit_panel = mankai_portal_session_booking_panel_attrs( $panel, $panel_arg, $panel_title );
	$title     = isset( $row['title'] ) ? (string) $row['title'] : '';
	$data      = array(
		'tag'    => 'div',
		'attrs'  => array( 'class' => $row_class ),
		'icon'   => $icon,
		'label'  => mankai_portal_session_booking_label_data( $row ),
		'cta'    => $has_cta ? $cta : null,
		'meta'   => mankai_portal_session_booking_meta_data( $row['meta'] ?? '' ),
		'status' => ( ! $sub_row && '' !== $status ) ? array(
			'class' => isset( $row['status_class'] ) ? (string) $row['status_class'] : 'cp-admin-status--neutral',
			'label' => $status,
		) : null,
		'chev'   => $static ? '' : '›',
		'hit'    => null,
	);
	if ( $static ) {
		if ( '' !== $role ) {
			$data['attrs']['role'] = $role;
		}
		return $data;
	}
	if ( $has_cta ) {
		$hit_attrs   = '' !== $href ? array(
			'class' => 'cp-sv-bd-row__hit cp-sv-panel-trigger',
			'href'  => $href,
		) : array(
			'type'  => 'button',
			'class' => 'cp-sv-bd-row__hit cp-sv-panel-trigger',
		);
		$data['hit'] = array(
			'tag'   => '' !== $href ? 'a' : 'button',
			'attrs' => $hit_attrs + $hit_panel,
			'label' => $title,
		);
		return $data;
	}
	if ( '' !== $dialog ) {
		$data['tag']   = 'button';
		$data['attrs'] = array(
			'type'                       => 'button',
			'class'                      => $row_class,
			'data-cp-choice-dialog-open' => $dialog,
			'aria-haspopup'              => 'dialog',
		);
		return $data;
	}
	$class = $row_class . ' cp-sv-panel-trigger';
	if ( '' !== $href ) {
		$data['tag']   = 'a';
		$data['attrs'] = array(
			'class' => $class,
			'href'  => $href,
		) + $hit_panel;
		return $data;
	}
	$data['tag']   = 'button';
	$data['attrs'] = array(
		'type'  => 'button',
		'class' => $class,
	) + $hit_panel;
	return $data;
}

/**
 * The inside of a row (icon or guide rail, label, button, figure, status, chevron), as markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_booking_row_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_booking_row_body_html( array $data ) {
	$html  = is_array( $data['icon'] )
		? '<span class="' . esc_attr( $data['icon']['class'] ) . '" aria-hidden="true"><span class="dashicons ' . esc_attr( $data['icon']['name'] ) . '"></span></span>'
		: '<span class="cp-sv-bd-row__guide" aria-hidden="true"></span>';
	$label = $data['label'];
	$html .= '<span class="cp-sv-bd-row__label"' . ( '' !== $label['attr_title'] ? ' title="' . esc_attr( $label['attr_title'] ) . '"' : '' ) . '>' . esc_html( $label['title'] );
	if ( '' !== $label['count'] ) {
		$html .= ' <span class="cp-sv-bd-row__count">' . esc_html( $label['count'] ) . '</span>';
	}
	foreach ( $label['notes'] as $note ) {
		$html .= ' <span class="cp-sv-bd-row__sep" aria-hidden="true">·</span> <span class="' . esc_attr( $note['class'] ) . '">' . esc_html( $note['text'] ) . '</span>';
	}
	if ( '' !== $label['small'] ) {
		$html .= '<small>' . esc_html( $label['small'] ) . '</small>';
	}
	$html .= '</span><span class="cp-sv-bd-row__aside">' . mankai_portal_session_booking_cta_html( $data['cta'] );
	$html .= '<span class="cp-sv-bd-row__meta">' . mankai_portal_session_booking_meta_html( $data['meta'] ) . '</span>';
	if ( is_array( $data['status'] ) ) {
		$html .= '<span class="cp-sv-bd-row__status"><span class="cp-admin-status ' . esc_attr( $data['status']['class'] ) . '">' . esc_html( $data['status']['label'] ) . '</span></span>';
	}
	return $html . '</span><span class="cp-sv-bd-row__chev" aria-hidden="true">' . esc_html( $data['chev'] ) . '</span>';
}

/**
 * A row's figure as markup.
 *
 * @param array<string,string> $meta mankai_portal_session_booking_meta_data().
 * @return string Escaped markup (a row not yet drawn from data passes markup its caller escaped).
 */
function mankai_portal_session_booking_meta_html( array $meta ) {
	if ( isset( $meta['html'] ) ) {
		return $meta['html'];
	}
	if ( ! isset( $meta['text'] ) ) {
		return '';
	}
	if ( isset( $meta['href'] ) ) {
		$away = empty( $meta['in_app'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
		return '<a class="' . esc_attr( $meta['class'] ) . '" href="' . esc_url( $meta['href'] ) . '"' . $away . '>' . esc_html( $meta['text'] ) . '</a>';
	}
	return esc_html( $meta['text'] );
}

/**
 * One Booking details row's markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_booking_row_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_booking_row( array $data ) {
	$html = '<' . $data['tag'] . mankai_portal_session_booking_attrs_html( $data['attrs'] ) . '>' . mankai_portal_session_booking_row_body_html( $data );
	if ( is_array( $data['hit'] ) ) {
		$html .= '<' . $data['hit']['tag'] . mankai_portal_session_booking_attrs_html( $data['hit']['attrs'] ) . '><span class="screen-reader-text">' . esc_html( $data['hit']['label'] ) . '</span></' . $data['hit']['tag'] . '>';
	}
	return $html . '</' . $data['tag'] . '>';
}

/**
 * Prints one Booking details row from its spec.
 *
 * @param array<string,mixed> $row Row spec (see mankai_portal_session_booking_row_data()).
 * @return void
 */
function mankai_portal_session_render_booking_detail_row( array $row ) {
	echo mankai_portal_session_render_booking_row( mankai_portal_session_booking_row_data( $row ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
