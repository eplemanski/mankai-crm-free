<?php
/**
 * Staff path for action cards: validate, preview, create, nudge, task unify.
 *
 * `mankai_conv_card_create()` stays the state-machine writer. This file is the
 * production caller the composer uses. Unusable cards are refused here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/card-staff-labels.php';

if ( ! defined( 'MANKAI_CONV_NUDGE_INTERVAL' ) ) {
	// Keep this identical to notify.php. Daily is enough; four hours felt like spam.
	$mankai_conv_nudge_day = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
	define( 'MANKAI_CONV_NUDGE_INTERVAL', $mankai_conv_nudge_day );
	unset( $mankai_conv_nudge_day );
}

/**
 * Default object type for a card action.
 *
 * @param string $action_type Card type.
 * @return string
 */
function mankai_conv_card_object_type_for_action( $action_type ) {
	$map = array(
		'sign_contract'          => 'document',
		'pay_retainer'           => 'invoice',
		'pay_invoice'            => 'invoice',
		'pay_balance'            => 'invoice',
		'approve_quote'          => 'quote',
		'complete_questionnaire' => 'questionnaire',
		'choose_date'            => 'session',
		'finish_booking'         => 'session',
		'select_photos'          => 'gallery',
		'custom'                 => 'page',
	);
	$key = sanitize_key( (string) $action_type );
	return isset( $map[ $key ] ) ? $map[ $key ] : '';
}

/**
 * Whether completing this type requires an authenticated portal session.
 *
 * @param string $action_type Card type.
 * @return string none|token|wp_login
 */
function mankai_conv_card_auth_required_for_type( $action_type ) {
	unset( $action_type );
	return 'wp_login';
}

/**
 * Seconds until a card may be nudged again, or 0.
 *
 * @param array<string,mixed> $card Card row.
 * @return int
 */
function mankai_conv_card_nudge_wait_seconds( array $card ) {
	$at = trim( (string) ( $card['last_nudged_at'] ?? '' ) );
	if ( '' === $at ) {
		return 0;
	}
	$ts = strtotime( $at . ' UTC' );
	if ( ! $ts ) {
		return 0;
	}
	$wait = (int) MANKAI_CONV_NUDGE_INTERVAL - ( time() - $ts );
	return $wait > 0 ? $wait : 0;
}

/**
 * An object row the `mankai_conv_pre_card_object` filter answers with in place of the database, or null.
 *
 * The filter lets the automated tests stand in for invoices, quotes, documents and the like without a
 * database. Nothing in the plugin hooks it.
 *
 * @param string $object_type Object type.
 * @param int    $object_id   Object ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_card_preset_object( $object_type, $object_id ) {
	$object_type = sanitize_key( (string) $object_type );
	$object_id   = absint( $object_id );
	if ( ! $object_type || ! $object_id ) {
		return null;
	}
	$row = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_card_object', null, $object_type, $object_id ) : null;
	return is_array( $row ) ? $row : null;
}

/**
 * Whether the object belongs to this conversation's contact (or test owner).
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param string              $object_type  Object type.
 * @param int                 $object_id    Object ID.
 * @return bool
 */
function mankai_conv_card_object_belongs_to_contact( array $conversation, $object_type, $object_id ) {
	$object_type = sanitize_key( (string) $object_type );
	$object_id   = absint( $object_id );
	if ( 'page' === $object_type || 'custom' === $object_type ) {
		return true;
	}
	if ( ! $object_id ) {
		return false;
	}
	$preset = mankai_conv_card_preset_object( $object_type, $object_id );
	if ( is_array( $preset ) ) {
		$want = absint( $conversation['contact_id'] ?? 0 );
		if ( ! empty( $preset['foreign'] ) ) {
			return false;
		}
		if ( $want && isset( $preset['contact_id'] ) ) {
			return absint( $preset['contact_id'] ) === $want;
		}
		return empty( $preset['foreign'] );
	}

	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	$user_id    = 0;
	if ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) ) {
			$user_id = absint( $contact['wp_user_id'] ?? 0 );
		}
	}
	if ( ! $user_id && function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( mankai_conv_get_participants( absint( $conversation['id'] ?? 0 ), 'client' ) as $part ) {
			$user_id = absint( $part['user_id'] ?? 0 );
			if ( $user_id ) {
				break;
			}
		}
	}
	if ( ! $user_id && ! $contact_id ) {
		return false;
	}

	$owner_user = 0;
	if ( function_exists( 'get_post_meta' ) ) {
		$owner_user = absint( get_post_meta( $object_id, 'mankai_client_user_id', true ) );
	}
	if ( $user_id && $owner_user ) {
		return $owner_user === $user_id;
	}
	return false;
}

/**
 * Domain-truth snapshot for a card object.
 *
 * @param string $action_type Card type.
 * @param string $object_type Object type.
 * @param int    $object_id   Object ID.
 * @return array{done:bool,usable:bool,label:string,reason:string}
 */
function mankai_conv_card_object_task_state( $action_type, $object_type, $object_id ) {
	$action_type = sanitize_key( (string) $action_type );
	$object_type = sanitize_key( (string) $object_type );
	$object_id   = absint( $object_id );
	$empty       = array(
		'done'   => false,
		'usable' => false,
		'label'  => '',
		'reason' => '',
	);
	$preset      = $object_id ? mankai_conv_card_preset_object( $object_type, $object_id ) : null;
	if ( is_array( $preset ) ) {
		$done   = ! empty( $preset['done'] );
		$usable = array_key_exists( 'usable', $preset ) ? (bool) $preset['usable'] : ! $done;
		return array(
			'done'   => $done,
			'usable' => $usable && ! $done,
			'label'  => sanitize_text_field( (string) ( $preset['label'] ?? '' ) ),
			'reason' => $done ? (string) ( $preset['reason'] ?? 'already_done' ) : (string) ( $preset['reason'] ?? '' ),
		);
	}

	if ( 'custom' === $action_type ) {
		$empty['usable'] = true;
		$empty['label']  = __( 'Custom action', 'mankai-crm' );
		return $empty;
	}
	if ( ! $object_id ) {
		$empty['reason'] = 'missing_object';
		return $empty;
	}

	if ( in_array( $action_type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) && function_exists( 'mankai_portal_calc_remaining' ) ) {
		$remaining = (float) mankai_portal_calc_remaining( $object_id );
		$total     = 0.0;
		if ( function_exists( 'mankai_portal_get_billable_total_amount' ) ) {
			$total = (float) mankai_portal_get_billable_total_amount( $object_id );
		}
		$due = $remaining;
		if ( 'pay_retainer' === $action_type && function_exists( 'mankai_portal_unpaid_retainer_amount' ) ) {
			$due = (float) mankai_portal_unpaid_retainer_amount( $object_id );
		}
		$done            = $due <= 0.009;
		$empty['done']   = $done;
		$empty['usable'] = ! $done;
		$empty['reason'] = $done ? 'already_paid' : '';
		$empty['label']  = mankai_conv_card_staff_named_pay_label( $object_id, $due, $total );
		return $empty;
	}

	if ( 'approve_quote' === $action_type && function_exists( 'mankai_quote_get' ) ) {
		$quote           = mankai_quote_get( $object_id );
		$status          = is_array( $quote ) ? sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ) : '';
		$done            = in_array( $status, array( 'approved', 'accepted' ), true );
		$empty['done']   = $done;
		$empty['usable'] = is_array( $quote ) && ! $done;
		$empty['reason'] = $done ? 'already_approved' : ( is_array( $quote ) ? '' : 'missing_object' );
		$empty['label']  = is_array( $quote )
			? sanitize_text_field( (string) ( $quote['title'] ?? ( 'Quote #' . $object_id ) ) )
			: '';
		return $empty;
	}

	if ( 'sign_contract' === $action_type && function_exists( 'mankai_portal_doc_is_signed' ) ) {
		$signed          = mankai_portal_doc_is_signed( $object_id );
		$empty['done']   = (bool) $signed;
		$empty['usable'] = ! $signed;
		$empty['reason'] = $signed ? 'already_signed' : '';
		$empty['label']  = mankai_conv_card_staff_contract_label( $object_id );
		return $empty;
	}

	if ( 'complete_questionnaire' === $action_type && function_exists( 'get_post_meta' ) ) {
		$done            = (bool) get_post_meta( $object_id, 'mankai_questionnaire_completed', true )
			|| (bool) get_post_meta( $object_id, 'mankai_questionnaire_portal_completed', true );
		$empty['done']   = $done;
		$empty['usable'] = ! $done;
		$empty['reason'] = $done ? 'already_completed' : '';
		$empty['label']  = function_exists( 'get_the_title' ) ? (string) get_the_title( $object_id ) : ( 'Questionnaire #' . $object_id );
		return $empty;
	}

	if ( in_array( $action_type, array( 'choose_date', 'finish_booking' ), true ) && function_exists( 'get_post_meta' ) ) {
		$status          = sanitize_key( (string) get_post_meta( $object_id, 'mankai_session_status', true ) );
		$booked          = in_array( $status, array( 'booked', 'confirmed', 'completed' ), true )
			|| (bool) get_post_meta( $object_id, '_mankai_booked_at', true );
		$empty['done']   = $booked;
		$empty['usable'] = ! $booked;
		$empty['reason'] = $booked ? 'already_booked' : '';
		$empty['label']  = function_exists( 'get_the_title' ) ? (string) get_the_title( $object_id ) : ( 'Session #' . $object_id );
		return $empty;
	}

	if ( 'select_photos' === $action_type && function_exists( 'get_post_meta' ) ) {
		$done            = (bool) get_post_meta( $object_id, 'mankai_selections_submitted', true );
		$empty['done']   = $done;
		$empty['usable'] = ! $done;
		$empty['reason'] = $done ? 'already_selected' : '';
		$empty['label']  = function_exists( 'get_the_title' ) ? (string) get_the_title( $object_id ) : ( 'Gallery #' . $object_id );
		return $empty;
	}

	$empty['reason'] = 'unresolvable';
	return $empty;
}

/**
 * Whether the underlying task is already done (reconcile / refuse-create).
 *
 * @param array<string,mixed> $card Card row.
 * @return bool
 */
function mankai_conv_card_object_is_done( array $card ) {
	return ! empty(
		mankai_conv_card_object_task_state(
			(string) ( $card['action_type'] ?? '' ),
			(string) ( $card['object_type'] ?? '' ),
			absint( $card['object_id'] ?? 0 )
		)['done']
	);
}

/**
 * Whether a live client on this conversation can authenticate to the portal.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @return bool
 */
function mankai_conv_card_recipient_can_authenticate( array $conversation ) {
	$state = sanitize_key( (string) ( $conversation['identity_state'] ?? '' ) );
	if ( in_array( $state, array( 'verified', 'staff_linked' ), true ) ) {
		return true;
	}
	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	if ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) && absint( $contact['wp_user_id'] ?? 0 ) ) {
			return true;
		}
	}
	if ( function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( mankai_conv_get_participants( absint( $conversation['id'] ?? 0 ), 'client' ) as $part ) {
			if ( absint( $part['user_id'] ?? 0 ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Objects the composer may attach to a card. Never a global search.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $action_type     Card type.
 * @param int    $session_id      Optional session to scope objects to.
 * @return array<int, array{id:int,type:string,label:string,usable:bool,reason:string}>
 */
function mankai_conv_card_staff_objects( $conversation_id, $action_type, $session_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$action_type     = sanitize_key( (string) $action_type );
	$session_id      = absint( $session_id );
	$conversation    = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $conversation ) ) {
		return array();
	}
	$object_type = mankai_conv_card_object_type_for_action( $action_type );
	$out         = array();
	$bag         = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_card_objects', null, $object_type ) : null;
	if ( is_array( $bag ) ) {
		foreach ( $bag as $id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = absint( $id );
			if ( ! $id || ! mankai_conv_card_object_belongs_to_contact( $conversation, $object_type, $id ) ) {
				continue;
			}
			$state = mankai_conv_card_object_task_state( $action_type, $object_type, $id );
			$out[] = mankai_conv_card_staff_with_milestone_invoices(
				array(
					'id'     => $id,
					'type'   => $object_type,
					'label'  => $state['label'] ? $state['label'] : ( '#' . $id ),
					'usable' => ! empty( $state['usable'] ),
					'reason' => (string) $state['reason'],
				),
				$action_type,
				$row
			);
		}
		return mankai_conv_card_staff_maybe_scope_objects( $out, $conversation_id, $action_type, $session_id );
	}

	if ( 'custom' === $action_type ) {
		return array();
	}
	return mankai_conv_card_staff_maybe_scope_objects(
		mankai_conv_card_staff_objects_from_wp( $conversation, $action_type, $object_type ),
		$conversation_id,
		$action_type,
		$session_id
	);
}

/**
 * Apply session scoping when the composer is bound to a session.
 *
 * @param array<int, array<string,mixed>> $objects         Contact-scoped objects.
 * @param int                             $conversation_id Conversation ID.
 * @param string                          $action_type     Card type.
 * @param int                             $session_id      Session post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_card_staff_maybe_scope_objects( array $objects, $conversation_id, $action_type, $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return $objects;
	}
	return mankai_conv_card_staff_filter_objects_for_session( $objects, $session_id, $action_type, $conversation_id );
}

/**
 * Whether a composer object belongs to this session.
 *
 * @param string $object_type Object type.
 * @param int    $object_id   Object ID.
 * @param int    $session_id  Session post ID.
 * @param int[]  $child_ids   Precomputed child object IDs.
 * @return bool
 */
function mankai_conv_card_staff_object_belongs_to_session( $object_type, $object_id, $session_id, array $child_ids = array() ) {
	$object_type = sanitize_key( (string) $object_type );
	$object_id   = absint( $object_id );
	$session_id  = absint( $session_id );
	if ( ! $object_id || ! $session_id ) {
		return false;
	}
	if ( $object_id === $session_id ) {
		return true;
	}

	$preset = mankai_conv_card_preset_object( $object_type, $object_id );
	if ( is_array( $preset ) ) {
		if ( isset( $preset['session_id'] ) ) {
			return absint( $preset['session_id'] ) === $session_id;
		}
		return empty( $preset['foreign_session'] ) && $object_id === $session_id;
	}

	if ( in_array( $object_id, array_map( 'absint', $child_ids ), true ) ) {
		return true;
	}

	if ( function_exists( 'mankai_portal_session_action_card_belongs' ) ) {
		return (bool) mankai_portal_session_action_card_belongs(
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'session_id'  => 0,
				'project_id'  => 0,
			),
			$session_id,
			$child_ids
		);
	}

	if ( function_exists( 'get_post_meta' ) ) {
		foreach ( array( 'session_id', 'project_id', 'mankai_invoice_source_project_id', 'converted_to' ) as $key ) {
			if ( absint( get_post_meta( $object_id, mankai_portal_meta_key( $key ), true ) ) === $session_id ) {
				return true;
			}
		}
		if ( absint( get_post_meta( $session_id, '_mankai_source_quote_id', true ) ) === $object_id ) {
			return true;
		}
		if ( absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) ) === $object_id ) {
			return true;
		}
	}

	return false;
}

/**
 * Keep only objects the current session can actually use.
 *
 * @param array<int, array<string,mixed>> $objects         Contact-scoped objects.
 * @param int                             $session_id      Session post ID.
 * @param string                          $action_type     Card type.
 * @param int                             $conversation_id Conversation ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_card_staff_filter_objects_for_session( array $objects, $session_id, $action_type, $conversation_id = 0 ) {
	$session_id      = absint( $session_id );
	$action_type     = sanitize_key( (string) $action_type );
	$conversation_id = absint( $conversation_id );
	$object_type     = mankai_conv_card_object_type_for_action( $action_type );
	$child_ids       = function_exists( 'mankai_portal_session_action_card_child_ids' )
		? mankai_portal_session_action_card_child_ids( $session_id )
		: array();
	$out             = array();

	foreach ( $objects as $obj ) {
		if ( ! is_array( $obj ) ) {
			continue;
		}
		$id   = absint( $obj['id'] ?? 0 );
		$type = sanitize_key( (string) ( $obj['type'] ?? $object_type ) );
		if ( ! $id ) {
			continue;
		}

		if ( 'pay_invoice' === $action_type && ! empty( $obj['needs_milestone'] ) && $id === $session_id ) {
			foreach ( (array) ( $obj['milestone_invoices'] ?? array() ) as $inv ) {
				if ( ! is_array( $inv ) || empty( $inv['usable'] ) ) {
					continue;
				}
				$iid = absint( $inv['id'] ?? 0 );
				if ( ! $iid ) {
					continue;
				}
				$out[] = array(
					'id'     => $iid,
					'type'   => 'invoice',
					'label'  => sanitize_text_field( (string) ( $inv['label'] ?? '' ) ),
					'usable' => true,
					'reason' => '',
				);
			}
			continue;
		}

		if ( 'pay_invoice' === $action_type && $id === $session_id ) {
			continue;
		}

		if ( in_array( $action_type, array( 'pay_retainer', 'pay_balance' ), true ) ) {
			if ( $id !== $session_id ) {
				continue;
			}
			if ( function_exists( 'mankai_conv_card_staff_pay_requires_milestone_choice' )
				&& mankai_conv_card_staff_pay_requires_milestone_choice( $action_type, $type ? $type : 'invoice', $id ) ) {
				continue;
			}
		}

		if ( ! mankai_conv_card_staff_object_belongs_to_session( $type, $id, $session_id, $child_ids ) ) {
			continue;
		}

		if ( empty( $obj['usable'] ) ) {
			continue;
		}

		if ( $conversation_id && function_exists( 'mankai_conv_card_find_open' ) && mankai_conv_card_find_open( $conversation_id, $action_type, $type, $id ) ) {
			continue;
		}

		$out[] = $obj;
	}

	return $out;
}

/**
 * Whether this action can apply to the session at all (before object listing).
 *
 * @param string $action_type Card type.
 * @param int    $session_id  Session post ID.
 * @return bool
 */
function mankai_conv_card_staff_session_action_applicable( $action_type, $session_id ) {
	$action_type = sanitize_key( (string) $action_type );
	$session_id  = absint( $session_id );
	if ( ! $session_id ) {
		return true;
	}
	if ( true === ( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_card_action_applicable', null, $action_type, $session_id ) : null ) ) {
		return true;
	}

	if ( 'sign_contract' === $action_type ) {
		$signed = function_exists( 'mankai_portal_doc_entity_has_signed_contract' )
			? (bool) mankai_portal_doc_entity_has_signed_contract( $session_id )
			: ( function_exists( 'get_post_meta' ) && (bool) get_post_meta( $session_id, 'mankai_contract_signed', true ) );
		if ( $signed ) {
			return false;
		}
		$has = function_exists( 'mankai_portal_doc_entity_has_contract_instance' )
			? (bool) mankai_portal_doc_entity_has_contract_instance( $session_id )
			: false;
		$req = function_exists( 'mankai_portal_session_is_contract_required' )
			? (bool) mankai_portal_session_is_contract_required( $session_id )
			: false;
		if ( ! $req && function_exists( 'get_post_meta' ) && function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
			$key = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
			$st  = $key ? mankai_portal_get_session_type_by_key( $key ) : null;
			$req = is_array( $st ) && ! empty( $st['contract_required'] );
		}
		return $has || $req;
	}

	if ( in_array( $action_type, array( 'pay_retainer', 'pay_balance' ), true )
		&& function_exists( 'mankai_conv_card_staff_pay_requires_milestone_choice' )
		&& mankai_conv_card_staff_pay_requires_milestone_choice( $action_type, 'invoice', $session_id ) ) {
		return false;
	}

	if ( 'complete_questionnaire' === $action_type ) {
		$done = false;
		$ref  = '';
		$req  = false;
		if ( function_exists( 'get_post_meta' ) ) {
			$done = (bool) get_post_meta( $session_id, 'mankai_questionnaire_completed', true )
				|| (bool) get_post_meta( $session_id, 'mankai_questionnaire_portal_completed', true );
			$ref  = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
			$key  = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
			if ( $key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
				$st  = mankai_portal_get_session_type_by_key( $key );
				$req = is_array( $st ) && ! empty( $st['questionnaire_required'] );
			}
		}
		if ( $done ) {
			return false;
		}
		return $req || ( '' !== $ref && '0' !== $ref );
	}

	return true;
}

/**
 * Actions the session composer may offer right now.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $session_id      Session post ID. When set, only usable session actions.
 * @return array<int, array{type:string,label:string,objects:array<int,array<string,mixed>>}>
 */
function mankai_conv_card_staff_available_actions( $conversation_id, $session_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$session_id      = absint( $session_id );
	$types           = function_exists( 'mankai_conv_card_action_types' ) ? mankai_conv_card_action_types() : array();
	$out             = array();
	foreach ( $types as $type ) {
		if ( $session_id && ! mankai_conv_card_staff_session_action_applicable( $type, $session_id ) ) {
			continue;
		}
		$objects = mankai_conv_card_staff_objects( $conversation_id, $type, $session_id );
		if ( $session_id && 'custom' !== $type && empty( $objects ) ) {
			continue;
		}
		$out[] = array(
			'type'    => $type,
			'label'   => ( 'custom' === $type )
				? __( 'Custom task', 'mankai-crm' )
				: ( function_exists( 'mankai_conv_card_cta_label' )
					? mankai_conv_card_cta_label( array( 'action_type' => $type ) )
					: $type ),
			'objects' => $objects,
		);
	}
	return $out;
}

/**
 * Fill object_id from the session when the composer did not ask.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            Composer args.
 * @return int
 */
function mankai_conv_card_staff_resolve_object_id( $conversation_id, array $args ) {
	$object_id   = absint( $args['object_id'] ?? 0 );
	$session_id  = absint( $args['session_id'] ?? 0 );
	$action_type = sanitize_key( (string) ( $args['action_type'] ?? '' ) );
	if ( $object_id || ! $session_id || ! $action_type || 'custom' === $action_type ) {
		return $object_id;
	}
	$allowed = mankai_conv_card_staff_objects( $conversation_id, $action_type, $session_id );
	if ( empty( $allowed ) ) {
		return 0;
	}
	if ( 'pay_invoice' === $action_type && count( $allowed ) !== 1 ) {
		return 0;
	}
	return absint( $allowed[0]['id'] ?? 0 );
}

/**
 * Contact-scoped WP objects for the composer picker.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @param string              $action_type  Card type.
 * @param string              $object_type  Object type.
 * @return array<int, array{id:int,type:string,label:string,usable:bool,reason:string}>
 */
function mankai_conv_card_staff_objects_from_wp( array $conversation, $action_type, $object_type ) {
	if ( ! function_exists( 'get_posts' ) ) {
		return array();
	}
	$user_id    = 0;
	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	if ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) ) {
			$user_id = absint( $contact['wp_user_id'] ?? 0 );
		}
	}
	if ( ! $user_id && function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( mankai_conv_get_participants( absint( $conversation['id'] ?? 0 ), 'client' ) as $part ) {
			$user_id = absint( $part['user_id'] ?? 0 );
			if ( $user_id ) {
				break;
			}
		}
	}
	if ( ! $user_id ) {
		return array();
	}

	$ids = array();
	if ( 'approve_quote' === $action_type && defined( 'MANKAI_QUOTE_CPT' ) ) {
		$ids = mankai_conv_card_staff_posts_for_user( $user_id, MANKAI_QUOTE_CPT );
	} elseif ( in_array( $action_type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) ) {
		$ids = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? mankai_conv_card_staff_posts_for_user( $user_id, MANKAI_PORTAL_SESSION_CPT ) : array();
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
			foreach ( mankai_conv_card_staff_posts_for_user( $user_id, MANKAI_PORTAL_INVOICE_CPT ) as $invoice_id ) {
				if ( mankai_conv_card_staff_is_milestone_invoice_post( $invoice_id ) ) {
					continue;
				}
				$ids[] = $invoice_id;
			}
		}
	} elseif ( in_array( $action_type, array( 'choose_date', 'finish_booking', 'complete_questionnaire', 'sign_contract' ), true ) ) {
		$ids = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? mankai_conv_card_staff_posts_for_user( $user_id, MANKAI_PORTAL_SESSION_CPT ) : array();
	} elseif ( 'select_photos' === $action_type && defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		$ids = mankai_conv_card_staff_posts_for_user( $user_id, MANKAI_PORTAL_GALLERY_CPT );
	}

	$out = array();
	foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
		if ( ! $id ) {
			continue;
		}
		$state = mankai_conv_card_object_task_state( $action_type, $object_type, $id );
		$out[] = mankai_conv_card_staff_with_milestone_invoices(
			array(
				'id'     => $id,
				'type'   => $object_type,
				'label'  => $state['label'] ? $state['label'] : ( '#' . $id ),
				'usable' => ! empty( $state['usable'] ),
				'reason' => (string) $state['reason'],
			),
			$action_type
		);
	}
	return mankai_conv_card_staff_distinct_labels( $out, $action_type );
}

/**
 * Display name for a pay object or invoice. Prefer the stored title, never a bare number.
 *
 * @param int    $object_id Post ID.
 * @param string $fallback  Used only when the post has no title.
 * @return string
 */
function mankai_conv_card_staff_object_name( $object_id, $fallback = '' ) {
	$object_id = absint( $object_id );
	$name      = '';
	if ( $object_id && function_exists( 'get_the_title' ) ) {
		$name = sanitize_text_field( trim( (string) get_the_title( $object_id ) ) );
	}
	if ( '' !== $name ) {
		// Titles come texturized ("&#8211;"); the composer shows plain text.
		$name = sanitize_text_field( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
	if ( '' !== $name ) {
		return $name;
	}
	$fallback = sanitize_text_field( (string) $fallback );
	return '' !== $fallback ? $fallback : __( 'Untitled invoice', 'mankai-crm' );
}

/**
 * Composer label for a payable job or invoice. Name first; remaining is secondary.
 *
 * @param int   $object_id Post ID.
 * @param float $remaining Open balance.
 * @param float $total     Billable total.
 * @return string
 */
function mankai_conv_card_staff_named_pay_label( $object_id, $remaining, $total ) {
	$name = mankai_conv_card_staff_object_name( $object_id );
	// Both figures come off this one object, so they are in its currency --
	// letting the formatter fall back to the site default mislabels every
	// non-default job.
	$cur = mankai_conv_card_entity_currency( $object_id );
	$rem = mankai_conv_card_pay_format_amount( $remaining, $cur ); // Plain text: the composer shows labels with textContent.
	$tot = mankai_conv_card_pay_format_amount( $total, $cur );
	if ( (float) $total > 0 ) {
		return sprintf(
			/* translators: 1: invoice or job name, 2: remaining amount, 3: total amount */
			__( '%1$s, %2$s of %3$s remaining', 'mankai-crm' ),
			$name,
			$rem,
			$tot
		);
	}
	return $name;
}

/**
 * Whether a mankai_crm_invoice post is a project-milestone bill (shown under the job, not as its own object).
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_conv_card_staff_is_milestone_invoice_post( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id || ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	$itype = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true ) );
	$ms    = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' )
		? sanitize_key( (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE )
		: 'project_milestone';
	return '' !== $itype && $itype === $ms;
}

/**
 * Pay cards against a milestone-billed project must pick a specific milestone invoice.
 *
 * @param string $action_type Card type.
 * @param string $object_type Object type.
 * @param int    $object_id   Selected object (job or invoice).
 * @return bool
 */
function mankai_conv_card_staff_pay_requires_milestone_choice( $action_type, $object_type, $object_id ) {
	if ( ! function_exists( 'mankai_conv_card_is_pay_action' ) || ! mankai_conv_card_is_pay_action( $action_type ) ) {
		return false;
	}
	$object_id = absint( $object_id );
	if ( ! $object_id ) {
		return false;
	}
	$preset = mankai_conv_card_preset_object( $object_type, $object_id );
	if ( is_array( $preset ) ) {
		return ! empty( $preset['needs_milestone'] );
	}
	return function_exists( 'mankai_portal_project_entity_uses_milestone_billing' )
		&& mankai_portal_project_entity_uses_milestone_billing( $object_id );
}

/**
 * Linked milestone invoices for a project, labeled by invoice (or milestone) name.
 *
 * @param int $project_id Project post ID.
 * @return array<int, array{id:int,label:string,usable:bool,reason:string}>
 */
function mankai_conv_card_staff_milestone_invoices_for_project( $project_id ) {
	$project_id = absint( $project_id );
	$out        = array();
	if ( ! $project_id || ! function_exists( 'mankai_portal_get_project_milestones' ) ) {
		return $out;
	}
	if ( function_exists( 'mankai_portal_project_repair_stale_milestone_invoice_ids' ) ) {
		mankai_portal_project_repair_stale_milestone_invoice_ids( $project_id );
	}
	foreach ( (array) mankai_portal_get_project_milestones( $project_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$invoice_id = absint( $row['invoice_id'] ?? 0 );
		if ( ! $invoice_id ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_milestone_invoice_post_is_linkable' ) && ! mankai_portal_milestone_invoice_post_is_linkable( $invoice_id ) ) {
			continue;
		}
		$ms_title  = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		$remaining = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $invoice_id ) : 0.0;
		$done      = $remaining <= 0.009;
		$label     = mankai_conv_card_staff_object_name( $invoice_id, $ms_title );
		if ( ! $done ) {
			$label = sprintf(
				/* translators: 1: invoice name, 2: remaining amount */
				__( '%1$s, %2$s remaining', 'mankai-crm' ),
				$label,
				mankai_conv_card_pay_format_amount( $remaining, mankai_conv_card_entity_currency( $invoice_id ) )
			);
		}
		$out[] = array(
			'id'     => $invoice_id,
			'label'  => $label,
			'usable' => ! $done,
			'reason' => $done ? 'already_paid' : '',
		);
	}
	return $out;
}

/**
 * Attach the hidden milestone-invoice picker payload to a composer object.
 *
 * @param array<string,mixed>      $item        Object row.
 * @param string                   $action_type Card type.
 * @param array<string,mixed>|null $test_row    Injected test object, if any.
 * @return array<string,mixed>
 */
function mankai_conv_card_staff_with_milestone_invoices( array $item, $action_type, $test_row = null ) {
	if ( ! function_exists( 'mankai_conv_card_is_pay_action' ) || ! mankai_conv_card_is_pay_action( $action_type ) ) {
		return $item;
	}

	$needs    = false;
	$invoices = array();
	if ( is_array( $test_row ) ) {
		$needs = ! empty( $test_row['needs_milestone'] ) || ! empty( $test_row['milestone_invoices'] );
		if ( ! empty( $test_row['milestone_invoices'] ) && is_array( $test_row['milestone_invoices'] ) ) {
			foreach ( $test_row['milestone_invoices'] as $inv ) {
				if ( ! is_array( $inv ) ) {
					continue;
				}
				$iid = absint( $inv['id'] ?? 0 );
				if ( ! $iid ) {
					continue;
				}
				$label = sanitize_text_field( (string) ( $inv['label'] ?? '' ) );
				if ( '' === $label ) {
					$label = __( 'Untitled invoice', 'mankai-crm' );
				}
				$invoices[] = array(
					'id'     => $iid,
					'label'  => $label,
					'usable' => array_key_exists( 'usable', $inv ) ? (bool) $inv['usable'] : true,
					'reason' => (string) ( $inv['reason'] ?? '' ),
				);
			}
		}
	} else {
		$needs = function_exists( 'mankai_portal_project_entity_uses_milestone_billing' )
			&& mankai_portal_project_entity_uses_milestone_billing( absint( $item['id'] ?? 0 ) );
		if ( $needs ) {
			$invoices = mankai_conv_card_staff_milestone_invoices_for_project( absint( $item['id'] ?? 0 ) );
		}
	}

	if ( ! $needs ) {
		return $item;
	}

	$item['needs_milestone']    = true;
	$item['milestone_invoices'] = $invoices;
	return $item;
}

/**
 * Returns post IDs of one type linked to a client.
 *
 * @param int    $user_id   Client WP user.
 * @param string $post_type CPT.
 * @return int[]
 */
function mankai_conv_card_staff_posts_for_user( $user_id, $post_type ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! function_exists( 'get_posts' ) ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 40,
			'fields'         => 'ids',
			'meta_key'       => 'mankai_client_user_id',
			'meta_value'     => (string) $user_id,
		)
	);
	return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
}

/**
 * Preview + validation for the composer. Does not write.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            action_type, object_type, object_id, cta_url.
 * @return array<string,mixed>
 */
function mankai_conv_card_staff_preview( $conversation_id, array $args = array() ) {
	$conversation_id = absint( $conversation_id );
	$action_type     = sanitize_key( (string) ( $args['action_type'] ?? '' ) );
	$object_type     = sanitize_key( (string) ( $args['object_type'] ?? '' ) );
	$session_id      = absint( $args['session_id'] ?? 0 );
	$object_id       = absint( $args['object_id'] ?? 0 );
	if ( ! $object_id ) {
		$object_id = mankai_conv_card_staff_resolve_object_id( $conversation_id, $args );
	}
	if ( '' === $object_type ) {
		$object_type = mankai_conv_card_object_type_for_action( $action_type );
	}

	$result = array(
		'ok'            => false,
		'reason'        => '',
		'label'         => '',
		'usable'        => false,
		'auth_required' => mankai_conv_card_auth_required_for_type( $action_type ),
		'can_auth'      => false,
		'auth_message'  => '',
	);

	if ( ! in_array( $action_type, function_exists( 'mankai_conv_card_action_types' ) ? mankai_conv_card_action_types() : array(), true ) ) {
		$result['reason'] = 'unknown_type';
		return $result;
	}

	$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $conversation_id ) : null;
	if ( ! is_array( $conversation ) ) {
		$result['reason'] = 'missing_conversation';
		return $result;
	}

	$result['can_auth'] = mankai_conv_card_recipient_can_authenticate( $conversation );
	if ( 'wp_login' === $result['auth_required'] && ! $result['can_auth'] ) {
		$result['reason']       = 'cannot_authenticate';
		$result['auth_message'] = __( 'This client does not have a portal login. The CTA would hit a sign-in wall they cannot pass. Create a client account, or wait until they verify, before sending this card.', 'mankai-crm' );
		return $result;
	}

	if ( $session_id && ! mankai_conv_card_staff_session_action_applicable( $action_type, $session_id ) ) {
		$result['reason'] = 'not_available';
		return $result;
	}

	if ( 'custom' === $action_type ) {
		$result['ok']     = true;
		$result['usable'] = true;
		$result['label']  = __( 'Custom action', 'mankai-crm' );
		return $result;
	}

	if ( ! $object_id ) {
		$result['reason'] = 'pay_invoice' === $action_type && $session_id
			? 'choose_invoice'
			: 'missing_object';
		return $result;
	}
	if ( ! mankai_conv_card_object_belongs_to_contact( $conversation, $object_type, $object_id ) ) {
		$result['reason'] = 'not_owned';
		return $result;
	}
	if ( $session_id ) {
		$allowed = false;
		foreach ( mankai_conv_card_staff_objects( $conversation_id, $action_type, $session_id ) as $row ) {
			if ( absint( $row['id'] ?? 0 ) === $object_id ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed ) {
			$result['reason'] = 'not_in_session';
			return $result;
		}
	}

	if ( mankai_conv_card_staff_pay_requires_milestone_choice( $action_type, $object_type, $object_id ) ) {
		$result['reason'] = 'choose_milestone_invoice';
		$result['label']  = __( 'Choose which milestone invoice.', 'mankai-crm' );
		return $result;
	}

	$state            = mankai_conv_card_object_task_state( $action_type, $object_type, $object_id );
	$result['label']  = $state['label'];
	$result['usable'] = $state['usable'];
	$result['reason'] = $state['usable'] ? '' : ( $state['reason'] ? $state['reason'] : 'unusable' );
	$result['ok']     = (bool) $state['usable'];
	return $result;
}

/**
 * Production staff create. Refuses unusable cards. Never auto-nudges a duplicate.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            Same keys as create, plus notify_mode.
 * @return array{ok:bool,card_id:int,reason:string,preview:array<string,mixed>}
 */
function mankai_conv_card_staff_create( $conversation_id, array $args = array() ) {
	$conversation_id = absint( $conversation_id );
	$preview         = mankai_conv_card_staff_preview( $conversation_id, $args );
	$fail            = array(
		'ok'      => false,
		'card_id' => 0,
		'reason'  => (string) ( $preview['reason'] ?? 'refused' ),
		'preview' => $preview,
	);
	if ( empty( $preview['ok'] ) ) {
		return $fail;
	}

	$action_type = sanitize_key( (string) ( $args['action_type'] ?? '' ) );
	$object_type = sanitize_key( (string) ( $args['object_type'] ?? '' ) );
	$session_id  = absint( $args['session_id'] ?? 0 );
	$object_id   = absint( $args['object_id'] ?? 0 );
	if ( ! $object_id ) {
		$object_id = mankai_conv_card_staff_resolve_object_id( $conversation_id, $args );
	}
	if ( '' === $object_type ) {
		$object_type = mankai_conv_card_object_type_for_action( $action_type );
	}

	if ( function_exists( 'mankai_conv_card_find_open' ) && $object_id && 'custom' !== $action_type ) {
		$existing = mankai_conv_card_find_open( $conversation_id, $action_type, $object_type, $object_id );
		if ( $existing ) {
			$fail['reason']  = 'already_open';
			$fail['card_id'] = $existing;
			return $fail;
		}
	}

	$mode   = sanitize_key( (string) ( $args['notify_mode'] ?? 'now' ) );
	$notify = 1;
	if ( 'none' === $mode ) {
		$notify = 0;
	}

	if ( 'custom' === $action_type ) {
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$body  = function_exists( 'sanitize_textarea_field' )
			? sanitize_textarea_field( (string) ( $args['body'] ?? '' ) )
			: sanitize_text_field( (string) ( $args['body'] ?? '' ) );
		if ( '' === $title ) {
			$title = sanitize_text_field( $body );
		}
		if ( '' === $title ) {
			$title = __( 'Client task', 'mankai-crm' );
		}
		$cta_label = sanitize_text_field( (string) ( $args['cta_label'] ?? '' ) );
		if ( '' === $cta_label ) {
			$cta_label = __( 'Mark done', 'mankai-crm' );
		}
		$create = array(
			'action_type'     => 'custom',
			'title'           => $title,
			'body'            => $body,
			'due_at'          => $args['due_at'] ?? null,
			'cta_label'       => $cta_label,
			'cta_url'         => (string) ( $args['cta_url'] ?? '' ),
			'notify'          => $notify,
			'auth_required'   => mankai_conv_card_auth_required_for_type( 'custom' ),
			'created_by_type' => 'staff',
			'created_by_id'   => function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0,
			'meta'            => array( 'source' => 'staff_task' ),
		);
		if ( $session_id ) {
			$create['session_id'] = $session_id;
			if ( empty( $args['project_id'] ) ) {
				$create['project_id'] = $session_id;
			}
		}
		if ( ! empty( $args['project_id'] ) ) {
			$create['project_id'] = absint( $args['project_id'] );
		}
		$card_id = function_exists( 'mankai_conv_card_create' ) ? mankai_conv_card_create( $conversation_id, $create ) : 0;
		if ( ! $card_id ) {
			$fail['reason'] = 'create_failed';
			return $fail;
		}
		return array(
			'ok'      => true,
			'card_id' => $card_id,
			'reason'  => '',
			'preview' => $preview,
		);
	}

	$kind = function_exists( 'mankai_portal_obligation_kind_from_action_type' )
		? mankai_portal_obligation_kind_from_action_type( $action_type )
		: '';
	if ( $kind && function_exists( 'mankai_portal_obligation_remind' ) ) {
		$entity_id = $object_id;
		if ( in_array( $kind, array( 'sign', 'questionnaire' ), true ) && $session_id ) {
			$entity_id = $session_id;
		}
		if ( 'custom' === $kind && $session_id ) {
			$entity_id = $session_id;
		}
		if ( 'none' === $mode ) {
			$ensured = function_exists( 'mankai_portal_obligation_ensure' )
				? mankai_portal_obligation_ensure(
					$kind,
					$entity_id,
					array(
						'conversation_id' => $conversation_id,
						'action_type'     => $action_type,
						'title'           => (string) ( $args['title'] ?? '' ),
						'cta_url'         => (string) ( $args['cta_url'] ?? '' ),
						'session_id'      => $session_id,
						'body'            => (string) ( $args['body'] ?? '' ),
					)
				)
				: array( 'ok' => false );
			if ( empty( $ensured['ok'] ) ) {
				$fail['reason'] = (string) ( $ensured['reason'] ?? 'create_failed' );
				return $fail;
			}
			return array(
				'ok'      => true,
				'card_id' => absint( $ensured['card_id'] ?? 0 ),
				'reason'  => '',
				'preview' => $preview,
			);
		}
		$card_title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		if ( '' === $card_title && 'custom' === $kind ) {
			$card_title = sanitize_text_field( (string) ( $args['body'] ?? '' ) );
		}
		$reminded = mankai_portal_obligation_remind(
			$kind,
			$entity_id,
			array(
				'conversation_id' => $conversation_id,
				'action_type'     => $action_type,
				'title'           => $card_title,
				'cta_url'         => (string) ( $args['cta_url'] ?? '' ),
				'session_id'      => $session_id,
				'body'            => (string) ( $args['body'] ?? '' ),
				'skip_nudge'      => true,
				'force'           => true,
			)
		);
		if ( empty( $reminded['ok'] ) ) {
			$fail['card_id'] = absint( $reminded['card_id'] ?? 0 );
			$fail['reason']  = ! empty( $reminded['message'] )
				? (string) $reminded['message']
				: (string) ( $reminded['reason'] ?? 'create_failed' );
			$fail['message'] = $fail['reason'];
			if ( ! empty( $reminded['cooldown'] ) ) {
				$fail['preview']['auth_message'] = $fail['reason'];
			}
			if ( $fail['card_id'] < 1 || ! empty( $reminded['cooldown'] ) ) {
				return $fail;
			}
		}
		return array(
			'ok'      => true,
			'card_id' => absint( $reminded['card_id'] ?? 0 ),
			'reason'  => '',
			'preview' => $preview,
		);
	}
	$args['notify']      = $notify;
	$args['object_type'] = $object_type;
	$args['object_id']   = $object_id;
	if ( $session_id ) {
		$args['session_id'] = $session_id;
		if ( empty( $args['project_id'] ) ) {
			$args['project_id'] = $session_id;
		}
	}
	if ( empty( $args['project_id'] ) && $object_id && function_exists( 'get_post_meta' ) ) {
		$src = absint( get_post_meta( $object_id, 'mankai_invoice_source_project_id', true ) );
		if ( $src ) {
			$args['project_id'] = $src;
		}
	}
	if ( empty( $args['project_id'] ) && in_array( $object_type, array( 'document', 'invoice', 'session' ), true ) ) {
		$args['project_id'] = $object_id;
	}
	$args['auth_required'] = mankai_conv_card_auth_required_for_type( $action_type );
	if ( empty( $args['created_by_type'] ) ) {
		$args['created_by_type'] = 'staff';
	}
	if ( empty( $args['created_by_id'] ) && function_exists( 'get_current_user_id' ) ) {
		$args['created_by_id'] = absint( get_current_user_id() );
	}

	$card_id = function_exists( 'mankai_conv_card_create' ) ? mankai_conv_card_create( $conversation_id, $args ) : 0;
	if ( ! $card_id ) {
		$fail['reason'] = 'create_failed';
		return $fail;
	}

	return array(
		'ok'      => true,
		'card_id' => $card_id,
		'reason'  => '',
		'preview' => $preview,
	);
}

/**
 * Fingerprint used to collapse cards, action items, and synthesized todos.
 *
 * @param array<string,mixed> $item Task row.
 * @return string
 */
function mankai_conv_client_task_fingerprint( array $item ) {
	$type    = sanitize_key( (string) ( $item['action_type'] ?? ( $item['kind'] ?? '' ) ) );
	$oid     = absint( $item['object_id'] ?? ( $item['id'] ?? 0 ) );
	$item_id = sanitize_key( (string) ( $item['item_id'] ?? '' ) );

	if ( function_exists( 'mankai_portal_obligation_fingerprint' ) ) {
		$kind = function_exists( 'mankai_portal_obligation_kind_from_action_type' )
			? mankai_portal_obligation_kind_from_action_type( $type )
			: '';
		if ( '' === $kind && function_exists( 'mankai_portal_obligation_kinds' ) && in_array( $type, mankai_portal_obligation_kinds(), true ) ) {
			$kind = $type;
		}
		if ( $kind ) {
			$entity = $oid;
			if ( 'sign' === $kind ) {
				$pid = absint( $item['project_id'] ?? 0 );
				if ( $pid ) {
					$entity = $pid;
				}
			}
			$fp = mankai_portal_obligation_fingerprint( $kind, $entity, array( 'item_id' => $item_id ) );
			if ( '' !== $fp ) {
				return $fp;
			}
		}
	}

	if ( $type && $oid ) {
		if ( in_array( $type, array( 'pay_invoice', 'pay_retainer', 'pay_balance', 'pay' ), true ) ) {
			return 'pay:' . $oid;
		}
		if ( in_array( $type, array( 'sign_contract', 'sign' ), true ) ) {
			$pid = absint( $item['project_id'] ?? 0 );
			if ( ! $pid ) {
				$pid = $oid;
			}
			return 'sign:' . $pid;
		}
		return $type . ':' . $oid;
	}
	$title = strtolower( trim( (string) ( $item['title'] ?? '' ) ) );
	$title = preg_replace( '/[^a-z0-9]+/', ' ', $title );
	return 'title:' . trim( (string) $title );
}

/**
 * One client task list. Cards win when they cover the same object or title.
 *
 * @param array<int, array<string,mixed>> $cards        Open action cards.
 * @param array<int, array<string,mixed>> $action_items Client-court action items.
 * @param array<int, array<string,mixed>> $synthesized  Unsigned docs / unpaid / etc.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_client_tasks_unify( array $cards, array $action_items, array $synthesized ) {
	$seen = array();
	$out  = array();
	foreach ( $cards as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		$fp = mankai_conv_client_task_fingerprint(
			array(
				'action_type' => $card['action_type'] ?? '',
				'object_id'   => $card['object_id'] ?? 0,
				'project_id'  => $card['project_id'] ?? 0,
				'title'       => $card['title'] ?? '',
				'item_id'     => $card['item_id'] ?? '',
				'kind'        => $card['kind'] ?? '',
			)
		);
		if ( isset( $seen[ $fp ] ) ) {
			continue;
		}
		$seen[ $fp ]    = true;
		$card['source'] = 'card';
		$out[]          = $card;
	}
	foreach ( array_merge( $action_items, $synthesized ) as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$kind = sanitize_key( (string) ( $item['kind'] ?? '' ) );
		if ( '' === $kind && ! empty( $item['pay'] ) ) {
			$kind = 'pay';
		}
		if ( '' === $kind && ( false !== stripos( (string) ( $item['title'] ?? '' ), 'sign' ) ) ) {
			$kind = 'sign_contract';
		}
		$fp = mankai_conv_client_task_fingerprint(
			array(
				'action_type' => $kind ? $kind : ( $item['action_type'] ?? '' ),
				'object_id'   => $item['object_id'] ?? 0,
				'project_id'  => $item['project_id'] ?? 0,
				'title'       => $item['title'] ?? '',
				'item_id'     => $item['item_id'] ?? '',
				'kind'        => $kind,
			)
		);
		if ( isset( $seen[ $fp ] ) ) {
			continue;
		}
		$title_fp = mankai_conv_client_task_fingerprint( array( 'title' => $item['title'] ?? '' ) );
		if ( isset( $seen[ $title_fp ] ) ) {
			continue;
		}
		$seen[ $fp ]       = true;
		$seen[ $title_fp ] = true;
		$item['source']    = isset( $item['pay'] ) || isset( $item['tab'] ) ? 'synthesized' : 'action_item';
		$out[]             = $item;
	}
	return $out;
}

/**
 * Open cards for a contact (or conversation). Used by unify + tests.
 *
 * @param int $contact_id      Contact ID.
 * @param int $conversation_id Optional conversation scope.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_open_cards_for_contact( $contact_id, $conversation_id = 0 ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$contact_id      = absint( $contact_id );
	$conversation_id = absint( $conversation_id );
	$table           = mankai_conv_cards_table();
	$open            = "'" . implode( "','", mankai_conv_card_open_states() ) . "'";
	if ( $conversation_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE conversation_id = %d AND state IN ({$open}) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $open is the fixed quoted list from mankai_conv_card_open_states().
				array( $table, $conversation_id )
			),
			ARRAY_A
		);
	} elseif ( $contact_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE contact_id = %d AND state IN ({$open}) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $open is the fixed quoted list from mankai_conv_card_open_states().
				array( $table, $contact_id )
			),
			ARRAY_A
		);
	} else {
		return array();
	}
	return is_array( $rows ) ? $rows : array();
}

/**
 * Register staff card REST routes.
 *
 * @return void
 */
function mankai_conv_card_staff_rest_register() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/card-objects',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_card_staff_rest_objects',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/card-actions',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_card_staff_rest_actions',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/card-preview',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_card_staff_rest_preview',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/cards',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_card_staff_rest_create',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/cards/(?P<card_id>\d+)/nudge',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_card_staff_rest_nudge',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/cards/(?P<card_id>\d+)/complete',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_card_staff_rest_complete',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/cards/(?P<card_id>\d+)/cancel',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_card_staff_rest_cancel',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
}

/**
 * Returns objects a staff card can attach to.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_objects( $request ) {
	$id         = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$type       = is_object( $request ) && method_exists( $request, 'get_param' ) ? sanitize_key( (string) $request->get_param( 'type' ) ) : '';
	$session_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'session_id' ) ) : 0;
	return new WP_REST_Response( array( 'objects' => mankai_conv_card_staff_objects( $id, $type, $session_id ) ), 200 );
}

/**
 * Returns actions available for a staff card.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_actions( $request ) {
	$id         = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$session_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'session_id' ) ) : 0;
	return new WP_REST_Response( array( 'actions' => mankai_conv_card_staff_available_actions( $id, $session_id ) ), 200 );
}

/**
 * Returns a preview of a staff card before it is created.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_preview( $request ) {
	$id   = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$args = array();
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		$args['action_type'] = (string) $request->get_param( 'action_type' );
		$args['object_type'] = (string) $request->get_param( 'object_type' );
		$args['object_id']   = absint( $request->get_param( 'object_id' ) );
		$args['project_id']  = absint( $request->get_param( 'project_id' ) );
		$args['session_id']  = absint( $request->get_param( 'session_id' ) );
		$args['cta_url']     = (string) $request->get_param( 'cta_url' );
	}
	$preview = mankai_conv_card_staff_preview( $id, $args );
	return new WP_REST_Response( $preview, ! empty( $preview['ok'] ) ? 200 : 400 );
}

/**
 * Creates a card on a conversation.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_create( $request ) {
	$id   = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$args = array();
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		foreach ( array( 'action_type', 'object_type', 'title', 'body', 'cta_label', 'cta_url', 'due_at', 'notify_mode' ) as $key ) {
			$args[ $key ] = (string) $request->get_param( $key );
		}
		$args['object_id']  = absint( $request->get_param( 'object_id' ) );
		$args['project_id'] = absint( $request->get_param( 'project_id' ) );
		$args['session_id'] = absint( $request->get_param( 'session_id' ) );
	}
	$created = mankai_conv_card_staff_create( $id, $args );
	return new WP_REST_Response( $created, ! empty( $created['ok'] ) ? 200 : 400 );
}

/**
 * "Too soon" response when a task was reminded within MANKAI_CONV_NUDGE_INTERVAL.
 *
 * The obligation reminder path forces past its own cooldown, so the per-task
 * wait is enforced here before any reminder is sent.
 *
 * @param array<string,mixed> $card    Card row.
 * @param int                 $card_id Card ID.
 * @return WP_REST_Response|null Null when a reminder may be sent now.
 */
function mankai_conv_card_staff_reminder_wait_response( array $card, $card_id ) {
	$wait = function_exists( 'mankai_conv_card_nudge_wait_seconds' ) ? mankai_conv_card_nudge_wait_seconds( $card ) : 0;
	if ( $wait <= 0 ) {
		return null;
	}
	$hours = max( 1, (int) ceil( $wait / 3600 ) );
	return new WP_REST_Response(
		array(
			'ok'      => false,
			'card_id' => absint( $card_id ),
			'reason'  => 'nudge_interval',
			'message' => sprintf(
				/* translators: %d: hours remaining */
				( 1 === $hours ? __( 'You can send another reminder in about %d hour.', 'mankai-crm' ) : __( 'You can send another reminder in about %d hours.', 'mankai-crm' ) ),
				$hours
			),
		),
		400
	);
}

/**
 * Sends a reminder for a conversation card.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_nudge( $request ) {
	$card_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'card_id' ) ) : 0;
	$actor   = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$card    = ( $card_id && function_exists( 'mankai_conv_card_get' ) ) ? mankai_conv_card_get( $card_id ) : null;
	$conv_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	if ( ! is_array( $card ) || absint( $card['conversation_id'] ?? 0 ) !== $conv_id ) {
		return new WP_REST_Response(
			array(
				'ok'      => false,
				'card_id' => $card_id,
				'reason'  => 'missing',
				'message' => __( 'That task is not available.', 'mankai-crm' ),
			),
			404
		);
	}
	$too_soon = mankai_conv_card_staff_reminder_wait_response( $card, $card_id );
	if ( $too_soon ) {
		return $too_soon;
	}
	// Custom tasks (and anything without an obligation email) repost the whole card below.
	$kind = ( 'custom' !== sanitize_key( (string) ( $card['action_type'] ?? '' ) ) && function_exists( 'mankai_portal_obligation_kind_from_action_type' ) )
		? mankai_portal_obligation_kind_from_action_type( (string) ( $card['action_type'] ?? '' ) )
		: '';
	if ( $kind && function_exists( 'mankai_portal_obligation_remind' ) ) {
		$meta      = function_exists( 'mankai_conv_card_meta_array' ) ? mankai_conv_card_meta_array( $card ) : array();
		$entity_id = absint( $card['object_id'] ?? 0 );
		if ( in_array( $kind, array( 'sign', 'questionnaire' ), true ) ) {
			$entity_id = absint( $card['session_id'] ?? 0 );
			if ( ! $entity_id ) {
				$entity_id = absint( $card['project_id'] ?? 0 );
			}
			if ( ! $entity_id ) {
				$entity_id = absint( $card['object_id'] ?? 0 );
			}
		}
		if ( 'pay' === $kind && function_exists( 'mankai_conv_card_pay_entity_id' ) ) {
			$entity_id = absint( mankai_conv_card_pay_entity_id( $card ) );
		}
		$reminded = mankai_portal_obligation_remind(
			$kind,
			$entity_id,
			array(
				'conversation_id' => absint( $card['conversation_id'] ?? 0 ),
				'card_id'         => $card_id,
				'action_type'     => (string) ( $card['action_type'] ?? '' ),
				'item_id'         => sanitize_key( (string) ( $meta['item_id'] ?? '' ) ),
				'title'           => (string) ( $card['title'] ?? '' ),
				'cta_url'         => (string) ( $card['cta_url'] ?? '' ),
				'force'           => true,
			)
		);
		$nudge    = array(
			'ok'         => ! empty( $reminded['ok'] ),
			'card_id'    => $card_id,
			'message_id' => absint( $reminded['message_id'] ?? 0 ),
			'state'      => (string) ( $card['state'] ?? '' ),
			'reason'     => (string) ( $reminded['reason'] ?? '' ),
			'message'    => (string) ( $reminded['message'] ?? '' ),
		);
	} else {
		// Remind with the whole card again (title, details and the action button),
		// not a bare "reminded about" line the client cannot act on.
		$nudge = mankai_conv_card_repost( $card_id, $actor, 'staff' );
	}
	// The thread swaps every copy of the card so its reminder note and button update.
	return new WP_REST_Response( array_merge( $nudge, mankai_conv_card_refresh_payload( $card_id, 'staff' ) ), ! empty( $nudge['ok'] ) ? 200 : 400 );
}

/**
 * Shared staff complete/cancel payload.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $action  complete|cancel.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_lifecycle( $request, $action ) {
	$conversation_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'id' ) ) : 0;
	$card_id         = is_object( $request ) && method_exists( $request, 'get_param' ) ? absint( $request->get_param( 'card_id' ) ) : 0;
	$card            = ( $card_id && function_exists( 'mankai_conv_card_get' ) ) ? mankai_conv_card_get( $card_id ) : null;
	if ( ! is_array( $card ) || absint( $card['conversation_id'] ?? 0 ) !== $conversation_id ) {
		return new WP_REST_Response(
			array(
				'ok'      => false,
				'card_id' => $card_id,
				'reason'  => 'missing',
				'message' => __( 'That task is not available.', 'mankai-crm' ),
			),
			404
		);
	}
	$fn     = ( 'cancel' === $action ) ? 'mankai_conv_card_cancel' : 'mankai_conv_card_complete_manual';
	$result = function_exists( $fn ) ? call_user_func( $fn, $card_id, 'staff' ) : new WP_Error( 'missing', __( 'That task is not available.', 'mankai-crm' ) );
	if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
		return new WP_REST_Response(
			array(
				'ok'      => false,
				'card_id' => $card_id,
				'reason'  => $result->get_error_code(),
				'message' => $result->get_error_message(),
			),
			400
		);
	}
	$fresh = mankai_conv_card_get( $card_id );
	$reply = array(
		'ok'      => true,
		'card_id' => $card_id,
		'state'   => (string) ( is_array( $fresh ) ? ( $fresh['state'] ?? '' ) : '' ),
	);
	return new WP_REST_Response( array_merge( $reply, mankai_conv_card_refresh_payload( $card_id, 'staff' ) ), 200 );
}

/**
 * Marks a conversation card complete.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_complete( $request ) {
	return mankai_conv_card_staff_rest_lifecycle( $request, 'complete' );
}

/**
 * Cancels a conversation card.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_card_staff_rest_cancel( $request ) {
	return mankai_conv_card_staff_rest_lifecycle( $request, 'cancel' );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'rest_api_init', 'mankai_conv_card_staff_rest_register' );
}
