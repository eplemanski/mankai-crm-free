<?php
/**
 * The panel beside the client's quote sheet (quote-view.php): where the quote
 * stands, what it costs, the add-ons to tick, and, while it is open, Accept,
 * Request changes and Decline with their confirm panels.
 * assets/js/quote-portal.js posts them to quote-view-ajax.php. Staff
 * previewing the page see the panel without the buttons: they record an
 * answer from the CRM.
 *
 * It sits joined to the sheet, as the invoice's pay panel does, in a light
 * blue with blue main buttons; on a phone it is the page's last row. The line
 * under both columns ("Questions about this quote?") is mankai_quote_portal_foot_html().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The panel's words for each state.
 *
 * @param string $state      mankai_quote_portal_panel_state().
 * @param string $expired_on The last day it could be accepted ('' when unknown).
 * @param string $studio     The studio's name.
 * @param bool   $has_job    Whether the accepted quote links to its session.
 * @param bool   $deposit    Whether the quote asks for a deposit.
 * @return array{title:string,sub:string}
 */
function mankai_quote_portal_answer_copy( $state, $expired_on, $studio, $has_job = false, $deposit = false ) {
	$expired_sub = __( 'This quote is no longer valid. Ask for an updated quote, or decline it.', 'mankai-crm' );
	if ( '' !== $expired_on ) {
		/* translators: %s: formatted expiry date */
		$expired_sub = sprintf( __( 'It expired on %s. Ask for an updated quote, or decline it.', 'mankai-crm' ), $expired_on );
	}
	$accepted_sub = $deposit
		? __( 'Thank you! Your session is set up: its details and your deposit are on your session page.', 'mankai-crm' )
		: __( 'Thank you! Your session is set up: its details are on your session page.', 'mankai-crm' );
	if ( ! $has_job ) {
		/* translators: %s: the studio's name */
		$accepted_sub = sprintf( __( 'Thank you! %s will be in touch with the next steps.', 'mankai-crm' ), $studio );
	}
	$copy = array(
		'reply'    => array(
			'title' => __( 'Reply to this quote', 'mankai-crm' ),
			/* translators: %s: the studio's name */
			'sub'   => sprintf( __( 'Accept it to book your session, or tell %s what you would like changed.', 'mankai-crm' ), $studio ),
		),
		'expired'  => array(
			'title' => __( 'This quote expired', 'mankai-crm' ),
			'sub'   => $expired_sub,
		),
		'approved' => array(
			'title' => __( 'Quote accepted', 'mankai-crm' ),
			'sub'   => $accepted_sub,
		),
		'changes'  => array(
			'title' => __( 'Changes requested', 'mankai-crm' ),
			/* translators: %s: the studio's name */
			'sub'   => sprintf( __( '%s is updating your quote and will email you when it is ready.', 'mankai-crm' ), $studio ),
		),
		'declined' => array(
			'title' => __( 'You declined this quote', 'mankai-crm' ),
			/* translators: %s: the studio's name */
			'sub'   => sprintf( __( 'Changed your mind? Send %s a message and they can send you a new quote.', 'mankai-crm' ), $studio ),
		),
		'draft'    => array(
			'title' => __( 'Not sent yet', 'mankai-crm' ),
			'sub'   => __( 'Your client sees this page, with Accept, Request changes and Decline, once you send the quote.', 'mankai-crm' ),
		),
		'archived' => array(
			'title' => __( 'Replaced by a newer quote', 'mankai-crm' ),
			'sub'   => __( 'Your client sees the newer quote instead of this one.', 'mankai-crm' ),
		),
	);
	return $copy[ $state ] ?? $copy['reply'];
}

/**
 * The client's Messages page, for "Message the studio" ('' when there is none).
 *
 * @return string
 */
function mankai_quote_portal_messages_url() {
	return function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'messages' ) : '';
}

/**
 * Which panel the quote gets: its answer state, or, for a quote staff are
 * previewing that the client never sees, draft or archived.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return string reply|expired|approved|changes|declined|draft|archived
 */
function mankai_quote_portal_panel_state( array $ctx ) {
	$state = (string) $ctx['act_state'];
	if ( '' !== $state ) {
		return $state;
	}
	return 'archived' === $ctx['status'] ? 'archived' : 'draft';
}

/**
 * The panel: the status, the total, the add-ons and the answer.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return void
 */
function mankai_quote_portal_echo_panel( array $ctx ) {
	$state = mankai_quote_portal_panel_state( $ctx );

	echo '<aside class="cp-qv-act cp-qv-act--' . esc_attr( $state ) . ' cpq-side" data-cp-qv-act="' . esc_attr( $state ) . '" aria-labelledby="cpq-answer-title">';
	mankai_quote_portal_echo_side_head( $ctx );
	echo '<div class="cpq-totals" data-cpq-totals>';
	mankai_quote_portal_echo_totals( $ctx['totals'], (string) $ctx['currency'] );
	echo '</div>';
	mankai_quote_portal_echo_options( $ctx );
	mankai_quote_portal_echo_answer( $ctx, $state );
	echo '</aside>';
}

/**
 * The answer: what the state means, then, docked at the bottom of the panel,
 * the buttons (or the one link) it offers.
 *
 * @param array<string,mixed> $ctx   mankai_quote_portal_context().
 * @param string              $state mankai_quote_portal_panel_state().
 * @return void
 */
function mankai_quote_portal_echo_answer( array $ctx, $state ) {
	$studio     = (string) $ctx['business'];
	$expired_on = 'expired' === $state ? mankai_quote_sheet_date_label( mankai_quote_valid_until( $ctx['quote'] ) ) : '';
	$job        = 'approved' === $state ? mankai_quote_portal_converted_job_link( $ctx['quote'] ) : array();
	$copy       = mankai_quote_portal_answer_copy( $state, $expired_on, $studio, ! empty( $job['url'] ), (float) ( $ctx['totals']['deposit_total'] ?? 0 ) > 0 );

	echo '<div class="cp-qv-act__copy">';
	echo '<h2 class="cp-qv-act__title" id="cpq-answer-title">' . esc_html( $copy['title'] ) . '</h2>';
	echo '<p class="cp-qv-act__sub">' . esc_html( $copy['sub'] ) . '</p></div>';

	echo '<div class="cp-qv-act__dock">';
	if ( in_array( $state, array( 'reply', 'expired' ), true ) ) {
		if ( ! empty( $ctx['is_client'] ) ) {
			mankai_quote_portal_echo_answer_actions( $ctx, 'expired' === $state );
		} else {
			echo '<p class="cp-qv-act__preview">' . esc_html__( 'Preview: your client answers here. To record an answer they gave you, use Mark accepted or Mark declined on the quote in Quotes.', 'mankai-crm' ) . '</p>';
		}
	} elseif ( ! empty( $job['url'] ) ) {
		echo '<div class="cp-qv-act__row"><a class="cp-qv-act__btn cp-qv-act__btn--approve" href="' . esc_url( $job['url'] ) . '">' . esc_html__( 'Open your session', 'mankai-crm' ) . '</a></div>';
	} elseif ( ! empty( $ctx['is_client'] ) && in_array( $state, array( 'changes', 'declined' ), true ) && '' !== mankai_quote_portal_messages_url() ) {
		/* translators: %s: the studio's name */
		echo '<div class="cp-qv-act__row"><a class="cp-qv-act__btn cp-qv-act__btn--approve" href="' . esc_url( mankai_quote_portal_messages_url() ) . '">' . esc_html( sprintf( __( 'Message %s', 'mankai-crm' ), $studio ) ) . '</a></div>';
	}
	echo '</div>';
}

/**
 * The buttons and their boxes, stacked, the main one first; a box opens in
 * the buttons' place, full width along the bottom of the panel. An expired
 * quote can't be accepted, but the client can still ask for an updated one
 * or decline it.
 *
 * @param array<string,mixed> $ctx     mankai_quote_portal_context().
 * @param bool                $expired Whether the quote has run out.
 * @return void
 */
function mankai_quote_portal_echo_answer_actions( array $ctx, $expired ) {
	echo '<div id="cpq-msg" class="cp-qv-act__msg" role="status" aria-live="polite"></div>';
	echo '<div id="cpq-action-buttons" class="cp-qv-act__row cpq-actions-wrap cpq-actions-wrap--client">';
	if ( ! $expired ) {
		echo '<button type="button" id="cpq-approve" class="cp-qv-act__btn cp-qv-act__btn--approve cpq-actions-wrap__primary" data-cp-sheet-page-primary aria-controls="cpq-confirm-box" aria-expanded="false">' . esc_html__( 'Accept quote', 'mankai-crm' ) . '</button>';
	}
	echo '<button type="button" id="cpq-changes-toggle" class="cp-qv-act__btn ' . ( $expired ? 'cp-qv-act__btn--approve' : 'cp-qv-act__btn--ghost' ) . ' cpq-actions-wrap__secondary"' . ( $expired ? ' data-cp-sheet-page-primary' : '' ) . ' aria-controls="cpq-changes-box" aria-expanded="false">'
		. esc_html( $expired ? __( 'Ask for an updated quote', 'mankai-crm' ) : __( 'Request changes', 'mankai-crm' ) ) . '</button>';
	echo '<button type="button" id="cpq-decline-toggle" class="cp-qv-act__btn cp-qv-act__btn--quiet cpq-actions-wrap__secondary" aria-controls="cpq-decline-box" aria-expanded="false">' . esc_html__( 'Decline quote', 'mankai-crm' ) . '</button>';
	echo '</div>';

	if ( ! $expired ) {
		mankai_quote_portal_echo_confirm_panel( $ctx );
	}
	mankai_quote_portal_echo_note_panels( (string) $ctx['business'], $expired );
}

/**
 * "Accept this quote?": what accepting means, then Yes / Go back.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return void
 */
function mankai_quote_portal_echo_confirm_panel( array $ctx ) {
	$studio  = (string) $ctx['business'];
	$deposit = (float) ( $ctx['totals']['deposit_total'] ?? 0 ) > 0;
	/* translators: %s: the studio's name */
	$text = sprintf( __( 'You are agreeing to this quote at its total, and %s will set up your session.', 'mankai-crm' ), $studio );
	if ( $deposit ) {
		$text .= ' ' . __( 'Next, you pay the deposit to book it.', 'mankai-crm' );
	}

	echo '<div id="cpq-confirm-box" class="cpq-panel cp-quote-view-confirm" role="group" aria-labelledby="cpq-confirm-title" aria-describedby="cpq-confirm-text">';
	echo '<p class="cp-quote-view-confirm__title" id="cpq-confirm-title" tabindex="-1">' . esc_html__( 'Accept this quote?', 'mankai-crm' ) . '</p>';
	echo '<p class="cp-quote-view-confirm__text" id="cpq-confirm-text">' . esc_html( $text ) . '</p>';
	echo '<div class="cp-qv-act__row cp-quote-view-confirm__actions">';
	echo '<button type="button" id="cpq-confirm-yes" class="cp-qv-act__btn cp-qv-act__btn--approve">' . esc_html__( 'Yes, accept quote', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="cpq-confirm-cancel" class="cp-qv-act__btn cp-qv-act__btn--text">' . esc_html__( 'Go back', 'mankai-crm' ) . '</button>';
	echo '</div></div>';
}

/**
 * The two panels that take a note: asking for changes (or, once the quote
 * has expired, for a fresh copy, where the note is optional), and declining.
 *
 * @param string $studio  The studio's name.
 * @param bool   $expired Whether the quote has run out.
 * @return void
 */
function mankai_quote_portal_echo_note_panels( $studio, $expired = false ) {
	/* translators: %s: the studio's name */
	$lead = $expired ? __( '%s will send you a fresh quote. Anything you would like changed?', 'mankai-crm' ) : __( '%s will send you an updated quote.', 'mankai-crm' );
	echo '<div id="cpq-changes-box" class="cpq-panel cp-qv-act__panel" role="group" aria-labelledby="cpq-changes-title"' . ( $expired ? ' data-cpq-note-optional' : '' ) . '>';
	echo '<p class="cp-qv-act__panel-title" id="cpq-changes-title">' . esc_html( $expired ? __( 'Ask for an updated quote', 'mankai-crm' ) : __( 'What would you like changed?', 'mankai-crm' ) ) . '</p>';
	echo '<p class="cp-quote-view-changes__lead">' . esc_html( sprintf( $lead, $studio ) ) . '</p>';
	echo '<label class="screen-reader-text" for="cpq-changes-msg">' . esc_html( $expired ? __( 'A note with your request (optional)', 'mankai-crm' ) : __( 'The changes you would like', 'mankai-crm' ) ) . '</label>';
	echo '<textarea id="cpq-changes-msg" class="cp-quote-view-textarea" rows="4" placeholder="' . esc_attr( $expired ? __( 'Optional, e.g. Could we move it to October?', 'mankai-crm' ) : __( 'e.g. Could we start an hour later and add a second location?', 'mankai-crm' ) ) . '"></textarea>';
	echo '<div class="cp-qv-act__row cp-quote-view-changes__actions">';
	echo '<button type="button" id="cpq-changes-submit" class="cp-qv-act__btn cp-qv-act__btn--approve">' . esc_html__( 'Send request', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="cpq-changes-cancel" class="cp-qv-act__btn cp-qv-act__btn--text">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '</div></div>';

	echo '<div id="cpq-decline-box" class="cpq-panel cp-qv-act__panel cp-quote-view-decline" role="group" aria-labelledby="cpq-decline-title">';
	echo '<p class="cp-qv-act__panel-title" id="cpq-decline-title">' . esc_html__( 'Decline this quote?', 'mankai-crm' ) . '</p>';
	/* translators: %s: the studio's name */
	echo '<p class="cp-quote-view-decline__lead">' . esc_html( sprintf( __( 'You can tell %s why, if you like. They see it with your answer.', 'mankai-crm' ), $studio ) ) . '</p>';
	echo '<label class="screen-reader-text" for="cpq-decline-msg">' . esc_html__( 'A note with your answer (optional)', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cpq-decline-msg" class="cp-quote-view-textarea" rows="3" placeholder="' . esc_attr__( 'Optional note…', 'mankai-crm' ) . '"></textarea>';
	echo '<div class="cp-qv-act__row cp-quote-view-decline__actions">';
	echo '<button type="button" id="cpq-decline-submit" class="cp-qv-act__btn cp-qv-act__btn--danger">' . esc_html__( 'Yes, decline quote', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="cpq-decline-cancel" class="cp-qv-act__btn cp-qv-act__btn--text">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '</div></div>';
}

/**
 * The line under the quote and its panel: a way to ask the studio about it.
 * Not for staff previewing it, and not where the panel already offers the
 * message button. '' for none.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return string
 */
function mankai_quote_portal_foot_html( array $ctx ) {
	$url = mankai_quote_portal_messages_url();
	if ( '' === $url || empty( $ctx['is_client'] ) || in_array( mankai_quote_portal_panel_state( $ctx ), array( 'changes', 'declined' ), true ) ) {
		return '';
	}
	/* translators: %s: the studio's name */
	$link = '<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Message %s', 'mankai-crm' ), (string) $ctx['business'] ) ) . '</a>';
	/* translators: %s: a "Message {studio}" link */
	return '<p class="cpq-foot">' . sprintf( esc_html__( 'Questions about this quote? %s', 'mankai-crm' ), $link ) . '</p>';
}

/**
 * The bar pinned to the bottom of a phone's screen while the client can
 * still answer: the total and a button down to the panel.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return string
 */
function mankai_quote_portal_bar_html( array $ctx ) {
	if ( empty( $ctx['is_client'] ) || ! in_array( $ctx['act_state'], array( 'reply', 'expired' ), true ) || ! function_exists( 'mankai_portal_sheet_page_bar_html' ) ) {
		return '';
	}
	return mankai_portal_sheet_page_bar_html(
		__( 'Quote total', 'mankai-crm' ),
		mankai_portal_doc_sheet_money( $ctx['totals']['total'], (string) $ctx['currency'] ),
		'reply' === $ctx['act_state'] ? __( 'Review and accept', 'mankai-crm' ) : __( 'Reply to this quote', 'mankai-crm' )
	);
}
