<?php
/**
 * Resource `invoice-editor`: the full-screen invoice editor (route `invoices-edit`, src/features/invoices/editor*.php)
 * as data, its live preview and its save.
 *
 * `editor` answers what the PHP page prints from (mankai_portal_invoice_editor_context_for()): the fields, the line
 * rows, the clients the picker lists, the payment plan presets, the words that carry a number or a setting, and the
 * sheet the preview starts with. `preview` answers the invoice sheet for the unsaved fields through
 * mankai_portal_invoice_editor_preview(), the function the old preview handler calls: the sheet that makes the PDF and
 * the client's page, so every line total, the subtotal, the tax, the plan fee, the deposit and the due date are PHP's.
 * `save` runs mankai_portal_invoice_editor_save(), the function the old save handler calls, with the same fields:
 * its checks (the finance permission, the per-invoice access, the payments lock, a client to open it, a priced
 * line), its words and its one email when a draft is opened. An existing invoice's save carries the version its
 * editor was drawn with; an older one answers `conflict` and saves nothing.
 *
 * The browser sends the form's fields by name; build_input() puts them back under the names the form posts
 * (cp_general_invoice_*), slashed as WordPress delivers $_POST, so both paths read one shape.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/editor-common.php';

/**
 * Permission for every operation: staff who may manage money and, for an existing invoice, access to it. A post that
 * is not an invoice is left to the editor's own check, which refuses it with its own words.
 *
 * @param array<string,mixed> $args `invoice` (the address's value) or `id`.
 * @return bool
 */
function mankai_app_invoice_editor_may( array $args ) {
	if ( ! mankai_app_is_staff() || ! mankai_portal_user_can_manage_finance() ) {
		return false;
	}
	$id = isset( $args['id'] ) ? (int) $args['id'] : absint( $args['invoice'] ?? 0 );
	if ( $id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $id ) ) {
		return true;
	}
	return mankai_portal_user_can_staff_access_invoice( get_current_user_id(), $id );
}

/**
 * An invoice's version: changes whenever anything its editor shows does (its post, its fields and lines, and whether
 * payments lock it).
 *
 * @param int $id Invoice post ID.
 * @return string '' when it is not a standalone invoice.
 */
function mankai_app_invoice_editor_version( $id ) {
	$id   = (int) $id;
	$post = $id > 0 ? get_post( $id ) : null;
	if ( ! $post || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== $post->post_type ) {
		return '';
	}
	return mankai_app_version_of(
		array(
			$post->post_modified_gmt,
			$post->post_status,
			mankai_portal_invoice_editor_saved_fields( $id ),
			(bool) mankai_portal_entity_has_completed_payments( $id ),
		)
	);
}

/**
 * The clients the picker lists, each as the page shows it.
 *
 * @param int $client_id The invoice's client.
 * @return array<int,array{id:int,name:string,email:string,label:string}>
 */
function mankai_app_invoice_editor_clients( $client_id ) {
	$out = array();
	foreach ( mankai_portal_invoice_editor_client_choices( (int) $client_id ) as $uid => $client ) {
		$out[] = array( 'id' => (int) $uid ) + array_map( 'mankai_app_editor_shown', $client );
	}
	return $out;
}

/**
 * The line rows as the page prints them into their fields: the description as shown, the note as typed
 * (esc_textarea() keeps every character).
 *
 * @param array<int,array<string,string>> $rows mankai_portal_invoice_editor_form_rows().
 * @return array<int,array<string,string>>
 */
function mankai_app_invoice_editor_rows( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$row['label'] = mankai_app_editor_shown( $row['label'] );
		$out[]        = $row;
	}
	return $out;
}

/**
 * The editor as data, from its context.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context_for().
 * @return array<string,mixed>
 */
function mankai_app_shape_invoice_editor( array $ctx ) {
	$clients = mankai_app_invoice_editor_clients( (int) $ctx['client_id'] );
	$tax     = array_map( static fn( $v ) => is_string( $v ) ? mankai_app_editor_shown( $v ) : $v, mankai_portal_invoice_editor_tax_words( $ctx['tax_locked'] ) );
	$presets = array();
	foreach ( $ctx['presets'] as $preset ) {
		$presets[] = array_merge( $preset, array( 'label' => mankai_app_editor_shown( $preset['label'] ) ) );
	}
	return array(
		'id'        => (int) $ctx['id'],
		'is_new'    => (bool) $ctx['is_new'],
		'locked'    => (bool) $ctx['locked'],
		'heading'   => mankai_app_editor_shown( $ctx['heading'] ),
		'close_url' => (string) $ctx['close_url'],
		'list_url'  => (string) $ctx['list_url'],
		// Each value as the PHP page prints it into its field.
		'fields'    => array(
			'title'      => mankai_app_editor_shown( $ctx['title'] ),
			'client'     => isset( $clients[0] ) && (int) $ctx['client_id'] > 0 && (int) $clients[0]['id'] === (int) $ctx['client_id'] ? (string) $ctx['client_id'] : '',
			'mode'       => (string) $ctx['mode'],
			'deposit'    => (string) $ctx['deposit'],
			'months'     => (string) $ctx['months'],
			'fee'        => (string) $ctx['fee'],
			'due_day'    => $ctx['due_day'] ? (string) $ctx['due_day'] : '',
			'start'      => (string) $ctx['billing_start'],
			'preset'     => (string) $ctx['preset'],
			'tax'        => (bool) $ctx['tax_on'],
			'tax_recalc' => (bool) $ctx['tax_recalc'],
			'notes'      => (string) $ctx['notes'],
			'due'        => (string) $ctx['due'],
			'draft'      => (bool) $ctx['is_draft'],
			'print'      => (bool) $ctx['is_print'],
		),
		'rows'      => mankai_app_invoice_editor_rows( array_values( $ctx['rows'] ) ),
		'clients'   => $clients,
		'presets'   => $presets,
		'symbol'    => (string) mankai_portal_get_currency_symbol( (string) $ctx['currency'] ),
		'open_mail' => (bool) $ctx['open_mail'],
		'words'     => array(
			'due_hint'   => mankai_portal_invoice_editor_due_hint(),
			'open_sub'   => mankai_portal_invoice_editor_open_sub( ! empty( $ctx['open_mail'] ) ),
			'tax_label'  => $tax['label'],
			'tax_sub'    => $tax['sub'],
			'tax_zero'   => $tax['zero'],
			'tax_recalc' => $tax['recalc'],
		),
		'urls'      => array(
			'plans' => mankai_portal_invoice_editor_settings_url( 'invoicing-plans' ),
			'tax'   => mankai_portal_invoice_editor_settings_url( 'invoicing-tax' ),
		),
		'sheet'     => array( 'html' => mankai_portal_invoice_editor_initial_sheet( $ctx ) ),
	);
}

/**
 * `editor`: the editor for the address's `invoice` (an ID or `new`) and `client`.
 *
 * @param array<string,mixed> $args invoice, client.
 * @return array<string,mixed>
 */
function mankai_app_invoice_editor_op_editor( array $args ) {
	$ctx = mankai_portal_invoice_editor_context_for( (string) ( $args['invoice'] ?? '' ), (int) ( $args['client'] ?? 0 ) );
	if ( null === $ctx ) {
		return mankai_app_fail( 'not_found', __( 'This invoice is not available.', 'mankai-crm' ) );
	}
	return mankai_app_ok(
		mankai_app_shape_invoice_editor( $ctx ),
		array(
			'record' => array(
				'id'      => (int) $ctx['id'],
				'version' => mankai_app_invoice_editor_version( (int) $ctx['id'] ),
			),
		)
	);
}

/**
 * The fields under the names the form posts, slashed as WordPress delivers $_POST. A field the form only has in
 * some states (the preset select, the recalculate box, the Draft and Open choice) is posted only when the browser
 * sent it, and a box that is not ticked is not posted, as a browser posts a form.
 *
 * @param array<string,mixed> $args The operation's sanitized arguments.
 * @return array<string,mixed>
 */
function mankai_app_invoice_editor_input( array $args ) {
	$names = array(
		'title'   => 'cp_general_invoice_title',
		'client'  => 'cp_general_invoice_client',
		'mode'    => 'cp_general_invoice_payment_mode',
		'preset'  => 'cp_general_invoice_payment_plan_preset',
		'deposit' => 'cp_general_invoice_deposit_percent',
		'months'  => 'cp_general_invoice_plan_months',
		'fee'     => 'cp_general_invoice_finance_charge_percent',
		'due_day' => 'cp_general_invoice_billing_due_day',
		'start'   => 'cp_general_invoice_billing_start',
		'due'     => 'cp_general_invoice_due_date',
		'notes'   => 'cp_general_invoice_admin_notes',
	);
	$input = array( 'cp_general_invoice_id' => (string) (int) ( $args['id'] ?? 0 ) );
	foreach ( $names as $arg => $name ) {
		if ( array_key_exists( $arg, $args ) ) {
			$input[ $name ] = (string) $args[ $arg ];
		}
	}
	if ( array_key_exists( 'draft', $args ) ) {
		$input['cp_general_invoice_save_as_draft'] = $args['draft'] ? '1' : '';
	}
	foreach ( array(
		'tax'        => 'cp_general_invoice_taxes_enabled',
		'tax_recalc' => 'cp_general_invoice_tax_recalc',
	) as $arg => $name ) {
		if ( ! empty( $args[ $arg ] ) ) {
			$input[ $name ] = '1';
		}
	}
	$rows = array();
	foreach ( (array) ( $args['rows'] ?? array() ) as $row ) {
		$key = (int) ( $row['key'] ?? count( $rows ) );
		unset( $row['key'] );
		$rows[ $key ] = array_map( 'strval', $row );
	}
	$input['cp_general_invoice_rows'] = $rows;
	return wp_slash( $input );
}

/**
 * `preview`: the invoice sheet for the unsaved fields. Nothing is stored.
 *
 * @param array<string,mixed> $args The form's fields and `id`.
 * @return array<string,mixed>
 */
function mankai_app_invoice_editor_op_preview( array $args ) {
	$result = mankai_portal_invoice_editor_preview( mankai_app_invoice_editor_input( $args ), (int) ( $args['id'] ?? 0 ) );
	if ( is_wp_error( $result ) ) {
		return mankai_app_editor_refusal( $result );
	}
	return mankai_app_ok( array( 'html' => (string) $result['html'] ) );
}

/**
 * `save`: the editor's save. A new invoice (`id` 0) has no version to carry; an existing one must carry the version
 * its editor was drawn with.
 *
 * @param array<string,mixed> $args The form's fields, `id` and `version`.
 * @return array<string,mixed>
 */
function mankai_app_invoice_editor_op_save( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( $id > 0 ) {
		$now = mankai_app_invoice_editor_version( $id );
		if ( '' === $now ) {
			return mankai_app_fail( 'not_found', __( 'This invoice is not available.', 'mankai-crm' ) );
		}
		if ( '' === (string) ( $args['version'] ?? '' ) ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( $now !== (string) $args['version'] ) {
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_invoice_editor_current( $id ) ) );
		}
	}
	$saved = mankai_portal_invoice_editor_save( $id, (string) ( $args['due'] ?? '' ), mankai_app_invoice_editor_input( $args ) );
	if ( is_wp_error( $saved ) ) {
		return mankai_app_editor_refusal( $saved );
	}
	return mankai_app_ok(
		array(
			'id'       => (int) $saved['id'],
			'status'   => (string) $saved['status'],
			'notice'   => (string) $saved['notice'],
			'heading'  => (string) $saved['heading'],
			'view_url' => (string) $saved['view_url'],
			'edit_url' => (string) $saved['edit_url'],
		),
		array(
			'record' => array(
				'id'      => (int) $saved['id'],
				'version' => mankai_app_invoice_editor_version( (int) $saved['id'] ),
			),
		)
	);
}

/**
 * The invoice as it now is, for a `conflict`: its ID and version.
 *
 * @param int $id Invoice post ID.
 * @return array{id:int,version:string}
 */
function mankai_app_invoice_editor_current( $id ) {
	return array(
		'id'      => (int) $id,
		'version' => mankai_app_invoice_editor_version( (int) $id ),
	);
}

/**
 * `strings`: the editor's words (src/features/invoices/editor*.php and the script's own).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_invoice_editor_op_strings( array $args ) {
	unset( $args );
	require_once __DIR__ . '/invoice-editor-strings.php';
	return mankai_app_ok(
		mankai_app_invoice_editor_strings(),
		array(
			'writes'   => mankai_app_resource_writes( 'invoice-editor' ),
			'list_url' => mankai_portal_invoice_editor_list_url(),
		)
	);
}
