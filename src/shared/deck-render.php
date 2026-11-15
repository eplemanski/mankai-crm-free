<?php
/**
 * The walk-through page's markup: the frame (the root, the header with its
 * downloads, the row with the source and the range switch) and each part the
 * helpers in deck.php make. The browser-drawn page draws the same markup from
 * the same parts (assets/js/src/app/kit/deck/). Every function escapes what it
 * prints.
 *
 * Loaded by deck.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the range switch says when another range does not load.
 *
 * @return string
 */
function mankai_portal_deck_failed_text() {
	return __( "That range didn't load. Try again in a moment.", 'mankai-crm' );
}

/**
 * The answer the PHP page's range switch (assets/js/deck.js) reads, from a deck's parts.
 *
 * @param array<string,mixed> $deck From the page's deck function.
 * @return array<string,mixed> days, html, eyebrow, source, has, links.
 */
function mankai_portal_deck_range_answer( array $deck ) {
	ob_start();
	mankai_portal_deck_render_parts( (array) $deck['slides'] );
	$html  = (string) ob_get_clean();
	$down  = $deck['head']['downloads'];
	$links = array();
	foreach ( is_array( $down ) ? (array) $down['links'] : array() as $link ) {
		$links[ (string) $link['key'] ] = (string) $link['url'];
	}
	return array(
		'days'    => (int) $deck['days'],
		'html'    => $html,
		'eyebrow' => (string) $deck['head']['eyebrow'],
		'source'  => is_array( $deck['toolbar'] ) ? mankai_portal_deck_source_html( $deck['toolbar']['source'] ) : '',
		'has'     => is_array( $down ) && ! empty( $down['shown'] ),
		'links'   => $links,
	);
}

/**
 * Small stroke icon (fixed markup).
 *
 * @param string $name chevron|download|table|calendar.
 * @return string
 */
function mankai_portal_deck_icon( $name ) {
	$paths = array(
		'chevron'  => '<path d="m9 18 6-6-6-6"/>',
		'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
		'table'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M12 3v18"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * What wp_kses() keeps in deck markup built by these helpers.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_portal_deck_kses() {
	$svg = array(
		'viewbox'         => true,
		'fill'            => true,
		'stroke'          => true,
		'stroke-width'    => true,
		'stroke-linecap'  => true,
		'stroke-linejoin' => true,
		'aria-hidden'     => true,
		'focusable'       => true,
	);
	return array(
		'span' => array(
			'class'               => true,
			'data-count'          => true,
			'data-count-currency' => true,
		),
		'b'    => array(),
		'a'    => array(
			'class' => true,
			'href'  => true,
		),
		'i'    => array(
			'class'       => true,
			'aria-hidden' => true,
		),
		'p'    => array( 'class' => true ),
		'svg'  => $svg,
		'path' => array( 'd' => true ),
		'rect' => array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
		),
	);
}

/**
 * Echo markup made by these helpers (escaped piece by piece already).
 *
 * @param string $html Markup.
 * @return void
 */
function mankai_portal_deck_echo( $html ) {
	echo wp_kses( (string) $html, mankai_portal_deck_kses() );
}

/**
 * Where the numbers come from, as markup.
 *
 * @param array<string,mixed> $source From mankai_portal_deck_source().
 * @return string Escaped HTML.
 */
function mankai_portal_deck_source_html( array $source ) {
	$html = '<p class="cp-deck-toolbar__from"><i class="cp-deck-toolbar__dot" aria-hidden="true"></i>' . esc_html( (string) $source['label'] );
	if ( is_array( $source['link'] ) ) {
		$html .= ' <span aria-hidden="true">·</span> <a class="cp-deck-toolbar__link" href="' . esc_url( (string) $source['link']['url'] ) . '">' . esc_html( (string) $source['link']['text'] ) . '</a>';
	}
	$html .= '</p>';
	if ( '' !== (string) $source['sub'] ) {
		$html .= '<p class="cp-deck-toolbar__sub">' . esc_html( (string) $source['sub'] ) . '</p>';
	}
	return $html;
}

/**
 * The row's parts: the source, the switch's name, and its ranges.
 *
 * @param array<string,mixed> $source   From mankai_portal_deck_source().
 * @param array<int,string>   $ranges   Days => label.
 * @param int                 $days     Range shown.
 * @param string              $base_url Page URL the links add ?range= to.
 * @return array<string,mixed>
 */
function mankai_portal_deck_toolbar_parts( array $source, array $ranges, $days, $base_url ) {
	return array(
		'source' => $source,
		'label'  => __( 'Date range', 'mankai-crm' ),
		'ranges' => mankai_portal_deck_ranges( $ranges, $days, $base_url ),
	);
}

/**
 * Prints parts in order.
 *
 * @param array<int,array<string,mixed>> $parts Parts.
 * @return void
 */
function mankai_portal_deck_render_parts( array $parts ) {
	foreach ( $parts as $part ) {
		mankai_portal_deck_render_part( (array) $part );
	}
}

/**
 * Prints one part.
 *
 * @param array<string,mixed> $part A part from the helpers in deck.php.
 * @return void
 */
function mankai_portal_deck_render_part( array $part ) {
	$renderers = array(
		'slide'   => 'mankai_portal_deck_render_slide',
		'note'    => 'mankai_portal_deck_render_note',
		'offer'   => 'mankai_portal_deck_render_offer',
		'finale'  => 'mankai_portal_deck_render_finale',
		'h'       => 'mankai_portal_deck_render_h',
		'p'       => 'mankai_portal_deck_render_p',
		'subhead' => 'mankai_portal_deck_render_subhead',
		'chart'   => 'mankai_portal_deck_render_chart',
		'legend'  => 'mankai_portal_deck_render_legend',
		'facts'   => 'mankai_portal_deck_render_facts',
		'bars'    => 'mankai_portal_deck_render_bars',
		'flow'    => 'mankai_portal_deck_render_flow',
		'reports' => 'mankai_portal_deck_render_reports',
	);

	$type = (string) ( $part['type'] ?? '' );
	if ( isset( $renderers[ $type ] ) ) {
		call_user_func( $renderers[ $type ], $part );
	}
}

/**
 * A numbered slide and its parts.
 *
 * @param array<string,mixed> $part number, step, parts.
 * @return void
 */
function mankai_portal_deck_render_slide( array $part ) {
	echo '<section class="cp-deck-slide"><div class="cp-deck-step"><span class="cp-deck-num">' . esc_html( (string) $part['number'] ) . '</span>' . esc_html( (string) $part['step'] ) . '</div>';
	mankai_portal_deck_render_parts( (array) $part['parts'] );
	echo '</section>';
}

/**
 * A slide with just a title and a line.
 *
 * @param array<string,mixed> $part title, line.
 * @return void
 */
function mankai_portal_deck_render_note( array $part ) {
	echo '<section class="cp-deck-slide cp-deck-slide--note"><h2 class="cp-deck-h">' . esc_html( (string) $part['title'] ) . '</h2><p class="cp-deck-p">' . esc_html( (string) $part['line'] ) . '</p></section>';
}

/**
 * A slide that offers something to set up.
 *
 * @param array<string,mixed> $part From mankai_portal_deck_offer().
 * @return void
 */
function mankai_portal_deck_render_offer( array $part ) {
	echo '<section class="cp-deck-slide"><h2 class="cp-deck-h">' . esc_html( (string) $part['title'] ) . '</h2>';
	echo '<p class="cp-deck-p">' . esc_html( (string) $part['lead'] ) . '</p>';
	if ( ! empty( $part['checks'] ) ) {
		echo '<ul class="cp-wa-gets">';
		foreach ( (array) $part['checks'] as $check ) {
			echo '<li class="cp-wa-gets__item"><span class="cp-wa-gets__check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg></span>' . esc_html( (string) $check ) . '</li>';
		}
		echo '</ul>';
	}
	echo '<div class="cp-wa-actions"><a class="crm-btn crm-btn--primary" href="' . esc_url( (string) $part['button']['url'] ) . '">' . esc_html( (string) $part['button']['label'] ) . '</a>';
	if ( '' !== (string) $part['button_note'] ) {
		echo '<span class="cp-wa-actions__note">' . esc_html( (string) $part['button_note'] ) . '</span>';
	}
	echo '</div><p class="cp-wa-actions__note">' . esc_html( (string) $part['note'] ) . '</p></section>';
}

/**
 * The recap at the end.
 *
 * @param array<string,mixed> $part eyebrow, lead, bold.
 * @return void
 */
function mankai_portal_deck_render_finale( array $part ) {
	echo '<section class="cp-deck-finale"><span class="cp-deck-eyebrow">' . esc_html( (string) $part['eyebrow'] ) . '</span><p class="cp-deck-finale__line">' . esc_html( (string) $part['lead'] ) . '<b>' . esc_html( (string) $part['bold'] ) . '</b>.</p></section>';
}

/**
 * A number that counts up.
 *
 * @param array<string,string> $count From mankai_portal_deck_count().
 * @return string Escaped HTML.
 */
function mankai_portal_deck_count_html( array $count ) {
	return '<span class="cp-deck-count" data-count="' . esc_attr( (string) $count['to'] ) . '"' . ( '' !== (string) $count['currency'] ? ' data-count-currency="' . esc_attr( (string) $count['currency'] ) . '"' : '' ) . '>' . esc_html( (string) $count['text'] ) . '</span>';
}

/**
 * A headline.
 *
 * @param array<string,mixed> $part before, count (or null), after, pill (or null).
 * @return void
 */
function mankai_portal_deck_render_h( array $part ) {
	echo '<h2 class="cp-deck-h">';
	if ( is_array( $part['count'] ) ) {
		mankai_portal_deck_echo( esc_html( (string) $part['before'] ) . mankai_portal_deck_count_html( $part['count'] ) . esc_html( (string) $part['after'] ) );
	} else {
		echo esc_html( (string) $part['before'] );
	}
	if ( is_array( $part['pill'] ) ) {
		echo ' <span class="cp-deck-pill' . ( '' !== (string) $part['pill']['tone'] ? ' cp-deck-pill--' . esc_attr( (string) $part['pill']['tone'] ) : '' ) . '">' . esc_html( (string) $part['pill']['text'] ) . '</span>';
	}
	echo '</h2>';
}

/**
 * The line under a headline.
 *
 * @param array<string,mixed> $part text, link (or null).
 * @return void
 */
function mankai_portal_deck_render_p( array $part ) {
	if ( ! is_array( $part['link'] ) ) {
		echo '<p class="cp-deck-p">' . esc_html( (string) $part['text'] ) . '</p>';
		return;
	}
	mankai_portal_deck_echo( '<p class="cp-deck-p">' . esc_html( (string) $part['text'] ) . ' <a class="cp-deck-toolbar__link" href="' . esc_url( (string) $part['link']['url'] ) . '">' . esc_html( (string) $part['link']['label'] ) . '</a></p>' );
}

/**
 * A small heading inside a slide.
 *
 * @param array<string,mixed> $part text.
 * @return void
 */
function mankai_portal_deck_render_subhead( array $part ) {
	echo '<h3 class="cp-deck-subhead">' . esc_html( (string) $part['text'] ) . '</h3>';
}

/**
 * A column chart.
 *
 * @param array<string,mixed> $part aria, left, ticks, cols.
 * @return void
 */
function mankai_portal_deck_render_chart( array $part ) {
	echo '<div class="cp-deck-chart' . ( ! empty( $part['left'] ) ? ' cp-deck-chart--left' : '' ) . '" role="img" aria-label="' . esc_attr( (string) $part['aria'] ) . '">';
	echo '<div class="cp-deck-chart__y" aria-hidden="true">';
	foreach ( (array) $part['ticks'] as $tick ) {
		echo '<span class="cp-deck-chart__tick">' . esc_html( (string) $tick ) . '</span>';
	}
	echo '</div><div class="cp-deck-chart__plot"><div class="cp-deck-chart__grid" aria-hidden="true"><i class="cp-deck-chart__line"></i><i class="cp-deck-chart__line"></i><i class="cp-deck-chart__line"></i><i class="cp-deck-chart__line"></i></div>';
	foreach ( (array) $part['cols'] as $col ) {
		echo '<div class="cp-deck-chart__col">';
		$bars = array_values( (array) $col['bars'] );
		foreach ( $bars as $i => $bar ) {
			$class = 'cp-deck-bar' . ( '' !== (string) $bar['tone'] ? ' cp-deck-bar--' . $bar['tone'] : '' ) . ( ! empty( $bar['zero'] ) ? ' cp-deck-bar--zero' : '' );
			echo '<div class="' . esc_attr( $class ) . '" style="height: ' . esc_attr( (string) $bar['height'] ) . '%" title="' . esc_attr( (string) $bar['title'] ) . '">';
			if ( '' !== (string) $col['tip'] && count( $bars ) - 1 === $i ) {
				echo '<span class="cp-deck-bar__tip">' . esc_html( (string) $col['tip'] ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';
	}
	echo '</div><div class="cp-deck-chart__x" aria-hidden="true">';
	foreach ( (array) $part['cols'] as $col ) {
		echo '<span class="cp-deck-chart__label">' . esc_html( (string) $col['label'] ) . '</span>';
	}
	echo '</div></div>';
}

/**
 * The key under a chart.
 *
 * @param array<string,mixed> $part keys (tone, text).
 * @return void
 */
function mankai_portal_deck_render_legend( array $part ) {
	echo '<p class="cp-deck-legend">';
	foreach ( (array) $part['keys'] as $key ) {
		$tone = (string) $key['tone'];
		echo '<span><i class="cp-deck-legend__key' . ( '' !== $tone && 'soft' !== $tone ? ' cp-deck-legend__key--' . esc_attr( $tone ) : '' ) . '"></i>' . esc_html( (string) $key['text'] ) . '</span>';
	}
	echo '</p>';
}

/**
 * A row of big numbers.
 *
 * @param array<string,mixed> $part facts (count or null, text, label).
 * @return void
 */
function mankai_portal_deck_render_facts( array $part ) {
	echo '<div class="cp-deck-facts">';
	foreach ( (array) $part['facts'] as $fact ) {
		echo '<div class="cp-deck-fact"><b class="cp-deck-fact__value">';
		mankai_portal_deck_echo( is_array( $fact['count'] ) ? mankai_portal_deck_count_html( $fact['count'] ) : esc_html( (string) $fact['text'] ) );
		echo '</b><span class="cp-deck-fact__label">' . esc_html( (string) $fact['label'] ) . '</span></div>';
	}
	echo '</div>';
}

/**
 * A list of named bars.
 *
 * @param array<string,mixed> $part tone, rows (name, sub, pct, value).
 * @return void
 */
function mankai_portal_deck_render_bars( array $part ) {
	$tone = (string) $part['tone'];
	echo '<ul class="cp-deck-bars">';
	foreach ( (array) $part['rows'] as $row ) {
		echo '<li class="cp-deck-barrow"><span class="cp-deck-barrow__name"><b>' . esc_html( (string) $row['name'] ) . '</b>';
		if ( '' !== (string) $row['sub'] ) {
			echo '<small>' . esc_html( (string) $row['sub'] ) . '</small>';
		}
		echo '</span><span class="cp-deck-track"><i class="cp-deck-track__fill' . ( '' !== $tone ? ' cp-deck-track__fill--' . esc_attr( $tone ) : '' ) . '" style="width: ' . esc_attr( (string) (int) $row['pct'] ) . '%"></i></span>';
		echo '<span class="cp-deck-barrow__val">' . esc_html( (string) $row['value'] ) . '</span></li>';
	}
	echo '</ul>';
}

/**
 * Steps with the share that made it from one to the next.
 *
 * @param array<string,mixed> $part steps (to, text, label, arrow, win).
 * @return void
 */
function mankai_portal_deck_render_flow( array $part ) {
	echo '<div class="cp-deck-flow">';
	foreach ( (array) $part['steps'] as $step ) {
		if ( null !== $step['arrow'] ) {
			echo '<div class="cp-deck-flow__arrow">';
			if ( '' !== (string) $step['arrow'] ) {
				echo '<span>' . esc_html( (string) $step['arrow'] ) . '</span>';
			}
			mankai_portal_deck_echo( mankai_portal_deck_icon( 'chevron' ) );
			echo '</div>';
		}
		echo '<div class="cp-deck-flow__step' . ( ! empty( $step['win'] ) ? ' cp-deck-flow__step--win' : '' ) . '"><b data-count="' . esc_attr( (string) $step['to'] ) . '">' . esc_html( (string) $step['text'] ) . '</b><span>' . esc_html( (string) $step['label'] ) . '</span></div>';
	}
	echo '</div>';
}

/**
 * Report cards with their pickers and downloads.
 *
 * @param array<string,mixed> $part cards (title, desc, pick or null, links).
 * @return void
 */
function mankai_portal_deck_render_reports( array $part ) {
	echo '<div class="cp-deck-reports">';
	foreach ( (array) $part['cards'] as $card ) {
		$links = (array) $card['links'];
		echo '<div class="cp-deck-report"><h3 class="cp-deck-report__title">' . esc_html( (string) $card['title'] ) . '</h3><p class="cp-deck-report__desc">' . esc_html( (string) $card['desc'] ) . '</p>';
		if ( is_array( $card['pick'] ) ) {
			$pick = $card['pick'];
			echo '<select class="cp-deck-report__pick" aria-label="' . esc_attr( (string) $pick['label'] ) . '" data-deck-pick="' . esc_attr( implode( ' ', array_column( $links, 'id' ) ) ) . '" data-deck-param="' . esc_attr( (string) $pick['param'] ) . '">';
			foreach ( (array) $pick['options'] as $option ) {
				echo '<option value="' . esc_attr( (string) $option['value'] ) . '"' . ( ! empty( $option['selected'] ) ? " selected='selected'" : '' ) . '>' . esc_html( (string) $option['label'] ) . '</option>';
			}
			echo '</select>';
		}
		echo '<div class="cp-deck-report__actions">';
		foreach ( array_values( $links ) as $i => $link ) {
			echo '<a id="' . esc_attr( (string) $link['id'] ) . '" class="cp-deck-download' . ( $i > 0 ? ' cp-deck-download--quiet' : '' ) . '" href="' . esc_url( (string) $link['url'] ) . '">';
			mankai_portal_deck_echo( mankai_portal_deck_icon( (string) $link['icon'] ) );
			echo esc_html( (string) $link['label'] ) . '</a>';
		}
		echo '</div></div>';
	}
	echo '</div>';
}
