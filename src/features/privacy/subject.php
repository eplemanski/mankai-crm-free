<?php
/**
 * Who a privacy request is about.
 *
 * WordPress hands every exporter and eraser one email address. This file turns it into the person
 * as Mankai knows them: the WordPress account with that address, the contact records and leads
 * that carry it, and the names they went by (so a name inside a record's title can be taken out).
 *
 * Matching is exact: the address is lower-cased and trimmed, nothing else. ava+wedding@x.test is
 * not ava@x.test, and a contact that belongs to a different account is never swept in because
 * it shares an address.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The placeholder address's domain is defined with the guard that keeps mail from it (it loads with the core files).
mankai_privacy_load( 'placeholder-mail.php' );

/**
 * The words that stand in for a person's name once it is erased.
 *
 * @return string
 */
function mankai_privacy_placeholder_name() {
	return __( 'Deleted client', 'mankai-crm' );
}

/**
 * The address an erased account is given. Unique per account, because WordPress refuses two users
 * with the same address, and never deliverable: no mail is sent to its domain (placeholder-mail.php).
 *
 * @param int $user_id Account id.
 * @return string
 */
function mankai_privacy_placeholder_email( $user_id ) {
	return 'deleted-client-' . absint( $user_id ) . '@' . mankai_privacy_placeholder_domain();
}

/**
 * Lower-cases and trims an email address; '' when it is not one.
 *
 * @param string $email Address as WordPress passed it.
 * @return string
 */
function mankai_privacy_clean_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	return is_email( $email ) ? $email : '';
}

/**
 * Whether an account is staff, whose data the erasers never touch.
 *
 * @param int $user_id Account id.
 * @return bool
 */
function mankai_privacy_user_is_staff( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return false;
	}
	foreach ( array( 'manage_options', 'edit_posts', 'mankai_portal_staff_access_project', 'mankai_portal_staff_access_invoice' ) as $cap ) {
		if ( user_can( $user_id, $cap ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Contact rows that carry the address (or the account), not merged away and not another account's.
 *
 * @param string $email   Clean address.
 * @param int    $user_id Account id, 0 for none.
 * @return array<int,array{id:int,name:string}> Contact id => id and display name; merged-away contacts included.
 */
function mankai_privacy_contacts_for( $email, $user_id ) {
	global $wpdb;
	if ( '' === $email || ! function_exists( 'mankai_contact_schema_ready' ) || ! mankai_contact_schema_ready() ) {
		return array();
	}
	$hash     = mankai_contact_email_hash( $email );
	$contacts = mankai_contacts_table();
	$emails   = mankai_contact_emails_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT DISTINCT c.id, c.wp_user_id, c.display_name FROM %i c LEFT JOIN %i e ON e.contact_id = c.id WHERE c.primary_email_hash = %s OR e.email_hash = %s OR ( %d > 0 AND c.wp_user_id = %d )',
			$contacts,
			$emails,
			$hash,
			$hash,
			$user_id,
			$user_id
		),
		ARRAY_A
	);
	$found = array();
	foreach ( (array) $rows as $row ) {
		$owner = (int) $row['wp_user_id'];
		if ( $owner > 0 && $owner !== $user_id ) {
			continue;
		}
		$found[ (int) $row['id'] ] = array(
			'id'   => (int) $row['id'],
			'name' => (string) $row['display_name'],
		);
	}
	if ( $found ) {
		$in = implode( ', ', array_fill( 0, count( $found ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in is a list of %d.
		$merged = $wpdb->get_results( $wpdb->prepare( "SELECT id, display_name FROM %i WHERE merged_into_contact_id IN ({$in})", array_merge( array( $contacts ), array_keys( $found ) ) ), ARRAY_A );
		foreach ( (array) $merged as $row ) {
			$found[ (int) $row['id'] ] = array(
				'id'   => (int) $row['id'],
				'name' => (string) $row['display_name'],
			);
		}
	}
	return $found;
}

/**
 * Lead post ids that carry the address or the account.
 *
 * @param string $email   Clean address.
 * @param int    $user_id Account id, 0 for none.
 * @return int[]
 */
function mankai_privacy_lead_ids_for( $email, $user_id ) {
	$subject = array(
		'email'   => $email,
		'user_id' => $user_id,
	);
	$types   = array( defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead' );
	$keys    = array(
		'user'  => 'client_user_id',
		'email' => array( 'client_email' ),
	);
	mankai_privacy_load( 'post-query.php' );
	return mankai_privacy_post_ids( $types, $subject, $keys );
}

/**
 * Names worth taking out of a record's title: long enough to be a name, and not the placeholder.
 *
 * @param string[] $names Candidate names.
 * @return string[]
 */
function mankai_privacy_usable_names( array $names ) {
	$out = array();
	foreach ( $names as $name ) {
		$name = trim( preg_replace( '/\s+/', ' ', (string) $name ) );
		if ( strlen( $name ) < 3 || false !== strpos( $name, '@' ) || mankai_privacy_placeholder_name() === $name ) {
			continue;
		}
		$out[ strtolower( $name ) ] = $name;
	}
	// Longest first, so "Ava Patel" goes before "Ava".
	usort(
		$out,
		static function ( $a, $b ) {
			return strlen( $b ) <=> strlen( $a );
		}
	);
	return array_values( $out );
}

/**
 * The person a request is about.
 *
 * @param string $email_address Address on the request.
 * @return array{email:string,hash:string,user_id:int,staff:bool,contacts:array<int,array{id:int,name:string}>,contact_ids:int[],lead_ids:int[],names:string[]}
 */
function mankai_privacy_subject( $email_address ) {
	$email   = mankai_privacy_clean_email( $email_address );
	$user    = '' !== $email ? get_user_by( 'email', $email ) : false;
	$user_id = $user ? (int) $user->ID : 0;
	$names   = array();
	if ( $user ) {
		$names[] = (string) $user->display_name;
		$first   = trim( (string) get_user_meta( $user_id, 'first_name', true ) );
		$last    = trim( (string) get_user_meta( $user_id, 'last_name', true ) );
		$names[] = trim( $first . ' ' . $last );
		$names[] = $first;
		$names[] = $last;
		$names[] = (string) get_user_meta( $user_id, 'nickname', true );
	}
	$contacts = mankai_privacy_contacts_for( $email, $user_id );
	foreach ( $contacts as $contact ) {
		$names[] = $contact['name'];
	}
	$lead_ids = '' !== $email || $user_id ? mankai_privacy_lead_ids_for( $email, $user_id ) : array();
	foreach ( $lead_ids as $lead_id ) {
		$names[] = (string) get_post_meta( $lead_id, 'mankai_client_name', true );
	}
	return array(
		'email'       => $email,
		'hash'        => '' !== $email ? hash( 'sha256', $email ) : '',
		'user_id'     => $user_id,
		'staff'       => mankai_privacy_user_is_staff( $user_id ),
		'contacts'    => $contacts,
		'contact_ids' => array_keys( $contacts ),
		'lead_ids'    => $lead_ids,
		'names'       => mankai_privacy_usable_names( $names ),
	);
}

/**
 * Takes the person's names out of a piece of text.
 *
 * One pass over the text, so the placeholder that goes in is never searched again: a person whose name
 * has the word "client" in it ("Client Smith") is not turned into "Deleted Deleted client". The
 * placeholder is also an alternative on its own, so text that already holds it (a second run) keeps it
 * as it is.
 *
 * @param string   $text  Text, such as a record's title.
 * @param string[] $names From mankai_privacy_subject()['names'].
 * @return string
 */
function mankai_privacy_scrub_names( $text, array $names ) {
	$text = (string) $text;
	if ( '' === $text || ! $names ) {
		return $text;
	}
	// Longest first, so "Ava Patel" is taken whole before "Ava" can take half of it.
	usort(
		$names,
		static function ( $a, $b ) {
			return strlen( $b ) <=> strlen( $a );
		}
	);
	$parts = array( preg_quote( mankai_privacy_placeholder_name(), '/' ) );
	foreach ( $names as $name ) {
		$parts[] = preg_quote( $name, '/' );
	}
	// Whole words only, so "Ann" does not turn "Annual" into "Deleted clientual".
	$replaced = preg_replace( '/(?<![\p{L}\p{N}])(?:' . implode( '|', $parts ) . ')(?![\p{L}\p{N}])/iu', mankai_privacy_placeholder_name(), $text );
	return is_string( $replaced ) ? $replaced : $text;
}

/**
 * The answer an eraser gives when the address belongs to a staff account.
 *
 * @return array<string,mixed>
 */
function mankai_privacy_refuse_staff() {
	return array(
		'items_removed'  => false,
		'items_retained' => false,
		'messages'       => array( __( 'This address belongs to a staff account, so Mankai did not erase anything for it. Remove or change that account in Users if you want it gone.', 'mankai-crm' ) ),
		'done'           => true,
	);
}

/**
 * An eraser's answer.
 *
 * @param bool     $removed  Whether anything was removed or made anonymous.
 * @param bool     $retained Whether anything had to be kept.
 * @param string[] $messages What the studio is told.
 * @param bool     $done     Whether there is no more to do.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_result( $removed, $retained, array $messages, $done ) {
	return array(
		'items_removed'  => (bool) $removed,
		'items_retained' => (bool) $retained,
		'messages'       => array_values( array_unique( array_filter( $messages ) ) ),
		'done'           => (bool) $done,
	);
}
