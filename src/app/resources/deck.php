<?php
/**
 * The walk-through page (src/shared/deck.php) as an answer: the shape Money review and Website analytics send their
 * deck in. Every part arrives with its words, figures and measurements already worked out by the deck's helpers
 * (a headline's counting number and its text, a chart's ticks and bar heights, bar lengths, the flow's shares), so
 * the browser draws and never adds, averages or rounds. Addresses are sent as the value an `href` holds.
 *
 * Read by resources/money-review.php and resources/website-analytics.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The keys each part type sends (the deck's helpers name the fields inside them).
 *
 * @return array<string,string[]> Type => keys.
 */
function mankai_app_deck_part_keys() {
	return array(
		'slide'   => array( 'number', 'step', 'parts' ),
		'note'    => array( 'title', 'line' ),
		'offer'   => array( 'title', 'lead', 'checks', 'button', 'button_note', 'note' ),
		'finale'  => array( 'eyebrow', 'lead', 'bold' ),
		'h'       => array( 'before', 'count', 'after', 'pill' ),
		'p'       => array( 'text', 'link' ),
		'subhead' => array( 'text' ),
		'chart'   => array( 'aria', 'left', 'ticks', 'cols' ),
		'legend'  => array( 'keys' ),
		'facts'   => array( 'facts' ),
		'bars'    => array( 'tone', 'rows' ),
		'flow'    => array( 'steps' ),
		'reports' => array( 'cards' ),
	);
}

/**
 * A whole deck: the header, the row above the slides, and the slides.
 *
 * @param array<string,mixed> $deck From mankai_portal_money_review_deck() or mankai_portal_analytics_deck().
 * @return array<string,mixed>
 */
function mankai_app_shape_deck( array $deck ) {
	$head      = (array) $deck['head'];
	$downloads = null;
	if ( is_array( $head['downloads'] ) ) {
		$links = array();
		foreach ( (array) $head['downloads']['links'] as $link ) {
			$links[] = array(
				'key'   => (string) $link['key'],
				'label' => (string) $link['label'],
				'url'   => mankai_app_url( (string) $link['url'] ),
				'icon'  => (string) $link['icon'],
			);
		}
		$downloads = array(
			'shown' => ! empty( $head['downloads']['shown'] ),
			'links' => $links,
		);
	}
	return array(
		'days'    => (int) $deck['days'],
		'head'    => array(
			'eyebrow'   => (string) $head['eyebrow'],
			'title'     => (string) $head['title'],
			'sub'       => (string) $head['sub'],
			'downloads' => $downloads,
		),
		'toolbar' => is_array( $deck['toolbar'] ) ? mankai_app_shape_deck_toolbar( $deck['toolbar'] ) : null,
		'slides'  => mankai_app_shape_deck_parts( (array) $deck['slides'] ),
	);
}

/**
 * The row above the slides: where the numbers come from and the range switch.
 *
 * @param array<string,mixed> $toolbar From mankai_portal_deck_toolbar_parts().
 * @return array<string,mixed>
 */
function mankai_app_shape_deck_toolbar( array $toolbar ) {
	$source = (array) $toolbar['source'];
	$ranges = array();
	foreach ( (array) $toolbar['ranges'] as $range ) {
		$ranges[] = array(
			'days'  => (int) $range['days'],
			'label' => (string) $range['label'],
			'url'   => mankai_app_url( (string) $range['url'] ),
			'on'    => ! empty( $range['on'] ),
		);
	}
	return array(
		'source' => array(
			'label' => (string) $source['label'],
			'link'  => is_array( $source['link'] ) ? array(
				'text' => (string) $source['link']['text'],
				'url'  => mankai_app_url( (string) $source['link']['url'] ),
			) : null,
			'sub'   => (string) $source['sub'],
		),
		'label'  => (string) $toolbar['label'],
		'ranges' => $ranges,
	);
}

/**
 * Parts in order, each with only its type's keys.
 *
 * @param array<int,array<string,mixed>> $parts From the deck's helpers.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_shape_deck_parts( array $parts ) {
	$keys = mankai_app_deck_part_keys();
	$out  = array();
	foreach ( $parts as $part ) {
		$type = (string) ( $part['type'] ?? '' );
		if ( ! isset( $keys[ $type ] ) ) {
			continue;
		}
		$shaped = array( 'type' => $type );
		foreach ( $keys[ $type ] as $key ) {
			$shaped[ $key ] = $part[ $key ] ?? null;
		}
		$out[] = mankai_app_shape_deck_addresses( $shaped );
	}
	return $out;
}

/**
 * A part's addresses as the value an `href` holds, and a slide's own parts shaped too.
 *
 * @param array<string,mixed> $part A shaped part.
 * @return array<string,mixed>
 */
function mankai_app_shape_deck_addresses( array $part ) {
	switch ( $part['type'] ) {
		case 'slide':
			$part['parts'] = mankai_app_shape_deck_parts( (array) $part['parts'] );
			break;
		case 'p':
			if ( is_array( $part['link'] ) ) {
				$part['link']['url'] = mankai_app_url( (string) $part['link']['url'] );
			}
			break;
		case 'offer':
			$part['button']['url'] = mankai_app_url( (string) $part['button']['url'] );
			break;
		case 'reports':
			foreach ( $part['cards'] as $c => $card ) {
				foreach ( $card['links'] as $l => $link ) {
					$part['cards'][ $c ]['links'][ $l ]['url'] = mankai_app_url( (string) $link['url'] );
				}
			}
			break;
	}
	return $part;
}

/**
 * The words a deck screen needs besides its deck and the shell's own (`load_failed`, `retry`): what the range
 * switch says when another range does not load.
 *
 * @return array<string,string>
 */
function mankai_app_deck_strings() {
	return array( 'failed' => mankai_portal_deck_failed_text() );
}
