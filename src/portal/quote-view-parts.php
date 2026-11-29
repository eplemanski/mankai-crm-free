<?php
/**
 * The parts of the panel beside the client's quote sheet: the status and its
 * date, the total, and the add-ons the client can tick. quote-view-answer.php
 * puts the panel together and quote-view.php the page; the sheet itself
 * (features/quotes/sheet-html.php) shows everything else. Every figure comes
 * from mankai_quote_totals(), as on the sheet. Styles: assets/css/portal-quote.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stored site-time date (Y-m-d H:i:s) in the site's date format; '' when empty.
 *
 * @param mixed $value Stored value.
 * @return string
 */
function mankai_quote_portal_stored_date( $value ) {
	$value = trim( (string) $value );
	$when = '' !== $value ? date_create( $value, wp_timezone() ) : false;
	return $when ? mankai_portal_client_date( 'long', $when->getTimestamp() ) : '';
}

/**
 * The status pill's words and colour, in the sheet's own words ("Awaiting
 * your answer" is what the sheet's pill says too).
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return array{0:string,1:string} Label and modifier.
 */
function mankai_quote_portal_status_pill( array $ctx ) {
	$pills = array(
		'sent'              => array( __( 'Awaiting your answer', 'mankai-crm' ), 'open' ),
		'viewed'            => array( __( 'Awaiting your answer', 'mankai-crm' ), 'open' ),
		'expired'           => array( __( 'Expired', 'mankai-crm' ), 'expired' ),
		'changes_requested' => array( __( 'Changes requested', 'mankai-crm' ), 'changes' ),
		'declined'          => array( __( 'Declined', 'mankai-crm' ), 'declined' ),
		'approved'          => array( __( 'Accepted', 'mankai-crm' ), 'accepted' ),
		'archived'          => array( __( 'Replaced', 'mankai-crm' ), 'draft' ),
	);
	return $pills[ $ctx['status'] ] ?? array( __( 'Draft', 'mankai-crm' ), 'draft' );
}

/**
 * The line beside the pill: how long the quote stays open, or the day the
 * client answered (the pill already says what they answered).
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return array{0:string,1:string} Text ('' for none) and an extra class.
 */
function mankai_quote_portal_panel_when( array $ctx ) {
	$quote    = $ctx['quote'];
	$status   = (string) $ctx['status'];
	$answered = array(
		'approved'          => 'approved_at',
		'declined'          => 'declined_at',
		'changes_requested' => 'changes_requested_at',
	);
	if ( isset( $answered[ $status ] ) ) {
		return array( mankai_quote_portal_stored_date( $quote[ $answered[ $status ] ] ?? '' ), '' );
	}
	$until = mankai_quote_sheet_date_label( mankai_quote_valid_until( $quote ) );
	if ( 'expired' === $status ) {
		/* translators: %s: date */
		return array( '' !== $until ? sprintf( __( 'Expired %s', 'mankai-crm' ), $until ) : '', '' );
	}
	if ( in_array( $status, array( 'sent', 'viewed' ), true ) ) {
		$left = mankai_quote_portal_days_left_fact( mankai_quote_days_left( $quote ) );
		/* translators: %s: date */
		return '' !== $left[0] ? $left : array( '' !== $until ? sprintf( __( 'Valid until %s', 'mankai-crm' ), $until ) : '', '' );
	}
	return array( 'archived' === $status ? __( 'Replaced by a newer quote', 'mankai-crm' ) : __( 'Not sent to the client yet', 'mankai-crm' ), '' );
}

/**
 * "3 days left to accept" for an open quote in its last two weeks ('' otherwise).
 *
 * @param int|null $days mankai_quote_days_left().
 * @return array{0:string,1:string}
 */
function mankai_quote_portal_days_left_fact( $days ) {
	if ( null === $days || $days < 0 || $days > 14 ) {
		return array( '', '' );
	}
	$soon = $days <= 3 ? 'cpq-side__when--soon' : '';
	if ( 0 === $days ) {
		return array( __( 'Last day to accept', 'mankai-crm' ), $soon );
	}
	/* translators: %d: number of days */
	return array( sprintf( _n( '%d day left to accept', '%d days left to accept', $days, 'mankai-crm' ), $days ), $soon );
}

/**
 * The top of the panel: the status pill and its date.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return void
 */
function mankai_quote_portal_echo_side_head( array $ctx ) {
	$pill = mankai_quote_portal_status_pill( $ctx );
	$when = mankai_quote_portal_panel_when( $ctx );
	echo '<div class="cpq-side__head"><span class="cpq-status cpq-status--' . esc_attr( $pill[1] ) . '">' . esc_html( $pill[0] ) . '</span>';
	if ( '' !== $when[0] ) {
		echo '<span class="cpq-side__when' . esc_attr( '' !== $when[1] ? ' ' . $when[1] : '' ) . '">' . esc_html( $when[0] ) . '</span>';
	}
	echo '</div>';
}

/**
 * "2 × $50.00" under an add-on that has more than one of something ('' otherwise).
 *
 * @param array<string,mixed> $line     Normalized line.
 * @param string              $currency ISO code.
 * @return string
 */
function mankai_quote_portal_each( array $line, $currency ) {
	$qty = (float) $line['qty'];
	return 1.0 !== $qty ? mankai_portal_doc_sheet_format_qty( $qty ) . ' × ' . mankai_portal_doc_sheet_money( $line['unit_price'], $currency ) : '';
}

/**
 * The add-ons, as tick cards: ticked ones are in the total. The client ticks
 * them while the quote is open, and the sheet beside redraws; otherwise the
 * cards show what was chosen.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return void
 */
function mankai_quote_portal_echo_options( array $ctx ) {
	if ( empty( $ctx['totals']['options'] ) ) {
		return;
	}
	$live = ! empty( $ctx['can_choose'] );
	$cur  = (string) $ctx['currency'];
	echo '<div class="cpq-options" role="group" aria-labelledby="cpq-options-title">';
	echo '<h3 class="cpq-options__title" id="cpq-options-title">' . esc_html__( 'Add-ons', 'mankai-crm' ) . '</h3>';
	echo '<p class="cpq-options__lead">' . esc_html( $live ? __( 'Tick any you’d like. The quote updates as you choose.', 'mankai-crm' ) : __( 'Add-ons with a tick are included.', 'mankai-crm' ) ) . '</p>';
	echo '<ul class="cpq-options__list">';
	foreach ( $ctx['totals']['options'] as $line ) {
		$field = 'cpq-option-' . sanitize_html_class( (string) $line['id'] );
		$note  = trim( (string) $line['note'] );
		$each  = mankai_quote_portal_each( $line, $cur );
		echo '<li class="cpq-option"><label class="cpq-option__label" for="' . esc_attr( $field ) . '">';
		echo '<input type="checkbox" class="cpq-option__check" id="' . esc_attr( $field ) . '" value="' . esc_attr( (string) $line['id'] ) . '" data-cpq-option' . checked( ! empty( $line['chosen'] ), true, false ) . disabled( ! $live, true, false ) . ' />';
		echo '<span class="cpq-option__box"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>';
		echo '<span class="cpq-option__text"><span class="cpq-option__name">' . esc_html( (string) $line['description'] ) . '</span>';
		if ( '' !== $note ) {
			echo '<span class="cpq-option__note">' . nl2br( esc_html( $note ) ) . '</span>';
		}
		if ( '' !== $each ) {
			echo '<span class="cpq-option__note">' . esc_html( $each ) . '</span>';
		}
		/* translators: %s: the add-on's price */
		echo '</span><span class="cpq-option__price">' . esc_html( sprintf( __( '+%s', 'mankai-crm' ), mankai_portal_doc_sheet_money( mankai_quote_line_amount( $line ), $cur ) ) ) . '</span>';
		echo '</label></li>';
	}
	echo '</ul><p class="cpq-options__status" data-cpq-options-status aria-live="polite"></p></div>';
}

/**
 * The quote's total, which the panel leads with; the sheet beside it has
 * every line, the deposit and the balance. Drawn again after the client
 * changes their add-ons (quote-view-ajax.php).
 *
 * @param array<string,mixed> $t        mankai_quote_totals().
 * @param string              $currency ISO code.
 * @return void
 */
function mankai_quote_portal_echo_totals( array $t, $currency ) {
	echo '<p class="cpq-side__kicker">' . esc_html__( 'Quote total', 'mankai-crm' ) . '</p>';
	echo '<p class="cpq-side__amount">' . esc_html( mankai_portal_doc_sheet_money( $t['total'], $currency ) ) . '</p>';
}
