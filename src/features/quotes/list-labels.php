<?php
/**
 * Quotes workspace - list labels.
 *
 * Pure helpers behind the quote list (left pane of the quotes route), shaped
 * like the invoice list's (src/features/invoices/list-labels.php): the four
 * views, which records each view holds, the headings and order they are shown
 * in, the date tile and the one status line per row. They read a snapshot
 * record (mankai_quote_workspace_snapshot()) and a "now" timestamp, so tests can
 * pin both. Every date is a real Unix timestamp shown with wp_date() in the
 * site timezone.
 *
 * Loaded by workspace-data.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's views (filter pills), in pill order.
 *
 * @return array<string,string> View key => label.
 */
function mankai_quote_workspace_list_views() {
	return array(
		'all'      => __( 'All', 'mankai-crm' ),
		'open'     => __( 'Open', 'mankai-crm' ),
		'accepted' => __( 'Accepted', 'mankai-crm' ),
		'drafts'   => __( 'Drafts', 'mankai-crm' ),
	);
}

/**
 * The view the list opens on.
 *
 * @return string
 */
function mankai_quote_workspace_list_default_view() {
	return 'all';
}

/**
 * Whether a record belongs in a view. An unknown view shows everything.
 * Open is every quote that is out with the client: sent (waiting or
 * expired) and changes requested.
 *
 * @param array  $rec  Snapshot record.
 * @param string $view View key.
 * @return bool
 */
function mankai_quote_workspace_list_in_view( array $rec, $view ) {
	switch ( $view ) {
		case 'open':
			return in_array( $rec['st'], array( 'sent', 'changes_requested' ), true );
		case 'accepted':
			return 'approved' === $rec['st'];
		case 'drafts':
			return 'draft' === $rec['st'];
	}
	return true;
}

/**
 * Site-local calendar days from one moment to another (same day 0, next day 1).
 *
 * @param int $from_ts Timestamp.
 * @param int $to_ts   Timestamp.
 * @return int
 */
function mankai_quote_workspace_list_day_diff( $from_ts, $to_ts ) {
	$utc  = new DateTimeZone( 'UTC' );
	$from = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) wp_date( 'Y-m-d', (int) $from_ts ), $utc );
	$to   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) wp_date( 'Y-m-d', (int) $to_ts ), $utc );
	return ( $from && $to ) ? (int) $from->diff( $to )->format( '%r%a' ) : 0;
}

/**
 * Short date for a row: "Oct 5", or "Oct 5, 2025" outside the current year.
 *
 * @param int $ts  Timestamp.
 * @param int $now Timestamp for "now".
 * @return string
 */
function mankai_quote_workspace_list_short_date( $ts, $now ) {
	$format = wp_date( 'Y', (int) $ts ) === wp_date( 'Y', (int) $now )
		? _x( 'M j', 'short date in the quote list, this year', 'mankai-crm' )
		: _x( 'M j, Y', 'short date in the quote list, another year', 'mankai-crm' );
	return (string) wp_date( $format, (int) $ts );
}

/**
 * Whether a record is out with the client and past its valid-until day.
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return bool
 */
function mankai_quote_workspace_list_expired( array $rec, $now ) {
	return 'sent' === $rec['st'] && (int) $rec['vu'] > 0 && (int) $now > (int) $rec['vu'];
}

/**
 * Days until a sent quote's last day (0 = today), null when it has none.
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return int|null
 */
function mankai_quote_workspace_list_days_left( array $rec, $now ) {
	if ( 'sent' !== $rec['st'] || (int) $rec['vu'] <= 0 ) {
		return null;
	}
	return mankai_quote_workspace_list_day_diff( $now, (int) $rec['vu'] );
}

/**
 * One status line for a row, with its tone ('' | ok | warn | danger).
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return array{text:string,tone:string}
 */
function mankai_quote_workspace_list_status( array $rec, $now ) {
	$date = static function ( $ts ) use ( $now ) {
		return mankai_quote_workspace_list_short_date( (int) $ts, $now );
	};
	switch ( $rec['st'] ) {
		case 'draft':
			return array(
				'text' => __( 'Draft', 'mankai-crm' ),
				'tone' => '',
			);
		case 'changes_requested':
			return array(
				'text' => __( 'Changes requested', 'mankai-crm' ),
				'tone' => 'warn',
			);
		case 'approved':
			return array(
				/* translators: %s: short date, e.g. "Oct 2". */
				'text' => $rec['app'] > 0 ? sprintf( __( 'Accepted %s', 'mankai-crm' ), $date( $rec['app'] ) ) : __( 'Accepted', 'mankai-crm' ),
				'tone' => 'ok',
			);
		case 'declined':
			return array(
				/* translators: %s: short date, e.g. "Oct 2". */
				'text' => $rec['dec'] > 0 ? sprintf( __( 'Declined %s', 'mankai-crm' ), $date( $rec['dec'] ) ) : __( 'Declined', 'mankai-crm' ),
				'tone' => 'danger',
			);
		case 'archived':
			return array(
				'text' => __( 'Replaced by a newer quote', 'mankai-crm' ),
				'tone' => '',
			);
	}
	return mankai_quote_workspace_list_sent_status( $rec, $now );
}

/**
 * The status line of a sent quote: expired, expiring soon, viewed, or sent.
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return array{text:string,tone:string}
 */
function mankai_quote_workspace_list_sent_status( array $rec, $now ) {
	if ( mankai_quote_workspace_list_expired( $rec, $now ) ) {
		return array(
			/* translators: %s: short date the quote expired, e.g. "Sep 4". */
			'text' => sprintf( __( 'Expired %s', 'mankai-crm' ), mankai_quote_workspace_list_short_date( (int) $rec['vu'], $now ) ),
			'tone' => 'danger',
		);
	}
	$days = mankai_quote_workspace_list_days_left( $rec, $now );
	if ( null !== $days && $days <= 7 ) {
		return array(
			/* translators: %d: days until the quote expires. */
			'text' => 0 === $days ? __( 'Expires today', 'mankai-crm' ) : sprintf( _n( 'Expires in %d day', 'Expires in %d days', $days, 'mankai-crm' ), $days ),
			'tone' => 'warn',
		);
	}
	if ( (int) $rec['viewed'] > 0 ) {
		return array(
			/* translators: %s: short date the client first opened the quote. */
			'text' => sprintf( __( 'Viewed %s', 'mankai-crm' ), mankai_quote_workspace_list_short_date( (int) $rec['viewed'], $now ) ),
			'tone' => '',
		);
	}
	return array(
		/* translators: %s: short date the quote was sent. */
		'text' => $rec['sent'] > 0 ? sprintf( __( 'Sent %s, not viewed yet', 'mankai-crm' ), mankai_quote_workspace_list_short_date( (int) $rec['sent'], $now ) ) : __( 'Sent', 'mankai-crm' ),
		'tone' => '',
	);
}

/**
 * The date on a row's tile: the last day a sent quote can be accepted (its
 * sent date when it has none), the day it was accepted, declined or asked to
 * be changed, and the created date for drafts and archived quotes.
 *
 * @param array $rec Snapshot record.
 * @return int Timestamp, 0 when the record has no such date.
 */
function mankai_quote_workspace_list_tile_ts( array $rec ) {
	switch ( $rec['st'] ) {
		case 'sent':
			return (int) $rec['vu'] > 0 ? (int) $rec['vu'] : (int) $rec['sent'];
		case 'approved':
			return (int) $rec['app'] > 0 ? (int) $rec['app'] : (int) $rec['crt'];
		case 'declined':
			return (int) $rec['dec'] > 0 ? (int) $rec['dec'] : (int) $rec['crt'];
		case 'changes_requested':
			return (int) $rec['chg'] > 0 ? (int) $rec['chg'] : (int) $rec['sent'];
	}
	return (int) $rec['crt'];
}

/**
 * What a row's date tile shows: the short month and the day, and the year
 * only outside the current year. The tile's markup (below) and the
 * browser-drawn list (src/app/resources/quotes.php) are both made from it.
 *
 * @param int $ts  Timestamp (0 = no date).
 * @param int $now Timestamp for "now".
 * @return array{none:bool,month:string,day:string,year:string}
 */
function mankai_quote_workspace_list_tile_parts( $ts, $now ) {
	$ts = (int) $ts;
	if ( $ts <= 0 ) {
		return array(
			'none'  => true,
			'month' => '',
			'day'   => '',
			'year'  => '',
		);
	}
	$year = (string) wp_date( 'Y', $ts );
	return array(
		'none'  => false,
		'month' => mankai_portal_client_date( 'month_abbr', $ts ),
		'day'   => (string) wp_date( 'j', $ts ),
		'year'  => wp_date( 'Y', (int) $now ) !== $year ? $year : '',
	);
}

/**
 * The row's date tile: short month over the day, the year under it outside
 * the current year (the invoice list's tile, same classes).
 *
 * @param int $ts  Timestamp (0 = no date: a dash).
 * @param int $now Timestamp for "now".
 * @return string HTML.
 */
function mankai_quote_workspace_list_tile_html( $ts, $now ) {
	$tile = mankai_quote_workspace_list_tile_parts( $ts, $now );
	if ( $tile['none'] ) {
		return '<span class="cp-ws-row__datecol cp-ws-row__datecol--nodate" aria-hidden="true"><span class="cp-ws-row__dom">&ndash;</span></span>';
	}
	$other = '' !== $tile['year'];

	$html  = '<span class="cp-ws-row__datecol' . ( $other ? ' cp-ws-row__datecol--year' : '' ) . '" aria-hidden="true">';
	$html .= '<span class="cp-ws-row__dow">' . esc_html( $tile['month'] ) . '</span>';
	$html .= '<span class="cp-ws-row__dom">' . esc_html( $tile['day'] ) . '</span>';
	if ( $other ) {
		$html .= '<span class="cp-ws-row__year">' . esc_html( $tile['year'] ) . '</span>';
	}
	return $html . '</span>';
}

/**
 * Where an open quote sits: 0 needs action (changes requested, expired),
 * 1 expiring within a week, 2 waiting; with the value that orders it.
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return array{0:int,1:int}
 */
function mankai_quote_workspace_list_urgency( array $rec, $now ) {
	if ( 'changes_requested' === $rec['st'] || mankai_quote_workspace_list_expired( $rec, $now ) ) {
		return array( 0, 0 - mankai_quote_workspace_list_tile_ts( $rec ) );
	}
	$days = mankai_quote_workspace_list_days_left( $rec, $now );
	if ( null !== $days && $days <= 7 ) {
		return array( 1, (int) $rec['vu'] );
	}
	// Waiting: soonest to expire first, then the ones with no end (after any
	// real date), longest waiting first.
	return array( 2, (int) $rec['vu'] > 0 ? (int) $rec['vu'] : 4000000000 + (int) $rec['sent'] );
}

/**
 * A record's heading and sort key in a view. Sorting by the key keeps each
 * heading in one run.
 *
 * All: Needs action, Waiting on client, Drafts, Accepted, Declined, Archived.
 * Open: Needs action, Expiring soon, Waiting on client.
 * Accepted and Drafts: one heading per month, newest first.
 *
 * @param array  $rec  Snapshot record.
 * @param string $view View key.
 * @param int    $now  Timestamp for "now".
 * @return array{label:string,key:array<int,int>}
 */
function mankai_quote_workspace_list_group( array $rec, $view, $now ) {
	$tie = 0 - (int) $rec['id'];

	if ( 'accepted' === $view || 'drafts' === $view ) {
		$ts = mankai_quote_workspace_list_tile_ts( $rec );
		return array(
			'label' => (string) mankai_portal_client_date( 'month_year', $ts ),
			'key'   => array( 0, 0 - $ts, $tie ),
		);
	}

	if ( in_array( $rec['st'], array( 'sent', 'changes_requested' ), true ) ) {
		$urgency = mankai_quote_workspace_list_urgency( $rec, $now );
		$labels  = 'open' === $view
			? array( __( 'Needs action', 'mankai-crm' ), __( 'Expiring soon', 'mankai-crm' ), __( 'Waiting on client', 'mankai-crm' ) )
			: array( __( 'Needs action', 'mankai-crm' ), __( 'Waiting on client', 'mankai-crm' ), __( 'Waiting on client', 'mankai-crm' ) );
		$group   = ( 'open' !== $view && 2 === $urgency[0] ) ? 1 : $urgency[0];
		return array(
			'label' => $labels[ $urgency[0] ],
			'key'   => array( $group, $urgency[1], $tie ),
		);
	}

	$rest = array(
		'draft'    => array( 2, __( 'Drafts', 'mankai-crm' ) ),
		'approved' => array( 3, __( 'Accepted', 'mankai-crm' ) ),
		'declined' => array( 4, __( 'Declined', 'mankai-crm' ) ),
	);
	$row  = $rest[ $rec['st'] ] ?? array( 5, __( 'Archived', 'mankai-crm' ) );
	return array(
		'label' => $row[1],
		'key'   => array( $row[0], 0 - mankai_quote_workspace_list_tile_ts( $rec ), $tie ),
	);
}

/**
 * Records in a view's display order (the order its headings need).
 *
 * @param array<int,array> $recs Snapshot records.
 * @param string           $view View key.
 * @param int              $now  Timestamp for "now".
 * @return array<int,array>
 */
function mankai_quote_workspace_list_sort( array $recs, $view, $now ) {
	$keyed = array();
	foreach ( array_values( $recs ) as $rec ) {
		$keyed[] = array( mankai_quote_workspace_list_group( $rec, $view, $now )['key'], $rec );
	}
	usort(
		$keyed,
		static function ( $a, $b ) {
			return $a[0] <=> $b[0];
		}
	);
	return array_column( $keyed, 1 );
}
