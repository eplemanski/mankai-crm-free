<?php
/**
 * The suppression list: the addresses Mankai sends nothing to on a stream, and why.
 *
 * One row per address and stream in `mankai_suppression` (schema.php). Stream `marketing` stops marketing email only;
 * stream `all` stops every email, the studio's service mail (invoices, booking confirmations) too. An unsubscribe or a
 * spam complaint stops marketing; a hard bounce or an address that does not work stops everything; the studio may stop
 * either. The older opt-out list of the reminder emails (option mankai_portal_email_optouts, src/features/email-events/
 * optout.php) keeps working as it did and counts as a `marketing` suppression here.
 *
 * mankai_mail() asks mankai_suppression_blocks() before every send (src/core/mail-streams.php); add-ons reach the list
 * through the Mankai API's contacts abilities.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Why an address can be on the list, and the stream each reason stops by default (`manual` is the studio's choice).
 *
 * @return array<string,string> Reason => stream.
 */
function mankai_suppression_reasons() {
	return array(
		'unsubscribed' => 'marketing',
		'complained'   => 'marketing',
		'bounced'      => 'all',
		'invalid'      => 'all',
		'manual'       => 'marketing',
	);
}

/**
 * The streams a suppression row can stop.
 *
 * @return string[]
 */
function mankai_suppression_streams() {
	return array( 'marketing', 'all' );
}

/**
 * Hashes looked up already in this request, and what they answered. Cleared by every change to the list.
 *
 * @param bool $clear Forget everything.
 * @return array<string,array<int,array{stream:string,reason:string,created_at:string}>>
 */
function &mankai_suppression_memo( $clear = false ) {
	static $memo = array();
	if ( $clear ) {
		$memo = array();
	}
	return $memo;
}

/**
 * The list's rows for an address (one query per address per request).
 *
 * @param string $hash mankai_consent_email_hash().
 * @return array<int,array{stream:string,reason:string,created_at:string}>
 */
function mankai_suppression_rows_for_hash( $hash ) {
	global $wpdb;
	$memo = &mankai_suppression_memo();
	if ( '' === $hash ) {
		return array();
	}
	if ( isset( $memo[ $hash ] ) ) {
		return $memo[ $hash ];
	}
	$rows = array();
	if ( mankai_consent_schema_known() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read once per address per request.
		$found = $wpdb->get_results( $wpdb->prepare( 'SELECT stream, reason, created_at FROM %i WHERE email_hash = %s ORDER BY id ASC', mankai_suppression_table(), $hash ), ARRAY_A );
		$rows  = is_array( $found ) ? $found : array();
	}
	$memo[ $hash ] = $rows;
	return $rows;
}

/**
 * Read the list's rows for many addresses in one query, so that mankai_suppression_blocks() and
 * mankai_suppression_entries() ask nothing more of the database about them in this request (a page of a list).
 *
 * @param string[] $hashes mankai_consent_email_hash() values; those looked up already are skipped.
 * @return void
 */
function mankai_suppression_prime( array $hashes ) {
	global $wpdb;
	$memo   = &mankai_suppression_memo();
	$hashes = array_values( array_diff( array_unique( array_filter( array_map( 'strval', $hashes ) ) ), array_map( 'strval', array_keys( $memo ) ) ) );
	if ( ! $hashes ) {
		return;
	}
	$found = array_fill_keys( $hashes, array() );
	if ( mankai_consent_schema_known() ) {
		$marks = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; one %s per hash, every value prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT email_hash, stream, reason, created_at FROM %i WHERE email_hash IN ( {$marks} ) ORDER BY id ASC", array_merge( array( mankai_suppression_table() ), $hashes ) ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$hash = (string) $row['email_hash'];
			if ( isset( $found[ $hash ] ) ) {
				unset( $row['email_hash'] );
				$found[ $hash ][] = $row;
			}
		}
	}
	foreach ( $found as $hash => $rows ) {
		$memo[ $hash ] = $rows;
	}
}

/**
 * When the address went on the older opt-out list of the reminder emails, or 0.
 *
 * @param string $email Address.
 * @return int Unix time.
 */
function mankai_suppression_old_optout_time( $email ) {
	if ( ! function_exists( 'mankai_portal_email_events_optout_hash' ) || ! function_exists( 'mankai_portal_email_events_optout_list' ) ) {
		return 0;
	}
	$handle = mankai_portal_email_events_optout_hash( $email );
	if ( '' === $handle ) {
		return 0;
	}
	$list = mankai_portal_email_events_optout_list();
	return isset( $list[ $handle ] ) ? max( 1, (int) $list[ $handle ] ) : 0;
}

/**
 * The reasons that stop a send to this address on this stream, [] when it may go.
 *
 * `marketing`: any row of the address (a stream `all` row stops marketing too), or the older opt-out list. `service`:
 * only stream `all` rows; service mail is never stopped by a marketing opt-out.
 *
 * @param string $email  Address.
 * @param string $stream `marketing` or `service` (anything else is `service`).
 * @return string[] Reasons, each once.
 */
function mankai_suppression_blocks( $email, $stream ) {
	$marketing = 'marketing' === $stream;
	$reasons   = array();
	foreach ( mankai_suppression_rows_for_hash( mankai_consent_email_hash( $email ) ) as $row ) {
		if ( $marketing || 'all' === $row['stream'] ) {
			$reasons[] = (string) $row['reason'];
		}
	}
	if ( $marketing && mankai_suppression_old_optout_time( $email ) > 0 ) {
		$reasons[] = 'unsubscribed';
	}
	return array_values( array_unique( $reasons ) );
}

/**
 * The list's entries for an address, the older opt-out list's included, oldest first.
 *
 * @param string $email Address.
 * @return array<int,array{stream:string,reason:string,created_at:string}> created_at as ISO 8601 UTC.
 */
function mankai_suppression_entries( $email ) {
	$out = array();
	foreach ( mankai_suppression_rows_for_hash( mankai_consent_email_hash( $email ) ) as $row ) {
		$out[] = array(
			'stream'     => (string) $row['stream'],
			'reason'     => (string) $row['reason'],
			'created_at' => mankai_consent_iso( (string) $row['created_at'] ),
		);
	}
	$old = mankai_suppression_old_optout_time( $email );
	if ( $old > 0 ) {
		$out[] = array(
			'stream'     => 'marketing',
			'reason'     => 'unsubscribed',
			'created_at' => gmdate( 'Y-m-d\TH:i:s\Z', $old ),
		);
	}
	return $out;
}

/**
 * The reasons for many addresses at once, in one query.
 *
 * @param string[] $emails Addresses.
 * @param string   $stream `marketing` or `service`.
 * @return array<string,string[]> Address (lower-cased, trimmed) => reasons ([] when a send may go).
 */
function mankai_suppression_check_many( array $emails, $stream ) {
	global $wpdb;
	$marketing = 'marketing' === $stream;
	$by_hash   = array();
	$out       = array();
	foreach ( $emails as $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email || isset( $out[ $email ] ) ) {
			continue;
		}
		$out[ $email ]                                  = array();
		$by_hash[ mankai_consent_email_hash( $email ) ] = $email;
	}
	if ( $by_hash && mankai_consent_schema_known() ) {
		$hashes = array_keys( $by_hash );
		$marks  = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one %s per hash, every value prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT email_hash, stream, reason FROM %i WHERE email_hash IN ( {$marks} )", array_merge( array( mankai_suppression_table() ), $hashes ) ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$email = $by_hash[ (string) $row['email_hash'] ] ?? '';
			if ( '' !== $email && ( $marketing || 'all' === $row['stream'] ) ) {
				$out[ $email ][] = (string) $row['reason'];
			}
		}
	}
	foreach ( $out as $email => $reasons ) {
		if ( $marketing && mankai_suppression_old_optout_time( $email ) > 0 ) {
			$reasons[] = 'unsubscribed';
		}
		$out[ $email ] = array_values( array_unique( $reasons ) );
	}
	return $out;
}

/**
 * Put an address on the list. Idempotent per address and stream: a second call for the same pair changes nothing.
 *
 * Reason `unsubscribed` also writes a consent `withdrawn` row and fires client.unsubscribed; `complained` does the
 * same and fires email.complained; `bounced` fires email.bounced (the events only when something listens).
 *
 * @param string              $email  Address.
 * @param string              $reason unsubscribed, complained, bounced, invalid or manual.
 * @param array<string,mixed> $args   stream (default from the reason), source, detail, via, by_user, kind (a
 *                                    bounce's hard|soft, for email.bounced; default hard).
 * @return bool True when a row was added.
 */
function mankai_suppression_add( $email, $reason, array $args = array() ) {
	global $wpdb;
	$email   = mankai_consent_clean_email( $email );
	$reasons = mankai_suppression_reasons();
	$reason  = sanitize_key( (string) $reason );
	if ( '' === $email || ! isset( $reasons[ $reason ] ) || ! mankai_consent_schema_ready() ) {
		return false;
	}
	$stream  = in_array( $args['stream'] ?? '', mankai_suppression_streams(), true ) ? (string) $args['stream'] : $reasons[ $reason ];
	$hash    = mankai_consent_email_hash( $email );
	$via     = substr( sanitize_text_field( (string) ( $args['via'] ?? '' ) ), 0, 64 );
	$by_user = absint( $args['by_user'] ?? 0 );
	$source  = mankai_consent_clean_source( $args['source'] ?? '', $via, $by_user );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; a fresh read before a write.
	$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email_hash = %s AND stream = %s', mankai_suppression_table(), $hash, $stream ) );
	if ( $known ) {
		return false;
	}
	$row = array(
		'email'      => $email,
		'email_hash' => $hash,
		'stream'     => $stream,
		'reason'     => $reason,
		'source'     => $source,
		'detail'     => mb_substr( sanitize_text_field( (string) ( $args['detail'] ?? '' ) ), 0, 191 ),
		'via'        => $via,
		'by_user'    => $by_user,
		'created_at' => gmdate( 'Y-m-d H:i:s' ),
	);
	// The unique key (email_hash, stream) turns a second writer at the same moment into a failed insert: not added.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
	$added = (bool) $wpdb->insert( mankai_suppression_table(), $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ) );
	mankai_suppression_memo( true );
	if ( $added ) {
		mankai_suppression_after_add( $email, $reason, $stream, $row['source'], $args );
	}
	return $added;
}

/**
 * What a new row brings with it: the consent log's `withdrawn` row and the events.
 *
 * @param string              $email  Clean address.
 * @param string              $reason Reason.
 * @param string              $stream Stream.
 * @param string              $source Source.
 * @param array<string,mixed> $args   mankai_suppression_add() arguments.
 * @return void
 */
function mankai_suppression_after_add( $email, $reason, $stream, $source, array $args ) {
	if ( ! in_array( $reason, array( 'unsubscribed', 'complained', 'bounced' ), true ) ) {
		return;
	}
	if ( 'bounced' !== $reason ) {
		mankai_consent_record(
			array(
				'email'   => $email,
				'action'  => 'withdrawn',
				'source'  => '' !== $source ? $source : ( 'complained' === $reason ? 'sending-service' : 'unsubscribe-link' ),
				'via'     => (string) ( $args['via'] ?? '' ),
				'by_user' => absint( $args['by_user'] ?? 0 ),
			)
		);
	}
	$who  = mankai_suppression_event_people( $email );
	$data = array(
		'client_id'  => $who['client_id'],
		'lead_id'    => $who['lead_id'],
		// Names the person when no id does (a sign-up, an address two leads share) without the address itself.
		'email_hash' => mankai_consent_email_hash( $email ),
		'source'     => $source,
	);
	if ( 'bounced' === $reason ) {
		mankai_consent_emit( 'email.bounced', $data + array( 'kind' => 'soft' === ( $args['kind'] ?? '' ) ? 'soft' : 'hard' ) );
		return;
	}
	mankai_consent_emit( 'client.unsubscribed', $data + array( 'stream' => $stream ) );
	if ( 'complained' === $reason ) {
		mankai_consent_emit( 'email.complained', $data );
	}
}

/**
 * The client account (not a staff one) and the one lead an address belongs to, for an event (ids only).
 *
 * @param string $email Clean address.
 * @return array{client_id:int,lead_id:int}
 */
function mankai_suppression_event_people( $email ) {
	$user   = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
	$client = ( $user && ! empty( $user->ID ) && ! user_can( $user, 'manage_options' ) ) ? (int) $user->ID : 0;
	$lead   = function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ? (int) mankai_contact_find_unique_lead_id_by_email_ci( $email ) : 0;
	return array(
		'client_id' => $client,
		'lead_id'   => $lead,
	);
}

/**
 * Hand an event to the Mankai API's catalog, when something listens to it (the API reads nothing otherwise).
 *
 * @param string              $event Event name.
 * @param array<string,mixed> $data  Its fields (ids only).
 * @return void
 */
function mankai_consent_emit( $event, array $data ) {
	if ( ! has_action( 'mankai/event/' . $event ) && ! has_action( 'mankai/event' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_api_emit' ) && function_exists( 'mankai_api_load' ) ) {
		mankai_api_load();
	}
	if ( function_exists( 'mankai_api_emit' ) ) {
		mankai_api_emit( $event, $data );
	}
}

/**
 * Take an address off the list.
 *
 * @param string $email  Address.
 * @param string $stream `marketing`, `all`, or '' for every stream.
 * @return int Rows removed (the older opt-out list's entry counts as one).
 */
function mankai_suppression_remove( $email, $stream = '' ) {
	$removed = mankai_suppression_remove_hash( mankai_consent_email_hash( $email ), $stream );
	if ( in_array( $stream, array( '', 'marketing' ), true ) && mankai_suppression_forget_old_optout( $email ) ) {
		++$removed;
	}
	return $removed;
}

/**
 * Take the rows of an address's hash off the list (a row whose address a privacy erase blanked has only its hash).
 *
 * @param string $hash   mankai_consent_email_hash().
 * @param string $stream `marketing`, `all`, or '' for every stream.
 * @return int Rows removed.
 */
function mankai_suppression_remove_hash( $hash, $stream = '' ) {
	global $wpdb;
	$hash = strtolower( (string) $hash );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) || ! mankai_consent_schema_known() ) {
		return 0;
	}
	$where = array( 'email_hash' => $hash );
	if ( '' !== $stream ) {
		if ( ! in_array( $stream, mankai_suppression_streams(), true ) ) {
			return 0;
		}
		$where['stream'] = $stream;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$removed = $wpdb->delete( mankai_suppression_table(), $where, array_fill( 0, count( $where ), '%s' ) );
	mankai_suppression_memo( true );
	return max( 0, (int) $removed );
}

/**
 * Take an address off the older opt-out list of the reminder emails, under that list's lock.
 *
 * @param string $email Address.
 * @return bool True when it was on it.
 */
function mankai_suppression_forget_old_optout( $email ) {
	if ( mankai_suppression_old_optout_time( $email ) <= 0 ) {
		return false;
	}
	$locked = function_exists( 'mankai_portal_lock_acquire' ) && mankai_portal_lock_acquire( 'mankai_email_optout_list', 10 );
	try {
		if ( function_exists( 'mankai_portal_option_cache_forget' ) ) {
			mankai_portal_option_cache_forget( 'mankai_portal_email_optouts' );
		}
		$list = mankai_portal_email_events_optout_list();
		unset( $list[ mankai_portal_email_events_optout_hash( $email ) ] );
		update_option( 'mankai_portal_email_optouts', $list, false );
	} finally {
		if ( $locked ) {
			mankai_portal_lock_release( 'mankai_email_optout_list' );
		}
	}
	mankai_suppression_memo( true );
	return true;
}

/**
 * Rows of the list, for an add-on keeping its own copy: oldest first, so paging after `since` stays stable.
 *
 * @param array<string,mixed> $args since (ISO 8601: rows added since), page (from 1), per_page (1 to 1000, default
 *                                  100), stream (`marketing`, `all`, or '' for both).
 * @return array{rows:array<int,array{email:string,stream:string,reason:string,source:string,created_at:string}>,total:int}
 *         An address a privacy erase blanked comes back as ''.
 */
function mankai_suppression_rows( array $args ) {
	$found = mankai_suppression_query( $args, false );
	$rows  = array();
	foreach ( $found['rows'] as $row ) {
		$rows[] = array(
			'email'      => (string) $row['email'],
			'stream'     => (string) $row['stream'],
			'reason'     => (string) $row['reason'],
			'source'     => (string) $row['source'],
			'created_at' => mankai_consent_iso( (string) $row['created_at'] ),
		);
	}
	return array(
		'rows'  => $rows,
		'total' => $found['total'],
	);
}

/**
 * One page of the list, with its total.
 *
 * @param array<string,mixed> $args   See mankai_suppression_rows().
 * @param bool                $newest Newest first (the studio's view) instead of oldest first.
 * @return array{rows:array<int,array<string,mixed>>,total:int} Stored rows.
 */
function mankai_suppression_query( array $args, $newest ) {
	global $wpdb;
	$empty = array(
		'rows'  => array(),
		'total' => 0,
	);
	if ( ! mankai_consent_schema_known() ) {
		return $empty;
	}
	$per_page = min( 1000, max( 1, (int) ( $args['per_page'] ?? 100 ) ) );
	$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
	$since    = '' !== (string) ( $args['since'] ?? '' ) ? strtotime( (string) $args['since'] ) : 0;
	$stream   = in_array( $args['stream'] ?? '', mankai_suppression_streams(), true ) ? (string) $args['stream'] : '';
	$where    = 'created_at >= %s' . ( '' !== $stream ? ' AND stream = %s' : '' );
	$values   = array_merge( array( mankai_suppression_table(), gmdate( 'Y-m-d H:i:s', $since ? $since : 0 ) ), '' !== $stream ? array( $stream ) : array() );
	$order    = $newest ? 'DESC' : 'ASC';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; $where and $order are fixed text, every value prepared (one list).
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $values ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, email, email_hash, stream, reason, source, detail, via, by_user, created_at FROM %i WHERE {$where} ORDER BY id {$order} LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	return array(
		'rows'  => is_array( $rows ) ? $rows : array(),
		'total' => $total,
	);
}
