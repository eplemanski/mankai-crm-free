<?php
/**
 * Task card markup for every Messages surface: the staff workspace, the client
 * Messages page and the portal chat drawer. One renderer: the REST payload ships
 * this same HTML (`card_html`), so a card added live matches a reloaded one.
 *
 * Every copy of a card in a thread shows the task's current state. A reminder is
 * the whole card posted again, tagged "Reminder".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup for an action-card (or older nudge) message.
 *
 * @param array<string,mixed> $row      Message row.
 * @param string              $audience client|staff.
 * @return string
 */
function mankai_conv_card_thread_markup( array $row, $audience = 'client' ) {
	$card_id = absint( $row['action_card_id'] ?? 0 );
	$card    = ( $card_id && function_exists( 'mankai_conv_card_get' ) ) ? mankai_conv_card_get( $card_id ) : null;
	if ( ! is_array( $card ) ) {
		return '';
	}
	$view = mankai_conv_card_view_model( $card, $audience );
	// Older reminders were a bare "nudge" line; they show the whole card too now.
	$view['is_reminder'] = 'nudge' === sanitize_key( (string) ( $row['kind'] ?? '' ) ) || mankai_conv_card_message_is_reminder( $row, $card );
	return mankai_conv_card_markup( $view, $audience, $card );
}

/**
 * One task card.
 *
 * @param array<string,mixed> $view     Card view-model (mankai_conv_card_view_model()).
 * @param string              $audience client|staff.
 * @param array<string,mixed> $card     Card row.
 * @return string
 */
function mankai_conv_card_markup( array $view, $audience, array $card ) {
	$audience = ( 'staff' === $audience ) ? 'staff' : 'client';
	$is_pay   = ! empty( $view['is_pay'] );
	$kind     = $is_pay ? 'pay' : mankai_conv_card_markup_kind( (string) ( $view['kind'] ?? '' ) );
	$classes  = array( 'cp-conv-card', 'action-card', 'cp-conv-card--' . $kind, ! empty( $view['open'] ) ? 'is-open' : 'is-closed' );
	if ( $is_pay ) {
		$classes[] = 'cp-conv-card--' . ( 'stripe' === ( $view['gateway'] ?? '' ) ? 'stripe' : 'paypal' );
	}
	if ( ! empty( $view['is_reminder'] ) ) {
		$classes[] = 'is-reminder';
	}
	$out  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-card-id="' . esc_attr( (string) absint( $view['id'] ?? 0 ) ) . '" data-card-state="'
		. esc_attr( (string) ( $view['state'] ?? '' ) ) . '" data-action-type="' . esc_attr( (string) ( $view['action_type'] ?? '' ) ) . '">';
	$out .= mankai_conv_card_head_html( $view, $kind, $audience, $card );
	$out .= '<div class="cp-conv-card__main">';
	$out .= $is_pay ? mankai_conv_card_pay_main_html( $view ) : mankai_conv_card_typed_main_html( $view );
	$out .= mankai_conv_card_when_html( $view, $card );
	$out .= mankai_conv_card_cta_html( $view, $audience );
	$out .= '</div>';
	$out .= mankai_conv_card_staff_tools_html( $view, $audience, $card );
	return $out . '</div>';
}

/**
 * Known card kind, or custom.
 *
 * @param string $kind View-model kind.
 * @return string
 */
function mankai_conv_card_markup_kind( $kind ) {
	$kind = sanitize_key( (string) $kind );
	return in_array( $kind, array( 'sign', 'quote', 'form', 'date', 'book', 'photos', 'custom' ), true ) ? $kind : 'custom';
}

/**
 * The card's label: what kind of task it is, worded for whoever is reading.
 *
 * @param string $kind     sign|quote|form|date|book|photos|custom|pay.
 * @param string $audience client|staff.
 * @return string
 */
function mankai_conv_card_label( $kind, $audience ) {
	$client = array(
		'sign'   => __( 'Needs your signature', 'mankai-crm' ),
		'quote'  => __( 'Needs your approval', 'mankai-crm' ),
		'form'   => __( 'A few questions', 'mankai-crm' ),
		'date'   => __( 'Pick a date', 'mankai-crm' ),
		'book'   => __( 'Finish booking', 'mankai-crm' ),
		'photos' => __( 'Choose your photos', 'mankai-crm' ),
		'pay'    => __( 'Payment', 'mankai-crm' ),
		'custom' => __( 'Task for you', 'mankai-crm' ),
	);
	$staff  = array(
		'sign'   => __( 'Contract to sign', 'mankai-crm' ),
		'quote'  => __( 'Quote to approve', 'mankai-crm' ),
		'form'   => __( 'Questionnaire', 'mankai-crm' ),
		'date'   => __( 'Date to pick', 'mankai-crm' ),
		'book'   => __( 'Booking to finish', 'mankai-crm' ),
		'photos' => __( 'Photos to choose', 'mankai-crm' ),
		'pay'    => __( 'Payment request', 'mankai-crm' ),
		'custom' => __( 'Task', 'mankai-crm' ),
	);
	$map    = ( 'staff' === $audience ) ? $staff : $client;
	return $map[ $kind ] ?? $map['custom'];
}

/**
 * Whether an open card is past its due date.
 *
 * @param array<string,mixed> $view Card view-model.
 * @return bool
 */
function mankai_conv_card_is_overdue( array $view ) {
	$due = trim( (string) ( $view['due_at'] ?? '' ) );
	if ( empty( $view['open'] ) || '' === $due ) {
		return false;
	}
	$ts = strtotime( $due . ' UTC' );
	return $ts && $ts < time();
}

/**
 * Head row: kind icon, label, and the Reminder / Overdue / state tags.
 *
 * @param array<string,mixed> $view     Card view-model.
 * @param string              $kind     Card kind.
 * @param string              $audience client|staff.
 * @param array<string,mixed> $card     Card row.
 * @return string
 */
function mankai_conv_card_head_html( array $view, $kind, $audience, array $card ) {
	unset( $card );
	$tags = '';
	if ( ! empty( $view['is_reminder'] ) && ! empty( $view['open'] ) ) {
		$tags .= '<span class="cp-conv-card__tag cp-conv-card__tag--reminder">' . esc_html__( 'Reminder', 'mankai-crm' ) . '</span>';
	}
	if ( mankai_conv_card_is_overdue( $view ) ) {
		$tags .= '<span class="cp-conv-card__tag cp-conv-card__tag--overdue">' . esc_html__( 'Overdue', 'mankai-crm' ) . '</span>';
	}
	if ( empty( $view['open'] ) ) {
		$tone  = ( 'completed' === ( $view['state'] ?? '' ) ) ? 'done' : 'closed';
		$tags .= '<span class="cp-conv-card__tag cp-conv-card__tag--' . esc_attr( $tone ) . '">' . esc_html( (string) ( $view['state_label'] ?? '' ) ) . '</span>';
	}
	$out  = '<div class="cp-conv-card__head">';
	$out .= mankai_conv_card_icon_html( empty( $view['open'] ) && 'completed' === ( $view['state'] ?? '' ) ? 'done' : $kind );
	$out .= '<span class="cp-conv-card__label">' . esc_html( mankai_conv_card_label( $kind, $audience ) ) . '</span>';
	if ( '' !== $tags ) {
		$out .= '<span class="cp-conv-card__tags">' . $tags . '</span>';
	}
	return $out . '</div>';
}

/**
 * Solid circle icon for a card kind.
 *
 * @param string $kind sign|quote|form|date|book|photos|custom|pay|done.
 * @return string
 */
function mankai_conv_card_icon_html( $kind ) {
	$paths = array(
		'sign'   => '<path d="M4 16.5 14.2 6.3a1.8 1.8 0 0 1 2.5 2.5L6.5 19H4v-2.5Z"/><path d="M12.8 7.7 16.3 11.2"/>',
		'quote'  => '<path d="M7 4.5h8.5A2.5 2.5 0 0 1 18 7v11.5H8.5A2.5 2.5 0 0 1 6 16V6.5"/><path d="M9 12h6M9 15h4"/><path d="m8.8 8.2 1.3 1.3 2.4-2.5"/>',
		'form'   => '<path d="M8.5 4.5h7l2 2.5v12H8.5A2 2 0 0 1 6.5 17V6.5A2 2 0 0 1 8.5 4.5Z"/><path d="M9.5 11h5M9.5 14.2h3.6M10 8h4"/>',
		'date'   => '<path d="M5.5 7.5h13v11h-13z"/><path d="M5.5 10.5h13M8.5 5.5v3M15.5 5.5v3"/>',
		'book'   => '<path d="M5.5 7.5h13v11h-13z"/><path d="M5.5 10.5h13M8.5 5.5v3M15.5 5.5v3"/><path d="m9 15.2 2 2 4.2-4.2"/>',
		'photos' => '<path d="M5.5 7.5h13v11h-13z"/><path d="m5.8 16.5 3.8-4 2.6 2.7 2.2-2.6 4.1 3.9"/><circle cx="9.2" cy="10.6" r="1.1"/>',
		'pay'    => '<rect x="4" y="6.5" width="16" height="11" rx="2"/><path d="M4 10h16M7.5 14.2h3"/>',
		'done'   => '<path d="m6.5 12.5 3.6 3.6 7.4-7.6"/>',
		'custom' => '<path d="M8.5 12.2 11 14.7l4.8-5"/><rect x="4.5" y="4.5" width="15" height="15" rx="4"/>',
	);
	$kind  = sanitize_key( (string) $kind );
	$inner = $paths[ $kind ] ?? $paths['custom'];
	return '<span class="cp-conv-card__icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' . $inner . '</svg></span>';
}

/**
 * Title and note of a contract / quote / form / date / gallery / custom card.
 *
 * @param array<string,mixed> $view Card view-model.
 * @return string
 */
function mankai_conv_card_typed_main_html( array $view ) {
	$heading = sanitize_text_field( (string) ( $view['heading'] ?? $view['title'] ?? '' ) );
	$body    = sanitize_text_field( (string) ( $view['body'] ?? '' ) );
	$out     = '' !== $heading ? '<p class="cp-conv-card__title">' . esc_html( $heading ) . '</p>' : '';
	if ( ! empty( $view['open'] ) && '' !== $body && $body !== $heading ) {
		$out .= '<p class="cp-conv-card__body">' . esc_html( $body ) . '</p>';
	}
	return $out;
}

/**
 * Amount and what it is for, on a pay card.
 *
 * @param array<string,mixed> $view Card view-model.
 * @return string
 */
function mankai_conv_card_pay_main_html( array $view ) {
	$out = '';
	if ( '' !== (string) ( $view['amount_label'] ?? '' ) ) {
		$out .= '<p class="cp-conv-card__amount">' . esc_html( (string) $view['amount_label'] ) . '</p>';
	}
	if ( '' !== (string) ( $view['for_label'] ?? '' ) ) {
		$out .= '<p class="cp-conv-card__title">' . esc_html( (string) $view['for_label'] ) . '</p>';
	}
	return $out;
}

/**
 * Due date while open (red once overdue), or when it was finished.
 *
 * @param array<string,mixed> $view Card view-model.
 * @param array<string,mixed> $card Card row.
 * @return string
 */
function mankai_conv_card_when_html( array $view, array $card ) {
	$calendar = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 7.5h13v11h-13z"/><path d="M5.5 10.5h13M8.5 5.5v3M15.5 5.5v3"/></svg>';
	if ( ! empty( $view['open'] ) ) {
		$due = (string) ( $view['due_label'] ?? '' );
		if ( '' === $due ) {
			return '';
		}
		$late = mankai_conv_card_is_overdue( $view );
		/* translators: %s: due date */
		$text = $late ? sprintf( __( 'Was due %s', 'mankai-crm' ), $due ) : sprintf( __( 'Due %s', 'mankai-crm' ), $due );
		return '<p class="cp-conv-card__when' . ( $late ? ' is-overdue' : '' ) . '">' . $calendar . '<span>' . esc_html( $text ) . '</span></p>';
	}
	$at = (string) ( 'completed' === ( $view['state'] ?? '' ) ? ( $card['completed_at'] ?? '' ) : ( $card['cancelled_at'] ?? '' ) );
	$ts = '' !== $at ? strtotime( $at . ' UTC' ) : false;
	if ( ! $ts ) {
		return '';
	}
	$fmt = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'F j, Y' ) : 'F j, Y';
	$day = function_exists( 'wp_date' ) ? (string) wp_date( $fmt, $ts ) : gmdate( $fmt, $ts );
	/* translators: 1: state such as Done, Paid or Cancelled, 2: date */
	return '<p class="cp-conv-card__when">' . $calendar . '<span>' . esc_html( sprintf( __( '%1$s on %2$s', 'mankai-crm' ), (string) ( $view['state_label'] ?? '' ), $day ) ) . '</span></p>';
}

/**
 * The card's main button: sign in, act here (approve / mark done), or go to the page.
 *
 * Act buttons sit in a form so the client Messages page works without scripts;
 * with scripts, the thread posts them over REST (data-cp-conv-card-act).
 *
 * @param array<string,mixed> $view     Card view-model.
 * @param string              $audience client|staff.
 * @return string
 */
function mankai_conv_card_cta_html( array $view, $audience = 'client' ) {
	if ( empty( $view['open'] ) ) {
		return '';
	}
	$gw    = ! empty( $view['is_pay'] ) ? ( 'stripe' === ( $view['gateway'] ?? '' ) ? 'stripe' : 'paypal' ) : '';
	$class = 'cp-conv-card__cta' . ( $gw ? ' cp-conv-card__cta--' . $gw : '' );
	if ( ! empty( $view['needs_login'] ) ) {
		$out = '<p class="cp-conv-card__login">' . esc_html__( 'Sign in to your client portal to do this.', 'mankai-crm' ) . '</p>';
		if ( '' !== (string) ( $view['login_url'] ?? '' ) ) {
			$out .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( (string) $view['login_url'] ) . '">' . esc_html__( 'Sign in', 'mankai-crm' ) . '</a>';
		}
		return $out;
	}
	$label = (string) ( $view['cta_label'] ?? '' );
	if ( 'staff' === $audience ) {
		// Staff see the client's button as a preview, never a live link; a custom
		// task's "Mark done" already sits in the staff footer.
		if ( 'custom' === ( $view['action_type'] ?? '' ) || '' === $label ) {
			return '';
		}
		return '<span class="' . esc_attr( $class . ' cp-conv-card__cta--preview' ) . '" title="' . esc_attr__( 'The button your client sees', 'mankai-crm' ) . '">' . esc_html( $label ) . '</span>';
	}
	if ( ! empty( $view['can_act'] ) ) {
		$out  = '<form class="cp-conv-card__act" method="post">';
		$out .= '<input type="hidden" name="mankai_conv_card_act" value="1" />';
		$out .= '<input type="hidden" name="card_id" value="' . esc_attr( (string) absint( $view['id'] ?? 0 ) ) . '" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			$out .= (string) wp_nonce_field( 'mankai_conv_card_act', 'cp_conv_card_act_nonce', true, false );
		}
		$out .= '<button type="submit" class="' . esc_attr( $class ) . '" data-cp-conv-card-act="' . esc_attr( (string) absint( $view['id'] ?? 0 ) ) . '">' . esc_html( $label ) . '</button>';
		return $out . '</form>';
	}
	if ( '' === (string) ( $view['cta_url'] ?? '' ) ) {
		return '';
	}
	$out = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( (string) $view['cta_url'] ) . '">' . esc_html( $label ) . '</a>';
	if ( $gw && 'client' === $audience ) {
		$out .= '<p class="cp-conv-card__secure">' . esc_html( 'stripe' === $gw ? __( 'Secure checkout with Stripe', 'mankai-crm' ) : __( 'Secure checkout with PayPal', 'mankai-crm' ) ) . '</p>';
	}
	return $out;
}

/**
 * Staff-only footer: when the last reminder went out, then Send reminder,
 * Mark done and Cancel. Never on the client's copy.
 *
 * @param array<string,mixed> $view     Card view-model.
 * @param string              $audience client|staff.
 * @param array<string,mixed> $card     Card row.
 * @return string
 */
function mankai_conv_card_staff_tools_html( array $view, $audience, array $card ) {
	if ( 'staff' !== $audience || empty( $view['open'] ) ) {
		return '';
	}
	$id   = esc_attr( (string) absint( $view['id'] ?? 0 ) );
	$note = '';
	$last = trim( (string) ( $card['last_nudged_at'] ?? '' ) );
	$ts   = '' !== $last ? strtotime( $last . ' UTC' ) : false;
	if ( $ts && function_exists( 'human_time_diff' ) ) {
		/* translators: %s: relative time, e.g. "3 hours" */
		$note = sprintf( __( 'Last reminder %s ago', 'mankai-crm' ), human_time_diff( $ts, time() ) );
	}
	$wait = function_exists( 'mankai_conv_card_nudge_wait_seconds' ) ? mankai_conv_card_nudge_wait_seconds( $card ) : 0;
	if ( $wait > 0 ) {
		$hours = max( 1, (int) ceil( $wait / 3600 ) );
		/* translators: %d: hours until another reminder may be sent */
		$note = sprintf( _n( 'Next reminder possible in about %d hour', 'Next reminder possible in about %d hours', $hours, 'mankai-crm' ), $hours );
	}
	$bell  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 16.5V11a5.5 5.5 0 0 1 11 0v5.5l1.5 1.5h-14z"/><path d="M10.2 20a2 2 0 0 0 3.6 0"/></svg>';
	$check = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6.5 12.5 3.6 3.6 7.4-7.6"/></svg>';
	$out   = '<div class="cp-conv-card__staff">';
	if ( '' !== $note ) {
		$out .= '<p class="cp-conv-card__staff-note">' . esc_html( $note ) . '</p>';
	}
	$out .= '<div class="cp-conv-card__tools">';
	$out .= '<button type="button" class="cp-conv-card__tool"' . ( $wait > 0 ? ' disabled' : ' data-cp-conv-card-nudge="' . $id . '"' ) . '>' . $bell . '<span>' . esc_html__( 'Send reminder', 'mankai-crm' ) . '</span></button>';
	if ( 'custom' === sanitize_key( (string) ( $view['action_type'] ?? '' ) ) ) {
		$out .= '<button type="button" class="cp-conv-card__tool" data-cp-conv-card-complete="' . $id . '">' . $check . '<span>' . esc_html__( 'Mark done', 'mankai-crm' ) . '</span></button>';
		$out .= '<button type="button" class="cp-conv-card__tool cp-conv-card__tool--quiet" data-cp-conv-card-cancel="' . $id . '"><span>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</span></button>';
	}
	return $out . '</div></div>';
}

/**
 * Fresh markup for one card as this viewer sees it (after a reminder, Mark done
 * or Cancel, every copy in the open thread is swapped for this).
 *
 * @param int    $card_id     Card ID.
 * @param string $audience    client|staff.
 * @param bool   $is_reminder The reminder copy (keeps its "Reminder" tag).
 * @return string
 */
function mankai_conv_card_current_html( $card_id, $audience, $is_reminder = false ) {
	$card = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( absint( $card_id ) ) : null;
	if ( ! is_array( $card ) ) {
		return '';
	}
	$view                = mankai_conv_card_view_model( $card, $audience );
	$view['is_reminder'] = (bool) $is_reminder;
	return mankai_conv_card_markup( $view, $audience, $card );
}

/**
 * Both copies of a card for a REST reply, so the thread can swap every copy in place.
 *
 * @param int    $card_id  Card ID.
 * @param string $audience client|staff.
 * @return array{card_html:string,reminder_html:string}
 */
function mankai_conv_card_refresh_payload( $card_id, $audience ) {
	return array(
		'card_html'     => mankai_conv_card_current_html( $card_id, $audience, false ),
		'reminder_html' => mankai_conv_card_current_html( $card_id, $audience, true ),
	);
}
