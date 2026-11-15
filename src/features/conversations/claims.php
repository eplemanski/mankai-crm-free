<?php
/**
 * Email claims: an anonymous visitor proves an address without enumeration.
 *
 * A conversation can start before anyone types an email. This file is the only
 * writer of `mankai_conversation_email_claims`. Submit always returns the same
 * accepted shape, whether or not the address matches a known contact, and
 * emails a six-digit code (claim-codes.php) that only the browser which asked
 * can type back. Verify is where identity is resolved — and `ambiguous` binds
 * nobody, because the old "oldest row wins" lookup is the bug this design
 * exists to prevent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/claims-submit.php';
require_once __DIR__ . '/claim-codes.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table
// names are prefix helpers; values go through $wpdb->prepare() / insert().

/**
 * Accepted submit result. Identical for every valid address.
 *
 * @return array{ok:true,message:string}
 */
function mankai_conv_claim_accepted_result() {
	return array(
		'ok'      => true,
		'message' => __( 'If that email is valid, a 6-digit code is on its way.', 'mankai-crm' ),
	);
}

/**
 * Submit an email claim for an anonymous (or unidentified) conversation.
 *
 * Does not reveal whether the address matches a contact. Identity is resolved
 * later, when the visitor types the emailed code back into the same browser.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $email           Address the visitor typed.
 * @param string $visitor_uuid    Visitor id the code is bound to; empty reads the signed chat cookie.
 * @return array{ok:true,message:string}|WP_Error
 */
function mankai_conv_submit_email_claim( $conversation_id, $email, $visitor_uuid = '' ) {
	$conversation_id = absint( $conversation_id );
	$email           = function_exists( 'sanitize_email' ) ? sanitize_email( (string) $email ) : strtolower( trim( (string) $email ) );

	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) || ! mankai_conv_get( $conversation_id ) ) {
		return new WP_Error( 'cp_conv_claim_conversation', __( 'That conversation is not available.', 'mankai-crm' ) );
	}
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'cp_conv_claim_email', __( 'Please enter a valid email address.', 'mankai-crm' ) );
	}

	$email = strtolower( trim( $email ) );
	$hash  = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', $email );
	if ( '' === $hash ) {
		return new WP_Error( 'cp_conv_claim_email', __( 'Please enter a valid email address.', 'mankai-crm' ) );
	}

	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		$limited = mankai_pi_rate_limit( 'conv_claim', array( mankai_pi_client_ip() ), 5, 900 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
	}

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return new WP_Error( 'cp_conv_claim_store', __( 'Could not start verification. Please try again.', 'mankai-crm' ) );
	}

	if ( '' === trim( (string) $visitor_uuid ) && function_exists( 'mankai_conv_public_visitor_payload' ) ) {
		$visitor      = mankai_conv_public_visitor_payload();
		$visitor_uuid = is_array( $visitor ) && empty( $visitor['unsigned'] ) ? (string) ( $visitor['visitor_uuid'] ?? '' ) : '';
	}
	if ( '' === trim( (string) $visitor_uuid ) || ! mankai_conv_claim_code_budget( 'send', $email ) ) {
		return new WP_Error( 'cp_conv_claim_rate', __( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' ) );
	}

	$claim_id = mankai_conv_claim_store_pending( $conversation_id, $email, $hash );
	if ( is_wp_error( $claim_id ) ) {
		return $claim_id;
	}

	$code = mankai_conv_claim_code_issue( $claim_id, $conversation_id, $visitor_uuid );

	mankai_conv_claim_mark_pending( $conversation_id );

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'claim_created',
			array( 'claim_id' => $claim_id ),
			array( 'actor_type' => 'client' )
		);
	}

	mankai_conv_claim_send_verify_mail( $email, $code, $conversation_id );

	return mankai_conv_claim_accepted_result();
}

/**
 * Resolve identity for a pending claim whose code was just typed by the browser it was sent for.
 *
 * Only mankai_conv_confirm_email_claim_code() (claim-codes.php) calls this, after the code checked out: it is the
 * proof that the visitor reads the claimed inbox. `ambiguous` sets `identity_state` and binds no contact.
 *
 * @param int $claim_id        Pending claim.
 * @param int $conversation_id The claim's conversation.
 * @return array{ok:bool,reason?:string,identity_state?:string,conversation_id?:int,outcome?:string,participant_id?:int}
 */
function mankai_conv_claim_verify_pending( $claim_id, $conversation_id ) {
	global $wpdb;

	$fail            = array(
		'ok'     => false,
		'reason' => 'invalid_or_expired',
	);
	$claim_id        = absint( $claim_id );
	$conversation_id = absint( $conversation_id );
	$claim           = $claim_id ? mankai_conv_claim_get( $claim_id ) : null;
	if ( ! is_array( $claim ) || 'pending' !== (string) ( $claim['state'] ?? '' ) || (int) $claim['conversation_id'] !== $conversation_id ) {
		return $fail;
	}

	$email    = (string) $claim['email'];
	$resolved = mankai_conv_claim_resolve_email( $email );
	$kind     = (string) ( $resolved['kind'] ?? 'none' );
	if ( ! in_array( $kind, array( 'none', 'single_lead', 'single_user', 'ambiguous' ), true ) ) {
		$kind = 'none';
	}

	if ( 'ambiguous' === $kind ) {
		return mankai_conv_claim_mark_ambiguous( $claim_id, $conversation_id, $resolved );
	}

	$now        = gmdate( 'Y-m-d H:i:s' );
	$contact_id = mankai_conv_claim_contact_for_resolution( $kind, $resolved, $email, (string) ( $claim['claimed_name'] ?? '' ) );
	if ( ! $contact_id ) {
		return $fail;
	}

	$bound = mankai_conv_bind_verified_identity( $conversation_id, $contact_id, 'verified' );
	if ( is_wp_error( $bound ) || empty( $bound['ok'] ) ) {
		return $fail;
	}

	$live_id = absint( $bound['conversation_id'] ?? $conversation_id );

	$wpdb->update(
		mankai_conv_claims_table(),
		array(
			'state'              => 'verified',
			'match_kind'         => $kind,
			'matched_contact_id' => $contact_id,
			'candidate_ids'      => null,
			'verified_at'        => $now,
		),
		array( 'id' => $claim_id ),
		array( '%s', '%s', '%d', '%s', '%s' ),
		array( '%d' )
	);

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$live_id,
			'claim_verified',
			array(
				'claim_id'   => $claim_id,
				'contact_id' => $contact_id,
				'match_kind' => $kind,
				'outcome'    => (string) ( $bound['outcome'] ?? '' ),
				'source_id'  => $conversation_id,
			),
			array( 'actor_type' => 'client' )
		);
	}

	return array(
		'ok'              => true,
		'identity_state'  => (string) ( $bound['identity_state'] ?? 'verified' ),
		'conversation_id' => $live_id,
		'outcome'         => (string) ( $bound['outcome'] ?? '' ),
		'participant_id'  => absint( $bound['participant_id'] ?? 0 ),
	);
}

/**
 * Record a verified address that matches more than one contact: binds nobody,
 * staff choose (mankai_conv_resolve_ambiguous()).
 *
 * @param int                 $claim_id        Claim ID.
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $resolved        Resolver result.
 * @return array{ok:bool,identity_state:string,conversation_id:int}
 */
function mankai_conv_claim_mark_ambiguous( $claim_id, $conversation_id, array $resolved ) {
	global $wpdb;

	$wpdb->update(
		mankai_conv_claims_table(),
		array(
			'state'              => 'verified',
			'match_kind'         => 'ambiguous',
			'matched_contact_id' => 0,
			'candidate_ids'      => mankai_conv_claim_candidate_json( $resolved ),
			'verified_at'        => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => absint( $claim_id ) ),
		array( '%s', '%s', '%d', '%s', '%s' ),
		array( '%d' )
	);
	mankai_conv_claim_set_identity( $conversation_id, 0, 'ambiguous', false );
	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event( $conversation_id, 'claim_ambiguous', array( 'claim_id' => absint( $claim_id ) ), array( 'actor_type' => 'client' ) );
	}
	return array(
		'ok'              => true,
		'identity_state'  => 'ambiguous',
		'conversation_id' => absint( $conversation_id ),
	);
}

/**
 * Staff chooses one contact for an ambiguous conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $contact_id      Chosen contact ID.
 * @return bool
 */
function mankai_conv_resolve_ambiguous( $conversation_id, $contact_id ) {
	$conversation_id = absint( $conversation_id );
	$contact_id      = absint( $contact_id );

	if ( ! mankai_conv_user_is_staff() ) {
		return false;
	}
	if ( ! $conversation_id || ! $contact_id || ! function_exists( 'mankai_conv_get' ) ) {
		return false;
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conversation ) ) {
		return false;
	}
	if ( ! mankai_conv_claim_contact_exists( $contact_id ) ) {
		return false;
	}

	$bound = mankai_conv_bind_verified_identity( $conversation_id, $contact_id, 'staff_linked' );
	if ( is_wp_error( $bound ) || empty( $bound['ok'] ) ) {
		return false;
	}

	$actor   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	$live_id = absint( $bound['conversation_id'] ?? $conversation_id );
	$claim   = mankai_conv_claim_latest( $conversation_id );
	if ( is_array( $claim ) ) {
		global $wpdb;
		$wpdb->update(
			mankai_conv_claims_table(),
			array(
				'state'              => 'verified',
				'match_kind'         => 'ambiguous',
				'matched_contact_id' => $contact_id,
				'resolved_by'        => $actor,
				'verified_at'        => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => absint( $claim['id'] ) ),
			array( '%s', '%s', '%d', '%d', '%s' ),
			array( '%d' )
		);
	}

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$live_id,
			'claim_verified',
			array(
				'contact_id' => $contact_id,
				'resolved'   => true,
				'outcome'    => (string) ( $bound['outcome'] ?? '' ),
				'source_id'  => $conversation_id,
			),
			array(
				'actor_type' => 'staff',
				'actor_id'   => $actor
			)
		);
	}

	return true;
}

/**
 * Promote this conversation in place, or merge it into the contact's canonical thread.
 *
 * CONTRACTS.md §1.4 rule 4. A dry-run that projects message loss, a sequence
 * collision, or an orphaned attachment refuses the merge rather than dropping rows.
 *
 * @param int    $conversation_id Conversation being verified or staff-resolved.
 * @param int    $contact_id      Bound contact.
 * @param string $identity_state  `verified` or `staff_linked` when promoting.
 * @return array{ok:bool,outcome:string,conversation_id:int,identity_state:string,participant_id?:int,source_id?:int}|WP_Error
 */
function mankai_conv_bind_verified_identity( $conversation_id, $contact_id, $identity_state = 'verified' ) {
	$conversation_id = absint( $conversation_id );
	$contact_id      = absint( $contact_id );
	$identity_state  = sanitize_key( (string) $identity_state );
	if ( ! in_array( $identity_state, array( 'verified', 'staff_linked' ), true ) ) {
		$identity_state = 'verified';
	}

	if ( ! $conversation_id || ! $contact_id ) {
		return new WP_Error( 'cp_conv_claim_bind', __( 'That conversation is not available.', 'mankai-crm' ) );
	}

	// The `mankai_conv_pre_claim_canonical` filter may name the contact's conversation in place of the lookup (test suite only: MANKAI_PHPUNIT_SEAMS).
	$canonical = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_canonical', null, $contact_id ) : null;
	if ( null === $canonical ) {
		$canonical = function_exists( 'mankai_conv_get_for_contact' ) ? mankai_conv_get_for_contact( $contact_id ) : 0;
	}
	$canonical = absint( $canonical );

	if ( ! $canonical ) {
		if ( ! mankai_conv_promote_anonymous( $conversation_id, $contact_id, $identity_state ) ) {
			return new WP_Error( 'cp_conv_claim_promote', __( 'Could not attach that identity.', 'mankai-crm' ) );
		}
		return array(
			'ok'              => true,
			'outcome'         => 'promoted',
			'conversation_id' => $conversation_id,
			'identity_state'  => $identity_state,
			'participant_id'  => mankai_conv_claim_client_participant_id( $conversation_id ),
		);
	}

	if ( $canonical === $conversation_id ) {
		return array(
			'ok'              => true,
			'outcome'         => 'canonical',
			'conversation_id' => $conversation_id,
			'identity_state'  => $identity_state,
			'participant_id'  => mankai_conv_claim_client_participant_id( $conversation_id ),
		);
	}

	// The `mankai_conv_pre_claim_merge` filter may do the merge in place of the engine (test suite only: MANKAI_PHPUNIT_SEAMS).
	$merged = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_merge', null, $conversation_id, $canonical ) : null;
	if ( null === $merged ) {
		if ( function_exists( 'mankai_conv_merge_dry_run' ) ) {
			$dry = mankai_conv_merge_dry_run( $conversation_id, $canonical );
			if ( is_array( $dry ) && ! empty( $dry['blocked'] ) ) {
				return new WP_Error(
					'cp_conv_merge_blocked',
					__( 'Could not merge the conversations.', 'mankai-crm' ),
					$dry
				);
			}
		}
		if ( ! function_exists( 'mankai_conv_merge_into' ) ) {
			return new WP_Error( 'cp_conv_merge_missing', __( 'Could not merge the conversations.', 'mankai-crm' ) );
		}
		$merged = mankai_conv_merge_into( $conversation_id, $canonical );
	}

	if ( is_wp_error( $merged ) ) {
		return $merged;
	}
	if ( false === $merged ) {
		return new WP_Error( 'cp_conv_merge_failed', __( 'Could not merge the conversations.', 'mankai-crm' ) );
	}

	return array(
		'ok'              => true,
		'outcome'         => 'merged',
		'conversation_id' => $canonical,
		'identity_state'  => 'verified',
		'source_id'       => $conversation_id,
		'participant_id'  => mankai_conv_claim_client_participant_id( $canonical ),
	);
}

/**
 * Attach a contact to an anonymous conversation and clear the visitor uuid.
 *
 * `visitor_uuid` must become SQL NULL (not '') so the unique index stays valid
 * for the next promoted conversation.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $contact_id      Contact ID.
 * @param string $identity_state  `verified` (default) or `staff_linked`.
 * @return bool
 */
function mankai_conv_promote_anonymous( $conversation_id, $contact_id, $identity_state = 'verified' ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$contact_id      = absint( $contact_id );
	if ( ! $conversation_id || ! $contact_id || ! function_exists( 'mankai_conv_get' ) ) {
		return false;
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conversation ) ) {
		return false;
	}
	if ( ! mankai_conv_claim_contact_exists( $contact_id ) ) {
		return false;
	}

	$email          = mankai_conv_claim_contact_email( $contact_id );
	$now            = gmdate( 'Y-m-d H:i:s' );
	$table          = mankai_conv_table();
	$identity_state = sanitize_key( (string) $identity_state );
	if ( ! in_array( $identity_state, array( 'verified', 'staff_linked' ), true ) ) {
		$identity_state = 'verified';
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table}
			 SET contact_id = %d, visitor_uuid = NULL, identity_state = %s, updated_at = %s
			 WHERE id = %d",
			$contact_id,
			$identity_state,
			$now,
			$conversation_id
		)
	);
	if ( false === $updated ) {
		return false;
	}

	mankai_conv_claim_bind_client_participant( $conversation_id, $contact_id, $email );

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'conversation_promoted',
			array( 'contact_id' => $contact_id ),
			array( 'actor_type' => 'system' )
		);
	}

	/**
	 * Fires when a conversation nobody could be identified in gets its contact
	 * (an email claim verified, or staff resolving an ambiguous one). Not on a
	 * merge into the contact's own conversation. The Messages workflow
	 * triggers listen (src/features/workflows/messages-triggers.php).
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param int    $contact_id      Its contact.
	 * @param string $identity_state  `verified` or `staff_linked`.
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- joins the Messages hook family (mankai_conversation_started, mankai_conversation_client_message); the prefix rename is one planned pass.
	do_action( 'mankai_conversation_identified', $conversation_id, $contact_id, $identity_state );

	return true;
}

/**
 * Load one claim row.
 *
 * @param int $claim_id Claim ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_claim_get( $claim_id ) {
	global $wpdb;

	$claim_id = absint( $claim_id );
	if ( ! $claim_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}
	$table = mankai_conv_claims_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $claim_id ), ARRAY_A );
	return is_array( $row ) ? $row : null;
}

/**
 * Most recent claim for a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_claim_latest( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}
	$table = mankai_conv_claims_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id DESC LIMIT 1", $conversation_id ),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Resolve an address. The `mankai_conv_pre_resolve_by_email` filter may answer in place of the contact lookup (test suite only: MANKAI_PHPUNIT_SEAMS).
 *
 * @param string $email Email address.
 * @return array{kind:string,contact_ids:int[],candidates:array<int,array<string,mixed>>}
 */
function mankai_conv_claim_resolve_email( $email ) {
	$resolved = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_resolve_by_email', null, $email ) : null;
	if ( is_array( $resolved ) ) {
		return $resolved;
	}
	if ( function_exists( 'mankai_contact_resolve_by_email' ) ) {
		return mankai_contact_resolve_by_email( $email, true );
	}
	return array(
		'kind'        => 'none',
		'contact_ids' => array(),
		'candidates'  => array(),
	);
}

/**
 * Contact ID for a non-ambiguous resolution, creating a row when needed.
 *
 * @param string              $kind     none|single_lead|single_user.
 * @param array<string,mixed> $resolved Resolver result.
 * @param string              $email    Claimed address.
 * @param string              $name     Claimed display name.
 * @return int
 */
function mankai_conv_claim_contact_for_resolution( $kind, array $resolved, $email, $name ) {
	$candidate  = isset( $resolved['candidates'][0] ) && is_array( $resolved['candidates'][0] ) ? $resolved['candidates'][0] : array();
	$contact_id = absint( $candidate['contact_id'] ?? 0 );
	if ( ! $contact_id && ! empty( $resolved['contact_ids'][0] ) ) {
		$contact_id = absint( $resolved['contact_ids'][0] );
	}

	$args = array(
		'email'        => $email,
		'display_name' => $name,
	);
	if ( 'single_user' === $kind && ! empty( $candidate['user_ids'][0] ) ) {
		$args['wp_user_id'] = absint( $candidate['user_ids'][0] );
	}
	if ( 'single_lead' === $kind && ! empty( $candidate['lead_ids'][0] ) ) {
		$args['lead_id'] = absint( $candidate['lead_ids'][0] );
	}

	// The `mankai_conv_pre_claim_contact` filter may create the contact in place of the contacts table (test suite only: MANKAI_PHPUNIT_SEAMS).
	$created = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_contact', null, $args ) : null;
	if ( null !== $created ) {
		return $contact_id ? $contact_id : (int) $created;
	}

	if ( $contact_id ) {
		return $contact_id;
	}
	if ( function_exists( 'mankai_contact_get_or_create' ) ) {
		return absint( mankai_contact_get_or_create( $args ) );
	}
	return 0;
}

/**
 * JSON array of candidate contact IDs.
 *
 * @param array<string,mixed> $resolved Resolver result.
 * @return string|null
 */
function mankai_conv_claim_candidate_json( array $resolved ) {
	$ids = array();
	if ( ! empty( $resolved['candidates'] ) && is_array( $resolved['candidates'] ) ) {
		foreach ( $resolved['candidates'] as $candidate ) {
			if ( ! is_array( $candidate ) ) {
				continue;
			}
			if ( ! empty( $candidate['contact_id'] ) ) {
				$ids[] = absint( $candidate['contact_id'] );
			}
		}
	}
	if ( empty( $ids ) && ! empty( $resolved['contact_ids'] ) && is_array( $resolved['contact_ids'] ) ) {
		$ids = array_map( 'absint', $resolved['contact_ids'] );
	}
	$ids = array_values( array_unique( array_filter( $ids ) ) );
	return empty( $ids ) ? null : wp_json_encode( $ids );
}

/**
 * First live client participant ID, or 0.
 *
 * @param int $conversation_id Conversation ID.
 * @return int
 */
function mankai_conv_claim_client_participant_id( $conversation_id ) {
	if ( ! function_exists( 'mankai_conv_get_participants' ) ) {
		return 0;
	}
	$clients = mankai_conv_get_participants( $conversation_id, 'client' );
	if ( empty( $clients[0]['id'] ) ) {
		return 0;
	}
	return absint( $clients[0]['id'] );
}

/**
 * Flip anonymous → claim_pending after a claim is stored.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_claim_mark_pending( $conversation_id ) {
	global $wpdb;

	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $conversation ) ) {
		return;
	}
	$current = (string) ( $conversation['identity_state'] ?? 'anonymous' );
	if ( ! in_array( $current, array( 'anonymous', 'asserted' ), true ) ) {
		return;
	}
	$now = gmdate( 'Y-m-d H:i:s' );
	$wpdb->update(
		mankai_conv_table(),
		array(
			'identity_state' => 'claim_pending',
			'updated_at'     => $now,
		),
		array( 'id' => absint( $conversation_id ) ),
		array( '%s', '%s' ),
		array( '%d' )
	);
}

/**
 * Set identity_state without binding a contact (ambiguous path).
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $contact_id      Contact ID (0 when unbound).
 * @param string $identity_state  New state.
 * @param bool   $clear_visitor   Whether to NULL visitor_uuid.
 * @return void
 */
function mankai_conv_claim_set_identity( $conversation_id, $contact_id, $identity_state, $clear_visitor ) {
	global $wpdb;

	$now   = gmdate( 'Y-m-d H:i:s' );
	$table = mankai_conv_table();
	if ( $clear_visitor ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				 SET contact_id = %d, visitor_uuid = NULL, identity_state = %s, updated_at = %s
				 WHERE id = %d",
				absint( $contact_id ),
				$identity_state,
				$now,
				absint( $conversation_id )
			)
		);
	} else {
		$wpdb->update(
			$table,
			array(
				'contact_id'     => absint( $contact_id ),
				'identity_state' => $identity_state,
				'updated_at'     => $now,
			),
			array( 'id' => absint( $conversation_id ) ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
	}
}

/**
 * Point the client participant at the bound contact.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $contact_id      Contact ID.
 * @param string $email           Contact email.
 * @return void
 */
function mankai_conv_claim_bind_client_participant( $conversation_id, $contact_id, $email ) {
	global $wpdb;

	$email = function_exists( 'sanitize_email' ) ? sanitize_email( $email ) : strtolower( trim( $email ) );
	$hash  = '';
	if ( '' !== $email ) {
		$hash = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( $email ) ) );
	}
	$parts = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $conversation_id, 'client' ) : array();

	if ( ! empty( $parts[0]['id'] ) ) {
		$wpdb->update(
			mankai_conv_participants_table(),
			array(
				'contact_id'    => absint( $contact_id ),
				'contact_email' => substr( $email, 0, 191 ),
				'email_hash'    => $hash,
			),
			array( 'id' => absint( $parts[0]['id'] ) ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
		return;
	}

	if ( function_exists( 'mankai_conv_add_participant' ) ) {
		mankai_conv_add_participant(
			$conversation_id,
			array(
				'party_type'    => 'client',
				'contact_id'    => $contact_id,
				'contact_email' => $email,
			)
		);
	}
}

/**
 * Whether a contact row exists (test map first, then the contacts module).
 *
 * @param int $contact_id Contact ID.
 * @return bool
 */
function mankai_conv_claim_contact_exists( $contact_id ) {
	$contact_id = absint( $contact_id );
	if ( ! $contact_id ) {
		return false;
	}
	// The `mankai_conv_pre_claim_contact_row` filter may answer with the contact's row in place of the table (test suite only: MANKAI_PHPUNIT_SEAMS).
	if ( is_array( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_contact_row', null, $contact_id ) : null ) ) {
		return true;
	}
	if ( function_exists( 'mankai_contact_get' ) ) {
		return null !== mankai_contact_get( $contact_id );
	}
	return false;
}

/**
 * Primary email for a contact.
 *
 * @param int $contact_id Contact ID.
 * @return string
 */
function mankai_conv_claim_contact_email( $contact_id ) {
	$contact_id = absint( $contact_id );
	$row        = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_contact_row', null, $contact_id ) : null;
	if ( is_array( $row ) ) {
		return (string) ( $row['primary_email'] ?? '' );
	}
	if ( function_exists( 'mankai_contact_get' ) ) {
		$row = mankai_contact_get( $contact_id );
		return is_array( $row ) ? (string) ( $row['primary_email'] ?? '' ) : '';
	}
	return '';
}

/**
 * Identify-verify body: the six-digit code and how to use it. No link: a link that confirms on a click hands the chat
 * to whoever typed the address. Presentation from style tokens.
 *
 * @param array<string, mixed> $args code (six digits; a sample when absent, for previews), palette.
 * @return string
 */
function mankai_conv_identify_render_html( array $args = array() ) {
	$tokens = function_exists( 'mankai_conv_mail_style_tokens' )
		? mankai_conv_mail_style_tokens( (string) ( $args['palette'] ?? '' ) )
		: array();
	$code   = (string) preg_replace( '/\D/', '', (string) ( $args['code'] ?? '123456' ) );
	$para   = static function ( $text, $mb ) use ( $tokens ) {
		return function_exists( 'mankai_conv_mail_body_p' )
			? mankai_conv_mail_body_p( $text, $tokens, $mb )
			: '<p>' . esc_html( $text ) . '</p>';
	};
	$out    = $para( __( 'Here is your code to confirm your email in the chat:', 'mankai-crm' ), '16' );
	$out   .= '<p style="margin:18px 0;font-size:32px;font-weight:700;letter-spacing:8px;color:#0a0a0a;">' . esc_html( substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ) ) . '</p>';
	$out   .= $para( __( 'Type it into the chat on our website. It works once, for the next 15 minutes.', 'mankai-crm' ), '16' );
	$out   .= $para( __( 'If you did not start this conversation, you can ignore this email. Nobody can join it without the code.', 'mankai-crm' ), '0' );
	return $out;
}

/**
 * Send the identify-verify email with its code. The code is in the body only: subjects are kept in the delivery log,
 * bodies never are, and retry is off so the code never sits in a mail-retry job payload.
 *
 * @param string $email           Recipient.
 * @param string $code            Six digits.
 * @param int    $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_claim_send_verify_mail( $email, $code, $conversation_id ) {
	// The `mankai_conv_pre_claim_verify_mail` filter may take the message in place of the mailer (test suite only: MANKAI_PHPUNIT_SEAMS).
	if ( null !== ( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_claim_verify_mail', null, $email, $code, $conversation_id ) : null ) ) {
		return;
	}

	$site    = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
	$subject = $site
		/* translators: %s: site name */
		? sprintf( __( 'Confirm your email to continue your conversation with %s', 'mankai-crm' ), $site )
		: __( 'Confirm your email to continue your conversation', 'mankai-crm' );

	$html = mankai_conv_identify_render_html( array( 'code' => (string) $code ) );

	// Always sent, whatever the template's on/off switch says (the visitor is
	// waiting for this code); its subject, sign-off and sender apply. No button.
	if ( function_exists( 'mankai_conv_send_client_mail' ) ) {
		mankai_conv_send_client_mail(
			$email,
			$subject,
			$html,
			array(
				'event_key'       => 'conversation_identify_verify',
				'conversation_id' => absint( $conversation_id ),
				'cta_url'         => '',
				// A sign-off saved with {{conversation_code}}, or the old link tag, shows the code too (mail-template.php).
				'event_context'   => array(
					'contact_name'      => $email,
					'contact_email'     => $email,
					'conversation_code' => substr( (string) $code, 0, 3 ) . ' ' . substr( (string) $code, 3 ),
				),
			)
		);
		return;
	}

	if ( ! function_exists( 'mankai_mail' ) ) {
		return;
	}
	mankai_mail(
		$email,
		$subject,
		$html,
		array(
			'event_key'       => 'conversation_identify_verify',
			'context_type'    => 'conversation',
			'context_id'      => absint( $conversation_id ),
			'conversation_id' => absint( $conversation_id ),
			'retry'           => false,
		)
	);
}
