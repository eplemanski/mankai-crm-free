<?php
/**
 * Message context: the browser asserts, the server decides (CONTRACTS.md §2).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/context-assets.php';

/**
 * Allowlisted object types from the wire envelope.
 *
 * @return list<string>
 */
function mankai_conv_context_object_types() {
	return array(
		'invoice',
		'quote',
		'contract',
		'questionnaire',
		'gallery',
		'session',
		'package',
		'product',
		'print_order',
		'lead',
		'page',
		'booking',
	);
}

/**
 * Timeline actions that may become a visible event row. Page views never qualify.
 *
 * @return list<string>
 */
function mankai_conv_context_action_event_types() {
	return array( 'signed', 'paid', 'submitted', 'approved', 'booked' );
}

/**
 * Path-segment tokens that must never be stored. Presence blanks the whole path.
 *
 * @return list<string>
 */
function mankai_conv_context_path_forbidden_segments() {
	return array(
		'cps',
		'cpv',
		'_wpnonce',
		'nonce',
		'token',
		'verifier',
		'key',
		'hash',
		'payment_intent',
		'setup_intent',
		'session_id',
	);
}

/**
 * Sanitize an asserted path. Query string is stripped entirely. Suspicious
 * segments blank the whole value. '' is always a safe answer.
 *
 * @param string $raw Asserted path or URL.
 * @return string Path only, or ''.
 */
function mankai_conv_context_sanitize_path( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}

	if ( false !== strpos( $raw, '@' ) ) {
		return '';
	}

	$work = $raw;
	if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $work ) ) {
		$parsed = wp_parse_url( $work );
		if ( ! is_array( $parsed ) ) {
			return '';
		}
		$work = (string) ( $parsed['path'] ?? '' );
	} else {
		$hash = strpos( $work, '#' );
		if ( false !== $hash ) {
			$work = substr( $work, 0, $hash );
		}
		$qpos = strpos( $work, '?' );
		if ( false !== $qpos ) {
			$work = substr( $work, 0, $qpos );
		}
	}

	$work = str_replace( '\\', '/', $work );
	$work = preg_replace( '#/{2,}#', '/', (string) $work );
	$work = trim( (string) $work );
	if ( '' === $work ) {
		return '';
	}

	if ( false !== strpos( $work, '@' ) ) {
		return '';
	}

	$forbidden = mankai_conv_context_path_forbidden_segments();
	$qpos      = strpos( $raw, '?' );
	if ( false !== $qpos ) {
		$query = (string) substr( $raw, $qpos + 1 );
		$hash  = strpos( $query, '#' );
		if ( false !== $hash ) {
			$query = substr( $query, 0, $hash );
		}
		$vars = array();
		parse_str( $query, $vars );
		foreach ( array_keys( $vars ) as $key ) {
			if ( in_array( strtolower( (string) $key ), $forbidden, true ) ) {
				return '';
			}
		}
	}

	$parts = explode( '/', trim( $work, '/' ) );
	foreach ( $parts as $seg ) {
		$seg = strtolower( (string) $seg );
		if ( '' !== $seg && in_array( $seg, $forbidden, true ) ) {
			return '';
		}
	}

	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $work, '8bit' ) > 255 ) {
			$work = (string) mb_substr( $work, 0, 255, '8bit' );
		}
	} elseif ( strlen( $work ) > 255 ) {
		$work = substr( $work, 0, 255 );
	}

	return $work;
}

/**
 * Bare host from a referrer URL. Never a full URL.
 *
 * @param string $raw Referrer URL or host.
 * @return string
 */
function mankai_conv_context_sanitize_referrer_host( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( false !== strpos( $raw, '@' ) ) {
		return '';
	}
	if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $raw ) ) {
		$host = strtolower( preg_replace( '/:\d+$/', '', $raw ) );
		return ( $host && false === strpos( $host, '/' ) ) ? substr( $host, 0, 191 ) : '';
	}
	$parsed = wp_parse_url( $raw );
	$host   = is_array( $parsed ) ? strtolower( (string) ( $parsed['host'] ?? '' ) ) : '';
	if ( '' === $host || false !== strpos( $host, '@' ) ) {
		return '';
	}
	return substr( $host, 0, 191 );
}

/**
 * Empty object fields plus server-owned surface/auth/entry.
 *
 * @param array<string, mixed> $server Server columns already decided.
 * @return array<string, mixed>
 */
function mankai_conv_context_blank_object( array $server ) {
	return array_merge(
		array(
			'ctx_object_type' => '',
			'ctx_object_id'   => 0,
			'ctx_project_id'  => 0,
			'ctx_session_id'  => 0,
			'ctx_title'       => '',
			'ctx_route'       => '',
			'ctx_path'        => '',
		),
		$server
	);
}

/**
 * Server-owned columns from the viewer, never from the browser.
 *
 * @param array<string, mixed> $viewer Viewer.
 * @return array<string, mixed>
 */
function mankai_conv_context_server_columns( array $viewer ) {
	$surfaces = array( 'portal', 'staff', 'public', 'widget', 'form', 'booking' );
	$surface  = sanitize_key( (string) ( $viewer['surface'] ?? '' ) );
	if ( ! in_array( $surface, $surfaces, true ) ) {
		if ( ! empty( $viewer['staff'] ) ) {
			$surface = 'staff';
		} elseif ( ! empty( $viewer['user_id'] ) ) {
			$surface = 'portal';
		} else {
			$surface = 'public';
		}
	}

	$entries = array( 'portal', 'staff', 'widget', 'form', 'booking', 'public' );
	$entry   = sanitize_key( (string) ( $viewer['entry'] ?? $surface ) );
	if ( ! in_array( $entry, $entries, true ) ) {
		$entry = $surface;
	}

	$auths = array( 'session', 'token', 'staff', 'asserted', 'anonymous' );
	$auth  = sanitize_key( (string) ( $viewer['auth'] ?? '' ) );
	if ( ! in_array( $auth, $auths, true ) ) {
		if ( ! empty( $viewer['staff'] ) ) {
			$auth = 'staff';
		} elseif ( ! empty( $viewer['user_id'] ) ) {
			$auth = 'session';
		} else {
			$auth = 'anonymous';
		}
	}

	$ref = (string) ( $viewer['referrer'] ?? '' );
	if ( '' === $ref && isset( $_SERVER['HTTP_REFERER'] ) ) {
		$ref = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
	}

	return array(
		'ctx_surface'       => substr( $surface, 0, 32 ),
		'ctx_entry'         => substr( $entry, 0, 16 ),
		'ctx_auth'          => substr( $auth, 0, 16 ),
		'ctx_referrer_host' => mankai_conv_context_sanitize_referrer_host( $ref ),
		'ctx_visitor_uuid'  => substr( (string) ( $viewer['visitor_uuid'] ?? '' ), 0, 36 ),
	);
}

/**
 * Resolve an asserted context. Unauthorized IDs are dropped silently.
 *
 * This function does not write rows. Navigation without sending is a no-op.
 *
 * @param array<string, mixed> $asserted Browser assertion.
 * @param array<string, mixed> $viewer   Server viewer (user_id, contact_id, staff, auth, surface, entry, conversation_id).
 * @return array<string, mixed> Keys ready for mankai_conv_post_message().
 */
function mankai_conv_context_resolve( array $asserted, array $viewer ) {
	$server = mankai_conv_context_server_columns( $viewer );
	$route  = substr( sanitize_key( (string) ( $asserted['route'] ?? '' ) ), 0, 64 );
	$path   = mankai_conv_context_sanitize_path( (string) ( $asserted['path'] ?? '' ) );

	$type = sanitize_key( (string) ( $asserted['object_type'] ?? '' ) );
	if ( '' === $type ) {
		$out              = mankai_conv_context_blank_object( $server );
		$out['ctx_route'] = $route;
		$out['ctx_path']  = $path;
		return $out;
	}

	// 1. Unknown type → drop all object fields, keep nothing of the object.
	if ( ! in_array( $type, mankai_conv_context_object_types(), true ) ) {
		return mankai_conv_context_blank_object( $server );
	}

	if ( 'page' === $type ) {
		$title = sanitize_text_field( (string) ( $asserted['title'] ?? '' ) );
		return array_merge(
			$server,
			array(
				'ctx_object_type' => 'page',
				'ctx_object_id'   => 0,
				'ctx_project_id'  => 0,
				'ctx_session_id'  => 0,
				'ctx_title'       => substr( $title, 0, 255 ),
				'ctx_route'       => $route ? $route : 'page',
				'ctx_path'        => $path,
			)
		);
	}

	$id = absint( $asserted['object_id'] ?? 0 );
	if ( $id < 1 ) {
		$out              = mankai_conv_context_blank_object( $server );
		$out['ctx_route'] = $route;
		$out['ctx_path']  = $path;
		$title            = sanitize_text_field( (string) ( $asserted['title'] ?? '' ) );
		if ( '' !== $title ) {
			$out['ctx_title'] = substr( $title, 0, 255 );
		}
		return $out;
	}

	// 2. Ownership as this participant. Unauthorized → drop silently.
	$owned = mankai_conv_context_load_owned( $type, $id, $viewer );
	if ( ! is_array( $owned ) ) {
		$out              = mankai_conv_context_blank_object( $server );
		$out['ctx_route'] = $route;
		$out['ctx_path']  = $path;
		return $out;
	}

	// 3–4. Re-derive project, session, title. Asserted values are ignored.
	return array_merge(
		$server,
		array(
			'ctx_object_type' => $type,
			'ctx_object_id'   => $id,
			'ctx_project_id'  => absint( $owned['project_id'] ?? 0 ),
			'ctx_session_id'  => absint( $owned['session_id'] ?? 0 ),
			'ctx_title'       => substr( sanitize_text_field( (string) ( $owned['title'] ?? '' ) ), 0, 255 ),
			'ctx_route'       => $route,
			'ctx_path'        => $path,
		)
	);
}

/**
 * Load an object the viewer is allowed to reference, or null.
 *
 * The `mankai_conv_pre_context_object` filter may answer in place of the lookup, with an owned array or
 * false for "not found" (test suite only: MANKAI_PHPUNIT_SEAMS).
 *
 * @param string               $type   Object type.
 * @param int                  $id     Object ID.
 * @param array<string, mixed> $viewer Viewer.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_load_owned( $type, $id, array $viewer ) {
	$type = sanitize_key( (string) $type );
	$id   = absint( $id );
	if ( '' === $type || $id < 1 ) {
		return null;
	}

	$hit = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_context_object', null, $type, $id ) : null;
	if ( null !== $hit ) {
		return is_array( $hit ) ? $hit : null;
	}

	$loaded = mankai_conv_context_fetch_object( $type, $id );
	if ( ! is_array( $loaded ) ) {
		return null;
	}

	$owner_user    = absint( $loaded['owner_user_id'] ?? 0 );
	$owner_contact = absint( $loaded['owner_contact_id'] ?? 0 );
	if ( ! mankai_conv_context_viewer_owns( $viewer, $owner_user, $owner_contact ) ) {
		return null;
	}

	return $loaded;
}

/**
 * Ownership: this participant's contact, not a capability check.
 *
 * @param array<string, mixed> $viewer        Viewer.
 * @param int                  $owner_user    Object client WP user ID.
 * @param int                  $owner_contact Object contact ID.
 * @return bool
 */
function mankai_conv_context_viewer_owns( array $viewer, $owner_user, $owner_contact = 0 ) {
	$owner_user    = absint( $owner_user );
	$owner_contact = absint( $owner_contact );

	if ( ! empty( $viewer['staff'] ) ) {
		$conv_user    = absint( $viewer['client_user_id'] ?? 0 );
		$conv_contact = absint( $viewer['contact_id'] ?? 0 );
		if ( $owner_contact && $conv_contact && $owner_contact === $conv_contact ) {
			return true;
		}
		if ( $owner_user && $conv_user && $owner_user === $conv_user ) {
			return true;
		}
		return false;
	}

	$uid = absint( $viewer['user_id'] ?? 0 );
	if ( $uid && $owner_user && $uid === $owner_user ) {
		return true;
	}
	$cid = absint( $viewer['contact_id'] ?? 0 );
	if ( $cid && $owner_contact && $cid === $owner_contact ) {
		return true;
	}
	return false;
}

/**
 * Fetch object metadata. Does not authorize.
 *
 * @param string $type Object type.
 * @param int    $id   Object ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_object( $type, $id ) {
	$type = sanitize_key( (string) $type );
	$id   = absint( $id );
	if ( $id < 1 || ! function_exists( 'get_post' ) ) {
		return null;
	}

	switch ( $type ) {
		case 'invoice':
			return mankai_conv_context_fetch_invoice( $id );
		case 'quote':
			return mankai_conv_context_fetch_quote( $id );
		case 'contract':
			return mankai_conv_context_fetch_meta_object( $id, 'Contract', array( 'project_id', 'session_id' ) );
		case 'questionnaire':
			return mankai_conv_context_fetch_questionnaire( $id );
		case 'gallery':
			return mankai_conv_context_fetch_gallery( $id );
		case 'session':
		case 'booking':
			return mankai_conv_context_fetch_session( $id, 'booking' === $type ? 'Booking' : 'Session' );
		case 'package':
			return mankai_conv_context_fetch_meta_object( $id, 'Package', array( 'project_id', 'session_id' ) );
		case 'product':
			return mankai_conv_context_fetch_meta_object( $id, 'Product', array() );
		case 'print_order':
			return mankai_conv_context_fetch_print_order( $id );
		case 'lead':
			return mankai_conv_context_fetch_lead( $id );
	}

	return null;
}

/**
 * Returns the title, linked project and session, and owner for an invoice.
 *
 * @param int $id Invoice / billable entity ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_invoice( $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}

	$owner = absint( get_post_meta( $id, 'mankai_client_user_id', true ) );
	$title = (string) get_post_meta( $id, 'mankai_invoice_number', true );
	if ( '' === $title ) {
		$title = (string) $post->post_title;
	}
	if ( '' === $title ) {
		$title = 'Invoice #' . $id;
	} elseif ( 0 !== strpos( $title, 'Invoice' ) && '#' !== substr( $title, 0, 1 ) ) {
		$title = 'Invoice #' . $title;
	} elseif ( '#' === substr( $title, 0, 1 ) ) {
		$title = 'Invoice ' . $title;
	}

	$project_id = 0;
	$session_id = 0;
	$pt         = (string) $post->post_type;
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		$session_id = $id;
		$project_id = absint( get_post_meta( $id, 'mankai_project_id', true ) );
	} else {
		$project_id = absint( get_post_meta( $id, 'mankai_project_id', true ) );
		$session_id = absint( get_post_meta( $id, 'mankai_session_id', true ) );
	}

	return array(
		'title'            => $title,
		'project_id'       => $project_id,
		'session_id'       => $session_id,
		'owner_user_id'    => $owner,
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
}

/**
 * Returns the title, linked project and session, and owner for a quote.
 *
 * @param int $id Quote ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_quote( $id ) {
	if ( function_exists( 'mankai_quote_get' ) ) {
		$quote = mankai_quote_get( $id );
		if ( ! is_array( $quote ) ) {
			return null;
		}
		$title = (string) ( $quote['title'] ?? '' );
		if ( '' === $title ) {
			$title = 'Quote #' . $id;
		}
		return array(
			'title'            => $title,
			'project_id'       => absint( $quote['project_id'] ?? 0 ),
			'session_id'       => absint( $quote['session_id'] ?? 0 ),
			'owner_user_id'    => absint( $quote['client_user_id'] ?? 0 ),
			'owner_contact_id' => absint( $quote['contact_id'] ?? 0 ),
		);
	}
	return mankai_conv_context_fetch_meta_object( $id, 'Quote', array( 'project_id', 'session_id' ) );
}

/**
 * Returns the title, linked project and session, and owner for a questionnaire.
 *
 * @param int $id Questionnaire / form response post ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_questionnaire( $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	$owner      = absint( get_post_meta( $id, 'mankai_client_user_id', true ) );
	$project_id = 0;
	$session_id = 0;
	$pt         = (string) $post->post_type;
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		$session_id = $id;
		$project_id = absint( get_post_meta( $id, 'mankai_project_id', true ) );
	} else {
		$project_id = absint( get_post_meta( $id, 'mankai_project_id', true ) );
		$session_id = absint( get_post_meta( $id, 'mankai_session_id', true ) );
	}
	$title = (string) $post->post_title;
	if ( '' === $title ) {
		$title = 'Questionnaire #' . $id;
	}
	return array(
		'title'            => $title,
		'project_id'       => $project_id,
		'session_id'       => $session_id,
		'owner_user_id'    => $owner,
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
}

/**
 * Returns the title, linked project and session, and owner for a gallery.
 *
 * @param int $id Gallery ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_gallery( $id ) {
	if ( function_exists( 'mankai_gallery_get' ) ) {
		$gallery = mankai_gallery_get( $id );
		if ( ! is_array( $gallery ) ) {
			return null;
		}
		$title = (string) ( $gallery['title'] ?? $gallery['name'] ?? '' );
		if ( '' === $title ) {
			$title = 'Gallery #' . $id;
		}
		return array(
			'title'            => $title,
			'project_id'       => absint( $gallery['project_id'] ?? 0 ),
			'session_id'       => absint( $gallery['session_id'] ?? 0 ),
			'owner_user_id'    => absint( $gallery['client_user_id'] ?? 0 ),
			'owner_contact_id' => absint( $gallery['contact_id'] ?? 0 ),
		);
	}
	return mankai_conv_context_fetch_meta_object( $id, 'Gallery', array( 'project_id', 'session_id' ) );
}

/**
 * Returns the title, linked project, and owner for a session post.
 *
 * @param int    $id    Session ID.
 * @param string $noun  Display noun.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_session( $id, $noun = 'Session' ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT !== $post->post_type ) {
		return null;
	}
	$title = (string) $post->post_title;
	if ( '' === $title ) {
		$title = $noun . ' #' . $id;
	}
	return array(
		'title'            => $title,
		'project_id'       => absint( get_post_meta( $id, 'mankai_project_id', true ) ),
		'session_id'       => $id,
		'owner_user_id'    => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
}

/**
 * Returns the title, linked project and session, and owner for a print order.
 *
 * @param int $id Print-order payment post ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_print_order( $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	$title = (string) $post->post_title;
	if ( '' === $title ) {
		$title = 'Print order #' . $id;
	}
	return array(
		'title'            => $title,
		'project_id'       => absint( get_post_meta( $id, 'mankai_project_id', true ) ),
		'session_id'       => absint( get_post_meta( $id, 'mankai_session_id', true ) ),
		'owner_user_id'    => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
}

/**
 * Returns the title and owner for a lead.
 *
 * @param int $id Lead ID.
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_lead( $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	$title = (string) $post->post_title;
	if ( '' === $title ) {
		$title = 'Lead #' . $id;
	}
	return array(
		'title'            => $title,
		'project_id'       => 0,
		'session_id'       => 0,
		'owner_user_id'    => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
}

/**
 * Generic post + client_user_id.
 *
 * @param int      $id   Post ID.
 * @param string   $noun Fallback title noun.
 * @param string[] $rels Extra meta keys to lift (project_id, session_id).
 * @return array<string, mixed>|null
 */
function mankai_conv_context_fetch_meta_object( $id, $noun, array $rels ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	$title = (string) $post->post_title;
	if ( '' === $title ) {
		$title = $noun . ' #' . $id;
	}
	$out = array(
		'title'            => $title,
		'project_id'       => 0,
		'session_id'       => 0,
		'owner_user_id'    => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'owner_contact_id' => absint( get_post_meta( $id, 'mankai_contact_id', true ) ),
	);
	if ( in_array( 'project_id', $rels, true ) ) {
		$out['project_id'] = absint( get_post_meta( $id, 'mankai_project_id', true ) );
	}
	if ( in_array( 'session_id', $rels, true ) ) {
		$out['session_id'] = absint( get_post_meta( $id, 'mankai_session_id', true ) );
	}
	return $out;
}

/**
 * Audience-aware URL for a stored object context.
 *
 * @param string $type     Object type.
 * @param int    $id       Object ID.
 * @param string $audience client|staff.
 * @return string
 */
function mankai_conv_context_object_url( $type, $id, $audience = 'client' ) {
	$type     = sanitize_key( (string) $type );
	$id       = absint( $id );
	$audience = ( 'staff' === $audience ) ? 'staff' : 'client';
	if ( '' === $type ) {
		return '';
	}
	if ( 'page' !== $type && $id < 1 && 'staff' !== $audience ) {
		return '';
	}

	if ( 'staff' === $audience && function_exists( 'mankai_admin_portal_url' ) ) {
		switch ( $type ) {
			case 'invoice':
				return $id
					? mankai_admin_portal_url( 'invoices', array( 'cp_edit_invoice' => $id ) )
					: mankai_admin_portal_url( 'invoices' );
			case 'quote':
				return $id
					? mankai_admin_portal_url( 'quotes', array( 'cp_quote_id' => $id ) )
					: mankai_admin_portal_url( 'quotes' );
			case 'session':
			case 'booking':
				return $id
					? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $id ) )
					: mankai_admin_portal_url( 'sessions' );
			case 'gallery':
				return $id
					? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $id ) )
					: mankai_admin_portal_url( 'galleries' );
			case 'print_order':
				return $id
					? mankai_admin_portal_url( 'print-orders', array( 'cp_print_order_id' => $id ) )
					: mankai_admin_portal_url( 'print-orders' );
			case 'lead':
				if ( $id && function_exists( 'mankai_contact_get_lead_admin_url' ) ) {
					$lead_url = (string) mankai_contact_get_lead_admin_url( $id );
					if ( '' !== $lead_url ) {
						return $lead_url;
					}
				}
				return $id
					? mankai_admin_portal_url( 'users', array( 'cp_user_id' => $id ) )
					: mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) );
			case 'questionnaire':
				if ( $id && function_exists( 'mankai_fb_admin_questionnaire_answers_url' ) ) {
					return (string) mankai_fb_admin_questionnaire_answers_url( $id );
				}
				// Every other arm of this switch calls mankai_admin_portal_url() directly,
				// so the guard here could never be false.
				return (string) mankai_admin_portal_url( 'forms' );
			case 'contract':
				return $id
					? mankai_admin_portal_url( 'doc-templates', array( 'post_id' => $id ) )
					: mankai_admin_portal_url( 'doc-templates' );
			case 'package':
			case 'product':
				return ( $id && function_exists( 'admin_url' ) )
					? admin_url( 'post.php?post=' . $id . '&action=edit' )
					: '';
		}
	}

	if ( 'staff' === $audience && $id && function_exists( 'admin_url' ) ) {
		if ( in_array( $type, array( 'invoice', 'quote', 'session', 'gallery', 'print_order', 'lead', 'contract', 'questionnaire', 'package', 'product', 'booking' ), true ) ) {
			return admin_url( 'post.php?post=' . $id . '&action=edit' );
		}
	}

	if ( $id < 1 ) {
		return '';
	}

	if ( ! function_exists( 'mankai_portal_get_portal_route_url' ) && ! function_exists( 'add_query_arg' ) ) {
		return '';
	}

	switch ( $type ) {
		case 'invoice':
			$base = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'billing' ) : '';
			return $base && function_exists( 'add_query_arg' ) ? add_query_arg( 'cp_bill_project', $id, $base ) : $base;
		case 'quote':
			$base = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'quotes' ) : '';
			return $base && function_exists( 'add_query_arg' ) ? add_query_arg( 'quote_id', $id, $base ) : $base;
		case 'session':
		case 'booking':
			return function_exists( 'mankai_portal_get_view_session_url' ) ? (string) mankai_portal_get_view_session_url( $id ) : '';
		case 'gallery':
			return function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $id ) : '';
		case 'print_order': // The order itself, the questionnaire to fill in, the contract (signed, else to sign): the Documents and bare Print orders addresses go to the Overview.
			return function_exists( 'mankai_portal_get_print_order_url' ) ? (string) mankai_portal_get_print_order_url( $id ) : '';
		case 'questionnaire':
			return function_exists( 'mankai_portal_home_questionnaire_url' ) ? (string) mankai_portal_home_questionnaire_url( $id ) : '';
		case 'contract':
			$doc = function_exists( 'mankai_portal_home_signed_doc_url' ) ? (string) mankai_portal_home_signed_doc_url( $id ) : '';
			return '' !== $doc ? $doc : ( function_exists( 'mankai_portal_home_sign_url' ) ? (string) mankai_portal_home_sign_url( $id ) : '' );
	}

	return '';
}

/**
 * Staff / client URL for the thing a message was sent from, including list
 * pages and public site paths.
 *
 * @param array<string, mixed> $row      Message.
 * @param string               $audience client|staff.
 * @return string
 */
function mankai_conv_context_activity_url( array $row, $audience = 'staff' ) {
	$type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$id   = absint( $row['ctx_object_id'] ?? 0 );
	$url  = mankai_conv_context_object_url( $type, $id, $audience );
	if ( '' !== $url ) {
		return $url;
	}

	$path = (string) ( $row['ctx_path'] ?? '' );
	if ( '' !== $path && function_exists( 'home_url' ) ) {
		$path = '/' . ltrim( $path, '/' );
		return (string) home_url( $path );
	}

	if ( 'staff' !== $audience || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}

	$route = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$key   = '' !== $type ? $type : $route;
	$lists = array(
		'invoice'            => 'invoices',
		'invoice_view'       => 'invoices',
		'billing'            => 'invoices',
		'quote'              => 'quotes',
		'quotes'             => 'quotes',
		'quote_view'         => 'quotes',
		'session'            => 'sessions',
		'sessions'           => 'sessions',
		'session_view'       => 'sessions',
		'booking'            => 'sessions',
		'gallery'            => 'galleries',
		'galleries'          => 'galleries',
		'gallery_view'       => 'galleries',
		'print_order'        => 'print-orders',
		'print_orders'       => 'print-orders',
		'print_shop'         => 'print-orders',
		'questionnaire'      => 'forms',
		'questionnaire_view' => 'forms',
		'questionnaire_fill' => 'forms',
		'contract'           => 'doc-templates',
		'documents'          => 'doc-templates',
		'lead'               => 'users',
	);
	if ( isset( $lists[ $key ] ) ) {
		return mankai_admin_portal_url( $lists[ $key ] );
	}
	return '';
}

/**
 * Stable key for “are they still looking at the same thing?”
 *
 * @param array<string, mixed>|null $row Message.
 * @return string
 */
function mankai_conv_context_activity_key( $row ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$id      = absint( $row['ctx_object_id'] ?? 0 );
	$route   = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	if ( '' === $type && ! $id && '' === $route && '' === $surface ) {
		return '';
	}
	return $type . '|' . (string) $id . '|' . $route . '|' . $surface;
}

/**
 * Human place-name for a stored context (galleries, an invoice, …).
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_place( array $row ) {
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$route   = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	$title   = sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
	$key     = '' !== $type ? $type : $route;

	$places = array(
		'gallery'            => 'their galleries',
		'galleries'          => 'their galleries',
		'gallery_view'       => 'a gallery',
		'invoice'            => 'an invoice',
		'invoice_view'       => 'an invoice',
		'billing'            => 'their invoices',
		'quote'              => 'a quote',
		'quotes'             => 'their quotes',
		'quote_view'         => 'a quote',
		'session'            => 'a session',
		'sessions'           => 'their sessions',
		'session_view'       => 'a session',
		'print_order'        => 'a print order',
		'print_orders'       => 'their print orders',
		'print_shop'         => 'the print shop',
		'questionnaire'      => 'a questionnaire',
		'questionnaire_view' => 'a questionnaire',
		'questionnaire_fill' => 'a questionnaire',
		'contract'           => 'a contract',
		'documents'          => 'their documents',
		'package'            => 'a package',
		'product'            => 'a product',
		'booking'            => 'a booking',
		'lead'               => 'a lead',
		'home'               => 'their portal home',
		'dashboard'          => 'their portal home',
		'messages'           => 'messages',
		'account'            => 'account settings',
		'settings'           => 'account settings',
		'transactions'       => 'their transactions',
	);

	if ( 'page' === $key ) {
		return '' !== $title ? $title : 'the website';
	}
	if ( isset( $places[ $key ] ) ) {
		return $places[ $key ];
	}
	if ( 'widget' === $surface ) {
		return 'the website';
	}
	if ( 'portal' === $surface && '' === $route ) {
		return 'their portal home';
	}
	if ( '' !== $title ) {
		return $title;
	}
	if ( '' !== $route ) {
		return 'a page';
	}
	return '';
}

/**
 * Specific name for the thing they were on (invoice number, gallery name, page title).
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_label( array $row ) {
	$title = sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
	if ( '' !== $title ) {
		return $title;
	}

	$type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$id   = absint( $row['ctx_object_id'] ?? 0 );
	if ( $id > 0 && '' !== $type && 'page' !== $type && function_exists( 'mankai_conv_context_fetch_object' ) ) {
		$loaded = mankai_conv_context_fetch_object( $type, $id );
		if ( is_array( $loaded ) ) {
			$fetched = sanitize_text_field( (string) ( $loaded['title'] ?? '' ) );
			if ( '' !== $fetched ) {
				return $fetched;
			}
		}
		$nouns = array(
			'invoice'       => 'Invoice',
			'quote'         => 'Quote',
			'gallery'       => 'Gallery',
			'session'       => 'Session',
			'booking'       => 'Booking',
			'print_order'   => 'Print order',
			'questionnaire' => 'Questionnaire',
			'contract'      => 'Contract',
			'package'       => 'Package',
			'product'       => 'Product',
			'lead'          => 'Lead',
		);
		$noun  = isset( $nouns[ $type ] ) ? $nouns[ $type ] : ucwords( str_replace( '_', ' ', $type ) );
		return $noun . ' #' . $id;
	}

	return mankai_conv_context_activity_place( $row );
}

/**
 * One quiet sentence for staff: “They're looking at Invoice #1042.”
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_sentence( array $row ) {
	$place   = mankai_conv_context_activity_label( $row );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	if ( '' === $place ) {
		return '';
	}
	if ( 'widget' === $surface && 'the website' === $place ) {
		return function_exists( '__' )
			? __( 'They\'re messaging from the website.', 'mankai-crm' )
			: "They're messaging from the website.";
	}
	$tpl = function_exists( '__' )
		/* translators: %s: page or item name */
		? __( 'They\'re looking at %s.', 'mankai-crm' )
		: "They're looking at %s.";
	return sprintf( $tpl, $place );
}

/**
 * Whether this author is studio-side (never show activity on those rows).
 *
 * @param string $author_type Author type.
 * @return bool
 */
function mankai_conv_context_author_is_studio( $author_type ) {
	return in_array(
		sanitize_key( (string) $author_type ),
		array( 'staff', 'assistant', 'system', 'automation' ),
		true
	);
}

/**
 * Human page name for the popup (“their invoices page”).
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_page( array $row ) {
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$route   = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	$key     = '' !== $type ? $type : $route;

	$pages = array(
		'gallery'            => 'their galleries page',
		'galleries'          => 'their galleries page',
		'gallery_view'       => 'their galleries page',
		'invoice'            => 'their invoices page',
		'invoice_view'       => 'their invoices page',
		'billing'            => 'their invoices page',
		'quote'              => 'their quotes page',
		'quotes'             => 'their quotes page',
		'quote_view'         => 'their quotes page',
		'session'            => 'their sessions page',
		'sessions'           => 'their sessions page',
		'session_view'       => 'their sessions page',
		'booking'            => 'their sessions page',
		'print_order'        => 'their print orders page',
		'print_orders'       => 'their print orders page',
		'print_shop'         => 'the print shop',
		'questionnaire'      => 'a questionnaire',
		'questionnaire_view' => 'a questionnaire',
		'questionnaire_fill' => 'a questionnaire',
		'contract'           => 'their documents page',
		'documents'          => 'their documents page',
		'package'            => 'a package page',
		'product'            => 'a product page',
		'lead'               => 'a lead page',
		'home'               => 'their portal home',
		'dashboard'          => 'their portal home',
		'messages'           => 'Messages',
		'account'            => 'account settings',
		'settings'           => 'account settings',
		'transactions'       => 'their transactions page',
	);

	if ( 'page' === $key || 'widget' === $surface ) {
		return 'the website';
	}
	if ( isset( $pages[ $key ] ) ) {
		return $pages[ $key ];
	}
	if ( 'portal' === $surface && '' === $route ) {
		return 'their portal home';
	}
	return '';
}

/**
 * Whether this row points at a named item, not just a section.
 *
 * @param array<string, mixed> $row Message.
 * @return bool
 */
function mankai_conv_context_activity_is_specific( array $row ) {
	$type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	if ( '' === $type || 'page' === $type ) {
		return false;
	}
	if ( sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) ) !== '' ) {
		return true;
	}
	return absint( $row['ctx_object_id'] ?? 0 ) > 0;
}

/**
 * Dynamic sentence for the context popup.
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_blurb( array $row ) {
	$label   = function_exists( 'mankai_conv_context_activity_label' ) ? mankai_conv_context_activity_label( $row ) : '';
	$page    = mankai_conv_context_activity_page( $row );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	$title   = sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$is_web  = ( 'page' === $type || 'widget' === $surface );

	if ( $is_web ) {
		if ( '' !== $title && 'the website' !== $title ) {
			$tpl = function_exists( '__' )
				/* translators: %s: page or item name */
				? __( 'They sent this from the %s page on the website.', 'mankai-crm' )
				: 'They sent this from the %s page on the website.';
			return sprintf( $tpl, $title );
		}
		return function_exists( '__' )
			? __( 'They sent this from the website chat.', 'mankai-crm' )
			: 'They sent this from the website chat.';
	}

	if ( mankai_conv_context_activity_is_specific( $row ) && '' !== $label && $label !== $page ) {
		$tpl = function_exists( '__' )
			/* translators: %s: page or item name */
			? __( 'They sent this while looking at %s.', 'mankai-crm' )
			: 'They sent this while looking at %s.';
		return sprintf( $tpl, $label );
	}
	if ( '' !== $page ) {
		$tpl = function_exists( '__' )
			/* translators: %s: page or item name */
			? __( 'They sent this from %s.', 'mankai-crm' )
			: 'They sent this from %s.';
		return sprintf( $tpl, $page );
	}
	if ( '' !== $label ) {
		$tpl = function_exists( '__' )
			/* translators: %s: page or item name */
			? __( 'They sent this while looking at %s.', 'mankai-crm' )
			: 'They sent this while looking at %s.';
		return sprintf( $tpl, $label );
	}
	return '';
}

/**
 * Extra page line when the blurb names a specific item.
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_page_line( array $row ) {
	if ( ! mankai_conv_context_activity_is_specific( $row ) ) {
		return '';
	}
	$page  = mankai_conv_context_activity_page( $row );
	$blurb = mankai_conv_context_activity_blurb( $row );
	if ( '' === $page || false !== strpos( $blurb, $page ) ) {
		return '';
	}
	$tpl = function_exists( '__' )
		/* translators: %s: page or item name */
		? __( 'They were on %s.', 'mankai-crm' )
		: 'They were on %s.';
	return sprintf( $tpl, $page );
}

/**
 * Eye-button control for staff. Popup copy lives on data attributes.
 *
 * @param array<string, mixed>      $row  Message.
 * @param array<string, mixed>|null $prev Unused; kept for callers.
 * @return string
 */
function mankai_conv_context_disclosure_markup( array $row, $prev = null ) {
	unset( $prev );
	if ( mankai_conv_context_author_is_studio( (string) ( $row['author_type'] ?? '' ) ) ) {
		return '';
	}
	$blurb = mankai_conv_context_activity_blurb( $row );
	if ( '' === $blurb ) {
		return '';
	}
	$esca      = function_exists( 'esc_attr' ) ? 'esc_attr' : static function ( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
	};
	$page_line = mankai_conv_context_activity_page_line( $row );
	$label     = function_exists( 'mankai_conv_context_activity_label' ) ? mankai_conv_context_activity_label( $row ) : '';
	$url       = function_exists( 'mankai_conv_context_activity_url' )
		? mankai_conv_context_activity_url( $row, 'staff' )
		: '';
	$aria      = function_exists( '__' )
		? __( 'Where they sent this from', 'mankai-crm' )
		: 'Where they sent this from';

	return '<button type="button" class="cp-conv-msg__ctx" data-cp-conv-ctx="1" aria-expanded="false" aria-label="' . $esca( $aria ) . '" data-blurb="' . $esca( $blurb ) . '" data-page="' . $esca( $page_line ) . '" data-label="' . $esca( $label ) . '" data-url="' . $esca( $url ) . '">'
		. '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.4 12S6.2 6.2 12 6.2 21.6 12 21.6 12 17.8 17.8 12 17.8 2.4 12 2.4 12Z"/><circle cx="12" cy="12" r="2.35"/></svg>'
		. '</button>';
}

/**
 * Post a timeline event for a real action. Never call this for a page view.
 *
 * @param int                  $conversation_id Conversation ID.
 * @param string               $event_type      signed|paid|submitted|approved|booked.
 * @param array<string, mixed> $args            object_type, object_id, title, project_id, session_id.
 * @return int Message ID or 0.
 */
function mankai_conv_context_post_action_event( $conversation_id, $event_type, array $args = array() ) {
	$event_type = sanitize_key( (string) $event_type );
	if ( ! in_array( $event_type, mankai_conv_context_action_event_types(), true ) ) {
		return 0;
	}
	if ( ! function_exists( 'mankai_conv_post_message' ) ) {
		return 0;
	}
	$title = sanitize_text_field( (string) ( $args['title'] ?? $event_type ) );
	return (int) mankai_conv_post_message(
		$conversation_id,
		array(
			'kind'            => 'event',
			'event_type'      => $event_type,
			'author_type'     => 'system',
			'body_text'       => $title,
			'ctx_auth'        => 'staff',
			'ctx_surface'     => 'portal',
			'ctx_entry'       => 'portal',
			'ctx_object_type' => sanitize_key( (string) ( $args['object_type'] ?? '' ) ),
			'ctx_object_id'   => absint( $args['object_id'] ?? 0 ),
			'ctx_project_id'  => absint( $args['project_id'] ?? 0 ),
			'ctx_session_id'  => absint( $args['session_id'] ?? 0 ),
			'ctx_title'       => $title,
		)
	);
}

/**
 * Public REST / poller payload fields for one message's context.
 *
 * @param array<string, mixed> $row      Message.
 * @param string               $audience client|staff.
 * @return array<string, mixed>
 */
function mankai_conv_context_public_fields( array $row, $audience = 'client' ) {
	$type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$id   = absint( $row['ctx_object_id'] ?? 0 );
	$out  = array(
		'object_type' => $type,
		'object_id'   => $id,
		'title'       => sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) ),
		'url'         => function_exists( 'mankai_conv_context_activity_url' )
			? mankai_conv_context_activity_url( $row, $audience )
			: mankai_conv_context_object_url( $type, $id, $audience ),
	);
	if ( 'staff' === $audience ) {
		$out['route']          = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
		$out['activity']       = '';
		$out['activity_label'] = '';
		$out['activity_blurb'] = '';
		$out['activity_page']  = '';
		$out['activity_key']   = function_exists( 'mankai_conv_context_activity_key' )
			? mankai_conv_context_activity_key( $row )
			: '';
		if ( ! function_exists( 'mankai_conv_context_author_is_studio' ) || ! mankai_conv_context_author_is_studio( (string) ( $row['author_type'] ?? '' ) ) ) {
			$out['activity']       = function_exists( 'mankai_conv_context_activity_sentence' )
				? mankai_conv_context_activity_sentence( $row )
				: '';
			$out['activity_label'] = function_exists( 'mankai_conv_context_activity_label' )
				? mankai_conv_context_activity_label( $row )
				: sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
			$out['activity_blurb'] = function_exists( 'mankai_conv_context_activity_blurb' )
				? mankai_conv_context_activity_blurb( $row )
				: '';
			$out['activity_page']  = function_exists( 'mankai_conv_context_activity_page_line' )
				? mankai_conv_context_activity_page_line( $row )
				: '';
		}
	}
	return $out;
}

/**
 * Decode the asserted `ctx` parameter from a REST request.
 *
 * @param mixed $raw Request param.
 * @return array<string, mixed>
 */
function mankai_conv_context_asserted_from_raw( $raw ) {
	if ( is_string( $raw ) && '' !== $raw ) {
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}
	return is_array( $raw ) ? $raw : array();
}

/**
 * Resolve ctx from an authenticated messages POST.
 *
 * @param mixed                $raw             Request ctx param.
 * @param array<string, mixed> $viewer          REST viewer.
 * @param int                  $conversation_id Conversation ID.
 * @return array<string, mixed>
 */
function mankai_conv_context_from_rest( $raw, array $viewer, $conversation_id ) {
	$asserted = mankai_conv_context_asserted_from_raw( $raw );
	$conv_id  = absint( $conversation_id );
	$uid      = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : absint( $viewer['user_id'] ?? 0 );

	$contact_id     = 0;
	$client_user_id = 0;
	if ( $conv_id && function_exists( 'mankai_conv_get' ) ) {
		$conv = mankai_conv_get( $conv_id );
		if ( is_array( $conv ) ) {
			$contact_id = absint( $conv['contact_id'] ?? 0 );
		}
	}
	if ( $contact_id && function_exists( 'mankai_contact_wp_user_id' ) ) {
		$client_user_id = absint( mankai_contact_wp_user_id( $contact_id ) );
	} elseif ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$c = mankai_contact_get( $contact_id );
		if ( is_array( $c ) ) {
			$client_user_id = absint( $c['user_id'] ?? $c['wp_user_id'] ?? 0 );
		}
	}

	$auth = '';
	if ( function_exists( 'mankai_conv_rest_message_ctx_auth' ) ) {
		$auth = mankai_conv_rest_message_ctx_auth( $conv_id, $viewer );
	}

	return mankai_conv_context_resolve(
		$asserted,
		array(
			'user_id'         => $uid,
			'contact_id'      => $contact_id,
			'client_user_id'  => $client_user_id,
			'staff'           => ! empty( $viewer['staff'] ),
			'surface'         => ! empty( $viewer['staff'] ) ? 'staff' : 'portal',
			'entry'           => ! empty( $viewer['staff'] ) ? 'staff' : 'portal',
			'auth'            => $auth,
			'conversation_id' => $conv_id,
			'referrer'        => isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
		)
	);
}

/**
 * Page-level assertion from the current portal request. Used by the drawer
 * so opening Messages on an object page carries that object without writing
 * a row (navigation is not a send).
 *
 * @return array<string, mixed>
 */
function mankai_conv_context_page_assertion() {
	$route = function_exists( 'mankai_conv_portal_drawer_current_route' )
		? mankai_conv_portal_drawer_current_route()
		: '';
	// Cleaned again by mankai_conv_context_sanitize_path() in mankai_conv_context_resolve() before it is stored.
	$path = mankai_request_server_uri();

	// Which query values name the object on each page; the first one present wins.
	$objects = array(
		'invoice_view'       => array( 'invoice', array( 'cp_bill_project', 'invoice_id', 'project_id' ) ),
		'billing'            => array( 'invoice', array( 'cp_bill_project', 'invoice_id', 'project_id' ) ),
		'quote_view'         => array( 'quote', array( 'quote_id' ) ),
		'quotes'             => array( 'quote', array( 'quote_id' ) ),
		'session_view'       => array( 'session', array( 'session_id' ) ),
		'sessions'           => array( 'session', array( 'session_id' ) ),
		'gallery_view'       => array( 'gallery', array( 'gallery_id' ) ),
		'galleries'          => array( 'gallery', array( 'gallery_id' ) ),
		'print_orders'       => array( 'print_order', array( 'order_id', 'payment_id' ) ),
		'print_shop'         => array( 'print_order', array( 'order_id', 'payment_id' ) ),
		'questionnaire_view' => array( 'questionnaire', array( 'post_id', 'form_id' ) ),
		'questionnaire_fill' => array( 'questionnaire', array( 'post_id', 'form_id' ) ),
		'documents'          => array( mankai_request_get_int( 'quote_id' ) ? 'quote' : 'contract', array( 'quote_id', 'post_id', 'document_id' ) ),
	);

	$type = '';
	$id   = 0;
	if ( isset( $objects[ $route ] ) ) {
		list( $type, $keys ) = $objects[ $route ];
		foreach ( $keys as $key ) {
			if ( mankai_request_has_get( $key ) ) {
				$id = mankai_request_get_int( $key );
				break;
			}
		}
	}

	$out = array(
		'route' => $route,
		'path'  => $path,
	);
	if ( $type ) {
		$out['object_type'] = $type;
	}
	if ( $id ) {
		$out['object_id'] = $id;
	}
	if ( function_exists( 'wp_get_document_title' ) ) {
		$doc_title = sanitize_text_field( (string) wp_get_document_title() );
		if ( '' !== $doc_title ) {
			$out['title'] = substr( $doc_title, 0, 255 );
		}
	}
	return $out;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_quote_approved', 'mankai_conv_context_on_quote_approved', 10, 2 );
	add_action( 'mankai_portal_document_signed', 'mankai_conv_context_on_document_signed', 10, 3 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_conv_context_on_session_status', 10, 2 );
	add_action( 'mankai_portal_session_rescheduled', 'mankai_conv_context_on_session_rescheduled', 20, 4 );
	add_action( 'mankai_portal_payment_recorded', 'mankai_conv_context_on_payment_recorded', 10, 3 );
}

/**
 * Human copy for the reschedule chat note.
 *
 * @param string $date_label Localized date, or ''.
 * @param string $time_label Localized time range, or ''.
 * @return string
 */
function mankai_conv_session_reschedule_chat_body( $date_label, $time_label ) {
	$date_label = trim( (string) $date_label );
	$time_label = trim( (string) $time_label );
	$date_label = str_replace( array( '—', '–' ), '-', $date_label );
	$time_label = str_replace( array( '—', '–' ), '-', $time_label );
	if ( '' === $date_label && '' === $time_label ) {
		return '';
	}
	if ( '' !== $date_label && '' !== $time_label ) {
		return sprintf(
			/* translators: 1: date, 2: time range */
			__( "We've moved your session to %1\$s, %2\$s. Reply here if you need a different time.", 'mankai-crm' ),
			$date_label,
			$time_label
		);
	}
	$when = '' !== $date_label ? $date_label : $time_label;
	return sprintf(
		/* translators: %s: date or time */
		__( "We've moved your session to %s. Reply here if you need a different time.", 'mankai-crm' ),
		$when
	);
}

/**
 * Conversation for a session's client. Uses an existing thread when possible.
 * A stored _mankai_conversation_id counts only while it is that client's thread: a session moved to another
 * client, or a link written from an asserted context, must not route automations into someone else's thread.
 *
 * @param int $session_id Session post ID.
 * @return int
 */
function mankai_conv_context_conversation_for_session( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return 0;
	}
	$user_id    = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$contact_id = ( $user_id && function_exists( 'mankai_contact_for_wp_user' ) ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	$stored     = absint( get_post_meta( $session_id, '_mankai_conversation_id', true ) );
	$row        = ( $stored > 0 && function_exists( 'mankai_conv_get' ) ) ? mankai_conv_get( $stored ) : null;
	if ( is_array( $row ) && ( ! $user_id || ( $contact_id && absint( $row['contact_id'] ?? 0 ) === $contact_id ) ) ) {
		return $stored;
	}
	if ( $contact_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return absint( mankai_conv_get_or_create_for_contact( $contact_id, array( 'origin' => 'manual' ) ) );
	}

	return function_exists( 'mankai_conv_get_for_contact' ) ? absint( mankai_conv_get_for_contact( $contact_id ) ) : 0;
}

/**
 * Tell the client in chat when staff move a session. Staff only: it posts as the current user.
 * Marked session_rescheduled: the reschedule email already tells the client, so no "new message" email follows.
 *
 * @param int   $session_id Session post ID.
 * @param mixed $before     Schedule before save.
 * @param mixed $after      Schedule after save.
 * @param mixed $context    Who moved it (sessions/reschedule.php); a client's own move gets no staff message.
 * @return int Message ID or 0.
 */
function mankai_conv_context_on_session_rescheduled( $session_id, $before, $after, $context = array() ) {
	unset( $before );
	$session_id = absint( $session_id );
	$by_client  = is_array( $context ) && 'client' === ( $context['actor'] ?? '' );
	if ( $session_id < 1 || $by_client || ! function_exists( 'mankai_conv_post_message' ) || ! current_user_can( 'manage_options' ) ) {
		return 0;
	}

	$after = is_array( $after ) ? $after : array();
	$date  = trim( (string) ( $after['session_date'] ?? '' ) );
	$time  = trim( (string) ( $after['session_time'] ?? '' ) );
	if ( '' === $date && '' === $time ) {
		return 0;
	}

	$cid = mankai_conv_context_conversation_for_session( $session_id );
	if ( $cid < 1 ) {
		return 0;
	}

	$dur        = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $session_id, 'mankai_session_duration', true ) ) : 0;
	$date_label = '';
	if ( '' !== $date ) {
		$ts         = strtotime( $date );
		$fmt        = function_exists( 'get_option' ) ? (string) get_option( 'date_format' ) : 'F j, Y';
		$date_label = ( $ts && function_exists( 'date_i18n' ) ) ? date_i18n( $fmt, $ts ) : $date;
	}
	$time_label = $time;
	if ( '' !== $time && function_exists( 'mankai_portal_format_session_time_range' ) ) {
		$time_label = (string) mankai_portal_format_session_time_range( $time, $dur );
	}

	$body = mankai_conv_session_reschedule_chat_body( $date_label, $time_label );
	if ( '' === $body ) {
		return 0;
	}

	$staff_uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$self_pid  = function_exists( 'mankai_conv_staff_ensure_self_participant' ) ? absint( mankai_conv_staff_ensure_self_participant( $cid ) ) : 0;

	return (int) mankai_conv_post_message(
		$cid,
		array(
			'kind'                  => 'message',
			'author_type'           => 'staff',
			'body_text'             => $body,
			'event_type'            => 'session_rescheduled',
			'ctx_auth'              => 'staff',
			'ctx_surface'           => 'staff_workspace',
			'ctx_object_type'       => 'session',
			'ctx_object_id'         => $session_id,
			'ctx_session_id'        => $session_id,
			'author_user_id'        => $staff_uid,
			'author_participant_id' => $self_pid,
		)
	);
}

/**
 * Conversation already bound to this WP user, or 0. Never creates a thread.
 *
 * @param int $user_id WP user ID.
 * @return int
 */
function mankai_conv_context_conversation_for_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 || ! function_exists( 'mankai_conv_get_for_contact' ) ) {
		return 0;
	}
	$contact_id = 0;
	if ( function_exists( 'mankai_contact_for_wp_user' ) ) {
		$contact_id = absint( mankai_contact_for_wp_user( $user_id ) );
	}
	return $contact_id ? absint( mankai_conv_get_for_contact( $contact_id ) ) : 0;
}

/**
 * Posts a quote-approved event on the client's conversation.
 *
 * @param int $quote_id  Quote ID.
 * @param int $entity_id Linked project/session.
 * @return void
 */
function mankai_conv_context_on_quote_approved( $quote_id, $entity_id = 0 ) {
	$quote_id = absint( $quote_id );
	$user_id  = 0;
	if ( function_exists( 'mankai_quote_get' ) ) {
		$quote   = mankai_quote_get( $quote_id );
		$user_id = is_array( $quote ) ? absint( $quote['client_user_id'] ?? 0 ) : 0;
	}
	$cid = mankai_conv_context_conversation_for_user( $user_id );
	if ( ! $cid ) {
		return;
	}
	mankai_conv_context_post_action_event(
		$cid,
		'approved',
		array(
			'object_type' => 'quote',
			'object_id'   => $quote_id,
			'project_id'  => absint( $entity_id ),
			'title'       => 'Quote approved',
		)
	);
}

/**
 * Posts a contract-signed event on the signer's conversation.
 *
 * @param string $instance_id Instance key.
 * @param int    $project_id  Project or session ID.
 * @param int    $user_id     Signer.
 * @return void
 */
function mankai_conv_context_on_document_signed( $instance_id, $project_id, $user_id ) {
	$cid = mankai_conv_context_conversation_for_user( $user_id );
	if ( ! $cid ) {
		return;
	}
	unset( $instance_id );
	mankai_conv_context_post_action_event(
		$cid,
		'signed',
		array(
			'object_type' => 'contract',
			'object_id'   => absint( $project_id ),
			'project_id'  => absint( $project_id ),
			'title'       => 'Contract signed',
		)
	);
}

/**
 * Posts a session-booked event when the session status is booked.
 *
 * @param int    $session_id Session ID.
 * @param string $status     New status.
 * @return void
 */
function mankai_conv_context_on_session_status( $session_id, $status ) {
	if ( 'booked' !== sanitize_key( (string) $status ) ) {
		return;
	}
	$session_id = absint( $session_id );
	$user_id    = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ) : 0;
	$cid        = mankai_conv_context_conversation_for_user( $user_id );
	if ( ! $cid ) {
		return;
	}
	mankai_conv_context_post_action_event(
		$cid,
		'booked',
		array(
			'object_type' => 'booking',
			'object_id'   => $session_id,
			'session_id'  => $session_id,
			'title'       => 'Session booked',
		)
	);
}

/**
 * Posts a payment-recorded event on the payer's conversation.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Linked project/session/invoice.
 * @param int $user_id    Payer.
 * @return void
 */
function mankai_conv_context_on_payment_recorded( $payment_id, $entity_id, $user_id ) {
	$cid = mankai_conv_context_conversation_for_user( $user_id );
	if ( ! $cid ) {
		return;
	}
	mankai_conv_context_post_action_event(
		$cid,
		'paid',
		array(
			'object_type' => 'invoice',
			'object_id'   => absint( $entity_id ),
			'project_id'  => absint( $entity_id ),
			'title'       => 'Payment recorded',
		)
	);
}
