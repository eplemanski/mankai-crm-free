<?php
/**
 * What mankai_portal_session_open_action_cards() remembers within one page request.
 *
 * The client portal home, the next-action panel and the client obligation summary each ask for
 * the open cards of the same sessions, and each ask is two queries. Only an ordinary page view
 * (a GET request that is not AJAX) remembers the answer, and any card being posted, completed
 * or cancelled forgets all of them, so a page never shows a card that was settled earlier in
 * the same request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, stores or (with no session) forgets the open cards remembered for this request.
 *
 * @param int                                   $session_id Session post ID, or 0 to forget every session.
 * @param array<int, array<string, mixed>>|null $cards      Cards to remember, or null to read.
 * @return array<int, array<string, mixed>>|null The remembered cards, or null when none are remembered (or this request does not remember).
 */
function mankai_portal_session_open_cards_memo( $session_id = 0, $cards = null ) {
	static $store = array();

	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		$store = array();
		return null;
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( 'GET' !== $method || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
		return $cards;
	}

	if ( null !== $cards ) {
		$store[ $session_id ] = $cards;
		return $cards;
	}
	return $store[ $session_id ] ?? null;
}

/**
 * Forgets every remembered session's open cards.
 *
 * @return void
 */
function mankai_portal_session_open_cards_forget() {
	mankai_portal_session_open_cards_memo();
}

/**
 * Open cards on the documents, invoices and galleries tied to a session.
 *
 * @param string          $table     Cards table.
 * @param string[]        $open      Open card states.
 * @param array<int, int> $child_ids Post IDs parented to the session.
 * @return array<int, array<string, mixed>> Card rows, oldest first (empty when there are no children).
 */
function mankai_portal_session_child_action_card_rows( $table, array $open, array $child_ids ) {
	global $wpdb;

	if ( ! $child_ids || ! $open ) {
		return array();
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$child_rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE state IN (' . implode( ',', array_fill( 0, count( $open ), '%s' ) ) . ") AND object_type IN ('document','invoice','gallery') AND object_id IN (" . implode( ',', array_fill( 0, count( $child_ids ), '%d' ) ) . ') ORDER BY id ASC',
			array_merge( array( $table ), $open, $child_ids )
		),
		ARRAY_A
	);
	return is_array( $child_rows ) ? $child_rows : array();
}

add_action( 'mankai_conv_card_posted', 'mankai_portal_session_open_cards_forget' );
add_action( 'mankai_conv_card_completed', 'mankai_portal_session_open_cards_forget' );
add_action( 'mankai_conv_card_cancelled', 'mankai_portal_session_open_cards_forget' );
