<?php
/**
 * Person picker: a search field over a list of people, each with their avatar, name and email.
 * Typing filters the list; the arrow keys move through it, Enter picks, Esc closes, and a Clear
 * button inside the field empties it. The chosen ID goes into a hidden input the form posts.
 * The same combobox as the invoice and quote editors' client field.
 *
 * Several people at once: mankai_admin_portal_person_picker_multi_html(). Each person picked becomes a
 * pill above the field (avatar, name, a small x) with a hidden input of their own, and leaves the list.
 *
 * How a page uses it:
 *   1. Label the field with for="<id>-search" and print mankai_admin_portal_person_picker_html() under it.
 *   2. For the people, pass mankai_admin_portal_person_picker_clients() or any ID => person list.
 *   3. A page that loads the picker later by AJAX (a side panel) calls mankai_admin_portal_person_picker_enqueue()
 *      while the page itself renders; the render helper enqueues it for pages that print it directly.
 * Behaviour: assets/js/person-picker.js (listeners on the document, so pickers added later work).
 * Styles: components/person-picker.css.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The picker, escaped.
 *
 * @param array<int|string,array<string,string>> $people ID => person: name, and optionally email,
 *                                                       note (a word before the email, e.g. "Lead")
 *                                                       and seed (avatar colour; default name#ID).
 * @param array<string,string>                   $args   {
 *     The field.
 *
 *     @type string $name        Name of the hidden input the form posts. Required.
 *     @type string $id          Id of the hidden input; the search field is "<id>-search".
 *     @type string $value       The chosen ID; '' for nobody. An ID missing from $people counts as nobody.
 *     @type string $input_class The page's field class for the search field (default crm-field__input).
 *     @type string $placeholder Search field placeholder.
 *     @type string $list_label  What the list holds, for screen readers.
 *     @type string $empty       Shown when nobody matches the search.
 * }
 * @return string
 */
function mankai_admin_portal_person_picker_html( array $people, array $args ) {
	$id      = sanitize_html_class( (string) ( $args['id'] ?? '' ), 'cp-person-picker' );
	$value   = (string) ( $args['value'] ?? '' );
	$current = ( '' !== $value && isset( $people[ $value ] ) ) ? $people[ $value ] : null;

	mankai_admin_portal_person_picker_enqueue();

	$html  = '<div class="cp-person-picker" data-cp-person-picker>';
	$html .= '<input type="hidden" class="cp-person-picker__value" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) ( $args['name'] ?? '' ) ) . '" value="' . esc_attr( $current ? $value : '' ) . '" />';
	$html .= '<input type="text" class="cp-person-picker__input ' . esc_attr( (string) ( $args['input_class'] ?? 'crm-field__input' ) ) . '" id="' . esc_attr( $id . '-search' ) . '"'
		. ' role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr( $id . '-list' ) . '" autocomplete="off"'
		. ' value="' . esc_attr( $current ? mankai_admin_portal_person_picker_label( $current ) : '' ) . '"'
		. ' placeholder="' . esc_attr( (string) ( $args['placeholder'] ?? __( 'Search by name or email', 'mankai-crm' ) ) ) . '" />';
	$html .= '<button type="button" class="cp-person-picker__clear"' . ( $current ? '' : ' hidden' ) . '>' . esc_html__( 'Clear', 'mankai-crm' ) . '</button>';
	$html .= '<ul class="cp-person-picker__list" id="' . esc_attr( $id . '-list' ) . '" role="listbox" aria-label="' . esc_attr( (string) ( $args['list_label'] ?? __( 'People', 'mankai-crm' ) ) ) . '" hidden>';
	foreach ( $people as $key => $person ) {
		$html .= mankai_admin_portal_person_picker_option_html( $id, (string) $key, $person );
	}
	$html .= '<li class="cp-person-picker__empty" role="presentation" hidden>' . esc_html( (string) ( $args['empty'] ?? __( 'Nobody matches that.', 'mankai-crm' ) ) ) . '</li>';
	return $html . '</ul></div>';
}

/**
 * One person in the list: avatar (the colour they have everywhere in the CRM), name, email.
 *
 * @param string               $id     The picker's id.
 * @param string               $key    The person's ID.
 * @param array<string,string> $person Name, email, note, seed, photo, and picked (already chosen in a picker for several).
 * @return string
 */
function mankai_admin_portal_person_picker_option_html( $id, $key, array $person ) {
	$email = (string) ( $person['email'] ?? '' );
	$name  = '' !== (string) ( $person['name'] ?? '' ) ? (string) $person['name'] : $email;
	$sub   = implode( ' · ', array_filter( array( (string) ( $person['note'] ?? '' ), $email ), 'strlen' ) );

	$html  = '<li class="cp-person-picker__option" role="option" id="' . esc_attr( $id . '-opt-' . sanitize_html_class( $key ) ) . '" data-id="' . esc_attr( $key ) . '" data-label="' . esc_attr( mankai_admin_portal_person_picker_label( $person ) ) . '" aria-selected="false"' . ( ! empty( $person['picked'] ) ? ' data-picked hidden' : '' ) . '>';
	$html .= mankai_admin_portal_person_picker_avatar( $key, $person );
	$html .= '<span class="cp-person-picker__text"><span class="cp-person-picker__name">' . esc_html( $name ) . '</span>';
	if ( '' !== $sub ) {
		$html .= '<span class="cp-person-picker__email">' . esc_html( $sub ) . '</span>';
	}
	return $html . '</span></li>';
}

/**
 * A person's avatar: their photo when the list has one, else their initials in the colour they have everywhere.
 *
 * @param string               $key    The person's ID.
 * @param array<string,string> $person Name, email, seed, photo.
 * @return string Escaped markup.
 */
function mankai_admin_portal_person_picker_avatar( $key, array $person ) {
	$name = '' !== (string) ( $person['name'] ?? '' ) ? (string) $person['name'] : (string) ( $person['email'] ?? '' );
	$seed = (string) ( $person['seed'] ?? ( ctype_digit( (string) $key ) ? $name . '#' . $key : $name ) );
	return function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( $name, $seed, 'sm', 'cp-person-picker__avatar', (string) ( $person['photo'] ?? '' ) ) : '';
}

/**
 * The picker for several people: the people picked as pills (avatar, name, a small x to take them off), then the
 * search field over everyone not picked yet. Each pill posts its own hidden input, so the field posts a list.
 *
 * @param array<int|string,array<string,string>> $people ID => person: name, email, note, seed, photo.
 * @param array<string,mixed>                    $args   name (the list input's name, ending in []), id, values
 *                                                       (the IDs picked), input_class, placeholder, list_label, empty.
 * @return string Escaped markup.
 */
function mankai_admin_portal_person_picker_multi_html( array $people, array $args ) {
	$id     = sanitize_html_class( (string) ( $args['id'] ?? '' ), 'cp-person-picker' );
	$name   = (string) ( $args['name'] ?? '' );
	$values = array_map( 'strval', (array) ( $args['values'] ?? array() ) );

	mankai_admin_portal_person_picker_enqueue();

	/* translators: %s: a person's name. */
	$remove = __( 'Remove %s', 'mankai-crm' );
	$html   = '<div class="cp-person-picker cp-person-picker--multi" data-cp-person-picker data-multiple data-name="' . esc_attr( $name ) . '" data-remove-label="' . esc_attr( $remove ) . '">';
	$html  .= '<ul class="cp-person-picker__chosen" aria-label="' . esc_attr( (string) ( $args['chosen_label'] ?? __( 'Chosen', 'mankai-crm' ) ) ) . '">';
	foreach ( $values as $key ) {
		if ( isset( $people[ $key ] ) ) {
			$person = $people[ $key ];
			$label  = '' !== (string) ( $person['name'] ?? '' ) ? (string) $person['name'] : (string) ( $person['email'] ?? '' );
			$html  .= '<li class="cp-person-picker__pill" data-id="' . esc_attr( $key ) . '">' . mankai_admin_portal_person_picker_avatar( $key, $person )
				. '<span class="cp-person-picker__pill-name">' . esc_html( $label ) . '</span>'
				. '<button type="button" class="cp-person-picker__remove" aria-label="' . esc_attr( sprintf( $remove, $label ) ) . '"><span aria-hidden="true">&times;</span></button>'
				. '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $key ) . '" /></li>';
		}
	}
	$html .= '</ul>';
	$html .= '<input type="text" class="cp-person-picker__input ' . esc_attr( (string) ( $args['input_class'] ?? 'crm-field__input' ) ) . '" id="' . esc_attr( $id . '-search' ) . '"'
		. ' role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr( $id . '-list' ) . '" autocomplete="off"'
		. ' placeholder="' . esc_attr( (string) ( $args['placeholder'] ?? __( 'Search by name or email', 'mankai-crm' ) ) ) . '" />';
	$html .= '<ul class="cp-person-picker__list" id="' . esc_attr( $id . '-list' ) . '" role="listbox" aria-multiselectable="true" aria-label="' . esc_attr( (string) ( $args['list_label'] ?? __( 'People', 'mankai-crm' ) ) ) . '" hidden>';
	foreach ( $people as $key => $person ) {
		$html .= mankai_admin_portal_person_picker_option_html( $id, (string) $key, $person + array( 'picked' => in_array( (string) $key, $values, true ) ? '1' : '' ) );
	}
	$html .= '<li class="cp-person-picker__empty" role="presentation" hidden>' . esc_html( (string) ( $args['empty'] ?? __( 'Nobody matches that.', 'mankai-crm' ) ) ) . '</li>';
	return $html . '</ul></div>';
}

/**
 * How a person reads in the field once picked (and what the search matches): "Name (email)".
 *
 * @param array<string,string> $person Name, email.
 * @return string
 */
function mankai_admin_portal_person_picker_label( array $person ) {
	$name  = (string) ( $person['name'] ?? '' );
	$email = (string) ( $person['email'] ?? '' );
	if ( '' === $name || '' === $email ) {
		return '' !== $name ? $name : $email;
	}
	return $name . ' (' . $email . ')';
}

/**
 * Everyone on the Clients list who has a WordPress account (clients, and leads with an account),
 * by name. Staff and administrators are never on it: the Clients list's own rule decides
 * (mankai_admin_portal_user_excluded_from_clients_list()). Lists the newest 1,000 accounts, so the
 * panel stays light on a studio with years of clients.
 *
 * @param int $include_id A user kept on the list even when the Clients list leaves them out (the
 *                        record's client since given another role, or deleted), so the field still
 *                        shows them and saving keeps them.
 * @return array<int,array{name:string,email:string}> User ID => person.
 */
function mankai_admin_portal_person_picker_clients( $include_id = 0 ) {
	$include_id = absint( $include_id );
	if ( ! function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}

	$people = array();
	$roles  = function_exists( 'mankai_admin_portal_get_client_directory_roles' ) ? mankai_admin_portal_get_client_directory_roles() : array();
	if ( $roles && function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) ) {
		$users = get_users(
			array(
				'role__in' => $roles,
				'orderby'  => 'registered',
				'order'    => 'DESC',
				'number'   => 1000,
			)
		);
		foreach ( $users as $user ) {
			// An erased account (privacy/account.php) is never offered for new work; the one already chosen stays below.
			$erased = function_exists( 'mankai_privacy_is_placeholder_email' ) && $user instanceof WP_User && mankai_privacy_is_placeholder_email( $user->user_email );
			if ( $user instanceof WP_User && ! $erased && ! mankai_admin_portal_user_excluded_from_clients_list( $user ) ) {
				$people[ (int) $user->ID ] = mankai_admin_portal_person_picker_user( $user );
			}
		}
	}

	if ( $include_id && ! isset( $people[ $include_id ] ) ) {
		$user                  = get_userdata( $include_id );
		$people[ $include_id ] = $user instanceof WP_User ? mankai_admin_portal_person_picker_user( $user ) : array(
			/* translators: %d: WordPress user ID. */
			'name'  => sprintf( __( 'User #%d', 'mankai-crm' ), $include_id ),
			'email' => '',
		);
	}

	uasort(
		$people,
		static function ( $a, $b ) {
			return strcasecmp( $a['name'] . ' ' . $a['email'], $b['name'] . ' ' . $b['email'] );
		}
	);
	return $people;
}

/**
 * A WordPress user as a picker person: first and last name (the display name without them), email.
 *
 * @param WP_User $user User.
 * @return array{name:string,email:string}
 */
function mankai_admin_portal_person_picker_user( WP_User $user ) {
	$name = mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name );
	return array(
		'name'  => '' !== $name ? $name : (string) $user->display_name,
		'email' => sanitize_email( (string) $user->user_email ),
	);
}

/**
 * Load the picker's script (once per page).
 *
 * @return void
 */
function mankai_admin_portal_person_picker_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/person-picker.js';
	wp_enqueue_script( 'mankai-person-picker', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
