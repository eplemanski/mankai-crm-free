<?php
/**
 * Shared abuse controls for owned public endpoints (SEC-003).
 *
 * Fixed-window counters stored in transients: bounded memory (TTL), no
 * unbounded queries, works with or without a persistent object cache.
 * Nonces remain CSRF-only; these budgets are the anti-abuse layer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/option-cache.php';

/**
 * Pack a textual IP for byte comparison.
 *
 * IPv4-mapped IPv6 (::ffff:a.b.c.d, common on dual-stack sockets) collapses to
 * its 4-byte IPv4 form so it matches IPv4 ranges.
 *
 * @access private
 * @param mixed $ip Candidate address.
 * @return string|false 4 or 16 packed bytes, or false when not a valid IP.
 */
function mankai_pi_ip_pack( $ip ) {
	if ( ! is_string( $ip ) ) {
		return false;
	}
	$ip = trim( $ip );
	if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}
	$packed = inet_pton( $ip );
	if ( ! is_string( $packed ) ) {
		return false;
	}
	if ( 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
		return substr( $packed, 12 );
	}
	return $packed;
}

/**
 * Whether an IP falls inside a CIDR block (IPv4 or IPv6).
 *
 * Malformed addresses, blocks, or prefix lengths return false without warnings.
 * A block without "/bits" matches that single address.
 *
 * @access private
 * @param mixed $ip   Address to test.
 * @param mixed $cidr Block such as "173.245.48.0/20" or "2400:cb00::/32".
 * @return bool
 */
function mankai_pi_ip_in_cidr( $ip, $cidr ) {
	$packed = mankai_pi_ip_pack( $ip );
	if ( false === $packed || ! is_string( $cidr ) ) {
		return false;
	}
	$parts   = explode( '/', trim( $cidr ), 2 );
	$network = false !== filter_var( $parts[0], FILTER_VALIDATE_IP ) ? inet_pton( $parts[0] ) : false;
	if ( ! is_string( $network ) || strlen( $network ) !== strlen( $packed ) ) {
		return false;
	}
	$bits = strlen( $network ) * 8;
	if ( isset( $parts[1] ) ) {
		if ( 1 !== preg_match( '/^\d{1,3}$/', $parts[1] ) || (int) $parts[1] > $bits ) {
			return false;
		}
		$bits = (int) $parts[1];
	}
	$whole = intdiv( $bits, 8 );
	if ( $whole > 0 && substr( $packed, 0, $whole ) !== substr( $network, 0, $whole ) ) {
		return false;
	}
	$rest = $bits % 8;
	if ( 0 === $rest ) {
		return true;
	}
	$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
	return ( ord( $packed[ $whole ] ) & $mask ) === ( ord( $network[ $whole ] ) & $mask );
}

/**
 * Whether an IP falls inside any of the given CIDR blocks.
 *
 * @access private
 * @param mixed $ip     Address to test.
 * @param array $ranges CIDR blocks; non-string entries never match.
 * @return bool
 */
function mankai_pi_ip_in_ranges( $ip, array $ranges ) {
	foreach ( $ranges as $cidr ) {
		if ( mankai_pi_ip_in_cidr( $ip, $cidr ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether an IP is a valid, publicly routable address (not private/reserved).
 *
 * @access private
 * @param mixed $ip Candidate address.
 * @return bool
 */
function mankai_pi_ip_is_public( $ip ) {
	$packed = mankai_pi_ip_pack( $ip );
	if ( false === $packed ) {
		return false;
	}
	// Judge a mapped address by the IPv4 it carries: filter_var alone passes ::ffff:10.0.0.1.
	return false !== filter_var( (string) inet_ntop( $packed ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/**
 * Client address reported by a local reverse proxy / load balancer.
 *
 * Returns '' unless the TCP peer is loopback or private-network, since only
 * such a peer's forwarding headers can be trusted. Then only the right-most
 * X-Forwarded-For hop counts: it is the one our own proxy appended (the peer's
 * view of who connected), while everything to its left was written by the
 * client or by proxies we know nothing about. When that hop is not a public
 * address the answer is '' and the caller keeps the TCP peer. X-Real-IP is
 * never read: a proxy that forwards a client's own X-Real-IP untouched would
 * let that client pick its budget key. A site that trusts its proxy's
 * X-Real-IP says so through the `mankai_pi_client_ip` filter.
 *
 * @access private
 * @param string $remote_addr Validated REMOTE_ADDR (the TCP peer).
 * @param string $forwarded   X-Forwarded-For header value.
 * @return string Public client IP, or '' when none can be trusted.
 */
function mankai_pi_forwarded_client_ip( $remote_addr, $forwarded ) {
	$local = array( '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7' );
	if ( ! mankai_pi_ip_in_ranges( $remote_addr, $local ) ) {
		return '';
	}

	$hops = explode( ',', (string) $forwarded );
	$hop  = trim( (string) end( $hops ) );
	return mankai_pi_ip_is_public( $hop ) ? $hop : '';
}

/**
 * Best-effort client IP for rate limiting.
 *
 * Trust model: REMOTE_ADDR (the TCP peer) is the only value an internet client
 * cannot forge, so it is the default. Forwarding headers are read only when
 * that peer is a proxy we can vouch for; from any other peer they are ignored,
 * because anyone can send them and they would let an attacker pick a fresh
 * budget per request.
 *
 * - Peer inside Cloudflare's published edge ranges (filterable via
 *   `mankai_pi_trusted_proxy_ranges`): CF-Connecting-IP, when it is a valid IP.
 * - Peer on loopback or a private network (127/8, 10/8, 172.16/12,
 *   192.168/16, ::1, fc00::/7): a same-host or same-LAN reverse proxy or load
 *   balancer, since internet traffic cannot arrive from those sources. Use the
 *   right-most X-Forwarded-For hop, the one that proxy appended, when it is a
 *   public address. If that hop is itself a Cloudflare edge, its
 *   CF-Connecting-IP is honoured as above. X-Real-IP is never used.
 *
 * This assumes the local proxy appends to X-Forwarded-For. A host whose proxy
 * does not, or whose topology is not covered here (e.g. a load balancer on
 * public addresses, or a proxy whose X-Real-IP the site trusts), should correct
 * the result with the `mankai_pi_client_ip` filter, which receives the validated
 * REMOTE_ADDR as its second argument.
 *
 * @return string Validated IP, or '' when REMOTE_ADDR is missing or invalid.
 */
function mankai_pi_client_ip() {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Every value below is validated with filter_var( FILTER_VALIDATE_IP ) before use; a valid IP contains nothing wp_unslash would change.
	$server = array();
	foreach ( array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $name ) {
		$server[ $name ] = ( isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ) ? trim( $_SERVER[ $name ] ) : '';
	}
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

	$remote_addr = false !== filter_var( $server['REMOTE_ADDR'], FILTER_VALIDATE_IP ) ? $server['REMOTE_ADDR'] : '';
	$ip          = $remote_addr;

	if ( '' !== $remote_addr ) {
		$peer      = $remote_addr;
		$forwarded = mankai_pi_forwarded_client_ip( $remote_addr, $server['HTTP_X_FORWARDED_FOR'] );
		if ( '' !== $forwarded ) {
			$ip   = $forwarded;
			$peer = $forwarded;
		}

		$cf_ip = $server['HTTP_CF_CONNECTING_IP'];
		if ( '' !== $cf_ip && false !== filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
			// Cloudflare edge ranges, https://www.cloudflare.com/ips/ .
			$ranges = array(
				'173.245.48.0/20',
				'103.21.244.0/22',
				'103.22.200.0/22',
				'103.31.4.0/22',
				'141.101.64.0/18',
				'108.162.192.0/18',
				'190.93.240.0/20',
				'188.114.96.0/20',
				'197.234.240.0/22',
				'198.41.128.0/17',
				'162.158.0.0/15',
				'104.16.0.0/13',
				'104.24.0.0/14',
				'172.64.0.0/13',
				'131.0.72.0/22',
				'2400:cb00::/32',
				'2606:4700::/32',
				'2803:f800::/32',
				'2405:b500::/32',
				'2405:8100::/32',
				'2a06:98c0::/29',
				'2c0f:f248::/32',
			);
			if ( function_exists( 'apply_filters' ) ) {
				$ranges = apply_filters( 'mankai_pi_trusted_proxy_ranges', $ranges );
			}
			if ( is_array( $ranges ) && mankai_pi_ip_in_ranges( $peer, $ranges ) ) {
				$ip = $cf_ip;
			}
		}
	}

	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_pi_client_ip', $ip, $remote_addr );
		$ip       = is_scalar( $filtered ) ? trim( (string) $filtered ) : $ip;
	}
	return $ip;
}

/**
 * Consume one unit of a fixed-window budget.
 *
 * Each dimension's window opens on its first hit and closes `$window` seconds
 * later no matter how many hits land inside it; hits never push the reset out.
 *
 * @param string   $action  Budget name (sanitized key).
 * @param string[] $keys    Dimension values (IP, email, ...). Empty values are skipped.
 * @param int      $max     Maximum requests per window per dimension.
 * @param int      $window  Window length in seconds.
 * @param int      $weight  What one hit costs against the budget: 1 for a request, a byte count for a volume budget.
 * @return true|WP_Error true when allowed; WP_Error `cp_pi_rate_limited` when any dimension is exhausted.
 */
function mankai_pi_rate_limit( $action, array $keys, $max, $window, $weight = 1 ) {
	$enabled = true;
	if ( function_exists( 'apply_filters' ) ) {
		$enabled = (bool) apply_filters( 'mankai_pi_rate_limit_enabled', true, $action );
		$max     = (int) apply_filters( 'mankai_pi_rate_limit_budget', (int) $max, $action, $keys, (int) $window );
	}
	if ( ! $enabled ) {
		return true;
	}

	$action = sanitize_key( (string) $action );
	$max    = max( 1, (int) $max );
	$window = max( 10, (int) $window );
	$weight = max( 1, (int) $weight );
	$now    = time();

	foreach ( $keys as $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			continue;
		}
		if ( ! mankai_pi_rate_limit_hit( 'mankai_pi_rl_' . $action . '_' . md5( strtolower( $key ) ), $max, $window, $now, $weight ) ) {
			return new WP_Error(
				'cp_pi_rate_limited',
				__( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' )
			);
		}
	}

	return true;
}

/**
 * Counts one hit in a budget bucket, or refuses it, with the read and the write held under the bucket's lock.
 *
 * Without the lock, requests that arrive together all read the same count and all pass, so a client with a few
 * dozen parallel workers gets that many tries per round instead of one. A request that cannot get the lock in about
 * a second is refused: parallel load is what the budget is there to stop.
 *
 * @access private
 * @param string $tkey   Transient key of the bucket.
 * @param int    $max    Hits allowed per window.
 * @param int    $window Window length in seconds.
 * @param int    $now    Current time.
 * @param int    $weight What the hit costs against the budget.
 * @return bool True when the hit was counted and allowed, false when the budget is used up.
 */
function mankai_pi_rate_limit_hit( $tkey, $max, $window, $now, $weight = 1 ) {
	$lock = 'pi_rl|' . $tkey;
	$use  = function_exists( 'mankai_portal_lock_acquire' ) && function_exists( 'mankai_portal_lock_release' );
	if ( $use ) {
		$held = false;
		for ( $try = 0; $try < 40 && ! $held; $try++ ) {
			$held = mankai_portal_lock_acquire( $lock, 5 );
			if ( ! $held ) {
				usleep( 25000 );
			}
		}
		if ( ! $held ) {
			return false;
		}
	}

	try {
		if ( $use ) {
			// Without a persistent object cache a transient is an option, and get_option() would return the copy cached
			// earlier in this request, not the count another request saved while it held the lock.
			mankai_portal_option_cache_forget( '_transient_' . $tkey );
			mankai_portal_option_cache_forget( '_transient_timeout_' . $tkey );
		}
		$state = get_transient( $tkey );

		if ( is_array( $state ) && isset( $state['r'] ) && (int) $state['r'] > $now ) {
			$count = max( 0, (int) ( $state['c'] ?? 0 ) );
			// Never let a stored reset outlive one current window (e.g. after a
			// window was shortened), so a counter cannot linger past its budget.
			$reset = min( (int) $state['r'], $now + $window );
		} else {
			// Missing or expired window starts fresh. A legacy plain-int counter
			// (from before windows were pinned) keeps its count in a new window.
			$count = ( ! is_array( $state ) && is_numeric( $state ) ) ? max( 0, (int) $state ) : 0;
			$reset = $now + $window;
		}

		if ( $count + $weight > $max ) {
			return false;
		}
		// The TTL is the time left in this window, so the expiry never moves forward.
		set_transient(
			$tkey,
			array(
				'c' => $count + $weight,
				'r' => $reset,
			),
			max( 1, $reset - $now )
		);
		return true;
	} finally {
		if ( $use ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * Whether a honeypot field was filled (bot signal). Field must be empty for humans.
 *
 * @param string $field POST field name.
 * @return bool True when the request looks automated.
 */
function mankai_pi_honeypot_tripped( $field ) {
	$field = (string) $field;
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Anti-bot
	// signal read-only helper; callers verify their own nonces first, and a
	// honeypot must work on requests whether or not the nonce was valid.
	if ( '' === $field || ! isset( $_POST[ $field ] ) ) {
		return false;
	}
	$val = is_string( $_POST[ $field ] ) ? trim( (string) wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- honeypot: only tested for being non-empty, never stored or printed; a sanitizer could empty a bot's value.
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	return '' !== $val;
}
