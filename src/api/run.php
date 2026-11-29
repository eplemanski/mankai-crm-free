<?php
/**
 * Running an ability: every door (mankai_api(), REST, the Abilities bridge) goes through mankai_api_run(), so the
 * rules are the same however the call came in. In order:
 *
 * 1. The ability exists.
 * 2. The caller may call now (connections.php): a connection that is pending or paused is refused.
 * 3. The caller's scopes cover the ability's scope (a signed-in person or Mankai's own code has no scope limit).
 * 4. The risk level allows the kind of caller (scopes.php): never money or deletes for an AI assistant, whatever the
 *    settings say.
 * 5. The person it runs as has the ability's capability. An add-on calling from PHP with its own connection acts as
 *    itself (connections.php): its scopes are what it may do, so this step and step 8 are not asked.
 * 6. The studio's AI and apps settings (permissions.php): every app paused, or this ability `off`, refuses it.
 * 7. The input matches the input schema, and is cleaned by it (schema.php).
 * 8. The ability's own permission callback agrees (the record asked for).
 * 9. For an AI assistant, nothing about a client kept away from AI (privacy.php), going in or coming out.
 * 10. The app is under its limits (limits.php).
 * 11. In `ask` mode, a change becomes a draft on the Approvals list (approvals.php) and the app is told it waits.
 * 12. A dry run describes and stops; a write sent again with the same idempotency key answers what it answered the
 *    first time, without doing it again.
 * 13. It runs. A failure inside it is logged and answered as `mankai_api_server`, never shown raw.
 * 14. A change made by a connected app is written to the activity log, with the connection's name, and counted
 *    against its limits.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run an ability (see the head of this file).
 *
 * @param string              $name    Ability name.
 * @param array<string,mixed> $input   Input.
 * @param array<string,mixed> $context `connection`, `channel`, `dry_run`, `idempotency_key`.
 * @return mixed|WP_Error
 */
function mankai_api_run( $name, array $input, array $context ) {
	$ability = mankai_api_ability( $name );
	if ( null === $ability ) {
		return new WP_Error( 'mankai_api_unknown_ability', __( 'There is no ability with this name.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$caller = mankai_api_caller( $context );
	if ( is_wp_error( $caller ) ) {
		return $caller;
	}
	$refusal = mankai_api_refusal( $ability, $caller );
	$mode    = is_wp_error( $refusal ) ? $refusal : mankai_api_caller_mode( $ability, $caller );
	if ( is_wp_error( $mode ) ) {
		return $mode;
	}
	mankai_api_load_ability_file( $ability );
	$clean = mankai_api_schema_clean( $ability['input_schema'], $input );
	if ( $clean['errors'] ) {
		return new WP_Error(
			'mankai_api_invalid',
			__( 'Some of the input is not right.', 'mankai-crm' ),
			array(
				'status' => 400,
				'fields' => $clean['errors'],
			)
		);
	}
	$input = is_array( $clean['value'] ) ? $clean['value'] : array();
	if ( empty( $caller['acts_as_itself'] ) && ! mankai_api_record_allowed( $ability, $input ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not do this with this record.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	$ai      = 'assistant' === $caller['kind'];
	$private = $ai ? mankai_api_ai_privacy( $ability, $input ) : null;
	if ( is_wp_error( $private ) ) {
		return $private;
	}
	$context['caller'] = $caller;
	$subject           = empty( $context['dry_run'] ) ? mankai_api_limit_subject( $caller ) : null;
	$limited           = null !== $subject ? mankai_api_limit_refusal( $ability, $subject ) : null;
	if ( is_wp_error( $limited ) ) {
		return $limited;
	}
	$result = 'ask' === $mode && empty( $context['dry_run'] ) && 'read' !== $ability['risk']
		? mankai_api_approval_queue( $ability, $input, $context )
		: mankai_api_execute( $ability, $input, $context );
	if ( null !== $subject && ! is_wp_error( $result ) ) {
		mankai_api_limit_count( $ability, $subject );
	}
	return $ai ? mankai_api_ai_privacy( $ability, $input, $result ) : $result;
}

/**
 * The mode a caller runs an ability in (permissions.php), or why it may not run it at all.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $caller  The caller.
 * @return string|WP_Error `auto` or `ask`.
 */
function mankai_api_caller_mode( array $ability, array $caller ) {
	if ( ! mankai_api_modes_apply_to( (string) $caller['kind'] ) ) {
		return 'auto';
	}
	if ( mankai_api_all_paused() ) {
		return new WP_Error( 'mankai_api_paused', __( 'The studio has paused every connected app for now.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	$mode = mankai_api_mode_for( $ability, is_array( $caller['connection'] ) ? $caller['connection'] : array() );
	if ( 'off' === $mode ) {
		return new WP_Error( 'mankai_api_turned_off', __( 'The studio has turned this off for connected apps.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	return $mode;
}

/**
 * What a caller's limits are counted against: its connection, or for an AI assistant signed in as a person, that
 * person. Null for callers without limits (Mankai's own code, signed-in people, add-ons).
 *
 * @param array<string,mixed> $caller The caller.
 * @return array<string,mixed>|null
 */
function mankai_api_limit_subject( array $caller ) {
	if ( ! in_array( (string) $caller['kind'], array( 'service', 'assistant' ), true ) ) {
		return null;
	}
	return is_array( $caller['connection'] ) ? $caller['connection'] : array( 'id' => 'person-' . get_current_user_id() );
}

/**
 * Why a caller may not run an ability at all (steps 3 to 5), or null.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $caller  The caller (mankai_api_caller()).
 * @return WP_Error|null
 */
function mankai_api_refusal( array $ability, array $caller ) {
	if ( is_array( $caller['scopes'] ) && ! mankai_api_scopes_cover( $caller['scopes'], $ability['scope'] ) && ! in_array( $ability['name'], mankai_api_abilities_for_every_app(), true ) ) {
		return new WP_Error(
			'mankai_api_scope_missing',
			/* translators: %s: a permission, such as "Clients and leads: see". */
			sprintf( __( 'This app has not been given this permission: %s.', 'mankai-crm' ), mankai_api_scope_label( $ability['scope'] ) ),
			array(
				'status' => 403,
				'scope'  => $ability['scope'],
			)
		);
	}
	if ( true !== mankai_api_risk_allows( (string) $caller['kind'], $ability['risk'] ) ) {
		return new WP_Error( 'mankai_api_not_for_assistants', __( 'AI assistants may not do this: it touches money or deletes something.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( 'assistant' === $caller['kind'] && ! $ability['assistants'] ) {
		// Not offered to AI assistants (the MCP server leaves it out): refused at every other door too.
		return new WP_Error( 'mankai_api_not_for_assistants', __( 'AI assistants may not do this.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( empty( $caller['acts_as_itself'] ) && ! current_user_can( $ability['capability'] ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not do this.', 'mankai-crm' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}
	return null;
}

/**
 * Abilities every connected app may call whatever its scopes, because they only answer about the app itself.
 *
 * @return string[]
 */
function mankai_api_abilities_for_every_app() {
	return array( 'approvals.check' );
}

/**
 * Read the file an ability's callbacks are in.
 *
 * @param array<string,mixed> $ability The ability.
 * @return void
 */
function mankai_api_load_ability_file( array $ability ) {
	if ( '' !== $ability['file'] && is_readable( $ability['file'] ) ) {
		require_once $ability['file'];
	}
}

/**
 * Whether the ability's own check on the record agrees (step 7).
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @return bool
 */
function mankai_api_record_allowed( array $ability, array $input ) {
	$check = $ability['permission_callback'];
	if ( null === $check ) {
		return true;
	}
	return is_callable( $check ) && true === call_user_func( $check, $input );
}

/**
 * Steps 8 to 10: dry run, idempotency, the run itself, the log.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context, with `caller`.
 * @return mixed|WP_Error
 */
function mankai_api_execute( array $ability, array $input, array $context ) {
	$write = 'read' !== $ability['risk'];
	if ( $write && ! empty( $context['dry_run'] ) ) {
		return mankai_api_dry_run( $ability, $input, $context );
	}
	$key = $write ? mankai_api_idempotency_store_key( $ability, $context ) : '';
	if ( '' !== $key ) {
		$seen = get_transient( $key );
		if ( is_array( $seen ) && array_key_exists( 'result', $seen ) ) {
			return $seen['result'];
		}
	}
	$result = mankai_api_call_callback( $ability, $ability['execute_callback'], $input, $context );
	if ( '' !== $key && ! is_wp_error( $result ) ) {
		set_transient( $key, array( 'result' => $result ), DAY_IN_SECONDS );
	}
	mankai_api_after_call( $ability, $input, $context, $result );
	return $result;
}

/**
 * A dry run: what would change, changing nothing.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error `dry_run` (true), `summary`, `changes`.
 */
function mankai_api_dry_run( array $ability, array $input, array $context ) {
	$said = mankai_api_call_callback( $ability, $ability['dry_run_callback'], $input, $context );
	if ( is_wp_error( $said ) ) {
		return $said;
	}
	$said = is_array( $said ) ? $said : array( 'summary' => (string) $said );
	return array(
		'dry_run' => true,
		'summary' => (string) ( $said['summary'] ?? '' ),
		'changes' => array_values( (array) ( $said['changes'] ?? array() ) ),
	);
}

/**
 * Where a write's first answer is kept for its idempotency key, or '' when it was sent without one.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_idempotency_store_key( array $ability, array $context ) {
	$key = isset( $context['idempotency_key'] ) && is_string( $context['idempotency_key'] ) ? $context['idempotency_key'] : '';
	if ( 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,64}$/', $key ) ) {
		return '';
	}
	$caller = is_array( $context['caller']['connection'] ?? null ) ? (string) $context['caller']['connection']['id'] : 'user-' . get_current_user_id();
	return 'mankai_api_idem_' . md5( $caller . '|' . $ability['name'] . '|' . $key );
}

/**
 * Call one of an ability's callbacks; a failure inside is logged and answered as `mankai_api_server`.
 *
 * @param array<string,mixed> $ability  The ability.
 * @param mixed               $callback The callback.
 * @param array<string,mixed> $input    Clean input.
 * @param array<string,mixed> $context  The call's context.
 * @return mixed|WP_Error
 */
function mankai_api_call_callback( array $ability, $callback, array $input, array $context ) {
	if ( ! is_callable( $callback ) ) {
		return new WP_Error( 'mankai_api_server', __( 'This ability cannot run right now.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	try {
		return call_user_func( $callback, $input, $context );
	} catch ( \Throwable $e ) {
		if ( function_exists( 'mankai_log' ) ) {
			mankai_log( 'Mankai API: ' . $ability['name'] . ' failed: ' . $e->getMessage() );
		}
		return new WP_Error( 'mankai_api_server', __( 'Something went wrong. The details are in the site log.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
}

/**
 * After a call: the connection noted as used, and a change by a connected app written to the activity log.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context, with `caller`.
 * @param mixed               $result  What it answered.
 * @return void
 */
function mankai_api_after_call( array $ability, array $input, array $context, $result ) {
	$connection = is_array( $context['caller']['connection'] ?? null ) ? $context['caller']['connection'] : null;
	mankai_api_connection_touch( $connection );
	if ( 'read' === $ability['risk'] || is_wp_error( $result ) || 'site' === ( $context['caller']['kind'] ?? '' ) || ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	$who = null !== $connection ? $connection['name'] : __( 'An AI assistant', 'mankai-crm' );
	mankai_portal_log_activity(
		array(
			'type'     => 'api_call',
			/* translators: 1: the connected app's name, 2: what it did, such as "Book a session". */
			'title'    => sprintf( __( '%1$s: %2$s', 'mankai-crm' ), $who, $ability['label'] ),
			'metadata' => array(
				'ability'    => $ability['name'],
				'connection' => null !== $connection ? $connection['id'] : '',
				'channel'    => (string) ( $context['channel'] ?? 'php' ),
				'ids'        => mankai_api_ids_in( $input ),
			),
		)
	);
}

/**
 * The record ids an input names (`client_id`, `session_id`, ...), for the activity log: ids only, never text.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,int>
 */
function mankai_api_ids_in( array $input ) {
	$ids = array();
	foreach ( $input as $key => $value ) {
		if ( is_int( $value ) && ( 'id' === $key || '_id' === substr( (string) $key, -3 ) ) ) {
			$ids[ (string) $key ] = $value;
		}
	}
	return $ids;
}

/**
 * A WP_Error as the API answers it outside PHP: `code`, `message`, and `fields` or `scope` when it has them.
 *
 * @param WP_Error $error The error.
 * @return array<string,mixed>
 */
function mankai_api_error_shape( WP_Error $error ) {
	$data = $error->get_error_data();
	$out  = array(
		'code'    => (string) $error->get_error_code(),
		'message' => (string) $error->get_error_message(),
	);
	foreach ( array( 'fields', 'scope', 'retry_after' ) as $key ) {
		if ( is_array( $data ) && isset( $data[ $key ] ) ) {
			$out[ $key ] = $data[ $key ];
		}
	}
	return $out;
}

/**
 * The HTTP status a WP_Error goes out with.
 *
 * @param WP_Error $error The error.
 * @return int
 */
function mankai_api_error_status( WP_Error $error ) {
	$data = $error->get_error_data();
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
}
