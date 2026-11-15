<?php
/**
 * Resource `sessions`: the writes, each through the function the old admin-ajax handler calls, with its rules and
 * words: the Notes panel's save (mankai_portal_save_internal_notes()), the gallery card's Deliver
 * (mankai_portal_session_deliver_gallery()), the custom workflow panel's Run
 * (mankai_portal_apply_workflow_to_session()) and the value card's Add to balance
 * (mankai_portal_session_bill_unbilled_addons(), for an administrator with money rights). Each drops the rail's cached counts and rows before it answers. Read
 * with ./sessions.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks a write's session and version, runs it, and answers in the dispatcher's terms.
 *
 * @param array<string,mixed> $args id, version.
 * @param callable            $run  ( int $id ): array{ok:bool,message:string,results?:array,extra?:array} the write itself; `extra` is added to the answer.
 * @return array<string,mixed> `{ id, message, results }` (and the write's `extra`), or the refusal.
 */
function mankai_app_sessions_write( array $args, $run ) {
	mankai_app_ws_prepare( mankai_app_sessions_provider() );
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_sessions_post( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_session_version( $id );
	if ( $now !== $version ) {
		return mankai_app_fail(
			'conflict',
			'',
			array(),
			array(
				'current' => array(
					'id'      => $id,
					'version' => $now,
				),
			)
		);
	}
	$outcome = call_user_func( $run, $id );
	mankai_workspace_invalidate_counts( 'session' );
	if ( empty( $outcome['ok'] ) ) {
		return mankai_app_fail( 'invalid', (string) $outcome['message'] );
	}
	return mankai_app_ok(
		array(
			'id'      => $id,
			'message' => (string) $outcome['message'],
			'results' => array_values( (array) ( $outcome['results'] ?? array() ) ),
		) + (array) ( $outcome['extra'] ?? array() )
	);
}

/**
 * A WP_Error or a result, as a write's outcome.
 *
 * @param mixed  $result  What the function answered.
 * @param string $message The words for success when it gives none.
 * @return array{ok:bool,message:string,results:array}
 */
function mankai_app_sessions_outcome( $result, $message ) {
	if ( is_wp_error( $result ) ) {
		return array(
			'ok'      => false,
			'message' => $result->get_error_message(),
			'results' => array(),
		);
	}
	return array(
		'ok'      => true,
		'message' => (string) ( $result['message'] ?? $message ),
		'results' => (array) ( $result['results'] ?? array() ),
	);
}

/**
 * `notes`: the session's internal notes, as the Notes panel saves them.
 *
 * @param array<string,mixed> $args id, version, notes.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_notes( array $args ) {
	$notes = (string) ( $args['notes'] ?? '' );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $notes ) {
			return mankai_portal_save_internal_notes( 'session', $id, $notes );
		}
	);
}

/**
 * `deliver`: the session's gallery to the client.
 *
 * @param array<string,mixed> $args id, version, gallery.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_deliver( array $args ) {
	$gallery = (int) ( $args['gallery'] ?? 0 );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $gallery ) {
			return mankai_app_sessions_outcome( mankai_portal_session_deliver_gallery( $id, $gallery ), '' );
		}
	);
}

/**
 * `workflow`: one of the studio's custom workflows, run on the session; the answer lists each step's label and
 * whether it worked (text, never markup).
 *
 * @param array<string,mixed> $args id, version, workflow.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_workflow( array $args ) {
	$workflow = (string) ( $args['workflow'] ?? '' );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $workflow ) {
			if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
				mankai_portal_lazy_require_for_route( 'workflows' );
			}
			$result = mankai_portal_apply_workflow_to_session( $id, $workflow );
			if ( ! is_wp_error( $result ) ) {
				$result['results'] = array_map(
					static function ( $step ) {
						return array(
							'label'   => (string) ( $step['label'] ?? '' ),
							'success' => ! empty( $step['success'] ),
						);
					},
					(array) ( $result['results'] ?? array() )
				);
			}
			return mankai_app_sessions_outcome( $result, __( 'Workflow applied.', 'mankai-crm' ) );
		}
	);
}

/**
 * Permission for `bill`: what the admin-post handler asks before it bills (an administrator with money rights
 * who may open this session; mankai_portal_user_can_bill_session_addons()). Licensing is not asked: this is who may.
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_sessions_may_bill( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	return mankai_app_is_staff() && $id > 0 && mankai_portal_user_can_bill_session_addons( $id );
}

/**
 * `bill`: the value card's "Add to balance": the session's unbilled add-ons go on its balance, through the
 * function the admin-post handler calls (mankai_portal_session_bill_unbilled_addons(), src/features/sessions/
 * addon-billing.php). The answer's `message` says what was added, as text, and the view is drawn again from the
 * session as it now is.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_bill( array $args ) {
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) {
			mankai_portal_session_bill_unbilled_addons( $id );
			return array(
				'ok'      => true,
				'message' => '',
			);
		}
	);
}

/**
 * Permission for a payment reminder: the old handler's (mankai_portal_ajax_send_invoice_reminder()), money or access
 * to this session, behind the door's staff check.
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_sessions_may_remind( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_is_staff() || $id < 1 ) {
		return false;
	}
	return mankai_portal_user_can_manage_finance() || mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * `remind`: the payment reminder the Balance due dialog's confirm step sends (a message in Messages and an email to
 * the client), through the function the old handler calls (mankai_portal_invoice_reminder_send()). Its refusals (cooling
 * down, nothing left to pay) are its own words.
 *
 * @param array<string,mixed> $args id, version, pay_type.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_remind( array $args ) {
	$pay_type = (string) ( $args['pay_type'] ?? '' );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $pay_type ) {
			require_once dirname( __DIR__, 2 ) . '/features/invoices/reminder-send.php';
			$sent = mankai_portal_invoice_reminder_send( $id, $pay_type );
			if ( ! $sent['ok'] ) {
				return array(
					'ok'      => false,
					'message' => (string) $sent['message'],
				);
			}
			return array(
				'ok'      => true,
				'message' => trim( (string) $sent['data']['message'] . ' ' . (string) $sent['data']['subtext'] ),
			);
		}
	);
}

/**
 * The words of a status change's confirm, as the text the dialog shows.
 *
 * @param array<string,mixed> $ask mankai_mobile_status_confirm().
 * @return array{title:string,message:string,ok:string,cancel:string,danger:bool}
 */
function mankai_app_sessions_status_confirm_words( array $ask ) {
	return array(
		'title'   => mankai_app_sessions_text( esc_html( (string) $ask['title'] ) ),
		'message' => mankai_app_sessions_text( esc_html( (string) $ask['message'] ) ),
		'ok'      => mankai_app_sessions_text( esc_html( (string) $ask['ok'] ) ),
		'cancel'  => mankai_app_sessions_text( esc_html( (string) $ask['cancel'] ) ),
		'danger'  => ! empty( $ask['danger'] ),
	);
}

/**
 * `status`: the session's status, as the status pill changes it (mankai_portal_session_change_status_confirmed()): a
 * change the client hears about, sent without `confirmed`, saves nothing and answers `confirm` (the dialog's words); the
 * same change sent confirmed is made, with the guards and announcements the PHP page's handler runs.
 *
 * @param array<string,mixed> $args id, version, status, confirmed.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_status( array $args ) {
	$status    = (string) ( $args['status'] ?? '' );
	$confirmed = ! empty( $args['confirmed'] );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $status, $confirmed ) {
			$changed = mankai_portal_session_change_status_confirmed( $id, $status, $confirmed );
			if ( is_wp_error( $changed ) ) {
				$payload = mankai_portal_session_slot_error_payload( $changed );
				return array(
					'ok'      => false,
					'message' => (string) $payload['message'],
				);
			}
			if ( ! empty( $changed['confirm'] ) ) {
				return array(
					'ok'      => true,
					'message' => '',
					'extra'   => array( 'confirm' => mankai_app_sessions_status_confirm_words( (array) $changed['confirm'] ) ),
				);
			}
			$label = mankai_app_sessions_text( esc_html( (string) $changed['label'] ) );
			return array(
				'ok'      => true,
				'message' => $label,
				'extra'   => array(
					'status' => sanitize_key( (string) $changed['status'] ),
					'label'  => $label,
				),
			);
		}
	);
}

/**
 * `notices_seen` (a write): forgets the session's one-time notices the screen drew, by name, as the PHP page forgets
 * them once shown (CONTRACT.md section 3, one-time notices). `signed`: the banner after a client signs
 * (mankai_portal_doc_post_sign_banner_forget()). A name it does not know is left alone.
 *
 * @param array<string,mixed> $args id, names.
 * @return array<string,mixed> `{ forgotten }`, or the refusal.
 */
function mankai_app_sessions_op_notices_seen( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_sessions_post( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	$gone = array();
	if ( in_array( 'signed', (array) ( $args['names'] ?? array() ), true ) && function_exists( 'mankai_portal_doc_post_sign_banner_forget' ) ) {
		mankai_portal_doc_post_sign_banner_forget( $id );
		$gone[] = 'signed';
	}
	return mankai_app_ok( array( 'forgotten' => $gone ) );
}

/**
 * Permission for moving a session to another client: the old handler's (mankai_session_reassign_allowed(): an
 * administrator with staff access to that session) behind the door's staff check.
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_sessions_may_reassign( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_is_staff() || $id < 1 ) {
		return false;
	}
	mankai_portal_lazy_require( 'features/sessions/reassign-client.php' );
	return mankai_session_reassign_allowed( $id );
}

/**
 * `reassign`: the session moves to another client, with what goes with it, through the function the dialog's admin-ajax
 * handler calls (mankai_session_reassign_client(): it decides who may be moved to, moves the payments, invoices and
 * activity and sends the booking confirmation when asked). Its refusals keep their words.
 *
 * @param array<string,mixed> $args id, version, client, send_email.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_reassign( array $args ) {
	$client = (int) ( $args['client'] ?? 0 );
	$mail   = ! empty( $args['send_email'] );
	return mankai_app_sessions_write(
		$args,
		static function ( $id ) use ( $client, $mail ) {
			mankai_portal_lazy_require( 'features/sessions/reassign-client.php' );
			$moved = mankai_session_reassign_client( $id, $client, $mail );
			if ( is_wp_error( $moved ) ) {
				return array(
					'ok'      => false,
					'message' => $moved->get_error_message(),
				);
			}
			return array(
				'ok'      => true,
				'message' => mankai_app_sessions_text( esc_html( mankai_session_reassign_moved_message( $moved['to'] ) ) ),
			);
		}
	);
}
