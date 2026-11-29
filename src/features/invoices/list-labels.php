<?php
/**
 * Invoices workspace - list labels.
 *
 * Pure helpers behind the invoice list (left pane of the invoices route): the
 * four views, which records each view holds, the headings and order they are
 * shown in, the date tile, the amount, and the one status line per row. They
 * read a snapshot record (see mankai_workspace_invoices_snapshot()) and a "now"
 * timestamp, so the tests can pin both.
 *
 * Every timestamp here is a real Unix timestamp, formatted with wp_date() in
 * the site timezone, and day counts compare site-local calendar days: an
 * invoice due today is 0 days away, tomorrow 1, yesterday -1.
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
function mankai_workspace_invoices_list_views() {
	return array(
		'all'         => __( 'All', 'mankai-crm' ),
		'outstanding' => __( 'Outstanding', 'mankai-crm' ),
		'paid'        => __( 'Paid', 'mankai-crm' ),
		'drafts'      => __( 'Drafts', 'mankai-crm' ),
	);
}

/**
 * The view the list opens on.
 *
 * @return string
 */
function mankai_workspace_invoices_list_default_view() {
	return 'all';
}

/**
 * Whether a record belongs in a view. An unknown view shows everything.
 *
 * @param array  $rec  Snapshot record.
 * @param string $view View key.
 * @return bool
 */
function mankai_workspace_invoices_list_in_view( array $rec, $view ) {
	switch ( $view ) {
		case 'outstanding':
			return in_array( $rec['st'], array( 'open', 'partial', 'overdue' ), true );
		case 'paid':
			return 'paid' === $rec['st'];
		case 'drafts':
			return 'draft' === $rec['st'];
	}
	return true;
}

/**
 * Site-local calendar days from one moment to another (same day 0, next day 1, previous day -1).
 *
 * @param int $from_ts Timestamp.
 * @param int $to_ts   Timestamp.
 * @return int
 */
function mankai_workspace_invoices_list_day_diff( $from_ts, $to_ts ) {
	$utc  = new DateTimeZone( 'UTC' );
	$from = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) wp_date( 'Y-m-d', (int) $from_ts ), $utc );
	$to   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) wp_date( 'Y-m-d', (int) $to_ts ), $utc );
	if ( ! $from || ! $to ) {
		return 0;
	}
	return (int) $from->diff( $to )->format( '%r%a' );
}

/**
 * Days until the record's dated due (0 = due today, negative = past), or null when it has no date.
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return int|null
 */
function mankai_workspace_invoices_list_days_until_due( array $rec, $now ) {
	if ( (int) $rec['due'] <= 0 ) {
		return null;
	}
	return mankai_workspace_invoices_list_day_diff( $now, (int) $rec['due'] );
}

/**
 * Short date for a row: "Oct 5", or "Oct 5, 2025" outside the current year.
 *
 * @param int $ts  Timestamp.
 * @param int $now Timestamp for "now".
 * @return string
 */
function mankai_workspace_invoices_list_short_date( $ts, $now ) {
	$format = wp_date( 'Y', (int) $ts ) === wp_date( 'Y', (int) $now )
		? _x( 'M j', 'short date in the invoice list, this year', 'mankai-crm' )
		: _x( 'M j, Y', 'short date in the invoice list, another year', 'mankai-crm' );
	return (string) wp_date( $format, (int) $ts );
}

/**
 * Unix timestamp for a site-local MySQL datetime (post_date, a payment's paid_at).
 *
 * @param string $local "Y-m-d H:i:s" or "Y-m-d" in the site timezone.
 * @return int 0 when empty or unreadable.
 */
function mankai_workspace_invoices_list_local_ts( $local ) {
	$local = trim( (string) $local );
	if ( '' === $local || 0 === strpos( $local, '0000' ) ) {
		return 0;
	}
	try {
		$dt = new DateTimeImmutable( $local, wp_timezone() );
	} catch ( Exception $e ) {
		return 0;
	}
	return (int) $dt->getTimestamp();
}

/**
 * The ledger's undated "due now" labels, as the phrase to show ('' for any other label).
 *
 * Matches the ledger's raw English and its translated text.
 *
 * @param string $label Ledger next-due label.
 * @return string
 */
function mankai_workspace_invoices_list_due_now_phrase( $label ) {
	$label   = trim( (string) $label );
	$phrases = array(
		'Due now'                  => __( 'Due now', 'mankai-crm' ),
		'Deposit due now'          => __( 'Deposit due now', 'mankai-crm' ),
		'Payment plan fee due now' => __( 'Payment plan fee due now', 'mankai-crm' ),
	);
	foreach ( $phrases as $raw => $text ) {
		if ( '' !== $label && ( $raw === $label || $text === $label ) ) {
			return $text;
		}
	}
	return '';
}

/**
 * "Due today" / "Due tomorrow" / "Due in 4 days" / "Due Oct 5" for a dated, unpaid record.
 *
 * @param int $days   Days until due (negative = past but not overdue by the ledger).
 * @param int $due_ts Due timestamp.
 * @param int $now    Timestamp for "now".
 * @return string
 */
function mankai_workspace_invoices_list_due_text( $days, $due_ts, $now ) {
	if ( 0 === $days ) {
		return __( 'Due today', 'mankai-crm' );
	}
	if ( 1 === $days ) {
		return __( 'Due tomorrow', 'mankai-crm' );
	}
	if ( $days > 1 && $days <= 7 ) {
		/* translators: %d: number of days until the invoice is due. */
		return sprintf( _n( 'Due in %d day', 'Due in %d days', $days, 'mankai-crm' ), $days );
	}
	/* translators: %s: short due date, e.g. "Oct 5". */
	return sprintf( __( 'Due %s', 'mankai-crm' ), mankai_workspace_invoices_list_short_date( $due_ts, $now ) );
}

/**
 * The one status line of a row and its tone (danger = red, ok = green, '' = default text).
 *
 * Overdue follows the ledger's verdict (the record's status); the day count is
 * whole site-local days past the due date. The ledger makes an invoice overdue
 * only from the day after its due date, so "Overdue today" never shows: an
 * overdue record without a past due date reads just "Overdue".
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return array{text:string,tone:string}
 */
function mankai_workspace_invoices_list_status( array $rec, $now ) {
	$fixed = array(
		'draft'    => __( 'Draft', 'mankai-crm' ),
		'canceled' => __( 'Canceled', 'mankai-crm' ),
		'inactive' => __( 'Job closed', 'mankai-crm' ),
	);
	if ( isset( $fixed[ $rec['st'] ] ) ) {
		return array(
			'text' => $fixed[ $rec['st'] ],
			'tone' => '',
		);
	}
	if ( 'paid' === $rec['st'] ) {
		$paid_ts = (int) ( $rec['pd'] ?? 0 );
		return array(
			/* translators: %s: short date of the latest payment, e.g. "Oct 2". */
			'text' => $paid_ts > 0 ? sprintf( __( 'Paid %s', 'mankai-crm' ), mankai_workspace_invoices_list_short_date( $paid_ts, $now ) ) : __( 'Paid', 'mankai-crm' ),
			'tone' => 'ok',
		);
	}

	$days = mankai_workspace_invoices_list_days_until_due( $rec, $now );
	if ( 'overdue' === $rec['st'] ) {
		$late = ( null !== $days && $days < 0 ) ? -$days : 0;
		return array(
			/* translators: %d: number of days the invoice is past its due date. */
			'text' => $late > 0 ? sprintf( _n( 'Overdue %d day', 'Overdue %d days', $late, 'mankai-crm' ), $late ) : __( 'Overdue', 'mankai-crm' ),
			'tone' => 'danger',
		);
	}
	if ( null !== $days ) {
		$text = mankai_workspace_invoices_list_due_text( $days, (int) $rec['due'], $now );
	} else {
		$text = mankai_workspace_invoices_list_due_now_phrase( (string) ( $rec['dl'] ?? '' ) );
		$text = '' !== $text ? $text : __( 'No due date', 'mankai-crm' );
	}
	return array(
		'text' => $text,
		'tone' => '',
	);
}

/**
 * The date on a row's tile: due date while unpaid, latest payment once paid, created date for drafts and canceled.
 *
 * @param array $rec Snapshot record.
 * @return int Timestamp, 0 when the record has no such date.
 */
function mankai_workspace_invoices_list_tile_ts( array $rec ) {
	if ( 'paid' === $rec['st'] ) {
		$paid_ts = (int) ( $rec['pd'] ?? 0 );
		return $paid_ts > 0 ? $paid_ts : (int) $rec['crt'];
	}
	if ( in_array( $rec['st'], array( 'draft', 'canceled' ), true ) ) {
		return (int) $rec['crt'];
	}
	return max( 0, (int) $rec['due'] );
}

/**
 * The words of a row's date tile: short month and day, and the year outside the current year.
 *
 * @param int $ts  Timestamp (0 = no date).
 * @param int $now Timestamp for "now".
 * @return array{none:bool,month:string,day:string,year:string} year '' in the current year.
 */
function mankai_workspace_invoices_list_tile_parts( $ts, $now ) {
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
 * The row's date tile: short month over the day, the year under it outside the current year.
 *
 * Same classes as the session list's tile (mankai_workspace_render_row_date_col()).
 *
 * @param int $ts  Timestamp (0 = no date: a dash).
 * @param int $now Timestamp for "now".
 * @return string HTML.
 */
function mankai_workspace_invoices_list_tile_html( $ts, $now ) {
	$tile = mankai_workspace_invoices_list_tile_parts( $ts, $now );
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
 * The row's amount: what is still owed while collecting, the total once paid, drafted or canceled.
 *
 * @param array $rec Snapshot record.
 * @return float
 */
function mankai_workspace_invoices_list_amount( array $rec ) {
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$collecting = in_array( $rec['st'], array( 'open', 'partial', 'overdue', 'inactive' ), true ) && (float) $rec['rem'] > $tol;
	return $collecting ? (float) $rec['rem'] : (float) $rec['tot'];
}

/**
 * Where an unpaid record sits by urgency, with its order inside that group.
 *
 * Group: 0 overdue, 1 due within a week (or due now), 2 later, 3 no due date.
 * Order inside a group: undated "due now" first (0), then dated soonest or
 * most overdue first (1), then the other undated, newest first (2).
 *
 * @param array $rec Snapshot record.
 * @param int   $now Timestamp for "now".
 * @return array{0:int,1:int,2:int} Group, sub-order, value (ascending).
 */
function mankai_workspace_invoices_list_urgency( array $rec, $now ) {
	$overdue = 'overdue' === $rec['st'];
	$newest  = 0 - (int) $rec['crt'];
	$days    = mankai_workspace_invoices_list_days_until_due( $rec, $now );
	if ( null !== $days ) {
		$group = $days > 7 ? 2 : 1;
		return array( $overdue ? 0 : $group, 1, (int) $rec['due'] );
	}
	if ( $overdue ) {
		return array( 0, 2, $newest );
	}
	if ( '' !== mankai_workspace_invoices_list_due_now_phrase( (string) ( $rec['dl'] ?? '' ) ) ) {
		return array( 1, 0, $newest );
	}
	return array( 3, 2, $newest );
}

/**
 * A record's heading and sort key in a view. Sorting by the key keeps each heading in one run.
 *
 * All: Overdue, Upcoming, Drafts, Paid (newest payment first), Canceled, Closed jobs.
 * Outstanding: Overdue, Due soon, Later, No due date.
 * Paid and Drafts: one heading per month, newest first.
 *
 * @param array  $rec  Snapshot record.
 * @param string $view View key.
 * @param int    $now  Timestamp for "now".
 * @return array{label:string,key:array<int,int>}
 */
function mankai_workspace_invoices_list_group( array $rec, $view, $now ) {
	$tie = 0 - (int) $rec['id'];

	if ( 'paid' === $view || 'drafts' === $view ) {
		$ts = mankai_workspace_invoices_list_tile_ts( $rec );
		return array(
			'label' => (string) mankai_portal_client_date( 'month_year', $ts ),
			'key'   => array( 0, 0, 0 - $ts, $tie ),
		);
	}

	if ( in_array( $rec['st'], array( 'open', 'partial', 'overdue' ), true ) ) {
		$urgency = mankai_workspace_invoices_list_urgency( $rec, $now );
		if ( 'outstanding' === $view ) {
			$labels = array( __( 'Overdue', 'mankai-crm' ), __( 'Due soon', 'mankai-crm' ), __( 'Later', 'mankai-crm' ), __( 'No due date', 'mankai-crm' ) );
			$group  = $urgency[0];
		} else {
			$labels = array( __( 'Overdue', 'mankai-crm' ), _x( 'Upcoming', 'invoices not yet due', 'mankai-crm' ) );
			$group  = 0 === $urgency[0] ? 0 : 1;
		}
		return array(
			'label' => $labels[ $group ],
			'key'   => array( $group, $urgency[1], $urgency[2], $tie ),
		);
	}

	// Settled or closed: newest tile date first, so the tiles run in order.
	$rest = array(
		'draft'    => array( 2, __( 'Drafts', 'mankai-crm' ) ),
		'paid'     => array( 3, __( 'Paid', 'mankai-crm' ) ),
		'canceled' => array( 4, __( 'Canceled', 'mankai-crm' ) ),
	);
	$row  = $rest[ $rec['st'] ] ?? array( 5, __( 'Closed jobs', 'mankai-crm' ) );
	return array(
		'label' => $row[1],
		'key'   => array( $row[0], 0, 0 - mankai_workspace_invoices_list_tile_ts( $rec ), $tie ),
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
function mankai_workspace_invoices_list_sort( array $recs, $view, $now ) {
	$keyed = array();
	foreach ( array_values( $recs ) as $rec ) {
		$keyed[] = array( mankai_workspace_invoices_list_group( $rec, $view, $now )['key'], $rec );
	}
	usort(
		$keyed,
		static function ( $a, $b ) {
			return $a[0] <=> $b[0];
		}
	);
	return array_column( $keyed, 1 );
}
