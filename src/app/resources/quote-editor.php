<?php
/**
 * Resource `quote-editor`: the full-screen quote editor (route `quotes-edit`, src/features/quotes/editor*.php) as
 * data, its live preview and its save (and send).
 *
 * `editor` answers what the PHP page prints from (mankai_quote_editor_context_for()): the fields, the line rows, the
 * people the picker lists (clients and leads), the session types, the words that carry a number, a setting or a
 * status, and the sheet the preview starts with. `preview` answers the quote sheet for the unsaved fields through
 * mankai_quote_editor_preview(), so every figure on it (line totals, discount, tax, total, deposit) is PHP's.
 * `save` runs mankai_quote_editor_save(), the function the old save handler calls, with its checks (the finance
 * permission, the per-quote access, a quote that can still change) and its send. An existing quote's save carries
 * the version its editor was drawn with; an older one answers `conflict` and saves and sends nothing.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php). What both editors' resources share is
 * editor-common.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/editor-common.php';

/**
 * Permission for every operation: staff who may manage money and, for an existing quote, access to it. A post that
 * is not a quote is left to the editor's own check.
 *
 * @param array<string,mixed> $args `quote` (the address's value) or `id`.
 * @return bool
 */
function mankai_app_quote_editor_may( array $args ) {
	if ( ! mankai_app_is_staff() || ! mankai_portal_user_can_manage_finance() ) {
		return false;
	}
	$id = isset( $args['id'] ) ? (int) $args['id'] : absint( $args['quote'] ?? 0 );
	if ( $id < 1 || ! defined( 'MANKAI_QUOTE_CPT' ) || MANKAI_QUOTE_CPT !== get_post_type( $id ) ) {
		return true;
	}
	return mankai_quote_editor_can_open( $id );
}

/**
 * A quote's version: changes whenever anything its editor shows does.
 *
 * @param int $id Quote post ID.
 * @return string '' when it is not a quote.
 */
function mankai_app_quote_editor_version( $id ) {
	$id   = (int) $id;
	$post = $id > 0 ? get_post( $id ) : null;
	if ( ! $post || ! defined( 'MANKAI_QUOTE_CPT' ) || MANKAI_QUOTE_CPT !== $post->post_type ) {
		return '';
	}
	return mankai_app_version_of( array( $post->post_modified_gmt, $post->post_status, mankai_quote_get( $id ) ) );
}

/**
 * The people the picker lists, each as the page shows it, with their avatar's parts.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context_for().
 * @return array<int,array<string,mixed>>
 */
function mankai_app_quote_editor_people( array $ctx ) {
	$shown = 'mankai_app_editor_shown';
	$out   = array();
	foreach ( mankai_quote_editor_client_choices( $ctx ) as $key => $p ) {
		$name  = '' !== $p['name'] ? $p['name'] : $p['email'];
		$user  = 0 === strpos( (string) $key, 'u:' ) ? absint( substr( (string) $key, 2 ) ) : 0;
		$out[] = array(
			'key'    => (string) $key,
			'name'   => $shown( $name ),
			'sub'    => $shown( implode( ' · ', array_filter( array( $p['kind'], $p['email'] ), 'strlen' ) ) ),
			'label'  => $shown( mankai_quote_editor_person_label( $p ) ),
			'avatar' => mankai_ui_person_avatar_parts( $name, $name . ( $user ? '#' . $user : '' ), 'sm' ),
		);
	}
	return $out;
}

/**
 * The session types, with the values the Session tab puts in its fields (PHP's, so the browser formats nothing).
 *
 * @param string $keep The quote's own type.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_quote_editor_types( $keep ) {
	$out = array();
	foreach ( mankai_quote_editor_session_types( $keep ) as $key => $type ) {
		$out[] = array(
			'key'            => (string) $key,
			'label'          => mankai_app_editor_shown( $type['label'] ),
			'priced'         => $type['price'] > 0,
			'price_text'     => (string) $type['price_text'],
			'price_field'    => $type['price'] > 0 ? number_format( (float) $type['price'], 2, '.', '' ) : '',
			'duration'       => $type['duration'] ? (string) $type['duration'] : '',
			'retainer_field' => $type['retainer'] > 0 ? number_format( (float) $type['retainer'], 2, '.', '' ) : '',
		);
	}
	return $out;
}

/**
 * The quote's line rows as the form shows them (one blank row when it has none).
 *
 * @param array<string,mixed> $quote Quote row.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_quote_editor_rows( array $quote ) {
	$lines = mankai_quote_lines_normalize( $quote['line_items'] ?? array() );
	$rows  = $lines ? array_map( 'mankai_quote_editor_form_row', $lines ) : array( mankai_quote_editor_form_row( array() ) );
	foreach ( $rows as $n => $row ) {
		$rows[ $n ]['description'] = mankai_app_editor_shown( $row['description'] );
	}
	return array_values( $rows );
}

/**
 * The editor as data, from its context.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context_for().
 * @return array<string,mixed>
 */
function mankai_app_shape_quote_editor( array $ctx ) {
	$q       = $ctx['quote'];
	$shown   = 'mankai_app_editor_shown';
	$symbol  = (string) mankai_portal_get_currency_symbol( (string) $ctx['currency'] );
	$people  = mankai_app_quote_editor_people( $ctx );
	$current = array_values( array_filter( $people, static fn( $p ) => $p['key'] === (string) $ctx['client_key'] ) );
	$display = mankai_quote_display_status( $q );
	$units   = array();
	foreach ( mankai_quote_editor_discount_units( $symbol ) as $type => $unit ) {
		$units[] = array( $type, $unit[0], $unit[1] );
	}
	return array(
		'id'        => (int) $ctx['id'],
		'is_new'    => (bool) $ctx['is_new'],
		'locked'    => (bool) $ctx['locked'],
		'status'    => (string) $ctx['status'],
		'heading'   => $shown( $ctx['heading'] ),
		'close_url' => (string) $ctx['close_url'],
		'list_url'  => (string) $ctx['list_url'],
		'copy_url'  => mankai_quote_editor_url( 0, array( 'from' => (int) $ctx['id'] ) ),
		'fields'    => array(
			'title'    => $shown( (string) ( $q['title'] ?? '' ) ),
			'client'   => $current ? (string) $ctx['client_key'] : '',
			'valid'    => mankai_quote_clean_ymd( $q['valid_until'] ?? '' ),
			'discount' => mankai_quote_editor_discount_field( $q ),
			'session'  => array_map( $shown, mankai_quote_editor_session_fields( $q ) ),
			'notes'    => (string) ( $q['notes'] ?? '' ),
			'internal' => (string) ( $q['internal_note'] ?? '' ),
		),
		'rows'      => mankai_app_quote_editor_rows( $q ),
		'people'    => $people,
		'types'     => mankai_app_quote_editor_types( (string) ( $q['session_type'] ?? '' ) ),
		'symbol'    => $symbol,
		'pill'      => array(
			'slug'  => str_replace( '_', '-', $display ),
			'label' => mankai_quote_status_label( $display ),
		),
		'words'     => array(
			'status'       => mankai_quote_editor_status_sentence( (string) $ctx['status'] ),
			'valid_hint'   => mankai_quote_editor_valid_hint(),
			'locked_title' => mankai_quote_editor_locked_title( (string) $ctx['status'] ),
			'units'        => $units,
			'send'         => 'sent' === $ctx['status'] ? __( 'Save & resend', 'mankai-crm' ) : __( 'Save & send', 'mankai-crm' ),
			'send_message' => mankai_quote_send_confirm_message(),
		),
		'urls'      => array( 'plans' => mankai_portal_invoice_editor_settings_url( 'invoicing-plans' ) ),
		'sheet'     => array( 'html' => mankai_quote_editor_initial_sheet( $ctx ) ),
	);
}

/**
 * `editor`: the editor for the address's `quote` (an ID or `new`), and a new quote's `from`, `client`, `lead`.
 *
 * @param array<string,mixed> $args quote, from, client, lead.
 * @return array<string,mixed>
 */
function mankai_app_quote_editor_op_editor( array $args ) {
	$new = array(
		'from'   => (int) ( $args['from'] ?? 0 ),
		'client' => (int) ( $args['client'] ?? 0 ),
		'lead'   => (int) ( $args['lead'] ?? 0 ),
	);
	$ctx = mankai_quote_editor_context_for( (string) ( $args['quote'] ?? '' ), $new );
	if ( null === $ctx ) {
		return mankai_app_fail( 'not_found', __( 'This quote is not available.', 'mankai-crm' ) );
	}
	return mankai_app_ok(
		mankai_app_shape_quote_editor( $ctx ),
		array(
			'record' => array(
				'id'      => (int) $ctx['id'],
				'version' => mankai_app_quote_editor_version( (int) $ctx['id'] ),
			),
		)
	);
}

/**
 * The fields under the names the form posts, slashed as WordPress delivers $_POST; a ticked box is posted as 1, an
 * unticked one not at all.
 *
 * @param array<string,mixed> $args The operation's sanitized arguments.
 * @return array<string,mixed>
 */
function mankai_app_quote_editor_input( array $args ) {
	$names = array(
		'title'         => 'cp_quote_title',
		'client'        => 'cp_quote_client',
		'valid'         => 'mankai_quote_valid_until',
		'discount_type' => 'cp_quote_discount_type',
		'discount'      => 'cp_quote_discount_value',
		'type'          => 'cp_quote_session_type',
		'date'          => 'cp_quote_session_date',
		'time'          => 'cp_quote_session_time',
		'duration'      => 'cp_quote_session_duration',
		'location'      => 'cp_quote_session_location',
		'retainer'      => 'cp_quote_retainer',
		'notes'         => 'cp_quote_notes',
		'internal'      => 'cp_quote_internal_note',
	);
	$input = array( 'cp_quote_id' => (string) (int) ( $args['id'] ?? 0 ) );
	foreach ( $names as $arg => $name ) {
		if ( array_key_exists( $arg, $args ) ) {
			$input[ $name ] = (string) $args[ $arg ];
		}
	}
	$rows = array();
	foreach ( (array) ( $args['rows'] ?? array() ) as $row ) {
		$key = (int) ( $row['key'] ?? count( $rows ) );
		$out = array();
		foreach ( array( 'id', 'description', 'qty', 'unit_price', 'note' ) as $field ) {
			if ( array_key_exists( $field, $row ) ) {
				$out[ $field ] = (string) $row[ $field ];
			}
		}
		foreach ( array( 'optional', 'default_on' ) as $box ) {
			if ( ! empty( $row[ $box ] ) ) {
				$out[ $box ] = '1';
			}
		}
		$rows[ $key ] = $out;
	}
	$input['cp_quote_rows'] = $rows;
	return wp_slash( $input );
}

/**
 * `preview`: the quote sheet for the unsaved fields. Nothing is stored.
 *
 * @param array<string,mixed> $args The form's fields and `id`.
 * @return array<string,mixed>
 */
function mankai_app_quote_editor_op_preview( array $args ) {
	$result = mankai_quote_editor_preview( (int) ( $args['id'] ?? 0 ), mankai_app_quote_editor_input( $args ) );
	if ( is_wp_error( $result ) ) {
		return mankai_app_editor_refusal( $result );
	}
	return mankai_app_ok( array( 'html' => (string) $result['html'] ) );
}

/**
 * `save`: the editor's save, and its send when `send` is set. A new quote (`id` 0) has no version to carry.
 *
 * @param array<string,mixed> $args The form's fields, `id`, `send` and `version`.
 * @return array<string,mixed>
 */
function mankai_app_quote_editor_op_save( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( $id > 0 ) {
		$now = mankai_app_quote_editor_version( $id );
		if ( '' === $now ) {
			return mankai_app_fail( 'not_found', __( 'This quote is not available.', 'mankai-crm' ) );
		}
		if ( '' === (string) ( $args['version'] ?? '' ) ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( $now !== (string) $args['version'] ) {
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
	}
	$saved = mankai_quote_editor_save( $id, mankai_app_quote_editor_input( $args ), ! empty( $args['send'] ) );
	if ( is_wp_error( $saved ) ) {
		return mankai_app_editor_refusal( $saved );
	}
	return mankai_app_ok(
		$saved,
		array(
			'record' => array(
				'id'      => (int) $saved['id'],
				'version' => mankai_app_quote_editor_version( (int) $saved['id'] ),
			),
		)
	);
}

/**
 * `strings`: the editor's words.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_quote_editor_op_strings( array $args ) {
	unset( $args );
	require_once __DIR__ . '/quote-editor-strings.php';
	return mankai_app_ok(
		mankai_app_quote_editor_strings(),
		array(
			'writes'   => mankai_app_resource_writes( 'quote-editor' ),
			'list_url' => mankai_quote_portal_view_url( 0 ),
		)
	);
}
