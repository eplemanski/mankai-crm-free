<?php
/**
 * The Overview's To do card: the five things most worth doing now, as one flat list, and the way to the rest.
 *
 * One rule picks the five. The card's sources are kinds of work, in this order: Session tasks (a module plugs
 * them in through the `mankai_dashboard_overview_todo_groups` filter; the add-on checklists do), Replies, New
 * inquiries, Payments past due and Quote changes requested. Each source hands over its rows most urgent first:
 * the task that is the most late, the reply waiting longest, the newest inquiry, the most overdue payment, the
 * quote asked about longest ago. The card takes each kind's most urgent row in the kinds' order, then, while it
 * has room, each kind's next one in the same order, until it has five rows. A kind with nothing waiting is
 * skipped, so its place goes to the next row of the others.
 *
 * Under the rows, one quiet line counts what the five leave out, each kind a link to its own list. The heading
 * counts everything waiting, and its pill, "Open today's tasks", opens the Today's Tasks panel
 * (src/shell/minibrain.php). That panel goes through the same sources with the same rule, so its first five
 * are these five, its count is the heading's, and so is the badge on its button
 * (src/shell/minibrain-todo.php). What the viewer put aside there (snoozed, "Don't show again") is left out
 * here too. The sources' data is in overview-todo-sources.php.
 * Styles: assets/css/surfaces/dashboard-feed.css.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rows the card shows, and the most any one source needs to bring for it.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_card_rows() {
	return 5;
}

/**
 * The most rows of one kind Today's Tasks goes through. It is the card's whole list, so this is more than any
 * studio has waiting of one kind; a kind that did have more would still count them all and list this many.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_deck_rows() {
	return 500;
}

/**
 * The time the card measures waiting and lateness against: now (a test sets the clock through the filter).
 *
 * @return int Unix time.
 */
function mankai_dashboard_overview_todo_clock() {
	return (int) apply_filters( 'mankai_dashboard_overview_todo_now', time() );
}

/**
 * The item keys the viewer has put aside in Today's Tasks (snoozed for a while, or "Don't show again"): the
 * card and the deck leave those out, so both count the same things.
 *
 * @return string[]
 */
function mankai_dashboard_overview_todo_hidden_ids() {
	return function_exists( 'mankai_minibrain_hidden_item_ids' ) ? mankai_minibrain_hidden_item_ids() : array();
}

/**
 * The sources without the rows the viewer put aside, each source's count lower by the rows it lost.
 *
 * Pure. A row names itself with `id`; a row without one is never put aside. Only rows a source brought can
 * be left out, so the caller asks for all of them when something is put aside.
 *
 * @param array<int|string,array<string,mixed>> $groups Sources.
 * @param string[]                              $hidden Item keys put aside.
 * @return array<int|string,array<string,mixed>>
 */
function mankai_dashboard_overview_todo_without( array $groups, array $hidden ) {
	$hidden = array_flip( $hidden );
	foreach ( $groups as $key => $group ) {
		if ( ! is_array( $group ) ) {
			continue;
		}
		$rows = array_values( array_filter( (array) ( $group['rows'] ?? array() ), 'is_array' ) );
		$kept = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $row['id'], $hidden[ (string) $row['id'] ] ) ) {
				$kept[] = $row;
			}
		}
		if ( count( $kept ) < count( $rows ) ) {
			$groups[ $key ]['rows']  = $kept;
			$groups[ $key ]['count'] = max( 0, (int) ( $group['count'] ?? 0 ) - ( count( $rows ) - count( $kept ) ) );
		}
	}
	return $groups;
}

/**
 * The card's sources in the order their kinds are taken: the free ones, then whatever a module adds or reorders.
 *
 * Each source is an array: key, label, count (everything waiting in it), more_url ('' when it has no list to
 * link to) and rows, most urgent first (each: icon, tone, title, sub, pill as array( tone, text ) and url, and
 * for Today's Tasks an `id`, `entity_type`, `entity_id` and `who`, and a `button` when the row has an action of
 * its own). A module adds its source with `array( 'tasks' => array( ... ) ) + $groups` to put it first.
 *
 * Today's Tasks reads these same sources for all their rows (`$limit`), so what the card counts is what the
 * deck goes through.
 *
 * @param int $limit Rows each source brings: 0 for the card's own five.
 * @return array<string,array<string,mixed>>
 */
function mankai_dashboard_overview_todo_groups( $limit = 0 ) {
	// The studio's own to do list: the Overview is for those who manage the studio.
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	$limit  = (int) $limit > 0 ? (int) $limit : mankai_dashboard_overview_todo_card_rows();
	$hidden = mankai_dashboard_overview_todo_hidden_ids();
	// With something put aside, each source brings every row so that its count loses exactly the ones put aside.
	$limit  = $hidden ? max( $limit, mankai_dashboard_overview_todo_deck_rows() ) : $limit;
	$groups = array();
	foreach ( array(
		'outcomes'      => 'mankai_dashboard_overview_todo_outcomes',
		'replies'       => 'mankai_dashboard_overview_todo_replies',
		'inquiries'     => 'mankai_dashboard_overview_todo_inquiries',
		'prep'          => 'mankai_dashboard_overview_todo_prep',
		'payments'      => 'mankai_dashboard_overview_todo_payments',
		'offers'        => 'mankai_dashboard_overview_todo_offers',
		'quotes'        => 'mankai_dashboard_overview_todo_quotes',
		'gallery'       => 'mankai_dashboard_overview_todo_galleries',
		'quote_waiting' => 'mankai_dashboard_overview_todo_quote_waiting',
		'lead_cold'     => 'mankai_dashboard_overview_todo_lead_cold',
	) as $key => $source ) {
		$group = function_exists( $source ) ? (array) call_user_func( $source, $limit ) : array();
		if ( ! empty( $group['count'] ) ) {
			$groups[ $key ] = $group + array( 'key' => $key );
		}
	}
	/**
	 * Filters the Overview To do card's sources.
	 *
	 * @param array<string,array<string,mixed>> $groups Sources keyed by name, in the order their kinds are taken.
	 * @param int                               $limit  Rows each source is asked for.
	 */
	$filtered = apply_filters( 'mankai_dashboard_overview_todo_groups', $groups, $limit );
	$groups   = mankai_dashboard_overview_todo_order( is_array( $filtered ) ? $filtered : $groups );
	return $hidden ? mankai_dashboard_overview_todo_without( $groups, $hidden ) : $groups;
}

/**
 * The order the kinds are taken in, whoever added them: sessions to report first, then session tasks, replies, new
 * inquiries, sessions to prepare, payments (and the offer to automate them), quote changes, galleries, quotes that
 * wait and leads going cold. A kind a module adds that is not named here follows these, in the order it came.
 *
 * Pure.
 *
 * @param array<int|string,array<string,mixed>> $groups Sources, in any order.
 * @return array<int|string,array<string,mixed>>
 */
function mankai_dashboard_overview_todo_order( array $groups ) {
	$ordered = array();
	foreach ( array( 'outcomes', 'tasks', 'replies', 'inquiries', 'prep', 'payments', 'offers', 'quotes', 'gallery', 'quote_waiting', 'lead_cold' ) as $key ) {
		if ( isset( $groups[ $key ] ) ) {
			$ordered[ $key ] = $groups[ $key ];
			unset( $groups[ $key ] );
		}
	}
	return $ordered + $groups;
}

/**
 * How many things are waiting across the sources: the number in the card's heading, in Today's Tasks' header and
 * on its badges.
 *
 * @param array<int|string,array<string,mixed>> $groups Sources from mankai_dashboard_overview_todo_groups().
 * @return int
 */
function mankai_dashboard_overview_todo_waiting( array $groups ) {
	$waiting = 0;
	foreach ( $groups as $group ) {
		$waiting += is_array( $group ) ? max( 0, (int) ( $group['count'] ?? 0 ) ) : 0;
	}
	return $waiting;
}

/**
 * Choose the card's rows from its sources, and count what they leave out.
 *
 * Pure. Round one takes each kind's first row in the kinds' order, round two each kind's second, and so on,
 * until $cap rows are chosen or no kind has another. The rows keep that order. `left` lists, in the kinds' order,
 * every kind that still has something waiting beyond the rows it gave, with how many and the list that holds them.
 *
 * @param array<int|string,array<string,mixed>> $groups Sources from mankai_dashboard_overview_todo_groups().
 * @param int                                   $cap    Rows the card shows.
 * @return array{rows:array<int,array<string,mixed>>,left:array<int,array<string,mixed>>,waiting:int}
 */
function mankai_dashboard_overview_todo_pick( array $groups, $cap = 5 ) {
	$kinds = array();
	foreach ( $groups as $key => $group ) {
		$count = is_array( $group ) ? max( 0, (int) ( $group['count'] ?? 0 ) ) : 0;
		if ( $count < 1 ) {
			continue;
		}
		$kinds[] = array(
			'key'      => (string) ( $group['key'] ?? $key ),
			'label'    => (string) ( $group['label'] ?? '' ),
			'count'    => $count,
			'more_url' => (string) ( $group['more_url'] ?? '' ),
			'rows'     => array_values( array_filter( (array) ( $group['rows'] ?? array() ), 'is_array' ) ),
			'taken'    => 0,
		);
	}

	$rows = array();
	$room = max( 1, (int) $cap );
	for ( $round = 0; $room > 0; $round++ ) {
		$found = false;
		foreach ( $kinds as $i => $kind ) {
			if ( $room < 1 ) {
				break;
			}
			if ( isset( $kind['rows'][ $round ] ) ) {
				$rows[] = $kind['rows'][ $round ];
				++$kinds[ $i ]['taken'];
				--$room;
				$found = true;
			}
		}
		if ( ! $found ) {
			break;
		}
	}

	$left = array();
	foreach ( $kinds as $kind ) {
		if ( $kind['count'] > $kind['taken'] ) {
			$left[] = array(
				'key'      => $kind['key'],
				'label'    => $kind['label'],
				'more'     => $kind['count'] - $kind['taken'],
				'more_url' => $kind['more_url'],
			);
		}
	}
	return array(
		'rows'    => $rows,
		'left'    => $left,
		'waiting' => mankai_dashboard_overview_todo_waiting( $groups ),
	);
}

/**
 * One row: a solid circle with its icon, what it is, a muted line under it, a pill, a chevron. The whole row is
 * the link.
 *
 * @param array<string,mixed> $row Row (see mankai_dashboard_overview_todo_groups()).
 * @return string Escaped markup.
 */
function mankai_dashboard_overview_todo_row_html( array $row ) {
	$row   = mankai_dashboard_overview_todo_row_parts( $row );
	$html  = '<li class="cp-ov-todo__item"><a class="cp-ov-todo__row" href="' . esc_url( $row['url'] ) . '">';
	$html .= '<span class="cp-ov-icon cp-ov-icon--sm cp-ov-icon--' . esc_attr( $row['tone'] ) . '">' . mankai_dashboard_overview_icon( $row['icon'] ) . '</span>';
	$html .= '<span class="cp-ov-todo__main"><span class="cp-ov-todo__title">' . esc_html( $row['title'] ) . '</span>';
	$html .= '' !== $row['sub'] ? '<span class="cp-ov-todo__sub">' . esc_html( $row['sub'] ) . '</span>' : '';
	$html .= '</span>';
	if ( null !== $row['pill'] ) {
		$html .= '<span class="cp-ov-pill' . ( '' !== $row['pill']['tone'] ? ' cp-ov-pill--' . esc_attr( $row['pill']['tone'] ) : '' ) . '">' . esc_html( $row['pill']['text'] ) . '</span>';
	}
	return $html . mankai_dashboard_overview_icon( 'chevr' ) . '</a></li>';
}

/**
 * What one row shows: its icon key, the circle's colour (blue for a colour the card has no class for), what it is,
 * the line under it, its pill (its colour, '' for the plain pill, and its words; null without words) and where it
 * leads.
 *
 * @param array<string,mixed> $row Row (see mankai_dashboard_overview_todo_groups()).
 * @return array{icon:string,tone:string,title:string,sub:string,pill:array{tone:string,text:string}|null,url:string}
 */
function mankai_dashboard_overview_todo_row_parts( array $row ) {
	$tones = array( 'blue', 'green', 'amber', 'violet', 'rose', 'teal', 'slate', 'red' );
	$pills = array( 'green', 'red', 'amber', 'blue', 'violet' );
	$pill  = isset( $row['pill'] ) && is_array( $row['pill'] ) && '' !== (string) ( $row['pill'][1] ?? '' ) ? $row['pill'] : array();
	return array(
		'icon'  => (string) ( $row['icon'] ?? 'check' ),
		'tone'  => in_array( (string) ( $row['tone'] ?? '' ), $tones, true ) ? (string) $row['tone'] : 'blue',
		'title' => (string) ( $row['title'] ?? '' ),
		'sub'   => (string) ( $row['sub'] ?? '' ),
		'pill'  => $pill ? array(
			'tone' => in_array( (string) $pill[0], $pills, true ) ? (string) $pill[0] : '',
			'text' => (string) $pill[1],
		) : null,
		'url'   => (string) ( $row['url'] ?? '' ),
	);
}

/**
 * What is left of one kind, in words: "24 inquiries", "36 payments past due".
 *
 * @param string $key   Source key.
 * @param string $label The source's heading (said in lower case for a kind this file has no words for).
 * @param int    $more  How many.
 * @return string Plain text.
 */
function mankai_dashboard_overview_todo_left_text( $key, $label, $more ) {
	$more = (int) $more;
	switch ( $key ) {
		case 'tasks':
			/* translators: %d: session tasks that are late or due today that the card does not list */
			return sprintf( _n( '%d session task', '%d session tasks', $more, 'mankai-crm' ), $more );
		case 'replies':
			/* translators: %d: replies waiting that the card does not list */
			return sprintf( _n( '%d reply', '%d replies', $more, 'mankai-crm' ), $more );
		case 'inquiries':
			/* translators: %d: new inquiries waiting that the card does not list */
			return sprintf( _n( '%d inquiry', '%d inquiries', $more, 'mankai-crm' ), $more );
		case 'payments':
			/* translators: %d: payments past due that the card does not list */
			return sprintf( _n( '%d payment past due', '%d payments past due', $more, 'mankai-crm' ), $more );
		case 'quotes':
			/* translators: %d: quotes with changes requested that the card does not list */
			return sprintf( _n( '%d quote with changes requested', '%d quotes with changes requested', $more, 'mankai-crm' ), $more );
		case 'outcomes':
			/* translators: %d: sessions that are over and still marked Booked that the card does not list */
			return sprintf( _n( '%d session to report', '%d sessions to report', $more, 'mankai-crm' ), $more );
		case 'prep':
			/* translators: %d: upcoming sessions that lack something, that the card does not list */
			return sprintf( _n( '%d session to prepare', '%d sessions to prepare', $more, 'mankai-crm' ), $more );
		case 'gallery':
			/* translators: %d: galleries to create, deliver or extend that the card does not list */
			return sprintf( _n( '%d gallery', '%d galleries', $more, 'mankai-crm' ), $more );
		case 'quote_waiting':
			/* translators: %d: quotes the client has not answered that the card does not list */
			return sprintf( _n( '%d quote waiting', '%d quotes waiting', $more, 'mankai-crm' ), $more );
		case 'lead_cold':
			/* translators: %d: leads gone quiet that the card does not list */
			return sprintf( _n( '%d lead gone quiet', '%d leads gone quiet', $more, 'mankai-crm' ), $more );
		case 'offers':
			return __( 'a suggestion', 'mankai-crm' );
	}
	return number_format_i18n( $more ) . ' ' . strtolower( $label );
}

/**
 * The line under the rows: what the five leave out, each kind a link to its own list (plain text when it has none).
 *
 * @param array<int,array<string,mixed>> $left From mankai_dashboard_overview_todo_pick().
 * @return string Escaped markup; '' when the rows show everything.
 */
function mankai_dashboard_overview_todo_also_html( array $left ) {
	$parts = array();
	foreach ( mankai_dashboard_overview_todo_left_parts( $left ) as $kind ) {
		$parts[] = '' !== $kind['url'] ? '<a href="' . esc_url( $kind['url'] ) . '">' . esc_html( $kind['text'] ) . '</a>' : '<span>' . esc_html( $kind['text'] ) . '</span>';
	}
	if ( ! $parts ) {
		return '';
	}
	return '<p class="cp-ov-todo__also">' . esc_html__( 'Also waiting:', 'mankai-crm' ) . ' ' . implode( ' <span aria-hidden="true">·</span> ', $parts ) . '</p>';
}

/**
 * What the five rows leave out, as data: each kind in words and the list that holds it ('' when it has none).
 *
 * @param array<int,array<string,mixed>> $left From mankai_dashboard_overview_todo_pick().
 * @return array<int,array{text:string,url:string}>
 */
function mankai_dashboard_overview_todo_left_parts( array $left ) {
	$out = array();
	foreach ( $left as $kind ) {
		$out[] = array(
			'text' => (string) mankai_dashboard_overview_todo_left_text( (string) $kind['key'], (string) $kind['label'], (int) $kind['more'] ),
			'url'  => (string) $kind['more_url'],
		);
	}
	return $out;
}

/**
 * The line under the card's title: how much is waiting.
 *
 * @param int $waiting From mankai_dashboard_overview_todo_waiting().
 * @return string
 */
function mankai_dashboard_overview_todo_desc( $waiting ) {
	$waiting = (int) $waiting;
	/* translators: %d: things waiting on the studio */
	return $waiting > 0 ? sprintf( _n( '%d waiting on you', '%d waiting on you', $waiting, 'mankai-crm' ), $waiting ) : __( 'Nothing waiting on you', 'mankai-crm' );
}

/**
 * The card: heading with how much is waiting and, top right like the other cards' pills, the way into Today's
 * Tasks (the shell's script opens that panel for anything marked data-minibrain-open), then the rows (or the all
 * caught up message) and the line about the rest.
 *
 * @param array<string,mixed>|null $picked From mankai_dashboard_overview_todo_pick(); null builds it.
 * @return string Escaped markup.
 */
function mankai_dashboard_overview_todo_card_html( $picked = null ) {
	if ( null === $picked ) {
		$picked = mankai_dashboard_overview_todo_pick( mankai_dashboard_overview_todo_groups(), mankai_dashboard_overview_todo_card_rows() );
	}
	$desc = mankai_dashboard_overview_todo_desc( (int) $picked['waiting'] );

	ob_start();
	mankai_dashboard_overview_card_head(
		'check',
		'green',
		__( 'To do', 'mankai-crm' ),
		$desc,
		static function () {
			echo '<button type="button" class="cp-ov-link" data-minibrain-open aria-haspopup="dialog">' . esc_html__( "Open today's tasks", 'mankai-crm' );
			mankai_dashboard_overview_echo_icon( 'chevr' );
			echo '</button>';
		}
	);
	$head = (string) ob_get_clean();

	$html = '<section class="cp-ov-card cp-ov-card--todo" aria-label="' . esc_attr__( 'To do', 'mankai-crm' ) . '">' . $head . '<div class="cp-ov-card__body">';
	if ( $picked['rows'] ) {
		$html .= '<ul class="cp-ov-todo__list" role="list">';
		foreach ( $picked['rows'] as $row ) {
			$html .= mankai_dashboard_overview_todo_row_html( (array) $row );
		}
		$html .= '</ul>';
	} else {
		$html .= '<div class="cp-ov-todo__empty"><span class="cp-ov-icon cp-ov-icon--green">' . mankai_dashboard_overview_icon( 'check', 2.5 ) . '</span><p>' . esc_html__( "You're all caught up.", 'mankai-crm' ) . '</p></div>';
	}
	return $html . mankai_dashboard_overview_todo_also_html( (array) $picked['left'] ) . '</div></section>';
}

/**
 * Print the To do card.
 *
 * @return void
 */
function mankai_dashboard_overview_render_todo() {
	echo mankai_dashboard_overview_todo_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
