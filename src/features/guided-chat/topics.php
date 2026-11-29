<?php
/**
 * Guided chat topics: which ones a visitor sees, and the blocks each answers with.
 *
 * Every topic is built from data the studio already set up. A topic with no data behind it does not show, whatever
 * its switch says, so a new studio sees only what it can answer. The blocks are plain data (text, cards, lists,
 * links, buttons); the page draws them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a topic has anything to say for this studio.
 *
 * @param string $key Topic key (mankai_gchat_topic_keys()).
 * @return bool
 */
function mankai_gchat_topic_has_data( $key ) {
	switch ( $key ) {
		case 'dates':
			return array() !== mankai_gchat_bookable_types() && '' !== mankai_gchat_window()[1];
		case 'packages':
		case 'how':
			return array() !== mankai_gchat_bookable_types();
		case 'where':
			return array() !== mankai_gchat_locations();
		case 'hours':
			return array() !== mankai_gchat_hours();
		case 'portal':
			return function_exists( 'mankai_portal_get_portal_route_url' );
		case 'message':
			return function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready();
		case 'live':
			return ! empty( mankai_gchat_get_settings()['live_handoff'] ) && mankai_gchat_topic_has_data( 'message' );
	}
	return false;
}

/**
 * Whether a topic is switched on and has something to say.
 *
 * @param string $key Topic key.
 * @return bool
 */
function mankai_gchat_topic_enabled( $key ) {
	$settings = mankai_gchat_get_settings();
	return in_array( $key, mankai_gchat_topic_keys(), true ) && ! empty( $settings['topics'][ $key ] ) && mankai_gchat_topic_has_data( $key );
}

/**
 * The topics to offer, in order: switched on and with data.
 *
 * @return array<int,array{key:string,label:string}>
 */
function mankai_gchat_topics() {
	$out = array();
	foreach ( mankai_gchat_topic_keys() as $key ) {
		if ( ! mankai_gchat_topic_enabled( $key ) ) {
			continue;
		}
		$out[] = array(
			'key'   => $key,
			'label' => mankai_gchat_say( 'label_' . $key ),
		);
	}
	return $out;
}

/**
 * The blocks a topic answers with.
 *
 * @param string $key Topic key.
 * @return array<int,array<string,mixed>>|null Null for a topic that is unknown, off or has no data.
 */
function mankai_gchat_topic_blocks( $key ) {
	$key = sanitize_key( (string) $key );
	$on  = array_column( mankai_gchat_topics(), 'key' );
	if ( ! in_array( $key, $on, true ) ) {
		return null;
	}
	$builder = 'mankai_gchat_blocks_' . $key;
	return function_exists( $builder ) ? (array) $builder() : null;
}

/**
 * Check a date, one step at a time: the kind of session (its category first when the studio sorts its types into
 * categories), then the month to pick a day from. One bookable type skips the first step.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_dates() {
	$choice = mankai_gchat_type_choices();
	$many   = count( $choice['types'] ) > 1;
	$window = mankai_gchat_window();
	return array(
		array(
			'type'         => 'dates',
			'intro'        => mankai_gchat_say( 'date_intro' ),
			'types'        => $many ? $choice['types'] : array(),
			'groups'       => $many ? $choice['groups'] : array(),
			'default_type' => $many ? '' : (string) ( $choice['types'][0]['key'] ?? '' ),
			'type_prompt'  => $many ? mankai_gchat_say( 'date_type_prompt' ) : '',
			'pick_prompt'  => $choice['groups'] ? mankai_gchat_say( 'pick_session' ) : '',
			'first_month'  => substr( $window[0], 0, 7 ),
			'last_month'   => substr( $window[1], 0, 7 ),
		),
	);
}

/**
 * Packages and prices: one card per bookable session type, shown one at a time after the visitor picks it (its
 * category first when the studio sorts its types into categories).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_packages() {
	$groups = mankai_gchat_type_groups( mankai_gchat_bookable_types() );
	$cards  = array();
	foreach ( mankai_gchat_packages() as $pkg ) {
		$lines = $pkg['lines'];
		if ( $pkg['addons'] ) {
			/* translators: %s: add-ons of a package with their prices, separated by commas. */
			$lines[] = sprintf( __( 'Add-ons: %s', 'mankai-crm' ), implode( ', ', $pkg['addons'] ) );
		}
		$cards[] = array(
			'key'      => $pkg['key'],
			'group'    => $groups['of'][ $pkg['key'] ] ?? '',
			'title'    => $pkg['name'],
			'subtitle' => trim( $pkg['duration'] . ( '' !== $pkg['tagline'] && '' !== $pkg['duration'] ? ' · ' : '' ) . $pkg['tagline'] ),
			'lines'    => $lines,
			'price'    => $pkg['price'],
			'url'      => $pkg['url'],
			'cta'      => __( 'Book', 'mankai-crm' ),
		);
	}
	return array(
		array(
			'type'        => 'cards',
			'intro'       => mankai_gchat_say( 'packages_intro', array( 'count' => (string) count( $cards ) ) ),
			'items'       => $cards,
			'groups'      => $groups['groups'],
			'pick_prompt' => $groups['groups'] ? mankai_gchat_say( 'pick_session' ) : '',
		),
	);
}

/**
 * How booking works: the steps the studio's session types describe.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_how() {
	$items = array();
	foreach ( mankai_gchat_booking_steps() as $step ) {
		$items[] = array(
			'label' => $step,
			'value' => '',
		);
	}
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'how_intro' ),
		),
		array(
			'type'  => 'list',
			'title' => '',
			'items' => $items,
		),
		array(
			'type'  => 'links',
			'items' => array(
				array(
					'label'   => __( 'Open the booking page', 'mankai-crm' ),
					'url'     => mankai_gchat_book_url(),
					'primary' => true,
				),
			),
		),
	);
}

/**
 * Where we shoot: the places the studio set up.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_where() {
	$items = array();
	foreach ( mankai_gchat_locations() as $place ) {
		$value = $place['note'];
		if ( $place['types'] ) {
			$value = trim( implode( ', ', $place['types'] ) . ( '' !== $value ? ': ' . $value : '' ) );
		}
		$items[] = array(
			'label' => '' !== $place['label'] ? $place['label'] : $place['note'],
			'value' => '' !== $place['label'] ? $value : implode( ', ', $place['types'] ),
		);
	}
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'where_intro' ),
		),
		array(
			'type'    => 'list',
			'title'   => '',
			'stacked' => true,
			'items'   => $items,
		),
	);
}

/**
 * Hours and replies: the weekdays the studio is open and when it replies.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_hours() {
	$items = array();
	foreach ( mankai_gchat_hours() as $day ) {
		$items[] = array(
			'label' => $day['label'],
			/* translators: 1: opening time, 2: closing time. */
			'value' => sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), $day['start'], $day['end'] ),
		);
	}
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'hours_intro' ),
		),
		array(
			'type'  => 'list',
			'title' => '',
			'items' => $items,
		),
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'hours_reply' ),
		),
	);
}

/**
 * My gallery or order: links for a signed-in client, a sign-in path for everyone else.
 *
 * Links only: nothing about the person or their orders is sent.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_portal() {
	$routes = array(
		'dashboard'  => __( 'Open my client portal', 'mankai-crm' ),
		'galleries'  => __( 'My galleries', 'mankai-crm' ),
		'print_shop' => __( 'My print orders', 'mankai-crm' ),
		'invoices'   => __( 'My invoices', 'mankai-crm' ),
	);
	$links  = array();
	$in     = is_user_logged_in() && function_exists( 'mankai_portal_user_is_client_account' ) && mankai_portal_user_is_client_account( wp_get_current_user() );
	foreach ( $routes as $route => $label ) {
		if ( $in && function_exists( 'mankai_portal_is_portal_route_enabled' ) && mankai_portal_is_portal_route_enabled( $route ) ) {
			$links[] = array(
				'label'   => $label,
				'url'     => (string) mankai_portal_get_portal_route_url( $route ),
				'primary' => 'dashboard' === $route,
			);
		}
	}
	if ( ! $in ) {
		$links = mankai_gchat_sign_in_links();
	}
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( $in ? 'portal_in' : 'portal_out' ),
		),
		array(
			'type'  => 'links',
			'items' => $links,
		),
		array(
			'type'  => 'action',
			'id'    => 'message',
			'label' => mankai_gchat_say( 'label_message' ),
		),
	);
}

/**
 * The ways a visitor can reach their portal: the sign-in page, and the emailed sign-in code when the studio uses it.
 *
 * @return array<int,array{label:string,url:string,primary:bool}>
 */
function mankai_gchat_sign_in_links() {
	$portal = function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'dashboard' ) : '';
	$links  = array(
		array(
			'label'   => __( 'Sign in to my portal', 'mankai-crm' ),
			'url'     => wp_login_url( $portal ),
			'primary' => true,
		),
	);
	if ( function_exists( 'mankai_portal_login_codes_enabled' ) && mankai_portal_login_codes_enabled() ) {
		$links[] = array(
			'label'   => __( 'Email me a sign-in code', 'mankai-crm' ),
			'url'     => add_query_arg( 'action', 'mankai-code', wp_login_url( $portal ) ),
			'primary' => false,
		);
	}
	return $links;
}

/**
 * Leave a message: the introduction and the form.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_message() {
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'message_intro' ),
		),
		mankai_gchat_message_form_block(),
	);
}

/**
 * The leave-a-message form: name, email and question, sent to the Messages inbox.
 *
 * @return array<string,mixed>
 */
function mankai_gchat_message_form_block() {
	return array(
		'type'   => 'form',
		'form'   => 'message',
		'fields' => array( 'name', 'email', 'question' ),
		'submit' => __( 'Send message', 'mankai-crm' ),
	);
}

/**
 * The leave-a-message form as the blocks that go under a reply that offers a message ("nobody is online", "nobody
 * could join in time", "not right now"): the form, or nothing when leaving a message is switched off.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_message_form_blocks() {
	return mankai_gchat_topic_enabled( 'message' ) ? array( mankai_gchat_message_form_block() ) : array();
}

/**
 * Talk to a person: the live request, or an honest "nobody is online" with the message form right under it, so the
 * visitor can write at once (when leaving a message is switched on).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_gchat_blocks_live() {
	if ( ! mankai_gchat_live_available() ) {
		return array_merge(
			array(
				array(
					'type' => 'text',
					'text' => mankai_gchat_say( 'live_offline' ),
				),
			),
			mankai_gchat_message_form_blocks()
		);
	}
	return array(
		array(
			'type' => 'text',
			'text' => mankai_gchat_say( 'live_intro' ),
		),
		array(
			'type'      => 'live',
			'available' => true,
			'label'     => __( 'Ask someone to chat now', 'mankai-crm' ),
		),
	);
}
