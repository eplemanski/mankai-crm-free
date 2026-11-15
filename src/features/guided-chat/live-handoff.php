<?php
/**
 * Guided chat: asking a person to chat live.
 *
 * A request is a short-lived record, not a conversation. It waits about a minute (MANKAI_GCHAT_LIVE_WAIT) for a
 * staff member who is online to accept; only an accepted request creates a Messages conversation. States:
 *
 *   pending  -> accepted   a staff member accepted (one winner)
 *   pending  -> declined   every staff member who is online said "Not now"
 *   pending  -> expired    nobody answered in time (decided when somebody looks, never by a timer)
 *   pending  -> cancelled  the visitor changed their mind or left
 *
 * Who is "online" is the signal the staff CRM already sends: a visible CRM tab polls the unread summary every 30
 * seconds, which marks the staff member present for 40 seconds (mankai_conv_staff_present_anywhere()). A staff member
 * with no CRM screen open can still be reachable: the `mankai_gchat_live_reachable_staff` filter adds them (paid push
 * adds the people whose phone or computer gets chat request notices), so a visitor can ask while the studio is out.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most requests waiting at once, so a flood cannot fill the staff's screens. */
if ( ! defined( 'MANKAI_GCHAT_LIVE_MAX_PENDING' ) ) {
	define( 'MANKAI_GCHAT_LIVE_MAX_PENDING', 3 );
}

/**
 * Staff who get live chat requests: the people the studio ticked under "Who gets chat requests", or everyone who
 * answers Messages when nobody is ticked (or nobody ticked can still answer).
 *
 * @return int[] User IDs.
 */
function mankai_gchat_live_staff_ids() {
	if ( ! function_exists( 'mankai_conv_inbound_staff_user_ids' ) ) {
		return array();
	}
	$all    = mankai_conv_inbound_staff_user_ids();
	$chosen = array_values( array_intersect( $all, mankai_gchat_get_settings()['live_staff'] ) );
	return $chosen ? $chosen : $all;
}

/**
 * Staff who get live chat requests and are online right now: a CRM tab of theirs is open and visible.
 *
 * @return int[] User IDs.
 */
function mankai_gchat_staff_online_ids() {
	if ( ! function_exists( 'mankai_conv_staff_present_anywhere' ) ) {
		return array();
	}
	return array_values( array_filter( mankai_gchat_live_staff_ids(), 'mankai_conv_staff_present_anywhere' ) );
}

/**
 * Staff who get live chat requests and would hear about one now: online, or reachable another way.
 *
 * @return int[] User IDs.
 */
function mankai_gchat_staff_reachable_ids() {
	$staff = mankai_gchat_live_staff_ids();
	/**
	 * Filters the staff a live chat request reaches although no CRM screen of theirs is open. Paid push adds the
	 * people whose phone or computer gets chat request notices. Only people who get chat requests count.
	 *
	 * @param int[] $reachable Staff reachable another way (nobody unless a module adds them).
	 * @param int[] $staff     Staff who get live chat requests.
	 */
	$more = apply_filters( 'mankai_gchat_live_reachable_staff', array(), $staff );
	$more = array_intersect( $staff, array_map( 'absint', is_array( $more ) ? $more : array() ) );
	return array_values( array_unique( array_merge( mankai_gchat_staff_online_ids(), $more ) ) );
}

/**
 * Whether a visitor can be offered a live chat: the studio allows it and someone would hear about it.
 *
 * @return bool
 */
function mankai_gchat_live_available() {
	return ! empty( mankai_gchat_get_settings()['live_handoff'] ) && array() !== mankai_gchat_staff_reachable_ids();
}

/**
 * Storage key of a request.
 *
 * @param string $id Request id.
 * @return string
 */
function mankai_gchat_live_key( $id ) {
	return 'mankai_gchat_live_' . $id;
}

/**
 * A request, with the clock applied: a pending request past its time is expired.
 *
 * @param string   $id  Request id.
 * @param int|null $now Time to judge by (now when omitted).
 * @return array<string,mixed>|null Null when there is no such request.
 */
function mankai_gchat_live_get( $id, $now = null ) {
	$id  = sanitize_key( (string) $id );
	$row = '' !== $id ? mankai_gchat_live_read( mankai_gchat_live_key( $id ) ) : false;
	if ( ! is_array( $row ) ) {
		return null;
	}
	$now = null === $now ? time() : (int) $now;
	// Expiry is judged on every read and never written: a read must not overwrite an answer saved meanwhile.
	if ( 'pending' === $row['state'] && $now >= (int) $row['expires'] ) {
		$row['state'] = 'expired';
	}
	return $row;
}

/**
 * Reads a stored value past this request's copy of the options, so a read under a lock sees what another request saved.
 *
 * @param string $name Transient name (without the transient prefix).
 * @return mixed
 */
function mankai_gchat_live_read( $name ) {
	if ( function_exists( 'mankai_portal_option_cache_forget' ) ) {
		mankai_portal_option_cache_forget( '_transient_' . $name );
		mankai_portal_option_cache_forget( '_transient_timeout_' . $name );
	}
	return get_transient( $name );
}

/**
 * Runs a step on one request or on the list of requests while holding the lock every change of it takes, so two
 * answers (accept, not now, cancel) and a new request can never write over one another.
 *
 * @param string   $name Lock name: a request id, or `index`.
 * @param callable $run  The step.
 * @param mixed    $busy What to return when the lock cannot be had.
 * @return mixed What $run returns.
 */
function mankai_gchat_live_locked( $name, callable $run, $busy ) {
	$lock = 'gchat_live|' . sanitize_key( (string) $name );
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, 10 ) ) {
		return $busy;
	}
	try {
		return $run();
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * Stores a request and keeps it long enough to be read after it ends.
 *
 * @param array<string,mixed> $row Request.
 * @return void
 */
function mankai_gchat_live_put( array $row ) {
	set_transient( mankai_gchat_live_key( (string) $row['id'] ), $row, MANKAI_GCHAT_LIVE_WAIT + 10 * MINUTE_IN_SECONDS );
}

/**
 * The ids of requests that may still be waiting.
 *
 * @return string[]
 */
function mankai_gchat_live_index() {
	$index = mankai_gchat_live_read( 'mankai_gchat_live_index' );
	return is_array( $index ) ? array_values( array_filter( array_map( 'sanitize_key', $index ) ) ) : array();
}

/**
 * Requests waiting for an answer.
 *
 * @param int|null $now Time to judge by.
 * @return array<int,array<string,mixed>> Oldest first.
 */
function mankai_gchat_live_pending( $now = null ) {
	$out = array();
	foreach ( mankai_gchat_live_index() as $id ) {
		$row = mankai_gchat_live_get( $id, $now );
		if ( $row && 'pending' === $row['state'] ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Starts a request.
 *
 * @param string   $sid     Visitor id.
 * @param string   $name    Name the visitor gave (may be empty).
 * @param string   $summary What the visitor looked at (may be empty).
 * @param int|null $now     Time to start from.
 * @return array<string,mixed>|WP_Error `offline` when nobody can chat, `busy` when too many requests wait.
 */
function mankai_gchat_live_request( $sid, $name = '', $summary = '', $now = null ) {
	if ( ! mankai_gchat_live_available() ) {
		return new WP_Error( 'offline', __( 'Nobody is online to chat right now.', 'mankai-crm' ) );
	}
	// The daily cap on chats from one address is applied to the visitor who asks, here, never to the staff member who answers.
	if ( mankai_gchat_visitor_chat_cap_reached() ) {
		return new WP_Error( 'limit', __( 'Too many new chats today. Please try again later.', 'mankai-crm' ) );
	}
	$now     = null === $now ? time() : (int) $now;
	$created = false;
	$row     = mankai_gchat_live_locked(
		'index',
		static function () use ( $sid, $name, $summary, $now, &$created ) {
			$pending = mankai_gchat_live_pending( $now );
			foreach ( $pending as $row ) {
				if ( $row['sid'] === $sid ) {
					return $row;
				}
			}
			if ( count( $pending ) >= MANKAI_GCHAT_LIVE_MAX_PENDING ) {
				return new WP_Error( 'busy', __( 'Several people are asking to chat. Please try again in a minute.', 'mankai-crm' ) );
			}
			$row = mankai_gchat_live_new_row( $sid, $name, $summary, $now );
			mankai_gchat_live_put( $row );
			set_transient( 'mankai_gchat_live_index', array_merge( array_column( $pending, 'id' ), array( $row['id'] ) ), DAY_IN_SECONDS );
			$created = true;
			return $row;
		},
		new WP_Error( 'busy', __( 'Several people are asking to chat. Please try again in a minute.', 'mankai-crm' ) )
	);
	if ( $created ) {
		/**
		 * Fires when a visitor asks to chat live. Staff notifications (the CRM card, push) listen to this.
		 *
		 * @param array<string,mixed> $row The request.
		 */
		do_action( 'mankai_gchat_live_requested', $row );
	}
	return $row;
}

/**
 * The key a notice's Accept link carries for one request (gchat_key). Opening the CRM from a link answers a request
 * only with it, so a link someone else made cannot make a staff member accept a chat just by opening it.
 *
 * @param string $id Request id.
 * @return string
 */
function mankai_gchat_live_accept_key( $id ) {
	return substr( hash_hmac( 'sha256', 'gchat-accept|' . sanitize_key( (string) $id ), wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * A new, waiting request.
 *
 * @param string $sid     Visitor id.
 * @param string $name    Name the visitor gave (may be empty).
 * @param string $summary What the visitor looked at (may be empty).
 * @param int    $now     Time it starts.
 * @return array<string,mixed>
 */
function mankai_gchat_live_new_row( $sid, $name, $summary, $now ) {
	return array(
		'id'           => substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 16 ),
		'state'        => 'pending',
		'sid'          => (string) $sid,
		'uuid'         => (string) wp_generate_uuid4(),
		'name'         => substr( sanitize_text_field( $name ), 0, 60 ),
		'summary'      => sanitize_text_field( $summary ),
		'created'      => $now,
		'expires'      => $now + MANKAI_GCHAT_LIVE_WAIT,
		'declined_by'  => array(),
		'staff_id'     => 0,
		'staff_name'   => '',
		'conversation' => 0,
		'handed'       => false,
		'token_id'     => 0,
	);
}

/**
 * A staff member accepts a request. One staff member wins; the conversation is created here.
 *
 * @param string   $id       Request id.
 * @param int      $staff_id Staff user ID.
 * @param int|null $now      Time to judge by.
 * @return array<string,mixed>|WP_Error `gone` when there is no such request or it ended, `taken` when someone else accepted first.
 */
function mankai_gchat_live_accept( $id, $staff_id, $now = null ) {
	return mankai_gchat_live_locked(
		(string) $id,
		static function () use ( $id, $staff_id, $now ) {
			$row = mankai_gchat_live_get( $id, $now );
			if ( ! $row ) {
				return new WP_Error( 'gone', __( 'That chat request is gone.', 'mankai-crm' ) );
			}
			if ( 'accepted' === $row['state'] ) {
				return new WP_Error( 'taken', __( 'Someone else is already answering this chat.', 'mankai-crm' ) );
			}
			if ( 'pending' !== $row['state'] ) {
				return new WP_Error( 'gone', __( 'That chat request has ended.', 'mankai-crm' ) );
			}
			return mankai_gchat_live_open_chat( $row, absint( $staff_id ) );
		},
		new WP_Error( 'taken', __( 'Someone else is answering this chat.', 'mankai-crm' ) )
	);
}

/**
 * Creates the conversation for an accepted request and records the answer.
 *
 * @param array<string,mixed> $row      The pending request.
 * @param int                 $staff_id Staff user ID.
 * @return array<string,mixed>|WP_Error
 */
function mankai_gchat_live_open_chat( array $row, $staff_id ) {
	$started = mankai_gchat_start_conversation(
		array(
			'name'    => '' !== $row['name'] ? $row['name'] : __( 'Website visitor', 'mankai-crm' ),
			'summary' => (string) $row['summary'],
			'uuid'    => (string) $row['uuid'],
		)
	);
	if ( is_wp_error( $started ) ) {
		return $started;
	}
	$user                = $staff_id ? get_userdata( $staff_id ) : false;
	$row['state']        = 'accepted';
	$row['staff_id']     = $staff_id;
	$row['staff_name']   = $user ? sanitize_text_field( (string) $user->display_name ) : '';
	$row['conversation'] = $started['id'];
	$row['participant']  = $started['participant'];
	$first               = mankai_gchat_staff_first_name( $staff_id );
	// The visitor's chat opens with the studio's assistant saying a person is here, then a line saying who it is.
	mankai_conv_post_message(
		$started['id'],
		array(
			'kind'         => 'message',
			'author_type'  => 'assistant',
			'author_label' => mankai_gchat_assistant_name(),
			'body_text'    => mankai_gchat_say( 'live_accepted', array( 'staff' => $first ) ),
			'ctx_auth'     => 'system',
		)
	);
	mankai_gchat_live_post_line( $started['id'], 'joined', $staff_id, $first );
	mankai_gchat_live_put( $row );
	/** This action's documentation is with its first use, in mankai_gchat_live_decline(). */
	do_action( 'mankai_gchat_live_changed', $row );
	return $row;
}

/**
 * Points the visitor's browser at the conversation of their accepted request. The chat cookie goes with every answer
 * that tells this visitor "accepted", not only the first: the browser opens the chat on the answer it gets, and the
 * first one can be lost or overtaken (a phone that went to the staff app and back, a dropped connection, a slow answer
 * asked again). When only that one carried the cookie, the chat opened without its conversation, under the studio's
 * name, and the visitor and the staff member wrote into different conversations. The access is made once and reused.
 *
 * @param array<string,mixed> $row An accepted request, read for the visitor who asked.
 * @return void
 */
function mankai_gchat_live_hand_over( array $row ) {
	$given = absint( $row['token_id'] ?? 0 );
	$token = mankai_gchat_hand_over( (int) $row['conversation'], (int) ( $row['participant'] ?? 0 ), (string) $row['uuid'], $given );
	if ( ! empty( $row['handed'] ) && $given === $token ) {
		return;
	}
	// A person just said yes: the chat must not tell this visitor the studio is away.
	set_transient( 'mankai_gchat_here_' . $row['uuid'], 1, 3 * HOUR_IN_SECONDS );
	$row['handed']   = true;
	$row['token_id'] = $token;
	mankai_gchat_live_put( $row );
}

/**
 * A staff member says "Not now". The request ends as declined once every staff member it reaches has said so.
 *
 * @param string   $id       Request id.
 * @param int      $staff_id Staff user ID.
 * @param int|null $now      Time to judge by.
 * @return array<string,mixed>|WP_Error `gone` when there is no such request.
 */
function mankai_gchat_live_decline( $id, $staff_id, $now = null ) {
	return mankai_gchat_live_locked(
		(string) $id,
		static function () use ( $id, $staff_id, $now ) {
			$row = mankai_gchat_live_get( $id, $now );
			if ( ! $row ) {
				return new WP_Error( 'gone', __( 'That chat request is gone.', 'mankai-crm' ) );
			}
			if ( 'pending' !== $row['state'] ) {
				return $row; // Answered meanwhile: an accept is never written over.
			}
			$row['declined_by'] = array_values( array_unique( array_merge( (array) $row['declined_by'], array( absint( $staff_id ) ) ) ) );
			if ( ! array_diff( mankai_gchat_staff_reachable_ids(), $row['declined_by'] ) ) {
				$row['state'] = 'declined';
			}
			mankai_gchat_live_put( $row );
			/**
			 * Fires when a live chat request is answered ("Not now", accepted) or cancelled, after it is saved. The beacon
			 * that tells staff screens a request changed listens to this and to `mankai_gchat_live_requested`.
			 *
			 * @param array<string,mixed> $row The request as saved.
			 */
			do_action( 'mankai_gchat_live_changed', $row );
			return $row;
		},
		new WP_Error( 'gone', __( 'That chat request is busy. Please try again.', 'mankai-crm' ) )
	);
}

/**
 * The visitor cancels their request.
 *
 * @param string $id  Request id.
 * @param string $sid Visitor id; only the visitor who asked can cancel.
 * @return bool True when a pending request was cancelled.
 */
function mankai_gchat_live_cancel( $id, $sid ) {
	return true === mankai_gchat_live_locked(
		(string) $id,
		static function () use ( $id, $sid ) {
			$row = mankai_gchat_live_get( $id );
			if ( ! $row || 'pending' !== $row['state'] || $row['sid'] !== $sid ) {
				return false;
			}
			$row['state'] = 'cancelled';
			mankai_gchat_live_put( $row );
			/** This action's documentation is with its first use, in mankai_gchat_live_decline(). */
			do_action( 'mankai_gchat_live_changed', $row );
			return true;
		},
		false
	);
}

/**
 * Requests a staff member still has to answer: pending and not declined by them.
 *
 * @param int      $staff_id Staff user ID.
 * @param int|null $now      Time to judge by.
 * @return array<int,array{id:string,name:string,summary:string,seconds_left:int}>
 */
function mankai_gchat_live_for_staff( $staff_id, $now = null ) {
	$now = null === $now ? time() : (int) $now;
	$out = array();
	if ( ! in_array( absint( $staff_id ), mankai_gchat_live_staff_ids(), true ) ) {
		return $out;
	}
	foreach ( mankai_gchat_live_pending( $now ) as $row ) {
		if ( in_array( absint( $staff_id ), (array) $row['declined_by'], true ) ) {
			continue;
		}
		$out[] = array(
			'id'           => (string) $row['id'],
			'name'         => (string) $row['name'],
			'summary'      => (string) $row['summary'],
			'seconds_left' => max( 0, (int) $row['expires'] - $now ),
		);
	}
	return $out;
}

/**
 * Where one request stands for one staff member, for a screen that opens on it (a notification tapped): `waiting`
 * with who is asking and the seconds left while they can still answer, `yours` with the conversation when they
 * accepted it, `taken` when somebody else did, and `ended` for the rest (it ran out, the visitor left, everyone said
 * "Not now", this person did, or there is no such request).
 *
 * @param string   $id       Request id.
 * @param int      $staff_id Staff user ID.
 * @param int|null $now      Time to judge by.
 * @return array{state:string,id:string,name:string,summary:string,seconds_left:int,conversation:int}
 */
function mankai_gchat_live_state_for_staff( $id, $staff_id, $now = null ) {
	$now      = null === $now ? time() : (int) $now;
	$staff_id = absint( $staff_id );
	$row      = mankai_gchat_live_get( $id, $now );
	$out      = array(
		'state'        => 'ended',
		'id'           => $row ? (string) $row['id'] : '',
		'name'         => '',
		'summary'      => '',
		'seconds_left' => 0,
		'conversation' => 0,
	);
	if ( ! $row ) {
		return $out;
	}
	if ( 'accepted' === $row['state'] ) {
		$mine                = absint( $row['staff_id'] ) === $staff_id;
		$out['state']        = $mine ? 'yours' : 'taken';
		$out['conversation'] = $mine ? absint( $row['conversation'] ) : 0;
		return $out;
	}
	if ( 'pending' !== $row['state'] || in_array( $staff_id, array_map( 'absint', (array) $row['declined_by'] ), true ) ) {
		return $out;
	}
	$out['state']        = 'waiting';
	$out['name']         = (string) $row['name'];
	$out['summary']      = (string) $row['summary'];
	$out['seconds_left'] = max( 0, (int) $row['expires'] - $now );
	return $out;
}

/**
 * Whether a person has said yes to this visitor's live chat request recently, so the chat bubble does not call the studio away.
 *
 * @param bool $show Whether the away message may show.
 * @return bool
 */
function mankai_gchat_live_hides_away( $show ) {
	$uuid = function_exists( 'mankai_conv_public_visitor_uuid' ) ? mankai_conv_public_visitor_uuid() : '';
	return ( '' !== $uuid && false !== get_transient( 'mankai_gchat_here_' . $uuid ) ) ? false : $show;
}
add_filter( 'mankai_conv_show_away', 'mankai_gchat_live_hides_away' );
