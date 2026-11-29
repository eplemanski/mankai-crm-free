<?php
/**
 * The walk-through page ("deck"): a centred title with its downloads, a row
 * with where the numbers come from and the date range, then numbered slides
 * that each say one thing in plain words above the picture that shows it,
 * ending on a one-line recap. Website analytics and Money review are drawn
 * with it. Styles: assets/css/surfaces/deck.css. Script: assets/js/deck.js
 * (the range switch in place, the entrances, report pickers).
 *
 * The page is data first: each helper below makes one part (a headline, a
 * chart, a row of facts, a slide holding parts) with every word, figure and
 * measurement worked out here, and hands it to mankai_portal_deck_emit(). The
 * PHP page prints the part straight away (deck-render.php); the browser-drawn
 * page asks for the same parts (mankai_portal_deck_capture(), src/app/) and
 * draws them with the same markup, so the two never say different things.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/deck-render.php';

/**
 * A date range ending on a given day, and the stretch it is compared with: the
 * same number of days just before, or for 365 the last twelve calendar months
 * (this one included) against the same stretch a year earlier.
 *
 * @param int    $days  Days in the range (1-366); 365 means twelve calendar months.
 * @param string $today Today, Y-m-d.
 * @return array{days:int,start:string,end:string,prev_start:string,prev_end:string}
 */
function mankai_portal_deck_range_for( $days, $today ) {
	$days  = max( 1, min( 366, (int) $days ) );
	$today = (string) $today;
	$base  = strtotime( $today . ' 12:00:00' );
	if ( 365 === $days ) {
		// Twelve whole months, this one included, so the chart starts on a full month;
		// compared with the same stretch a year earlier.
		$first = strtotime( gmdate( 'Y-m-01', $base ) . ' 12:00:00 -11 months' );
		return array(
			'days'       => 365,
			'start'      => gmdate( 'Y-m-d', $first ),
			'end'        => $today,
			'prev_start' => gmdate( 'Y-m-d', strtotime( gmdate( 'Y-m-d', $first ) . ' 12:00:00 -12 months' ) ),
			'prev_end'   => gmdate( 'Y-m-d', strtotime( $today . ' 12:00:00 -12 months' ) ),
		);
	}
	return array(
		'days'       => $days,
		'start'      => gmdate( 'Y-m-d', $base - ( $days - 1 ) * DAY_IN_SECONDS ),
		'end'        => $today,
		'prev_start' => gmdate( 'Y-m-d', $base - ( 2 * $days - 1 ) * DAY_IN_SECONDS ),
		'prev_end'   => gmdate( 'Y-m-d', $base - $days * DAY_IN_SECONDS ),
	);
}

/**
 * A calendar day in words, in the site's language. It is read as a date, not a
 * moment, so it never slips a day in a timezone far from UTC.
 *
 * @param string $ymd    Y-m-d, or Y-m for a month.
 * @param string $format A date kind of mankai_portal_client_date_format() (long, short, month_name...), or one of the English
 *                       patterns the reports use (M j, F j, Y, F Y, F, M, D, l...), which is written as its kind so it follows
 *                       the language of the reader.
 * @return string
 */
function mankai_portal_deck_day( $ymd, $format ) {
	$ymd   = substr( (string) $ymd, 0, 10 );
	$ts    = strtotime( ( 7 === strlen( $ymd ) ? $ymd . '-01' : $ymd ) . ' 12:00:00 UTC' );
	$kinds = array(
		'M j'    => 'short',
		'M j, Y' => 'short_year',
		'F j'    => 'month_day',
		'F j, Y' => 'long_fixed',
		'F Y'    => 'month_year',
		'M Y'    => 'month_abbr_year',
		'D, M j' => 'weekday_short',
		'F'      => 'month_name',
		'M'      => 'month_abbr',
		'D'      => 'weekday_abbr',
		'l'      => 'weekday_name',
	);
	$named = array( 'long', 'time', 'long_weekday', 'datetime', 'short_year_at', 'time_fixed', 'day_number', 'weekday_time' );
	$kind  = $kinds[ $format ] ?? ( in_array( $format, array_merge( array_values( $kinds ), $named ), true ) ? $format : '' );
	if ( false === $ts ) {
		return '';
	}
	return '' !== $kind ? mankai_portal_client_date( $kind, $ts, new DateTimeZone( 'UTC' ) ) : (string) wp_date( $format, $ts, new DateTimeZone( 'UTC' ) );
}

/**
 * A weekday's name.
 *
 * @param int    $dow    0 (Sunday) to 6 (Saturday).
 * @param string $format l (Monday) or D (Mon).
 * @return string
 */
function mankai_portal_deck_weekday( $dow, $format = 'l' ) {
	// January 7, 2024 was a Sunday.
	return mankai_portal_deck_day( gmdate( 'Y-m-d', (int) strtotime( '2024-01-07 12:00:00 UTC' ) + ( (int) $dow % 7 ) * DAY_IN_SECONDS ), $format );
}

/**
 * Percent change from one number to another, or null when there is nothing to compare.
 *
 * @param int|float $now    This period.
 * @param int|float $before The period before.
 * @return int|null
 */
function mankai_portal_deck_change( $now, $before ) {
	$before = (float) $before;
	if ( $before <= 0 ) {
		return null;
	}
	return (int) round( 100 * ( (float) $now - $before ) / $before );
}

/**
 * The parts being collected, innermost capture last.
 *
 * @param string              $action open (start a capture), close (end it, answer its parts) or push (add a part).
 * @param array<string,mixed> $part   The part to add (push).
 * @return array<int,array<string,mixed>>|bool The parts (close), whether a capture took the part (push).
 */
function mankai_portal_deck_recorder( $action, array $part = array() ) {
	static $stack = array();
	if ( 'open' === $action ) {
		$stack[] = array();
		return true;
	}
	if ( 'close' === $action ) {
		return $stack ? (array) array_pop( $stack ) : array();
	}
	if ( ! $stack ) {
		return false;
	}
	$stack[ count( $stack ) - 1 ][] = $part;
	return true;
}

/**
 * Runs a function that makes parts and answers them instead of printing them.
 *
 * @param callable $body Makes parts (calls the helpers below).
 * @param mixed    ...$args Its arguments.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_deck_capture( $body, ...$args ) {
	mankai_portal_deck_recorder( 'open' );
	try {
		call_user_func_array( $body, $args );
	} finally {
		$parts = mankai_portal_deck_recorder( 'close' );
	}
	return is_array( $parts ) ? $parts : array();
}

/**
 * Hands one part on: to the capture that is collecting, or else printed.
 *
 * @param array<string,mixed> $part A part (its `type` says which).
 * @return void
 */
function mankai_portal_deck_emit( array $part ) {
	if ( ! mankai_portal_deck_recorder( 'push', $part ) ) {
		mankai_portal_deck_render_part( $part );
	}
}

/**
 * A number the page counts up to when its slide comes into view.
 *
 * @param float|int $value    Value.
 * @param string    $shown    The value as shown (formatted).
 * @param string    $currency ISO code when it is money ('' otherwise).
 * @return array{to:string,currency:string,text:string} `to` is the number counted to as the page writes it.
 */
function mankai_portal_deck_count( $value, $shown, $currency = '' ) {
	$num = (float) $value;
	if ( '' !== $currency ) {
		// Money counts in whole units from 1,000 up (as it's shown), in cents below.
		$raw = ( $num >= 1000 || floor( $num ) === $num ) ? (string) (int) round( $num ) : number_format( $num, 2, '.', '' );
	} else {
		$raw = is_float( $value ) && floor( $value ) !== $value ? number_format( $num, 1, '.', '' ) : (string) (int) round( $num );
	}
	return array(
		'to'       => $raw,
		'currency' => '' !== $currency ? strtoupper( (string) $currency ) : '',
		'text'     => (string) $shown,
	);
}

/**
 * A slide headline: a translated sentence with one %s for a counting number,
 * and an optional pill after it.
 *
 * @param string     $format Translated sentence, e.g. "%s people visited your site".
 * @param array|null $count  From mankai_portal_deck_count() (null when the sentence has no %s).
 * @param array|null $pill   array( text, tone ) with tone ''|down|red|gray, or null.
 * @return void
 */
function mankai_portal_deck_h( $format, $count = null, $pill = null ) {
	$before = (string) $format;
	$after  = '';
	if ( is_array( $count ) ) {
		// The sentence around its number, as sprintf() reads it (%% is one percent sign).
		$pieces = explode( "\x1A", sprintf( (string) $format, "\x1A" ), 2 );
		$before = $pieces[0];
		$after  = $pieces[1] ?? '';
	}
	mankai_portal_deck_emit(
		array(
			'type'   => 'h',
			'before' => $before,
			'count'  => is_array( $count ) ? $count : null,
			'after'  => $after,
			'pill'   => is_array( $pill ) && '' !== (string) $pill[0] ? array(
				'text' => (string) $pill[0],
				'tone' => (string) ( $pill[1] ?? '' ),
			) : null,
		)
	);
}

/**
 * The line under a headline, with an optional link after it.
 *
 * @param string     $text Text.
 * @param array|null $link array( label, url ), or null.
 * @return void
 */
function mankai_portal_deck_p( $text, $link = null ) {
	mankai_portal_deck_emit(
		array(
			'type' => 'p',
			'text' => (string) $text,
			'link' => is_array( $link ) && '' !== (string) ( $link['url'] ?? '' ) ? array(
				'label' => (string) ( $link['label'] ?? '' ),
				'url'   => (string) $link['url'],
			) : null,
		)
	);
}

/**
 * A small heading inside a slide.
 *
 * @param string $text Text.
 * @return void
 */
function mankai_portal_deck_subhead( $text ) {
	mankai_portal_deck_emit(
		array(
			'type' => 'subhead',
			'text' => (string) $text,
		)
	);
}

/**
 * A column chart. Each column holds one bar or several side by side; every
 * bar's height is worked out here against the top tick.
 *
 * @param array<int,array<string,mixed>> $cols Columns: label (x label, '' to skip), bars (array of
 *                                             value, tone ''|mid|strong|in|out, title), tip ('' or a
 *                                             short label shown over the column's last bar).
 * @param array<string,mixed>            $args aria (label for the chart), tick (callable formatting
 *                                             a y tick), left (bool: x labels start-aligned).
 * @return void
 */
function mankai_portal_deck_chart( array $cols, array $args = array() ) {
	$max = 0.0;
	foreach ( $cols as $col ) {
		foreach ( (array) $col['bars'] as $bar ) {
			$max = max( $max, (float) $bar['value'] );
		}
	}
	$step  = mankai_portal_deck_nice_step( $max / 3 );
	$top   = $step * 3;
	$tick  = is_callable( $args['tick'] ?? null ) ? $args['tick'] : 'number_format_i18n';
	$ticks = array();
	foreach ( array( 3, 2, 1, 0 ) as $k ) {
		$ticks[] = (string) call_user_func( $tick, $k * $step );
	}
	$out = array();
	foreach ( $cols as $col ) {
		$bars = array();
		foreach ( array_values( (array) $col['bars'] ) as $bar ) {
			$value  = max( 0.0, (float) $bar['value'] );
			$bars[] = array(
				'height' => (string) ( $top > 0 ? round( 100 * $value / $top, 1 ) : 0 ),
				'tone'   => (string) ( $bar['tone'] ?? '' ),
				'zero'   => $value <= 0,
				'title'  => (string) ( $bar['title'] ?? '' ),
			);
		}
		$out[] = array(
			'label' => (string) ( $col['label'] ?? '' ),
			'tip'   => (string) ( $col['tip'] ?? '' ),
			'bars'  => $bars,
		);
	}
	mankai_portal_deck_emit(
		array(
			'type'  => 'chart',
			'aria'  => (string) ( $args['aria'] ?? '' ),
			'left'  => ! empty( $args['left'] ),
			'ticks' => $ticks,
			'cols'  => $out,
		)
	);
}

/**
 * A round step for chart ticks: 1, 2, 2.5 or 5 times a power of ten.
 *
 * @param float $raw Smallest step that fits.
 * @return float
 */
function mankai_portal_deck_nice_step( $raw ) {
	$raw = (float) $raw;
	if ( $raw <= 0 ) {
		return 1.0;
	}
	$power = pow( 10, floor( log10( $raw ) ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
		if ( $m * $power >= $raw ) {
			return (float) ( $m * $power );
		}
	}
	return (float) ( 10 * $power );
}

/**
 * The key under a chart.
 *
 * @param array<string,string> $keys Tone => label.
 * @return void
 */
function mankai_portal_deck_legend( array $keys ) {
	$out = array();
	foreach ( $keys as $tone => $label ) {
		$out[] = array(
			'tone' => (string) $tone,
			'text' => (string) $label,
		);
	}
	mankai_portal_deck_emit(
		array(
			'type' => 'legend',
			'keys' => $out,
		)
	);
}

/**
 * A row of big numbers under a picture.
 *
 * @param array<int,array<string,mixed>> $facts Facts: count (from mankai_portal_deck_count()) or text, and label.
 * @return void
 */
function mankai_portal_deck_facts( array $facts ) {
	$out = array();
	foreach ( $facts as $fact ) {
		$count = isset( $fact['count'] ) && is_array( $fact['count'] ) ? $fact['count'] : null;
		$out[] = array(
			'count' => $count,
			'text'  => null !== $count ? (string) $count['text'] : (string) ( $fact['text'] ?? '' ),
			'label' => (string) $fact['label'],
		);
	}
	mankai_portal_deck_emit(
		array(
			'type'  => 'facts',
			'facts' => $out,
		)
	);
}

/**
 * A list of named bars; each bar's length is worked out here (1 to 100).
 *
 * @param array<int,array{name:string,sub:string,pct:float|int,value:string}> $rows Rows.
 * @param string                                                              $tone ''|teal|green|red|amber|violet.
 * @return void
 */
function mankai_portal_deck_bar_rows( array $rows, $tone = '' ) {
	$out = array();
	foreach ( $rows as $row ) {
		$out[] = array(
			'name'  => (string) $row['name'],
			'sub'   => (string) $row['sub'],
			'pct'   => max( 1, min( 100, (int) round( (float) $row['pct'] ) ) ),
			'value' => (string) $row['value'],
		);
	}
	mankai_portal_deck_emit(
		array(
			'type' => 'bars',
			'tone' => (string) $tone,
			'rows' => $out,
		)
	);
}

/**
 * Steps with how many made it from one to the next; the last one is the win.
 *
 * @param array<int,array{0:int,1:string}> $steps Count and label.
 * @return void
 */
function mankai_portal_deck_flow( array $steps ) {
	$steps = array_values( $steps );
	$last  = count( $steps ) - 1;
	$out   = array();
	foreach ( $steps as $i => $step ) {
		$arrow = null;
		if ( $i > 0 ) {
			$before = (int) $steps[ $i - 1 ][0];
			$ratio  = $before > 0 ? (int) $step[0] / $before : null;
			$arrow  = '';
			if ( null !== $ratio && $ratio <= 1 ) {
				$pct   = 100 * $ratio;
				$arrow = ( $pct < 10 && $pct > 0 ? number_format_i18n( $pct, 1 ) : number_format_i18n( round( $pct ) ) ) . '%';
			}
		}
		$out[] = array(
			'to'    => (string) (int) $step[0],
			'text'  => number_format_i18n( (int) $step[0] ),
			'label' => (string) $step[1],
			'arrow' => $arrow,
			'win'   => $last === $i,
		);
	}
	mankai_portal_deck_emit(
		array(
			'type'  => 'flow',
			'steps' => $out,
		)
	);
}

/**
 * Report cards: a title, a line about what's in it, an optional picker (a month,
 * a year) and its download buttons. The page keeps the buttons on the value
 * picked; the downloads start straight away.
 *
 * @param array<int,array<string,mixed>> $cards Cards: key, title, desc, links (label, url, icon) and
 *                                              pick (label, param, options value => label, selected) or null.
 * @return void
 */
function mankai_portal_deck_reports( array $cards ) {
	$out = array();
	foreach ( $cards as $card ) {
		$links = array();
		foreach ( array_values( (array) $card['links'] ) as $i => $link ) {
			$links[] = array(
				'id'    => 'cp-deck-report-' . sanitize_html_class( (string) $card['key'] ) . '-' . $i,
				'label' => (string) $link['label'],
				'url'   => (string) $link['url'],
				'icon'  => (string) $link['icon'],
			);
		}
		$pick = null;
		if ( ! empty( $card['pick'] ) ) {
			$options = array();
			foreach ( (array) $card['pick']['options'] as $value => $label ) {
				$options[] = array(
					'value'    => (string) $value,
					'label'    => (string) $label,
					'selected' => (string) $value === (string) $card['pick']['selected'],
				);
			}
			$pick = array(
				'label'   => (string) $card['pick']['label'],
				'param'   => (string) $card['pick']['param'],
				'options' => $options,
			);
		}
		$out[] = array(
			'title' => (string) $card['title'],
			'desc'  => (string) $card['desc'],
			'pick'  => $pick,
			'links' => $links,
		);
	}
	mankai_portal_deck_emit(
		array(
			'type'  => 'reports',
			'cards' => $out,
		)
	);
}

/**
 * One numbered slide: the parts its body makes, inside it.
 *
 * @param int                 $number Step number.
 * @param string              $step   Step name.
 * @param callable            $body   Makes the slide's headline, line and picture.
 * @param array<string,mixed> $data   Passed to $body.
 * @return void
 */
function mankai_portal_deck_slide( $number, $step, $body, array $data ) {
	mankai_portal_deck_emit(
		array(
			'type'   => 'slide',
			'number' => (string) $number,
			'step'   => (string) $step,
			'parts'  => mankai_portal_deck_capture( $body, $data ),
		)
	);
}

/**
 * A slide with just a title and a line (no numbers yet, or the source refused).
 *
 * @param string $title Title.
 * @param string $line  Line under it.
 * @return void
 */
function mankai_portal_deck_note( $title, $line ) {
	mankai_portal_deck_emit(
		array(
			'type'  => 'note',
			'title' => (string) $title,
			'line'  => (string) $line,
		)
	);
}

/**
 * A slide that offers something to set up: a title, a line, what it brings, a
 * button with a note beside it, and a note under it (Website analytics without Koko).
 *
 * @param array<string,mixed> $offer title, lead, checks (list of strings), button (label, url), button_note, note.
 * @return void
 */
function mankai_portal_deck_offer( array $offer ) {
	mankai_portal_deck_emit(
		array(
			'type'        => 'offer',
			'title'       => (string) $offer['title'],
			'lead'        => (string) $offer['lead'],
			'checks'      => array_map( 'strval', array_values( (array) $offer['checks'] ) ),
			'button'      => array(
				'label' => (string) $offer['button']['label'],
				'url'   => (string) $offer['button']['url'],
			),
			'button_note' => (string) $offer['button_note'],
			'note'        => (string) $offer['note'],
		)
	);
}

/**
 * The recap at the end: one sentence, its last part in bold.
 *
 * @param string $eyebrow Line above it.
 * @param string $lead    Plain part.
 * @param string $bold    Bold part.
 * @return void
 */
function mankai_portal_deck_finale( $eyebrow, $lead, $bold ) {
	mankai_portal_deck_emit(
		array(
			'type'    => 'finale',
			'eyebrow' => (string) $eyebrow,
			'lead'    => (string) $lead,
			'bold'    => (string) $bold,
		)
	);
}

/**
 * Where the numbers come from: a first line (with an optional link) and a
 * smaller line under it.
 *
 * @param string $label     First line.
 * @param string $link_text Link text ('' for none).
 * @param string $link_url  Link URL.
 * @param string $sub       Second line ('' for none).
 * @return array{label:string,link:array{text:string,url:string}|null,sub:string}
 */
function mankai_portal_deck_source( $label, $link_text = '', $link_url = '', $sub = '' ) {
	return array(
		'label' => (string) $label,
		'link'  => '' !== (string) $link_text ? array(
			'text' => (string) $link_text,
			'url'  => (string) $link_url,
		) : null,
		'sub'   => (string) $sub,
	);
}

/**
 * The range switch's links.
 *
 * @param array<int,string> $ranges   Days => label.
 * @param int               $days     Range shown.
 * @param string            $base_url Page URL the links add ?range= to.
 * @return array<int,array{days:int,label:string,url:string,on:bool}>
 */
function mankai_portal_deck_ranges( array $ranges, $days, $base_url ) {
	$out = array();
	foreach ( $ranges as $n => $label ) {
		$out[] = array(
			'days'  => (int) $n,
			'label' => (string) $label,
			'url'   => (string) add_query_arg( 'range', (int) $n, $base_url ),
			'on'    => (int) $days === (int) $n,
		);
	}
	return $out;
}
