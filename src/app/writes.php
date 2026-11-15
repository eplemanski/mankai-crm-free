<?php
/**
 * A write sent twice is done once. The browser makes a `request_id` once per action (a click on Save) and sends it
 * again when it retries, so an answer lost on the way back (a time-out after the save, stray output that broke the
 * JSON) does not save twice: the dispatcher keeps the answer to each `request_id` for ten minutes, per person, and
 * gives it back instead of running the write again. A write without one is refused as `invalid`. A retry that
 * arrives while the first is still running waits for it (a few seconds at most) and gives back its answer; if the
 * first is still running after that, the retry answers `in_progress` and runs nothing, and the browser may send it
 * again with the same `request_id`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `request_id` a write was sent with: 8 to 64 letters, digits, `-` or `_`.
 *
 * @param array<string,mixed> $op The operation as sent.
 * @return string The id, or '' when it has none.
 */
function mankai_app_request_id( array $op ) {
	$raw = is_array( $op['args'] ?? null ) && isset( $op['args']['request_id'] ) && is_string( $op['args']['request_id'] ) ? $op['args']['request_id'] : '';
	return 1 === preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $raw ) ? $raw : '';
}

/**
 * Where an answer to a write is kept: one person, one operation, one `request_id`.
 *
 * @param array<string,mixed> $op         The operation.
 * @param string              $request_id Its `request_id`.
 * @return string Transient name.
 */
function mankai_app_request_key( array $op, $request_id ) {
	return 'mankai_app_req_' . md5( get_current_user_id() . '|' . (string) $op['resource'] . '|' . (string) $op['op'] . '|' . $request_id );
}

/**
 * Run a write once per `request_id`.
 *
 * @param array<string,mixed>               $op        The operation.
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return array<string,mixed> Its result, or the result it had the first time.
 */
function mankai_app_run_write( array $op, array $resources ) {
	$request_id = mankai_app_request_id( $op );
	if ( '' === $request_id ) {
		return mankai_app_fail( 'invalid', '', array( 'request_id' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$key  = mankai_app_request_key( $op, $request_id );
	$ttl  = mankai_app_write_claim_seconds( $op, $resources );
	$sent = mankai_app_write_signature( $op, $resources );
	$kept = mankai_app_kept_for( get_transient( $key ), $sent );
	if ( null !== $kept ) {
		return $kept;
	}
	// Claimed before it runs, with the plugin's lock: a retry that arrives while the first is still running waits
	// for it instead of running the write a second time. (add_option() is not a mutex on every host; the lock is.)
	if ( ! mankai_app_claim_request( $key, $ttl ) && ! mankai_app_wait_for_request( $key, $ttl ) ) {
		return mankai_app_fail( 'in_progress' );
	}
	$kept = mankai_app_kept_for( mankai_app_kept_answer( $key ), $sent );
	if ( null !== $kept ) {
		mankai_app_release_request( $key );
		return $kept; // The first finished meanwhile: its answer (or, if it was sent with other content, a refusal).
	}
	$result = mankai_app_run_op( $op, $resources );
	// Every answer is kept, a server error too: a write that stored its change and then failed (an email that
	// would not send, a hook that threw) must not run a second time when the same action is sent again. Its
	// answer says the change may have been made, so the person looks before doing it again as a new action. An
	// operation that knows more (a gateway's own words after it was called) keeps its message.
	$generic = mankai_app_error_messages()['server'] ?? '';
	if ( mankai_app_is_fail( $result ) && 'server' === ( $result['error']['code'] ?? '' ) && ( $result['error']['message'] ?? '' ) === $generic ) {
		$result = mankai_app_fail( 'server', __( 'This change may have been made. Reload the page to see where it stands.', 'mankai-crm' ) );
	}
	set_transient(
		$key,
		array(
			'sent'   => $sent,
			'answer' => $result,
		),
		max( 10 * MINUTE_IN_SECONDS, $ttl )
	);
	mankai_app_release_request( $key );
	return $result;
}

/**
 * What a write was sent with, as one string: the operation's arguments as the dispatcher reads them (each by its
 * declaration), request_id aside, in a canonical order, secrets left out (mankai_app_signature_args()). A kept
 * answer belongs to the content it was the answer to. The hash is keyed with the site's salt (wp_hash()), which is
 * not in the database, so a kept fingerprint in a backup cannot be checked against guesses.
 *
 * @param array<string,mixed>               $op        The operation.
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return string A hash.
 */
function mankai_app_write_signature( array $op, array $resources ) {
	$entry = mankai_app_op_entry( $op, $resources );
	$args  = is_array( $op['args'] ?? null ) ? $op['args'] : array();
	unset( $args['request_id'] );
	$decls = is_array( $entry ) ? (array) ( $entry['args'] ?? array() ) : array();
	$read  = is_array( $entry ) ? mankai_app_check_args( $args, $decls ) : array( 'args' => $args );
	return wp_hash( (string) wp_json_encode( mankai_app_canonical( mankai_app_signature_args( (array) $read['args'], $decls ) ) ), 'nonce' );
}

/**
 * The argument types whose content never goes into a write's fingerprint.
 *
 * @return string[]
 */
function mankai_app_secret_arg_types() {
	return array( 'password' );
}

/**
 * Arguments for a write's fingerprint: each secret one (mankai_app_secret_arg_types(), in a list's records too) as a
 * fixed marker, so whether it was given still counts and what it was does not.
 *
 * @param array<string,mixed> $args  The arguments as read.
 * @param array<string,mixed> $decls Their declarations.
 * @return array<string,mixed>
 */
function mankai_app_signature_args( array $args, array $decls ) {
	foreach ( $decls as $name => $decl ) {
		if ( ! array_key_exists( $name, $args ) ) {
			continue;
		}
		$read = mankai_app_arg_decl( $decl );
		if ( in_array( $read['type'], mankai_app_secret_arg_types(), true ) ) {
			$args[ $name ] = '' === (string) $args[ $name ] ? '' : '(secret)';
		} elseif ( 'rows' === $read['type'] && is_array( $args[ $name ] ) ) {
			$args[ $name ] = array_map(
				static function ( $row ) use ( $read ) {
					return is_array( $row ) ? mankai_app_signature_args( $row, (array) $read['fields'] ) : $row;
				},
				$args[ $name ]
			);
		}
	}
	return $args;
}

/**
 * A kept answer for this request, if there is one: the answer itself when it was sent with the same content, and a
 * refusal when the same request_id comes back with other content (more words typed after an answer was lost), so a
 * changed write is never answered with the first one's answer as if it had been stored. Null when nothing is kept.
 *
 * @param mixed  $kept What is kept for the request (mankai_app_run_write()).
 * @param string $sent The signature of what is sent now (mankai_app_write_signature()).
 * @return array<string,mixed>|null
 */
function mankai_app_kept_for( $kept, $sent ) {
	if ( ! is_array( $kept ) || ! is_array( $kept['answer'] ?? null ) || ! isset( $kept['answer']['ok'] ) ) {
		return null;
	}
	if ( (string) ( $kept['sent'] ?? '' ) !== (string) $sent ) {
		return mankai_app_fail(
			'invalid',
			__( 'This was changed after it was sent. Try again.', 'mankai-crm' ),
			array( 'request_id' => __( 'Try again.', 'mankai-crm' ) )
		);
	}
	return $kept['answer'];
}

/**
 * How long a write's claim lasts: past the longest call the operation says it may make (`seconds` in its entry, a
 * gateway refund for one), so a retry that comes while that call is still out never finds the claim gone and runs the
 * write a second time. At least a minute, and a minute more than the operation's own longest call.
 *
 * @param array<string,mixed>               $op        The operation.
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return int Seconds.
 */
function mankai_app_write_claim_seconds( array $op, array $resources ) {
	$entry = mankai_app_op_entry( $op, $resources );
	$own   = is_array( $entry ) ? max( 0, (int) ( $entry['seconds'] ?? 0 ) ) : 0;
	return max( MINUTE_IN_SECONDS, $own + MINUTE_IN_SECONDS );
}

/**
 * Wait for the request that holds a claim to finish, and claim it then.
 *
 * @param string $key The request's key.
 * @param int    $ttl How long a claim lasts (mankai_app_write_claim_seconds()).
 * @return bool Whether the claim was had within the wait (`mankai_app_replay_wait`, 5 seconds by default).
 */
function mankai_app_wait_for_request( $key, $ttl = 60 ) {
	/**
	 * How long, in seconds, a retry waits for the same write still running in another request.
	 *
	 * @param float $seconds Seconds.
	 */
	$until = microtime( true ) + max( 0.0, (float) apply_filters( 'mankai_app_replay_wait', 5.0 ) );
	do {
		usleep( 200000 );
		/**
		 * Fires while a retry waits for the first copy of its write.
		 *
		 * @param string $key The request's key.
		 */
		do_action( 'mankai_app_replay_waiting', $key );
		if ( mankai_app_claim_request( $key, $ttl ) ) {
			return true;
		}
	} while ( microtime( true ) < $until );
	return false;
}

/**
 * The answer kept for a request, read past this request's caches (another request may have just stored it).
 *
 * @param string $key The request's key.
 * @return mixed The kept answer, or false.
 */
function mankai_app_kept_answer( $key ) {
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $key, 'transient' );
		wp_cache_delete( '_transient_' . $key, 'options' );
		wp_cache_delete( '_transient_timeout_' . $key, 'options' );
		$none = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $none ) ) {
			unset( $none[ '_transient_' . $key ], $none[ '_transient_timeout_' . $key ] );
			wp_cache_set( 'notoptions', $none, 'options' );
		}
	}
	return get_transient( $key );
}

/**
 * Claim a request before it runs (src/shared/locks.php).
 *
 * @param string $key The request's key.
 * @param int    $ttl How long the claim lasts, in seconds.
 * @return bool Whether this request may run it.
 */
function mankai_app_claim_request( $key, $ttl = 60 ) {
	return function_exists( 'mankai_portal_lock_acquire' ) ? (bool) mankai_portal_lock_acquire( $key . '_run', max( 60, (int) $ttl ) ) : true;
}

/**
 * Let a request's claim go.
 *
 * @param string $key The request's key.
 * @return void
 */
function mankai_app_release_request( $key ) {
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( $key . '_run' );
	}
}
