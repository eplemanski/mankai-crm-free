<?php
/**
 * New inquiries: the people in the Clients directory whose inquiry (a lead post) is still in the New
 * stage. One rule for both places that show them: the Clients list's "New inquiries" Type choice, and the
 * Overview's To do card (its New inquiries group counts and names the very rows that choice lists).
 *
 * A lead belongs to a person by the account it names (`client_user_id`) or by its email address, the two
 * ways the directory itself joins a lead to a person (mankai_admin_portal_append_email_only_leads()). A lead
 * the directory cannot show (no account, no email, or an account the directory leaves out, such as an
 * administrator's) is therefore not a row of that list and is not counted either.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/automated-leads.php';

/**
 * The leads still in the New stage (or with no stage yet), the oldest first. A lead automated mail made
 * (automated-leads.php) is not an inquiry and is left out; it stays in the Clients directory.
 *
 * @return array<int,array{id:int,uid:int,email:string,since:int}>
 */
function mankai_clients_new_inquiry_leads() {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_LEAD_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => array(
				'date' => 'ASC',
				'ID'   => 'ASC',
			),
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the one stage test the list needs, on a post type of a few hundred rows.
				'relation' => 'OR',
				array(
					'key'   => 'mankai_lead_status',
					'value' => 'new',
				),
				array(
					'key'     => 'mankai_lead_status',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	$out   = array();
	foreach ( $posts as $post ) {
		if ( '' !== mankai_clients_lead_automated_reason( $post->ID ) ) {
			continue;
		}
		// An inquiry that waits under a placeholder is not the client's until they confirm it, though it carries their address.
		if ( mankai_portal_user_is_unconfirmed_placeholder( get_post_meta( $post->ID, 'mankai_client_user_id', true ) ) ) {
			continue;
		}
		$out[] = array(
			'id'    => (int) $post->ID,
			'uid'   => absint( get_post_meta( $post->ID, 'mankai_client_user_id', true ) ),
			'email' => strtolower( trim( (string) sanitize_email( (string) get_post_meta( $post->ID, 'mankai_client_email', true ) ) ) ),
			'since' => (int) get_post_timestamp( $post ),
		);
	}
	return $out;
}

/**
 * Who has a new inquiry: the oldest one per account and per email address.
 *
 * @return array{uids:array<int,array<string,int|string>>,emails:array<string,array<string,int|string>>}
 */
function mankai_clients_new_inquiry_index() {
	$uids   = array();
	$emails = array();
	foreach ( mankai_clients_new_inquiry_leads() as $lead ) {
		if ( $lead['uid'] > 0 && ! isset( $uids[ $lead['uid'] ] ) ) {
			$uids[ $lead['uid'] ] = $lead;
		}
		if ( '' !== $lead['email'] && ! isset( $emails[ $lead['email'] ] ) ) {
			$emails[ $lead['email'] ] = $lead;
		}
	}
	return array(
		'uids'   => $uids,
		'emails' => $emails,
	);
}

/**
 * The oldest new inquiry of the person a Clients directory row stands for.
 *
 * @param array<string,mixed> $entry Row of mankai_admin_portal_classify_users() or mankai_admin_portal_append_email_only_leads().
 * @param array<string,mixed> $index From mankai_clients_new_inquiry_index().
 * @return array<string,int|string>|null The lead (id, uid, email, since), or null when this person has none.
 */
function mankai_clients_new_inquiry_of_entry( array $entry, array $index ) {
	if ( ! empty( $entry['is_email_only_lead'] ) ) {
		return $index['emails'][ strtolower( (string) ( $entry['lead_email'] ?? '' ) ) ] ?? null;
	}
	$user = $entry['user'] ?? null;
	if ( ! $user instanceof WP_User ) {
		return null;
	}
	$found = array_filter(
		array(
			$index['uids'][ (int) $user->ID ] ?? null,
			$index['emails'][ strtolower( (string) $user->user_email ) ] ?? null,
		)
	);
	if ( ! $found ) {
		return null;
	}
	usort(
		$found,
		static function ( $a, $b ) {
			$order = $a['since'] <=> $b['since'];
			return 0 !== $order ? $order : $a['id'] <=> $b['id'];
		}
	);
	return $found[0];
}

/**
 * The directory rows whose person has a new inquiry, in the order they came in (the list keeps its own order).
 *
 * @param array<int,array<string,mixed>> $classified Directory rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_clients_filter_new_inquiries( array $classified ) {
	$index = mankai_clients_new_inquiry_index();
	return array_values(
		array_filter(
			$classified,
			static function ( $entry ) use ( $index ) {
				return is_array( $entry ) && null !== mankai_clients_new_inquiry_of_entry( $entry, $index );
			}
		)
	);
}

/**
 * The people with a new inquiry, each with their oldest one, the longest waiting first. The same rows as
 * mankai_clients_filter_new_inquiries(), so a count of this is the count of that list.
 *
 * @param array<int,array<string,mixed>> $classified Directory rows.
 * @return array<int,array{entry:array<string,mixed>,lead:array<string,int|string>}>
 */
function mankai_clients_new_inquiry_people( array $classified ) {
	$index  = mankai_clients_new_inquiry_index();
	$people = array();
	foreach ( $classified as $entry ) {
		$lead = is_array( $entry ) ? mankai_clients_new_inquiry_of_entry( $entry, $index ) : null;
		if ( null !== $lead ) {
			$people[] = array(
				'entry' => $entry,
				'lead'  => $lead,
			);
		}
	}
	usort(
		$people,
		static function ( $a, $b ) {
			$order = $a['lead']['since'] <=> $b['lead']['since'];
			return 0 !== $order ? $order : $a['lead']['id'] <=> $b['lead']['id'];
		}
	);
	return $people;
}

/**
 * The name the Clients list shows for a directory row.
 *
 * @param array<string,mixed> $entry Directory row.
 * @return string
 */
function mankai_clients_directory_entry_name( array $entry ) {
	if ( ! empty( $entry['is_email_only_lead'] ) ) {
		return (string) ( $entry['lead_name'] ?? '' );
	}
	$user = $entry['user'] ?? null;
	if ( ! $user instanceof WP_User ) {
		return '';
	}
	$name = mankai_i18n_full_name( $user->first_name, $user->last_name );
	return '' !== $name ? $name : (string) $user->display_name;
}
