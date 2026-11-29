<?php
/**
 * The `dashboard` resource's shapes: each names every field a card sends (tests/AppDashboardTest.php fixes the keys).
 * They take the data functions' results (src/features/dashboard/, website-analytics/overview-card.php), never markup,
 * except the Activity sentence, which travels as server-made markup through mankai_app_html().
 *
 * Read with ./dashboard.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Words as the PHP card shows them: its esc_html() prints an entity already in the text (a post title's &#8211;)
 * as the character, so the text is sent with entities read. Addresses, markup, raw values and the nonce are left as
 * they are.
 *
 * @param mixed $value A card's data.
 * @return mixed
 */
function mankai_app_dashboard_words( $value ) {
	if ( is_string( $value ) ) {
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $value as $key => $item ) {
		if ( ! is_string( $key ) || ! preg_match( '/(^|_)(url|href|img|html|raw|nonce|currency|values)$/', $key ) ) {
			$value[ $key ] = mankai_app_dashboard_words( $item );
		}
	}
	return $value;
}

/**
 * A note an add-on adds under the greeting (the note's parts, as the add-on makes them), or null.
 *
 * @param array<string,mixed>|null $card The note's parts.
 * @return array{class:string,classes:array{text:string,actions:string,cta:string,dismiss:string},text:string,cta:array{label:string,url:string,external:bool}|null,dismiss:array{url:string,label:string,aria:string}|null}|null
 */
function mankai_app_shape_dashboard_notice( $card ) {
	if ( ! is_array( $card ) ) {
		return null;
	}
	return array(
		'class'   => (string) $card['class'],
		'classes' => array(
			'text'    => (string) ( $card['classes']['text'] ?? '' ),
			'actions' => (string) ( $card['classes']['actions'] ?? '' ),
			'cta'     => (string) ( $card['classes']['cta'] ?? '' ),
			'dismiss' => (string) ( $card['classes']['dismiss'] ?? '' ),
		),
		'text'    => (string) $card['text'],
		'cta'     => is_array( $card['cta'] ?? null ) ? array(
			'label'    => (string) $card['cta']['label'],
			'url'      => mankai_app_url( (string) $card['cta']['url'] ),
			'external' => (bool) $card['cta']['external'],
		) : null,
		'dismiss' => is_array( $card['dismiss'] ?? null ) ? array(
			'url'   => mankai_app_url( (string) $card['dismiss']['url'] ),
			'label' => (string) $card['dismiss']['label'],
			'aria'  => (string) $card['dismiss']['aria'],
		) : null,
	);
}

/**
 * The Golden hour note at the bottom of Coming up (src/features/calendar/location-services-notice.php) while it is
 * due, as the row's data: its icon, title, line and its two buttons (the settings one is left out before the staff
 * shell has an address for it). Null when it is not due.
 *
 * @return array{id:string,icon:string,title:string,desc:string,actions:array<int,array{label:string,url:string,variant:string}>}|null
 */
function mankai_app_shape_dashboard_golden_hour_note() {
	$note = function_exists( 'mankai_cal_location_notice_parts' ) ? mankai_cal_location_notice_parts() : null;
	if ( ! is_array( $note ) ) {
		return null;
	}
	$actions = array();
	if ( '' !== (string) $note['settings_url'] ) {
		$actions[] = array(
			'label'   => (string) $note['settings_label'],
			'url'     => mankai_app_url( (string) $note['settings_url'] ),
			'variant' => 'primary',
		);
	}
	$actions[] = array(
		'label'   => (string) $note['dismiss_label'],
		'url'     => mankai_app_url( (string) $note['dismiss_url'] ),
		'variant' => 'ghost',
	);
	return array(
		'id'      => 'cp-ov-golden-hour',
		'icon'    => 'sun',
		'title'   => (string) $note['title'],
		'desc'    => (string) $note['desc'],
		'actions' => $actions,
	);
}

/**
 * The lines under the greeting, in the order the page prints them on its hook mankai_dashboard_overview_notes:
 * whatever an add-on adds through the filter `mankai_app_dashboard_notes` (a note's parts as { kind: 'note', card }).
 * The Golden hour note is not here: it is the last row of Coming up (mankai_app_shape_dashboard_golden_hour_note()).
 *
 * @return array<int,array<string,mixed>> Each { kind: 'note', … }.
 */
function mankai_app_dashboard_notes() {
	$notes = array();
	/**
	 * Filters the lines under the Overview's greeting the browser-drawn page draws. A module adds what it prints on
	 * mankai_dashboard_overview_notes, as data: { kind: 'note', card: the note's parts }.
	 *
	 * @param array<int,array<string,mixed>> $notes The lines so far.
	 */
	$added = (array) apply_filters( 'mankai_app_dashboard_notes', array() );
	foreach ( $added as $item ) {
		if ( is_array( $item ) && 'note' === ( $item['kind'] ?? '' ) ) {
			$card = mankai_app_shape_dashboard_notice( $item['card'] ?? null );
			if ( null !== $card ) {
				$notes[] = array( 'kind' => 'note' ) + $card;
			}
		}
	}
	return $notes;
}

/**
 * One day of Coming up: the calendar day, its words (weekday, day number, label in a sentence, name in the head, date)
 * and its count (as a number to decide with, and in words), whether it shows first, the line it shows with nothing
 * booked and the "N more" line ('' when its sessions fit).
 *
 * @param array<string,mixed> $day From mankai_dashboard_overview_coming_up().
 * @return array{ymd:string,dow:string,day:string,label:string,name:string,date:string,count:int,count_text:string,on:bool,empty:string,more:string}
 */
function mankai_app_shape_dashboard_day( array $day ) {
	return array(
		'ymd'        => (string) $day['ymd'],
		'dow'        => (string) $day['dow'],
		'day'        => (string) $day['day'],
		'label'      => (string) $day['label'],
		'name'       => (string) $day['name'],
		'date'       => (string) $day['date'],
		'count'      => (int) $day['n'],
		'count_text' => (string) $day['count'],
		'on'         => (bool) $day['on'],
		'empty'      => (string) $day['empty'],
		'more'       => (string) $day['more'],
	);
}

/**
 * One session of Coming up (mankai_dashboard_overview_session_row_parts() with hidden and next).
 *
 * @param array<string,mixed> $row The row.
 * @return array{id:int,day:string,url:string,clock:string,ampm:string,title:string,length:string,place:string,golden:bool,ready:array<int,array{done:bool,label:string}>,pill:array{tone:string,text:string}|null,hidden:bool,next:bool}
 */
function mankai_app_shape_dashboard_session( array $row ) {
	$ready = array();
	foreach ( (array) $row['ready'] as $chip ) {
		$ready[] = array(
			'done'  => ! empty( $chip['done'] ),
			'label' => (string) ( $chip['label'] ?? '' ),
		);
	}
	return array(
		'id'     => (int) $row['id'],
		'day'    => (string) $row['day'],
		'url'    => mankai_app_url( (string) $row['url'] ),
		'clock'  => (string) $row['clock'],
		'ampm'   => (string) $row['ampm'],
		'title'  => (string) $row['title'],
		'length' => (string) $row['length'],
		'place'  => (string) $row['place'],
		'golden' => (bool) $row['golden'],
		'ready'  => $ready,
		'pill'   => mankai_app_shape_dashboard_pill( $row['pill'] ),
		'hidden' => (bool) $row['hidden'],
		'next'   => (bool) $row['next'],
	);
}

/**
 * A pill: its colour class suffix ('' for the plain one) and its words, or null.
 *
 * @param mixed $pill { tone, text } or null.
 * @return array{tone:string,text:string}|null
 */
function mankai_app_shape_dashboard_pill( $pill ) {
	return is_array( $pill ) ? array(
		'tone' => (string) $pill['tone'],
		'text' => (string) $pill['text'],
	) : null;
}

/**
 * One To do row (mankai_dashboard_overview_todo_row_parts()): what the card shows of it, nothing of the deck's.
 *
 * @param array<string,mixed> $row The row's parts.
 * @return array{icon:string,tone:string,title:string,sub:string,pill:array{tone:string,text:string}|null,url:string}
 */
function mankai_app_shape_dashboard_todo_row( array $row ) {
	return array(
		'icon'  => (string) $row['icon'],
		'tone'  => (string) $row['tone'],
		'title' => (string) $row['title'],
		'sub'   => (string) $row['sub'],
		'pill'  => mankai_app_shape_dashboard_pill( $row['pill'] ),
		'url'   => mankai_app_url( (string) $row['url'] ),
	);
}

/**
 * One month of the Money chart: its name, whether it is this month, its income and expenses as money (text: the
 * amount on top of its bar, '' for nothing), the values the PHP page's columns carry, and its bars' heights for each
 * range (in percent of that range's tallest).
 *
 * @param array<string,mixed>            $col      From mankai_dashboard_overview_money_chart().
 * @param string                         $currency The charted currency.
 * @param array<int,array<string,mixed>> $columns  Every column, for each range's tallest.
 * @return array<string,mixed>
 */
function mankai_app_shape_dashboard_money_column( array $col, $currency, array $columns ) {
	$bars = array();
	foreach ( array_keys( mankai_dashboard_overview_money_ranges() ) as $months ) {
		$max                      = mankai_dashboard_overview_money_max( $columns, (int) $months );
		$bars[ (string) $months ] = array(
			'in'  => mankai_dashboard_overview_money_bar_pct( (float) $col['income'], $max ),
			'out' => mankai_dashboard_overview_money_bar_pct( (float) $col['expense'], $max ),
		);
	}
	$in  = mankai_app_money( (float) $col['income'], (string) $currency );
	$out = mankai_app_money( (float) $col['expense'], (string) $currency );
	return array(
		'month'   => (string) $col['month'],
		'now'     => (bool) $col['now'],
		'income'  => array( 'text' => (string) $col['in_label'] ) + $in,
		'expense' => array( 'text' => (string) $col['out_label'] ) + $out,
		'values'  => array(
			'income'  => (string) $col['income'],
			'expense' => (string) $col['expense'],
		),
		'bars'    => (object) $bars,
	);
}

/**
 * The Website card (mankai_portal_analytics_overview_card()).
 *
 * @param array<string,mixed> $card The card.
 * @return array{mode:string,page_url:string,body:string,koko_url:string,numbers:array<string,mixed>|null,install:array<string,mixed>|null}
 */
function mankai_app_shape_dashboard_website( array $card ) {
	$numbers = is_array( $card['numbers'] ?? null ) ? $card['numbers'] : null;
	$install = is_array( $card['install'] ?? null ) ? $card['install'] : null;
	return array(
		'mode'     => (string) ( $card['mode'] ?? 'hidden' ),
		'page_url' => mankai_app_url( (string) ( $card['page_url'] ?? '' ) ),
		'body'     => (string) ( $card['body'] ?? '' ),
		'koko_url' => mankai_app_url( (string) ( $card['koko_url'] ?? '' ) ),
		'numbers'  => null === $numbers ? null : array(
			'visitors' => (string) $numbers['visitors'],
			'change'   => mankai_app_shape_dashboard_pill( $numbers['change'] ),
			'sub'      => (string) $numbers['sub'],
			'spark'    => array_map(
				static function ( $bar ) {
					return array(
						'pct' => (int) $bar['pct'],
						'now' => (bool) $bar['now'],
					);
				},
				(array) $numbers['spark']
			),
			'funnel'   => array_map(
				static function ( $step ) {
					return array(
						'count' => (string) $step['count'],
						'word'  => (string) $step['word'],
					);
				},
				(array) $numbers['funnel']
			),
			'sources'  => array_map(
				static function ( $source ) {
					return array(
						'label' => (string) $source['label'],
						'width' => (int) $source['width'],
						'value' => (string) $source['value'],
					);
				},
				(array) $numbers['sources']
			),
		),
		'install'  => null === $install ? null : array(
			'hide_url' => mankai_app_url( (string) $install['hide_url'] ),
			'lead'     => (string) $install['lead'],
			'benefits' => array_values( array_map( 'strval', (array) $install['benefits'] ) ),
			'cta'      => array(
				'label' => (string) $install['cta']['label'],
				'url'   => mankai_app_url( (string) $install['cta']['url'] ),
			),
			'free'     => (string) $install['free'],
			'note'     => (string) $install['note'],
		),
	);
}

/**
 * One Activity row (mankai_dashboard_overview_activity_row_parts()): its colour, icon and record, when (a relative
 * moment: raw ISO 8601, text how long ago, full the moment in words) and the sentence (server-made markup with the
 * person in bold, and as text).
 *
 * @param array<string,string> $row The row's parts.
 * @return array{tone:string,icon:string,url:string,when:array{raw:string,text:string,full:string,relative:bool},what:array{html:string,text:string}}
 */
function mankai_app_shape_dashboard_activity_row( array $row ) {
	return array(
		'tone' => (string) $row['tone'],
		'icon' => (string) $row['icon'],
		'url'  => mankai_app_url( (string) $row['url'] ),
		'when' => array(
			'raw'      => (string) $row['iso'],
			'text'     => (string) $row['ago'],
			'full'     => (string) $row['full'],
			'relative' => true,
		),
		'what' => array(
			'html' => mankai_app_html( (string) $row['html'] ),
			'text' => mankai_app_html_text( (string) $row['html'] ),
		),
	);
}

/**
 * One quick action (mankai_dashboard_overview_quick_action_parts()).
 *
 * @param array<string,mixed> $action The action's parts.
 * @return array{id:string,label:string,url:string,icon:string,tone:string,attr:array{name:string,value:string}|null}
 */
function mankai_app_shape_dashboard_action( array $action ) {
	return array(
		'id'    => (string) $action['id'],
		'label' => (string) $action['label'],
		'url'   => mankai_app_url( (string) $action['url'] ),
		'icon'  => (string) $action['icon'],
		'tone'  => (string) $action['tone'],
		'attr'  => is_array( $action['attr'] ) ? array(
			'name'  => (string) $action['attr']['name'],
			'value' => (string) $action['attr']['value'],
		) : null,
	);
}

/**
 * The payment reminders offer (mankai_portal_pay_reminders_quick_action_parts()): its words and the form it posts.
 *
 * @param array<string,string> $offer The offer.
 * @return array{title:string,desc:string,action_url:string,action:string,nonce:string,button:string,aria:string}
 */
function mankai_app_shape_dashboard_reminder( array $offer ) {
	return array(
		'title'      => (string) $offer['title'],
		'desc'       => (string) $offer['desc'],
		'action_url' => mankai_app_url( (string) $offer['action_url'] ),
		'action'     => (string) $offer['action'],
		'nonce'      => (string) $offer['nonce'],
		'button'     => (string) $offer['button'],
		'aria'       => (string) $offer['aria'],
	);
}
