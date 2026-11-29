<?php
/**
 * Resource `email-looks` (registered by src/features/email-studio/looks.php): the Looks for the editor's Styles card
 * and the Look page, creating, renaming and deleting the studio's own Looks, and saving the Brand the Look page shows.
 *
 * Staff only, through the app's doors (their nonce, then staff). Creating, renaming and deleting a Look also need
 * studio-email editing to be on: it is on in the free plugin (decisions 43 and 57: editing studio emails is free), and
 * a site can turn it off with the filter `mankai_email_studio_editing_allowed`. A studio email always uses the studio's
 * Look; a campaign may pick another (decision 21).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/features/email-studio/looks-migrate.php';

/**
 * Who may read the Looks and save the Brand: staff.
 *
 * @param array<string,mixed> $args Operation arguments.
 * @return bool
 */
function mankai_app_email_looks_may_read( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Who may create, rename and delete a Look: staff, while studio-email editing is on.
 *
 * @param array<string,mixed> $args Operation arguments.
 * @return bool
 */
function mankai_app_email_looks_may_edit( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_app_email_looks_editing_on();
}

/**
 * Whether studio-email editing is on: on by default in the free plugin (decisions 43 and 57).
 *
 * @return bool
 */
function mankai_app_email_looks_editing_on() {
	/**
	 * Whether the studio may change its studio emails' designs, templates and Looks.
	 *
	 * @param bool $allowed True by default; return false to keep the studio's email designs as they are.
	 */
	return true === apply_filters( 'mankai_email_studio_editing_allowed', true );
}

/**
 * One Look as the screens draw it.
 *
 * @param string              $id   Look id.
 * @param array<string,mixed> $look The Look.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_row( $id, array $look ) {
	return array(
		'id'       => (string) $id,
		'name'     => (string) $look['name'],
		'about'    => (string) $look['about'],
		'built_in' => ! empty( $look['built_in'] ),
		'tokens'   => $look['tokens'],
		'hero'     => (string) $look['hero'],
	);
}

/**
 * `list`: every Look, the studio's, whether Looks may be changed, the Brand and the one-time note.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_list( array $args ) {
	unset( $args );
	$rows = array();
	foreach ( mankai_email_looks() as $id => $look ) {
		$rows[] = mankai_app_email_looks_row( $id, $look );
	}
	return mankai_app_ok(
		array(
			'looks'    => $rows,
			'current'  => mankai_email_look_current(),
			'can_edit' => mankai_app_email_looks_editing_on(),
			'brand'    => mankai_brand(),
			'note'     => mankai_email_looks_note_due( get_current_user_id() ) ? __( 'We used your brand colours and logo.', 'mankai-crm' ) : '',
		)
	);
}

/**
 * `for-editor`: what the editor's Styles card shows for one email. A studio email always uses the studio's Look and
 * offers no other; a campaign uses the Look it names (the studio's when it names none) and may change it.
 *
 * @param array<string,mixed> $args `kind` (studio or campaign), `look_id` (a campaign's own Look).
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_for_editor( array $args ) {
	$studio   = mankai_email_look( mankai_email_look_current() );
	$campaign = 'campaign' === (string) ( $args['kind'] ?? '' );
	$picked   = $campaign ? mankai_email_look( (string) ( $args['look_id'] ?? '' ) ) : null;
	$using    = null === $picked ? $studio : $picked;
	$choices  = array();
	if ( $campaign ) {
		foreach ( mankai_email_looks() as $id => $look ) {
			$choices[] = array(
				'id'   => (string) $id,
				'name' => (string) $look['name'],
			);
		}
	}
	return mankai_app_ok(
		array(
			'studio_look' => mankai_app_email_looks_row( $studio['id'], $studio ),
			'using'       => mankai_app_email_looks_row( $using['id'], $using ),
			'is_studio'   => $using['id'] === $studio['id'],
			'can_change'  => $campaign,
			'choices'     => $choices,
			'can_save'    => mankai_app_email_looks_editing_on(),
			'words'       => array(
				/* translators: %s: the name of the studio's email look, for example Paper. */
				'using_studio' => sprintf( __( 'Using your studio Look: %s', 'mankai-crm' ), $studio['name'] ),
				/* translators: %s: the name of the email look this campaign uses. */
				'using_own'    => sprintf( __( 'Using the Look: %s', 'mankai-crm' ), $using['name'] ),
				'change'       => __( 'Change', 'mankai-crm' ),
				'save_new'     => __( 'Save as a new look', 'mankai-crm' ),
				'reset'        => __( 'Reset to your Look', 'mankai-crm' ),
			),
		)
	);
}

/**
 * The app's answer for a Look write that went wrong.
 *
 * @param WP_Error $error Why.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_refusal( $error ) {
	$code = 'look_missing' === $error->get_error_code() ? 'not_found' : 'invalid';
	return mankai_app_fail( $code, $error->get_error_message() );
}

/**
 * `create`: a new Look of the studio's own, starting from the Look `from` (Classic when it names none).
 *
 * @param array<string,mixed> $args `name`, `from`.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_create( array $args ) {
	$from = (string) ( $args['from'] ?? '' );
	$id   = mankai_email_look_create( (string) $args['name'], null, '' === $from ? 'classic' : $from );
	if ( is_wp_error( $id ) ) {
		return mankai_app_email_looks_refusal( $id );
	}
	return mankai_app_ok( mankai_app_email_looks_row( $id, mankai_email_look( $id ) ) );
}

/**
 * `rename`: a new name for one of the studio's own Looks.
 *
 * @param array<string,mixed> $args `id`, `name`.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_rename( array $args ) {
	$done = mankai_email_look_rename( (string) $args['id'], (string) $args['name'] );
	if ( is_wp_error( $done ) ) {
		return mankai_app_email_looks_refusal( $done );
	}
	$id = sanitize_key( (string) $args['id'] );
	return mankai_app_ok( mankai_app_email_looks_row( $id, mankai_email_look( $id ) ) );
}

/**
 * `delete`: one of the studio's own Looks, not while the studio's emails use it.
 *
 * @param array<string,mixed> $args `id`.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_delete( array $args ) {
	$done = mankai_email_look_delete( (string) $args['id'] );
	if ( is_wp_error( $done ) ) {
		return mankai_app_email_looks_refusal( $done );
	}
	return mankai_app_ok( array( 'deleted' => sanitize_key( (string) $args['id'] ) ) );
}

/**
 * `note-seen`: the person has seen the note "We used your brand colours and logo", so it does not show again.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_note_seen( array $args ) {
	unset( $args );
	update_user_meta( get_current_user_id(), 'mankai_email_looks_note_seen', '1' );
	return mankai_app_ok( array( 'note' => '' ) );
}

/**
 * `brand-save`: the Brand's colours and fonts, into the website design kit.
 *
 * @param array<string,mixed> $args Any of main, accent, background, heading_font, body_font.
 * @return array<string,mixed>
 */
function mankai_app_email_looks_op_brand_save( array $args ) {
	$input = array();
	foreach ( array( 'main', 'accent', 'background', 'heading_font', 'body_font' ) as $name ) {
		if ( isset( $args[ $name ] ) && '' !== (string) $args[ $name ] ) {
			$input[ $name ] = (string) $args[ $name ];
		}
	}
	$brand = mankai_brand_save( $input );
	if ( is_wp_error( $brand ) ) {
		$field = (array) $brand->get_error_data();
		return mankai_app_fail( 'invalid', '', array( (string) ( $field['field'] ?? 'main' ) => $brand->get_error_message() ) );
	}
	return mankai_app_ok( array( 'brand' => $brand ) );
}
