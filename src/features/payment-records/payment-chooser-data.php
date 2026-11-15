<?php
/**
 * Record a payment, step by step: what the chooser reads (payment-chooser-*.php).
 *
 * "Who paid?" finds a client; "What is it for?" lists that client's open sessions and invoices. Money
 * comes from the snapshot the Invoices list is built on (mankai_workspace_invoices_snapshot(): the session
 * ledger and the invoice accounts, with paid, balance and status per record), and a row's amount, due
 * line and order are the Invoices list's own helpers (invoices/list-labels.php), so a number here is the
 * number on that page. Nothing in these files records, changes or works out a payment: the form the
 * chooser opens saves through mankai_portal_ajax_quick_save_payment() (native-manual-form.php), as before.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post types a payment can be recorded toward: the same two the save handler accepts, so nothing the
 * chooser offers is refused when the form saves.
 *
 * @return string[]
 */
function mankai_portal_payment_chooser_payable_types() {
	$types = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		$types[] = MANKAI_PORTAL_SESSION_CPT;
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT ) {
		$types[] = MANKAI_PORTAL_INVOICE_CPT;
	}
	return $types;
}

/**
 * Whether a snapshot record is something a payment can still go toward: money is owed on it, and it is
 * not a draft or canceled. A closed job (completed or delivered) with a balance still counts, because the
 * studio is often paid after the shoot; a canceled one does not.
 *
 * @param array<string,mixed> $rec Invoices snapshot record.
 * @return bool
 */
function mankai_portal_payment_chooser_is_open( array $rec ) {
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) $rec['rem'] <= $tol || (int) $rec['uid'] <= 0 ) {
		return false;
	}
	if ( ! in_array( $rec['st'], array( 'open', 'partial', 'overdue', 'inactive' ), true ) ) {
		return false;
	}
	if ( 'inactive' !== $rec['st'] ) {
		return true;
	}
	$id  = (int) $rec['id'];
	$key = function_exists( 'mankai_portal_admin_bookkeeping_status_meta_key_for_post' ) ? mankai_portal_admin_bookkeeping_status_meta_key_for_post( $id ) : 'mankai_session_status';
	return ! in_array( sanitize_key( (string) get_post_meta( $id, $key, true ) ), array( 'canceled', 'cancelled' ), true );
}

/**
 * Where an open record sits in the list: the Invoices list's urgency (overdue first, the longest overdue
 * on top, then what is due soon, later, and undated), with closed jobs after all of those.
 *
 * @param array<string,mixed> $rec Invoices snapshot record.
 * @param int                 $now Timestamp for "now".
 * @return array<int,int> Ascending sort key.
 */
function mankai_portal_payment_chooser_sort_key( array $rec, $now ) {
	if ( 'inactive' === $rec['st'] ) {
		return array( 4, 0, 0 - (int) $rec['crt'], (int) $rec['id'] );
	}
	return array_merge( mankai_workspace_invoices_list_urgency( $rec, $now ), array( (int) $rec['id'] ) );
}

/**
 * One client's open records, most urgent first.
 *
 * @param array<int,array<string,mixed>> $records   Invoices snapshot records.
 * @param int                            $client_id WordPress user ID.
 * @param int                            $now       Timestamp for "now".
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_payment_chooser_records_for_client( array $records, $client_id, $now ) {
	$client_id = absint( $client_id );
	$payable   = mankai_portal_payment_chooser_payable_types();
	$picked    = array();
	foreach ( $records as $rec ) {
		if ( (int) $rec['uid'] !== $client_id || ! mankai_portal_payment_chooser_is_open( $rec ) ) {
			continue;
		}
		if ( ! in_array( get_post_type( (int) $rec['id'] ), $payable, true ) ) {
			continue;
		}
		$picked[] = $rec;
	}
	usort(
		$picked,
		static function ( $a, $b ) use ( $now ) {
			return mankai_portal_payment_chooser_sort_key( $a, $now ) <=> mankai_portal_payment_chooser_sort_key( $b, $now );
		}
	);
	return $picked;
}

/**
 * Everyone who owns a session or an invoice, with what they owe: how many open records, and the amount
 * per currency. A client with nothing open is in the list too, so the chooser can say so.
 *
 * @param array<int,array<string,mixed>> $records Invoices snapshot records.
 * @return array<int,array<string,mixed>> User ID => id, name, email, count, owed (currency => amount), total.
 */
function mankai_portal_payment_chooser_owners( array $records ) {
	$owners = array();
	foreach ( $records as $rec ) {
		$uid = (int) $rec['uid'];
		if ( $uid <= 0 ) {
			continue;
		}
		if ( ! isset( $owners[ $uid ] ) ) {
			$owners[ $uid ] = array(
				'id'    => $uid,
				'name'  => (string) $rec['cn'],
				'email' => (string) $rec['ce'],
				'count' => 0,
				'owed'  => array(),
				'total' => 0.0,
			);
		}
		if ( ! mankai_portal_payment_chooser_is_open( $rec ) ) {
			continue;
		}
		$cur = (string) $rec['cur'];
		++$owners[ $uid ]['count'];
		$owners[ $uid ]['owed'][ $cur ] = ( $owners[ $uid ]['owed'][ $cur ] ?? 0.0 ) + (float) $rec['rem'];
		$owners[ $uid ]['total']       += (float) $rec['rem'];
	}
	return $owners;
}

/**
 * Sort order for people: who owes the most first, then by name.
 *
 * @param array<string,mixed> $a A person (total, name).
 * @param array<string,mixed> $b Another person.
 * @return int
 */
function mankai_portal_payment_chooser_compare_people( array $a, array $b ) {
	$by_total = $b['total'] <=> $a['total'];
	return 0 !== $by_total ? $by_total : strcasecmp( (string) $a['name'], (string) $b['name'] );
}

/**
 * The clients who owe the most, for the list that shows before anything is typed.
 *
 * @param array<int,array<string,mixed>> $owners Result of mankai_portal_payment_chooser_owners().
 * @param int                            $limit  How many.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_payment_chooser_top_owing( array $owners, $limit = 5 ) {
	$owing = array_filter(
		$owners,
		static function ( $owner ) {
			return $owner['count'] > 0;
		}
	);
	usort( $owing, 'mankai_portal_payment_chooser_compare_people' );
	return array_slice( $owing, 0, max( 1, (int) $limit ) );
}

/**
 * A person as the CRM names them: first and last name (the display name without them), and the email.
 *
 * @param int                 $user_id  WordPress user ID.
 * @param array<string,mixed> $fallback name and email to use when the account is gone.
 * @return array{name:string,email:string}
 */
function mankai_portal_payment_chooser_person( $user_id, array $fallback ) {
	$user = get_userdata( absint( $user_id ) );
	if ( $user instanceof WP_User && function_exists( 'mankai_admin_portal_person_picker_user' ) ) {
		return mankai_admin_portal_person_picker_user( $user );
	}
	return array(
		'name'  => (string) ( $fallback['name'] ?? '' ),
		'email' => (string) ( $fallback['email'] ?? '' ),
	);
}

/**
 * Whether every word of a search appears in a person's name or email.
 *
 * @param string[] $words  Lower-case words.
 * @param string   $name   Name.
 * @param string   $email  Email.
 * @return bool
 */
function mankai_portal_payment_chooser_matches( array $words, $name, $email ) {
	$hay = strtolower( $name . ' ' . $email );
	foreach ( $words as $word ) {
		if ( false === strpos( $hay, $word ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Users in the Clients directory whose login, email, display name, first name or last name holds the
 * longest word of a search. Staff and administrators are never in the directory. A superset: the caller
 * keeps the ones that hold every word.
 *
 * @param string $word  Lower-case search word.
 * @param int    $limit Most users to read per query.
 * @return WP_User[]
 */
function mankai_portal_payment_chooser_directory_users( $word, $limit ) {
	if ( ! function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}
	$roles = function_exists( 'mankai_admin_portal_get_client_directory_roles' ) ? mankai_admin_portal_get_client_directory_roles() : array();
	if ( ! $roles || ! function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) ) {
		return array();
	}
	$base    = array(
		'role__in' => $roles,
		'blog_id'  => get_current_blog_id(),
		'number'   => max( 1, (int) $limit ),
		'orderby'  => 'display_name',
		'order'    => 'ASC',
	);
	$by_text = new WP_User_Query(
		$base + array(
			'search'         => '*' . $word . '*',
			'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
		)
	);
	$by_name = new WP_User_Query(
		$base + array(
			'meta_query' => array(
				'relation' => 'OR',
				array(
					'key'     => 'first_name',
					'value'   => $word,
					'compare' => 'LIKE',
				),
				array(
					'key'     => 'last_name',
					'value'   => $word,
					'compare' => 'LIKE',
				),
			),
		)
	);
	$users   = array();
	foreach ( array_merge( (array) $by_text->get_results(), (array) $by_name->get_results() ) as $user ) {
		if ( $user instanceof WP_User && ! mankai_admin_portal_user_excluded_from_clients_list( $user ) ) {
			$users[ (int) $user->ID ] = $user;
		}
	}
	return $users;
}

/**
 * Clients matching what was typed: the people who own a session or an invoice (whoever they are), then
 * the other clients in the directory, so a client with nothing yet can still be found and told so.
 * Those who owe come first, the most owed on top; then by name.
 *
 * @param string                         $term   What was typed.
 * @param array<int,array<string,mixed>> $owners Result of mankai_portal_payment_chooser_owners().
 * @param int                            $limit  Most people to return.
 * @return array<int,array<string,mixed>> Each: id, name, email, count, owed, total.
 */
function mankai_portal_payment_chooser_find_clients( $term, array $owners, $limit = 8 ) {
	$words = array_values( array_filter( explode( ' ', strtolower( trim( (string) preg_replace( '/\s+/', ' ', (string) $term ) ) ) ) ) );
	if ( ! $words ) {
		return array();
	}
	// Owners are matched on the name and email the Invoices list shows for them, with no lookup per person.
	$found = array();
	foreach ( $owners as $uid => $owner ) {
		if ( mankai_portal_payment_chooser_matches( $words, $owner['name'], $owner['email'] ) ) {
			$found[ $uid ] = $owner;
		}
	}
	$longest = array_reduce(
		$words,
		static function ( $carry, $word ) {
			return strlen( $word ) > strlen( (string) $carry ) ? $word : $carry;
		},
		''
	);
	foreach ( mankai_portal_payment_chooser_directory_users( $longest, 100 ) as $uid => $user ) {
		if ( isset( $found[ $uid ] ) ) {
			continue;
		}
		$person = mankai_admin_portal_person_picker_user( $user );
		if ( mankai_portal_payment_chooser_matches( $words, $person['name'], $person['email'] ) ) {
			// Found by first or last name: still the owner of anything they owe.
			$found[ $uid ] = array_merge(
				$owners[ $uid ] ?? array(
					'id'    => (int) $uid,
					'count' => 0,
					'owed'  => array(),
					'total' => 0.0,
				),
				$person
			);
		}
	}
	$found = array_values( $found );
	usort( $found, 'mankai_portal_payment_chooser_compare_people' );
	return array_slice( $found, 0, max( 1, (int) $limit ) );
}

/**
 * What a record shows as a row, or in the form's "Payment for" line: its title, whether it is a session
 * or an invoice, the session's date, the Invoices list's due line, and what is owed.
 *
 * @param array<string,mixed> $rec Invoices snapshot record.
 * @param int                 $now Timestamp for "now".
 * @return array<string,mixed> id, kind (session|invoice), kind_label, title, when, status, tone, owed, owed_raw, sub, client_id,
 *                              receipt_to (who the form offers to email a receipt, '' for nobody).
 */
function mankai_portal_payment_chooser_item_row( array $rec, $now ) {
	$id      = (int) $rec['id'];
	$session = 'sess' === $rec['k'];
	$title   = '' !== (string) $rec['n'] ? (string) $rec['n'] : ( $session ? __( '(untitled session)', 'mankai-crm' ) : __( '(untitled invoice)', 'mankai-crm' ) );
	$when    = '';
	if ( $session ) {
		$ts   = mankai_workspace_invoices_list_local_ts( (string) get_post_meta( $id, 'mankai_session_date', true ) );
		$when = $ts > 0 ? mankai_workspace_invoices_list_short_date( $ts, $now ) : '';
	}
	$status = mankai_workspace_invoices_list_status( $rec, $now );
	$owed   = max( 0.0, (float) $rec['rem'] );
	$kind   = $session ? __( 'Session', 'mankai-crm' ) : __( 'Invoice', 'mankai-crm' );

	return array(
		'id'         => $id,
		'kind'       => $session ? 'session' : 'invoice',
		'kind_label' => $kind,
		'title'      => $title,
		'when'       => $when,
		'status'     => (string) $status['text'],
		'tone'       => (string) $status['tone'],
		'owed'       => mankai_workspace_money_short( $owed, (string) $rec['cur'] ),
		'owed_raw'   => number_format( $owed, 2, '.', '' ),
		'sub'        => implode( ' · ', array_filter( array( $kind, $when, (string) $status['text'] ), 'strlen' ) ),
		'client_id'  => (int) $rec['uid'],
		'receipt_to' => function_exists( 'mankai_portal_payment_receipt_recipient_name' ) ? mankai_portal_payment_receipt_recipient_name( $id ) : '',
	);
}

/**
 * One session or invoice as the form's "Payment for" line shows it, for the invoice page's Record
 * payment (which names only the invoice). Null when the ID is not a session or an invoice.
 *
 * @param int $id Session or invoice post ID.
 * @return array<string,mixed>|null See mankai_portal_payment_chooser_item_row().
 */
function mankai_portal_payment_chooser_item_summary( $id ) {
	$id = absint( $id );
	if ( $id < 1 || ! in_array( get_post_type( $id ), mankai_portal_payment_chooser_payable_types(), true ) ) {
		return null;
	}
	$rec = mankai_workspace_invoices_snapshot_record( $id );
	if ( ! $rec && function_exists( 'mankai_workspace_invoices_invalidate_snapshot' ) ) {
		// The list is kept for a minute, and one made since by a path that does not clear it (a client's
		// booking, an import) is not on it yet: the form said "That session or invoice could not be loaded".
		mankai_workspace_invoices_invalidate_snapshot();
		$rec = mankai_workspace_invoices_snapshot_record( $id );
	}
	return $rec ? mankai_portal_payment_chooser_item_row( $rec, time() ) : null;
}
