<?php
/**
 * Quotes: the post type, reading and saving a quote, and the client's quotes.
 *
 * The rest of the quote domain lives beside this file and loads with it:
 * lines.php (line items and add-ons), totals.php (the money), validity.php
 * (valid-until and Extend), status.php (statuses, views, staff answers),
 * send.php (send and resend), responses.php (the client's answer),
 * conversion.php (the session an accepted quote becomes), urls.php (staff
 * links), sheet*.php (the quote as a document) and input.php (the editor's fields).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/conversion-target.php';
require_once __DIR__ . '/lines.php';
require_once __DIR__ . '/totals.php';
require_once __DIR__ . '/validity.php';
require_once __DIR__ . '/status.php';
require_once __DIR__ . '/send.php';
require_once __DIR__ . '/responses.php';
require_once __DIR__ . '/conversion.php';
require_once __DIR__ . '/urls.php';
require_once __DIR__ . '/sheet.php';
require_once __DIR__ . '/sheet-html.php';
require_once __DIR__ . '/input.php';
require_once __DIR__ . '/sheet-input.php';

if ( ! defined( 'MANKAI_QUOTE_CPT' ) ) {
	define( 'MANKAI_QUOTE_CPT', 'mankai_crm_quote' );
}

if ( ! defined( 'MANKAI_QUOTE_STATUSES' ) ) {
	/*
	 * The stored statuses. Their keys are the contract; show a status with
	 * mankai_quote_status_label(), which is translated and says "Accepted" for
	 * approved.
	 */
	define(
		'MANKAI_QUOTE_STATUSES',
		array(
			'draft'             => 'Draft',
			'sent'              => 'Sent',
			'changes_requested' => 'Changes Requested',
			'declined'          => 'Declined',
			'approved'          => 'Approved',
			'archived'          => 'Archived',
		)
	);
}

add_action( 'init', 'mankai_quote_register_cpt', 5 );

/**
 * Register the quote post type (private: quotes are read through this domain).
 *
 * @return void
 */
function mankai_quote_register_cpt() {
	register_post_type(
		MANKAI_QUOTE_CPT,
		array(
			'labels'              => array(
				'name'          => __( 'Quotes', 'mankai-crm' ),
				'singular_name' => _x( 'Quote', 'price quote document', 'mankai-crm' ),
			),
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}

add_filter( 'mankai_portal_shell_menu_items', 'mankai_quote_ensure_portal_menu_item' );
/**
 * Add "Quotes" to the client portal menu when it isn't there.
 *
 * @param mixed $items Portal menu items.
 * @return mixed
 */
function mankai_quote_ensure_portal_menu_item( $items ) {
	if ( ! is_array( $items ) ) {
		return $items;
	}
	foreach ( $items as $item ) {
		if ( isset( $item['key'] ) && 'quotes' === $item['key'] ) {
			return $items;
		}
	}
	$items[] = array(
		'key'     => 'quotes',
		'label'   => __( 'Quotes', 'mankai-crm' ),
		'icon'    => 'dashicons-media-text',
		'order'   => 55,
		'enabled' => 1,
	);
	return $items;
}

/**
 * When a quote is approved, sync the linked lead to converted + entity.
 *
 * @param int $quote_id  Quote ID.
 * @param int $entity_id Session ID.
 * @return void
 */
function mankai_quote_sync_lead_after_approval( $quote_id, $entity_id ) {
	$quote_id  = absint( $quote_id );
	$entity_id = absint( $entity_id );
	if ( ! $quote_id || ! $entity_id ) {
		return;
	}
	$quote   = mankai_quote_get( $quote_id );
	$lead_id = absint( $quote['lead_id'] ?? 0 );
	$email   = sanitize_email( $quote['client_email'] ?? '' );
	if ( ! $lead_id && $email && function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$lead_id = (int) mankai_contact_find_unique_lead_id_by_email_ci( $email );
	}
	if ( ! $lead_id || ! function_exists( 'mankai_fb_update_lead' ) ) {
		return;
	}

	$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $lead_id ) : null;
	if ( ! $lead ) {
		return;
	}

	$uid = absint( $quote['client_user_id'] ?? 0 );
	mankai_fb_update_lead(
		$lead_id,
		array(
			'lead_status'    => 'converted',
			'converted_to'   => $entity_id,
			'client_user_id' => $uid ? $uid : absint( $lead['client_user_id'] ?? 0 ),
		)
	);
}

/**
 * A Y-m-d date, or '' for anything else.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function mankai_quote_clean_ymd( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	return mankai_quote_is_ymd( $value ) ? $value : '';
}

/**
 * The plain fields staff set on a quote, with how each is cleaned. Lines,
 * the discount, the deposit, the client's choices and the currency are
 * cleaned by mankai_quote_write_fields() itself.
 *
 * @return array<string,callable>
 */
function mankai_quote_plain_fields() {
	return array(
		'client_user_id'   => 'absint',
		'client_email'     => 'sanitize_email',
		'client_name'      => 'sanitize_text_field',
		'lead_id'          => 'absint',
		'notes'            => 'sanitize_textarea_field',
		'internal_note'    => 'sanitize_textarea_field',
		'valid_until'      => 'mankai_quote_clean_ymd',
		'session_type'     => 'sanitize_key',
		'session_date'     => 'mankai_quote_clean_ymd',
		'session_time'     => 'sanitize_text_field',
		'session_duration' => 'absint',
		'session_location' => 'sanitize_text_field',
	);
}

/**
 * The money fields of $data, cleaned, keyed by meta key. Only the ones $data
 * has; `client_choices` = null means "never chosen" (the meta is removed).
 *
 * @param array<string,mixed> $data  Fields to store.
 * @param array<int,array>    $lines The quote's lines after this save.
 * @return array<string,mixed>
 */
function mankai_quote_money_fields( array $data, array $lines ) {
	$out = array();
	if ( array_key_exists( 'line_items', $data ) ) {
		$out['line_items'] = $lines;
	}
	if ( array_key_exists( 'discount_type', $data ) || array_key_exists( 'discount_value', $data ) ) {
		$discount              = mankai_quote_discount_clean( $data['discount_type'] ?? 'amount', $data['discount_value'] ?? 0 );
		$out['discount_type']  = $discount['type'];
		$out['discount_value'] = $discount['value'];
	}
	if ( array_key_exists( 'retainer_amount', $data ) ) {
		$out['retainer_amount'] = mankai_quote_round_money( mankai_quote_line_number( $data['retainer_amount'] ) );
	}
	if ( array_key_exists( 'currency', $data ) ) {
		$out['currency'] = mankai_portal_sanitize_currency_meta( $data['currency'] );
	}
	if ( array_key_exists( 'client_choices', $data ) ) {
		$out['client_choices'] = mankai_quote_client_choices( $data['client_choices'], $lines );
	}
	if ( array_key_exists( 'mankai_quote_studio_tax', $data ) ) {
		// 1 once saved under the rule that taxes a quote as its invoice will be (totals.php, mankai_quote_tax_rate_for()).
		$out['mankai_quote_studio_tax'] = absint( $data['mankai_quote_studio_tax'] ) ? 1 : 0;
	}
	return $out;
}

/**
 * Store the fields $data has on a quote. Values go through wp_slash(), because
 * update_post_meta() unslashes what it is given: a backslash typed in a note
 * would otherwise be lost.
 *
 * @param int                 $quote_id Quote post ID.
 * @param array<string,mixed> $data     Fields (unslashed).
 * @return void
 */
function mankai_quote_write_fields( $quote_id, array $data ) {
	$lines = array_key_exists( 'line_items', $data )
		? mankai_quote_lines_normalize( $data['line_items'] )
		: mankai_quote_lines_normalize( get_post_meta( $quote_id, 'mankai_line_items', true ) );

	$values = array();
	foreach ( mankai_quote_plain_fields() as $key => $clean ) {
		if ( array_key_exists( $key, $data ) ) {
			$values[ $key ] = call_user_func( $clean, is_scalar( $data[ $key ] ) ? $data[ $key ] : '' );
		}
	}
	if ( array_key_exists( 'line_items', $data ) && ! array_key_exists( 'client_choices', $data ) ) {
		// Lines changed: keep only the client's choices that still point at an add-on.
		$data['client_choices'] = get_post_meta( $quote_id, 'mankai_client_choices', true );
	}
	$values += mankai_quote_money_fields( $data, $lines );

	foreach ( $values as $key => $value ) {
		if ( null === $value ) {
			delete_post_meta( $quote_id, mankai_portal_meta_key( $key ) );
			continue;
		}
		update_post_meta( $quote_id, mankai_portal_meta_key( $key ), wp_slash( $value ) );
	}
}

/**
 * Fill in the client's email and name from their account or lead when the
 * data doesn't carry them.
 *
 * @param array<string,mixed> $data Fields for a new quote.
 * @return array<string,mixed>
 */
function mankai_quote_fill_client( array $data ) {
	$email = sanitize_email( (string) ( $data['client_email'] ?? '' ) );
	$name  = sanitize_text_field( (string) ( $data['client_name'] ?? '' ) );
	$uid   = absint( $data['client_user_id'] ?? 0 );
	$lead  = absint( $data['lead_id'] ?? 0 );

	if ( ! $email && $uid ) {
		$user = get_userdata( $uid );
		if ( $user ) {
			$email = $user->user_email;
			$name  = $name ? $name : $user->display_name;
		}
	}
	if ( ! $email && $lead && function_exists( 'mankai_fb_get_lead' ) ) {
		$row = mankai_fb_get_lead( $lead );
		if ( $row ) {
			$email = sanitize_email( $row['client_email'] ?? '' );
			$name  = $name ? $name : sanitize_text_field( ! empty( $row['client_name'] ) ? $row['client_name'] : ( $row['post_title'] ?? '' ) );
		}
	}

	$data['client_email'] = $email;
	$data['client_name']  = $name;
	return $data;
}

/**
 * Create a draft quote.
 *
 * @param array<string,mixed> $data title plus any field mankai_quote_write_fields() stores (unslashed).
 * @return int Quote post ID (0 on failure).
 */
function mankai_quote_create( $data ) {
	$data    = is_array( $data ) ? $data : array();
	$title   = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_QUOTE_CPT,
			'post_title'  => wp_slash( '' !== $title ? $title : __( 'Untitled quote', 'mankai-crm' ) ),
			'post_status' => 'publish',
		)
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return 0;
	}

	update_post_meta( $post_id, 'mankai_quote_status', 'draft' );
	update_post_meta( $post_id, 'mankai_sent_at', '' );
	update_post_meta( $post_id, 'mankai_approved_at', '' );
	update_post_meta( $post_id, 'mankai_converted_to', 0 );

	$data += array(
		'currency'                => mankai_portal_get_default_currency(),
		'line_items'              => array(),
		'mankai_quote_studio_tax' => 1, // A new quote is taxed as its invoice will be (totals.php).
	);
	mankai_quote_write_fields( $post_id, mankai_quote_fill_client( $data ) );
	mankai_quote_store_total( $post_id );

	return $post_id;
}

/**
 * Update a quote's title and the fields $data has, then its stored total.
 *
 * @param int                 $quote_id Quote post ID.
 * @param array<string,mixed> $data     title plus any field mankai_quote_write_fields() stores (unslashed).
 * @return bool False when the post isn't a quote.
 */
function mankai_quote_update( $quote_id, $data ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id || MANKAI_QUOTE_CPT !== get_post_type( $quote_id ) || ! is_array( $data ) ) {
		return false;
	}

	if ( isset( $data['title'] ) ) {
		wp_update_post(
			array(
				'ID'         => $quote_id,
				'post_title' => wp_slash( sanitize_text_field( (string) $data['title'] ) ),
			)
		);
	}

	mankai_quote_write_fields( $quote_id, $data );
	mankai_quote_store_total( $quote_id );

	return true;
}

/**
 * One quote: every meta value plus id, title and date. Null when the post
 * isn't a quote, or is a deleted one waiting in the trash for its Undo window
 * to close (quotes/delete-undo.php): to every reader it is already gone.
 *
 * @param int $quote_id Quote post ID.
 * @return array<string,mixed>|null
 */
function mankai_quote_get( $quote_id ) {
	$post = get_post( absint( $quote_id ) );
	if ( ! $post || MANKAI_QUOTE_CPT !== $post->post_type || 'trash' === $post->post_status ) {
		return null;
	}
	$meta = get_post_meta( $post->ID );
	$flat = array();
	foreach ( (array) $meta as $k => $v ) {
		$flat[ mankai_portal_meta_field( $k ) ] = maybe_unserialize( $v[0] ?? '' );
	}
	$flat['id']    = $post->ID;
	$flat['title'] = $post->post_title;
	$flat['date']  = $post->post_date;
	return $flat;
}

/**
 * A client's quotes, newest first.
 *
 * @param int $user_id Client user ID.
 * @param int $limit   Most to return.
 * @return WP_Post[]
 */
function mankai_quote_get_for_user( $user_id, $limit = 20 ) {
	return get_posts(
		array(
			'post_type'      => MANKAI_QUOTE_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one client's quotes.
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => absint( $user_id ),
					'compare' => '=',
				),
			),
		)
	);
}

/**
 * IDs of a client's quotes that are out with them (sent or with changes
 * requested).
 *
 * @param int $user_id Client user ID.
 * @return int[]
 */
function mankai_quote_get_active_for_user( $user_id ) {
	return get_posts(
		array(
			'post_type'      => MANKAI_QUOTE_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one client's open quotes.
				'relation' => 'AND',
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => absint( $user_id ),
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_quote_status',
					'value'   => array( 'sent', 'changes_requested' ),
					'compare' => 'IN',
				),
			),
			'fields'         => 'ids',
		)
	);
}

/**
 * Archive the client's other quotes that are out with them, so they only
 * ever have one open quote. Drafts are staff work in progress and are left
 * alone.
 *
 * @param int $user_id    Client user ID.
 * @param int $exclude_id The quote being sent.
 * @return void
 */
function mankai_quote_archive_active( $user_id, $exclude_id = 0 ) {
	foreach ( mankai_quote_get_active_for_user( $user_id ) as $qid ) {
		if ( $exclude_id && (int) $qid === (int) $exclude_id ) {
			continue;
		}
		update_post_meta( $qid, 'mankai_quote_status', 'archived' );
	}
}

/**
 * The quote's currency, as stored or the studio default.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row (or unsaved fields).
 * @return string ISO code.
 */
function mankai_quote_currency( array $quote ) {
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		return 'USD';
	}
	$code = (string) ( $quote['currency'] ?? '' );
	return mankai_portal_sanitize_currency_meta( $code );
}

/**
 * Money as plain text in a currency.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code ('' = the studio default).
 * @return string
 */
function mankai_quote_format_currency( $amount, $currency = '' ) {
	if ( ! $currency ) {
		$currency = mankai_portal_get_default_currency();
	}
	return mankai_portal_format_money_plain( (float) $amount, $currency );
}
