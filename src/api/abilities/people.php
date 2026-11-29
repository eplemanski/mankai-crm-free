<?php
/**
 * What the abilities about people share (leads.php, contacts*.php, clients.get): who an address belongs to, the
 * language Mankai writes to someone in, their marketing consent in short, paging, and times in UTC.
 *
 * Consent and suppression are kept by src/features/consent/ (mankai_consent_state(), mankai_suppression_*()), a lead's
 * language by the forms (mankai_lead_locale()). Each is asked only when it is there, so on a site without them a
 * person's consent reads `none` and nothing is suppressed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A site-local time (`Y-m-d H:i:s`, as current_time( 'mysql' ) stores it) in UTC, ISO 8601; '' when none.
 *
 * @param mixed $local The stored time.
 * @return string
 */
function mankai_api_local_time( $local ) {
	$local = is_string( $local ) ? trim( $local ) : '';
	if ( '' === $local || 0 === strpos( $local, '0000-00-00' ) ) {
		return '';
	}
	$gmt = function_exists( 'get_gmt_from_date' ) ? get_gmt_from_date( $local ) : $local;
	return mankai_api_utc_time( is_string( $gmt ) ? $gmt : $local );
}

/**
 * The pattern a `since` input is checked against: a date, or an ISO 8601 date and time.
 *
 * @return string
 */
function mankai_api_iso_pattern() {
	return '^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?)?$';
}

/**
 * A `since` input as a Unix time (a time without a zone is UTC); 0 when there is none.
 *
 * @param mixed $since As given.
 * @return int
 */
function mankai_api_since_time( $since ) {
	$since = is_string( $since ) ? trim( $since ) : '';
	if ( '' === $since ) {
		return 0;
	}
	try {
		return ( new DateTimeImmutable( $since, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/**
 * The `page` and `per_page` inputs of a list.
 *
 * @param int $max  The most a page may hold.
 * @param int $size A page's size when not asked.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_paging_schema( $max, $size ) {
	return array(
		'page'     => array(
			'type'    => 'integer',
			'minimum' => 1,
			'default' => 1,
		),
		'per_page' => array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => (int) $max,
			'default' => (int) $size,
		),
	);
}

/**
 * One page of a list.
 *
 * @param array<int,mixed>    $all   Everything, in order.
 * @param array<string,mixed> $input Clean input with `page` and `per_page`.
 * @return array<int,mixed>
 */
function mankai_api_page_of( array $all, array $input ) {
	$per = max( 1, (int) ( $input['per_page'] ?? 50 ) );
	return array_slice( array_values( $all ), ( max( 1, (int) ( $input['page'] ?? 1 ) ) - 1 ) * $per, $per );
}

/**
 * The marketing consent values a person can have.
 *
 * @return string[]
 */
function mankai_api_consent_values() {
	return array( 'subscribed', 'unsubscribed', 'none' );
}

/**
 * An address's marketing consent in short: `consent` (subscribed, unsubscribed or none), `basis`, `at` (when it was
 * given or confirmed, UTC), `country`, and `suppressed` (marketing email to it is stopped).
 *
 * @param string $email The address.
 * @return array{consent:string,basis:string,at:string,country:string,suppressed:bool}
 */
function mankai_api_consent_brief( $email ) {
	$email = sanitize_email( (string) $email );
	$state = '' !== $email && function_exists( 'mankai_consent_state' ) ? mankai_consent_state( $email ) : null;
	$state = is_array( $state ) ? $state : array();
	$out   = mankai_api_consent_brief_of_state( $state );
	if ( ! $out['suppressed'] && '' !== $email && function_exists( 'mankai_suppression_blocks' ) ) {
		$out['suppressed'] = array() !== (array) mankai_suppression_blocks( $email, 'marketing' );
	}
	return $out;
}

/**
 * The consent of many addresses (one page of a list): lower-cased address => mankai_api_consent_brief(). The consent
 * log and the suppression list are each read once for the whole page (mankai_consent_state_many()).
 *
 * @param string[] $emails The addresses.
 * @return array<string,array{consent:string,basis:string,at:string,country:string,suppressed:bool}>
 */
function mankai_api_consent_briefs( array $emails ) {
	$emails = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'sanitize_email', $emails ) ) ) ) );
	if ( ! function_exists( 'mankai_consent_state_many' ) ) {
		return $emails ? array_combine( $emails, array_map( 'mankai_api_consent_brief', $emails ) ) : array();
	}
	$states = $emails ? (array) mankai_consent_state_many( $emails ) : array();
	$out    = array();
	foreach ( $emails as $email ) {
		$out[ $email ] = mankai_api_consent_brief_of_state( is_array( $states[ $email ] ?? null ) ? $states[ $email ] : array() );
	}
	return $out;
}

/**
 * The short form (mankai_api_consent_brief()) of what mankai_consent_state() answers.
 *
 * @param array<string,mixed> $state The state, or an empty array.
 * @return array{consent:string,basis:string,at:string,country:string,suppressed:bool}
 */
function mankai_api_consent_brief_of_state( array $state ) {
	$status = (string) ( $state['status'] ?? '' );
	$at     = (string) ( $state['confirmed_at'] ?? '' );
	return array(
		'consent'    => in_array( $status, mankai_api_consent_values(), true ) ? $status : 'none',
		'basis'      => sanitize_key( (string) ( $state['basis'] ?? '' ) ),
		'at'         => '' !== $at ? $at : (string) ( $state['given_at'] ?? '' ),
		'country'    => mankai_api_country( $state['country'] ?? '' ),
		'suppressed' => ! empty( $state['suppressed'] ),
	);
}

/**
 * An ISO country code as the API gives it: two capital letters, or ''.
 *
 * @param mixed $country As stored.
 * @return string
 */
function mankai_api_country( $country ) {
	$country = strtoupper( trim( (string) $country ) );
	return 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
}

/**
 * The studio's language for clients: Mankai's setting, else WordPress's locale.
 *
 * @return string
 */
function mankai_api_studio_locale() {
	if ( function_exists( 'mankai_api_studio_client_locale' ) ) {
		return (string) mankai_api_studio_client_locale();
	}
	$choice = function_exists( 'mankai_i18n_choice' ) ? (string) mankai_i18n_choice( 'client' ) : '';
	if ( '' !== $choice ) {
		return $choice;
	}
	return function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
}

/**
 * The language Mankai writes to someone in, and where it comes from: the client's own (`client`), else the language
 * the lead's form was shown in (`lead`), else the studio's language for clients (`studio`).
 *
 * @param int $client_id The client's user id, or 0.
 * @param int $lead_id   The lead's id, or 0.
 * @return array{locale:string,source:string}
 */
function mankai_api_language_of( $client_id, $lead_id ) {
	$own = (int) $client_id > 0 && function_exists( 'mankai_i18n_client_locale' ) ? (string) mankai_i18n_client_locale( (int) $client_id ) : '';
	if ( '' !== $own ) {
		return array(
			'locale' => $own,
			'source' => 'client',
		);
	}
	$lead = (int) $lead_id > 0 && function_exists( 'mankai_lead_locale' ) ? (string) mankai_lead_locale( (int) $lead_id ) : '';
	if ( '' !== $lead ) {
		return array(
			'locale' => $lead,
			'source' => 'lead',
		);
	}
	return array(
		'locale' => mankai_api_studio_locale(),
		'source' => 'studio',
	);
}

/**
 * The client an address belongs to, or 0 (staff accounts are never clients).
 *
 * @param string $email The address.
 * @return int
 */
function mankai_api_client_by_email( $email ) {
	$email = sanitize_email( (string) $email );
	$user  = '' !== $email && function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
	return $user instanceof WP_User && mankai_api_is_client( $user ) ? (int) $user->ID : 0;
}

/**
 * The newest lead with an address, or 0.
 *
 * @param string $email The address.
 * @return int
 */
function mankai_api_lead_by_email( $email ) {
	$email = sanitize_email( (string) $email );
	if ( '' === $email || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_LEAD_CPT,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_client_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lead, by its address.
			'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Who an address is: its client and its newest lead (0 when none). A lead linked to a client account gives that
 * client too.
 *
 * @param string $email The address.
 * @return array{client_id:int,lead_id:int}
 */
function mankai_api_person_of_email( $email ) {
	$client = mankai_api_client_by_email( $email );
	$lead   = mankai_api_lead_by_email( $email );
	if ( ! $client && $lead ) {
		$client = absint( get_post_meta( $lead, 'mankai_client_user_id', true ) );
	}
	return array(
		'client_id' => $client,
		'lead_id'   => $lead,
	);
}

/**
 * For an AI assistant: refuse a call about an address whose client is kept away from AI (privacy.php), as not found.
 *
 * @param string              $email   The address.
 * @param array<string,mixed> $context The call's context.
 * @return WP_Error|null
 */
function mankai_api_address_hidden_from_ai( $email, array $context ) {
	if ( 'assistant' !== ( $context['caller']['kind'] ?? '' ) ) {
		return null;
	}
	return mankai_api_record_hidden_from_ai( mankai_api_person_of_email( (string) $email )['client_id'], $context );
}

/**
 * For an AI assistant: rows (each with an `email`) without those about a client kept away from AI.
 *
 * @param array<int,array<string,mixed>> $rows    The rows.
 * @param array<string,mixed>            $context The call's context.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_drop_kept_addresses( array $rows, array $context ) {
	if ( 'assistant' !== ( $context['caller']['kind'] ?? '' ) || array() === mankai_api_clients_kept_from_ai() ) {
		return $rows;
	}
	$keep = array();
	foreach ( $rows as $row ) {
		if ( null === mankai_api_address_hidden_from_ai( (string) ( $row['email'] ?? '' ), $context ) ) {
			$keep[] = $row;
		}
	}
	return $keep;
}

/**
 * The connection a call came from (`addon-mankai-reach`), or '' for Mankai's own code and signed-in people.
 *
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_call_via( array $context ) {
	$connection = $context['caller']['connection'] ?? null;
	return is_array( $connection ) ? (string) ( $connection['id'] ?? '' ) : '';
}

/**
 * The staff member a change is made by, or 0 when it is the person themself or an add-on on a visitor's request.
 *
 * @return int
 */
function mankai_api_call_staff() {
	return current_user_can( 'manage_options' ) ? (int) get_current_user_id() : 0;
}

/**
 * The visitor's address for a consent record: only for code running in the person's own request on this site (an
 * add-on's sign-up form), never for a REST caller or a staff member, whose address is not the person's.
 *
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_call_ip( array $context ) {
	if ( 'php' !== (string) ( $context['channel'] ?? 'php' ) || mankai_api_call_staff() || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return '';
	}
	return (string) mankai_pi_client_ip();
}

/**
 * A full name as first and last (the first word, then the rest).
 *
 * @param string $name The name.
 * @return array{0:string,1:string}
 */
function mankai_api_name_parts( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ), 2 );
	return array( (string) ( $parts[0] ?? '' ), (string) ( $parts[1] ?? '' ) );
}

/**
 * A short plain-text excerpt.
 *
 * @param mixed $text The text.
 * @param int   $max  The most characters.
 * @return string
 */
function mankai_api_excerpt( $text, $max ) {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, (int) $max ) : substr( $text, 0, (int) $max );
}

/**
 * A client's tags (clients.tag keeps them).
 *
 * @param int $client_id The client's user id.
 * @return string[]
 */
function mankai_api_client_tag_list( $client_id ) {
	mankai_api_load_client_tags();
	return function_exists( 'mankai_client_tags' ) ? array_values( array_map( 'strval', (array) mankai_client_tags( (int) $client_id ) ) ) : array();
}
