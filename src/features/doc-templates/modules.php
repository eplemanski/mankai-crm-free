<?php
/**
 * Document-template entity types from the Sessions module.
 *
 * Session macros and session CPTs when Sessions is on. Does not use
 * portal_mode.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which work modules the templates can draw on (Sessions only, for now).
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool}
 */
function mankai_portal_doc_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		$mods = function_exists( 'mankai_portal_module_enabled' )
			? array( 'sessions' => (bool) mankai_portal_module_enabled( 'sessions' ) )
			: array( 'sessions' => false );
	}

	return array( 'sessions' => ! empty( $mods['sessions'] ) );
}

/**
 * CPT slugs templates may attach to.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return string[]
 */
function mankai_portal_doc_entity_cpts( $mods = null ) {
	$mods = mankai_portal_doc_work_modules( $mods );
	if ( ! $mods['sessions'] ) {
		return array();
	}
	return array( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' );
}

/**
 * Whether a template may attach to posts of this type.
 *
 * @param string                     $post_type Post type.
 * @param array{sessions?:bool}|null $mods      Optional override for tests.
 * @return bool
 */
function mankai_portal_doc_post_type_allowed( $post_type, $mods = null ) {
	$post_type = (string) $post_type;
	return in_array( $post_type, mankai_portal_doc_entity_cpts( $mods ), true );
}

/**
 * The entity kind a post type stands for in documents.
 *
 * @param string $post_type Post type.
 * @return string 'session' or ''.
 */
function mankai_portal_doc_entity_kind_from_post_type( $post_type ) {
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	return ( (string) $post_type === $session_cpt ) ? 'session' : '';
}

/**
 * Builtin merge-tag keys for the template editor.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @param string                     $mode Unused (kept for signature BC).
 * @return string[]
 */
function mankai_portal_doc_macro_keys( $mods = null, $mode = '' ) {
	unset( $mode );

	$shared = array(
		'client_name',
		'client_email',
		'client_phone',
		'client_address',
		'total',
		'fee',
		'deposit',
		'retainer_amount',
		'retainer',
		'retainer_required',
		'deliverables',
		'remaining',
		'status',
		'today',
		'year',
		'site_name',
		'business_name',
		'business_email',
		'studio_name',
		'support_email',
	);

	$session_macros = array(
		'session_name',
		'session_date',
		'session_time',
		'session_time_range',
		'session_duration',
		'session_location',
		'session_type',
		'session_status',
		'session_total',
		'session_remaining',
		'session_code',
	);

	$work = mankai_portal_doc_work_modules( $mods );

	return $work['sessions'] ? array_merge( $shared, $session_macros ) : $shared;
}

/**
 * Where a session type takes place, said so it reads in a sentence ("... scheduled on May 2 at the studio."): the
 * {{session_location}} a booking contract shows before the session has an address of its own. Empty for "any" or an
 * unknown kind, so the sentence leaves the place out (mankai_portal_doc_drop_empty_place()); the type's long location
 * note is never pasted into the sentence.
 *
 * @param array<string,mixed>|mixed $type_row Session type row (or the session's kept copy of it).
 * @return string
 */
function mankai_portal_doc_type_place( $type_row ) {
	$places = array(
		'studio'  => __( 'the studio', 'mankai-crm' ),
		'outdoor' => __( 'an outdoor location', 'mankai-crm' ),
		'on_site' => __( 'your location', 'mankai-crm' ),
		'both'    => __( 'the studio or an outdoor location', 'mankai-crm' ),
		'virtual' => __( 'a video call', 'mankai-crm' ),
	);
	$kind   = is_array( $type_row ) ? sanitize_key( (string) ( $type_row['location_type'] ?? '' ) ) : '';
	return $places[ $kind ] ?? '';
}

/**
 * A session's {{session_location}}: the place staff typed on the session, else where its type takes place.
 * A trailing period is dropped, since the merge tag usually ends a sentence of its own.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_doc_session_location( $session_id ) {
	$typed = trim( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_location', true ) ) );
	if ( '' !== $typed ) {
		return rtrim( $typed, '. ' );
	}
	$type_row = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $session_id ) : array();
	return mankai_portal_doc_type_place( $type_row );
}

/**
 * Fills {{session_place}}, the optional place of a sentence: the whole phrase in the document's language
 * ("at the studio", with the words and the space before it as that language writes them), or nothing when the
 * session has no place to name. The sentence around the tag then reads right in every language.
 *
 * @param string              $body   Template body.
 * @param array<string,mixed> $lookup Merge-tag values by lowercase key (a key left out stays as a {{tag}}).
 * @return string
 */
function mankai_portal_doc_fill_place_phrase( $body, array $lookup ) {
	if ( ! array_key_exists( 'session_location', $lookup ) ) {
		return (string) $body;
	}
	$place  = trim( (string) $lookup['session_location'] );
	$phrase = '';
	if ( '' !== $place ) {
		/* translators: %s: where the session takes place, e.g. "the studio". Keep the space in front if your language puts one between the words before it and this phrase; this phrase is dropped as a whole when there is no place. */
		$phrase = sprintf( _x( ' at %s', 'contract wording: an optional place after a date or time', 'mankai-crm' ), $place );
		$phrase = str_replace( array( '{', '}' ), array( '&#123;', '&#125;' ), esc_html( $phrase ) );
	}
	$filled = preg_replace_callback(
		'/\{\{\s*session_place\s*\}\}/i',
		static function () use ( $phrase ) {
			return $phrase;
		},
		(string) $body
	);
	return is_string( $filled ) ? $filled : (string) $body;
}

/**
 * Leaves "at {{session_location}}" out of a document body when there is no place to name, so the sentence ends
 * "... scheduled on May 2." rather than "... at ." (tags wrapped around the merge tag, such as bold, go with it).
 * Also fills the place phrase of a template that uses {{session_place}} (mankai_portal_doc_fill_place_phrase()).
 *
 * @param string              $body   Template body.
 * @param array<string,mixed> $lookup Merge-tag values by lowercase key (a key left out stays as a {{tag}}).
 * @return string
 */
function mankai_portal_doc_drop_empty_place( $body, array $lookup ) {
	$body = mankai_portal_doc_fill_place_phrase( (string) $body, $lookup );
	if ( ! array_key_exists( 'session_location', $lookup ) || '' !== trim( (string) $lookup['session_location'] ) ) {
		return (string) $body;
	}
	$tidy = preg_replace( '#\s+at\s+(?:<(?:strong|b|em|i|span)\b[^>]*>\s*)*\{\{\s*session_location\s*\}\}(?:\s*</(?:strong|b|em|i|span)>)*#i', '', (string) $body );
	return is_string( $tidy ) ? $tidy : (string) $body;
}

/**
 * The notice shown after a document is sent to a session.
 *
 * @param string $kind Unused (kept for signature BC).
 * @return string
 */
function mankai_portal_doc_attached_message( $kind ) {
	unset( $kind );
	return __( 'Sent. The client can read and sign it in their portal.', 'mankai-crm' );
}
