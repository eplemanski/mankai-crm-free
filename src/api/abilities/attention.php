<?php
/**
 * Ability: what needs the studio now (`studio.attention`).
 *
 * The answer is the Overview's To do card and the Today's Tasks list, read from the same sources in the same order
 * (src/features/dashboard/overview-todo.php, src/shell/minibrain-todo.php): sessions to report on, session tasks,
 * replies, new inquiries, sessions to prepare, payments past due, quote changes, galleries to make or deliver, quotes
 * that wait and leads going cold. So an assistant asked "what needs my attention" says what the studio would see on
 * its own Overview, and nothing else. What the person put aside there is left out here too.
 *
 * Payments and quotes are money: a connection sees them only when it may also read money; otherwise the answer
 * counts them without saying who or how much.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the attention ability.
 *
 * @return void
 */
function mankai_api_register_attention_ability() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'studio.attention',
		array(
			'label'            => __( 'What needs attention', 'mankai-crm' ),
			'description'      => __( 'What is waiting on the studio now, most urgent first, as its own Overview and Today\'s Tasks list it: sessions to report on or prepare, replies and new inquiries, payments past due, quote changes, galleries to make or deliver, quotes that wait and leads going cold. Use it to answer "what needs my attention" or to plan the day. Each item says what to do, who it is about and the record it is on. Payments and quotes are listed only when this app may read money; otherwise they are only counted. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'reports.read',
			'input_schema'     => array(
				'properties' => array(
					'limit' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 100,
						'default'     => 20,
						'description' => __( 'Most items to list. The kinds still count everything waiting.', 'mankai-crm' ),
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'waiting', 'kinds', 'items' ),
				'properties' => array(
					'waiting' => array( 'type' => 'integer' ),
					'kinds'   => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'key', 'label', 'count' ),
							'properties' => array(
								'key'    => $text,
								'label'  => $text,
								'count'  => array( 'type' => 'integer' ),
								'hidden' => array( 'type' => 'boolean' ),
							),
						),
					),
					'items'   => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'kind', 'title' ),
							'properties' => array(
								'kind'        => $text,
								'category'    => $text,
								'title'       => $text,
								'detail'      => $text,
								'flag'        => $text,
								'who'         => $text,
								'record_type' => $text,
								'record_id'   => array( 'type' => 'integer' ),
								'client_id'   => array( 'type' => 'integer' ),
								'url'         => $text,
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_studio_attention',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_attention_ability', 5 );

/**
 * The kinds of the list that are money, which a connection sees only with money.read.
 *
 * @return string[]
 */
function mankai_api_attention_money_kinds() {
	return array( 'payments', 'offers', 'quotes', 'quote_waiting' );
}

/**
 * The list's sources, loaded where a request did not load them (an add-on's own code on a public page).
 *
 * @return bool Whether they are there.
 */
function mankai_api_attention_load() {
	if ( function_exists( 'mankai_minibrain_todo_groups' ) && function_exists( 'mankai_dashboard_overview_todo_pick' ) ) {
		return true;
	}
	$src = dirname( mankai_api_dir() ) . '/';
	foreach ( array( 'features/invoices/workspace-data.php', 'features/dashboard/overview-data.php', 'features/dashboard/overview-todo.php', 'features/dashboard/overview-todo-sources.php', 'features/dashboard/overview-todo-sessions.php', 'features/dashboard/overview-todo-followups.php', 'shell/minibrain-register.php', 'shell/minibrain-todo.php' ) as $rel ) {
		if ( is_readable( $src . $rel ) ) {
			require_once $src . $rel;
		}
	}
	return function_exists( 'mankai_minibrain_todo_groups' ) && function_exists( 'mankai_dashboard_overview_todo_pick' );
}

/**
 * `studio.attention`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>
 */
function mankai_api_studio_attention( array $input, array $context = array() ) {
	if ( ! mankai_api_attention_load() ) {
		return array(
			'waiting' => 0,
			'kinds'   => array(),
			'items'   => array(),
		);
	}
	$money  = mankai_api_context_covers( $context, 'money.read' );
	$groups = mankai_minibrain_todo_groups( 'desk' );
	$kinds  = array();
	foreach ( $groups as $key => $group ) {
		$kind   = is_array( $group ) ? (string) ( $group['key'] ?? $key ) : '';
		$count  = is_array( $group ) ? max( 0, (int) ( $group['count'] ?? 0 ) ) : 0;
		$hidden = ! $money && in_array( $kind, mankai_api_attention_money_kinds(), true );
		if ( '' === $kind || $count < 1 ) {
			continue;
		}
		$kinds[] = array(
			'key'    => $kind,
			'label'  => wp_strip_all_tags( (string) ( $group['label'] ?? $kind ) ),
			'count'  => $count,
			'hidden' => $hidden,
		);
		if ( $hidden ) {
			unset( $groups[ $key ] );
		}
	}
	$picked = mankai_dashboard_overview_todo_pick( $groups, (int) $input['limit'] );
	return array(
		'waiting' => array_sum( array_column( $kinds, 'count' ) ),
		'kinds'   => $kinds,
		'items'   => array_map( 'mankai_api_attention_item', array_slice( $picked['rows'], 0, (int) $input['limit'] ) ),
	);
}

/**
 * One row of the list as the API shows it: plain words, the record it is on and the staff page that opens it.
 *
 * @param array<string,mixed> $row The source's row, with its `kind`.
 * @return array<string,mixed>
 */
function mankai_api_attention_item( array $row ) {
	$kind  = (string) ( $row['kind'] ?? '' );
	$known = mankai_minibrain_todo_kinds();
	$plain = static function ( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	};
	$type  = sanitize_key( (string) ( $row['entity_type'] ?? '' ) );
	$id    = (int) ( $row['entity_id'] ?? 0 );
	return array(
		'kind'        => $kind,
		'category'    => (string) ( $known[ $kind ]['category'] ?? '' ),
		'title'       => $plain( mankai_minibrain_todo_title( $kind, $row ) ),
		'detail'      => $plain( $row['sub'] ?? '' ),
		'flag'        => isset( $row['pill'] ) && is_array( $row['pill'] ) ? $plain( $row['pill'][1] ?? '' ) : '',
		'who'         => $plain( $row['who'] ?? '' ),
		'record_type' => $type,
		'record_id'   => $id,
		// The client it is about, so a client kept away from AI is left out of what an assistant sees (privacy.php).
		'client_id'   => isset( $row['client_id'] ) ? (int) $row['client_id'] : mankai_api_record_client_id( $type, $id ),
		'url'         => esc_url_raw( (string) ( $row['url'] ?? '' ) ),
	);
}
