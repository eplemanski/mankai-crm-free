<?php
/**
 * The Overview's Activity card: the last five headline events (a session booked, a payment, a signed
 * document, a client's message, a new inquiry) as one flat list, each row with how long ago it happened
 * and a link to what it is about. "All activity" opens the Activity page (src/features/activity/). A card
 * for the people who manage the studio: it prints nothing for anyone else. The rows are level 2 of the
 * activity log; the studio's own work, automatic emails and tasks are on the page only.
 * Styles: assets/css/surfaces/dashboard-feed.css.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rows the card shows.
 *
 * @return int
 */
function mankai_dashboard_overview_activity_rows() {
	return 5;
}

/**
 * How long ago something happened, in a few characters: "Just now", "12 min ago", "3 hr ago", "Yesterday",
 * "4 days ago", then the date ("Oct 4", with the year when it isn't this one).
 *
 * @param int $stamp Unix time it happened.
 * @param int $now   Unix time for now (0: the clock).
 * @return string '' without a time.
 */
function mankai_dashboard_overview_activity_ago( $stamp, $now = 0 ) {
	$stamp = (int) $stamp;
	$now   = $now > 0 ? (int) $now : time();
	if ( $stamp < 1 ) {
		return '';
	}
	$gap = max( 0, $now - $stamp );
	if ( $gap < MINUTE_IN_SECONDS ) {
		return __( 'Just now', 'mankai-crm' );
	}
	if ( $gap < HOUR_IN_SECONDS ) {
		/* translators: %d: minutes ago */
		return sprintf( __( '%d min ago', 'mankai-crm' ), (int) floor( $gap / MINUTE_IN_SECONDS ) );
	}
	if ( $gap < DAY_IN_SECONDS ) {
		/* translators: %d: hours ago */
		return sprintf( __( '%d hr ago', 'mankai-crm' ), (int) floor( $gap / HOUR_IN_SECONDS ) );
	}
	// A day or more: count calendar days (at noon, so a clock change never moves a day).
	$days = (int) round( ( strtotime( wp_date( 'Y-m-d', $now ) . ' 12:00:00 UTC' ) - strtotime( wp_date( 'Y-m-d', $stamp ) . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS );
	if ( $days <= 1 ) {
		return __( 'Yesterday', 'mankai-crm' );
	}
	if ( $days < 7 ) {
		/* translators: %d: days ago */
		return sprintf( _n( '%d day ago', '%d days ago', $days, 'mankai-crm' ), $days );
	}
	return mankai_portal_client_date( wp_date( 'Y', $stamp ) === wp_date( 'Y', $now ) ? 'short' : 'short_year', $stamp );
}

/**
 * One row: a solid circle with its icon (its colour is the row's tone), the sentence with the person in bold,
 * how long ago, and a chevron. A row about a record that can be opened is one link; one that can't is the same
 * row without the chevron.
 *
 * @param array<string,mixed> $row Feed row with its `line` (mankai_portal_activity_feed()).
 * @param int                 $now Unix time for now (0: the clock).
 * @return string Escaped markup ('' when the row has no sentence).
 */
function mankai_dashboard_overview_activity_row_html( array $row, $now = 0 ) {
	$row = mankai_dashboard_overview_activity_row_parts( $row, $now );
	if ( null === $row ) {
		return '';
	}
	$inner = '<span class="cp-act-icon cp-act-icon--' . esc_attr( $row['tone'] ) . '">' . mankai_dashboard_overview_icon( $row['icon'] ) . '</span><span class="cp-act-text">';
	if ( '' !== $row['ago'] ) {
		// The time comes first in the span: on a narrow card it floats to the right of the sentence's first line. The exact moment is its tooltip.
		$inner .= '<time class="cp-act-time" datetime="' . esc_attr( $row['iso'] ) . '" title="' . esc_attr( $row['full'] ) . '">' . esc_html( $row['ago'] ) . '</time>';
	}
	$inner .= '<span class="cp-act-what">' . $row['html'] . '</span></span>'; // The sentence is escaped where it is built (mankai_portal_activity_line()).
	if ( '' === $row['url'] ) {
		return '<li class="cp-act-item"><div class="cp-act-row">' . $inner . '</div></li>';
	}
	return '<li class="cp-act-item"><a class="cp-act-row" href="' . esc_url( $row['url'] ) . '">' . $inner . mankai_dashboard_overview_icon( 'chevr' ) . '</a></li>';
}

/**
 * What one row shows: its colour (one of the card's tones, info when it has none of them), its icon key, where it
 * leads ('' for nowhere), how long ago in words with the moment as ISO 8601 and in full, and the sentence as the
 * markup the activity log built (escaped there, its dates kept whole). Null for a row with no sentence.
 *
 * @param array<string,mixed> $row Feed row with its `line` (mankai_portal_activity_feed()).
 * @param int                 $now Unix time for now (0: the clock).
 * @return array{tone:string,icon:string,url:string,ago:string,iso:string,full:string,html:string}|null
 */
function mankai_dashboard_overview_activity_row_parts( array $row, $now = 0 ) {
	$line = isset( $row['line'] ) && is_array( $row['line'] ) ? $row['line'] : array();
	if ( '' === (string) ( $line['html'] ?? '' ) ) {
		return null;
	}
	$time = mankai_portal_activity_row_time( $row );
	return array(
		'tone' => in_array( (string) ( $line['tone'] ?? '' ), array( 'good', 'info', 'warn', 'bad', 'muted' ), true ) ? (string) $line['tone'] : 'info',
		'icon' => (string) ( $line['icon'] ?? 'pulse' ),
		'url'  => (string) ( $line['url'] ?? '' ),
		'ago'  => mankai_dashboard_overview_activity_ago( (int) ( $row['timestamp'] ?? 0 ), $now ),
		'iso'  => (string) $time['iso'],
		'full' => (string) $time['full'],
		'html' => mankai_portal_activity_keep_dates_whole( (string) $line['html'] ),
	);
}

/**
 * The card's rows: the first five of the feed that have a sentence (a row with none takes no place in the five).
 *
 * @param array<string,mixed> $feed From mankai_portal_activity_feed() (level 2).
 * @param int                 $now  Unix time for now (0: the clock).
 * @return array<int,array<string,string>> Rows from mankai_dashboard_overview_activity_row_parts().
 */
function mankai_dashboard_overview_activity_shown( array $feed, $now = 0 ) {
	$rows = array();
	foreach ( (array) ( $feed['rows'] ?? array() ) as $row ) {
		if ( count( $rows ) >= mankai_dashboard_overview_activity_rows() ) {
			break;
		}
		$parts = is_array( $row ) ? mankai_dashboard_overview_activity_row_parts( $row, $now ) : null;
		if ( null !== $parts ) {
			$rows[] = $parts;
		}
	}
	return $rows;
}

/**
 * The feed the card reads: level 2 of the activity log, a few more than it shows in case a row has no sentence.
 *
 * @return array<string,mixed> From mankai_portal_activity_feed().
 */
function mankai_dashboard_overview_activity_feed() {
	return mankai_portal_activity_feed(
		array(
			'level' => 2,
			'limit' => mankai_dashboard_overview_activity_rows() * 2,
		)
	);
}

/**
 * The card: heading with the way to the page, then the rows, or what to expect while nothing has happened.
 *
 * @param array<string,mixed> $feed From mankai_portal_activity_feed() (level 2).
 * @param int                 $now  Unix time for now (0: the clock).
 * @return string Escaped markup.
 */
function mankai_dashboard_overview_activity_card_html( array $feed, $now = 0 ) {
	$items = '';
	$shown = 0;
	foreach ( (array) ( $feed['rows'] ?? array() ) as $row ) {
		if ( $shown >= mankai_dashboard_overview_activity_rows() ) {
			break;
		}
		$item   = is_array( $row ) ? mankai_dashboard_overview_activity_row_html( $row, $now ) : '';
		$items .= $item;
		$shown += '' !== $item ? 1 : 0; // A row with no sentence prints nothing, and takes no place in the five.
	}
	$page = mankai_portal_activity_url();

	ob_start();
	mankai_dashboard_overview_card_head(
		'pulse',
		'violet',
		__( 'Activity', 'mankai-crm' ),
		$shown > 0 ? __( 'The latest from your studio', 'mankai-crm' ) : __( 'Nothing yet', 'mankai-crm' ),
		static function () use ( $page ) {
			echo '<a class="cp-ov-link" href="' . esc_url( $page ) . '">' . esc_html__( 'All activity', 'mankai-crm' );
			mankai_dashboard_overview_echo_icon( 'chevr' );
			echo '</a>';
		}
	);
	$head = (string) ob_get_clean();

	$html = '<section class="cp-ov-card cp-ov-card--activity" aria-label="' . esc_attr__( 'Activity', 'mankai-crm' ) . '">' . $head . '<div class="cp-ov-card__body">';
	if ( $shown > 0 ) {
		$html .= '<ul class="cp-act-list" role="list">' . $items . '</ul>';
	} else {
		$html .= '<div class="cp-act-empty"><span class="cp-ov-icon cp-ov-icon--violet">' . mankai_dashboard_overview_icon( 'pulse' ) . '</span><p>' . esc_html__( 'Bookings, payments and messages show up here as they happen.', 'mankai-crm' ) . '</p></div>';
	}
	return $html . '</div></section>';
}

/**
 * Print the Activity card (the Overview calls this).
 *
 * @return void
 */
function mankai_dashboard_overview_render_activity_card() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'mankai_portal_activity_feed' ) ) {
		return;
	}
	echo mankai_dashboard_overview_activity_card_html( mankai_dashboard_overview_activity_feed() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
