<?php
/**
 * The client account edit screen's pieces: what mankai_admin_portal_render_user_edit_screen() (users-page.php) reads
 * and prints, in order: the account's values, the notices a redirect left, the form (the identity card, then the
 * Account, Name, Contact info, About, Internal notes and Password sections), the detached photo remove form and the
 * screen's script. Also mankai_ue_field_open(), the labeled wrapper each of the screen's fields opens.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo a labeled field wrapper open tag.
 *
 * @param string $field_id The field's input ID, for the label.
 * @param string $label    The label text.
 * @param bool   $full     Whether the field spans the whole row.
 * @param string $hint     A hint under the label, or '' for none.
 */
function mankai_ue_field_open( $field_id, $label, $full = false, $hint = '' ) {
	echo '<div class="cp-pe-field' . ( $full ? ' cp-pe-field--full' : '' ) . '">';
	echo '<label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label>';
	if ( '' !== $hint ) {
		echo '<span class="cp-pe-field__hint">' . esc_html( $hint ) . '</span>';
	}
}

/**
 * The account's values the screen shows and links: its name fields, notes, email, website and login, the profile,
 * list, save and edit screen URLs, the display name choices (as wp-admin's user-edit.php offers them), the roles,
 * the photo and password reset nonces, whether it has its own photo, whether it renders in a workspace pane, and
 * its wp-admin edit link.
 *
 * @param int     $user_id WordPress user ID.
 * @param WP_User $user    The user.
 * @return array<string, mixed>
 */
function mankai_admin_portal_user_edit_screen_data( $user_id, $user ) {
	$first_name     = (string) get_user_meta( $user_id, 'first_name', true );
	$last_name      = (string) get_user_meta( $user_id, 'last_name', true );
	$nickname       = (string) get_user_meta( $user_id, 'nickname', true );
	$description    = (string) get_user_meta( $user_id, 'description', true );
	$billing_phone  = mankai_portal_user_phone( $user_id );
	$internal_notes = get_user_meta( $user_id, 'mankai_user_preferences', true );
	$internal_notes = is_string( $internal_notes ) ? $internal_notes : '';
	$display_name   = (string) $user->display_name;
	$user_email     = (string) $user->user_email;
	$user_url       = (string) $user->user_url;
	$user_login     = (string) $user->user_login;

	$profile_url     = mankai_admin_portal_url( 'users', array( 'cp_user_id' => $user_id ) );
	$list_url        = mankai_admin_portal_url( 'users' );
	$save_url        = admin_url( 'admin-post.php' );
	$edit_screen_url = mankai_admin_portal_url( 'users', array( 'cp_edit_user' => $user_id ) );

	// Display-name option candidates (mirrors wp-admin user-edit.php).
	$dn_candidates                = array();
	$dn_candidates[ $user_login ] = $user_login;
	if ( '' !== $nickname ) {
		$dn_candidates[ $nickname ] = $nickname; }
	if ( '' !== $first_name ) {
		$dn_candidates[ $first_name ] = $first_name; }
	if ( '' !== $last_name ) {
		$dn_candidates[ $last_name ] = $last_name; }
	if ( '' !== $first_name && '' !== $last_name ) {
		$dn_candidates[ $first_name . ' ' . $last_name ] = $first_name . ' ' . $last_name;
		$dn_candidates[ $last_name . ' ' . $first_name ] = $last_name . ' ' . $first_name;
	}
	if ( '' !== $display_name ) {
		$dn_candidates[ $display_name ] = $display_name; }

	// Roles list - build from wp_roles() so it works on the frontend portal (get_editable_roles() is admin-only).
	$editable_roles = mankai_portal_get_editable_roles_safe();
	$current_roles  = (array) $user->roles;
	$current_role   = $current_roles ? (string) reset( $current_roles ) : '';

	$avatar_nonce      = wp_create_nonce( 'mankai_portal_user_avatar' );
	$pw_reset_nonce    = wp_create_nonce( 'mankai_portal_send_password_reset' );
	$avatar_url        = function_exists( 'mankai_portal_get_user_profile_picture_url' )
		? (string) mankai_portal_get_user_profile_picture_url( $user_id )
		: '';
	$has_custom_avatar = '' !== $avatar_url;

	$mankai_ue_is_embed = function_exists( 'mankai_workspace_is_embed' ) && mankai_workspace_is_embed();

	$wp_edit_url = get_edit_user_link( $user_id );

	return array(
		'first_name'        => $first_name,
		'last_name'         => $last_name,
		'nickname'          => $nickname,
		'description'       => $description,
		'billing_phone'     => $billing_phone,
		'internal_notes'    => $internal_notes,
		'display_name'      => $display_name,
		'user_email'        => $user_email,
		'user_url'          => $user_url,
		'user_login'        => $user_login,
		'profile_url'       => $profile_url,
		'list_url'          => $list_url,
		'save_url'          => $save_url,
		'edit_screen_url'   => $edit_screen_url,
		'dn_candidates'     => $dn_candidates,
		'editable_roles'    => $editable_roles,
		'current_role'      => $current_role,
		'avatar_nonce'      => $avatar_nonce,
		'pw_reset_nonce'    => $pw_reset_nonce,
		'has_custom_avatar' => $has_custom_avatar,
		'cp_ue_is_embed'    => $mankai_ue_is_embed,
		'wp_edit_url'       => $wp_edit_url,
	);
}

/**
 * Prints the notices a redirect left in the URL: account saved, photo removed, and the save error (email in use,
 * invalid email, or anything else).
 */
function mankai_admin_portal_user_edit_render_notices() {
	if ( isset( $_GET['cp_user_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.
		echo '<div class="notice notice-success is-dismissible cp-ue-notice"><p>' . esc_html__( 'Account saved.', 'mankai-crm' ) . '</p></div>';
	}
	if ( isset( $_GET['cp_user_avatar_removed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.
		echo '<div class="notice notice-success is-dismissible cp-ue-notice"><p>' . esc_html__( 'Profile photo removed.', 'mankai-crm' ) . '</p></div>';
	}
	if ( isset( $_GET['cp_user_save_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.
		$err_code = sanitize_key( (string) wp_unslash( $_GET['cp_user_save_error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.
		$err_msg  = 'email_exists' === $err_code
			? __( 'That email address is already in use by another account.', 'mankai-crm' )
			: ( 'invalid_email' === $err_code ? __( 'Please enter a valid email address.', 'mankai-crm' ) : __( 'Could not save the account. Please review the fields and try again.', 'mankai-crm' ) );
		echo '<div class="notice notice-error is-dismissible cp-ue-notice"><p>' . esc_html( $err_msg ) . '</p></div>';
	}
}

/**
 * Prints the edit form: its nonce and hidden fields, the identity card, then the Account, Name, Contact info, About,
 * Internal notes and Password sections.
 *
 * @param int                  $user_id WordPress user ID.
 * @param array<string, mixed> $edit    mankai_admin_portal_user_edit_screen_data() for the user.
 */
function mankai_admin_portal_user_edit_render_form( $user_id, array $edit ) {
	$save_url        = $edit['save_url'];
	$edit_screen_url = $edit['edit_screen_url'];

	echo '<form id="cp-ue-portal-edit-form" method="post" action="' . esc_url( $save_url ) . '" class="cp-pe-edit-main-form">';
	wp_nonce_field( 'mankai_portal_user_edit_save', 'cp_portal_user_edit_nonce' );
	echo '<input type="hidden" name="action" value="mankai_portal_save_user_edit" />';
	echo '<input type="hidden" name="cp_user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<input type="hidden" name="cp_mkportal_return_url" value="' . esc_attr( $edit_screen_url ) . '" />';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Edit user', 'mankai-crm' ) . '</h1>';

	mankai_admin_portal_user_edit_render_headcard( $user_id, $edit );

	echo '<div class="cp-entity-split"><div class="cp-entity-split__main"><div class="cp-pe-edit-stack cp-pe-edit-acc-stack">';

	mankai_admin_portal_user_edit_render_account_section( $user_id, $edit );
	mankai_admin_portal_user_edit_render_name_section( $edit );
	mankai_admin_portal_user_edit_render_contact_section( $edit['billing_phone'], $edit['user_url'] );
	mankai_admin_portal_user_edit_render_about_section( $edit['description'] );
	mankai_admin_portal_user_edit_render_notes_section( $edit['internal_notes'] );
	mankai_admin_portal_user_edit_render_password_section();

	echo '</div></div>'; // /.cp-pe-edit-stack /.cp-entity-split__main
	echo '</div>'; // /.cp-entity-split
	echo '</form>';
}

/**
 * Prints the identity card: the avatar, the name, email and role, and the Change photo and Remove buttons (Remove
 * shows only with the account's own photo, and submits the detached remove form).
 *
 * @param int                  $user_id WordPress user ID.
 * @param array<string, mixed> $edit    The account's values.
 */
function mankai_admin_portal_user_edit_render_headcard( $user_id, array $edit ) {
	$current_role      = $edit['current_role'];
	$editable_roles    = $edit['editable_roles'];
	$display_name      = $edit['display_name'];
	$user_login        = $edit['user_login'];
	$user_email        = $edit['user_email'];
	$avatar_nonce      = $edit['avatar_nonce'];
	$has_custom_avatar = $edit['has_custom_avatar'];

	// ════ Header card: avatar + identity + key facts (replaces the bottom aside) ════
	$ro_role_summary = $current_role && isset( $editable_roles[ $current_role ] ) ? translate_user_role( $editable_roles[ $current_role ]['name'] ) : ( $current_role ? $current_role : __( 'None', 'mankai-crm' ) );

	echo '<div class="cp-ue-headcard">';

	echo '<div class="cp-ue-headcard__avatar cp-ue-avatar-block">';
	echo '<div class="cp-ue-avatar-block__ring" id="cp-ue-avatar-preview">';
	echo function_exists( 'mankai_ui_person_avatar' )
		? mankai_ui_person_avatar( $user_id, $display_name ? $display_name : $user_login, 'xl' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html().
		: '';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-ue-headcard__main">';
	echo '<div class="cp-ue-headcard__identity">';
	echo '<p class="cp-ue-headcard__name">' . esc_html( $display_name ? $display_name : $user_login ) . '</p>';
	echo '<p class="cp-ue-headcard__email">' . esc_html( $user_email ) . '</p>';
	echo '<ul class="cp-ue-headcard__facts">';
	echo '<li><span class="cp-ue-headcard__fact-k">' . esc_html__( 'Role', 'mankai-crm' ) . '</span><span class="cp-ue-headcard__fact-v">' . esc_html( $ro_role_summary ) . '</span></li>';
	echo '</ul>';
	echo '</div>';

	echo '<div class="cp-ue-headcard__actions">';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-ue-avatar-block__pick cp-ue-headcard__action" data-cp-user-id="' . esc_attr( (string) $user_id ) . '" data-cp-nonce="' . esc_attr( $avatar_nonce ) . '">';
	echo '<span class="dashicons dashicons-camera" aria-hidden="true"></span> ' . esc_html__( 'Change photo', 'mankai-crm' );
	echo '</button>';
	echo '<div class="cp-ue-avatar-block__remove-wrap cp-ue-headcard__action" id="cp-ue-avatar-remove-wrap"' . ( $has_custom_avatar ? '' : ' hidden' ) . '>';
	echo '<button type="submit" form="cp-ue-avatar-remove-form" class="crm-btn crm-btn--ghost crm-btn--sm cp-ue-avatar-block__remove">' . esc_html__( 'Remove', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div>';
	echo '</div>';

	echo '</div>'; // /.cp-ue-headcard
}

/**
 * Prints the Account section: the username (read-only), the email, and the role (a choice, or read-only on your own
 * account or with no roles to offer).
 *
 * @param int                  $user_id WordPress user ID.
 * @param array<string, mixed> $edit    The account's values.
 */
function mankai_admin_portal_user_edit_render_account_section( $user_id, array $edit ) {
	$user_login     = $edit['user_login'];
	$user_email     = $edit['user_email'];
	$editable_roles = $edit['editable_roles'];
	$current_role   = $edit['current_role'];

	// ════ Account ════
	echo '<section class="cp-sv-section cp-pe-edit-section" role="region" aria-labelledby="cp-ue-heading-account">';
	echo '<h2 id="cp-ue-heading-account" class="cp-sv-section__title">' . esc_html__( 'Account', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<p class="cp-form-section__desc">' . esc_html__( 'Login identity, email address, and role for this person’s account.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-pe-field-grid">';

	mankai_ue_field_open( 'cp-ue-login', __( 'Username', 'mankai-crm' ), true );
	echo '<input type="text" id="cp-ue-login" value="' . esc_attr( $user_login ) . '" disabled readonly />';
	echo '<span class="cp-pe-field__hint">' . esc_html__( 'Usernames cannot be changed.', 'mankai-crm' ) . '</span>';
	echo '</div>';

	mankai_ue_field_open( 'cp-ue-email', __( 'Email', 'mankai-crm' ) );
	echo '<input type="email" id="cp-ue-email" name="cp_user_email" value="' . esc_attr( $user_email ) . '" placeholder="' . esc_attr__( 'name@example.com', 'mankai-crm' ) . '" autocomplete="email" required />';
	echo '</div>';

	if ( ! empty( $editable_roles ) && get_current_user_id() !== $user_id ) {
		mankai_ue_field_open( 'cp-ue-role', __( 'Role', 'mankai-crm' ) );
		echo '<select id="cp-ue-role" name="cp_user_role" class="cp-pe-field__input">';
		foreach ( $editable_roles as $role_slug => $role_info ) {
			$role_name = translate_user_role( $role_info['name'] );
			echo '<option value="' . esc_attr( $role_slug ) . '"' . selected( $current_role, $role_slug, false ) . '>' . esc_html( $role_name ) . '</option>';
		}
		echo '</select></div>';
	} else {
		mankai_ue_field_open( 'cp-ue-role-ro', __( 'Role', 'mankai-crm' ) );
		$ro_role_label = $current_role && isset( $editable_roles[ $current_role ] ) ? translate_user_role( $editable_roles[ $current_role ]['name'] ) : ( $current_role ? $current_role : __( 'None', 'mankai-crm' ) );
		echo '<input type="text" id="cp-ue-role-ro" value="' . esc_attr( $ro_role_label ) . '" disabled readonly />';
		echo '<span class="cp-pe-field__hint">' . esc_html__( 'You cannot change your own role.', 'mankai-crm' ) . '</span>';
		echo '</div>';
	}

	mankai_admin_portal_user_edit_render_language_field( $user_id );

	echo '</div></div></section>';
}

/**
 * Prints the Language field: the language this person's emails, documents and portal are in, or the studio's default.
 *
 * @param int $user_id WordPress user ID.
 */
function mankai_admin_portal_user_edit_render_language_field( $user_id ) {
	mankai_ue_field_open( 'cp-ue-language', __( 'Language', 'mankai-crm' ), false, __( 'Emails, documents and the client portal for this person.', 'mankai-crm' ) );
	echo '<select id="cp-ue-language" name="cp_user_language" class="cp-pe-field__input">' . mankai_i18n_client_language_options_html( $user_id ) . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_i18n_client_language_options_html().
	echo '</div>';
}

/**
 * Prints the Name section: first name, last name, nickname and how the name shows publicly.
 *
 * @param array<string, mixed> $edit The account's values.
 */
function mankai_admin_portal_user_edit_render_name_section( array $edit ) {
	$first_name    = $edit['first_name'];
	$last_name     = $edit['last_name'];
	$nickname      = $edit['nickname'];
	$dn_candidates = $edit['dn_candidates'];
	$display_name  = $edit['display_name'];

	// ════ Name ════
	echo '<section class="cp-sv-section cp-pe-edit-section" role="region" aria-labelledby="cp-ue-heading-name">';
	echo '<h2 id="cp-ue-heading-name" class="cp-sv-section__title">' . esc_html__( 'Name', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<p class="cp-form-section__desc">' . esc_html__( 'How this person’s name appears across the CRM and in client-facing communication.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-pe-field-grid">';

	mankai_ue_field_open( 'cp-ue-first', __( 'First name', 'mankai-crm' ) );
	echo '<input type="text" id="cp-ue-first" name="cp_user_first_name" value="' . esc_attr( $first_name ) . '" placeholder="' . esc_attr__( 'First name', 'mankai-crm' ) . '" autocomplete="given-name" />';
	echo '</div>';

	mankai_ue_field_open( 'cp-ue-last', __( 'Last name', 'mankai-crm' ) );
	echo '<input type="text" id="cp-ue-last" name="cp_user_last_name" value="' . esc_attr( $last_name ) . '" placeholder="' . esc_attr__( 'Last name', 'mankai-crm' ) . '" autocomplete="family-name" />';
	echo '</div>';

	mankai_ue_field_open( 'cp-ue-nickname', __( 'Nickname', 'mankai-crm' ) );
	echo '<input type="text" id="cp-ue-nickname" name="cp_user_nickname" value="' . esc_attr( $nickname ) . '" placeholder="' . esc_attr__( 'Nickname (defaults to username)', 'mankai-crm' ) . '" autocomplete="nickname" />';
	echo '</div>';

	mankai_ue_field_open( 'cp-ue-display', __( 'Display name publicly as', 'mankai-crm' ) );
	echo '<select id="cp-ue-display" name="cp_user_display_name" class="cp-pe-field__input">';
	foreach ( $dn_candidates as $dn_val => $dn_lbl ) {
		if ( '' === trim( (string) $dn_val ) ) {
			continue; }
		echo '<option value="' . esc_attr( $dn_val ) . '"' . selected( $display_name, $dn_val, false ) . '>' . esc_html( $dn_lbl ) . '</option>';
	}
	echo '</select></div>';

	echo '</div></div></section>';
}

/**
 * Prints the Contact info section: phone and website.
 *
 * @param string $billing_phone The phone number.
 * @param string $user_url      The website.
 */
function mankai_admin_portal_user_edit_render_contact_section( $billing_phone, $user_url ) {
	// ════ Contact ════
	echo '<section class="cp-sv-section cp-pe-edit-section" role="region" aria-labelledby="cp-ue-heading-contact">';
	echo '<h2 id="cp-ue-heading-contact" class="cp-sv-section__title">' . esc_html__( 'Contact info', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<p class="cp-form-section__desc">' . esc_html__( 'Phone and website used when you reach out or share their profile.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-pe-field-grid">';

	mankai_ue_field_open( 'cp-ue-phone', __( 'Phone', 'mankai-crm' ) );
	echo '<input type="text" id="cp-ue-phone" name="cp_user_billing_phone" value="' . esc_attr( $billing_phone ) . '" placeholder="' . esc_attr__( 'e.g. (555) 123-4567', 'mankai-crm' ) . '" autocomplete="tel" inputmode="tel" />';
	echo '</div>';

	mankai_ue_field_open( 'cp-ue-url', __( 'Website', 'mankai-crm' ) );
	echo '<input type="url" id="cp-ue-url" name="cp_user_url" value="' . esc_attr( $user_url ) . '" placeholder="' . esc_attr__( 'https://example.com', 'mankai-crm' ) . '" autocomplete="url" />';
	echo '</div>';

	echo '</div></div></section>';
}

/**
 * Prints the About section: the biographical info.
 *
 * @param string $description The bio.
 */
function mankai_admin_portal_user_edit_render_about_section( $description ) {
	// ════ About ════
	echo '<section class="cp-sv-section cp-pe-edit-section" role="region" aria-labelledby="cp-ue-heading-about">';
	echo '<h2 id="cp-ue-heading-about" class="cp-sv-section__title">' . esc_html__( 'About', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<p class="cp-form-section__desc">' . esc_html__( 'Optional bio shown where this person’s public-facing profile is used.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-pe-field-grid">';
	mankai_ue_field_open( 'cp-ue-desc', __( 'Biographical info', 'mankai-crm' ), true );
	echo '<textarea id="cp-ue-desc" name="cp_user_description" rows="4" placeholder="' . esc_attr__( 'Share a short bio about this person (optional).', 'mankai-crm' ) . '">' . esc_textarea( $description ) . '</textarea>';
	echo '</div>';
	echo '</div></div></section>';
}

/**
 * Prints the Internal notes section: private staff notes, never shown to the client.
 *
 * @param string $internal_notes The notes.
 */
function mankai_admin_portal_user_edit_render_notes_section( $internal_notes ) {
	// ════ Internal notes (CRM) ════
	echo '<section class="cp-sv-section cp-pe-edit-section" role="region" aria-labelledby="cp-ue-heading-notes">';
	echo '<h2 id="cp-ue-heading-notes" class="cp-sv-section__title">' . esc_html__( 'Internal notes', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<p class="cp-form-section__desc">' . esc_html__( 'Private staff notes. Never shown to the client.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-pe-field-grid">';
	mankai_ue_field_open( 'cp-ue-notes', __( 'Private notes (staff only)', 'mankai-crm' ), true );
	echo '<textarea id="cp-ue-notes" name="cp_user_internal_notes" rows="4" placeholder="' . esc_attr__( 'Private notes about this person…', 'mankai-crm' ) . '">' . esc_textarea( $internal_notes ) . '</textarea>';
	echo '</div>';
	echo '</div></div></section>';
}

/**
 * Prints the Password section: a new password set in person, with its warning.
 */
function mankai_admin_portal_user_edit_render_password_section() {
	// ════ Password (last resort) ════
	echo '<section class="cp-sv-section cp-pe-edit-section cp-ue-pw-section" role="region" aria-labelledby="cp-ue-heading-pw">';
	echo '<h2 id="cp-ue-heading-pw" class="cp-sv-section__title">' . esc_html__( 'Password', 'mankai-crm' ) . '</h2>';
	echo '<div class="cp-sv-section__body">';
	echo '<div class="cp-pe-field-grid">';
	mankai_ue_field_open( 'cp-ue-pw', __( 'New password (in person)', 'mankai-crm' ), true );
	echo '<input type="password" id="cp-ue-pw" name="cp_user_new_password" value="" autocomplete="new-password" placeholder="' . esc_attr__( 'Leave blank to keep current', 'mankai-crm' ) . '" />';
	echo '<span class="cp-ue-pw-warn-desc">' . esc_html__( 'In person only (studio). Prefer Actions → Send password reset. If you set one here, hand it over securely. Email and phone are not safe, and a mistyped password can lock them out.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '</div></div></section>';
}

/**
 * Prints the photo remove form, detached from the edit form: the identity card's Remove button submits it.
 *
 * @param int    $user_id         WordPress user ID.
 * @param string $avatar_nonce    The mankai_portal_user_avatar nonce.
 * @param string $edit_screen_url The edit screen, where the removal returns to.
 */
function mankai_admin_portal_user_edit_render_avatar_remove_form( $user_id, $avatar_nonce, $edit_screen_url ) {
	echo '<form id="cp-ue-avatar-remove-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cp-ue-avatar-block__form cp-ue-avatar-block__form--detached" hidden aria-hidden="true" data-cp-confirm="' . esc_attr__( 'Remove this profile photo?', 'mankai-crm' ) . '" data-cp-confirm-title="' . esc_attr__( 'Remove photo', 'mankai-crm' ) . '" data-cp-confirm-ok="' . esc_attr__( 'Remove', 'mankai-crm' ) . '" data-cp-confirm-danger="1">';
	echo '<input type="hidden" name="action" value="mankai_portal_user_avatar_remove" />';
	echo '<input type="hidden" name="cp_portal_user_avatar_nonce" value="' . esc_attr( $avatar_nonce ) . '" />';
	echo '<input type="hidden" name="cp_user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<input type="hidden" name="cp_mkportal_return_url" value="' . esc_attr( $edit_screen_url ) . '" />';
	echo '</form>';
}

/**
 * Prints the screen's script with its AJAX URL and strings, except in a workspace pane.
 *
 * @param bool $mankai_ue_is_embed Whether the screen renders in a workspace pane.
 */
function mankai_admin_portal_user_edit_print_script( $mankai_ue_is_embed ) {
	// Workspace embeds use single delegated copies in cp-workspace.js.
	if ( ! $mankai_ue_is_embed ) {
		wp_enqueue_media(); // The profile-photo picker opens the media modal.
		mankai_portal_print_script_file(
			'mankai-user-edit',
			'assets/js/user-edit.js',
			array(
				'mankaiUserEdit' => array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'i18n'    => array(
						'done'              => __( 'Done', 'mankai-crm' ),
						'error'             => __( 'Error', 'mankai-crm' ),
						'selectPhoto'       => __( 'Select profile photo', 'mankai-crm' ),
						'usePhoto'          => __( 'Use photo', 'mankai-crm' ),
						'photoUpdated'      => __( 'Profile photo updated.', 'mankai-crm' ),
						'photoFailed'       => __( 'Could not save profile photo.', 'mankai-crm' ),
						'requestFailed'     => __( 'Request failed. Please try again.', 'mankai-crm' ),
						'pickerUnavailable' => __( 'Media picker is not available. Please refresh and try again.', 'mankai-crm' ),
						'resetConfirmTitle' => __( 'Password reset', 'mankai-crm' ),
						'resetConfirm'      => __( 'Send a password reset email to this person?', 'mankai-crm' ),
						'resetConfirmOk'    => __( 'Send email', 'mankai-crm' ),
						'resetSent'         => __( 'Password reset email sent.', 'mankai-crm' ),
						'resetFailed'       => __( 'Could not send reset email.', 'mankai-crm' ),
					),
				),
			)
		);
	}
}
