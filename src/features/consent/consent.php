<?php
/**
 * The consent log: what a person agreed to about marketing email, when, where and in which words.
 *
 * Every change is a new row in `mankai_consent` (schema.php); nothing is ever updated in place, so the log is the
 * proof a studio shows when asked "how did you get my address and when did I agree". A person's current standing
 * (mankai_consent_state()) is read from their rows, newest first, together with the suppression list
 * (suppression.php), which is what actually stops a send.
 *
 * Free code: add-ons reach these through the Mankai API's contacts abilities, never directly.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The key an address is stored and looked up by: sha256 of the lower-cased, trimmed address.
 *
 * @param string $email Address.
 * @return string 64 hex characters, or '' for an empty address.
 */
function mankai_consent_email_hash( $email ) {
	$email = strtolower( trim( (string) $email ) );
	return '' === $email ? '' : hash( 'sha256', $email );
}

/**
 * An address as it is stored: lower-cased and trimmed, or '' when it is not an address.
 *
 * @param string $email Address.
 * @return string
 */
function mankai_consent_clean_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	return ( '' !== $email && strlen( $email ) <= 191 && is_email( $email ) ) ? $email : '';
}

/**
 * The actions a consent row records.
 *
 * @return string[]
 */
function mankai_consent_actions() {
	return array( 'given', 'confirmed', 'withdrawn' );
}

/**
 * The grounds a consent can rest on.
 *
 * @return string[]
 */
function mankai_consent_bases() {
	return array( 'express', 'soft-opt-in', 'implied-purchase', 'implied-inquiry', 'business' );
}

/**
 * Where a consent or a suppression can come from.
 *
 * @return string[]
 */
function mankai_consent_sources() {
	return array( 'inquiry-form', 'booking-form', 'signup-form', 'import', 'staff', 'preference-page', 'unsubscribe-link', 'one-click', 'sending-service', 'api' );
}

/**
 * The people an address is known as: the client account, the one lead and the one contact that carry it.
 *
 * Each is 0 when unknown or when more than one record matches (a guess would tie the log to the wrong person).
 *
 * @param string $email Clean address.
 * @return array{user_id:int,lead_id:int,contact_id:int}
 */
function mankai_consent_people_for( $email ) {
	$out = array(
		'user_id'    => 0,
		'lead_id'    => 0,
		'contact_id' => 0,
	);
	if ( '' === $email ) {
		return $out;
	}
	$user = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
	if ( $user && ! empty( $user->ID ) ) {
		$out['user_id'] = (int) $user->ID;
	}
	if ( function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$out['lead_id'] = (int) mankai_contact_find_unique_lead_id_by_email_ci( $email );
	}
	if ( function_exists( 'mankai_contact_ids_by_email' ) ) {
		$ids               = (array) mankai_contact_ids_by_email( $email, true );
		$out['contact_id'] = 1 === count( $ids ) ? (int) reset( $ids ) : 0;
	}
	return $out;
}

/**
 * A topic list as stored: comma-separated keys, '' for everything.
 *
 * @param mixed $topics string[] or a comma list.
 * @return string
 */
function mankai_consent_clean_topics( $topics ) {
	$list = is_array( $topics ) ? $topics : explode( ',', (string) $topics );
	$keep = array();
	foreach ( $list as $topic ) {
		$key = sanitize_key( (string) $topic );
		if ( '' === $key || in_array( $key, $keep, true ) ) {
			continue;
		}
		if ( strlen( implode( ',', array_merge( $keep, array( $key ) ) ) ) > 191 ) {
			break;
		}
		$keep[] = $key;
	}
	return implode( ',', $keep );
}

/**
 * The source a row records: one of mankai_consent_sources(), else what the caller is (a connected app, a person on
 * the staff), else ''.
 *
 * @param mixed  $source  Asked-for source.
 * @param string $via     Connection id.
 * @param int    $by_user Staff user.
 * @return string
 */
function mankai_consent_clean_source( $source, $via, $by_user ) {
	$source = sanitize_key( (string) $source );
	if ( in_array( $source, mankai_consent_sources(), true ) ) {
		return $source;
	}
	if ( '' !== $source ) {
		return '';
	}
	if ( '' !== $via ) {
		return 'api';
	}
	return $by_user > 0 ? 'staff' : '';
}

/**
 * The row mankai_consent_record() writes, or why not.
 *
 * @param array<string,mixed> $args See mankai_consent_record().
 * @return array<string,mixed>|WP_Error
 */
function mankai_consent_row_from_args( array $args ) {
	$email = mankai_consent_clean_email( $args['email'] ?? '' );
	if ( '' === $email ) {
		return new WP_Error( 'mankai_consent_bad_email', __( 'That is not an email address.', 'mankai-crm' ) );
	}
	$action = sanitize_key( (string) ( $args['action'] ?? 'given' ) );
	if ( ! in_array( $action, mankai_consent_actions(), true ) ) {
		return new WP_Error( 'mankai_consent_bad_action', __( 'A consent is given, confirmed or withdrawn.', 'mankai-crm' ) );
	}
	$basis = 'withdrawn' === $action ? '' : sanitize_key( (string) ( $args['basis'] ?? '' ) );
	if ( '' !== $basis && ! in_array( $basis, mankai_consent_bases(), true ) ) {
		return new WP_Error( 'mankai_consent_bad_basis', __( 'That is not a basis Mankai knows for a consent.', 'mankai-crm' ) );
	}
	$via     = substr( sanitize_text_field( (string) ( $args['via'] ?? '' ) ), 0, 64 );
	$by_user = absint( $args['by_user'] ?? 0 );
	$source  = mankai_consent_clean_source( $args['source'] ?? '', $via, $by_user );
	if ( '' === $source ) {
		return new WP_Error( 'mankai_consent_bad_source', __( 'Say where the consent came from (a form, an import, the studio, the unsubscribe link).', 'mankai-crm' ) );
	}
	$people  = mankai_consent_people_for( $email );
	$ip      = trim( (string) ( $args['ip'] ?? '' ) );
	$country = strtoupper( (string) ( $args['country'] ?? '' ) );
	return array(
		'email'           => $email,
		'email_hash'      => mankai_consent_email_hash( $email ),
		'contact_id'      => absint( $args['contact_id'] ?? 0 ) ? absint( $args['contact_id'] ) : $people['contact_id'],
		'lead_id'         => absint( $args['lead_id'] ?? 0 ) ? absint( $args['lead_id'] ) : $people['lead_id'],
		'user_id'         => absint( $args['user_id'] ?? 0 ) ? absint( $args['user_id'] ) : $people['user_id'],
		'first_name'      => mb_substr( sanitize_text_field( (string) ( $args['first_name'] ?? '' ) ), 0, 100 ),
		'action'          => $action,
		'basis'           => $basis,
		'source'          => $source,
		'wording'         => mb_substr( sanitize_textarea_field( (string) ( $args['wording'] ?? '' ) ), 0, 2000 ),
		'wording_version' => substr( sanitize_text_field( (string) ( $args['wording_version'] ?? '' ) ), 0, 40 ),
		'optout_offered'  => empty( $args['optout_offered'] ) ? 0 : 1,
		'topics'          => mankai_consent_clean_topics( $args['topics'] ?? array() ),
		'country'         => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
		'ip_hash'         => '' !== $ip ? hash( 'sha256', $ip . wp_salt() ) : '',
		'via'             => $via,
		'by_user'         => $by_user,
		'created_at'      => gmdate( 'Y-m-d H:i:s' ),
	);
}

/**
 * Write one consent row.
 *
 * @param array<string,mixed> $args email (required), action (given|confirmed|withdrawn, default given), basis, source,
 *                                  wording, first_name, wording_version, optout_offered (bool), topics (string[]),
 *                                  country, lead_id, user_id, contact_id, ip, via, by_user. lead_id, user_id and
 *                                  contact_id are filled from the address when not given.
 * @return int|WP_Error The row id.
 */
function mankai_consent_record( array $args ) {
	global $wpdb;
	$row = mankai_consent_row_from_args( $args );
	if ( is_wp_error( $row ) ) {
		return $row;
	}
	if ( ! mankai_consent_schema_ready() ) {
		return new WP_Error( 'mankai_consent_unavailable', __( 'The consent log could not be written. Try again.', 'mankai-crm' ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own append-only table.
	$ok = $wpdb->insert( mankai_consent_table(), $row, array( '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' ) );
	if ( ! $ok ) {
		return new WP_Error( 'mankai_consent_unavailable', __( 'The consent log could not be written. Try again.', 'mankai-crm' ) );
	}
	return (int) $wpdb->insert_id;
}

/**
 * A stored UTC time as ISO 8601, '' when none.
 *
 * @param string $value DATETIME.
 * @return string
 */
function mankai_consent_iso( $value ) {
	$value = (string) $value;
	if ( '' === $value || 0 === strpos( $value, '0000' ) ) {
		return '';
	}
	$time = strtotime( $value . ' UTC' );
	return false === $time ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $time );
}

/**
 * Rows of the log for an address, newest first, as stored (ip_hash left out).
 *
 * @param string $hash   mankai_consent_email_hash().
 * @param int    $limit  Most rows.
 * @param int    $offset Rows skipped.
 * @return array<int,array<string,mixed>>
 */
function mankai_consent_rows_for_hash( $hash, $limit, $offset = 0 ) {
	global $wpdb;
	if ( '' === $hash || ! mankai_consent_schema_known() ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, email_hash, contact_id, lead_id, user_id, first_name, action, basis, source, wording, wording_version, optout_offered, topics, country, via, by_user, created_at FROM %i WHERE email_hash = %s ORDER BY id DESC LIMIT %d OFFSET %d', mankai_consent_table(), $hash, max( 1, (int) $limit ), max( 0, (int) $offset ) ), ARRAY_A );
	return is_array( $rows ) ? $rows : array();
}

/**
 * One stored row as the history gives it: numbers as numbers, the topics as a list, the time as ISO 8601 UTC.
 *
 * @param array<string,mixed> $row Stored row.
 * @return array<string,mixed>
 */
function mankai_consent_shape_row( array $row ) {
	return array(
		'id'              => (int) $row['id'],
		'email'           => (string) $row['email'],
		'contact_id'      => (int) $row['contact_id'],
		'lead_id'         => (int) $row['lead_id'],
		'user_id'         => (int) $row['user_id'],
		'first_name'      => (string) $row['first_name'],
		'action'          => (string) $row['action'],
		'basis'           => (string) $row['basis'],
		'source'          => (string) $row['source'],
		'wording'         => (string) $row['wording'],
		'wording_version' => (string) $row['wording_version'],
		'optout_offered'  => ! empty( $row['optout_offered'] ),
		'topics'          => array_values( array_filter( explode( ',', (string) $row['topics'] ) ) ),
		'country'         => (string) $row['country'],
		'via'             => (string) $row['via'],
		'by_user'         => (int) $row['by_user'],
		'created_at'      => mankai_consent_iso( (string) $row['created_at'] ),
	);
}

/**
 * The log for an address, newest first.
 *
 * @param string $email Address.
 * @param int    $limit Most rows (1 to 200).
 * @return array<int,array<string,mixed>> Rows (mankai_consent_shape_row()), the IP's hash left out.
 */
function mankai_consent_history( $email, $limit = 20 ) {
	$rows = mankai_consent_rows_for_hash( mankai_consent_email_hash( $email ), min( 200, max( 1, (int) $limit ) ) );
	return array_map( 'mankai_consent_shape_row', $rows );
}

/**
 * Where an address stands on marketing email.
 *
 * `status` follows the newest row: given or confirmed is `subscribed`, withdrawn is `unsubscribed`, no row is `none`;
 * after a withdrawal only an express given row or a confirmed one makes it `subscribed` again
 * (mankai_consent_status_of_rows()). The basis, source, wording version, opt-out offer, topics and country are those
 * of the consent in force (the newest given row, else the newest confirmed one). `suppressed` says whether a
 * marketing email to the address would be stopped (suppression.php), whatever the log says.
 *
 * @param string $email Address.
 * @return array<string,mixed> { email, status, basis, source, given_at, confirmed_at, withdrawn_at, withdrawn_how,
 *                             wording_version, optout_offered, topics[], country, suppressed, suppression[] }.
 */
function mankai_consent_state( $email ) {
	$email = strtolower( trim( (string) $email ) );
	return mankai_consent_state_of_rows( $email, mankai_consent_rows_for_hash( mankai_consent_email_hash( $email ), mankai_consent_state_window() ) );
}

/**
 * How many of an address's newest rows its standing is read from.
 *
 * @return int
 */
function mankai_consent_state_window() {
	return 200;
}

/**
 * Where many addresses stand on marketing email (one page of a list), in two queries whatever their number: one for
 * their consent rows and one for their suppression rows (suppression.php). The older opt-out list is an option read
 * once.
 *
 * @param string[] $emails Addresses.
 * @return array<string,array<string,mixed>> Address (lower-cased, trimmed) => what mankai_consent_state() gives for
 *                                           it. Empty addresses are left out.
 */
function mankai_consent_state_many( array $emails ) {
	$by_hash = array();
	foreach ( $emails as $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' !== $email ) {
			$by_hash[ mankai_consent_email_hash( $email ) ] = $email;
		}
	}
	$rows = mankai_consent_rows_for_hashes( array_keys( $by_hash ), mankai_consent_state_window() );
	mankai_suppression_prime( array_keys( $by_hash ) );
	$out = array();
	foreach ( $by_hash as $hash => $email ) {
		$out[ $email ] = mankai_consent_state_of_rows( $email, $rows[ $hash ] ?? array() );
	}
	return $out;
}

/**
 * The newest rows of the log for many addresses, in one query: hash => rows, newest first, at most $limit each.
 *
 * Only the columns a standing is read from (mankai_consent_state_of_rows()) are fetched.
 *
 * @param string[] $hashes mankai_consent_email_hash() values.
 * @param int      $limit  Most rows per address.
 * @return array<string,array<int,array<string,mixed>>> Every hash asked for, [] when it has no row.
 */
function mankai_consent_rows_for_hashes( array $hashes, $limit ) {
	global $wpdb;
	$hashes = array_values( array_unique( array_filter( array_map( 'strval', $hashes ) ) ) );
	$out    = array_fill_keys( $hashes, array() );
	if ( ! $hashes || ! mankai_consent_schema_known() ) {
		return $out;
	}
	$marks = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; one %s per hash, every value prepared.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, email_hash, action, basis, source, wording_version, optout_offered, topics, country, created_at FROM %i WHERE email_hash IN ( {$marks} ) ORDER BY id DESC", array_merge( array( mankai_consent_table() ), $hashes ) ), ARRAY_A );
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		$hash = (string) $row['email_hash'];
		if ( isset( $out[ $hash ] ) && count( $out[ $hash ] ) < (int) $limit ) {
			$out[ $hash ][] = $row;
		}
	}
	return $out;
}

/**
 * Whether an address is subscribed, from its rows of the log (newest first).
 *
 * Until it withdraws, any given or confirmed row makes it `subscribed`. Once it has withdrawn, only the person's own
 * act takes that back: a ticked box (a given row on basis `express`) or a double opt-in click (`confirmed`). A given
 * row of any other basis (soft-opt-in and implied-inquiry are what Mankai's forms write when the box was left
 * unticked; implied-purchase, business, none) leaves it `unsubscribed`: doing nothing, or someone else typing the
 * address into a public form, never undoes a withdrawal.
 *
 * @param array<int,array<string,mixed>> $rows Rows of one address, newest first.
 * @return string `subscribed`, `unsubscribed` or `none` (no row).
 */
function mankai_consent_status_of_rows( array $rows ) {
	if ( ! $rows ) {
		return 'none';
	}
	foreach ( $rows as $row ) {
		$action = (string) ( $row['action'] ?? '' );
		if ( 'withdrawn' === $action ) {
			return 'unsubscribed';
		}
		if ( 'confirmed' === $action || ( 'given' === $action && 'express' === (string) ( $row['basis'] ?? '' ) ) ) {
			return 'subscribed';
		}
	}
	return 'subscribed';
}

/**
 * An address's standing from its rows of the log (newest first) and the suppression list.
 *
 * @param string                         $email Lower-cased, trimmed address.
 * @param array<int,array<string,mixed>> $rows  Its rows, newest first.
 * @return array<string,mixed> See mankai_consent_state().
 */
function mankai_consent_state_of_rows( $email, array $rows ) {
	$last = array();
	foreach ( $rows as $row ) {
		if ( ! isset( $last[ $row['action'] ] ) ) {
			$last[ $row['action'] ] = $row;
		}
	}
	$grant  = $last['given'] ?? ( $last['confirmed'] ?? array() );
	$status = mankai_consent_status_of_rows( $rows );
	$blocks = mankai_suppression_blocks( $email, 'marketing' );
	return array(
		'email'           => $email,
		'status'          => $status,
		'basis'           => (string) ( $grant['basis'] ?? '' ),
		'source'          => (string) ( $grant['source'] ?? '' ),
		'given_at'        => mankai_consent_iso( (string) ( $last['given']['created_at'] ?? '' ) ),
		'confirmed_at'    => mankai_consent_iso( (string) ( $last['confirmed']['created_at'] ?? '' ) ),
		'withdrawn_at'    => mankai_consent_iso( (string) ( $last['withdrawn']['created_at'] ?? '' ) ),
		'withdrawn_how'   => (string) ( $last['withdrawn']['source'] ?? '' ),
		'wording_version' => (string) ( $grant['wording_version'] ?? '' ),
		'optout_offered'  => ! empty( $grant['optout_offered'] ),
		'topics'          => array_values( array_filter( explode( ',', (string) ( $grant['topics'] ?? '' ) ) ) ),
		'country'         => (string) ( $grant['country'] ?? '' ),
		'suppressed'      => array() !== $blocks,
		'suppression'     => mankai_suppression_entries( $email ),
	);
}
