<?php
/**
 * The person's Mankai account and contact details.
 *
 * Export: the Mankai-specific profile fields (phone numbers, shipping address, studio notes about
 * the client, preferences, last sign-in) and the contact record with every address it carries.
 * WordPress's own exporter already covers the core account (login, name, email, sign-in sessions).
 *
 * Erase, which runs last of all: the Mankai profile fields and the profile photo are deleted (the
 * once-per-client testimonial reward lock stays, so a second gift card cannot be earned), the
 * contact record loses its name and addresses, and the WordPress account is made anonymous:
 * renamed, given an address that cannot receive mail, a password nobody knows and no sessions. It
 * keeps its role: the Clients list, balances and overdue totals find a client through the role, and
 * what an erased client owes is still money the studio is owed. The account is not deleted, because
 * invoices, sessions and payments the studio keeps still point at it by number; they show it as
 * "Deleted client".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'export-format.php' );
mankai_privacy_load( 'file-delete.php' );

/**
 * Mankai's profile fields on a WordPress account, with plain names.
 *
 * @return array<string,string>
 */
function mankai_privacy_user_meta_labels() {
	return array(
		'mankai_phone'                          => __( 'Phone', 'mankai-crm' ),
		'billing_phone'                         => __( 'Phone (before November 2026)', 'mankai-crm' ),
		'phone'                                 => __( 'Phone (other)', 'mankai-crm' ),
		'_mankai_portal_phone'                  => __( 'Phone (portal)', 'mankai-crm' ),
		'_mankai_portal_shipping_address'       => __( 'Shipping address', 'mankai-crm' ),
		'_mankai_portal_avatar'                 => __( 'Profile photo (file number)', 'mankai-crm' ),
		'mankai_client_notes'                   => __( 'Studio notes about the client', 'mankai-crm' ),
		'mankai_user_preferences'               => __( 'Display preferences', 'mankai-crm' ),
		'mankai_portal_push_prefs'              => __( 'Notification preferences', 'mankai-crm' ),
		'_last_login'                           => __( 'Last sign-in', 'mankai-crm' ),
		'mankai_portal_notifications_last_seen' => __( 'Notifications last seen', 'mankai-crm' ),
		'_mankai_testimonial_incentive_grant'   => __( 'Testimonial reward', 'mankai-crm' ),
		'_mankai_claim_email'                   => __( 'Email typed on a booking that was waiting for confirmation', 'mankai-crm' ),
		'mankai_area_pages'                     => __( 'Last page in each workspace', 'mankai-crm' ),
		'mankai_area_current'                   => __( 'Last workspace', 'mankai-crm' ),
	);
}

/**
 * The user meta Mankai stores about a client: the exact keys it writes and the families of keys it writes
 * under a prefix. Not the whole cp_ and _cp_ namespace: another plugin's keys that start the same way are not
 * Mankai's to erase (billing_phone, phone and _last_login are the ones other software shares; they hold the
 * person's own phone and sign-in time, which an erase must take, and the account is made anonymous anyway).
 *
 * @return array{keys:string[],prefixes:string[]}
 */
function mankai_privacy_user_meta_names() {
	return array(
		'keys'     => array(
			'mankai_phone',
			'billing_phone',
			'phone',
			'_last_login',
			'mankai_user_preferences',
			'mankai_client_notes',
			'mankai_conv_pins',
			'mankai_chrome',
			'_mankai_testimonial_incentive_grant',
			'_mankai_privacy_erased',
			'mankai_area_pages',
			'mankai_area_current',
			// The same before they carried the mankai_ prefix (a site still moving its data).
			'cp_user_preferences',
			'cp_client_notes',
			'cp_conv_pins',
			'cp_mankai_chrome',
			'_mk_testimonial_incentive_grant',
			'_cp_privacy_erased',
		),
		'prefixes' => array(
			'mankai_portal_',
			'_mankai_portal_',
			'mankai_minibrain_',
			'_mankai_minibrain_',
			// The same before they carried the mankai_ prefix (a site still moving its data).
			'cp_portal_',
			'_cp_portal_',
			'cp_minibrain_',
			'_cp_minibrain_',
			'mankai_login_code',
			'cp_login_code',
			'_mankai_claim',
			// Whether the person has seen the note on the move to email Looks.
			'mankai_email_looks_',
		),
	);
}

/**
 * Whether a user meta key is one Mankai stores about a client.
 *
 * @param string $key Meta key.
 * @return bool
 */
function mankai_privacy_is_mankai_user_meta( $key ) {
	$key   = (string) $key;
	$names = mankai_privacy_user_meta_names();
	if ( in_array( $key, $names['keys'], true ) ) {
		return true;
	}
	foreach ( $names['prefixes'] as $prefix ) {
		if ( 0 === strpos( $key, $prefix ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The export item for the WordPress account's Mankai fields.
 *
 * @param int $user_id Account id.
 * @return array<string,mixed>|null Null when there is nothing to show.
 */
function mankai_privacy_account_item( $user_id ) {
	$rows = array();
	foreach ( mankai_privacy_user_meta_labels() as $key => $label ) {
		$value = mankai_privacy_flatten_value( get_user_meta( $user_id, $key, true ) );
		if ( '' !== $value ) {
			$rows[] = array(
				'name'  => $label,
				'value' => $value,
			);
		}
	}
	if ( ! $rows ) {
		return null;
	}
	return array(
		'group_id'    => 'mankai-account',
		'group_label' => __( 'Mankai account', 'mankai-crm' ),
		'item_id'     => 'mankai-account-' . $user_id,
		'data'        => $rows,
	);
}

/**
 * Every address a contact carries.
 *
 * @param int $contact_id Contact id.
 * @return string[]
 */
function mankai_privacy_contact_emails( $contact_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT email FROM %i WHERE contact_id = %d ORDER BY is_primary DESC, id ASC', mankai_contact_emails_table(), $contact_id ) ) );
}

/**
 * The export items for the person's contact records.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return array<int,array<string,mixed>>
 */
function mankai_privacy_contact_items( array $subject ) {
	global $wpdb;
	$items = array();
	foreach ( $subject['contact_ids'] as $contact_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', mankai_contacts_table(), $contact_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			continue;
		}
		$rows   = mankai_privacy_row_rows(
			$row,
			array(
				'display_name'  => __( 'Name', 'mankai-crm' ),
				'primary_email' => __( 'Primary email', 'mankai-crm' ),
				'wp_user_id'    => __( 'Account number', 'mankai-crm' ),
				'created_at'    => __( 'Added', 'mankai-crm' ),
			),
			array( 'created_at' => true )
		);
		$others = mankai_privacy_contact_emails( (int) $contact_id );
		if ( $others ) {
			$rows[] = array(
				'name'  => __( 'Email addresses', 'mankai-crm' ),
				'value' => implode( ', ', $others ),
			);
		}
		$items[] = array(
			'group_id'    => 'mankai-contact',
			'group_label' => __( 'Mankai contact record', 'mankai-crm' ),
			'item_id'     => 'mankai-contact-' . (int) $contact_id,
			'data'        => $rows,
		);
	}
	return $items;
}

/**
 * The account and contact export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything fits on the first.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_account( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	$items   = array();
	if ( $subject['user_id'] ) {
		$item = mankai_privacy_account_item( $subject['user_id'] );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'data' => array_merge( $items, mankai_privacy_contact_items( $subject ) ),
		'done' => true,
	);
}

/**
 * Takes the name and the addresses off the contact records.
 *
 * @param int[] $contact_ids Contact ids.
 * @return void
 */
function mankai_privacy_anonymise_contacts( array $contact_ids ) {
	global $wpdb;
	if ( ! $contact_ids ) {
		return;
	}
	$in = implode( ', ', array_fill( 0, count( $contact_ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in is a list of %d.
	$wpdb->query( $wpdb->prepare( "UPDATE %i SET display_name = %s, primary_email = '', primary_email_hash = '', lead_id = 0, updated_at = %s WHERE id IN ({$in})", array_merge( array( mankai_contacts_table(), mankai_privacy_placeholder_name(), gmdate( 'Y-m-d H:i:s' ) ), $contact_ids ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in is a list of %d.
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE contact_id IN ({$in})", array_merge( array( mankai_contact_emails_table() ), $contact_ids ) ) );
}

/**
 * Deletes the profile photo when it is the person's own upload.
 *
 * @param int $user_id Account id.
 * @return bool Whether a file was deleted.
 */
function mankai_privacy_delete_avatar( $user_id ) {
	$attachment_id = absint( get_user_meta( $user_id, '_mankai_portal_avatar', true ) );
	if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
		return false;
	}
	$post  = get_post( $attachment_id );
	$owner = absint( get_post_meta( $attachment_id, '_mankai_private_media_owner', true ) );
	if ( ( ! $post || (int) $post->post_author !== $user_id ) && $owner !== $user_id ) {
		return false;
	}
	mankai_privacy_delete_upload( $attachment_id );
	return true;
}

/**
 * The Mankai keys on a WordPress account that an erase leaves in place.
 *
 * Both are the studio's bookkeeping, not facts about the person. The once-per-client testimonial
 * reward lock holds only the number of the review that earned the gift card; while it is there, a
 * client who can still sign in (because the account could not be made anonymous) cannot earn a
 * second card. The erase marker records that the erase ran, so a second run does not lose it. No
 * other Mankai user key guards money or blocks a duplicate: the rest are contact details, notes,
 * preferences, sign-in codes and display throttles.
 *
 * @return string[]
 */
function mankai_privacy_kept_user_meta() {
	return array( '_mankai_testimonial_incentive_grant', mankai_privacy_erased_key() );
}

/**
 * Deletes every Mankai field stored on the account, except the keys the studio's books depend on.
 *
 * The keys kept (mankai_privacy_kept_user_meta()) are never touched, so no path through the erase, a
 * refused rename included, leaves a live account without them.
 *
 * @param int $user_id Account id.
 * @return void
 */
function mankai_privacy_delete_user_meta( $user_id ) {
	$kept = mankai_privacy_kept_user_meta();
	foreach ( array_keys( (array) get_user_meta( $user_id ) ) as $key ) {
		if ( mankai_privacy_is_mankai_user_meta( $key ) && ! in_array( $key, $kept, true ) ) {
			delete_user_meta( $user_id, $key );
		}
	}
}

/**
 * Makes the WordPress account anonymous and signs it out. Its role is left alone, so it stays in the
 * Clients list with what it owes.
 *
 * @param int $user_id Account id.
 * @return bool Whether the account was changed.
 */
function mankai_privacy_anonymise_user( $user_id ) {
	global $wpdb;
	$slug = 'deleted-client-' . $user_id;
	// WordPress would mail the old address to say it changed; the person asked to be forgotten, not mailed.
	add_filter( 'send_email_change_email', '__return_false' );
	add_filter( 'send_password_change_email', '__return_false' );
	$result = wp_update_user(
		array(
			'ID'            => $user_id,
			'user_email'    => mankai_privacy_placeholder_email( $user_id ),
			'display_name'  => mankai_privacy_placeholder_name(),
			'nickname'      => mankai_privacy_placeholder_name(),
			'first_name'    => '',
			'last_name'     => '',
			'description'   => '',
			'user_url'      => '',
			'user_nicename' => $slug,
			'user_pass'     => wp_generate_password( 40, true, true ),
		)
	);
	remove_filter( 'send_email_change_email', '__return_false' );
	remove_filter( 'send_password_change_email', '__return_false' );
	if ( is_wp_error( $result ) ) {
		return false;
	}
	// The login name is usually the start of the email address, so it goes too. wp_update_user() cannot change it.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a core table; no API changes a login name.
	$wpdb->update( $wpdb->users, array( 'user_login' => $slug ), array( 'ID' => $user_id ) );
	clean_user_cache( $user_id );
	WP_Session_Tokens::get_instance( $user_id )->destroy_all();
	if ( class_exists( 'WP_Application_Passwords' ) ) {
		WP_Application_Passwords::delete_all_application_passwords( $user_id );
	}
	update_user_meta( $user_id, mankai_privacy_erased_key(), gmdate( 'Y-m-d H:i:s' ) );
	return true;
}

/**
 * The account and contact erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything is done on the first.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_account( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$messages = array();
	$removed  = false;
	$retained = false;
	if ( $subject['contact_ids'] ) {
		mankai_privacy_anonymise_contacts( $subject['contact_ids'] );
		$removed    = true;
		$messages[] = __( 'The contact record lost its name and email addresses.', 'mankai-crm' );
	}
	if ( $subject['user_id'] ) {
		$was_held = mankai_portal_user_is_unconfirmed_placeholder( $subject['user_id'] );
		mankai_privacy_delete_avatar( $subject['user_id'] );
		mankai_privacy_delete_user_meta( $subject['user_id'] );
		if ( $was_held ) {
			// Still a placeholder, with nothing of the guest or the client in it: not listed, not signed in, not mailed, and the booking's records still point at it.
			update_user_meta( $subject['user_id'], '_mankai_claim', array( 'status' => 'erased' ) );
		}
		if ( mankai_privacy_anonymise_user( $subject['user_id'] ) ) {
			$removed    = true;
			$messages[] = __( 'The WordPress account was made anonymous and signed out everywhere. It was not deleted, because the invoices, sessions and payments the studio keeps still point to it; they show it as "Deleted client", and it stays in the Clients list so what it owes is still visible.', 'mankai-crm' );
		} else {
			$retained   = true;
			$messages[] = __( 'The WordPress account could not be made anonymous. Change or remove it in Users.', 'mankai-crm' );
		}
	}
	return mankai_privacy_erase_result( $removed, $retained, $messages, true );
}
