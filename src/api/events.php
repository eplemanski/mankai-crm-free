<?php
/**
 * The event catalog: what happens in Mankai, with stable names and payloads (plan section 4.2).
 *
 * Today's hooks keep firing exactly as before. When one that is a business event fires (boot.php lists them), the
 * catalog turns its arguments into the event's payload and fires `mankai/event/<name>` with it, and then
 * `mankai/event` with the name and payload, for anything that listens to every event (the webhooks of plan phase 5).
 * Nothing is built when nobody listens.
 *
 * A payload carries ids and plain facts, never a client's words or their contact details: a listener that needs more
 * reads it through an ability, which checks its permission.
 *
 *     add_action( 'mankai/event/session.booked', function ( array $event ) {
 *         // $event = [ 'event' => 'session.booked', 'version' => '1.0', 'occurred_at' => '2026-11-27T10:00:00Z',
 *         //            'data' => [ 'session_id' => 12, 'client_id' => 4 ] ]
 *     } );
 *
 * Add-ons register their own events on `mankai_api_events_init` with mankai_register_event(), and fire them with
 * mankai_api_emit().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The event catalog's store. Only this file reads or writes it.
 *
 * @return array{events:array<string,array<string,mixed>>,open:bool,ready:bool}
 */
function &mankai_api_event_store() {
	static $store = array(
		'events' => array(),
		'open'   => false,
		'ready'  => false,
	);
	return $store;
}

/**
 * Fill the event catalog, once: free Mankai's events, then `mankai_api_events_init` for Pro and add-ons.
 *
 * @return void
 */
function mankai_api_init_events() {
	$store = &mankai_api_event_store();
	if ( $store['ready'] || $store['open'] ) {
		return;
	}
	$store['open'] = true;
	require_once mankai_api_dir() . 'events-catalog.php';
	foreach ( mankai_api_core_events() as $name => $definition ) {
		mankai_register_event( $name, $definition );
	}
	/**
	 * Register events here, with mankai_register_event(). Runs once, the first time the event catalog is asked for.
	 *
	 * @param string $version The API's version.
	 */
	do_action( 'mankai_api_events_init', mankai_api_version() );
	$store['open']  = false;
	$store['ready'] = true;
}

/**
 * Register an event. Only while the catalog is being filled (`mankai_api_events_init`).
 *
 * @param string              $name       `thing.what-happened`, lowercase, like an ability's name: `session.booked`.
 * @param array<string,mixed> $definition `label`, `description`, `scope` (the read scope a connection needs to hear
 *                                        it), `fields` (name => JSON Schema of each data field), `since`, `stability`.
 * @return bool Whether it was registered.
 */
function mankai_register_event( $name, array $definition ) {
	$store = &mankai_api_event_store();
	$name  = strtolower( trim( (string) $name ) );
	if ( ! $store['open'] || isset( $store['events'][ $name ] ) || ! mankai_api_is_ability_name( $name ) ) {
		return mankai_api_registry_wrong( $name, __( 'An event is registered once, on mankai_api_events_init, with a name like session.booked.', 'mankai-crm' ) );
	}
	$scope = (string) ( $definition['scope'] ?? '' );
	if ( ! mankai_api_is_scope( $scope ) || '.read' !== substr( $scope, -5 ) || '' === trim( (string) ( $definition['label'] ?? '' ) ) ) {
		return mankai_api_registry_wrong( $name, __( 'An event needs a label and a read scope.', 'mankai-crm' ) );
	}
	$fields                   = is_array( $definition['fields'] ?? null ) ? $definition['fields'] : array();
	$store['events'][ $name ] = array(
		'name'           => $name,
		'label'          => (string) $definition['label'],
		'description'    => (string) ( $definition['description'] ?? '' ),
		'scope'          => $scope,
		'payload_schema' => mankai_api_event_payload_schema( $fields ),
		'since'          => (string) ( $definition['since'] ?? mankai_api_version() ),
		'stability'      => 'stable' === ( $definition['stability'] ?? '' ) ? 'stable' : 'preview',
	);
	return true;
}

/**
 * The schema every payload of an event has: the envelope, and its own data fields.
 *
 * @param array<string,array<string,mixed>> $fields Field name => its JSON Schema.
 * @return array<string,mixed>
 */
function mankai_api_event_payload_schema( array $fields ) {
	return array(
		'type'                 => 'object',
		'required'             => array( 'event', 'version', 'occurred_at', 'data' ),
		'additionalProperties' => false,
		'properties'           => array(
			'event'       => array( 'type' => 'string' ),
			'version'     => array( 'type' => 'string' ),
			'occurred_at' => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'data'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $fields,
			),
		),
	);
}

/**
 * Every event, by name.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_events() {
	mankai_api_init_events();
	return mankai_api_event_store()['events'];
}

/**
 * One event, or null.
 *
 * @param string $name Its name.
 * @return array<string,mixed>|null
 */
function mankai_api_event( $name ) {
	return mankai_api_events()[ (string) $name ] ?? null;
}

/**
 * Whether anything listens to an event (its own action, or the one every event fires).
 *
 * @param string $name Event name.
 * @return bool
 */
function mankai_api_event_heard( $name ) {
	return (bool) has_action( 'mankai/event/' . $name ) || (bool) has_action( 'mankai/event' );
}

/**
 * Fire an event: `mankai/event/<name>` with its payload, then `mankai/event` with the name and payload. Fields the
 * event does not declare are dropped, and each kept field is cleaned by its schema.
 *
 * @param string              $name Event name.
 * @param array<string,mixed> $data Its data fields.
 * @return array<string,mixed>|null The payload sent, or null when the event is unknown or nobody listens.
 */
function mankai_api_emit( $name, array $data ) {
	$name = (string) $name;
	if ( ! mankai_api_event_heard( $name ) ) {
		return null;
	}
	$event = mankai_api_event( $name );
	if ( null === $event ) {
		return null;
	}
	$clean   = mankai_api_schema_clean( $event['payload_schema']['properties']['data'], $data );
	$payload = array(
		'event'       => $name,
		'version'     => mankai_api_version(),
		'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'data'        => is_array( $clean['value'] ) ? $clean['value'] : array(),
	);
	/**
	 * Fires when this event happens.
	 *
	 * @param array<string,mixed> $payload `event`, `version`, `occurred_at` (UTC), `data`.
	 */
	do_action( 'mankai/event/' . $name, $payload ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the event names the plan promises (section 4.2), as WordPress's own `wp_abilities_api_init` ability names use a slash.
	/**
	 * Fires when any event happens.
	 *
	 * @param string              $name    Event name.
	 * @param array<string,mixed> $payload As above.
	 */
	do_action( 'mankai/event', $name, $payload ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- as above.
	return $payload;
}

/**
 * A business hook fired (boot.php): its arguments read into the event's data fields, then fired.
 *
 * @param string  $name Event name.
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>|null
 */
function mankai_api_emit_from_hook( $name, array $args ) {
	if ( ! mankai_api_event_heard( (string) $name ) ) {
		return null;
	}
	$reader = mankai_api_hook_readers()[ (string) $name ] ?? null;
	if ( null === $reader ) {
		return null;
	}
	return mankai_api_emit( (string) $name, mankai_api_read_hook_args( $reader, $args ) );
}

/**
 * A hook's arguments as an event's data: each position named by the reader; a callable reader reads them itself.
 *
 * @param string[]|callable $reader Field name per argument position ('' drops it), or callback( array $args ): array.
 * @param mixed[]           $args   The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_hook_args( $reader, array $args ) {
	if ( is_callable( $reader ) ) {
		$data = call_user_func( $reader, $args );
		return is_array( $data ) ? $data : array();
	}
	$data = array();
	foreach ( (array) $reader as $i => $field ) {
		if ( '' !== $field && array_key_exists( $i, $args ) && is_scalar( $args[ $i ] ) ) {
			$data[ $field ] = $args[ $i ];
		}
	}
	return $data;
}

/**
 * How each of today's hooks' arguments become the event's data fields (boot.php names the hooks).
 *
 * @return array<string,string[]|callable>
 */
function mankai_api_hook_readers() {
	return array(
		'session.created'             => array( 'session_id', 'source' ),
		'session.booked'              => array( 'session_id', 'client_id' ),
		'session.rescheduled'         => 'mankai_api_read_rescheduled',
		'session.status-changed'      => array( 'session_id', 'status' ),
		'payment.received'            => array( 'payment_id', 'session_id', 'client_id' ),
		'payment.refunded'            => array( 'payment_id', 'session_id', 'amount', 'gateway' ),
		'invoice.overdue'             => array( 'session_id', 'stage' ),
		'quote.sent'                  => array( 'quote_id' ),
		'quote.approved'              => array( 'quote_id', 'session_id' ),
		'quote.declined'              => array( 'quote_id' ),
		'quote.changes-requested'     => array( 'quote_id' ),
		'contract.sent'               => 'mankai_api_read_contract_sent',
		'contract.signed'             => array( 'document_id', 'session_id', 'client_id' ),
		'gallery.created'             => array( 'gallery_id' ),
		'gallery.published'           => array( 'gallery_id' ),
		'gallery.delivered'           => array( 'gallery_id', 'session_id', 'client_id' ),
		'gallery.viewed'              => array( 'gallery_id', 'viewer_id' ),
		'gallery.favorites-submitted' => array( 'gallery_id', 'client_id' ),
		'gallery.expiring'            => array( 'gallery_id', 'expires', 'days_left' ),
		'print-order.placed'          => array( 'payment_id', 'gallery_id', 'client_id' ),
		'lead.created'                => array( 'lead_id' ),
		'lead.converted'              => array( 'lead_id', 'session_id' ),
		'form.completed'              => array( 'questionnaire_id', 'client_id' ),
		'message.received'            => 'mankai_api_read_message_received',
		'quote.viewed'                => array( 'quote_id' ),
		'quote.expired'               => 'mankai_api_read_quote_expired',
		'contact-form.submitted'      => array( 'lead_id', '', '', 'form' ),
		'intake.submitted'            => array( 'lead_id', 'client_id' ),
		'lead.status-changed'         => array( 'lead_id', 'from', 'to', 'by' ),
		'client.created'              => array( 'client_id', 'lead_id', 'source' ),
		'booking.abandoned'           => 'mankai_api_read_booking_abandoned',
	);
}

/**
 * `mankai_quote_expired` ( quote id ) as quote.expired's data: the quote, and the lead and client it is for.
 *
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_quote_expired( array $args ) {
	$quote_id = is_numeric( $args[0] ?? null ) ? absint( $args[0] ) : 0;
	return array(
		'quote_id'  => $quote_id,
		'lead_id'   => $quote_id ? absint( get_post_meta( $quote_id, 'mankai_lead_id', true ) ) : 0,
		'client_id' => mankai_api_record_client_id( 'quote', $quote_id ),
	);
}

/**
 * `mankai_conversation_client_message` ( conversation id, message id ) as message.received's data: the message, and
 * the account and lead of the person who wrote it (Messages works them out: mankai_conv_message_author_people()), so
 * a listener can stop what it was sending them when they reply. `identity_proven` is false when the writer was only
 * named by an address someone typed, so a listener can ignore a lead a stranger may have claimed. An assistant hears
 * nothing about a client kept away from AI (webhooks.php reads `client_id`, as for every event).
 *
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_message_received( array $args ) {
	$message_id = is_numeric( $args[1] ?? null ) ? absint( $args[1] ) : 0;
	$who        = $message_id && function_exists( 'mankai_conv_message_author_people' ) ? mankai_conv_message_author_people( $message_id ) : array();
	return array(
		'conversation_id' => is_numeric( $args[0] ?? null ) ? absint( $args[0] ) : 0,
		'message_id'      => $message_id,
		'client_id'       => absint( $who['client_id'] ?? 0 ),
		'lead_id'         => absint( $who['lead_id'] ?? 0 ),
		'identity_proven' => ! empty( $who['proven'] ),
	);
}

/**
 * `mankai_portal_booking_abandoned` ( checkout id, row ) as booking.abandoned's data. The row is the pending checkout
 * (its `post_data` holds the service) or Mankai's slim copy of it; either way only ids and the service's key go out.
 *
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_booking_abandoned( array $args ) {
	$row  = is_array( $args[1] ?? null ) ? $args[1] : array();
	$post = is_array( $row['post_data'] ?? null ) ? $row['post_data'] : array();
	return array(
		'checkout_id'  => is_scalar( $args[0] ?? null ) ? sanitize_key( (string) $args[0] ) : '',
		'client_id'    => absint( $row['user_id'] ?? 0 ),
		'session_type' => sanitize_key( (string) ( $row['session_type'] ?? $post['session_type_key'] ?? '' ) ),
		'started_at'   => mankai_api_utc_time( $row['started_at'] ?? $row['_created'] ?? 0 ),
	);
}

/**
 * A time as the API gives it: ISO 8601 in UTC (`2026-11-27T10:00:00Z`), or '' when there is none. A Unix time, or a
 * stored `Y-m-d H:i:s` that is already UTC (a `*_gmt` column, the API's own tables).
 *
 * @param mixed $value Unix time or a UTC date and time.
 * @return string
 */
function mankai_api_utc_time( $value ) {
	if ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^\d{9,11}$/', $value ) ) ) {
		return (int) $value > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $value ) : '';
	}
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( '' === $value || 0 === strpos( $value, '0000-00-00' ) ) {
		return '';
	}
	try {
		$time = new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return '';
	}
	return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
}

/**
 * `mankai_portal_session_rescheduled` ( session id, before, after, context ) as session.rescheduled's data.
 *
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_rescheduled( array $args ) {
	$before = is_array( $args[1] ?? null ) ? $args[1] : array();
	$after  = is_array( $args[2] ?? null ) ? $args[2] : array();
	$ctx    = is_array( $args[3] ?? null ) ? $args[3] : array();
	return array(
		'session_id' => $args[0] ?? 0,
		'from_date'  => (string) ( $before['session_date'] ?? '' ),
		'from_time'  => (string) ( $before['session_time'] ?? '' ),
		'to_date'    => (string) ( $after['session_date'] ?? '' ),
		'to_time'    => (string) ( $after['session_time'] ?? '' ),
		'by'         => 'client' === ( $ctx['actor'] ?? '' ) ? 'client' : 'staff',
	);
}

/**
 * `mankai_portal_document_sent` ( instance, project id ) as contract.sent's data.
 *
 * @param mixed[] $args The hook's arguments.
 * @return array<string,mixed>
 */
function mankai_api_read_contract_sent( array $args ) {
	$instance = is_array( $args[0] ?? null ) ? $args[0] : array();
	return array(
		'document_id' => (string) ( $instance['instance_id'] ?? '' ),
		'session_id'  => $args[1] ?? 0,
	);
}

/**
 * A data field's JSON Schema: an id, a short piece of text, a number or a yes/no.
 *
 * @param string $kind `id`, `text`, `date`, `number`, `integer` or `boolean`.
 * @return array<string,mixed>
 */
function mankai_api_event_field( $kind ) {
	$schemas = array(
		'id'      => array(
			'type'    => 'integer',
			'minimum' => 0,
		),
		'integer' => array( 'type' => 'integer' ),
		'number'  => array( 'type' => 'number' ),
		'boolean' => array( 'type' => 'boolean' ),
		'text'    => array(
			'type'      => 'string',
			'maxLength' => 64,
		),
		'date'    => array(
			'type'      => 'string',
			'maxLength' => 32,
		),
	);
	return $schemas[ $kind ] ?? $schemas['text'];
}
