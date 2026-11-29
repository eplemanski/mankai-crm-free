<?php
/**
 * Ability: one search across the studio (`search.everything`).
 *
 * "Sarah", "the Johnson wedding", "invoice 1042": clients by name or email (clients.find's own search), sessions by
 * title, and invoices by title, number or client. Each kind is searched only when the caller may read it, so an app
 * that may see sessions but not money finds no invoices; the answer says which kinds were searched.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the search ability.
 *
 * @return void
 */
function mankai_api_register_search_ability() {
	$text = array( 'type' => 'string' );
	$hit  = array(
		'type'       => 'object',
		'required'   => array( 'kind', 'id', 'title' ),
		'properties' => array(
			'kind'      => $text,
			'id'        => array( 'type' => 'integer' ),
			'title'     => $text,
			'subtitle'  => $text,
			'date'      => $text,
			'client_id' => array( 'type' => 'integer' ),
		),
	);
	mankai_register_ability(
		'search.everything',
		array(
			'label'            => __( 'Search the studio', 'mankai-crm' ),
			'description'      => __( 'One search across clients (name or email), sessions (title) and invoices (title, number or client), best matches first in each kind. Use it to turn what the studio says ("Sarah", "the Johnson wedding", "invoice 1042") into records, then read a record with its own ability. Only the kinds this app may read are searched; `searched` names them. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'input_schema'     => array(
				'required'   => array( 'query' ),
				'properties' => array(
					'query' => array(
						'type'      => 'string',
						'minLength' => 2,
						'maxLength' => 100,
					),
					'limit' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 20,
						'default'     => 5,
						'description' => __( 'Most results of each kind.', 'mankai-crm' ),
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'searched', 'clients', 'sessions', 'invoices' ),
				'properties' => array(
					'searched' => array(
						'type'  => 'array',
						'items' => $text,
					),
					'clients'  => array(
						'type'  => 'array',
						'items' => $hit,
					),
					'sessions' => array(
						'type'  => 'array',
						'items' => $hit,
					),
					'invoices' => array(
						'type'  => 'array',
						'items' => $hit,
					),
				),
			),
			'execute_callback' => 'mankai_api_search_everything',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_search_ability', 5 );

/**
 * `search.everything`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>
 */
function mankai_api_search_everything( array $input, array $context = array() ) {
	$query = trim( (string) $input['query'] );
	$limit = (int) $input['limit'];
	$out   = array(
		'searched' => array(),
		'clients'  => array(),
		'sessions' => array(),
		'invoices' => array(),
	);
	if ( mankai_api_context_covers( $context, 'clients.read' ) ) {
		$out['searched'][] = 'clients';
		$found             = mankai_api_clients_find(
			array(
				'query' => $query,
				'limit' => $limit,
			)
		);
		foreach ( $found['clients'] as $client ) {
			$out['clients'][] = array(
				'kind'      => 'client',
				'id'        => (int) $client['id'],
				'title'     => (string) $client['name'],
				'subtitle'  => (string) $client['email'],
				'date'      => '',
				'client_id' => (int) $client['id'],
			);
		}
	}
	if ( mankai_api_context_covers( $context, 'sessions.read' ) ) {
		$out['searched'][] = 'sessions';
		$out['sessions']   = mankai_api_search_sessions( $query, $limit );
	}
	if ( mankai_api_context_covers( $context, 'money.read' ) && function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() ) {
		$out['searched'][] = 'invoices';
		$out['invoices']   = mankai_api_search_invoices( $query, $limit );
	}
	return $out;
}

/**
 * Sessions whose title holds the words, newest first, only those the person may open.
 *
 * @param string $query The search.
 * @param int    $limit Most results.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_search_sessions( $query, $limit ) {
	$found = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_SESSION_CPT,
			'post_status'            => 'publish',
			's'                      => $query,
			'posts_per_page'         => $limit * 2,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	$out   = array();
	foreach ( $found->posts as $post ) {
		if ( ! $post instanceof WP_Post || ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), (int) $post->ID ) ) {
			continue;
		}
		$card  = mankai_api_session_card( $post );
		$out[] = array(
			'kind'      => 'session',
			'id'        => (int) $card['id'],
			'title'     => (string) $card['title'],
			'subtitle'  => trim( $card['type_label'] . ( '' !== $card['client_name'] && '' !== $card['type_label'] ? ' · ' : '' ) . $card['client_name'] ),
			'date'      => (string) $card['date'],
			'client_id' => (int) $card['client_id'],
		);
	}
	return array_slice( $out, 0, $limit );
}

/**
 * Invoices (and sessions billed as one) whose title, number or client holds every word, from the Invoices list's
 * own records, newest first.
 *
 * @param string $query The search.
 * @param int    $limit Most results.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_search_invoices( $query, $limit ) {
	$records = mankai_api_invoice_records();
	$words   = array_values( array_filter( preg_split( '/\s+/', strtolower( str_replace( '#', ' ', $query ) ) ) ) );
	$words   = array_values( array_diff( $words, array( 'invoice', 'invoices' ) ) );
	$out     = array();
	foreach ( $records as $rec ) {
		$hay = strtolower( (string) ( $rec['n'] ?? '' ) . ' ' . (string) ( $rec['cn'] ?? '' ) . ' ' . (string) ( $rec['ce'] ?? '' ) . ' ' . (int) ( $rec['id'] ?? 0 ) );
		foreach ( $words as $word ) {
			if ( false === strpos( $hay, $word ) ) {
				continue 2;
			}
		}
		$out[] = $rec;
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return (int) ( $b['crt'] ?? 0 ) <=> (int) ( $a['crt'] ?? 0 );
		}
	);
	return array_map(
		static function ( $rec ) {
			return array(
				'kind'      => 'sess' === ( $rec['k'] ?? '' ) ? 'session-invoice' : 'invoice',
				'id'        => (int) $rec['id'],
				'title'     => (string) ( $rec['n'] ?? '' ),
				'subtitle'  => (string) ( $rec['cn'] ?? '' ),
				'date'      => (int) ( $rec['crt'] ?? 0 ) > 0 ? gmdate( 'Y-m-d', (int) $rec['crt'] ) : '',
				'client_id' => (int) ( $rec['uid'] ?? 0 ),
			);
		},
		array_slice( $out, 0, $limit )
	);
}

/**
 * The Invoices list's records (src/features/invoices/workspace-data.php), loaded where the request did not load them.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_invoice_records() {
	if ( ! function_exists( 'mankai_workspace_invoices_snapshot' ) ) {
		$file = dirname( mankai_api_dir() ) . '/features/invoices/workspace-data.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
	if ( ! function_exists( 'mankai_workspace_invoices_snapshot' ) ) {
		return array();
	}
	return array_values( array_filter( (array) ( mankai_workspace_invoices_snapshot()['records'] ?? array() ), 'mankai_api_invoice_record_allowed' ) );
}

/**
 * Whether the person the call runs as may open one of those records: an invoice by the invoice check, a session
 * billed as one by the session check.
 *
 * @param mixed $rec A record.
 * @return bool
 */
function mankai_api_invoice_record_allowed( $rec ) {
	if ( ! is_array( $rec ) || (int) ( $rec['id'] ?? 0 ) < 1 ) {
		return false;
	}
	$user = get_current_user_id();
	if ( 'sess' === ( $rec['k'] ?? '' ) ) {
		return mankai_portal_user_can_staff_access_entity( $user, (int) $rec['id'] );
	}
	return function_exists( 'mankai_portal_user_can_staff_access_invoice' ) && mankai_portal_user_can_staff_access_invoice( $user, (int) $rec['id'] );
}
