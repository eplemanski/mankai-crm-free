<?php
/**
 * A waiting booking is moved to its client's account once the client enters the emailed code (booking-claim.php).
 *
 * The code is the client's own sign-in code, checked by login-code.php with its hashing, expiry, tries and rate limits.
 * Two doors lead here, and both spend the same budgets: the confirmation screen's form (mankai_bf_ajax_claim_confirm())
 * and signing in with the emailed code or its link (mankai_portal_login_code_verified). Only the code the booking's
 * own email carried moves that booking: an ordinary sign-in code the client asks for later does not.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-request.php';

require_once __DIR__ . '/booking-reply.php';

/**
 * Move every record a placeholder account holds to the client's account, then remove the placeholder.
 *
 * The session or inquiry, its payments and gift-card and coupon use follow, so the client's portal shows the booking
 * exactly as if they had been signed in. The placeholder is only removed when nothing points at it any more.
 *
 * @param int     $holder_id Placeholder account.
 * @param WP_User $client    The client account that owns the typed address.
 * @return bool Whether the booking is on the client's account now.
 */
function mankai_bf_claim_attach( $holder_id, WP_User $client ) {
	$holder_id = absint( $holder_id );
	$claim     = mankai_bf_claim_for_holder( $holder_id );
	if ( ! mankai_bf_claim_is_open( $claim ) || (int) $claim['client'] !== (int) $client->ID ) {
		return false;
	}
	// Two requests with the right code at once: only one moves it.
	if ( ! add_user_meta( $holder_id, '_mankai_claim_attaching', time(), true ) ) {
		return false;
	}
	$posts = mankai_bf_claim_move_all( $holder_id, $client );
	if ( null === $posts ) {
		delete_user_meta( $holder_id, '_mankai_claim_attaching' );
		return false;
	}
	mankai_bf_claim_after_attach( $client, $claim, $posts );
	return true;
}

/**
 * Move everything a placeholder account holds to a client: its records, its activity rows and its gift cards. The
 * placeholder is removed once nothing points at it any more.
 *
 * @param int     $holder_id Placeholder account.
 * @param WP_User $to        The client it goes to.
 * @param bool    $send_held Send the client the emails that waited (false drops them).
 * @return int[]|null Post ids moved, or null when something still pointed at the placeholder (it is kept).
 */
function mankai_bf_claim_move_all( $holder_id, WP_User $to, $send_held = true ) {
	$posts = mankai_bf_claim_repoint_posts( $holder_id, (int) $to->ID );
	mankai_bf_claim_repoint_activity( $holder_id, (int) $to->ID );
	mankai_bf_claim_repoint_gift_cards( $holder_id, (int) $to->ID );
	if ( mankai_bf_claim_posts_left( $holder_id ) ) {
		return null;
	}
	mankai_bf_claim_repoint_signers( $posts, $holder_id, $to );
	mankai_bf_claim_move_contact( $holder_id, $to );
	// Read before the account is removed: the emails that waited for the client go to them with the booking.
	$held = mankai_bf_claim_take_held_mail( $holder_id );
	if ( ! function_exists( 'wp_delete_user' ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}
	// Anything the placeholder authored goes to the client with the rest.
	wp_delete_user( $holder_id, (int) $to->ID );
	mankai_bf_claim_release_held_mail( $to, $held, $send_held );
	return $posts;
}

/**
 * Move one session to another client: the session and the payments and invoices of it that carry the old client, and
 * the session's activity rows. When the old client is a placeholder that holds nothing else afterwards, what is left of
 * it (its gift cards, its other activity) goes too and it is removed. A real client's gift cards stay theirs.
 *
 * @param int     $session_id Session post ID.
 * @param int     $from_id    The client it is under now (0 for none).
 * @param WP_User $to         The client it goes to.
 * @param bool    $send_held  Send the client the emails that waited for this booking (false drops them).
 * @return int[] Post ids moved (the session first).
 */
function mankai_bf_claim_move_session( $session_id, $from_id, WP_User $to, $send_held = true ) {
	$session_id = absint( $session_id );
	$from_id    = absint( $from_id );
	$posts      = mankai_bf_claim_repoint_posts( $from_id, (int) $to->ID, mankai_bf_claim_session_post_ids( $session_id, $from_id ) );
	mankai_bf_claim_repoint_activity( $from_id, (int) $to->ID, array( $session_id ) );
	mankai_bf_claim_repoint_signers( $posts, $from_id, $to );
	mankai_bf_claim_refresh_quote_contacts( $posts, $to );
	if ( $from_id && mankai_bf_claim_is_holder( $from_id ) ) {
		mankai_bf_claim_release_held_mail( $to, mankai_bf_claim_take_held_mail( $from_id, $posts ), $send_held );
		if ( ! mankai_bf_claim_posts_left( $from_id ) ) {
			mankai_bf_claim_move_all( $from_id, $to, $send_held );
		}
	}
	return $posts;
}

/**
 * A quote that moved to another client names that client: its email and name are what the quote's emails and lists show.
 *
 * @param int[]   $posts Post ids moved.
 * @param WP_User $to    The client they went to.
 * @return void
 */
function mankai_bf_claim_refresh_quote_contacts( array $posts, WP_User $to ) {
	if ( ! defined( 'MANKAI_QUOTE_CPT' ) ) {
		return;
	}
	foreach ( $posts as $post_id ) {
		if ( MANKAI_QUOTE_CPT === get_post_type( $post_id ) ) {
			update_post_meta( $post_id, 'mankai_client_email', sanitize_email( (string) $to->user_email ) );
			update_post_meta( $post_id, 'mankai_client_name', sanitize_text_field( (string) $to->display_name ) );
		}
	}
}

/**
 * A Messages contact (and its conversation) that was made for a placeholder before it was kept out of Messages: it
 * goes to the client with the booking, so nothing is left pointing at an account that is removed. With no contact
 * of their own the client takes it over (their account, name and address); with one, the placeholder's thread joins
 * theirs and its contact folds into the client's.
 *
 * @param int     $from_id The placeholder account.
 * @param WP_User $to      The client.
 * @return void
 */
function mankai_bf_claim_move_contact( $from_id, WP_User $to ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_contact_for_wp_user' ) || ! function_exists( 'mankai_contacts_table' ) ) {
		return;
	}
	$from_contact = absint( mankai_contact_for_wp_user( $from_id ) );
	if ( ! $from_contact ) {
		return;
	}
	$contacts   = mankai_contacts_table();
	$to_contact = absint( mankai_contact_for_wp_user( $to->ID ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	if ( ! $to_contact ) {
		$wpdb->update(
			$contacts,
			array(
				'wp_user_id'         => (int) $to->ID,
				'display_name'       => (string) $to->display_name,
				'primary_email'      => (string) $to->user_email,
				'primary_email_hash' => function_exists( 'mankai_contact_email_hash' ) ? mankai_contact_email_hash( (string) $to->user_email ) : '',
			),
			array( 'id' => $from_contact )
		);
		mankai_contact_for_wp_user_forget();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE contact_id = %d AND email LIKE %s', mankai_contact_emails_table(), $from_contact, '%@' . MANKAI_BF_CLAIM_DOMAIN ) );
		if ( function_exists( 'mankai_contact_add_email' ) ) {
			mankai_contact_add_email( $from_contact, (string) $to->user_email, true );
		}
		return;
	}
	$source = function_exists( 'mankai_conv_get_for_contact' ) ? absint( mankai_conv_get_for_contact( $from_contact ) ) : 0;
	$target = function_exists( 'mankai_conv_get_for_contact' ) ? absint( mankai_conv_get_for_contact( $to_contact ) ) : 0;
	if ( $source && $target && function_exists( 'mankai_conv_merge_into' ) ) {
		mankai_conv_merge_into( $source, $target );
	} elseif ( $source && function_exists( 'mankai_conv_table' ) && function_exists( 'mankai_conv_participants_table' ) ) {
		$wpdb->update( mankai_conv_table(), array( 'contact_id' => $to_contact ), array( 'id' => $source ) );
		$wpdb->update( mankai_conv_participants_table(), array( 'contact_id' => $to_contact ), array( 'contact_id' => $from_contact ) );
	}
	$wpdb->update( $contacts, array( 'merged_into_contact_id' => $to_contact ), array( 'id' => $from_contact ) );
	mankai_contact_for_wp_user_forget();
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * The session and what is tied to it that carries this client: its payments and invoices (they name the session as
 * their project, or, for a milestone invoice, as its source project), and the payments made on those invoices (they
 * name the invoice, not the session, as their project). The session's galleries follow the session by themselves (the
 * hook on its client). The quote the session was made from goes with it, when it carries the same client.
 *
 * @param int $session_id Session post ID.
 * @param int $from_id    The client the records are under (0 for none).
 * @return int[] Post ids, the session first.
 */
function mankai_bf_claim_session_post_ids( $session_id, $from_id ) {
	$ids = array( (int) $session_id );
	foreach ( mankai_bf_claim_posts_naming( $session_id ) as $post_id ) {
		if ( in_array( $post_id, $ids, true ) || absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) !== (int) $from_id ) {
			continue;
		}
		$ids[] = $post_id;
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $post_id ) ) {
			foreach ( mankai_bf_claim_posts_naming( $post_id ) as $paid_id ) {
				if ( ! in_array( $paid_id, $ids, true ) && absint( get_post_meta( $paid_id, 'mankai_client_user_id', true ) ) === (int) $from_id ) {
					$ids[] = $paid_id;
				}
			}
		}
	}
	$quote_id = absint( get_post_meta( $session_id, '_mankai_source_quote_id', true ) );
	if ( $quote_id && ! in_array( $quote_id, $ids, true ) && defined( 'MANKAI_QUOTE_CPT' ) && MANKAI_QUOTE_CPT === get_post_type( $quote_id ) && absint( get_post_meta( $quote_id, 'mankai_client_user_id', true ) ) === (int) $from_id ) {
		$ids[] = $quote_id;
	}
	return $ids;
}

/**
 * Every post that names a record as its project, session or source project, whatever its type.
 *
 * @param int $record_id Session or invoice post ID.
 * @return int[] Post ids.
 */
function mankai_bf_claim_posts_naming( $record_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- every post that names this record as its project, whatever its type.
	$tied = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('mankai_project_id','mankai_session_id','mankai_invoice_source_project_id') AND meta_value = %s", (string) $record_id ) );
	return array_map( 'intval', (array) $tied );
}

/**
 * Point every record that names the placeholder as its client at the real client, through the meta API so the hooks
 * that follow a session's client (the gallery linked to it) run.
 *
 * @param int   $from Account the records are under now (the placeholder, or the session's old client).
 * @param int   $to   Client account.
 * @param int[] $only Move just these posts (those that carry $from); none for every post that does.
 * @return int[] Post ids moved.
 */
function mankai_bf_claim_repoint_posts( $from, $to, array $only = array() ) {
	global $wpdb;
	if ( $only ) {
		$ids = array_map( 'intval', $only );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- every post that names this one placeholder; meta_query would skip post types hidden from search.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'mankai_client_user_id' AND meta_value = %s", (string) $from ) );
		$ids = array_map( 'intval', (array) $ids );
	}
	$moved = array();
	foreach ( $ids as $post_id ) {
		if ( absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) !== (int) $from ) {
			continue;
		}
		// A record with no client yet has nothing to compare: update_post_meta() adds the meta.
		update_post_meta( $post_id, 'mankai_client_user_id', $to, $from ? (string) $from : '' );
		$moved[] = $post_id;
	}
	return $moved;
}

/**
 * How many records still name the placeholder as their client.
 *
 * @param int $holder_id Placeholder account.
 * @return int
 */
function mankai_bf_claim_posts_left( $holder_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see mankai_bf_claim_repoint_posts().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'mankai_client_user_id' AND meta_value = %s", (string) $holder_id ) );
}

/**
 * A contract signed while booking names its signer: the account and email it was signed under. When the booking moves
 * to the client, the signature is theirs: the signer's account and email point at them, and the typed name and the
 * time it was signed stay as they were (the sealed text and its fingerprint do not carry either). A session moved by
 * staff does the same for the contracts its old client had signed.
 *
 * @param int[]   $posts Post ids that moved.
 * @param int     $from  The account the signatures were made under.
 * @param WP_User $to    The client they go to.
 * @return void
 */
function mankai_bf_claim_repoint_signers( array $posts, $from, WP_User $to ) {
	$from = absint( $from );
	if ( ! $from || ! function_exists( 'mankai_portal_doc_get_project_instances' ) || ! function_exists( 'mankai_portal_doc_save_project_instances' ) ) {
		return;
	}
	foreach ( $posts as $post_id ) {
		if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
			continue;
		}
		$instances = mankai_portal_doc_get_project_instances( $post_id );
		$changed   = false;
		foreach ( $instances as $i => $instance ) {
			if ( is_array( $instance ) && absint( $instance['signer_id'] ?? 0 ) === $from ) {
				$instances[ $i ]['signer_id']    = (int) $to->ID;
				$instances[ $i ]['signer_email'] = (string) $to->user_email;
				$changed                         = true;
			}
		}
		if ( $changed ) {
			mankai_portal_doc_save_project_instances( $post_id, $instances );
		}
		// The copy older bookings kept of their contract (staff lists still read it).
		$copy = get_post_meta( $post_id, '_mankai_signed_contract', true );
		if ( is_array( $copy ) && absint( $copy['signer_id'] ?? 0 ) === $from ) {
			$copy['signer_id']    = (int) $to->ID;
			$copy['signer_email'] = (string) $to->user_email;
			update_post_meta( $post_id, '_mankai_signed_contract', wp_slash( $copy ) );
		}
	}
}

/**
 * The activity rows of the booking (who it was for, who did it) follow it to the client. The placeholder's own
 * "Client added" row is dropped: it never was a client.
 *
 * @param int   $from     Placeholder account, or the session's old client.
 * @param int   $to       Client account.
 * @param int[] $sessions Move only the rows of these sessions (who did them stays); none for all of the account's.
 * @return void
 */
function mankai_bf_claim_repoint_activity( $from, $to, array $sessions = array() ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_portal_activity_log_table_name' ) || ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return;
	}
	$table = mankai_portal_activity_log_table_name();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	if ( $sessions ) {
		foreach ( $sessions as $session_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET client_user_id = %d WHERE client_user_id = %d AND session_id = %d', $table, $to, $from, absint( $session_id ) ) );
		}
	} else {
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE activity_type = 'client_added' AND object_type = 'client' AND object_id = %d", $table, $from ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET client_user_id = %d WHERE client_user_id = %d', $table, $to, $from ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET actor_user_id = %d WHERE actor_user_id = %d', $table, $to, $from ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * A gift card the guest used while the booking waited is bound to the placeholder (its first use binds it); it
 * goes to the client with the booking, and so does its use history.
 *
 * @param int $from Placeholder account.
 * @param int $to   Client account.
 * @return void
 */
function mankai_bf_claim_repoint_gift_cards( $from, $to ) {
	if ( ! function_exists( 'mankai_gc_with_store_lock' ) ) {
		return;
	}
	mankai_gc_with_store_lock(
		static function () use ( $from, $to ) {
			$cards   = mankai_gc_get_all();
			$changed = false;
			foreach ( $cards as $i => $card ) {
				if ( (int) ( $card['bound_user'] ?? 0 ) === $from ) {
					$cards[ $i ]['bound_user'] = $to;
					$changed                   = true;
				}
				foreach ( (array) ( $card['history'] ?? array() ) as $j => $row ) {
					if ( is_array( $row ) && (int) ( $row['user_id'] ?? 0 ) === $from ) {
						$cards[ $i ]['history'][ $j ]['user_id'] = $to;
						$changed                                 = true;
					}
				}
			}
			if ( $changed ) {
				mankai_gc_save_all( $cards );
			}
			return true;
		},
		true
	);
}

/**
 * Which of these posts are the booking itself: its sessions and inquiries, not the payments, invoices and other records
 * that moved with it.
 *
 * @param int[] $posts Post ids that moved.
 * @return int[]
 */
function mankai_bf_claim_booking_posts( array $posts ) {
	$types = array(
		defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
		defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead',
	);
	$out   = array();
	foreach ( array_map( 'absint', $posts ) as $post_id ) {
		if ( $post_id && in_array( get_post_type( $post_id ), $types, true ) ) {
			$out[] = $post_id;
		}
	}
	return $out;
}

/**
 * The booking is on the client's account: say so in the activity log, tell listeners, and send the client the booking
 * confirmation that waited for them.
 *
 * @param WP_User             $client The client.
 * @param array<string,mixed> $claim  The claim as it was.
 * @param int[]               $posts  Post ids moved.
 * @return void
 */
function mankai_bf_claim_after_attach( WP_User $client, array $claim, array $posts ) {
	// Only the booking itself (the session or the inquiry) is announced and confirmed: its payments moved with it, and are not bookings.
	$posts = mankai_bf_claim_booking_posts( $posts );
	foreach ( $posts as $post_id ) {
		mankai_bf_claim_log(
			'booking_claimed',
			$post_id,
			(int) $client->ID,
			__( 'Booking added to the client’s account', 'mankai-crm' ),
			__( 'The client entered the code that was emailed to them.', 'mankai-crm' )
		);
	}
	/**
	 * Fires when a waiting booking has been moved to its client's account.
	 *
	 * @param int[] $posts     The sessions and inquiries moved.
	 * @param int   $client_id The client's user ID.
	 */
	do_action( 'mankai_bf_booking_claimed', $posts, (int) $client->ID );
	// After the reply, as every follow-up email of a booking is.
	add_action(
		'shutdown',
		static function () use ( $client, $claim, $posts ) {
			mankai_bf_claim_send_confirmations( $client, $claim, $posts );
		},
		25
	);
}

/**
 * The booking confirmation (or, for an inquiry without an appointment, the inquiry reply) the client did not get
 * while the booking waited.
 *
 * @param WP_User             $client The client.
 * @param array<string,mixed> $claim  The claim as it was.
 * @param int[]               $posts  Post ids moved.
 * @return void
 */
function mankai_bf_claim_send_confirmations( WP_User $client, array $claim, array $posts ) {
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
	foreach ( $posts as $post_id ) {
		$title = '' !== (string) $claim['title'] ? (string) $claim['title'] : (string) get_the_title( $post_id );
		if ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === get_post_type( $post_id ) ) {
			if ( function_exists( 'mankai_bf_send_confirmation_email' ) ) {
				mankai_bf_send_confirmation_email( (int) $client->ID, $title, array( 'booking_label' => (string) $claim['label'] ), $post_id );
			}
		} elseif ( function_exists( 'mankai_portal_session_send_booking_confirmed_once' ) ) {
			mankai_portal_session_send_booking_confirmed_once( (int) $client->ID, $title, $post_id, array( 'booking_label' => (string) $claim['label'] ) );
		}
	}
}

/**
 * The client signed in, or checked a code, with a code the booking's email carried: the booking it belongs to moves.
 *
 * @param WP_User $user     The client whose code checked out.
 * @param string  $selector The code's selector.
 * @return void
 */
function mankai_bf_claim_on_code_verified( $user, $selector ) {
	$selector = strtolower( (string) $selector );
	if ( ! $user instanceof WP_User || ! preg_match( '/^[0-9a-f]{32}$/', $selector ) ) {
		return;
	}
	$holders = get_users(
		array(
			'meta_key'                    => '_mankai_claim_selector', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only placeholders with a code waiting have a value here.
			'meta_value'                  => $selector, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'number'                      => 5,
			'fields'                      => 'ID',
			// The placeholders are left out of every user query unless asked for (src/shared/users.php).
			'mankai_include_placeholders' => true,
		)
	);
	foreach ( $holders as $holder_id ) {
		mankai_bf_claim_attach( (int) $holder_id, $user );
	}
}

/**
 * AJAX: the confirmation screen's form. Asks to add the booking with a code ('verify'), or for a new code ('resend').
 *
 * It answers every guest alike: a token that names no waiting booking (a new account's, a booking already claimed, a
 * made-up one) gets the very reply, status and budgets of a wrong code or a code sent, so the answer cannot be used to
 * find out whether an address has an account. The address rides with the request for that: the budgets are per
 * address, as the sign-in screen's. For a waiting booking the code is checked by login-code.php under the sign-in
 * screen's own limits (ten tries an hour and twenty a day per address, five per code), and a booking token alone does
 * nothing.
 *
 * @return void
 */
function mankai_bf_ajax_claim_confirm() {
	mankai_bf_ajax_output_guard();
	if ( ! mankai_bf_request_nonce_valid( 'nonce' ) ) {
		mankai_bf_send_nonce_error();
	}
	$rl = mankai_pi_rate_limit( 'bf_claim_ip', array( mankai_pi_client_ip() ), 30, 600 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}
	$token  = mankai_bf_post_field( 'token' );
	$step   = mankai_bf_post_field( 'step', 'key' );
	$code   = mankai_bf_post_field( 'code' );
	$typed  = mankai_bf_post_field( 'email', 'email' );
	$holder = mankai_bf_claim_holder_from_token( $token );
	$claim  = $holder ? mankai_bf_claim_for_holder( $holder ) : array();
	$claim  = mankai_bf_claim_is_open( $claim ) ? $claim : array();
	$email  = $claim ? (string) $claim['email'] : $typed;
	if ( 'resend' === $step ) {
		mankai_bf_claim_ajax_resend( $holder, $claim, $email );
	}
	mankai_bf_claim_ajax_verify( $holder, $claim, $email, $code );
}

/**
 * Ends the request with a JSON reply to the code the guest typed: the booking moves when it is the booking's own code.
 * With no waiting booking behind the token the same lookups run and the reply is the wrong code's.
 *
 * @param int                 $holder_id Placeholder account (0 for none).
 * @param array<string,mixed> $claim     Its claim (empty for none).
 * @param string              $email     The address: the claim's, else the one the page sent.
 * @param string              $code      What was typed.
 * @return void
 */
function mankai_bf_claim_ajax_verify( $holder_id, array $claim, $email, $code ) {
	if ( ! mankai_portal_login_code_budget( 'try', $email ) ) {
		wp_send_json_error( array( 'message' => __( 'That’s a lot of tries. Please wait a while, then ask for a new code.', 'mankai-crm' ) ), 429 );
	}
	$user     = mankai_portal_login_code_user( $email );
	$selector = $user ? (string) get_user_meta( $user->ID, 'mankai_login_code_selector', true ) : '';
	// Only the code this booking's email carried: the selector names it.
	$own = $claim && $user && (int) $user->ID === (int) $claim['client'] && '' !== $selector && hash_equals( (string) $claim['selector'], $selector );
	if ( $own ) {
		$own = mankai_portal_login_code_check( $user, $code );
	} else {
		// No booking to move: the same work as checking a code, none of its effects.
		mankai_portal_login_code_hash( 'none', (string) $code );
	}
	if ( ! $own ) {
		wp_send_json_error( array( 'message' => __( 'That code didn’t work. Check it, or send a new one.', 'mankai-crm' ) ), 403 );
	}
	if ( ! mankai_bf_claim_attach( $holder_id, $user ) ) {
		wp_send_json_error( array( 'message' => __( 'We could not add the booking just now. The studio has it and will be in touch.', 'mankai-crm' ) ), 500 );
	}
	$text = mankai_bf_claim_text();
	// The confirmation email goes out after the answer (booking-reply.php).
	mankai_bf_end_reply(
		array(
			'success' => true,
			'data'    => array(
				'message' => $text['done'],
				'next'    => $text['next_done'],
			),
		)
	);
	exit;
}

/**
 * Ends the request with a JSON reply to "send a new code": a fresh code for the same client, which replaces the
 * old one, in the same hourly budget as the sign-in screen's. With no waiting booking behind the token the budget is
 * spent the same and the reply is the same, and nothing is sent.
 *
 * @param int                 $holder_id Placeholder account (0 for none).
 * @param array<string,mixed> $claim     Its claim (empty for none).
 * @param string              $email     The address: the claim's, else the one the page sent.
 * @return void
 */
function mankai_bf_claim_ajax_resend( $holder_id, array $claim, $email ) {
	if ( ! mankai_portal_login_codes_enabled() ) {
		wp_send_json_error( array( 'message' => __( 'We could not send a code. The studio has your booking and will be in touch.', 'mankai-crm' ) ), 409 );
	}
	if ( ! mankai_portal_login_code_budget( 'send', $email ) ) {
		wp_send_json_error( array( 'message' => __( 'That’s a lot of codes for one hour. Please wait a while before asking for another.', 'mankai-crm' ) ), 429 );
	}
	$user = mankai_portal_login_code_user( $email );
	if ( $claim && $user && (int) $user->ID === (int) $claim['client'] ) {
		$posts             = (array) $claim['posts'];
		$claim['selector'] = mankai_portal_login_code_deliver( $user, '', mankai_bf_claim_mail_copy( (int) end( $posts ) ) );
		$claim['sent']     = true;
		mankai_bf_claim_save( $holder_id, $claim );
	}
	// The answer goes first, for a code sent and for none alike: the email goes out after it (booking-reply.php).
	mankai_bf_end_reply(
		array(
			'success' => true,
			'data'    => array( 'message' => __( 'A new code is on its way. Use the code from the newest email: earlier codes stop working.', 'mankai-crm' ) ),
		)
	);
	exit;
}

/**
 * The studio's new-booking notice names the guest as typed (the address, not the placeholder's) and says it is not
 * confirmed yet.
 *
 * @param array<string,mixed> $fields  client_name, client_email, client_user_id.
 * @param int                 $user_id The account the booking is under.
 * @return array<string,mixed>
 */
function mankai_bf_claim_studio_fields( $fields, $user_id ) {
	$claim = mankai_bf_claim_for_holder( $user_id );
	if ( ! $claim ) {
		return $fields;
	}
	$fields['client_email'] = sanitize_email( (string) $claim['email'] );
	/* translators: %s: the name the guest typed. */
	$fields['client_name'] = sprintf( __( '%s (email not confirmed yet)', 'mankai-crm' ), (string) $fields['client_name'] );
	return $fields;
}
add_filter( 'mankai_portal_studio_activity_client_fields', 'mankai_bf_claim_studio_fields', 10, 2 );

/**
 * The staff session page's client card, and the message to the client, use the address the guest typed in place of
 * the placeholder's.
 *
 * @param string $email     The account's address.
 * @param int    $client_id The account the booking is under.
 * @return string
 */
function mankai_bf_claim_identity_email( $email, $client_id ) {
	$claim = mankai_bf_claim_for_holder( $client_id );
	return $claim ? sanitize_email( (string) $claim['email'] ) : $email;
}
