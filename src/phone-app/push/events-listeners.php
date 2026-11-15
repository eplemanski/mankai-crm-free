<?php
/**
 * Staff push listeners for studio events.
 *
 * Loaded by events.php. Each function is one event.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public and private sentences for a print order.
 *
 * @param string $client Client name.
 * @param int    $count  Item count.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_prints( $client, $count ) {
	$count = (int) $count;
	return array(
		sprintf(
			/* translators: 1: client name, 2: number of items. */
			_n( '%1$s ordered prints (%2$d item).', '%1$s ordered prints (%2$d items).', $count, 'mankai-crm' ),
			$client,
			$count
		),
		sprintf(
			/* translators: %d: number of items. */
			_n( 'A client ordered prints (%d item).', 'A client ordered prints (%d items).', $count, 'mankai-crm' ),
			$count
		),
	);
}

/**
 * Public and private sentences for a gallery that is closing.
 *
 * @param string $title  Gallery title.
 * @param string $client Client name.
 * @param int    $days   Days left. Zero means today.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_closing( $title, $client, $days ) {
	$days = (int) $days;
	if ( $days < 1 ) {
		return array(
			sprintf(
				/* translators: 1: gallery title, 2: client name. */
				__( '%1$s for %2$s closes today.', 'mankai-crm' ),
				$title,
				$client
			),
			__( 'A gallery closes today.', 'mankai-crm' ),
		);
	}
	return array(
		sprintf(
			/* translators: 1: gallery title, 2: client name, 3: number of days. */
			_n( '%1$s for %2$s closes in %3$d day.', '%1$s for %2$s closes in %3$d days.', $days, 'mankai-crm' ),
			$title,
			$client,
			$days
		),
		sprintf(
			/* translators: %d: number of days. */
			_n( 'A gallery closes in %d day.', 'A gallery closes in %d days.', $days, 'mankai-crm' ),
			$days
		),
	);
}

/**
 * Public and private sentences for a moved session.
 *
 * @param string              $client Client name.
 * @param array<string,mixed> $before Previous session_date.
 * @param array<string,mixed> $after  New session_date and session_time.
 * @return array{0:string,1:string}
 */
function mankai_portal_pro_push_events_pair_moved( $client, array $before, array $after ) {
	$new_date = trim( (string) ( $after['session_date'] ?? '' ) );
	$old_date = trim( (string) ( $before['session_date'] ?? '' ) );
	if ( '' === $new_date ) {
		if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'sessions' ) ) {
			return array(
				sprintf(
					/* translators: %s: client name. */
					__( '%s: appointment moved.', 'mankai-crm' ),
					$client
				),
				__( 'A client: appointment moved.', 'mankai-crm' ),
			);
		}
		return array(
			sprintf(
				/* translators: %s: client name. */
				__( '%s: session moved.', 'mankai-crm' ),
				$client
			),
			__( 'A client: session moved.', 'mankai-crm' ),
		);
	}
	$now = mankai_portal_pro_push_events_clock( $new_date, (string) ( $after['session_time'] ?? '' ) );
	if ( '' === $old_date ) {
		return array(
			sprintf(
				/* translators: 1: client name, 2: new date and time. */
				__( '%1$s: now %2$s.', 'mankai-crm' ),
				$client,
				$now
			),
			sprintf(
				/* translators: %s: new date and time. */
				__( 'A client: now %s.', 'mankai-crm' ),
				$now
			),
		);
	}
	$was = mankai_portal_pro_push_events_parts( $old_date, '' );
	return array(
		sprintf(
			/* translators: 1: client name, 2: new date and time, 3: previous date. */
			__( '%1$s: now %2$s (was %3$s).', 'mankai-crm' ),
			$client,
			$now,
			$was[0]
		),
		sprintf(
			/* translators: 1: new date and time, 2: previous date. */
			__( 'A client: now %1$s (was %2$s).', 'mankai-crm' ),
			$now,
			$was[0]
		),
	);
}

/**
 * A client sent a message.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $message_id      Message ID.
 * @param array<string,mixed> $message         Message row.
 * @return void
 */
function mankai_portal_pro_push_on_client_message( $conversation_id, $message_id, $message ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $conversation_id, $message_id, $message ) {
			$conversation_id = absint( $conversation_id );
			$message         = is_array( $message ) ? $message : array();
			$message['id']   = absint( $message['id'] ?? $message_id );
			if ( ! $conversation_id || mankai_portal_pro_push_events_message_is_transcript( $message ) ) {
				return;
			}
			$text = mankai_portal_pro_push_events_message_text( $message );
			if ( '' === $text ) {
				return;
			}
			$client = mankai_portal_pro_push_events_message_label( $message, $conversation_id );
			$extra  = array(
				'title_hidden' => __( 'New message', 'mankai-crm' ),
				'url'          => mankai_portal_pro_push_events_thread_url( $conversation_id ),
				'tag'          => 'conv-' . $conversation_id,
				'urgency'      => 'high',
				'ttl'          => 86400,
				'delay'        => 20,
				'collapse_key' => 'conv-' . $conversation_id,
				'recipients'   => mankai_portal_pro_push_events_message_recipients( $conversation_id ),
			);
			if ( function_exists( 'mankai_conv_staff_needs_reply_count' ) ) {
				$extra['badge'] = 'mankai_portal_pro_push_events_messages_badge';
			}
			mankai_portal_pro_push_events_send(
				'message.client',
				$client,
				$text,
				__( 'You have a new message from a client.', 'mankai-crm' ),
				$extra
			);
		}
	);
}

/**
 * A client finished a request card.
 *
 * @param array<string,mixed> $card_row Card row.
 * @param string              $source   Completion source.
 * @return void
 */
function mankai_portal_pro_push_on_card_completed( $card_row, $source ) {
	unset( $source );
	mankai_portal_pro_push_events_guard(
		static function () use ( $card_row ) {
			$card = is_array( $card_row ) ? $card_row : array();
			$id   = absint( $card['id'] ?? 0 );
			if ( ! $id ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( absint( $card['session_id'] ?? 0 ) ) );
			$thread = absint( $card['conversation_id'] ?? 0 );
			$url    = $thread ? mankai_portal_pro_push_events_thread_url( $thread ) : mankai_portal_pro_push_events_record_url( absint( $card['session_id'] ?? 0 ) );
			$title  = mankai_portal_pro_push_events_plain( (string) ( $card['title'] ?? '' ) );
			// A sign card copies the document title, which can carry the client's name.
			$hidden = 'sign' === sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ? __( 'A client signed a document.', 'mankai-crm' ) : $title;
			mankai_portal_pro_push_events_send(
				'card.completed',
				sprintf(
					/* translators: %s: client name. */
					__( '%s finished a request', 'mankai-crm' ),
					$client
				),
				$title,
				$hidden,
				array(
					'url'          => $url,
					'tag'          => 'card-' . $id,
					'title_hidden' => __( 'A client finished a request', 'mankai-crm' ),
				)
			);
		}
	);
}

/**
 * A client booked a session.
 *
 * @param int   $session_id Session post ID.
 * @param int   $user_id    Client user ID.
 * @param array $values     Booking answers. Unused.
 * @return void
 */
function mankai_portal_pro_push_on_booking_submitted( $session_id, $user_id, $values = array() ) {
	unset( $values );
	mankai_portal_pro_push_events_guard(
		static function () use ( $session_id, $user_id ) {
			$session_id = absint( $session_id );
			if ( ! mankai_portal_pro_push_events_live( $session_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( $user_id );
			$type   = mankai_portal_pro_push_events_type_label( $session_id );
			$pair   = mankai_portal_pro_push_events_pair_booking( $client, $type, $session_id );
			mankai_portal_pro_push_events_send(
				'booking.new',
				__( 'New booking', 'mankai-crm' ),
				$pair[0],
				$pair[1],
				array(
					'url'     => mankai_portal_pro_push_events_session_url( $session_id ),
					'tag'     => 'session-' . $session_id,
					'urgency' => 'high',
				)
			);
		}
	);
}

/**
 * A public form booked an appointment on a lead.
 *
 * @param int $lead_id Lead post ID.
 * @param int $user_id Client user ID.
 * @return void
 */
function mankai_portal_pro_push_on_lead_appointment_booked( $lead_id, $user_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $lead_id, $user_id ) {
			$lead_id = absint( $lead_id );
			if ( ! mankai_portal_pro_push_events_live( $lead_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( $user_id );
			$pair   = mankai_portal_pro_push_events_pair_appointment_new( $client, $lead_id );
			mankai_portal_pro_push_events_send(
				'appointment.new',
				__( 'New appointment', 'mankai-crm' ),
				$pair[0],
				$pair[1],
				array(
					'url' => mankai_portal_pro_push_events_lead_url( $lead_id ),
				)
			);
			mankai_portal_pro_push_events_appointment_mark( $lead_id );
		}
	);
}

/**
 * Staff added a session. Booking and quote sources are covered by other events.
 *
 * @param int    $session_id Session post ID.
 * @param string $source     admin, calendar_quick, booking, or quote.
 * @return void
 */
function mankai_portal_pro_push_on_session_created( $session_id, $source ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $session_id, $source ) {
			$source = sanitize_key( (string) $source );
			if ( ! in_array( $source, array( 'admin', 'calendar_quick' ), true ) ) {
				return;
			}
			$session_id = absint( $session_id );
			if ( ! mankai_portal_pro_push_events_live( $session_id ) ) {
				return;
			}
			$word  = mankai_portal_pro_push_events_session_word();
			$staff = mankai_portal_pro_push_events_name( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
			if ( '' === $staff ) {
				$staff = __( 'Staff', 'mankai-crm' );
			}
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $session_id ) );
			$pair   = mankai_portal_pro_push_events_pair_added( $staff, $client, $session_id );
			mankai_portal_pro_push_events_send(
				'session.created_by_staff',
				sprintf(
					/* translators: %s: Session or Appointment. */
					__( '%s added', 'mankai-crm' ),
					$word
				),
				$pair[0],
				$pair[1],
				array(
					'url' => mankai_portal_pro_push_events_session_url( $session_id ),
					'tag' => 'session-' . $session_id,
				)
			);
		}
	);
}

/**
 * A session moved to a new date.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $before     Previous session_date and session_time.
 * @param array<string,mixed> $after      New session_date and session_time.
 * @param array<string,mixed> $context    Actor context. Unused.
 * @return void
 */
function mankai_portal_pro_push_on_session_rescheduled( $session_id, $before, $after, $context = array() ) {
	unset( $context );
	mankai_portal_pro_push_events_guard(
		static function () use ( $session_id, $before, $after ) {
			$session_id = absint( $session_id );
			if ( ! mankai_portal_pro_push_events_live( $session_id ) ) {
				return;
			}
			$before = is_array( $before ) ? $before : array();
			$after  = is_array( $after ) ? $after : array();
			$word   = mankai_portal_pro_push_events_session_word();
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $session_id ) );
			$pair   = mankai_portal_pro_push_events_pair_moved( $client, $before, $after );
			mankai_portal_pro_push_events_send(
				'session.rescheduled',
				sprintf(
					/* translators: %s: Session or Appointment. */
					__( '%s moved', 'mankai-crm' ),
					$word
				),
				$pair[0],
				$pair[1],
				array(
					'url'     => mankai_portal_pro_push_events_session_url( $session_id ),
					'tag'     => 'session-' . $session_id,
					'urgency' => 'high',
				)
			);
		}
	);
}

/**
 * A session was cancelled.
 *
 * @param int    $session_id Session post ID.
 * @param string $status     New status.
 * @return void
 */
function mankai_portal_pro_push_on_session_status_changed( $session_id, $status ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $session_id, $status ) {
			$status = sanitize_key( (string) $status );
			if ( ! in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
				return;
			}
			$session_id = absint( $session_id );
			if ( ! mankai_portal_pro_push_events_live( $session_id ) ) {
				return;
			}
			$word   = mankai_portal_pro_push_events_session_word();
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $session_id ) );
			$pair   = mankai_portal_pro_push_events_pair_cancelled( $word, $client, $session_id );
			mankai_portal_pro_push_events_send(
				'session.cancelled',
				sprintf(
					/* translators: %s: Session or Appointment. */
					__( '%s cancelled', 'mankai-crm' ),
					$word
				),
				$pair[0],
				$pair[1],
				array(
					'url'     => mankai_portal_pro_push_events_session_url( $session_id ),
					'tag'     => 'session-' . $session_id,
					'urgency' => 'high',
				)
			);
		}
	);
}

/**
 * A lead appointment was rescheduled or cancelled.
 *
 * The status hook does not include the previous date, so a move names the
 * new time only.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $status  New appointment status.
 * @return void
 */
function mankai_portal_pro_push_on_appointment_status_changed( $lead_id, $status ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $lead_id, $status ) {
			$status  = sanitize_key( (string) $status );
			$lead_id = absint( $lead_id );
			if ( ! mankai_portal_pro_push_events_live( $lead_id ) || ! in_array( $status, array( 'rescheduled', 'cancelled', 'canceled' ), true ) ) {
				return;
			}
			if ( 'rescheduled' === $status && mankai_portal_pro_push_events_appointment_repeat( $lead_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $lead_id ) );
			$copy   = mankai_portal_pro_push_events_lead_change( $client, $status, $lead_id );
			mankai_portal_pro_push_events_send(
				'appointment.changed',
				$copy[0],
				$copy[1],
				$copy[2],
				array(
					'url'     => mankai_portal_pro_push_events_lead_url( $lead_id ),
					'urgency' => 'high',
				)
			);
			if ( 'rescheduled' === $status ) {
				mankai_portal_pro_push_events_appointment_mark( $lead_id );
			} else {
				mankai_portal_pro_push_events_appointment_forget( $lead_id );
			}
		}
	);
}

/**
 * A payment was recorded. Print orders are announced by their own event.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Session or invoice post ID.
 * @param int $user_id    Client user ID.
 * @return void
 */
function mankai_portal_pro_push_on_payment_recorded( $payment_id, $entity_id, $user_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $payment_id, $entity_id, $user_id ) {
			$payment_id = absint( $payment_id );
			$entity_id  = absint( $entity_id );
			if ( ! mankai_portal_pro_push_events_live( $payment_id ) ) {
				return;
			}
			if ( 'print_order' === sanitize_key( mankai_portal_pro_push_events_meta( $payment_id, 'payment_category' ) ) ) {
				return;
			}
			$amount = mankai_portal_pro_push_events_money( mankai_portal_pro_push_events_meta( $payment_id, 'amount' ), $payment_id );
			$client = mankai_portal_pro_push_events_client( $user_id );
			$full   = $entity_id && function_exists( 'mankai_portal_calc_remaining' ) && (float) mankai_portal_calc_remaining( $entity_id ) <= 0;
			$body   = sprintf(
				/* translators: 1: amount, 2: client name. */
				__( '%1$s from %2$s.', 'mankai-crm' ),
				$amount,
				$client
			);
			$private = sprintf(
				/* translators: %s: amount. */
				__( '%s from a client.', 'mankai-crm' ),
				$amount
			);
			if ( $full ) {
				$body    .= ' ' . __( 'Paid in full.', 'mankai-crm' );
				$private .= ' ' . __( 'Paid in full.', 'mankai-crm' );
			}
			$url = $entity_id ? mankai_portal_pro_push_events_record_url( $entity_id ) : mankai_portal_pro_push_events_user_url( $user_id );
			mankai_portal_pro_push_events_send(
				'payment.received',
				__( 'Payment received', 'mankai-crm' ),
				$body,
				$private,
				array(
					'url' => $url,
				)
			);
		}
	);
}

/**
 * A client ordered prints.
 *
 * @param int   $payment_id Payment post ID.
 * @param int   $gallery_id Gallery post ID.
 * @param int   $user_id    Client user ID.
 * @param array $items      Order lines.
 * @return void
 */
function mankai_portal_pro_push_on_print_order_placed( $payment_id, $gallery_id, $user_id, $items ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $payment_id, $gallery_id, $user_id, $items ) {
			$gallery_id = absint( $gallery_id );
			$user_id    = absint( $user_id );
			if ( ! mankai_portal_pro_push_events_live( $payment_id ) ) {
				return;
			}
			if ( $gallery_id && ! mankai_portal_pro_push_events_live( $gallery_id ) ) {
				return;
			}
			$count  = is_array( $items ) ? count( $items ) : 0;
			$client = mankai_portal_pro_push_events_client( $user_id );
			$pair   = mankai_portal_pro_push_events_pair_prints( $client, $count );
			$url    = $gallery_id ? mankai_portal_pro_push_events_record_url( $gallery_id ) : mankai_portal_pro_push_events_user_url( $user_id );
			mankai_portal_pro_push_events_send(
				'print.order',
				__( 'New print order', 'mankai-crm' ),
				$pair[0],
				$pair[1],
				array(
					'url' => $url,
				)
			);
		}
	);
}

/**
 * An overdue payment reminder went out.
 *
 * @param int    $entity_id Session or invoice post ID.
 * @param string $stage     Reminder stage.
 * @return void
 */
function mankai_portal_pro_push_on_invoice_overdue( $entity_id, $stage ) {
	unset( $stage );
	mankai_portal_pro_push_events_guard(
		static function () use ( $entity_id ) {
			$entity_id = absint( $entity_id );
			if ( ! mankai_portal_pro_push_events_live( $entity_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $entity_id ) );
			$amount = function_exists( 'mankai_portal_calc_remaining' )
				? mankai_portal_pro_push_events_money( mankai_portal_calc_remaining( $entity_id ), $entity_id )
				: '';
			mankai_portal_pro_push_events_send(
				'invoice.overdue',
				__( 'Payment overdue', 'mankai-crm' ),
				sprintf(
					/* translators: 1: client name, 2: amount still due. */
					__( '%1$s is overdue: %2$s due.', 'mankai-crm' ),
					$client,
					$amount
				),
				sprintf(
					/* translators: %s: amount still due. */
					__( 'A client is overdue: %s due.', 'mankai-crm' ),
					$amount
				),
				array(
					'url' => mankai_portal_pro_push_events_record_url( $entity_id ),
				)
			);
		}
	);
}

/**
 * A client finished a questionnaire.
 *
 * @param int $post_id Post the questionnaire is saved on.
 * @param int $user_id Client user ID.
 * @return void
 */
function mankai_portal_pro_push_on_questionnaire_completed( $post_id, $user_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $post_id, $user_id ) {
			$post_id = absint( $post_id );
			if ( ! mankai_portal_pro_push_events_live( $post_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( $user_id );
			$pair   = mankai_portal_pro_push_events_pair_questionnaire( $client, $post_id );
			mankai_portal_pro_push_events_send(
				'questionnaire.done',
				__( 'Questionnaire done', 'mankai-crm' ),
				$pair[0],
				$pair[1],
				array(
					'url' => mankai_portal_pro_push_events_record_url( $post_id ),
				)
			);
		}
	);
}

/**
 * A client signed a document.
 *
 * @param string $instance_id Document instance id.
 * @param int    $project_id  Session or invoice post ID.
 * @param int    $user_id     Signer user ID.
 * @return void
 */
function mankai_portal_pro_push_on_document_signed( $instance_id, $project_id, $user_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $instance_id, $project_id, $user_id ) {
			$project_id  = absint( $project_id );
			$instance_id = sanitize_key( (string) $instance_id );
			if ( ! mankai_portal_pro_push_events_live( $project_id ) || '' === $instance_id ) {
				return;
			}
			$title = __( 'a document', 'mankai-crm' );
			if ( function_exists( 'mankai_portal_doc_get_instance' ) ) {
				$instance = mankai_portal_doc_get_instance( $project_id, $instance_id );
				if ( is_array( $instance ) ) {
					$found = mankai_portal_pro_push_events_plain( (string) ( $instance['title'] ?? '' ) );
					if ( '' !== $found ) {
						$title = $found;
					}
				}
			}
			$client = mankai_portal_pro_push_events_client( $user_id );
			mankai_portal_pro_push_events_send(
				'contract.signed',
				__( 'Contract signed', 'mankai-crm' ),
				sprintf(
					/* translators: 1: client name, 2: document title. */
					__( '%1$s signed %2$s.', 'mankai-crm' ),
					$client,
					$title
				),
				__( 'A client signed a document.', 'mankai-crm' ),
				array(
					'url' => mankai_portal_pro_push_events_record_url( $project_id ),
				)
			);
		}
	);
}

/**
 * Quote title, or "a quote".
 *
 * @param int $quote_id Quote post ID.
 * @return string
 */
function mankai_portal_pro_push_events_quote_title( $quote_id ) {
	$title = mankai_portal_pro_push_events_post_title( $quote_id );
	if ( '' === $title && function_exists( 'mankai_quote_get' ) ) {
		$quote = mankai_quote_get( absint( $quote_id ) );
		if ( is_array( $quote ) ) {
			$title = mankai_portal_pro_push_events_plain( (string) ( $quote['title'] ?? '' ) );
		}
	}
	return '' !== $title ? $title : __( 'a quote', 'mankai-crm' );
}

/**
 * Phone URL for a quote: its session, else its client, else home.
 *
 * @param int $quote_id  Quote post ID.
 * @param int $entity_id Session created from the quote, or 0.
 * @return string
 */
function mankai_portal_pro_push_events_quote_url( $quote_id, $entity_id = 0 ) {
	$entity_id = absint( $entity_id );
	if ( $entity_id && mankai_portal_pro_push_events_is_session( $entity_id ) ) {
		return mankai_portal_pro_push_events_session_url( $entity_id );
	}
	return mankai_portal_pro_push_events_record_url( $quote_id );
}

/**
 * A client accepted a quote.
 *
 * @param int $quote_id  Quote post ID.
 * @param int $entity_id Session created from the quote.
 * @return void
 */
function mankai_portal_pro_push_on_quote_approved( $quote_id, $entity_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $quote_id, $entity_id ) {
			$quote_id = absint( $quote_id );
			if ( ! mankai_portal_pro_push_events_live( $quote_id ) ) {
				return;
			}
			mankai_portal_pro_push_events_send_quote(
				'quote.accepted',
				__( 'Quote accepted', 'mankai-crm' ),
				/* translators: 1: client name, 2: quote title. */
				__( '%1$s accepted %2$s.', 'mankai-crm' ),
				__( 'A client accepted a quote.', 'mankai-crm' ),
				$quote_id,
				mankai_portal_pro_push_events_quote_url( $quote_id, $entity_id )
			);
		}
	);
}

/**
 * A client declined a quote.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $reason   Decline note. Unused.
 * @return void
 */
function mankai_portal_pro_push_on_quote_declined( $quote_id, $reason ) {
	unset( $reason );
	mankai_portal_pro_push_events_guard(
		static function () use ( $quote_id ) {
			$quote_id = absint( $quote_id );
			if ( ! mankai_portal_pro_push_events_live( $quote_id ) ) {
				return;
			}
			mankai_portal_pro_push_events_send_quote(
				'quote.declined',
				__( 'Quote declined', 'mankai-crm' ),
				/* translators: 1: client name, 2: quote title. */
				__( '%1$s declined %2$s.', 'mankai-crm' ),
				__( 'A client declined a quote.', 'mankai-crm' ),
				$quote_id,
				mankai_portal_pro_push_events_quote_url( $quote_id )
			);
		}
	);
}

/**
 * A client asked for changes to a quote.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $message  Change note. Unused.
 * @return void
 */
function mankai_portal_pro_push_on_quote_changes_requested( $quote_id, $message ) {
	unset( $message );
	mankai_portal_pro_push_events_guard(
		static function () use ( $quote_id ) {
			$quote_id = absint( $quote_id );
			if ( ! mankai_portal_pro_push_events_live( $quote_id ) ) {
				return;
			}
			mankai_portal_pro_push_events_send_quote(
				'quote.changes',
				__( 'Quote changes asked', 'mankai-crm' ),
				/* translators: 1: client name, 2: quote title. */
				__( '%1$s asked for changes to %2$s.', 'mankai-crm' ),
				__( 'A client asked for changes to a quote.', 'mankai-crm' ),
				$quote_id,
				mankai_portal_pro_push_events_quote_url( $quote_id )
			);
		}
	);
}

/**
 * Shared quote notice.
 *
 * @param string $event   Event name.
 * @param string $title   Title.
 * @param string $body    Public body with two placeholders.
 * @param string $hidden Private body, with no record title.
 * @param int    $quote_id Quote post ID.
 * @param string $url     Phone URL.
 * @return void
 */
function mankai_portal_pro_push_events_send_quote( $event, $title, $body, $hidden, $quote_id, $url ) {
	$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $quote_id ) );
	$name   = mankai_portal_pro_push_events_quote_title( $quote_id );
	mankai_portal_pro_push_events_send(
		$event,
		$title,
		sprintf( $body, $client, $name ),
		$hidden,
		array(
			'url' => $url,
		)
	);
}

/**
 * A client finished picking photos.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $user_id    Client user ID.
 * @return void
 */
function mankai_portal_pro_push_on_gallery_selections_submitted( $gallery_id, $user_id ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $gallery_id, $user_id ) {
			$gallery_id = absint( $gallery_id );
			if ( ! mankai_portal_pro_push_events_live( $gallery_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( $user_id );
			$title  = mankai_portal_pro_push_events_post_title( $gallery_id );
			if ( '' === $title ) {
				$title = __( 'a gallery', 'mankai-crm' );
			}
			mankai_portal_pro_push_events_send(
				'gallery.selections',
				__( 'Selections in', 'mankai-crm' ),
				sprintf(
					/* translators: 1: client name, 2: gallery title. */
					__( '%1$s finished picking photos in %2$s.', 'mankai-crm' ),
					$client,
					$title
				),
				__( 'A client finished picking photos.', 'mankai-crm' ),
				array(
					'url' => mankai_portal_pro_push_events_record_url( $gallery_id ),
				)
			);
		}
	);
}

/**
 * A gallery closing reminder went to the client.
 *
 * @param int    $gallery_id  Gallery post ID.
 * @param string $expiry_date Closing date. Unused. The days argument is the count.
 * @param int    $days_left   Days until it closes.
 * @return void
 */
function mankai_portal_pro_push_on_gallery_expiring( $gallery_id, $expiry_date, $days_left ) {
	unset( $expiry_date );
	mankai_portal_pro_push_events_guard(
		static function () use ( $gallery_id, $days_left ) {
			$gallery_id = absint( $gallery_id );
			if ( ! mankai_portal_pro_push_events_live( $gallery_id ) ) {
				return;
			}
			$client = mankai_portal_pro_push_events_client( mankai_portal_pro_push_events_owner( $gallery_id ) );
			$title  = mankai_portal_pro_push_events_post_title( $gallery_id );
			if ( '' === $title ) {
				$title = __( 'A gallery', 'mankai-crm' );
			}
			$pair = mankai_portal_pro_push_events_pair_closing( $title, $client, (int) $days_left );
			mankai_portal_pro_push_events_send(
				'gallery.expiring',
				__( 'Gallery closing soon', 'mankai-crm' ),
				$pair[0],
				$pair[1],
				array(
					'url' => mankai_portal_pro_push_events_record_url( $gallery_id ),
				)
			);
		}
	);
}

/**
 * A new inquiry arrived.
 *
 * @param int    $lead_id   Lead post ID.
 * @param string $email     Email address. Unused.
 * @param array  $fields    Submitted fields.
 * @param string $form_mode Form mode. Unused.
 * @return void
 */
function mankai_portal_pro_push_on_contact_form_submitted( $lead_id, $email, $fields, $form_mode ) {
	unset( $email, $form_mode );
	mankai_portal_pro_push_events_guard(
		static function () use ( $lead_id, $fields ) {
			$lead_id = absint( $lead_id );
			if ( ! mankai_portal_pro_push_events_live( $lead_id ) ) {
				return;
			}
			$fields = is_array( $fields ) ? $fields : array();
			$name   = mankai_portal_pro_push_events_plain( (string) ( $fields['cf_name'] ?? '' ) );
			if ( '' === $name ) {
				$name = mankai_portal_pro_push_events_plain( mankai_portal_pro_push_events_meta( $lead_id, 'client_name' ) );
			}
			if ( '' === $name ) {
				$name = mankai_portal_pro_push_events_post_title( $lead_id );
			}
			if ( '' === $name ) {
				$name = __( 'A client', 'mankai-crm' );
			}
			mankai_portal_pro_push_events_send(
				'lead.new',
				__( 'New inquiry', 'mankai-crm' ),
				sprintf(
					/* translators: %s: person name. */
					__( '%s sent an inquiry.', 'mankai-crm' ),
					$name
				),
				__( 'A client sent an inquiry.', 'mankai-crm' ),
				array(
					'url'     => mankai_portal_pro_push_events_lead_url( $lead_id ),
					'urgency' => 'high',
				)
			);
		}
	);
}
