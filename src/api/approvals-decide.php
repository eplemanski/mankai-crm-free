<?php
/**
 * Deciding a draft on the Approvals list (approvals.php): Send runs it as the person who approves, Don't send drops it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send a draft, or decide not to.
 *
 * @param string              $id       The draft's id.
 * @param string              $decision `send` or `decline`.
 * @param array<string,mixed> $edits    For Send: new values for the inputs the ability lets the studio edit (such as an
 *                                      email's subject and text).
 * @return array<string,mixed>|WP_Error The draft as decided, or why it was not.
 */
function mankai_api_approval_decide( $id, $decision, array $edits = array() ) {
	$item = mankai_api_approval( $id );
	if ( null === $item || 'waiting' !== $item['status'] ) {
		return new WP_Error( 'mankai_api_not_found', __( 'This draft is not waiting any more.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	if ( ! mankai_api_user_can_approve( $item ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not decide this draft.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	$item['decided']    = time();
	$item['decided_by'] = (int) get_current_user_id();
	if ( 'send' !== $decision ) {
		$item['status'] = 'declined';
		mankai_api_approval_put( $item );
		return $item;
	}
	// Taken off the waiting list before it runs, so a second Send arriving meanwhile finds nothing to send.
	$item['status'] = 'sending';
	mankai_api_approval_put( $item );
	$result         = mankai_api_approval_run( $item, $edits );
	$item['status'] = is_wp_error( $result ) ? 'failed' : 'sent';
	$item['note']   = is_wp_error( $result ) ? $result->get_error_message() : '';
	mankai_api_approval_put( $item );
	if ( ! is_wp_error( $result ) ) {
		mankai_api_approval_log( $item );
	}
	return $item;
}

/**
 * Run an approved draft as the person approving it: their permission, the record and what the studio has changed since
 * the app drafted it are checked again first. The app's limits are not: the draft counted when it was made.
 *
 * @param array<string,mixed> $item  The draft.
 * @param array<string,mixed> $edits New values for the editable inputs.
 * @return mixed|WP_Error
 */
function mankai_api_approval_run( array $item, array $edits ) {
	$ability = mankai_api_ability( (string) $item['ability'] );
	if ( null === $ability ) {
		return new WP_Error( 'mankai_api_unknown_ability', __( 'This ability is not there any more.', 'mankai-crm' ) );
	}
	if ( ! current_user_can( $ability['capability'] ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not do this.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	mankai_api_load_ability_file( $ability );
	$input = (array) $item['input'];
	foreach ( $ability['editable'] as $field ) {
		if ( array_key_exists( $field, $edits ) && is_scalar( $edits[ $field ] ) ) {
			$input[ $field ] = (string) $edits[ $field ];
		}
	}
	$clean = mankai_api_schema_clean( $ability['input_schema'], $input );
	if ( $clean['errors'] ) {
		return new WP_Error( 'mankai_api_invalid', __( 'Some of the draft is not right any more.', 'mankai-crm' ), array( 'fields' => $clean['errors'] ) );
	}
	$input = is_array( $clean['value'] ) ? $clean['value'] : array();
	if ( ! mankai_api_record_allowed( $ability, $input ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not do this with this record.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	$stale = mankai_api_approval_refusal( $ability, $item, $input );
	if ( is_wp_error( $stale ) ) {
		return $stale;
	}
	$context = array(
		'channel'  => 'approval',
		'approval' => $item['id'],
		'caller'   => array(
			'kind'       => 'site',
			'connection' => null,
			'scopes'     => null,
		),
	);
	return mankai_api_call_callback( $ability, $ability['execute_callback'], $input, $context );
}

/**
 * Why a draft may not be sent any more because of what the studio changed after the app made it, or null: the app
 * removed or paused, every app paused, the ability turned off for it, or (drafted by an AI assistant) the client it is
 * about kept away from AI.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $item    The draft.
 * @param array<string,mixed> $input   Clean input, as it would be sent.
 * @return WP_Error|null
 */
function mankai_api_approval_refusal( array $ability, array $item, array $input ) {
	$id         = (string) $item['connection'];
	$connection = '' !== $id ? mankai_api_connection( $id ) : array();
	if ( null === $connection ) {
		return new WP_Error( 'mankai_api_unknown_connection', __( 'The app that drafted this is not connected any more.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	if ( '' !== $id && 'active' !== $connection['status'] ) {
		return new WP_Error( 'mankai_api_paused', __( 'The studio has paused the app that drafted this.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	if ( mankai_api_all_paused() ) {
		return new WP_Error( 'mankai_api_paused', __( 'The studio has paused every connected app for now.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	if ( 'off' === mankai_api_mode_for( $ability, $connection ) ) {
		return new WP_Error( 'mankai_api_turned_off', __( 'The studio has turned this off for connected apps.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	$by_ai = '' === $id || 'assistant' === $connection['kind'];
	if ( $by_ai && mankai_api_client_kept_from_ai( mankai_api_input_client_id( $input ) ) ) {
		return new WP_Error( 'mankai_api_kept_from_ai', __( 'The client this is about is now kept away from AI, so an AI assistant\'s draft is not sent.', 'mankai-crm' ), array( 'status' => 409 ) );
	}
	return null;
}

/**
 * The activity log line for an approved draft: what was done, which app drafted it and who approved it.
 *
 * @param array<string,mixed> $item The draft, sent.
 * @return void
 */
function mankai_api_approval_log( array $item ) {
	$ability = mankai_api_ability( (string) $item['ability'] );
	if ( null === $ability || ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	$user = get_userdata( (int) $item['decided_by'] );
	mankai_portal_log_activity(
		array(
			'type'     => 'api_call',
			/* translators: 1: what was done, such as "Send a payment reminder", 2: the person who approved it, 3: the connected app that drafted it. */
			'title'    => sprintf( __( '%1$s, approved by %2$s, drafted by %3$s', 'mankai-crm' ), $ability['label'], $user ? $user->display_name : __( 'the studio', 'mankai-crm' ), $item['app'] ),
			'metadata' => array(
				'ability'    => $ability['name'],
				'connection' => (string) $item['connection'],
				'channel'    => 'approval',
				'ids'        => mankai_api_ids_in( (array) $item['input'] ),
			),
		)
	);
}

/**
 * Register `approvals.check`: an app asks how its draft went.
 *
 * @return void
 */
function mankai_api_register_approval_abilities() {
	$text = array( 'type' => 'string' );
	mankai_register_ability(
		'approvals.check',
		array(
			'label'            => __( 'Check a draft waiting for approval', 'mankai-crm' ),
			'description'      => __( 'How a draft this app made went: still waiting, sent, declined, expired or failed. Every app may call it, whatever its permissions, and only for its own drafts. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'input_schema'     => array(
				'required'   => array( 'approval_id' ),
				'properties' => array(
					'approval_id' => array(
						'type'      => 'string',
						'minLength' => 4,
						'maxLength' => 32,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'status', 'approval_id' ),
				'properties' => array(
					'status'      => $text,
					'approval_id' => $text,
					'summary'     => $text,
					'message'     => $text,
				),
			),
			'execute_callback' => 'mankai_api_approvals_check',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_approval_abilities', 5 );

/**
 * `approvals.check`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_approvals_check( array $input, array $context = array() ) {
	$item = mankai_api_approval( (string) $input['approval_id'] );
	$mine = is_array( $context['caller']['connection'] ?? null ) ? (string) $context['caller']['connection']['id'] : '';
	$site = 'site' === ( $context['caller']['kind'] ?? '' );
	$own  = null !== $item && $mine === $item['connection'] && get_current_user_id() === (int) $item['user_id'];
	if ( null === $item || ( ! $site && ! $own ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'This app has no draft with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$answer = mankai_api_approval_answer( $item );
	// A client kept away from AI since the draft was made: an assistant is told how it went, not whom it was about.
	$is_ai = 'assistant' === ( $context['caller']['kind'] ?? '' );
	if ( $is_ai && mankai_api_names_kept_client( (array) ( $item['input'] ?? array() ), 0 === strpos( (string) $item['ability'], 'clients.' ) ) ) {
		unset( $answer['summary'] );
	}
	return $answer;
}
