<?php
/**
 * The personal-data tools on a client or a lead: who a request is about, how far it has got, and the
 * WordPress privacy requests behind it.
 *
 * The staff do not get a parallel flow. An export or an erase is one of WordPress's own user requests
 * (wp_create_user_request(), the confirmation email wp_send_user_request() sends, WordPress's duplicate rule),
 * so the same request shows up in Tools > Export Personal Data / Erase Personal Data. This file only
 * answers three questions for the Clients pane: whose address a request is for (always read here from the
 * client's own record, never taken from the browser), what state the request for that address is in, and
 * whether a request may be worked on yet (the export and the erase steps refuse one the person has not confirmed).
 *
 * The AJAX handlers are in client-actions.php, the words the pane shows in client-copy.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'request-mail.php' );

/**
 * The two kinds of request and the WordPress action each one is.
 *
 * @return array<string,string> Kind (export or erase) => WordPress action name.
 */
function mankai_privacy_client_types() {
	return array(
		'export' => 'export_personal_data',
		'erase'  => 'remove_personal_data',
	);
}

/**
 * Whether the signed-in person may start or work on this kind of request.
 *
 * The CRM is the studio owner's (manage_options), and WordPress's own privacy capabilities apply on top, as they
 * do on the Tools screens: export needs export_others_personal_data, erase needs erase_others_personal_data and
 * delete_users.
 *
 * @param string $type export or erase.
 * @return bool
 */
function mankai_privacy_client_user_can( $type ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( 'erase' === $type ) {
		return current_user_can( 'erase_others_personal_data' ) && current_user_can( 'delete_users' );
	}
	return 'export' === $type && current_user_can( 'export_others_personal_data' );
}

/**
 * What the pane says when the address belongs to a staff account.
 *
 * @return string
 */
function mankai_privacy_client_staff_message() {
	return __( 'This address belongs to a staff account. Manage it in Users; Mankai does not export or erase staff data here.', 'mankai-crm' );
}

/**
 * Whether an address is a staff account's (the erasers never touch one, so a request for it would only email its owner
 * and then say it had erased something). A lead or a client can carry a staff member's address, so this goes by address.
 *
 * @param string $email Clean address.
 * @return bool
 */
function mankai_privacy_client_email_is_staff( $email ) {
	$user = get_user_by( 'email', $email );
	return $user && mankai_privacy_user_is_staff( (int) $user->ID );
}

/**
 * Whom a request is about: the address, name and first name on a client's or a lead's own record.
 *
 * The id comes from the browser, so it only chooses a record; the address is read from the record.
 * A staff account is refused: the erasers never touch one, so a request for it would only email its owner.
 *
 * @param string $kind      user or lead.
 * @param int    $client_id User id or lead id.
 * @return array{email:string,name:string,first:string,kind:string,id:int}|WP_Error
 */
function mankai_privacy_client_subject( $kind, $client_id ) {
	$client_id = absint( $client_id );
	if ( 'lead' === $kind ) {
		$lead = ( $client_id && function_exists( 'mankai_fb_get_lead' ) ) ? mankai_fb_get_lead( $client_id ) : null;
		if ( ! $lead ) {
			return new WP_Error( 'missing', __( 'That lead could not be found.', 'mankai-crm' ) );
		}
		$name  = trim( (string) ( $lead['client_name'] ?? $lead['post_title'] ?? '' ) );
		$email = mankai_privacy_clean_email( (string) ( $lead['client_email'] ?? '' ) );
	} else {
		$kind = 'user';
		$user = $client_id ? get_userdata( $client_id ) : false;
		if ( ! $user ) {
			return new WP_Error( 'missing', __( 'That person could not be found.', 'mankai-crm' ) );
		}
		if ( get_user_meta( $client_id, mankai_privacy_erased_key(), true ) ) {
			return new WP_Error( 'erased', __( 'This person\'s data was already erased. There is nothing left to export or erase.', 'mankai-crm' ) );
		}
		if ( mankai_privacy_user_is_staff( $client_id ) ) {
			return new WP_Error( 'staff', mankai_privacy_client_staff_message() );
		}
		$name  = mankai_i18n_full_name( (string) get_user_meta( $client_id, 'first_name', true ), (string) get_user_meta( $client_id, 'last_name', true ) );
		$name  = '' !== $name ? $name : (string) $user->display_name;
		$email = mankai_privacy_clean_email( (string) $user->user_email );
	}
	if ( '' === $email ) {
		return new WP_Error( 'no_email', __( 'There is no email address on this record, so there is nobody to send a confirmation to.', 'mankai-crm' ) );
	}
	if ( mankai_privacy_client_email_is_staff( $email ) ) {
		return new WP_Error( 'staff', mankai_privacy_client_staff_message() );
	}
	$words = preg_split( '/\s+/', $name, 2 );
	return array(
		'email' => $email,
		'name'  => $name,
		'first' => (string) ( $words[0] ?? '' ),
		'kind'  => $kind,
		'id'    => $client_id,
	);
}

/**
 * The WordPress request for an address and an action: the one still open, else the latest.
 *
 * @param string $email       Address on the request.
 * @param string $action_name export_personal_data or remove_personal_data.
 * @return WP_User_Request|null
 */
function mankai_privacy_client_find_request( $email, $action_name ) {
	$base = array(
		'post_type'      => 'user_request',
		'post_name__in'  => array( $action_name ),
		'title'          => $email,
		'orderby'        => 'ID',
		'order'          => 'DESC',
		'posts_per_page' => 1,
	);
	foreach ( array( array( 'request-pending', 'request-confirmed' ), array( 'request-completed', 'request-failed' ) ) as $statuses ) {
		$posts = get_posts( array_merge( $base, array( 'post_status' => $statuses ) ) );
		if ( $posts ) {
			$request = wp_get_user_request( (int) $posts[0]->ID );
			return $request ? $request : null;
		}
	}
	return null;
}

/**
 * Where a request is: none, pending (the confirmation email is out), confirmed (the person clicked it),
 * done (the download was sent, or the data erased) or failed.
 *
 * @param WP_User_Request|null $request The request, if there is one.
 * @return array{state:string,request_id:int,when:int,by_person:bool} When: the moment that state began (sent, confirmed,
 *     completed). By person: the person confirmed it with their link (a request added in WordPress's privacy tools
 *     as already confirmed has no confirmation time).
 */
function mankai_privacy_client_request_state( $request ) {
	if ( ! $request ) {
		return array(
			'state'      => 'none',
			'request_id' => 0,
			'when'       => 0,
			'by_person'  => false,
		);
	}
	$map   = array(
		'request-pending'   => 'pending',
		'request-confirmed' => 'confirmed',
		'request-completed' => 'done',
		'request-failed'    => 'failed',
	);
	$state = $map[ $request->status ] ?? 'none';
	$when  = (int) $request->modified_timestamp;
	if ( 'confirmed' === $state && $request->confirmed_timestamp ) {
		$when = (int) $request->confirmed_timestamp;
	} elseif ( 'done' === $state && $request->completed_timestamp ) {
		$when = (int) $request->completed_timestamp;
	}
	return array(
		'state'      => $state,
		'request_id' => (int) $request->ID,
		'when'       => $when,
		'by_person'  => (bool) $request->confirmed_timestamp,
	);
}

/**
 * Starts a request: creates WordPress's user request for the client's address and emails them the
 * confirmation link. WordPress refuses a second request while one is still open; that is passed on in words.
 *
 * @param string $type    export or erase.
 * @param array  $subject From mankai_privacy_client_subject().
 * @return int|WP_Error The request id.
 */
function mankai_privacy_client_start( $type, array $subject ) {
	$types = mankai_privacy_client_types();
	if ( ! isset( $types[ $type ] ) ) {
		return new WP_Error( 'bad_type', __( 'That is not a request Mankai can start.', 'mankai-crm' ) );
	}
	$request_id = wp_create_user_request( $subject['email'], $types[ $type ] );
	if ( is_wp_error( $request_id ) ) {
		if ( 'duplicate_request' === $request_id->get_error_code() ) {
			return new WP_Error( 'duplicate_request', __( 'A request for this person is already open. Use Resend confirmation, or finish it from the line below.', 'mankai-crm' ) );
		}
		return $request_id;
	}
	mankai_privacy_client_bind( (int) $request_id, $subject['kind'], $subject['id'] );
	// Marked before the email goes out: this is how its confirmation, download and erased emails come in the studio's style.
	mankai_privacy_request_mail_mark( (int) $request_id );
	$sent = wp_send_user_request( (int) $request_id );
	if ( is_wp_error( $sent ) ) {
		return $sent;
	}
	return (int) $request_id;
}

/**
 * Remembers whose pane a request was started from (kind and id), so the steps of a confirmed request can be
 * authorised by the request itself. The record may be gone before the last step: erasing a lead deletes it.
 *
 * @param int    $request_id Request id.
 * @param string $kind       user or lead.
 * @param int    $client_id  User id or lead id.
 * @return void
 */
function mankai_privacy_client_bind( $request_id, $kind, $client_id ) {
	update_post_meta( $request_id, '_mankai_privacy_client', ( 'lead' === $kind ? 'lead' : 'user' ) . ':' . absint( $client_id ) );
}

/**
 * The request that was started from a client's pane, found by that binding (not by address, which an erase changes).
 *
 * @param string   $kind        user or lead.
 * @param int      $client_id   User id or lead id.
 * @param string   $action_name export_personal_data or remove_personal_data.
 * @param string[] $statuses    Request statuses to look in.
 * @return WP_User_Request|null The latest one.
 */
function mankai_privacy_client_bound_request( $kind, $client_id, $action_name, array $statuses ) {
	$posts   = get_posts(
		array(
			'post_type'      => 'user_request',
			'post_name__in'  => array( $action_name ),
			'post_status'    => $statuses,
			'meta_key'       => '_mankai_privacy_client', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of requests; the lookup is by the pane's own binding.
			'meta_value'     => ( 'lead' === $kind ? 'lead' : 'user' ) . ':' . absint( $client_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same lookup.
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'posts_per_page' => 1,
		)
	);
	$request = $posts ? wp_get_user_request( (int) $posts[0]->ID ) : false;
	return $request ? $request : null;
}

/**
 * What the pane says about a person whose record is gone or erased: when the erase finished, from the request.
 *
 * @param string $kind      user or lead.
 * @param int    $client_id User id or lead id.
 * @return string '' when no erase request was started from this pane.
 */
function mankai_privacy_client_erased_notice( $kind, $client_id ) {
	$request = mankai_privacy_client_bound_request( $kind, $client_id, 'remove_personal_data', array( 'request-completed' ) );
	if ( ! $request ) {
		return '';
	}
	$when = $request->completed_timestamp ? (int) $request->completed_timestamp : (int) $request->modified_timestamp;
	/* translators: %s: the date the erase finished, such as Nov 3. */
	return sprintf( __( 'Erased on %s. There is nothing left to export or erase.', 'mankai-crm' ), mankai_privacy_client_short_date( $when ) );
}

/**
 * Emails the confirmation link again for a request that is still waiting for the person.
 *
 * @param string $type    export or erase.
 * @param array  $subject From mankai_privacy_client_subject().
 * @return int|WP_Error The request id.
 */
function mankai_privacy_client_resend( $type, array $subject ) {
	$types = mankai_privacy_client_types();
	if ( ! isset( $types[ $type ] ) ) {
		return new WP_Error( 'bad_type', __( 'That is not a request Mankai can resend.', 'mankai-crm' ) );
	}
	$state = mankai_privacy_client_request_state( mankai_privacy_client_find_request( $subject['email'], $types[ $type ] ) );
	if ( 'pending' !== $state['state'] ) {
		return new WP_Error( 'not_pending', __( 'There is no request waiting for a confirmation, so nothing was sent.', 'mankai-crm' ) );
	}
	$sent = wp_send_user_request( $state['request_id'] );
	return is_wp_error( $sent ) ? $sent : $state['request_id'];
}

/**
 * The request a step may work on: it must exist, be of this kind, belong to the pane it is posted from and be
 * confirmed. WordPress's own AJAX handlers do not look at the status (its screens only offer the buttons for
 * a confirmed request), so this is where "nothing happens before the person confirms" is enforced.
 *
 * The request carries the binding made when it was started from the pane (mankai_privacy_client_bind()), so a run that
 * began for a confirmed request finishes even when its record is gone (erasing a lead deletes it) or its address
 * has changed (the account eraser). A request added in WordPress's privacy tools has no binding: the first step
 * resolves the record once, checks its address is the request's, and binds it.
 *
 * @param int    $request_id Request id from the browser.
 * @param string $type       export or erase.
 * @param string $kind       user or lead, from the browser.
 * @param int    $client_id  User id or lead id, from the browser.
 * @return WP_User_Request|WP_Error
 */
function mankai_privacy_client_confirmed_request( $request_id, $type, $kind, $client_id ) {
	$types   = mankai_privacy_client_types();
	$kind    = 'lead' === $kind ? 'lead' : 'user';
	$request = ( isset( $types[ $type ] ) && absint( $request_id ) ) ? wp_get_user_request( absint( $request_id ) ) : false;
	if ( ! $request || $request->action_name !== $types[ $type ] ) {
		return new WP_Error( 'wrong_request', __( 'That request is not for this person, so nothing was done.', 'mankai-crm' ) );
	}
	$bound = (string) get_post_meta( $request->ID, '_mankai_privacy_client', true );
	if ( '' !== $bound && $bound !== $kind . ':' . absint( $client_id ) ) {
		return new WP_Error( 'wrong_request', __( 'That request is not for this person, so nothing was done.', 'mankai-crm' ) );
	}
	if ( '' === $bound ) {
		$subject = mankai_privacy_client_subject( $kind, $client_id );
		if ( is_wp_error( $subject ) ) {
			return $subject;
		}
		if ( strtolower( (string) $request->email ) !== $subject['email'] ) {
			return new WP_Error( 'wrong_request', __( 'That request is not for this person, so nothing was done.', 'mankai-crm' ) );
		}
	}
	if ( mankai_privacy_client_email_is_staff( strtolower( (string) $request->email ) ) ) {
		return new WP_Error( 'staff', mankai_privacy_client_staff_message() );
	}
	if ( 'request-completed' === $request->status ) {
		return new WP_Error( 'already_done', __( 'This request is already done, so nothing was done. Start a new request if you need to run it again.', 'mankai-crm' ) );
	}
	if ( 'request-confirmed' !== $request->status ) {
		return new WP_Error( 'not_confirmed', __( 'The person has not confirmed this request, so nothing was done. Nothing happens until they click the link in their email.', 'mankai-crm' ) );
	}
	if ( '' === $bound ) {
		mankai_privacy_client_bind( $request->ID, $kind, $client_id );
	}
	return $request;
}
