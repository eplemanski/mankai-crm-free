<?php
/**
 * Conversation access tokens: selector + verifier.
 *
 * The design exists because the obvious approach — one long random string stored
 * verbatim — has two problems this scheme fixes:
 *
 * - **Storage.** A stored raw token is a password in the clear. Here the row holds
 *   only `sha256(verifier)`, so a database read yields nothing usable (SEC-1).
 * - **Lookup.** Comparing a single opaque string means either an indexed lookup on
 *   the secret itself (timing/enumeration signal) or a table scan. Splitting into a
 *   public `selector` and a secret `verifier` gives one indexed lookup on the
 *   selector followed by exactly one `hash_equals()` on the secret (SEC-2).
 *
 * The raw verifier is returned **once**, by `mankai_conv_token_issue()`, and is never
 * written to the database, an option, a transient, a log, `mankai_mail_log`, or
 * `mankai_conversation_events`.
 *
 * Compare with `src/features/galleries/domain.php:1619` — the older gallery tokens
 * store the raw value and have no rate limiting. Those are deliberately not
 * retrofitted here; see KNOWN_ISSUES.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/** Access tokens roll for 60 days. */
if ( ! defined( 'MANKAI_CONV_TOKEN_ACCESS_TTL' ) ) {
	define( 'MANKAI_CONV_TOKEN_ACCESS_TTL', 60 * DAY_IN_SECONDS );
}

/** Verification tokens are short-lived and single-use. */
if ( ! defined( 'MANKAI_CONV_TOKEN_VERIFY_TTL' ) ) {
	define( 'MANKAI_CONV_TOKEN_VERIFY_TTL', 48 * HOUR_IN_SECONDS );
}

/**
 * Rating links live a month. Deliberately NOT single-use: someone who opens the
 * link and then does not rate must still be able to come back to it. Rating is
 * one-shot on its own (csat_at IS NULL), so a reused link cannot double-rate.
 */
if ( ! defined( 'MANKAI_CONV_TOKEN_CSAT_TTL' ) ) {
	define( 'MANKAI_CONV_TOKEN_CSAT_TTL', 30 * DAY_IN_SECONDS );
}

/** A superseded token keeps working this long so an older email still opens. */
if ( ! defined( 'MANKAI_CONV_TOKEN_GRACE' ) ) {
	define( 'MANKAI_CONV_TOKEN_GRACE', 7 * DAY_IN_SECONDS );
}

/** Floor for every validation attempt, so timing is not an oracle (SEC-8). */
if ( ! defined( 'MANKAI_CONV_TOKEN_MIN_RESPONSE_MS' ) ) {
	define( 'MANKAI_CONV_TOKEN_MIN_RESPONSE_MS', 120 );
}

/**
 * Generate a 256-bit URL-safe verifier.
 *
 * Prefers libsodium's constant-time base64; falls back to the same encoding built
 * from `random_bytes()`, which is always available on a supported PHP version.
 *
 * @return string
 */
function mankai_conv_generate_verifier() {
	$raw = random_bytes( 32 );
	if ( function_exists( 'sodium_bin2base64' ) && defined( 'SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING' ) ) {
		return sodium_bin2base64( $raw, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}
	return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * Issue a token. The raw verifier is returned once and never stored.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $participant_id  Participant the token authorises.
 * @param string              $purpose         'access', 'verify_email', 'csat' or 'mute'.
 * @param array<string,mixed> $args            claim_id, bound_email, created_by.
 * @return array{id:int,selector:string,verifier:string,url:string}|WP_Error
 */
function mankai_conv_token_issue( $conversation_id, $participant_id, $purpose = 'access', array $args = array() ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	// Values are stored in a VARCHAR(16); keep any new purpose short.
	$purpose = in_array( $purpose, array( 'access', 'verify_email', 'csat', 'mute' ), true ) ? $purpose : 'access';

	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return new WP_Error( 'cp_conv_token_context', __( 'Cannot issue a token for this conversation.', 'mankai-crm' ) );
	}
	$conversation = mankai_conv_get( $conversation_id );
	if ( null === $conversation ) {
		return new WP_Error( 'cp_conv_token_context', __( 'Cannot issue a token for this conversation.', 'mankai-crm' ) );
	}

	$selector = bin2hex( random_bytes( 8 ) );
	$verifier = mankai_conv_generate_verifier();
	if ( 'verify_email' === $purpose ) {
		$ttl = MANKAI_CONV_TOKEN_VERIFY_TTL;
	} elseif ( 'csat' === $purpose ) {
		$ttl = MANKAI_CONV_TOKEN_CSAT_TTL;
	} else {
		$ttl = MANKAI_CONV_TOKEN_ACCESS_TTL;
	}

	$bound_email = sanitize_email( (string) ( $args['bound_email'] ?? '' ) );
	$bound_hash  = ( '' !== $bound_email && function_exists( 'mankai_contact_email_hash' ) ) ? mankai_contact_email_hash( $bound_email ) : '';

	$ok = $wpdb->insert(
		mankai_conv_tokens_table(),
		array(
			'conversation_id'  => $conversation_id,
			'participant_id'   => $participant_id,
			'claim_id'         => absint( $args['claim_id'] ?? 0 ),
			'purpose'          => $purpose,
			'selector'         => $selector,
			// SEC-1: the hash, never the value.
			'verifier_hash'    => hash( 'sha256', $verifier ),
			'bound_email_hash' => $bound_hash,
			'secret_version'   => absint( $conversation['secret_version'] ),
			'expires_at'       => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
			'created_at'       => gmdate( 'Y-m-d H:i:s' ),
			'created_by'       => absint( $args['created_by'] ?? 0 ),
		),
		array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' )
	);
	if ( ! $ok ) {
		return new WP_Error( 'cp_conv_token_store', __( 'Could not issue a link. Please try again.', 'mankai-crm' ) );
	}

	$token_id = (int) $wpdb->insert_id;

	// Note what was issued, never the secret.
	mankai_conv_log_event(
		$conversation_id,
		'token_issued',
		array(
			'token_id'       => $token_id,
			'purpose'        => $purpose,
			'participant_id' => $participant_id,
		),
		array(
			'actor_type' => 'system',
			'actor_id'   => absint( $args['created_by'] ?? 0 ),
		)
	);

	return array(
		'id'       => $token_id,
		'selector' => $selector,
		'verifier' => $verifier,
		'url'      => mankai_conv_token_url( $selector, $verifier, $purpose ),
	);
}

/**
 * Portal base slug used in tokenized conversation URLs.
 *
 * Must match `mankai_conv_parse_token_route_path()`. Dashboard permalinks can be
 * the site front page (`/`) or a renamed page; those must not become the
 * token prefix or the email CTA 404s and never sets a session cookie.
 *
 * @return string
 */
function mankai_conv_token_portal_base_slug() {
	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$slug = trim( (string) mankai_portal_get_portal_base_slug(), '/' );
		if ( '' !== $slug ) {
			return $slug;
		}
	}
	return 'account';
}

/**
 * Build the token URL.
 *
 * A **path segment**, not a query string: query strings leak through Referer
 * headers, server logs, and analytics far more readily than path segments, and the
 * route strips the token immediately anyway via the cookie exchange.
 *
 * @param string $selector Selector.
 * @param string $verifier Raw verifier.
 * @param string $purpose  'access', 'verify_email' or 'csat'.
 * @return string
 */
function mankai_conv_token_url( $selector, $verifier, $purpose = 'access' ) {
	if ( 'verify_email' === $purpose ) {
		$segment = 'verify';
	} elseif ( 'csat' === $purpose ) {
		$segment = 'rate';
	} else {
		$segment = 'c';
	}
	$path = mankai_conv_token_portal_base_slug() . '/' . $segment . '/' . rawurlencode( $selector ) . '/' . rawurlencode( $verifier );
	if ( function_exists( 'home_url' ) ) {
		return home_url( '/' . $path );
	}
	$base = function_exists( 'mankai_portal_get_dashboard_url' ) ? mankai_portal_get_dashboard_url() : '/';
	return trailingslashit( $base ) . $segment . '/' . rawurlencode( $selector ) . '/' . rawurlencode( $verifier );
}

/**
 * The generic validation failure.
 *
 * Every rejection returns this exact shape — unknown selector, wrong verifier,
 * expired, revoked, stale secret_version. Distinguishing them would let an
 * attacker enumerate valid selectors (SEC-8).
 *
 * @return array{ok:false,reason:string}
 */
function mankai_conv_token_generic_failure() {
	return array(
		'ok'     => false,
		// Deliberately identical for every cause, and actionable without
		// revealing whether the link, the address, or the timing was wrong.
		'reason' => 'invalid_or_expired',
	);
}

/**
 * The participant a valid token opens its session as, or 0 to refuse the link.
 *
 * After a merge a client's link names a revoked row, or one left on the tombstone, so it opens as
 * the live conversation's client. A staff link never does: it opens only for its own row while that
 * row acts as staff (staff-access.php), so an unassigned or demoted user's old link opens nothing.
 *
 * @param int $conversation_id Live conversation ID.
 * @param int $participant_id  Participant the token was issued for.
 * @return int
 */
function mankai_conv_token_session_participant_id( $conversation_id, $participant_id ) {
	$conversation_id = absint( $conversation_id );
	$participant_id  = absint( $participant_id );
	$part            = mankai_conv_get_participant( $participant_id );
	if ( is_array( $part ) && 'staff' === (string) ( $part['party_type'] ?? '' ) ) {
		return mankai_conv_participant_is_staff( $part ) && absint( $part['conversation_id'] ?? 0 ) === $conversation_id ? $participant_id : 0;
	}
	$stale = ! is_array( $part ) || ! empty( $part['revoked_at'] ) || absint( $part['conversation_id'] ?? 0 ) !== $conversation_id;
	if ( $stale && function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$live = absint( mankai_conv_claim_client_participant_id( $conversation_id ) );
		if ( $live ) {
			return $live;
		}
	}
	return $participant_id;
}

/**
 * Validate a token.
 *
 * Returns an **authorization result only** — never the conversation payload. The
 * caller loads data afterwards, so a validation bug cannot itself leak content.
 *
 * @param string $selector Selector from the URL.
 * @param string $verifier Raw verifier from the URL.
 * @return array{ok:bool,reason?:string,token_id?:int,conversation_id?:int,participant_id?:int,purpose?:string,claim_id?:int}
 */
function mankai_conv_token_validate( $selector, $verifier ) {
	global $wpdb;

	$started = microtime( true );
	$fail    = static function () use ( $started ) {
		mankai_conv_token_pad_response( $started );
		return mankai_conv_token_generic_failure();
	};

	$selector = trim( (string) $selector );
	$verifier = (string) $verifier;

	if ( 16 !== strlen( $selector ) || ! ctype_xdigit( $selector ) || '' === $verifier || ! mankai_conv_schema_ready() ) {
		return $fail();
	}

	// Per-IP and per-selector limits. Both are checked before any DB work so a
	// flood cannot be turned into database load.
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		// Two dimensions: per-IP stops a broad guessing run, per-selector stops a
		// distributed run against one known link.
		if ( is_wp_error( mankai_pi_rate_limit( 'conv_token', array( mankai_pi_client_ip() ), 10, 600 ) ) ) {
			return $fail();
		}
		if ( is_wp_error( mankai_pi_rate_limit( 'conv_token_sel', array( $selector ), 30, 3600 ) ) ) {
			return $fail();
		}
	}

	$tokens = mankai_conv_tokens_table();
	$convs  = mankai_conv_table();

	// Single indexed lookup on the UNIQUE selector.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT t.*, c.secret_version AS conv_secret_version
			 FROM {$tokens} t
			 INNER JOIN {$convs} c ON c.id = t.conversation_id
			 WHERE t.selector = %s LIMIT 1",
			$selector
		),
		ARRAY_A
	);
	if ( ! is_array( $row ) ) {
		return $fail();
	}

	// SEC-2: constant-time comparison, always performed even when other checks
	// will reject, so a bad selector and a bad verifier cost the same.
	$matches = hash_equals( (string) $row['verifier_hash'], hash( 'sha256', $verifier ) );

	$now     = time();
	$expired = strtotime( (string) $row['expires_at'] . ' UTC' ) < $now;
	$revoked = ! empty( $row['revoked_at'] ) && strtotime( (string) $row['revoked_at'] . ' UTC' ) <= $now;
	$stale   = (int) $row['secret_version'] !== (int) $row['conv_secret_version'];

	if ( ! $matches || $expired || $revoked || $stale ) {
		mankai_conv_log_event(
			(int) $row['conversation_id'],
			'token_rejected',
			array( 'token_id' => (int) $row['id'] ),
			array( 'actor_type' => 'system' )
		);
		return $fail();
	}

	mankai_conv_token_record_use( $row );
	mankai_conv_token_pad_response( $started );

	$conversation_id = (int) $row['conversation_id'];
	$participant_id  = (int) $row['participant_id'];
	if ( function_exists( 'mankai_conv_resolve_live_conversation_id' ) ) {
		$live = absint( mankai_conv_resolve_live_conversation_id( $conversation_id ) );
		if ( $live ) {
			$conversation_id = $live;
		}
	}
	if ( $conversation_id && function_exists( 'mankai_conv_get_participant' ) ) {
		$participant_id = mankai_conv_token_session_participant_id( $conversation_id, $participant_id );
		if ( ! $participant_id ) {
			return $fail();
		}
	}

	return array(
		'ok'              => true,
		'token_id'        => (int) $row['id'],
		'conversation_id' => $conversation_id,
		'participant_id'  => $participant_id,
		'purpose'         => (string) $row['purpose'],
		'claim_id'        => (int) $row['claim_id'],
	);
}

/**
 * Hold every validation to a uniform minimum duration.
 *
 * @param float $started microtime(true) at entry.
 * @return void
 */
function mankai_conv_token_pad_response( $started ) {
	$elapsed_ms = ( microtime( true ) - (float) $started ) * 1000;
	$floor_ms   = (int) MANKAI_CONV_TOKEN_MIN_RESPONSE_MS;
	if ( $elapsed_ms < $floor_ms ) {
		usleep( (int) ( ( $floor_ms - $elapsed_ms ) * 1000 ) );
	}
}

/**
 * Record a successful use, and flag a first sighting from a new IP.
 *
 * @param array<string,mixed> $row Token row.
 * @return void
 */
function mankai_conv_token_record_use( array $row ) {
	global $wpdb;

	$token_id = (int) $row['id'];
	$ip_hash  = mankai_conv_hash_ip();
	$seen_key = 'mankai_conv_tok_ip_' . $token_id . '_' . substr( $ip_hash, 0, 16 );
	$new_ip   = ( '' !== $ip_hash && ! get_transient( $seen_key ) );

	if ( $new_ip ) {
		set_transient( $seen_key, 1, 30 * DAY_IN_SECONDS );
	}

	$table = mankai_conv_tokens_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table}
			 SET use_count = use_count + 1, last_used_at = %s, distinct_ip_count = distinct_ip_count + %d
			 WHERE id = %d",
			gmdate( 'Y-m-d H:i:s' ),
			$new_ip ? 1 : 0,
			$token_id
		)
	);

	// A verification link is single-use: burn it the moment it works.
	if ( 'verify_email' === (string) $row['purpose'] ) {
		mankai_conv_token_revoke( $token_id, 'single_use' );
	}

	mankai_conv_log_event( (int) $row['conversation_id'], 'token_used', array( 'token_id' => $token_id ), array( 'actor_type' => 'client' ) );
	if ( $new_ip ) {
		mankai_conv_log_event( (int) $row['conversation_id'], 'token_new_ip', array( 'token_id' => $token_id ), array( 'actor_type' => 'client' ) );
	}
}

/**
 * Issue a replacement token, leaving the old one usable for a grace period.
 *
 * Without the grace window, rotating on every notification would break the link in
 * the email the recipient is actually holding.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Participant ID.
 * @return array{id:int,selector:string,verifier:string,url:string}|WP_Error
 */
function mankai_conv_token_rotate( $conversation_id, $participant_id ) {
	global $wpdb;

	$fresh = mankai_conv_token_issue( $conversation_id, $participant_id, 'access' );
	if ( is_wp_error( $fresh ) ) {
		return $fresh;
	}

	$table  = mankai_conv_tokens_table();
	$expiry = gmdate( 'Y-m-d H:i:s', time() + MANKAI_CONV_TOKEN_GRACE );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table}
			 SET revoked_at = %s, superseded_by = %d
			 WHERE conversation_id = %d AND participant_id = %d AND purpose = 'access'
			   AND id <> %d AND revoked_at IS NULL",
			$expiry,
			(int) $fresh['id'],
			absint( $conversation_id ),
			absint( $participant_id ),
			(int) $fresh['id']
		)
	);

	return $fresh;
}

/**
 * Revoke one token immediately.
 *
 * @param int    $token_id Token ID.
 * @param string $reason   Recorded in the event log.
 * @return bool
 */
function mankai_conv_token_revoke( $token_id, $reason = 'manual' ) {
	global $wpdb;

	$token_id = absint( $token_id );
	if ( ! $token_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$table = mankai_conv_tokens_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$conversation_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT conversation_id FROM {$table} WHERE id = %d", $token_id ) );

	$updated = $wpdb->update(
		$table,
		array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
		array( 'id' => $token_id ),
		array( '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		return false;
	}

	mankai_conv_log_event(
		$conversation_id,
		'token_revoked',
		array(
			'token_id' => $token_id,
			'reason'   => sanitize_key( $reason ),
		)
	);
	return true;
}

/**
 * Revoke every token **and** every cookie for a conversation, in one write.
 *
 * Bumping `secret_version` is what makes this instant: the token rows, the
 * session cookies and the chat widget's visitor cookie all carry the version
 * they were minted under, so a single increment invalidates all of them without
 * touching either (SEC-4). The thread also lets go of the widget's visitor id,
 * so that browser's next message starts a new chat instead of finding it again.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $actor_id        Staff user performing the revocation.
 * @return bool
 */
function mankai_conv_revoke_all_access( $conversation_id, $actor_id = 0 ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return false;
	}
	$convs = mankai_conv_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$convs} SET secret_version = secret_version + 1, visitor_uuid = NULL, updated_at = %s WHERE id = %d",
			gmdate( 'Y-m-d H:i:s' ),
			$conversation_id
		)
	);
	if ( ! $updated ) {
		return false;
	}

	mankai_conv_log_event(
		$conversation_id,
		'token_revoked',
		array(
			'scope'  => 'all',
			'method' => 'secret_version_bump',
		),
		array(
			'actor_type' => 'staff',
			'actor_id'   => absint( $actor_id ),
		)
	);
	return true;
}

/**
 * Self-service replacement link for an expired one.
 *
 * Returns the **same** result whether or not the address matched, so the endpoint
 * cannot be used to test which addresses are known. Mail is only sent on a match.
 *
 * @param string $email           Address the visitor typed.
 * @param int    $conversation_id Conversation the expired link pointed at.
 * @return array{ok:bool,message:string}
 */
function mankai_conv_request_new_link( $email, $conversation_id ) {
	global $wpdb;

	$generic = array(
		'ok'      => true,
		'message' => __( 'If that email matches this conversation, a new link is on its way.', 'mankai-crm' ),
	);

	$email           = sanitize_email( (string) $email );
	$conversation_id = absint( $conversation_id );

	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' )
		&& is_wp_error( mankai_pi_rate_limit( 'conv_new_link', array( mankai_pi_client_ip(), $email ), 5, 900 ) ) ) {
		return $generic;
	}
	if ( ! is_email( $email ) || ! $conversation_id || ! mankai_conv_schema_ready() ) {
		return $generic;
	}

	$hash  = function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( $email ) : '';
	$table = mankai_conv_participants_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$participant_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE conversation_id = %d AND email_hash = %s AND revoked_at IS NULL LIMIT 1",
			$conversation_id,
			$hash
		)
	);
	if ( ! $participant_id ) {
		return $generic;
	}

	$token = mankai_conv_token_rotate( $conversation_id, $participant_id );
	if ( is_wp_error( $token ) ) {
		return $generic;
	}

	/**
	 * Fires when a replacement access link has been minted and should be emailed.
	 *
	 * The raw verifier travels in `$token['url']` and must reach exactly one
	 * place: the CTA of one email. Never log it.
	 *
	 * @param int                 $conversation_id Conversation ID.
	 * @param int                 $participant_id  Participant ID.
	 * @param array<string,mixed> $token           Issued token including the URL.
	 */
	do_action( 'mankai_conversation_link_requested', $conversation_id, $participant_id, $token );

	return $generic;
}

/**
 * Email the replacement link a visitor asked for on the expired-link page.
 *
 * The page says "a new link is on its way", but nothing listened for the
 * request, so no email was ever sent. It goes only to the participant whose
 * address matched (mankai_conv_request_new_link() checked that), from the studio,
 * with the new link as its button. The visitor asked for it, so it is sent
 * whatever the new-messages email's on/off switch says; that template lends it
 * its button style, sign-off and sender. Never retried: the link must not sit
 * in a retry queue.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $participant_id  Participant the link opens as.
 * @param array<string,mixed> $token           Issued token; its url carries the raw verifier.
 * @return bool
 */
function mankai_conv_send_new_link_mail( $conversation_id, $participant_id, $token ) {
	$participant = mankai_conv_get_participant( absint( $participant_id ) );
	$url         = is_array( $token ) ? (string) ( $token['url'] ?? '' ) : '';
	$to          = is_array( $participant ) && function_exists( 'mankai_conv_notify_recipient_email' ) ? mankai_conv_notify_recipient_email( $participant ) : '';
	if ( '' === $url || '' === $to || ! function_exists( 'mankai_conv_send_client_mail' ) ) {
		return false;
	}

	$text = __( 'Here is a fresh link to your conversation. It opens right where you left off.', 'mankai-crm' );
	$site = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
	$sent = mankai_conv_send_client_mail(
		$to,
		/* translators: %s: studio name */
		sprintf( __( 'Your link to your conversation with %s', 'mankai-crm' ), $site ),
		function_exists( 'mankai_conv_mail_body_p' ) ? mankai_conv_mail_body_p( $text, mankai_conv_mail_style_tokens(), '16' ) : '<p>' . esc_html( $text ) . '</p>',
		array(
			'event_key'       => 'conversation_link_requested',
			'template'        => 'conversation_missed_messages',
			'keep_subject'    => true,
			'conversation_id' => absint( $conversation_id ),
			'cta_url'         => $url,
			'cta_label'       => __( 'Open conversation', 'mankai-crm' ),
			'mute_url'        => function_exists( 'mankai_conv_mute_url' ) ? mankai_conv_mute_url( $conversation_id, $participant_id ) : '',
			'event_context'   => array(
				'contact_name'     => function_exists( 'mankai_conv_mail_contact_name' ) ? mankai_conv_mail_contact_name( $participant ) : '',
				'contact_email'    => $to,
				'conversation_url' => $url,
			),
		)
	);
	mankai_conv_log_event(
		absint( $conversation_id ),
		$sent ? 'notify_sent' : 'notify_failed',
		array(
			'participant_id' => absint( $participant_id ),
			'kind'           => 'new_link',
		)
	);
	return (bool) $sent;
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conversation_link_requested', 'mankai_conv_send_new_link_mail', 10, 3 );
}
