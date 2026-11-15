<?php
/**
 * Steps of the email claim submit (see claims.php).
 *
 * `mankai_conv_submit_email_claim()` validates the address and the rate limit, then
 * stores a pending claim here; claim-codes.php makes its code. Submit always
 * answers with the same accepted shape, whether or not the address matches a
 * contact.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table
// names are prefix helpers; values go through $wpdb->prepare() / insert().

/**
 * Supersedes the conversation's live pending claim, stores a new pending claim and returns its ID, or the error when the row cannot be written.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $email           Normalized address.
 * @param string $hash            Address hash.
 * @return int|WP_Error
 */
function mankai_conv_claim_store_pending( $conversation_id, $email, $hash ) {
	global $wpdb;

	$claims = mankai_conv_claims_table();
	// One live pending claim per conversation: a resubmit replaces the last one.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$claims} SET state = %s WHERE conversation_id = %d AND state = %s",
			'superseded',
			$conversation_id,
			'pending'
		)
	);

	$now = gmdate( 'Y-m-d H:i:s' );
	$ok  = $wpdb->insert(
		$claims,
		array(
			'conversation_id'    => $conversation_id,
			'email'              => substr( $email, 0, 191 ),
			'email_hash'         => $hash,
			'claimed_name'       => '',
			'state'              => 'pending',
			'match_kind'         => 'none',
			'matched_contact_id' => 0,
			'candidate_ids'      => null,
			'token_id'           => 0,
			'resolved_by'        => 0,
			'created_at'         => $now,
			'verified_at'        => null,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s' )
	);
	if ( ! $ok ) {
		return new WP_Error( 'cp_conv_claim_store', __( 'Could not start verification. Please try again.', 'mankai-crm' ) );
	}

	$claim_id = (int) $wpdb->insert_id;

	return $claim_id;
}
