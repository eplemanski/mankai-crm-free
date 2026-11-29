<?php
/**
 * Abilities: summaries (`reports.week`, `money.outstanding`).
 *
 * `reports.week` is the short answer to "how does this week look": the sessions coming up (counted for every app,
 * listed for one that may read sessions), how much is waiting on the studio (studio.attention's count, by kind) and,
 * for an app that may read money, what clients owe. It is made from the other abilities' own answers, so it says
 * what they say.
 *
 * `money.outstanding` is "who owes money": every open invoice (and session billed as one) from the Invoices list's
 * own records, grouped by client, the most owed first, with what is past due. Money, so only for a person who
 * manages the studio's finances, and for a connection only with money.read.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the summary abilities.
 *
 * @return void
 */
function mankai_api_register_report_abilities() {
	$text   = array( 'type' => 'string' );
	$number = array( 'type' => 'number' );
	mankai_register_ability(
		'reports.week',
		array(
			'label'            => __( 'The week ahead', 'mankai-crm' ),
			'description'      => __( 'How the next seven days look: how many sessions are booked and, when this app may read sessions, which (soonest first), how many things are waiting on the studio by kind, and, when this app may read money, what clients owe and how much is past due. Use it for "how does my week look" or a Monday briefing; open the details with sessions.upcoming, studio.attention and money.outstanding. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'reports.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'from', 'to', 'sessions_total', 'sessions', 'waiting', 'waiting_by_kind' ),
				'properties' => array(
					'from'            => $text,
					'to'              => $text,
					'sessions_total'  => array( 'type' => 'integer' ),
					'sessions'        => array(
						'type'  => 'array',
						'items' => mankai_api_session_schema(),
					),
					'waiting'         => array( 'type' => 'integer' ),
					'waiting_by_kind' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
					),
					'money'           => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array(
							'currency' => $text,
							'owed'     => $number,
							'past_due' => $number,
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_reports_week',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'money.outstanding',
		array(
			'label'               => __( 'Who owes money', 'mankai-crm' ),
			'description'         => __( 'Every client with something left to pay, the most owed first: what they owe in all, how much of it is past due, and each open invoice with what is left and when it is due. Amounts are in each invoice\'s own currency. Use it for "who owes me money" or before chasing payments; a reminder is a separate step the studio approves. It changes nothing.', 'mankai-crm' ),
			'scope'               => 'money.read',
			'permission_callback' => 'mankai_api_money_allowed',
			'input_schema'        => array(
				'properties' => array(
					'past_due_only' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'limit'         => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 25,
					),
				),
			),
			'output_schema'       => mankai_api_money_outstanding_schema(),
			'execute_callback'    => 'mankai_api_money_outstanding',
			'stability'           => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_report_abilities', 5 );

/**
 * What `money.outstanding` answers.
 *
 * @return array<string,mixed>
 */
function mankai_api_money_outstanding_schema() {
	$text   = array( 'type' => 'string' );
	$number = array( 'type' => 'number' );
	return array(
		'type'       => 'object',
		'required'   => array( 'clients', 'totals' ),
		'properties' => array(
			'totals'  => array(
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'       => 'object',
					'properties' => array(
						'owed'     => $number,
						'past_due' => $number,
					),
				),
			),
			'clients' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'required'   => array( 'client_id', 'name', 'owed', 'invoices' ),
					'properties' => array(
						'client_id' => array( 'type' => 'integer' ),
						'name'      => $text,
						'email'     => $text,
						'currency'  => $text,
						'owed'      => $number,
						'past_due'  => $number,
						'invoices'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'       => array( 'type' => 'integer' ),
									'kind'     => $text,
									'title'    => $text,
									'currency' => $text,
									'left'     => $number,
									'status'   => $text,
									'due'      => $text,
								),
							),
						),
					),
				),
			),
		),
	);
}

/**
 * Whether the person the call runs as manages the studio's finances (money.outstanding's check).
 *
 * @return bool
 */
function mankai_api_money_allowed() {
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
}

/**
 * `reports.week`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>
 */
function mankai_api_reports_week( array $input, array $context = array() ) {
	$week      = mankai_api_sessions_upcoming(
		array(
			'days'  => 7,
			'limit' => 100,
		)
	);
	$attention = mankai_api_studio_attention( array( 'limit' => 1 ), $context );
	$by_kind   = array();
	foreach ( $attention['kinds'] as $kind ) {
		$by_kind[ $kind['key'] ] = (int) $kind['count'];
	}
	$money = null;
	if ( mankai_api_context_covers( $context, 'money.read' ) && mankai_api_money_allowed() ) {
		$owed  = mankai_api_money_outstanding(
			array(
				'past_due_only' => false,
				'limit'         => 1,
			)
		);
		$site  = function_exists( 'mankai_portal_get_default_currency' ) ? strtoupper( (string) mankai_portal_get_default_currency() ) : 'USD';
		$money = array(
			'currency' => $site,
			'owed'     => (float) ( $owed['totals'][ $site ]['owed'] ?? 0 ),
			'past_due' => (float) ( $owed['totals'][ $site ]['past_due'] ?? 0 ),
		);
	}
	return array(
		'from'            => $week['from'],
		'to'              => $week['to'],
		'sessions_total'  => (int) $week['total'],
		'sessions'        => mankai_api_context_covers( $context, 'sessions.read' ) ? $week['sessions'] : array(),
		'waiting'         => (int) $attention['waiting'],
		'waiting_by_kind' => $by_kind,
		'money'           => $money,
	);
}

/**
 * `money.outstanding`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_money_outstanding( array $input ) {
	$tol     = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$clients = array();
	$totals  = array();
	foreach ( mankai_api_invoice_records() as $rec ) {
		$status = (string) ( $rec['st'] ?? '' );
		$left   = round( max( 0.0, (float) ( $rec['rem'] ?? 0 ) ), 2 );
		$late   = 'overdue' === $status;
		if ( ! in_array( $status, array( 'open', 'partial', 'overdue' ), true ) || $left <= $tol || ( ! empty( $input['past_due_only'] ) && ! $late ) ) {
			continue;
		}
		$cur = strtoupper( trim( (string) ( $rec['cur'] ?? '' ) ) );
		$cid = (int) ( $rec['uid'] ?? 0 );
		$key = $cid . '|' . $cur;
		if ( ! isset( $clients[ $key ] ) ) {
			$clients[ $key ] = array(
				'client_id' => $cid,
				'name'      => (string) ( $rec['cn'] ?? '' ),
				'email'     => (string) ( $rec['ce'] ?? '' ),
				'currency'  => $cur,
				'owed'      => 0.0,
				'past_due'  => 0.0,
				'invoices'  => array(),
			);
		}
		$clients[ $key ]['owed']      += $left;
		$clients[ $key ]['past_due']  += $late ? $left : 0.0;
		$clients[ $key ]['invoices'][] = array(
			'id'       => (int) $rec['id'],
			'kind'     => 'sess' === ( $rec['k'] ?? '' ) ? 'session' : 'invoice',
			'title'    => (string) ( $rec['n'] ?? '' ),
			'currency' => $cur,
			'left'     => $left,
			'status'   => $status,
			'due'      => (int) ( $rec['due'] ?? 0 ) > 0 ? wp_date( 'Y-m-d', (int) $rec['due'] ) : (string) ( $rec['dl'] ?? '' ),
		);
		$totals[ $cur ]['owed']        = round( ( $totals[ $cur ]['owed'] ?? 0 ) + $left, 2 );
		$totals[ $cur ]['past_due']    = round( ( $totals[ $cur ]['past_due'] ?? 0 ) + ( $late ? $left : 0 ), 2 );
	}
	usort(
		$clients,
		static function ( $a, $b ) {
			return array( $b['past_due'], $b['owed'], $a['name'] ) <=> array( $a['past_due'], $a['owed'], $b['name'] );
		}
	);
	foreach ( $clients as $i => $row ) {
		$clients[ $i ]['owed']     = round( $row['owed'], 2 );
		$clients[ $i ]['past_due'] = round( $row['past_due'], 2 );
	}
	return array(
		'totals'  => $totals,
		'clients' => array_slice( $clients, 0, (int) $input['limit'] ),
	);
}
