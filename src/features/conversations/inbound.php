<?php
/**
 * Inbound form and booking submissions become conversations.
 *
 * Creation is explicit: this file is the only writer that turns a public
 * enquiry into a conversation row. Identity goes through
 * `mankai_contact_resolve_by_email()` — an ambiguous match never binds a contact.
 * Posting the message fires `mankai_conversation_message_received`, which the
 * notification engine already listens on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/automated-mail.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table
// names are prefix helpers; values go through $wpdb->prepare().
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- mankai_conv_ is the conversations prefix.

/**
 * Turn a form or booking submission, or an email, into a conversation message.
 *
 * A message that arrived as email passes `headers` (its raw header block, lines or a name => value map; an empty
 * array when there are none) and is judged by mankai_conv_automated_mail_reason(): automated mail from a sender the
 * studio has no record of starts nothing and comes back with `refused` (the reason), and the caller must not make
 * a lead of it. From a client, a lead or an existing conversation it is handled like any message, `automated`
 * holds the reason, and the caller must not answer it. A form, a booking or the chat passes no `headers`.
 * Only a sender with identity proof pins `ctx_session_id` / `ctx_project_id` to the thread: an asserted email
 * could name anyone's session.
 *
 * @param array<string,mixed> $args email, display_name, body_text, subject,
 *                                  origin, lead_id, wp_user_id, identity_proof,
 *                                  visitor_uuid, headers, ctx_*.
 * @return array{conversation_id:int,message_id:int,contact_id:int,identity_state:string,automated?:string,refused?:string}
 */
function mankai_conv_ingest_submission( array $args ) {
	$empty = array(
		'conversation_id' => 0,
		'message_id'      => 0,
		'contact_id'      => 0,
		'identity_state'  => '',
	);

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $empty;
	}

	$email = function_exists( 'sanitize_email' ) ? sanitize_email( (string) ( $args['email'] ?? '' ) ) : strtolower( trim( (string) ( $args['email'] ?? '' ) ) );
	if ( ! is_email( $email ) ) {
		return $empty;
	}

	$name   = sanitize_text_field( (string) ( $args['display_name'] ?? '' ) );
	$origin = sanitize_key( (string) ( $args['origin'] ?? 'form' ) );
	if ( function_exists( 'mankai_conv_origins' ) && ! in_array( $origin, mankai_conv_origins(), true ) ) {
		$origin = 'form';
	}

	$lead_id    = absint( $args['lead_id'] ?? 0 );
	$wp_user_id = absint( $args['wp_user_id'] ?? 0 );
	$subject    = sanitize_text_field( (string) ( $args['subject'] ?? '' ) );

	$resolved = array(
		'kind'        => 'none',
		'contact_ids' => array(),
		'candidates'  => array(),
	);
	// The `mankai_conv_pre_resolve_by_email` filter may answer in place of the contact lookup (test suite only: MANKAI_PHPUNIT_SEAMS).
	$maybe = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_resolve_by_email', null, $email ) : null;
	if ( is_array( $maybe ) ) {
		$resolved = $maybe;
	} elseif ( function_exists( 'mankai_contact_resolve_by_email' ) ) {
		$resolved = mankai_contact_resolve_by_email( $email );
	}
	$kind = (string) ( $resolved['kind'] ?? 'none' );
	if ( ! in_array( $kind, array( 'none', 'single_lead', 'single_user', 'ambiguous' ), true ) ) {
		$kind = 'none';
	}

	$automated = array_key_exists( 'headers', $args ) ? mankai_conv_automated_mail_reason( $email, $args['headers'] ) : '';
	if ( '' !== $automated && ! mankai_conv_inbound_sender_is_known( $email, $kind, $resolved ) ) {
		mankai_conv_inbound_log_refused( $email, $name, $subject, $automated );
		return array_merge( $empty, array( 'refused' => $automated ) );
	}

	$has_proof       = mankai_conv_inbound_has_identity_proof( $args );
	$contact_id      = 0;
	$identity_state  = 'asserted';
	$conversation_id = 0;

	if ( 'ambiguous' === $kind ) {
		// Never pick a contact. Staff resolve via mankai_conv_resolve_ambiguous().
		$identity_state  = 'ambiguous';
		$conversation_id = mankai_conv_inbound_get_or_create_ambiguous( $email, $subject, $origin, $resolved, $name );
	} elseif ( $has_proof ) {
		$identity_state = 'verified';
		$contact_id     = mankai_conv_inbound_contact_for_resolution( $kind, $resolved, $email, $name, $lead_id, $wp_user_id );
		if ( ! $contact_id ) {
			return $empty;
		}
		$conversation_id = mankai_conv_get_or_create_for_contact(
			$contact_id,
			array(
				'origin'         => $origin,
				'subject'        => $subject,
				'identity_state' => 'verified',
			)
		);
	} else {
		// Unproven email never writes into a canonical conversation.
		$identity_state  = 'asserted';
		$contact_id      = 0;
		$conversation_id = mankai_conv_inbound_get_or_create_asserted( $email, $subject, $origin, $name, $args );
	}

	if ( ! $conversation_id ) {
		return $empty;
	}

	$participant_user = $has_proof ? $wp_user_id : 0;
	mankai_conv_inbound_ensure_client_participant( $conversation_id, $contact_id, $email, $name, $participant_user );
	mankai_conv_inbound_ensure_staff_participants( $conversation_id );

	$message_id = mankai_conv_post_message( $conversation_id, array_merge( mankai_conv_inbound_message_args( $args, $conversation_id, $name, $subject, $origin ), array( 'ctx_auth' => $has_proof ? 'session' : 'asserted' ) ) );

	if ( $lead_id && function_exists( 'update_post_meta' ) ) {
		update_post_meta( $lead_id, '_mankai_conversation_id', $conversation_id );
	}
	if ( $has_proof && ! empty( $args['ctx_session_id'] ) && function_exists( 'update_post_meta' ) ) {
		update_post_meta( absint( $args['ctx_session_id'] ), '_mankai_conversation_id', $conversation_id );
	}
	if ( $has_proof && ! empty( $args['ctx_project_id'] ) && function_exists( 'update_post_meta' ) ) {
		update_post_meta( absint( $args['ctx_project_id'] ), '_mankai_conversation_id', $conversation_id );
	}

	return array(
		'conversation_id' => $conversation_id,
		'message_id'      => $message_id,
		'contact_id'      => $contact_id,
		'identity_state'  => $identity_state,
		'automated'       => $automated,
	);
}

/**
 * The client message an enquiry posts, except how far its sender is trusted (ctx_auth, which the caller sets
 * from the identity proof): its text (the subject when it has none), where it came from, and the client
 * participant it is written by.
 *
 * @param array<string,mixed> $args            Ingest args (body_text, ctx_*).
 * @param int                 $conversation_id Conversation the message goes into.
 * @param string              $name            Sender's name.
 * @param string              $subject         Subject.
 * @param string              $origin          Origin key.
 * @return array<string,mixed> Args for mankai_conv_post_message().
 */
function mankai_conv_inbound_message_args( array $args, $conversation_id, $name, $subject, $origin ) {
	$body = (string) ( $args['body_text'] ?? '' );
	if ( '' === trim( $body ) ) {
		$body = $subject;
	}

	$msg_args = array(
		'kind'            => 'message',
		'author_type'     => 'client',
		'author_label'    => $name,
		'body_text'       => $body,
		'client_msg_uuid' => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'inbound-', true ),
		'ctx_surface'     => sanitize_key( (string) ( $args['ctx_surface'] ?? $origin ) ),
		'ctx_object_type' => sanitize_key( (string) ( $args['ctx_object_type'] ?? '' ) ),
		'ctx_object_id'   => absint( $args['ctx_object_id'] ?? 0 ),
		'ctx_project_id'  => absint( $args['ctx_project_id'] ?? 0 ),
		'ctx_session_id'  => absint( $args['ctx_session_id'] ?? 0 ),
		'ctx_title'       => sanitize_text_field( (string) ( $args['ctx_title'] ?? $subject ) ),
	);
	if ( function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$author_pid = mankai_conv_claim_client_participant_id( $conversation_id );
		if ( $author_pid ) {
			$msg_args['author_participant_id'] = $author_pid;
		}
	}
	return $msg_args;
}

/**
 * The identity proof a public form or booking may give for the visitor behind it: the signed-in session, and only
 * when the visitor is signed in as the client account the address belongs to.
 *
 * A typed address proves nothing, and a studio account is never a client, so neither earns proof; the thread then stays unbound and only staff see it.
 *
 * @param int $user_id Account that owns the submitted address, 0 when none.
 * @return string 'session', or '' for no proof.
 */
function mankai_conv_inbound_session_proof( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! is_user_logged_in() || absint( get_current_user_id() ) !== $user_id ) {
		return '';
	}
	return mankai_portal_user_is_studio_account( $user_id ) ? '' : 'session';
}

/**
 * Tells staff, in the thread only they can read, that a message came from a visitor who did not prove they own an
 * address that belongs to an account: nothing of it was added to that account's own conversation.
 *
 * @param int         $conversation_id Conversation the message went into.
 * @param WP_User|int $account         The account that owns the typed address.
 * @return int Note id, 0 when none was posted.
 */
function mankai_conv_inbound_note_unsigned_match( $conversation_id, $account ) {
	$user = $account instanceof WP_User ? $account : get_userdata( absint( $account ) );
	if ( ! $user || ! absint( $conversation_id ) ) {
		return 0;
	}
	return mankai_conv_post_message(
		absint( $conversation_id ),
		array(
			'kind'        => 'note',
			'author_type' => 'system',
			'body_text'   => mankai_conv_inbound_unsigned_match_text( $user ),
		)
	);
}

/**
 * The line that says a submission came without signing in from an address that belongs to an account.
 *
 * @param WP_User $user The account that owns the typed address.
 * @return string
 */
function mankai_conv_inbound_unsigned_match_text( $user ) {
	$name = '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_login;
	if ( mankai_portal_user_is_studio_account( $user ) ) {
		/* translators: %s: name of the studio account that owns the email address. */
		return sprintf( __( 'Not signed in as the owner of this email address (the studio account %s). Nothing was attached to that account.', 'mankai-crm' ), $name );
	}
	/* translators: %s: name of the client who owns the email address. */
	return sprintf( __( 'Not signed in as the owner of this email address (the client %s). Only staff can see this; the client\'s own conversation and details were not changed.', 'mankai-crm' ), $name );
}

/**
 * Whether the caller supplied proof of identity (not just a typed email).
 *
 * @param array<string,mixed> $args Ingest args.
 * @return bool
 */
function mankai_conv_inbound_has_identity_proof( array $args ) {
	if ( ! array_key_exists( 'identity_proof', $args ) || empty( $args['identity_proof'] ) ) {
		return false;
	}
	$proof = $args['identity_proof'];
	if ( is_bool( $proof ) ) {
		return $proof;
	}
	if ( is_int( $proof ) || is_float( $proof ) ) {
		return (int) $proof > 0;
	}
	$proof = sanitize_key( (string) $proof );
	return in_array( $proof, array( '1', 'true', 'session', 'token', 'staff' ), true );
}

/**
 * Visitor key for isolated asserted-thread reuse.
 *
 * Prefers an explicit arg, then the visitor id of the signed chat cookie, minting
 * a signed one (mankai_conv_public_ensure_visitor()) so a second submit from the
 * same browser reuses. A cookie value is never taken as a visitor id unless its
 * signature checks out: an unsigned or made-up value would let anyone name
 * another visitor's thread.
 *
 * @param array<string,mixed> $args Ingest args.
 * @return string
 */
function mankai_conv_inbound_visitor_uuid( array $args ) {
	$from_args = trim( (string) ( $args['visitor_uuid'] ?? '' ) );
	if ( '' !== $from_args ) {
		return substr( $from_args, 0, 36 );
	}
	if ( function_exists( 'mankai_conv_public_ensure_visitor' ) ) {
		$visitor = mankai_conv_public_ensure_visitor();
		return substr( (string) ( $visitor['visitor_uuid'] ?? '' ), 0, 36 );
	}
	return substr( (string) ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'vis-', true ) ), 0, 36 );
}

/**
 * Conversation.visitor_uuid unique key for one visitor + one asserted email.
 *
 * The table unique index is on visitor_uuid alone. Deriving from both values
 * lets two visitors share an address without colliding, and lets one visitor
 * open a second thread under a different address.
 *
 * @param string $visitor_uuid Raw visitor uuid.
 * @param string $email        Asserted address.
 * @return string
 */
function mankai_conv_inbound_asserted_scope_uuid( $visitor_uuid, $email ) {
	$visitor_uuid = substr( trim( (string) $visitor_uuid ), 0, 36 );
	$email        = strtolower( trim( (string) $email ) );
	$raw          = hash( 'sha256', $visitor_uuid . '|' . $email, true );
	$hex          = bin2hex( substr( $raw, 0, 16 ) );
	return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
}

/**
 * Isolated asserted conversation for this visitor + email, or a new one.
 *
 * @param string              $email   Address.
 * @param string              $subject Subject.
 * @param string              $origin  Origin key.
 * @param string              $name    Claimed name.
 * @param array<string,mixed> $args    Original ingest args (visitor_uuid).
 * @return int
 */
function mankai_conv_inbound_get_or_create_asserted( $email, $subject, $origin, $name, array $args ) {
	$visitor  = mankai_conv_inbound_visitor_uuid( $args );
	$scope    = mankai_conv_inbound_asserted_scope_uuid( $visitor, $email );
	$hash     = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( (string) $email ) ) );
	$lock_key = 'conv:asserted:' . $hash . ':' . $scope;
	$locked   = function_exists( 'mankai_conv_acquire_lock' ) && mankai_conv_acquire_lock( $lock_key );
	$id       = 0;

	try {
		$id = mankai_conv_find_isolated_asserted( $email, $scope );
		if ( ! $id ) {
			$id = mankai_conv_create(
				array(
					'contact_id'     => 0,
					'visitor_uuid'   => $scope,
					'identity_state' => 'asserted',
					'subject'        => $subject,
					'origin'         => $origin,
				)
			);
		}
		if ( $id ) {
			mankai_conv_inbound_ensure_client_participant( $id, 0, $email, $name, 0 );
		}
	} finally {
		if ( $locked && function_exists( 'mankai_conv_release_lock' ) ) {
			mankai_conv_release_lock( $lock_key );
		}
	}

	if ( $id ) {
		mankai_conv_inbound_record_asserted_claim( $id, $email, $name );
	}

	return (int) $id;
}

/**
 * Live isolated conversation for this asserted email + visitor scope.
 *
 * @param string $email       Address.
 * @param string $scope_uuid  Derived visitor+email uuid stored on the row.
 * @return int
 */
function mankai_conv_find_isolated_asserted( $email, $scope_uuid ) {
	global $wpdb;

	// The `mankai_conv_pre_find_isolated` filter may name the conversation in place of the lookup (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_find_isolated', null, $email, $scope_uuid ) : null;
	if ( null !== $pre ) {
		return (int) $pre;
	}

	$scope_uuid = substr( trim( (string) $scope_uuid ), 0, 36 );
	$hash       = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( (string) $email ) ) );
	if ( '' === $scope_uuid || '' === $hash || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$convs = mankai_conv_table();
	$parts = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT c.id FROM {$convs} c
			 INNER JOIN {$parts} p ON p.conversation_id = c.id
			 WHERE p.party_type = 'client' AND p.email_hash = %s AND p.revoked_at IS NULL
			   AND c.visitor_uuid = %s AND c.contact_id = 0
			   AND c.identity_state IN ('asserted','claim_pending')
			   AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			 ORDER BY c.id ASC LIMIT 1",
			$hash,
			$scope_uuid
		)
	);

	return $id ? (int) $id : 0;
}

/**
 * Persist the asserted address so staff can see it and later claims can reuse it.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $email           Address.
 * @param string $name            Claimed name.
 * @return void
 */
function mankai_conv_inbound_record_asserted_claim( $conversation_id, $email, $name ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return;
	}

	$email = function_exists( 'sanitize_email' ) ? sanitize_email( $email ) : strtolower( trim( $email ) );
	$hash  = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( (string) $email ) ) );

	if ( function_exists( 'mankai_conv_claim_latest' ) ) {
		$existing = mankai_conv_claim_latest( $conversation_id );
		if ( is_array( $existing ) && $hash === (string) ( $existing['email_hash'] ?? '' ) ) {
			$state = (string) ( $existing['state'] ?? '' );
			if ( in_array( $state, array( 'asserted', 'pending' ), true ) ) {
				return;
			}
		}
	}

	$now = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert(
		mankai_conv_claims_table(),
		array(
			'conversation_id'    => $conversation_id,
			'email'              => substr( $email, 0, 191 ),
			'email_hash'         => $hash,
			'claimed_name'       => substr( sanitize_text_field( $name ), 0, 191 ),
			'state'              => 'asserted',
			'match_kind'         => 'none',
			'matched_contact_id' => 0,
			'candidate_ids'      => null,
			'token_id'           => 0,
			'resolved_by'        => 0,
			'created_at'         => $now,
			'verified_at'        => null,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s' )
	);
}

/**
 * Format submitted fields as a plain-text message body.
 *
 * @param array<string,mixed> $fields Field map.
 * @return string
 */
function mankai_conv_inbound_format_fields( array $fields ) {
	$lines = array();
	foreach ( $fields as $key => $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', $value ) );
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			continue;
		}
		$label   = ucwords( str_replace( array( 'cf_', '_' ), array( '', ' ' ), (string) $key ) );
		$lines[] = $label . ': ' . $value;
	}
	return implode( "\n", $lines );
}

/**
 * Resolve or create the contact for a non-ambiguous match.
 *
 * @param string              $kind     none|single_lead|single_user.
 * @param array<string,mixed> $resolved Resolver result.
 * @param string              $email    Address.
 * @param string              $name     Display name.
 * @param int                 $lead_id  Lead post, if this submission created one.
 * @param int                 $wp_user_id WP user, if known.
 * @return int
 */
function mankai_conv_inbound_contact_for_resolution( $kind, array $resolved, $email, $name, $lead_id, $wp_user_id ) {
	$contact_id = 0;

	if ( 'none' !== $kind && function_exists( 'mankai_conv_claim_contact_for_resolution' ) ) {
		$contact_id = absint( mankai_conv_claim_contact_for_resolution( $kind, $resolved, $email, $name ) );
	}

	if ( ! $contact_id && function_exists( 'mankai_contact_get_or_create' ) ) {
		$create = array(
			'email'        => $email,
			'display_name' => $name,
		);
		if ( $wp_user_id ) {
			$create['wp_user_id'] = $wp_user_id;
		}
		if ( $lead_id ) {
			$create['lead_id'] = $lead_id;
		}
		$contact_id = absint( mankai_contact_get_or_create( $create ) );
	}

	if ( ! $contact_id ) {
		return 0;
	}

	if ( $lead_id && function_exists( 'mankai_contact_link_lead' ) && function_exists( 'mankai_contact_get' ) ) {
		$row = mankai_contact_get( $contact_id );
		if ( is_array( $row ) && ! absint( $row['lead_id'] ?? 0 ) ) {
			mankai_contact_link_lead( $contact_id, $lead_id );
		}
	}
	if ( $wp_user_id && function_exists( 'mankai_contact_link_wp_user' ) && function_exists( 'mankai_contact_get' ) ) {
		$row = mankai_contact_get( $contact_id );
		if ( is_array( $row ) && ! absint( $row['wp_user_id'] ?? 0 ) ) {
			mankai_contact_link_wp_user( $contact_id, $wp_user_id );
		}
	}

	return $contact_id;
}

/**
 * Existing unbound conversation for this address, or a new ambiguous one.
 *
 * @param string              $email    Address.
 * @param string              $subject  Subject.
 * @param string              $origin   Origin key.
 * @param array<string,mixed> $resolved Resolver result.
 * @param string              $name     Claimed name.
 * @return int
 */
function mankai_conv_inbound_get_or_create_ambiguous( $email, $subject, $origin, array $resolved, $name ) {
	$hash     = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( (string) $email ) ) );
	$lock_key = 'conv:email:' . $hash;
	$locked   = function_exists( 'mankai_conv_acquire_lock' ) && mankai_conv_acquire_lock( $lock_key );
	$id       = 0;

	try {
		// Only another ambiguous thread for the address is shared: never a visitor's own unbound chat or inquiry.
		$id = mankai_conv_find_unbound_for_email( $email, 'ambiguous' );
		if ( ! $id ) {
			$id = mankai_conv_create(
				array(
					'contact_id'     => 0,
					'identity_state' => 'ambiguous',
					'subject'        => $subject,
					'origin'         => $origin,
				)
			);
		}
		if ( $id ) {
			// Participant must exist before the lock drops, or a concurrent
			// resubmit would miss this row and open a second conversation.
			mankai_conv_inbound_ensure_client_participant( $id, 0, $email, $name, 0 );
		}
	} finally {
		if ( $locked && function_exists( 'mankai_conv_release_lock' ) ) {
			mankai_conv_release_lock( $lock_key );
		}
	}

	if ( $id ) {
		mankai_conv_inbound_record_ambiguous_claim( $id, $email, $name, $resolved );
	}

	return (int) $id;
}

/**
 * Live conversation with no bound contact whose client participant holds this address.
 *
 * @param string $email          Email address.
 * @param string $identity_state Only a thread in this identity state; empty for any.
 * @return int
 */
function mankai_conv_find_unbound_for_email( $email, $identity_state = '' ) {
	global $wpdb;

	$hash = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( (string) $email ) ) );
	if ( '' === $hash || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$state = sanitize_key( (string) $identity_state );
	$convs = mankai_conv_table();
	$parts = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT c.id FROM {$convs} c
			 INNER JOIN {$parts} p ON p.conversation_id = c.id
			 WHERE p.party_type = 'client' AND p.email_hash = %s AND p.revoked_at IS NULL
			   AND c.contact_id = 0 AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			   AND ( %s = '' OR c.identity_state = %s )
			 ORDER BY c.id ASC LIMIT 1",
			$hash,
			$state,
			$state
		)
	);

	return $id ? (int) $id : 0;
}

/**
 * Persist candidates so staff can pick one (prompt 08).
 *
 * @param int                 $conversation_id Conversation ID.
 * @param string              $email           Address.
 * @param string              $name            Claimed name.
 * @param array<string,mixed> $resolved        Resolver result.
 * @return void
 */
function mankai_conv_inbound_record_ambiguous_claim( $conversation_id, $email, $name, array $resolved ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return;
	}

	if ( function_exists( 'mankai_conv_claim_latest' ) ) {
		$existing = mankai_conv_claim_latest( $conversation_id );
		if ( is_array( $existing ) && 'ambiguous' === (string) ( $existing['match_kind'] ?? '' ) ) {
			return;
		}
	}

	$email = function_exists( 'sanitize_email' ) ? sanitize_email( $email ) : strtolower( trim( $email ) );
	$hash  = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : hash( 'sha256', strtolower( trim( $email ) ) );
	$now   = gmdate( 'Y-m-d H:i:s' );
	$ids   = function_exists( 'mankai_conv_claim_candidate_json' ) ? mankai_conv_claim_candidate_json( $resolved ) : null;

	$wpdb->insert(
		mankai_conv_claims_table(),
		array(
			'conversation_id'    => $conversation_id,
			'email'              => substr( $email, 0, 191 ),
			'email_hash'         => $hash,
			'claimed_name'       => substr( sanitize_text_field( $name ), 0, 191 ),
			'state'              => 'verified',
			'match_kind'         => 'ambiguous',
			'matched_contact_id' => 0,
			'candidate_ids'      => $ids,
			'token_id'           => 0,
			'resolved_by'        => 0,
			'created_at'         => $now,
			'verified_at'        => $now,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s' )
	);

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event( $conversation_id, 'claim_ambiguous', array( 'source' => 'inbound' ), array( 'actor_type' => 'system' ) );
	}
}

/**
 * Ensure a live client participant exists for the submitter.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $contact_id      Contact ID (0 when unbound).
 * @param string $email           Address.
 * @param string $name            Display name.
 * @param int    $wp_user_id      WP user ID.
 * @return int
 */
function mankai_conv_inbound_ensure_client_participant( $conversation_id, $contact_id, $email, $name, $wp_user_id ) {
	if ( ! function_exists( 'mankai_conv_add_participant' ) ) {
		return 0;
	}
	return mankai_conv_add_participant(
		$conversation_id,
		array(
			'party_type'    => 'client',
			'user_id'       => absint( $wp_user_id ),
			'contact_id'    => absint( $contact_id ),
			'contact_email' => $email,
			'display_name'  => $name,
		)
	);
}

/**
 * Staff who should be notified of an inbound enquiry.
 *
 * @return int[]
 */
function mankai_conv_inbound_staff_user_ids() {
	$ids = array();
	if ( function_exists( 'get_users' ) ) {
		$users = get_users(
			array(
				'capability' => mankai_conv_staff_capability(),
				'fields'     => 'ID',
				'number'     => 20,
			)
		);
		foreach ( (array) $users as $id ) {
			$ids[] = absint( $id );
		}
	}

	/**
	 * Staff user IDs that receive inbound form/booking notifications.
	 *
	 * @param int[] $ids User IDs.
	 */
	$filtered = apply_filters( 'mankai_conv_inbound_staff_user_ids', $ids );
	if ( ! is_array( $filtered ) ) {
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	return array_values( array_unique( array_filter( array_map( 'absint', $filtered ) ) ) );
}

/**
 * Add staff participants so `mankai_conversation_message_received` has recipients.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_inbound_ensure_staff_participants( $conversation_id ) {
	if ( ! function_exists( 'mankai_conv_add_participant' ) ) {
		return;
	}

	$added = 0;
	foreach ( mankai_conv_inbound_staff_user_ids() as $user_id ) {
		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( ! $user ) {
			continue;
		}
		$pid = mankai_conv_add_participant(
			$conversation_id,
			array(
				'party_type'    => 'staff',
				'user_id'       => $user_id,
				'display_name'  => (string) $user->display_name,
				'contact_email' => (string) $user->user_email,
			)
		);
		if ( $pid ) {
			++$added;
		}
	}

	if ( $added ) {
		return;
	}

	$admin = function_exists( 'get_option' ) ? sanitize_email( (string) get_option( 'admin_email', '' ) ) : '';
	if ( ! is_email( $admin ) ) {
		return;
	}
	mankai_conv_add_participant(
		$conversation_id,
		array(
			'party_type'    => 'staff',
			'contact_email' => $admin,
			'display_name'  => __( 'Staff', 'mankai-crm' ),
		)
	);
}
