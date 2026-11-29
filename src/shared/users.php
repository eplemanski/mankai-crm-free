<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// User ownership and portal access helpers.
//
// Portal access matrix (general invoices; sessions use mankai_portal_user_can_access_session()):
// - Client: post meta client_user_id matches the user (owner).
// - Staff: user has manage_options, or primitive caps mankai_portal_staff_access_invoice / mankai_portal_staff_access_project
// (the studio-wide staff cap, despite its name; see mankai_portal_register_staff_portal_access_capabilities), or
// legacy edit_post on an invoice when the filter returns true.
// - Raw edit_post on the CPT alone no longer grants portal access (SEC-REM-001).

/**
 * Register staff portal capabilities and grant to Administrator plus roles that have manage_options (one-time migrate).
 */
function mankai_portal_register_staff_portal_access_capabilities() {
	$cap_p = defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT : 'mankai_portal_staff_access_project';
	$cap_i = defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE : 'mankai_portal_staff_access_invoice';

	$admin = get_role( 'administrator' );
	if ( $admin ) {
		if ( ! $admin->has_cap( $cap_p ) ) {
			$admin->add_cap( $cap_p );
		}
		if ( ! $admin->has_cap( $cap_i ) ) {
			$admin->add_cap( $cap_i );
		}
	}

	$v = (int) get_option( 'mankai_portal_staff_portal_cap_migrate_v', 0 );
	if ( $v < 1 ) {
		foreach ( wp_roles()->roles as $role_name => $_r ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( 'manage_options' ) ) {
				if ( ! $role->has_cap( $cap_p ) ) {
					$role->add_cap( $cap_p );
				}
				if ( ! $role->has_cap( $cap_i ) ) {
					$role->add_cap( $cap_i );
				}
			}
		}
		update_option( 'mankai_portal_staff_portal_cap_migrate_v', 1, true );
	}
}

add_action( 'init', 'mankai_portal_register_staff_portal_access_capabilities', 5 );

/**
 * Staff-side portal access to a general invoice (not ownership).
 *
 * @param int $user_id     User ID.
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_user_can_staff_access_invoice( $user_id, $invoice_id ) {
	$user_id    = absint( $user_id );
	$invoice_id = absint( $invoice_id );

	if ( ! $user_id || ! $invoice_id ) {
		return false;
	}

	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return false;
	}

	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}

	$cap = defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_INVOICE : 'mankai_portal_staff_access_invoice';
	if ( user_can( $user_id, $cap ) ) {
		return true;
	}

	if (
		apply_filters( 'mankai_portal_legacy_edit_post_grants_portal_access', false, 'invoice', $invoice_id, $user_id )
		&& user_can( $user_id, 'edit_post', $invoice_id )
	) {
		return true;
	}

	return false;
}

/**
 * Staff-side portal access to any record, resolved by its own post type.
 *
 * The PDF gates (quotes, invoices, signed documents) used to ask
 * `cp_portal_current_user_is_staff()`, a function that has never been defined
 * anywhere in the tree. The branch was dead, so every staff account without
 * `manage_options` fell through to the owner-only check and was refused its own
 * studio's PDFs — the delegated-access model the product documents never worked
 * (audit A6-15).
 *
 * This mints NO capability and grants NOTHING to any role. It only reads the
 * caps mankai_portal_register_staff_portal_access_capabilities() already registers,
 * so the only accounts it newly admits are ones an administrator explicitly
 * handed `mankai_portal_staff_access_project` / `mankai_portal_staff_access_invoice`.
 *
 * Records with no per-type helper (sessions, quotes, documents) fall back to the
 * studio-wide project-access cap rather than to "logged in".
 *
 * @param int $user_id   WP user ID.
 * @param int $entity_id Post ID of the record being opened.
 * @return bool
 */
function mankai_portal_user_can_staff_access_entity( $user_id, $entity_id ) {
	$user_id   = absint( $user_id );
	$entity_id = absint( $entity_id );

	if ( ! $user_id || ! $entity_id ) {
		return false;
	}

	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}

	$post_type = (string) get_post_type( $entity_id );
	if ( '' === $post_type ) {
		return false;
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post_type ) {
		return mankai_portal_user_can_staff_access_invoice( $user_id, $entity_id );
	}

	$cap = defined( 'MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT' ) ? MANKAI_PORTAL_CAP_STAFF_ACCESS_PROJECT : 'mankai_portal_staff_access_project';

	return (bool) user_can( $user_id, $cap );
}

/**
 * Returns the client user ID stored for a project post.
 *
 * @param int $project_id Project post ID.
 * @return int Client user ID, or 0 when none is stored.
 */
function mankai_portal_get_project_owner( $project_id ) {
	return absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) );
}

/**
 * Whether the user may view/pay a standalone general invoice (mankai_crm_invoice) in the client portal.
 *
 * @param int $user_id    WP user ID.
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_user_can_access_general_invoice( $user_id, $invoice_id ) {
	$user_id    = absint( $user_id );
	$invoice_id = absint( $invoice_id );

	if ( ! $user_id || ! $invoice_id ) {
		return false;
	}

	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return false;
	}

	if ( mankai_portal_user_can_staff_access_invoice( $user_id, $invoice_id ) ) {
		return true;
	}

	$owner = absint( get_post_meta( $invoice_id, 'mankai_client_user_id', true ) );
	if ( $owner === $user_id ) {
		return true;
	}

	$sources = array(
		absint( get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true ) ),
		absint( get_post_meta( $invoice_id, 'mankai_session_id', true ) ),
		absint( get_post_meta( $invoice_id, 'mankai_project_id', true ) ),
	);
	foreach ( $sources as $source ) {
		if ( $source < 1 ) {
			continue;
		}
		$type = function_exists( 'get_post_type' ) ? (string) get_post_type( $source ) : '';
		if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $type
			&& mankai_portal_user_can_access_session( $user_id, $source ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a client may see this record in the portal at all: list it, open it, download its PDF, pay it.
 *
 * A standalone invoice (mankai_crm_invoice) reaches its client only once it is sent (post status `publish`)
 * and only until it is canceled (`invoice_status` meta). Drafts, pending, scheduled, private and
 * trashed invoices stay with the studio. Any other record (a Session, a project) returns true and
 * keeps its own rules.
 *
 * Views (bill-pay page, PDF) check staff access first, so staff still open drafts. The payment
 * handlers apply it to everyone where a payment begins (checkout, order, gift-card apply), never
 * where a payment the gateway already took is recorded, so a charge that went through always
 * reaches the ledger.
 *
 * @param int $invoice_id Post ID.
 * @return bool
 */
function mankai_portal_invoice_is_client_visible( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	// get_post( 0 ) would hand back the loop's global post.
	$post = $invoice_id ? get_post( $invoice_id ) : null;
	if ( ! $post ) {
		return false;
	}
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== $post->post_type ) {
		return true;
	}
	if ( 'publish' !== $post->post_status ) {
		return false;
	}
	$status = sanitize_key( (string) get_post_meta( $post->ID, 'mankai_invoice_status', true ) );
	return ! in_array( $status, array( 'canceled', 'cancelled' ), true );
}

/**
 * Whether the user may create a portal payment toward this ledger entity (session or general invoice).
 *
 * @param int $user_id    WP user ID.
 * @param int $entity_id  Post ID.
 * @return bool
 */
function mankai_portal_user_can_pay_toward_entity( $user_id, $entity_id ) {
	$user_id   = absint( $user_id );
	$entity_id = absint( $entity_id );

	if ( ! $user_id || ! $entity_id ) {
		return false;
	}

	$post = get_post( $entity_id );
	if ( ! $post ) {
		return false;
	}

	$pt = $post->post_type;

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		if ( ! mankai_portal_user_can_access_session( $user_id, $entity_id ) ) {
			return false;
		}
		// Phase-billed Session parents have no session-level invoice.
		if ( mankai_portal_project_entity_uses_milestone_billing( $entity_id ) ) {
			return false;
		}
		return true;
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		return mankai_portal_user_can_access_general_invoice( $user_id, $entity_id );
	}

	// Nothing else is payable, retired client projects included.
	return false;
}

/**
 * Whether an account belongs to the studio side (it can edit posts: administrators, editors, authors, contributors)
 * rather than being a client.
 *
 * A typed email address must never tie a public form or booking to such an account.
 *
 * @param WP_User|int $user User object or id.
 * @return bool
 */
function mankai_portal_user_is_studio_account( $user ) {
	return (bool) $user && user_can( $user, 'edit_posts' );
}

/**
 * Whether an account is the placeholder a guest's booking waits under until the client it belongs to confirms it
 * (src/portal/booking-claim.php): not a person, never listed, never signed in. The one rule every list, picker, search,
 * sign-in and message asks.
 *
 * @param WP_User|int $user User object or id.
 * @return bool
 */
function mankai_portal_user_is_unconfirmed_placeholder( $user ) {
	$user_id = $user instanceof WP_User ? (int) $user->ID : absint( $user );
	return $user_id > 0 && (bool) get_user_meta( $user_id, '_mankai_claim', true );
}

add_filter( 'mankai_portal_email_events_recipient_held', 'mankai_portal_placeholder_address_is_held', 10, 2 );
/**
 * An email event addressed to a placeholder account's address is not sent: nobody can read it, so it would only be
 * logged as sent. The send answers "held" (not ok, nothing logged), and the sends that matter (a payment receipt, a gift
 * card's balance) wait for the client instead (src/portal/booking-claim-held-mail.php).
 *
 * @param bool   $held  Whether the email is held back.
 * @param string $email The address the email would go to.
 * @return bool
 */
function mankai_portal_placeholder_address_is_held( $held, $email ) {
	$suffix = '@' . ( defined( 'MANKAI_BF_CLAIM_DOMAIN' ) ? MANKAI_BF_CLAIM_DOMAIN : 'claim.invalid' );
	$email  = strtolower( trim( (string) $email ) );
	return $held || ( strlen( $email ) > strlen( $suffix ) && substr( $email, -strlen( $suffix ) ) === $suffix );
}

/**
 * Whether an email to a client would be held back instead of sent: the client is a booking's placeholder account, or
 * the address is one the send holds (the same two rules the send asks, src/features/email-events/send-event-steps.php).
 * What says "this email will go" before it is sent asks this.
 *
 * @param WP_User|int $user      The client's account (0 when there is none).
 * @param string      $email     The address the email would go to.
 * @param string      $event_key The email event.
 * @return bool
 */
function mankai_portal_email_recipient_is_held( $user, $email, $event_key ) {
	return mankai_portal_user_is_unconfirmed_placeholder( $user )
		|| (bool) apply_filters( 'mankai_portal_email_events_recipient_held', false, (string) $email, (string) $event_key );
}

add_filter( 'determine_current_user', 'mankai_portal_placeholder_is_nobody', PHP_INT_MAX );
/**
 * Whoever the request's cookie, token or application password names, a placeholder account is nobody: this is the one
 * place every way of signing in passes, so no door is missed.
 *
 * @param int|false $user_id The account the request was found to be.
 * @return int|false
 */
function mankai_portal_placeholder_is_nobody( $user_id ) {
	return $user_id && mankai_portal_user_is_unconfirmed_placeholder( $user_id ) ? false : $user_id;
}

add_filter( 'wp_authenticate_user', 'mankai_portal_placeholder_cannot_authenticate', 10, 1 );
/**
 * A placeholder account's password (nobody has it) is refused too, with the words any sign-in refusal has.
 *
 * @param WP_User|WP_Error $user The account being checked.
 * @return WP_User|WP_Error
 */
function mankai_portal_placeholder_cannot_authenticate( $user ) {
	if ( $user instanceof WP_User && mankai_portal_user_is_unconfirmed_placeholder( $user ) ) {
		return new WP_Error( 'cp_placeholder', __( 'This account can’t sign in.', 'mankai-crm' ) );
	}
	return $user;
}

add_filter( 'allow_password_reset', 'mankai_portal_placeholder_no_password_reset', 10, 2 );
/**
 * A placeholder account cannot ask for a password reset, so no reset link makes it a way in.
 *
 * @param bool $allow   Whether the reset is allowed.
 * @param int  $user_id The account.
 * @return bool|WP_Error
 */
function mankai_portal_placeholder_no_password_reset( $allow, $user_id ) {
	return mankai_portal_user_is_unconfirmed_placeholder( $user_id ) ? new WP_Error( 'cp_placeholder', __( 'This account can’t sign in.', 'mankai-crm' ) ) : $allow;
}

add_filter( 'mankai_portal_login_code_user_allowed', 'mankai_portal_placeholder_gets_no_sign_in_code', 10, 2 );
/**
 * A placeholder account never gets, or signs in with, an emailed sign-in code: the code only reaches a client.
 *
 * @param bool    $allowed Whether the account can sign in with a code.
 * @param WP_User $user    The account.
 * @return bool
 */
function mankai_portal_placeholder_gets_no_sign_in_code( $allowed, $user ) {
	return $allowed && ! mankai_portal_user_is_unconfirmed_placeholder( $user );
}

add_filter( 'wp_is_application_passwords_available_for_user', 'mankai_portal_placeholder_no_app_passwords', 10, 2 );
/**
 * A placeholder account cannot hold an application password.
 *
 * @param bool    $available Whether application passwords are available for the account.
 * @param WP_User $user      The account.
 * @return bool
 */
function mankai_portal_placeholder_no_app_passwords( $available, $user ) {
	return $available && ! mankai_portal_user_is_unconfirmed_placeholder( $user );
}

add_action( 'pre_get_users', 'mankai_portal_hide_placeholders_from_user_queries' );
/**
 * Every user query leaves out the placeholder accounts (the Clients list, pickers, searches, the people a message or an
 * email can go to), unless the query asks for them with the query var mankai_include_placeholders.
 *
 * @param WP_User_Query $query The query, before it is built.
 * @return void
 */
function mankai_portal_hide_placeholders_from_user_queries( $query ) {
	if ( ! empty( $query->query_vars['mankai_include_placeholders'] ) ) {
		return;
	}
	$existing                        = $query->query_vars['meta_query'] ?? array();
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one NOT EXISTS clause on the usermeta key index is the whole rule that keeps placeholder accounts out of every user query.
	$query->query_vars['meta_query'] = array(
		'relation' => 'AND',
		is_array( $existing ) ? $existing : array(),
		array(
			'key'     => '_mankai_claim',
			'compare' => 'NOT EXISTS',
		),
	);
}

/**
 * Find or create a WordPress user for a client email (portal login, quotes, lead conversion).
 *
 * A new account is emailed nothing: WordPress's own "Login Details" email is the studio's call, made by
 * "Give portal access" (features/clients/portal-invite.php), never a side effect of making the account.
 * The client signs in with an emailed code or the password reset link.
 *
 * A new account fires mankai_portal_client_created (see mankai_portal_client_created()); an existing one does not.
 *
 * @param string $email        Client email.
 * @param string $display_name Optional display name.
 * @param string $source       What made the account, for the hook: staff (the default), quote, lead.
 * @param int    $lead_id      The lead the account is made for, 0 when none.
 * @return int|WP_Error User ID or error.
 */
function mankai_portal_get_or_create_client_user( $email, $display_name = '', $source = 'staff', $lead_id = 0 ) {
	$email = sanitize_email( $email );
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'bad_email', __( 'Invalid email address.', 'mankai-crm' ) );
	}

	$existing = get_user_by( 'email', $email );
	if ( $existing ) {
		return (int) $existing->ID;
	}

	$local = strstr( $email, '@', true );
	$base  = sanitize_user( $local ? strtolower( $local ) : 'client', true );
	if ( '' === $base ) {
		$base = 'client';
	}
	$username = $base;
	$retries  = 0;
	while ( username_exists( $username ) && $retries < 25 ) {
		$username = $base . wp_rand( 100, 99999 );
		++$retries;
	}

	$password = wp_generate_password( 24 );
	$uid      = wp_create_user( $username, $password, $email );
	if ( is_wp_error( $uid ) ) {
		return $uid;
	}

	// Audit A7-04: wp_create_user() applies the site's default_role option,
	// which an operator can set to anything up to Administrator. This path is
	// reached from unauthenticated public form and booking submissions, so the
	// role a visitor lands on must be stated here rather than inherited.
	// Only the account just created is touched - an existing user found by the
	// lookup above never reaches this point, so no one is ever demoted.
	$new_user = new WP_User( (int) $uid );
	$new_user->set_role( 'subscriber' );

	$name = $display_name ? sanitize_text_field( $display_name ) : $email;
	wp_update_user(
		array(
			'ID'           => $uid,
			'display_name' => $name,
			'first_name'   => $name,
		)
	);
	if ( function_exists( 'mankai_portal_client_created' ) ) {
		mankai_portal_client_created( (int) $uid, $lead_id, $source );
	}

	return (int) $uid;
}

/**
 * Tells listeners Mankai made a client account: do_action( 'mankai_portal_client_created', $user_id, $lead_id,
 * $source ), once its role is set. Every place that makes a real client account calls it (the two helpers below and
 * above, the booking guest's account, the clients import); a placeholder a guest's booking waits under does not. The
 * Mankai API bridges it to the event client.created.
 *
 * @param int    $user_id The new account.
 * @param int    $lead_id The lead it was made for, 0 when none.
 * @param string $source  staff, booking, import, quote, lead or claim.
 * @return void
 */
function mankai_portal_client_created( $user_id, $lead_id = 0, $source = 'staff' ) {
	$source = sanitize_key( (string) $source );
	/**
	 * Mankai made a client account (its role is set).
	 *
	 * @param int    $user_id The new account.
	 * @param int    $lead_id The lead it was made for, 0 when none.
	 * @param string $source  staff, booking, import, quote, lead or claim.
	 */
	do_action( 'mankai_portal_client_created', absint( $user_id ), absint( $lead_id ), in_array( $source, array( 'staff', 'booking', 'import', 'quote', 'lead', 'claim' ), true ) ? $source : 'staff' );
}

/**
 * Create a new WordPress user for a client. Fails if the email is already registered.
 *
 * Making the account emails nobody unless the caller says so: staff creating a client, a session, a quote or
 * a lead conversion never send the client WordPress's own "Login Details" email. The one staff action that
 * does is "Give portal access" (features/clients/portal-invite.php), which asks first and passes
 * send_notification=true, and the clients import when its owner picks the usual welcome email.
 *
 * @param string $email       Client email.
 * @param string $first_name  First name.
 * @param string $last_name   Last name.
 * @param array  $opts        Optional. { send_notification?: bool, source?: string, lead_id?: int } Defaults to
 *                            sending nothing. Pass send_notification=true to send WordPress's new-user email with
 *                            the link to set a password. source (staff, the default; import; lead...) and lead_id
 *                            go to the mankai_portal_client_created hook the new account fires.
 * @return int|\WP_Error New user ID or error (code exists includes user_id in data).
 */
function mankai_portal_create_new_client_user( $email, $first_name = '', $last_name = '', $opts = array() ) {
	$email = sanitize_email( $email );
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'bad_email', __( 'Invalid email address.', 'mankai-crm' ) );
	}

	$existing_id = email_exists( $email );
	if ( $existing_id ) {
		return new WP_Error(
			'exists',
			__( 'An account with this email already exists.', 'mankai-crm' ),
			array( 'user_id' => (int) $existing_id )
		);
	}

	$first_name = sanitize_text_field( $first_name );
	$last_name  = sanitize_text_field( $last_name );
	$display    = mankai_i18n_full_name( $first_name, $last_name );
	if ( '' === $display ) {
		$local   = strstr( $email, '@', true );
		$display = $local ? $local : __( 'Client', 'mankai-crm' );
	}

	$local = strstr( $email, '@', true );
	$base  = sanitize_user( $local ? strtolower( $local ) : 'client', true );
	if ( '' === $base ) {
		$base = 'client';
	}
	$username = $base;
	$retries  = 0;
	while ( username_exists( $username ) && $retries < 25 ) {
		$username = $base . wp_rand( 100, 99999 );
		++$retries;
	}

	$password = wp_generate_password( 24 );
	$uid      = wp_create_user( $username, $password, $email );
	if ( is_wp_error( $uid ) ) {
		return $uid;
	}

	wp_update_user(
		array(
			'ID'           => (int) $uid,
			'display_name' => $display,
			'first_name'   => $first_name,
			'last_name'    => $last_name,
		)
	);

	$wp_user = new WP_User( (int) $uid );
	$wp_user->set_role( 'subscriber' );
	if ( function_exists( 'mankai_portal_client_created' ) ) {
		mankai_portal_client_created( (int) $uid, (int) ( $opts['lead_id'] ?? 0 ), (string) ( $opts['source'] ?? 'staff' ) );
	}

	if ( is_array( $opts ) && ! empty( $opts['send_notification'] ) ) {
		if ( function_exists( 'wp_send_new_user_notifications' ) ) {
			wp_send_new_user_notifications( (int) $uid, 'user' );
		} elseif ( function_exists( 'wp_new_user_notification' ) ) {
			wp_new_user_notification( (int) $uid, null, 'user' );
		}
	}

	return (int) $uid;
}

//
// ====== DATE HELPERS ======
//


/*
MOVED: mankai_portal_parse_datetime_flexible() (flexible date/datetime parser
 * for JetEngine Date / DateTime fields) now lives in shared/formatting.php —
 * it is not defined in this file. Left as a non-PHPDoc marker (A6-47) rather
 * than deleted outright.
 */
