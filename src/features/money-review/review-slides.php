<?php
/**
 * Money review: the first slides. Each prints a headline that states the
 * finding, one line that explains it, and the picture that shows it, with the
 * shared walk-through helpers (src/shared/deck.php). Page frame: review-page.php.
 * The rest: review-slides-more.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money as the page shows it: whole units from 1,000 up or when there are no
 * cents ($450, $1,050), cents otherwise ($13.65).
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code ('' for the site's).
 * @return string
 */
function mankai_portal_money_review_money( $amount, $currency = '' ) {
	$currency = '' !== $currency ? strtoupper( $currency ) : mankai_portal_money_review_currency();
	$amount   = (float) $amount;
	if ( ( abs( $amount ) < 1000 && abs( $amount - round( $amount ) ) >= 0.005 ) || ! function_exists( 'mankai_portal_get_currency_symbol' ) ) {
		return mankai_portal_money_review_exact( $amount, $currency );
	}
	$symbol = (string) mankai_portal_get_currency_symbol( $currency );
	$space  = function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) ? ' ' : '';
	return ( $amount < 0 ? '-' : '' ) . $symbol . $space . number_format_i18n( abs( round( $amount ) ) );
}

/**
 * Money to the cent, for tables and reports.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code ('' for the site's).
 * @return string
 */
function mankai_portal_money_review_exact( $amount, $currency = '' ) {
	$currency = '' !== $currency ? strtoupper( $currency ) : mankai_portal_money_review_currency();
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( (float) $amount, $currency );
	}
	return $currency . ' ' . number_format( (float) $amount, 2 );
}

/**
 * A chart tick: "$0", "$500", "$1.5k", "$12k".
 *
 * @param float $value Tick value.
 * @return string
 */
function mankai_portal_money_review_tick( $value ) {
	$value  = (float) $value;
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( mankai_portal_money_review_currency() ) : '$';
	if ( $value >= 1000 ) {
		$k = $value / 1000;
		return $symbol . number_format_i18n( $k, floor( $k ) === $k ? 0 : 1 ) . 'k';
	}
	return $symbol . number_format_i18n( $value );
}

/**
 * "12% more than the period before." (or less, or about the same, or '').
 *
 * @param int|null $change Percent change.
 * @param int      $days   Range.
 * @return string
 */
function mankai_portal_money_review_change_line( $change, $days ) {
	if ( null === $change ) {
		return '';
	}
	if ( 0 === (int) $change ) {
		return 365 === (int) $days ? __( 'About the same as the year before.', 'mankai-crm' ) : __( 'About the same as the period before.', 'mankai-crm' );
	}
	if ( 365 === (int) $days ) {
		return $change > 0
			/* translators: %d: percent more than the year before */
			? sprintf( __( '%d%% more than the year before.', 'mankai-crm' ), abs( (int) $change ) )
			/* translators: %d: percent less than the year before */
			: sprintf( __( '%d%% less than the year before.', 'mankai-crm' ), abs( (int) $change ) );
	}
	return $change > 0
		/* translators: %d: percent more than the period before */
		? sprintf( __( '%d%% more than the period before.', 'mankai-crm' ), abs( (int) $change ) )
		/* translators: %d: percent less than the period before */
		: sprintf( __( '%d%% less than the period before.', 'mankai-crm' ), abs( (int) $change ) );
}

/**
 * The name of one step of the chart: "September", "the week of Sep 6", "Sep 14".
 *
 * @param array{start:string} $step Step.
 * @param string              $unit day|week|month.
 * @return string
 */
function mankai_portal_money_review_step_name( array $step, $unit ) {
	if ( 'month' === $unit ) {
		return mankai_portal_deck_day( $step['start'], 'F' );
	}
	if ( 'week' === $unit ) {
		/* translators: %s: first day of the week, e.g. Sep 6 */
		return sprintf( __( 'the week of %s', 'mankai-crm' ), mankai_portal_deck_day( $step['start'], 'M j' ) );
	}
	return mankai_portal_deck_day( $step['start'], 'M j' );
}

/**
 * Money in and out by day, week or month. Without $pairs, just money in.
 *
 * @param array<string,mixed> $s     Summary.
 * @param bool                $pairs Show money out beside money in.
 * @return void
 */
function mankai_portal_money_review_render_chart( array $s, $pairs ) {
	$series = (array) $s['series'];
	$unit   = (string) $s['unit'];
	$cur    = (string) $s['currency'];
	$every  = count( $series ) > 14 ? 7 : 1;
	$cols   = array();
	foreach ( array_values( $series ) as $i => $step ) {
		$when = 'month' === $unit ? mankai_portal_deck_day( $step['start'], 'F Y' ) : ( 'week' === $unit ? mankai_portal_money_review_step_name( $step, $unit ) : mankai_portal_deck_day( $step['start'], 'M j' ) );
		$bars = array(
			array(
				'value' => (float) $step['in'],
				'tone'  => 'in',
				/* translators: 1: month, week or day, 2: money in */
				'title' => sprintf( __( '%1$s: %2$s in', 'mankai-crm' ), $when, mankai_portal_money_review_exact( (float) $step['in'], $cur ) ),
			),
		);
		if ( $pairs ) {
			$bars[] = array(
				'value' => (float) $step['out'],
				'tone'  => 'out',
				/* translators: 1: month, week or day, 2: money out */
				'title' => sprintf( __( '%1$s: %2$s out', 'mankai-crm' ), $when, mankai_portal_money_review_exact( (float) $step['out'], $cur ) ),
			);
		}
		$cols[] = array(
			'label' => ( 'month' === $unit ) ? mankai_portal_deck_day( $step['start'], 'M' ) : ( 0 === $i % $every ? mankai_portal_deck_day( $step['start'], 'M j' ) : '' ),
			'bars'  => $bars,
		);
	}
	mankai_portal_deck_chart(
		$cols,
		array(
			'aria' => $pairs ? __( 'Money in and out', 'mankai-crm' ) : __( 'Money in', 'mankai-crm' ),
			'tick' => 'mankai_portal_money_review_tick',
			'left' => $every > 1,
		)
	);
	if ( $pairs ) {
		mankai_portal_deck_legend(
			array(
				'in'  => __( 'Money in', 'mankai-crm' ),
				'out' => __( 'Money out', 'mankai-crm' ),
			)
		);
	}
}

/**
 * Money in other currencies, named rather than added in ('' when there is none).
 *
 * @param array<string,float> $other Code => amount.
 * @return string
 */
function mankai_portal_money_review_other_line( array $other ) {
	$bits = array();
	foreach ( $other as $code => $amount ) {
		$bits[] = mankai_portal_money_review_exact( (float) $amount, (string) $code );
	}
	/* translators: %s: amounts in other currencies */
	return $bits ? sprintf( __( 'Also %s in other currencies, not added in here.', 'mankai-crm' ), implode( ', ', $bits ) ) : '';
}

/**
 * Slide: money in.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_in( array $s ) {
	$cur    = (string) $s['currency'];
	$in     = (float) $s['in']['total'];
	$change = $s['change'];
	mankai_portal_deck_h(
		/* translators: %s: money taken in */
		__( 'You took in %s', 'mankai-crm' ),
		mankai_portal_deck_count( $in, mankai_portal_money_review_money( $in, $cur ), $cur ),
		empty( $change ) ? null : array( ( $change > 0 ? '+' : '' ) . $change . '%', $change < 0 ? 'down' : '' )
	);
	$days = (int) $s['range']['days'];
	$avg  = 30 === $days
		/* translators: %s: average money in a week */
		? sprintf( __( "That's about %s a week.", 'mankai-crm' ), mankai_portal_money_review_money( $in / ( 30 / 7 ), $cur ) )
		/* translators: %s: average money in a month */
		: sprintf( __( "That's about %s a month.", 'mankai-crm' ), mankai_portal_money_review_money( $in / ( 365 === $days ? 12 : 3 ), $cur ) );
	$best = mankai_portal_money_review_best( (array) $s['series'] );
	$top  = '';
	if ( $best && $s['in']['count'] > 1 ) {
		$name = mankai_portal_money_review_step_name( $best, (string) $s['unit'] );
		$top  = 'month' === $s['unit']
			/* translators: %s: month name */
			? sprintf( __( '%s was your best month.', 'mankai-crm' ), $name )
			/* translators: %s: a day or "the week of Sep 6" */
			: sprintf( __( 'Your best stretch was %s.', 'mankai-crm' ), $name );
	}
	mankai_portal_deck_p( trim( $avg . ' ' . mankai_portal_money_review_change_line( $change, $days ) . ' ' . $top . ' ' . mankai_portal_money_review_other_line( (array) $s['in']['other'] ) ) );
	mankai_portal_money_review_render_chart( $s, false );

	$count   = (int) $s['in']['count'];
	$biggest = $s['biggest'];
	mankai_portal_deck_facts(
		array(
			array(
				'count' => mankai_portal_deck_count( $count, number_format_i18n( $count ) ),
				'label' => _n( 'payment', 'payments', $count, 'mankai-crm' ),
			),
			array(
				'text'  => mankai_portal_money_review_money( $count > 0 ? $in / $count : 0, $cur ),
				'label' => __( 'average payment', 'mankai-crm' ),
			),
			array(
				'text'  => mankai_portal_money_review_money( is_array( $biggest ) ? (float) $biggest['net'] : 0, $cur ),
				'label' => __( 'biggest payment', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Slide: in and out, with where the money went.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_in_out( array $s ) {
	$cur  = (string) $s['currency'];
	$in   = (float) $s['in']['total'];
	$out  = (float) $s['out']['total'];
	$kept = round( $in - $out, 2 );
	if ( $kept >= 0 ) {
		/* translators: %s: money kept after expenses */
		mankai_portal_deck_h( __( 'You kept %s after expenses', 'mankai-crm' ), mankai_portal_deck_count( $kept, mankai_portal_money_review_money( $kept, $cur ), $cur ), $in > 0 ? array( sprintf( /* translators: %d: percent of money in that was kept */ __( '%d%% kept', 'mankai-crm' ), (int) round( 100 * $kept / $in ) ), '' ) : null );
	} else {
		/* translators: %s: how much more went out than came in */
		mankai_portal_deck_h( __( 'You spent %s more than came in', 'mankai-crm' ), mankai_portal_deck_count( -$kept, mankai_portal_money_review_money( -$kept, $cur ), $cur ), array( __( 'Spent more', 'mankai-crm' ), 'red' ) );
	}
	$cats = (array) $s['categories'];
	if ( $s['out']['count'] < 1 ) {
		/* translators: %s: money in */
		$line = sprintf( __( '%s came in and no expenses are recorded for this stretch. Add them under Money › Expenses to see what you really kept.', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ) );
	} else {
		/* translators: 1: money in, 2: money out */
		$line = sprintf( __( '%1$s came in and %2$s went out.', 'mankai-crm' ), mankai_portal_money_review_money( $in, $cur ), mankai_portal_money_review_money( $out, $cur ) );
		if ( $cats ) {
			/* translators: 1: expense category, 2: amount */
			$line .= ' ' . sprintf( __( '%1$s was your biggest cost, %2$s.', 'mankai-crm' ), $cats[0]['label'], mankai_portal_money_review_money( (float) $cats[0]['total'], $cur ) );
		}
	}
	mankai_portal_deck_p( $line );
	mankai_portal_money_review_render_deduction_lines( $s );
	mankai_portal_money_review_render_chart( $s, true );
	if ( $cats && $out > 0 ) {
		$rows = array();
		foreach ( array_slice( $cats, 0, 6 ) as $cat ) {
			$rows[] = array(
				'name'  => (string) $cat['label'],
				/* translators: 1: number of expenses, 2: share of all expenses */
				'sub'   => sprintf( _n( '%1$s expense · %2$s%%', '%1$s expenses · %2$s%%', (int) $cat['count'], 'mankai-crm' ), number_format_i18n( (int) $cat['count'] ), number_format_i18n( round( 100 * (float) $cat['total'] / $out ) ) ),
				'pct'   => 100 * (float) $cat['total'] / max( 0.01, (float) $cats[0]['total'] ),
				'value' => mankai_portal_money_review_money( (float) $cat['total'], $cur ),
			);
		}
		mankai_portal_deck_bar_rows( $rows, 'red' );
	}
}

/**
 * Slide: what's selling, by session type (and prints, and everything else).
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_selling( array $s ) {
	$cur   = (string) $s['currency'];
	$types = (array) $s['types'];
	$lead  = mankai_portal_money_review_best_seller( $types );
	mankai_portal_deck_h(
		/* translators: 1: session type or "Print orders", 2: money it brought in (keep the %2$s) */
		sprintf( __( '%1$s brought in %2$s', 'mankai-crm' ), str_replace( '%', '%%', (string) $lead['label'] ), '%s' ),
		mankai_portal_deck_count( (float) $lead['total'], mankai_portal_money_review_money( (float) $lead['total'], $cur ), $cur )
	);
	mankai_portal_deck_p( mankai_portal_money_review_selling_line( $s, $lead ) );
	$top  = $types[0];
	$rows = array();
	foreach ( array_slice( $types, 0, 7 ) as $type ) {
		$sessions = (int) ( $type['sessions'] ?? 0 );
		$rows[]   = array(
			'name'  => (string) $type['label'],
			'sub'   => $sessions > 0
				/* translators: %s: number of sessions */
				? sprintf( _n( '%s session', '%s sessions', $sessions, 'mankai-crm' ), number_format_i18n( $sessions ) )
				/* translators: %s: number of payments */
				: sprintf( _n( '%s payment', '%s payments', (int) $type['count'], 'mankai-crm' ), number_format_i18n( (int) $type['count'] ) ),
			'pct'   => 100 * (float) $type['total'] / max( 0.01, (float) $top['total'] ),
			'value' => mankai_portal_money_review_money( (float) $type['total'], $cur ),
		);
	}
	mankai_portal_deck_bar_rows( $rows, 'teal' );
	$booked = (array) $s['booked'];
	mankai_portal_deck_facts(
		array(
			array(
				'count' => mankai_portal_deck_count( (int) $booked['count'], number_format_i18n( (int) $booked['count'] ) ),
				'label' => _n( 'session booked', 'sessions booked', (int) $booked['count'], 'mankai-crm' ),
			),
			array(
				'text'  => mankai_portal_money_review_money( (float) $s['per_session'], $cur ),
				'label' => __( 'average per session', 'mankai-crm' ),
			),
			array(
				'count' => mankai_portal_deck_count( (int) $booked['online'], number_format_i18n( (int) $booked['online'] ) ),
				'label' => __( 'booked online', 'mankai-crm' ),
			),
		)
	);
}

/**
 * The group to lead with: the session type that brought in the most, or the
 * biggest group of all when no payment names a session.
 *
 * @param array<int,array<string,mixed>> $types From mankai_portal_money_review_types().
 * @return array<string,mixed>
 */
function mankai_portal_money_review_best_seller( array $types ) {
	foreach ( $types as $type ) {
		if ( (int) ( $type['sessions'] ?? 0 ) > 0 ) {
			return $type;
		}
	}
	return $types[0];
}

/**
 * The line under "What's selling": how many sessions and what each averaged,
 * then which type was booked the most.
 *
 * @param array<string,mixed> $s    Summary.
 * @param array<string,mixed> $lead From mankai_portal_money_review_best_seller().
 * @return string
 */
function mankai_portal_money_review_selling_line( array $s, array $lead ) {
	$sessions = (int) ( $lead['sessions'] ?? 0 );
	if ( 1 === $sessions ) {
		$line = __( 'The most of any session type, from one session.', 'mankai-crm' );
	} elseif ( $sessions > 1 ) {
		/* translators: 1: number of sessions, 2: average money per session */
		$line = sprintf( _n( 'The most of any session type, from %1$s session (about %2$s each).', 'The most of any session type, from %1$s sessions (about %2$s each).', $sessions, 'mankai-crm' ), number_format_i18n( $sessions ), mankai_portal_money_review_money( (float) $lead['total'] / $sessions, (string) $s['currency'] ) );
	} else {
		/* translators: %s: percent of all money in */
		$line = sprintf( __( "That's %s%% of everything that came in.", 'mankai-crm' ), number_format_i18n( round( 100 * (float) $lead['total'] / max( 0.01, (float) $s['in']['total'] ) ) ) );
	}
	$most = mankai_portal_money_review_most_booked( $s );
	return '' !== $most ? $line . ' ' . $most : $line;
}

/**
 * "Mini sessions were booked the most: 12 times." ('' when nothing was booked).
 *
 * @param array<string,mixed> $s Summary.
 * @return string
 */
function mankai_portal_money_review_most_booked( array $s ) {
	$types = (array) ( $s['booked']['types'] ?? array() );
	if ( ! $types ) {
		return '';
	}
	arsort( $types );
	$name  = (string) array_key_first( $types );
	$count = (int) reset( $types );
	/* translators: 1: session type, 2: times booked */
	return $count > 1 ? sprintf( __( '%1$s was booked the most: %2$s times.', 'mankai-crm' ), $name, number_format_i18n( $count ) ) : '';
}
