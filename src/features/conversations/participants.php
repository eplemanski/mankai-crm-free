<?php
/**
 * Conversation participants: membership, read cursors, presence.
 *
 * Presence exists to delay notifications for someone who is already looking at
 * the conversation. Writes are throttled to one per 20 seconds per participant.
 * Hidden tabs never write. Presence never cancels a queued email.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * How long a participant counts as present after their last heartbeat.
 */
if ( ! defined( 'MANKAI_CONV_PRESENCE_WINDOW' ) ) {
	define( 'MANKAI_CONV_PRESENCE_WINDOW', 90 );
}

/**
 * Minimum gap between presence writes for one participant.
 */
if ( ! defined( 'MANKAI_CONV_PRESENCE_THROTTLE' ) ) {
	define( 'MANKAI_CONV_PRESENCE_THROTTLE', 20 );
}

/**
 * Add a participant, or return the existing row's ID.
 *
 * The unique key is `(conversation_id, party_type, email_hash, user_id)`, so the
 * same person is never added twice, while two different people sharing an address
 * remain distinct rows.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            party_type, user_id, contact_id,
 *                                             contact_email, display_name, timezone.
 * @return int Participant ID, or 0.
 */
function mankai_conv_add_participant( $conversation_id, array $args = array() ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$party_type = ( isset( $args['party_type'] ) && 'staff' === $args['party_type'] ) ? 'staff' : 'client';
	$user_id    = absint( $args['user_id'] ?? 0 );
	$email      = sanitize_email( (string) ( $args['contact_email'] ?? '' ) );
	$hash       = ( '' !== $email && function_exists( 'mankai_contact_email_hash' ) ) ? mankai_contact_email_hash( $email ) : '';

	$existing = mankai_conv_participant_for( $conversation_id, $party_type, $hash, $user_id );
	if ( ! $existing && 'client' === $party_type && $user_id > 0 ) {
		$existing = mankai_conv_upgradeable_anonymous_client( $conversation_id, $hash, absint( $args['contact_id'] ?? 0 ) );
		if ( $existing ) {
			$upgrade = array(
				'user_id'    => $user_id,
				'contact_id' => absint( $args['contact_id'] ?? 0 ),
			);
			$format  = array( '%d', '%d' );
			if ( '' !== $email ) {
				$upgrade['contact_email'] = substr( $email, 0, 191 );
				$upgrade['email_hash']    = $hash;
				$format[]                 = '%s';
				$format[]                 = '%s';
			}
			$name = sanitize_text_field( (string) ( $args['display_name'] ?? '' ) );
			if ( '' !== $name ) {
				$upgrade['display_name'] = substr( $name, 0, 191 );
				$format[]                = '%s';
			}
			$wpdb->update(
				mankai_conv_participants_table(),
				$upgrade,
				array( 'id' => $existing ),
				$format,
				array( '%d' )
			);
			return $existing;
		}
	}
	if ( $existing ) {
		$row = mankai_conv_get_participant( $existing );
		if ( is_array( $row ) && ! empty( $row['revoked_at'] ) ) {
			$restore = array( 'revoked_at' => null );
			$format  = array( '%s' );
			$name    = sanitize_text_field( (string) ( $args['display_name'] ?? '' ) );
			if ( '' !== $name ) {
				$restore['display_name'] = substr( $name, 0, 191 );
				$format[]                = '%s';
			}
			$wpdb->update(
				mankai_conv_participants_table(),
				$restore,
				array( 'id' => $existing ),
				$format,
				array( '%d' )
			);
		}
		return $existing;
	}

	$ok = $wpdb->insert(
		mankai_conv_participants_table(),
		array(
			'conversation_id' => $conversation_id,
			'party_type'      => $party_type,
			'user_id'         => $user_id,
			'contact_id'      => absint( $args['contact_id'] ?? 0 ),
			'contact_email'   => substr( $email, 0, 191 ),
			'email_hash'      => $hash,
			'display_name'    => substr( sanitize_text_field( (string) ( $args['display_name'] ?? '' ) ), 0, 191 ),
			'timezone'        => substr( sanitize_text_field( (string) ( $args['timezone'] ?? '' ) ), 0, 64 ),
			'notify_pref'     => 'all',
			'delivery_state'  => 'ok',
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		),
		array( '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Look up a participant row ID by its identity key.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $party_type      'staff' or 'client'.
 * @param string $email_hash      Email hash ('' when unknown).
 * @param int    $user_id         WP user ID (0 when none).
 * @return int
 */
function mankai_conv_participant_for( $conversation_id, $party_type, $email_hash = '', $user_id = 0 ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$table = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE conversation_id = %d AND party_type = %s AND email_hash = %s AND user_id = %d
			 LIMIT 1",
			$conversation_id,
			(string) $party_type,
			(string) $email_hash,
			absint( $user_id )
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Live anonymous client row that a logged-in user may claim.
 *
 * Widget chats start as (client, hash='', user_id=0). Login must upgrade
 * that row instead of inserting a second client participant.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $email_hash      Incoming email hash, or empty.
 * @param int    $contact_id      Incoming contact ID, or 0.
 * @return int
 */
function mankai_conv_upgradeable_anonymous_client( $conversation_id, $email_hash = '', $contact_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return 0;
	}
	$email_hash = (string) $email_hash;
	$contact_id = absint( $contact_id );
	foreach ( mankai_conv_get_participants( $conversation_id ) as $row ) {
		if ( ! is_array( $row ) || 'client' !== ( $row['party_type'] ?? '' ) || ! empty( $row['revoked_at'] ) ) {
			continue;
		}
		if ( absint( $row['user_id'] ?? 0 ) ) {
			continue;
		}
		$row_hash    = (string) ( $row['email_hash'] ?? '' );
		$row_contact = absint( $row['contact_id'] ?? 0 );
		if ( $email_hash && $row_hash === $email_hash ) {
			return absint( $row['id'] ?? 0 );
		}
		if ( $contact_id && $row_contact === $contact_id ) {
			return absint( $row['id'] ?? 0 );
		}
		if ( '' === $row_hash && ! $row_contact ) {
			return absint( $row['id'] ?? 0 );
		}
	}
	return 0;
}

/**
 * Load a participant row.
 *
 * @param int $participant_id Participant ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_get_participant( $participant_id ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return null;
	}
	$table = mankai_conv_participants_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $participant_id ), ARRAY_A );
	return is_array( $row ) ? $row : null;
}

/**
 * All live participants on a conversation.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $party_type      Optional filter: 'staff' or 'client'.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_get_participants( $conversation_id, $party_type = '' ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$table = mankai_conv_participants_table();

	if ( 'staff' === $party_type || 'client' === $party_type ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d AND party_type = %s AND revoked_at IS NULL ORDER BY id ASC", $conversation_id, $party_type ),
			ARRAY_A
		);
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d AND revoked_at IS NULL ORDER BY id ASC", $conversation_id ),
			ARRAY_A
		);
	}
	return is_array( $rows ) ? $rows : array();
}

/**
 * Advance a participant's read cursor.
 *
 * **Only ever moves forward.** A merge or an out-of-order poll must not be able to
 * pull the cursor back, and — more importantly — must not push it forward past
 * messages the participant has not seen (DATA_MODEL.md §13 step 6).
 *
 * @param int $participant_id Participant ID.
 * @param int $seq            Sequence number read up to.
 * @return bool True when the cursor moved.
 */
function mankai_conv_mark_read( $participant_id, $seq ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	$seq            = absint( $seq );
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$table = mankai_conv_participants_table();
	$now   = gmdate( 'Y-m-d H:i:s' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET last_read_seq = %d, last_read_at = %s WHERE id = %d AND last_read_seq < %d",
			$seq,
			$now,
			$participant_id,
			$seq
		)
	);

	// NOTIFICATION_RULES.md §3(a): reading is the clearest possible signal that a
	// pending "you missed something" email is now wrong.
	if ( $updated && function_exists( 'mankai_conv_notify_cancel' ) ) {
		$row = mankai_conv_get_participant( $participant_id );
		if ( null !== $row ) {
			mankai_conv_notify_cancel( absint( $row['conversation_id'] ), $participant_id );
		}
	}

	return (bool) $updated;
}

/**
 * Resolve a heartbeat into a state that may refresh last_seen_at.
 *
 * Hidden/gone never write. A bare `touch=1` from a cached poller is `visible`.
 *
 * @param string $presence Client `presence` value, if any.
 * @param bool   $touch    Legacy `touch=1`.
 * @return string `active`|`visible` or '' (do not write).
 */
function mankai_conv_presence_from_heartbeat( $presence, $touch = false ) {
	$presence = sanitize_key( (string) $presence );
	if ( in_array( $presence, array( 'active', 'visible' ), true ) ) {
		return $presence;
	}
	if ( in_array( $presence, array( 'hidden', 'gone' ), true ) ) {
		return '';
	}
	return $touch ? 'visible' : '';
}

/**
 * Current presence for notification decisions.
 *
 * `gone` is inferred when last_seen_at is empty or older than
 * MANKAI_CONV_PRESENCE_WINDOW. A stored `hidden` never suppresses.
 *
 * @param array<string,mixed> $participant Participant row.
 * @return string active|visible|hidden|gone
 */
function mankai_conv_participant_presence_state( array $participant ) {
	$stored = sanitize_key( (string) ( $participant['presence_state'] ?? '' ) );
	$seen   = 0;
	if ( ! empty( $participant['last_seen_at'] ) ) {
		$seen = (int) strtotime( (string) $participant['last_seen_at'] . ' UTC' );
	}

	if ( 'gone' === $stored || ! $seen ) {
		return 'gone';
	}
	if ( ( time() - $seen ) > MANKAI_CONV_PRESENCE_WINDOW ) {
		return 'gone';
	}
	if ( 'hidden' === $stored ) {
		return 'hidden';
	}
	if ( 'active' === $stored ) {
		return 'active';
	}
	return 'visible';
}

/**
 * Heartbeat a participant's presence, throttled.
 *
 * Presence never cancels a queued notification. Only a read, or a recheck
 * that finds them still `active`, may stop or defer the send.
 *
 * @param int    $participant_id Participant ID.
 * @param string $state          `active` or `visible`.
 * @return bool True when a write happened.
 */
function mankai_conv_touch_presence( $participant_id, $state = 'visible' ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	$state          = sanitize_key( (string) $state );
	if ( in_array( $state, array( 'hidden', 'gone' ), true ) ) {
		return false;
	}
	if ( ! in_array( $state, array( 'active', 'visible' ), true ) ) {
		$state = 'visible';
	}
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return false;
	}

	$key = 'mankai_conv_presence_' . $participant_id;
	if ( get_transient( $key ) ) {
		return false;
	}
	set_transient( $key, $state, MANKAI_CONV_PRESENCE_THROTTLE );

	$updated = $wpdb->update(
		mankai_conv_participants_table(),
		array(
			'last_seen_at'   => gmdate( 'Y-m-d H:i:s' ),
			'presence_state' => $state,
		),
		array( 'id' => $participant_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);

	return false !== $updated;
}

/**
 * Clear a participant's presence explicitly.
 *
 * Called from the `pagehide` beacon so leaving the page stops suppressing
 * notifications immediately, rather than waiting out the 90-second window.
 *
 * @param int $participant_id Participant ID.
 * @return bool
 */
function mankai_conv_clear_presence( $participant_id ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	delete_transient( 'mankai_conv_presence_' . $participant_id );
	$updated = $wpdb->update(
		mankai_conv_participants_table(),
		array(
			'last_seen_at'   => null,
			'presence_state' => 'gone',
		),
		array( 'id' => $participant_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Revoke a participant without deleting the row (unique identity key stays).
 *
 * @param int $participant_id Participant ID.
 * @return bool
 */
function mankai_conv_revoke_participant( $participant_id ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$updated = $wpdb->update(
		mankai_conv_participants_table(),
		array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
		array( 'id' => $participant_id ),
		array( '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Assign (or clear) the staff owner of a conversation.
 *
 * Other staff participants are revoked except `$keep_user_id` (the viewer)
 * so read/presence for the open thread still works.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         Staff user ID to assign, or 0 to unassign.
 * @param int $keep_user_id    Staff user ID to leave in place.
 * @return bool
 */
function mankai_conv_assign_staff( $conversation_id, $user_id, $keep_user_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	$keep_user_id    = absint( $keep_user_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return false;
	}

	if ( $user_id ) {
		if ( ! mankai_conv_user_is_staff( $user_id ) ) {
			return false;
		}
		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( ! $user ) {
			return false;
		}
		mankai_conv_add_participant(
			$conversation_id,
			array(
				'party_type'    => 'staff',
				'user_id'       => $user_id,
				'display_name'  => (string) $user->display_name,
				'contact_email' => (string) $user->user_email,
			)
		);
	}

	foreach ( mankai_conv_get_participants( $conversation_id, 'staff' ) as $row ) {
		$uid = absint( $row['user_id'] ?? 0 );
		if ( $user_id && $uid === $user_id ) {
			continue;
		}
		if ( $keep_user_id && $uid === $keep_user_id ) {
			continue;
		}
		mankai_conv_revoke_participant( absint( $row['id'] ?? 0 ) );
	}

	return true;
}

/**
 * Mute a participant until a UTC timestamp.
 *
 * @param int         $participant_id Participant ID.
 * @param string|null $until          UTC datetime, or null to unmute.
 * @return bool
 */
function mankai_conv_mute( $participant_id, $until ) {
	global $wpdb;

	$participant_id = absint( $participant_id );
	if ( ! $participant_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$updated = $wpdb->update(
		mankai_conv_participants_table(),
		array( 'muted_until' => $until ? (string) $until : null ),
		array( 'id' => $participant_id ),
		array( '%s' ),
		array( '%d' )
	);
	return false !== $updated;
}

/**
 * Live client participant id for a WP user on a conversation, or 0.
 *
 * Matches user_id, then the user's contact, then the user's email hash.
 * Staff rows are ignored — this is the client-portal identity.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @return int
 */
function mankai_conv_participant_id_for_wp_user( $conversation_id, $user_id ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	if ( ! $conversation_id || ! $user_id || ! function_exists( 'mankai_conv_get_participants' ) ) {
		return 0;
	}

	$rows = mankai_conv_get_participants( $conversation_id, 'client' );

	foreach ( $rows as $row ) {
		if ( is_array( $row ) && absint( $row['user_id'] ?? 0 ) === $user_id ) {
			return absint( $row['id'] ?? 0 );
		}
	}

	$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	if ( $contact_id ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && absint( $row['contact_id'] ?? 0 ) === $contact_id ) {
				return absint( $row['id'] ?? 0 );
			}
		}
		$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
		if ( is_array( $conversation ) && absint( $conversation['contact_id'] ?? 0 ) === $contact_id && $rows ) {
			return absint( $rows[0]['id'] ?? 0 );
		}
	}

	$user  = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
	$email = ( $user && isset( $user->user_email ) ) ? sanitize_email( (string) $user->user_email ) : '';
	$hash  = ( '' !== $email && function_exists( 'mankai_contact_email_hash' ) ) ? mankai_contact_email_hash( $email ) : '';
	if ( '' !== $hash && mankai_conv_email_match_is_trusted( $conversation_id ) ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && (string) ( $row['email_hash'] ?? '' ) === $hash ) {
				return absint( $row['id'] ?? 0 );
			}
		}
	}

	return 0;
}

/**
 * The identity states in which nobody has proved who the client is: the email on the thread was only typed.
 *
 * @return string[]
 */
function mankai_conv_unproven_identity_states() {
	return array( 'anonymous', 'asserted', 'claim_pending', 'ambiguous' );
}

/**
 * Whether the address on a conversation's client participant may stand for the signed-in account that owns it.
 *
 * A contact form, a chat or an email carries an address anybody could have typed, so a thread whose identity was
 * only asserted never becomes a client's own thread just because the address matches; staff or the email-claim
 * flow bind it. A thread that cannot be read is not trusted.
 *
 * @param int $conversation_id Conversation ID.
 * @return bool
 */
function mankai_conv_email_match_is_trusted( $conversation_id ) {
	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( absint( $conversation_id ) ) : null;
	if ( ! is_array( $conversation ) ) {
		return false;
	}
	return ! in_array( sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) ), mankai_conv_unproven_identity_states(), true );
}

/**
 * Drops the conversations whose identity was only asserted, keeping the ones an address match may open for a client.
 *
 * @param int[] $conversation_ids Conversation ids that matched an address.
 * @return int[]
 */
function mankai_conv_keep_trusted_email_matches( array $conversation_ids ) {
	$conversation_ids = array_values( array_unique( array_filter( array_map( 'absint', $conversation_ids ) ) ) );
	if ( ! $conversation_ids || ! function_exists( 'mankai_conv_get_many' ) ) {
		return array();
	}
	$unproven = mankai_conv_unproven_identity_states();
	$kept     = array();
	foreach ( mankai_conv_get_many( $conversation_ids ) as $id => $row ) {
		if ( ! in_array( sanitize_key( (string) ( $row['identity_state'] ?? '' ) ), $unproven, true ) ) {
			$kept[] = absint( $id );
		}
	}
	return $kept;
}

/**
 * Attach a logged-in WP user to their existing client participant row.
 *
 * Does not create a participant. Authorization still requires a prior match.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @return int Participant ID, or 0.
 */
function mankai_conv_bind_wp_user_to_client_participant( $conversation_id, $user_id ) {
	global $wpdb;

	$pid = mankai_conv_participant_id_for_wp_user( $conversation_id, $user_id );
	if ( ! $pid && $user_id && function_exists( 'mankai_contact_for_wp_user' ) && function_exists( 'mankai_conv_get' ) && function_exists( 'mankai_conv_add_participant' ) ) {
		$contact_id = absint( mankai_contact_for_wp_user( $user_id ) );
		$conv       = $contact_id ? mankai_conv_get( $conversation_id ) : null;
		if ( $contact_id && is_array( $conv ) && absint( $conv['contact_id'] ?? 0 ) === $contact_id ) {
			$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
			$pid  = mankai_conv_add_participant(
				$conversation_id,
				array(
					'party_type'    => 'client',
					'user_id'       => $user_id,
					'contact_id'    => $contact_id,
					'contact_email' => ( $user && isset( $user->user_email ) ) ? (string) $user->user_email : '',
					'display_name'  => ( $user && isset( $user->display_name ) ) ? (string) $user->display_name : '',
				)
			);
		}
	}
	if ( ! $pid || ! $user_id || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $pid;
	}
	$row = mankai_conv_get_participant( $pid );
	if ( ! is_array( $row ) || absint( $row['user_id'] ?? 0 ) ) {
		return $pid;
	}
	$wpdb->update(
		mankai_conv_participants_table(),
		array( 'user_id' => absint( $user_id ) ),
		array( 'id' => $pid ),
		array( '%d' ),
		array( '%d' )
	);
	return $pid;
}

/**
 * Remembers, for the rest of this request, the conversation ids a viewer may see (the portal asks seven times).
 *
 * The answer depends on the viewer (login, the contact and address behind it, cookie sessions) and on rows of the
 * conversation tables, so each viewer has an entry of their own and any write that touches a conversation table
 * forgets all of them: a revoked or newly bound participant is seen by the very next question.
 *
 * @param string     $action 'get', 'set' or 'clear'.
 * @param string     $key    The viewer's key (get and set).
 * @param int[]|null $ids    The ids to remember (set).
 * @return int[]|null The remembered ids for 'get', or null when there are none.
 */
function mankai_conv_visible_ids_memo( $action, $key = '', $ids = null ) {
	static $memo = array();

	if ( 'clear' === $action ) {
		$memo = array();
		return null;
	}
	if ( 'set' === $action ) {
		$memo[ $key ] = (array) $ids;
		return null;
	}
	return isset( $memo[ $key ] ) ? $memo[ $key ] : null;
}

/**
 * Forgets the remembered visible ids when a statement writes to a conversation table. Hooked to WordPress's `query`
 * filter by mankai_conv_client_visible_conversation_ids() the first time it remembers something.
 *
 * @param string $sql The statement about to run.
 * @return string The statement, unchanged.
 */
function mankai_conv_visible_ids_watch_writes( $sql ) {
	if ( is_string( $sql ) && false !== strpos( $sql, 'mankai_conversation' ) && preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|DROP|ALTER)\b/i', $sql ) ) {
		mankai_conv_visible_ids_memo( 'clear' );
	}
	return $sql;
}

/**
 * Conversation ids a client viewer may see (cookie session and/or login).
 *
 * Never uses a URL parameter. Staff assignment is not an access path here. Remembered for the rest of the request
 * per viewer and forgotten when a conversation table is written (mankai_conv_visible_ids_memo()); without WordPress's
 * `query` filter to watch the writes, nothing is remembered.
 *
 * @return int[]
 */
function mankai_conv_client_visible_conversation_ids() {
	if ( ! function_exists( 'add_filter' ) ) {
		return mankai_conv_client_visible_conversation_ids_fresh();
	}
	$uid     = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$cookies = function_exists( 'mankai_conv_rest_cookie_conversation_ids' ) ? array_map( 'absint', (array) mankai_conv_rest_cookie_conversation_ids() ) : array();
	sort( $cookies );
	$user    = ( $uid && function_exists( 'get_userdata' ) ) ? get_userdata( $uid ) : null;
	$contact = ( $uid && function_exists( 'mankai_contact_for_wp_user' ) ) ? absint( mankai_contact_for_wp_user( $uid ) ) : 0;
	$key     = $uid . '|' . $contact . '|' . ( ( $user && isset( $user->user_email ) ) ? strtolower( (string) $user->user_email ) : '' ) . '|' . implode( ',', $cookies );

	$known = mankai_conv_visible_ids_memo( 'get', $key );
	if ( null !== $known ) {
		return $known;
	}
	$ids = mankai_conv_client_visible_conversation_ids_fresh();
	// Watch the writes before remembering, so no write can slip in between.
	add_filter( 'query', 'mankai_conv_visible_ids_watch_writes' );
	mankai_conv_visible_ids_memo( 'set', $key, $ids );
	return $ids;
}

/**
 * Conversation ids a client viewer may see, worked out from the database now (no remembering).
 *
 * @return int[]
 */
function mankai_conv_client_visible_conversation_ids_fresh() {
	global $wpdb;

	$cookie_ids = function_exists( 'mankai_conv_rest_cookie_conversation_ids' )
		? mankai_conv_rest_cookie_conversation_ids()
		: array();

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $uid || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array_values( array_unique( array_filter( array_map( 'absint', $cookie_ids ) ) ) );
	}

	$ids = array();

	$parts = mankai_conv_participants_table();
	$convs = function_exists( 'mankai_conv_table' ) ? mankai_conv_table() : '';

	$from_user = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT conversation_id FROM {$parts} WHERE user_id = %d AND party_type = 'client' AND revoked_at IS NULL",
			$uid
		)
	);
	foreach ( (array) $from_user as $cid ) {
		$ids[] = absint( $cid );
	}

	$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $uid ) ) : 0;
	if ( $contact_id ) {
		$from_contact = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$parts} WHERE contact_id = %d AND party_type = 'client' AND revoked_at IS NULL",
				$contact_id
			)
		);
		foreach ( (array) $from_contact as $cid ) {
			$ids[] = absint( $cid );
		}
		if ( '' !== $convs ) {
			$from_conv = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$convs} WHERE contact_id = %d AND merged_into_conversation_id = 0 AND deleted_at IS NULL ORDER BY id ASC",
					$contact_id
				)
			);
			foreach ( (array) $from_conv as $cid ) {
				$ids[] = absint( $cid );
			}
		}
	}

	$user  = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : null;
	$email = ( $user && isset( $user->user_email ) ) ? sanitize_email( (string) $user->user_email ) : '';
	$hash  = ( '' !== $email && function_exists( 'mankai_contact_email_hash' ) ) ? mankai_contact_email_hash( $email ) : '';
	if ( '' !== $hash ) {
		$from_email = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$parts} WHERE email_hash = %s AND party_type = 'client' AND revoked_at IS NULL",
				$hash
			)
		);
		// A thread whose address was only typed is not this client's until staff or the email claim bind it.
		foreach ( mankai_conv_keep_trusted_email_matches( (array) $from_email ) as $cid ) {
			$ids[] = absint( $cid );
		}
	}

	// Cookie leftovers from another visitor on this browser are not this
	// client's studio thread. Keep a cookie id only when it already matches
	// the logged-in identity above.
	$owned = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	foreach ( (array) $cookie_ids as $cid ) {
		$cid = absint( $cid );
		if ( $cid && in_array( $cid, $owned, true ) ) {
			continue;
		}
		if ( $cid && function_exists( 'mankai_conv_participant_id_for_wp_user' ) && mankai_conv_participant_id_for_wp_user( $cid, $uid ) ) {
			$owned[] = $cid;
		}
	}

	return array_values( array_unique( array_filter( array_map( 'absint', $owned ) ) ) );
}

/**
 * The client account and the lead of the person who wrote a message, for the Mankai API's message.received (ids
 * only, so an app can stop what it sends them when they reply). The account is the one they wrote from (a signed-in
 * client), else their participant's, else their contact's; the lead is their contact's, else the inquiry the message
 * was written on (a form's own message), else the one lead with the contact's address. Only a proven identity names a
 * contact or the account a lead became: a conversation whose address was only typed names no contact, and its form
 * message names the lead but not that lead's client. Staff accounts never count. 0 for each that is not known (a
 * website visitor nobody identified). `proven` says whether the conversation's identity is proven, so an app can
 * tell a lead named by a typed address (a stranger may have typed it) from one the writer is known to be.
 *
 * @param int $message_id Message ID.
 * @return array{client_id:int,lead_id:int,proven:bool}
 */
function mankai_conv_message_author_people( $message_id ) {
	global $wpdb;

	$who        = array(
		'client_id' => 0,
		'lead_id'   => 0,
		'proven'    => false,
	);
	$message_id = absint( $message_id );
	if ( ! $message_id || ! mankai_conv_schema_ready() ) {
		return $who;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$message = $wpdb->get_row( $wpdb->prepare( 'SELECT conversation_id, author_user_id, author_participant_id, ctx_object_type, ctx_object_id FROM %i WHERE id = %d', mankai_conv_messages_table(), $message_id ), ARRAY_A );
	if ( ! is_array( $message ) ) {
		return $who;
	}
	$participant = mankai_conv_get_participant( absint( $message['author_participant_id'] ?? 0 ) );
	$participant = is_array( $participant ) ? $participant : array();
	$contact     = mankai_conv_message_author_contact( absint( $message['conversation_id'] ?? 0 ), $participant );
	$lead        = absint( $contact['lead_id'] ?? 0 );
	if ( ! $lead && 'lead' === (string) ( $message['ctx_object_type'] ?? '' ) ) {
		$lead = absint( $message['ctx_object_id'] ?? 0 );
	}
	if ( ! $lead && '' !== (string) ( $contact['primary_email'] ?? '' ) && function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$lead = absint( mankai_contact_find_unique_lead_id_by_email_ci( (string) $contact['primary_email'] ) );
	}
	$who['lead_id'] = $lead;
	// The account a lead became counts only when the conversation's identity is proven: a form's own message names the
	// lead the typed address was merged into, and that lead's client did not necessarily write it.
	$proven           = ! empty( $contact ) || mankai_conv_message_identity_proven( absint( $message['conversation_id'] ?? 0 ) );
	$who['client_id'] = mankai_conv_message_author_account( array( $message['author_user_id'] ?? 0, $participant['user_id'] ?? 0, $contact['wp_user_id'] ?? 0 ), $proven ? $lead : 0 );
	$who['proven']    = $proven;
	return $who;
}

/**
 * The contact behind a message's author: their participant's contact, else the conversation's, and only when the
 * conversation's identity is proven (an address only typed never names a contact).
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $participant     The author's participant row, or empty.
 * @return array<string,mixed> The contact row, or empty.
 */
function mankai_conv_message_author_contact( $conversation_id, array $participant ) {
	if ( ! mankai_conv_message_identity_proven( $conversation_id ) ) {
		return array();
	}
	$conversation = mankai_conv_get( $conversation_id );
	$contact_id   = absint( $participant['contact_id'] ?? 0 );
	$contact_id   = $contact_id ? $contact_id : absint( $conversation['contact_id'] ?? 0 );
	$contact      = $contact_id && function_exists( 'mankai_contact_get' ) ? mankai_contact_get( $contact_id ) : null;
	return is_array( $contact ) ? $contact : array();
}

/**
 * Whether a conversation's identity is proven (not anonymous, only typed, a claim pending or ambiguous).
 *
 * @param int $conversation_id Conversation ID.
 * @return bool False also when there is no such conversation.
 */
function mankai_conv_message_identity_proven( $conversation_id ) {
	$conversation = $conversation_id ? mankai_conv_get( $conversation_id ) : null;
	$state        = is_array( $conversation ) ? sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) ) : '';
	return is_array( $conversation ) && ! in_array( $state, mankai_conv_unproven_identity_states(), true );
}

/**
 * The first of some accounts that is a client's (not staff), else the account of a lead's client; 0 when none.
 *
 * @param array<int,mixed> $accounts Account ids, in the order they count.
 * @param int              $lead_id  A lead whose client counts last, 0 for none.
 * @return int
 */
function mankai_conv_message_author_account( array $accounts, $lead_id ) {
	foreach ( $accounts as $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id && ! user_can( $user_id, 'manage_options' ) ) {
			return $user_id;
		}
	}
	$user_id = $lead_id && function_exists( 'mankai_contact_lead_client_user_id' ) ? absint( mankai_contact_lead_client_user_id( $lead_id ) ) : 0;
	return $user_id && ! user_can( $user_id, 'manage_options' ) ? $user_id : 0;
}
