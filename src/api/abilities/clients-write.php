<?php
/**
 * Abilities that change a client: `clients.add-note`, `clients.update` (name and phone), `clients.tag`.
 *
 * None of them reach the client: notes are private to the studio, and changing a name, phone or tag sends nothing.
 * Only clients are changed, never someone who runs the site, and never their email, password or role.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the client write abilities.
 *
 * @return void
 */
function mankai_api_register_client_write_abilities() {
	$client_id = array(
		'type'    => 'integer',
		'minimum' => 1,
	);
	$done      = array(
		'type'       => 'object',
		'required'   => array( 'client_id', 'summary' ),
		'properties' => array(
			'client_id' => array( 'type' => 'integer' ),
			'summary'   => array( 'type' => 'string' ),
			'tags'      => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
		),
	);
	mankai_register_ability(
		'clients.add-note',
		array(
			'label'               => __( 'Add a note to a client', 'mankai-crm' ),
			'description'         => __( 'Adds a line to the client\'s private notes, with the date and the app\'s name in front. The notes already there stay as they are. Clients never see these notes.', 'mankai-crm' ),
			'scope'               => 'clients.write',
			'risk'                => 'write',
			'permission_callback' => 'mankai_api_client_write_allowed',
			'input_schema'        => array(
				'required'   => array( 'client_id', 'note' ),
				'properties' => array(
					'client_id' => $client_id,
					'note'      => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 2000,
					),
				),
			),
			'output_schema'       => $done,
			'execute_callback'    => 'mankai_api_clients_add_note',
			'dry_run_callback'    => 'mankai_api_clients_add_note_dry',
			'editable'            => array( 'note' ),
			'stability'           => 'preview',
		)
	);
	mankai_register_ability(
		'clients.update',
		array(
			'label'               => __( 'Change a client\'s name or phone', 'mankai-crm' ),
			'description'         => __( 'Changes a client\'s first name, last name or phone number. Leave out what stays the same; an empty phone removes it. Their email, password and account are never changed here, and they are not told.', 'mankai-crm' ),
			'scope'               => 'clients.write',
			'risk'                => 'write',
			'permission_callback' => 'mankai_api_client_write_allowed',
			'input_schema'        => array(
				'required'   => array( 'client_id' ),
				'properties' => array(
					'client_id'  => $client_id,
					'first_name' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 60,
					),
					'last_name'  => array(
						'type'      => 'string',
						'maxLength' => 60,
					),
					'phone'      => array(
						'type'      => 'string',
						'maxLength' => 40,
					),
				),
			),
			'output_schema'       => $done,
			'execute_callback'    => 'mankai_api_clients_update',
			'dry_run_callback'    => 'mankai_api_clients_update_dry',
			'editable'            => array( 'first_name', 'last_name', 'phone' ),
			'stability'           => 'preview',
		)
	);
	mankai_api_register_client_tag_ability( $client_id, $done );
}

/**
 * Register `clients.tag`.
 *
 * @param array<string,mixed> $client_id The client id's schema.
 * @param array<string,mixed> $done      The answer's schema.
 * @return void
 */
function mankai_api_register_client_tag_ability( array $client_id, array $done ) {
	$tags = array(
		'type'     => 'array',
		'maxItems' => 20,
		'items'    => array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 40,
		),
	);
	mankai_register_ability(
		'clients.tag',
		array(
			'label'               => __( 'Tag a client', 'mankai-crm' ),
			'description'         => __( 'Adds tags to a client and takes tags off, such as "wedding 2027" or "VIP". A client keeps at most 20 tags. The studio filters the Clients list by tag. The client never sees them.', 'mankai-crm' ),
			'scope'               => 'clients.write',
			'risk'                => 'write',
			'permission_callback' => 'mankai_api_client_write_allowed',
			'input_schema'        => array(
				'required'   => array( 'client_id' ),
				'properties' => array(
					'client_id' => $client_id,
					'add'       => $tags,
					'remove'    => $tags,
				),
			),
			'output_schema'       => $done,
			'execute_callback'    => 'mankai_api_clients_tag',
			'dry_run_callback'    => 'mankai_api_clients_tag_dry',
			'stability'           => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_client_write_abilities', 5 );

/**
 * Whether the person the call runs as may change this client: they may edit the account. Not a client at all is
 * answered as not found by the ability itself.
 *
 * @param array<string,mixed> $input Clean input.
 * @return bool
 */
function mankai_api_client_write_allowed( array $input ) {
	$id = (int) ( $input['client_id'] ?? 0 );
	return $id > 0 && current_user_can( 'edit_user', $id );
}

/**
 * The client asked for, or why not.
 *
 * @param array<string,mixed> $input Clean input.
 * @return WP_User|WP_Error
 */
function mankai_api_client_to_change( array $input ) {
	$user = get_userdata( (int) $input['client_id'] );
	if ( ! $user instanceof WP_User || ! mankai_api_is_client( $user ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no client with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	return $user;
}

/**
 * The name a change is written under: the app's, or the studio's.
 *
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_change_author( array $context ) {
	$connection = $context['caller']['connection'] ?? null;
	if ( is_array( $connection ) && '' !== (string) ( $connection['name'] ?? '' ) ) {
		return sanitize_text_field( (string) $connection['name'] );
	}
	$user = wp_get_current_user();
	return $user instanceof WP_User && '' !== $user->display_name ? $user->display_name : __( 'Connected app', 'mankai-crm' );
}

/**
 * A note line as added: "[2026-11-27, Claude] The note."
 *
 * @param string              $note    The note.
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_note_line( $note, array $context ) {
	return '[' . wp_date( 'Y-m-d' ) . ', ' . mankai_api_change_author( $context ) . '] ' . sanitize_textarea_field( (string) $note );
}

/**
 * `clients.add-note`: what it would add.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_add_note_dry( array $input, array $context = array() ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	return array(
		/* translators: %s: the client's name. */
		'summary' => sprintf( __( 'Would add a private note to %s.', 'mankai-crm' ), mankai_api_client_name( (int) $user->ID ) ),
		'changes' => array( mankai_api_note_line( (string) $input['note'], $context ) ),
	);
}

/**
 * `clients.add-note`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_add_note( array $input, array $context = array() ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	$id    = (int) $user->ID;
	$now   = get_user_meta( $id, 'mankai_user_preferences', true );
	$now   = is_string( $now ) ? rtrim( $now ) : '';
	$notes = ( '' !== $now ? $now . "\n\n" : '' ) . mankai_api_note_line( (string) $input['note'], $context );
	update_user_meta( $id, 'mankai_user_preferences', wp_slash( sanitize_textarea_field( $notes ) ) );
	return array(
		'client_id' => $id,
		/* translators: %s: the client's name. */
		'summary'   => sprintf( __( 'Added a private note to %s.', 'mankai-crm' ), mankai_api_client_name( $id ) ),
	);
}

/**
 * The fields `clients.update` would change: field => array( before, after ), only those that differ.
 *
 * @param WP_User             $user  The client.
 * @param array<string,mixed> $input Clean input.
 * @return array<string,array{0:string,1:string}>
 */
function mankai_api_client_update_diff( WP_User $user, array $input ) {
	$now  = array(
		'first_name' => (string) $user->first_name,
		'last_name'  => (string) $user->last_name,
		'phone'      => function_exists( 'mankai_portal_user_phone' ) ? (string) mankai_portal_user_phone( (int) $user->ID ) : '',
	);
	$diff = array();
	foreach ( $now as $field => $before ) {
		if ( ! array_key_exists( $field, $input ) ) {
			continue;
		}
		$after = sanitize_text_field( (string) $input[ $field ] );
		if ( $after !== $before ) {
			$diff[ $field ] = array( $before, $after );
		}
	}
	return $diff;
}

/**
 * Lines that say what changes: "Phone: 555 0100 → 555 0199".
 *
 * @param array<string,array{0:string,1:string}> $diff mankai_api_client_update_diff().
 * @return string[]
 */
function mankai_api_client_update_lines( array $diff ) {
	$labels = array(
		'first_name' => __( 'First name', 'mankai-crm' ),
		'last_name'  => __( 'Last name', 'mankai-crm' ),
		'phone'      => __( 'Phone', 'mankai-crm' ),
	);
	$lines  = array();
	foreach ( $diff as $field => $pair ) {
		/* translators: 1: what changes, such as "Phone", 2: the value now, 3: the new value. */
		$lines[] = sprintf( __( '%1$s: %2$s to %3$s', 'mankai-crm' ), $labels[ $field ], '' !== $pair[0] ? $pair[0] : __( '(empty)', 'mankai-crm' ), '' !== $pair[1] ? $pair[1] : __( '(empty)', 'mankai-crm' ) );
	}
	return $lines;
}

/**
 * `clients.update`: what it would change.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_update_dry( array $input ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	$lines = mankai_api_client_update_lines( mankai_api_client_update_diff( $user, $input ) );
	$name  = mankai_api_client_name( (int) $user->ID );
	return array(
		/* translators: %s: the client's name. */
		'summary' => $lines ? sprintf( __( 'Would change %s\'s details.', 'mankai-crm' ), $name ) : sprintf( __( 'Nothing would change for %s.', 'mankai-crm' ), $name ),
		'changes' => $lines,
	);
}

/**
 * `clients.update`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_update( array $input ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	$id   = (int) $user->ID;
	$diff = mankai_api_client_update_diff( $user, $input );
	if ( isset( $diff['first_name'] ) || isset( $diff['last_name'] ) ) {
		$first = $diff['first_name'][1] ?? (string) $user->first_name;
		$last  = $diff['last_name'][1] ?? (string) $user->last_name;
		$saved = wp_update_user(
			wp_slash(
				array(
					'ID'           => $id,
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => function_exists( 'mankai_i18n_full_name' ) ? mankai_i18n_full_name( $first, $last ) : trim( $first . ' ' . $last ),
				)
			)
		);
		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'mankai_api_failed', __( 'The client\'s name could not be saved.', 'mankai-crm' ), array( 'status' => 500 ) );
		}
	}
	if ( isset( $diff['phone'] ) && function_exists( 'mankai_portal_set_user_phone' ) ) {
		mankai_portal_set_user_phone( $id, $diff['phone'][1] );
	}
	if ( $diff && function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
		mankai_workspace_clients_invalidate_snapshot();
	}
	return array(
		'client_id' => $id,
		/* translators: %s: what changed, such as "Phone: 555 0100 to 555 0199". */
		'summary'   => $diff ? sprintf( __( 'Changed %s.', 'mankai-crm' ), implode( '; ', mankai_api_client_update_lines( $diff ) ) ) : __( 'Nothing needed changing.', 'mankai-crm' ),
	);
}

/**
 * Load the client tags feature.
 *
 * @return void
 */
function mankai_api_load_client_tags() {
	if ( ! function_exists( 'mankai_client_tags' ) ) {
		require_once dirname( mankai_api_dir() ) . '/features/clients/tags.php';
	}
}

/**
 * `clients.tag`: what it would change.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_tag_dry( array $input ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	mankai_api_load_client_tags();
	$plan  = mankai_client_tags_preview( (int) $user->ID, (array) ( $input['add'] ?? array() ), (array) ( $input['remove'] ?? array() ) );
	$lines = array();
	foreach ( $plan['added'] as $tag ) {
		/* translators: %s: a tag. */
		$lines[] = sprintf( __( 'Add "%s"', 'mankai-crm' ), $tag );
	}
	foreach ( $plan['removed'] as $tag ) {
		/* translators: %s: a tag. */
		$lines[] = sprintf( __( 'Take off "%s"', 'mankai-crm' ), $tag );
	}
	return array(
		/* translators: %s: the client's name. */
		'summary' => sprintf( __( 'Would change %s\'s tags.', 'mankai-crm' ), mankai_api_client_name( (int) $user->ID ) ),
		'changes' => $lines,
	);
}

/**
 * `clients.tag`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_tag( array $input ) {
	$user = mankai_api_client_to_change( $input );
	if ( is_wp_error( $user ) ) {
		return $user;
	}
	mankai_api_load_client_tags();
	$tags = mankai_client_tags_change( (int) $user->ID, (array) ( $input['add'] ?? array() ), (array) ( $input['remove'] ?? array() ) );
	return array(
		'client_id' => (int) $user->ID,
		/* translators: %s: the client's name. */
		'summary'   => sprintf( __( 'Updated %s\'s tags.', 'mankai-crm' ), mankai_api_client_name( (int) $user->ID ) ),
		'tags'      => $tags,
	);
}
