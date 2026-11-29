<?php
/**
 * The full-screen invoice editor (route `invoices-edit`).
 *
 * `admin.php?page=mankai&route=invoices-edit&invoice=<id>` edits a standalone
 * invoice (mankai_crm_invoice); `&invoice=new` starts one, and `&client=<user id>`
 * picks its client. The Close bar covers the nav; the page is a tall tabbed
 * pane on the left (editor-panes.php) and the invoice sheet as a live preview
 * on the right, re-rendered by AJAX as fields change (editor-ajax.php).
 *
 * The route and its workspace-registry row are added through the
 * `mankai_admin_portal_route_map` / `mankai_admin_portal_workspace_registry` filters.
 * The old `cp_new_invoice` / `cp_edit_general_invoice` links land here through
 * mankai_portal_invoice_editor_maybe_redirect().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_route_map', 'mankai_portal_invoice_editor_register_route' );
add_filter( 'mankai_admin_portal_workspace_registry', 'mankai_portal_invoice_editor_register_destination' );
add_filter( 'mankai_mobile_route_support_matrix', 'mankai_portal_invoice_editor_mobile_support' );
add_filter( 'mankai_admin_portal_route_titles', 'mankai_portal_invoice_editor_route_title' );
add_filter( 'mankai_admin_portal_mobile_active_routes', 'mankai_portal_invoice_editor_mobile_active_route' );
add_filter( 'admin_body_class', 'mankai_portal_invoice_editor_body_class', 20 );
add_action( 'admin_init', 'mankai_portal_invoice_editor_maybe_redirect', 5 );

/**
 * The shared editor frame's body class (assets/css/components/doc-editor.css).
 *
 * @param string $classes Admin body classes.
 * @return string
 */
function mankai_portal_invoice_editor_body_class( $classes ) {
	return 'invoices-edit' === mankai_portal_invoice_editor_current_route() ? $classes . ' cp-doc-editor-page' : $classes;
}

/**
 * Add the `invoices-edit` route.
 *
 * @param array<string,array<string,mixed>> $routes Route slug => config.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_invoice_editor_register_route( $routes ) {
	if ( is_array( $routes ) && ! isset( $routes['invoices-edit'] ) ) {
		$routes['invoices-edit'] = array(
			'callback' => 'mankai_portal_invoice_editor_page',
			'title'    => __( 'Edit invoice', 'mankai-crm' ),
		);
	}
	return $routes;
}

/**
 * Give `invoices-edit` its workspace home: a contextual page under Invoices.
 *
 * @param array<string,array<string,mixed>> $registry Destination id => entry.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_invoice_editor_register_destination( $registry ) {
	if ( ! is_array( $registry ) || isset( $registry['invoices-edit'] ) ) {
		return $registry;
	}
	$registry['invoices-edit'] = array(
		'route'             => 'invoices-edit',
		'cps_tab'           => null,
		'workspace'         => 'money',
		'treatment'         => 'contextual',
		'parent'            => 'invoices',
		'modes'             => array( 'both' ),
		'settings_group'    => null,
		'settings_parent'   => null,
		'settings_pageless' => false,
		'optional'          => false,
		'module'            => '',
		'highlight'         => 'invoices',
		'label'             => 'Edit invoice',
		'notes'             => 'Full-screen invoice editor (src/features/invoices/editor.php).',
	);
	return $registry;
}

/**
 * On the staff mobile surface the editor gets the same support level as the
 * invoices list (the "desktop editor required" screen), not a desktop page
 * without its styles.
 *
 * @param array<string,string> $matrix Base route slug => mobile | desktop-interstitial | responsive-desktop.
 * @return array<string,string>
 */
function mankai_portal_invoice_editor_mobile_support( $matrix ) {
	if ( is_array( $matrix ) && ! isset( $matrix['invoices-edit'] ) ) {
		$matrix['invoices-edit'] = (string) ( $matrix['invoices'] ?? 'desktop-interstitial' );
	}
	return $matrix;
}

/**
 * The editor's page title (the header and the browser tab).
 *
 * @param array<string,string> $titles Route slug => title.
 * @return array<string,string>
 */
function mankai_portal_invoice_editor_route_title( $titles ) {
	$titles                  = is_array( $titles ) ? $titles : array();
	$titles['invoices-edit'] = __( 'Edit invoice', 'mankai-crm' );
	return $titles;
}

/**
 * On phones the editor highlights the same nav item as the invoices list.
 *
 * @param array<string,string> $map Route slug => mobile nav route.
 * @return array<string,string>
 */
function mankai_portal_invoice_editor_mobile_active_route( $map ) {
	$map                  = is_array( $map ) ? $map : array();
	$map['invoices-edit'] = (string) ( $map['invoices'] ?? 'invoices' );
	return $map;
}

/**
 * The editor's URL.
 *
 * @param int                 $invoice_id Invoice post ID; 0 starts a new invoice.
 * @param array<string,mixed> $args       Extra query args, e.g. `client` (user ID) for a new invoice.
 * @return string
 */
function mankai_portal_invoice_editor_url( $invoice_id = 0, array $args = array() ) {
	$invoice_id = absint( $invoice_id );
	$query      = array_merge( array( 'invoice' => $invoice_id ? (string) $invoice_id : 'new' ), $args );
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'invoices-edit', $query );
	}
	return add_query_arg(
		array_merge(
			array(
				'page'  => 'mankai',
				'route' => 'invoices-edit',
			),
			$query
		),
		admin_url( 'admin.php' )
	);
}

/**
 * The invoices list.
 *
 * @return string
 */
function mankai_portal_invoice_editor_list_url() {
	return function_exists( 'mankai_portal_get_admin_invoices_page_url' )
		? mankai_portal_get_admin_invoices_page_url()
		: admin_url( 'admin.php?page=mankai&route=invoices' );
}

/**
 * One query-string value, unslashed and sanitized. Routing only: nothing is stored.
 *
 * @param string $key Query key.
 * @return string
 */
function mankai_portal_invoice_editor_get_arg( $key ) {
	if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return '';
	}
	return sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
}

/**
 * First segment of the staff route this request is for.
 *
 * @return string
 */
function mankai_portal_invoice_editor_current_route() {
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] )
		? (string) $GLOBALS['mankai_admin_portal_current_route']
		: mankai_portal_invoice_editor_get_arg( 'route' );
	$route = strtolower( trim( $route, '/' ) );
	return (string) explode( '/', $route )[0];
}

/**
 * Whether the current user may open this invoice in the editor.
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_invoice_editor_can_open( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return false;
	}
	return mankai_portal_user_can_staff_access_invoice( get_current_user_id(), $invoice_id );
}

/**
 * Where an old editor link goes now.
 *
 * `cp_new_invoice` (the list's "+ New invoice", the command palette, the
 * mobile app) opens a new invoice here, keeping the client it picked
 * (`client` or the old `cp_inv_filter_client`). `cp_edit_general_invoice`
 * opens that invoice here. `cp_edit_invoice` is left alone: the invoices
 * workspace has no edit mode any more and shows the invoice for it, which is
 * what a conversation's invoice link wants.
 *
 * @param array<string,string> $args Query values (cp_new_invoice, cp_edit_general_invoice, client, cp_inv_filter_client, cp_surface).
 * @return string '' when the request is not an old editor link.
 */
function mankai_portal_invoice_editor_legacy_target( array $args ) {
	$carry = array();
	if ( in_array( $args['cp_surface'] ?? '', array( 'mobile', 'desktop' ), true ) ) {
		$carry['cp_surface'] = $args['cp_surface'];
	}

	if ( ! empty( $args['cp_new_invoice'] ) ) {
		$client = absint( ! empty( $args['client'] ) ? $args['client'] : ( $args['cp_inv_filter_client'] ?? 0 ) );
		if ( $client > 0 ) {
			$carry['client'] = $client;
		}
		return mankai_portal_invoice_editor_url( 0, $carry );
	}

	$invoice_id = absint( $args['cp_edit_general_invoice'] ?? 0 );
	if ( $invoice_id && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $invoice_id ) ) {
		return mankai_portal_invoice_editor_url( $invoice_id, $carry );
	}
	return '';
}

/**
 * Where an `invoices-edit` request that cannot be edited goes: the invoices list.
 *
 * @param string $key The `invoice` query value.
 * @return string '' when the editor can open it.
 */
function mankai_portal_invoice_editor_invalid_target( $key ) {
	if ( 'new' === $key || mankai_portal_invoice_editor_can_open( absint( $key ) ) ) {
		return '';
	}
	return mankai_portal_invoice_editor_list_url();
}

/**
 * Early redirects (admin_init 5, after the staff door sets the route): old
 * editor links to this editor, and unknown or foreign invoices to the list.
 *
 * @return void
 */
function mankai_portal_invoice_editor_maybe_redirect() {
	$is_staff_page = function_exists( 'mankai_admin_portal_is_mankai_admin_request' )
		? mankai_admin_portal_is_mankai_admin_request()
		: ( is_admin() && ! wp_doing_ajax() && 'mankai' === mankai_portal_invoice_editor_get_arg( 'page' ) );
	if ( ! $is_staff_page || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}

	$route = mankai_portal_invoice_editor_current_route();
	if ( 'invoices' === $route ) {
		$args = array();
		foreach ( array( 'cp_new_invoice', 'cp_edit_general_invoice', 'client', 'cp_inv_filter_client', 'cp_surface' ) as $key ) {
			$args[ $key ] = mankai_portal_invoice_editor_get_arg( $key );
		}
		$target = mankai_portal_invoice_editor_legacy_target( $args );
	} elseif ( 'invoices-edit' === $route ) {
		$target = mankai_portal_invoice_editor_invalid_target( sanitize_key( mankai_portal_invoice_editor_get_arg( 'invoice' ) ) );
	} else {
		return;
	}

	if ( '' !== $target ) {
		wp_safe_redirect( $target );
		exit;
	}
}

/**
 * A line row for the form, from a stored line item.
 *
 * The id goes into the row's hidden `[id]` field: the save matches the posted
 * row to the stored line by it and keeps the keys the form doesn't edit
 * (mankai_portal_invoice_line_items_from_request()). A new row has no id.
 *
 * @param array<string,mixed> $row Stored row (mankai_invoice_line_items), with its id.
 * @return array{id:string,label:string,qty:string,unit_price:string,note:string}
 */
function mankai_portal_invoice_editor_form_row( array $row ) {
	$qty  = isset( $row['qty'] ) && '' !== (string) $row['qty'] ? (float) $row['qty'] : 1.0;
	$unit = isset( $row['unit_price'] ) && '' !== (string) $row['unit_price'] ? $row['unit_price'] : ( $row['amount'] ?? '' );
	$unit = is_numeric( $unit ) && (float) $unit > 0 ? number_format( (float) $unit, 2, '.', '' ) : '';

	return array(
		'id'         => sanitize_key( (string) ( $row['id'] ?? '' ) ),
		'label'      => (string) ( $row['label'] ?? '' ),
		'qty'        => rtrim( rtrim( number_format( $qty, 4, '.', '' ), '0' ), '.' ),
		'unit_price' => $unit,
		'note'       => (string) ( $row['note'] ?? '' ),
	);
}

/**
 * The form's line rows: the stored ones, or one empty row.
 *
 * Stored rows come in more than one shape (older and seeded invoices use
 * description / quantity / rate), so they are read through
 * mankai_portal_normalize_invoice_line_items_list(), as the sheet and the save
 * read them: the fields show what the invoice shows. Each gets its id from
 * mankai_portal_invoice_line_items_with_ids(), which gives a line stored without
 * one the same derived id the save works out, so the save finds the line.
 *
 * @param mixed $stored mankai_invoice_line_items meta.
 * @return array<int,array<string,string>>
 */
function mankai_portal_invoice_editor_form_rows( $stored ) {
	$lines = mankai_portal_invoice_line_items_with_ids( mankai_portal_normalize_invoice_line_items_list( $stored ) );
	$rows  = array();
	foreach ( $lines as $line ) {
		$rows[] = mankai_portal_invoice_editor_form_row( $line );
	}
	return $rows ? $rows : array( mankai_portal_invoice_editor_form_row( array() ) );
}

/**
 * Whether the Sales tax switch starts on for a saved invoice.
 *
 * The invoice's own setting once it has been saved (kept even while the
 * rate is 0%, so saving does not quietly turn it off); before that, the
 * ledger's rule (mankai_portal_entity_sales_tax_enabled()), which follows the
 * global rate. Reading only the meta would open such an invoice with tax off
 * and drop its tax on save.
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_invoice_editor_tax_on( $invoice_id ) {
	$key = defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled';
	if ( metadata_exists( 'post', $invoice_id, $key ) ) {
		return (bool) absint( get_post_meta( $invoice_id, $key, true ) );
	}
	return mankai_portal_entity_sales_tax_enabled( $invoice_id );
}

/**
 * Field values for a new invoice (the old editor's defaults).
 *
 * @param int $client_id Client to preselect; ignored unless the user exists.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_editor_new_fields( $client_id ) {
	$client_id = absint( $client_id );
	return array(
		'title'         => '',
		'client_id'     => $client_id && get_userdata( $client_id ) ? $client_id : 0,
		'mode'          => 'pay_in_full',
		'deposit'       => 25,
		'months'        => 0,
		'fee'           => 0.0,
		'billing_start' => '',
		'due_day'       => 0,
		'preset'        => '',
		'tax_on'        => mankai_portal_get_sales_tax_rate_percent() > 0,
		'tax_locked'    => null,
		'tax_recalc'    => false,
		'notes'         => '',
		'rows'          => mankai_portal_invoice_editor_form_rows( array() ),
		'due'           => '',
		'is_draft'      => true,
		'is_print'      => false,
	);
}

/**
 * Field values for a saved invoice, read as the save stores them.
 *
 * @param int $invoice_id Invoice post ID.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_editor_saved_fields( $invoice_id ) {
	$mode    = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_payment_mode', true ) );
	$mode    = 'deposit_and_plan' === $mode ? $mode : 'pay_in_full';
	$deposit = absint( get_post_meta( $invoice_id, 'mankai_deposit_percent', true ) );
	$due_day = absint( get_post_meta( $invoice_id, 'mankai_billing_due_day', true ) );
	$fee     = (float) mankai_portal_to_float( (string) get_post_meta( $invoice_id, 'mankai_finance_charge_percent', true ) );
	$print   = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) ? MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER : 'print_order';
	// The invoice's own due date only: an empty field means "use the Settings default".
	$own_due = sanitize_text_field( (string) get_post_meta( $invoice_id, 'mankai_next_due_date_override', true ) );

	return array(
		'title'         => (string) get_post_field( 'post_title', $invoice_id, 'raw' ),
		'client_id'     => absint( get_post_meta( $invoice_id, 'mankai_client_user_id', true ) ),
		'mode'          => $mode,
		// A pay-in-full invoice stores 0%; switching it to a plan starts from the usual 25%.
		'deposit'       => 'pay_in_full' === $mode || $deposit > 100 ? 25 : $deposit,
		'months'        => absint( get_post_meta( $invoice_id, 'mankai_plan_months', true ) ),
		'fee'           => max( 0.0, $fee ),
		'billing_start' => sanitize_text_field( (string) get_post_meta( $invoice_id, 'mankai_billing_start_date', true ) ),
		'due_day'       => $due_day > 31 ? 0 : $due_day,
		'preset'        => sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_payment_plan_preset', true ) ),
		'tax_on'        => mankai_portal_invoice_editor_tax_on( $invoice_id ),
		'tax_locked'    => mankai_portal_get_locked_tax_rate( $invoice_id ),
		'tax_recalc'    => mankai_portal_entity_tax_recalculation_allowed( $invoice_id ),
		'notes'         => (string) get_post_meta( $invoice_id, 'mankai_invoice_admin_notes', true ),
		'rows'          => mankai_portal_invoice_editor_form_rows( get_post_meta( $invoice_id, 'mankai_invoice_line_items', true ) ),
		'due'           => function_exists( 'mankai_portal_invoice_sheet_is_ymd' ) && mankai_portal_invoice_sheet_is_ymd( $own_due ) ? $own_due : '',
		'is_draft'      => in_array( get_post_status( $invoice_id ), array( 'draft', 'pending', 'auto-draft' ), true ),
		'is_print'      => sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true ) ) === $print,
	);
}

/**
 * The payment plan presets that set up a deposit + plan, keyed by preset key.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_invoice_editor_presets() {
	$out = array();
	$all = function_exists( 'mankai_portal_get_payment_plan_presets' ) ? mankai_portal_get_payment_plan_presets() : array();
	foreach ( (array) $all as $preset ) {
		$key = is_array( $preset ) ? sanitize_key( (string) ( $preset['key'] ?? '' ) ) : '';
		if ( '' === $key || 'deposit_and_plan' !== sanitize_key( (string) ( $preset['payment_mode'] ?? '' ) ) ) {
			continue;
		}
		$out[ $key ] = array(
			'key'                    => $key,
			'label'                  => (string) ( $preset['label'] ?? $key ),
			'deposit_percent'        => (string) ( $preset['deposit_percent'] ?? '0' ),
			'plan_months'            => absint( $preset['plan_months'] ?? 0 ),
			'finance_charge_percent' => (string) ( $preset['finance_charge_percent'] ?? '0' ),
			'billing_due_day'        => array_key_exists( 'billing_due_day', $preset ) ? min( 31, absint( $preset['billing_due_day'] ) ) : null,
			'billing_start_date'     => sanitize_text_field( (string) ( $preset['billing_start_date'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * The preset a plan uses: the one it stored, else the one its numbers match (the old editor's rule).
 *
 * @param array<string,mixed>               $fields  Editor field values.
 * @param array<string,array<string,mixed>> $presets mankai_portal_invoice_editor_presets().
 * @return string Preset key, or '' for a custom plan.
 */
function mankai_portal_invoice_editor_selected_preset( array $fields, array $presets ) {
	if ( '' !== $fields['preset'] && isset( $presets[ $fields['preset'] ] ) ) {
		return $fields['preset'];
	}
	if ( 'deposit_and_plan' !== $fields['mode'] ) {
		return '';
	}
	foreach ( $presets as $key => $preset ) {
		if ( abs( (float) $preset['deposit_percent'] - (float) $fields['deposit'] ) < 0.001
			&& (int) $preset['plan_months'] === (int) $fields['months']
			&& abs( (float) $preset['finance_charge_percent'] - (float) $fields['fee'] ) < 0.001 ) {
			return (string) $key;
		}
	}
	return '';
}

/**
 * Everything the page needs, or null when this request cannot be edited.
 *
 * @return array<string,mixed>|null
 */
function mankai_portal_invoice_editor_context() {
	return mankai_portal_invoice_editor_context_for( mankai_portal_invoice_editor_get_arg( 'invoice' ), absint( mankai_portal_invoice_editor_get_arg( 'client' ) ) );
}

/**
 * Everything the editor needs for one address's `invoice` and `client` values, or null when it cannot be edited:
 * what the page prints from, and what the app's `editor` read answers (src/app/resources/invoice-editor.php).
 *
 * @param string $invoice   The `invoice` value: an invoice ID, or `new`.
 * @param int    $client_id The `client` value: the client a new invoice starts with.
 * @return array<string,mixed>|null
 */
function mankai_portal_invoice_editor_context_for( $invoice, $client_id ) {
	$key    = sanitize_key( (string) $invoice );
	$is_new = 'new' === $key;
	$id     = $is_new ? 0 : absint( $key );
	if ( ! $is_new && ! mankai_portal_invoice_editor_can_open( $id ) ) {
		return null;
	}

	$fields  = $is_new
		? mankai_portal_invoice_editor_new_fields( absint( $client_id ) )
		: mankai_portal_invoice_editor_saved_fields( $id );
	$presets = mankai_portal_invoice_editor_presets();
	$list    = mankai_portal_invoice_editor_list_url();
	$view    = $id && function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ? mankai_portal_get_admin_invoice_account_detail_url( $id ) : '';

	$fields['preset'] = mankai_portal_invoice_editor_selected_preset( $fields, $presets );

	return array_merge(
		$fields,
		array(
			'id'        => $id,
			'is_new'    => $is_new,
			'locked'    => ! $is_new && mankai_portal_entity_has_completed_payments( $id ),
			'presets'   => $presets,
			// Whether opening it emails the client (the radio says so and the save asks first).
			'open_mail' => mankai_portal_invoice_ready_email_is_on( $id ),
			'currency'  => mankai_portal_invoice_sheet_input_currency( $id ),
			'list_url'  => $list,
			'close_url' => '' !== $view ? $view : $list,
			'heading'   => $is_new ? __( 'New invoice', 'mankai-crm' ) : ( '' !== trim( $fields['title'] ) ? $fields['title'] : __( 'Edit invoice', 'mankai-crm' ) ),
		)
	);
}

/**
 * The context as the fields the form posts (unslashed), for the first preview.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return array<string,mixed>
 */
function mankai_portal_invoice_editor_context_input( array $ctx ) {
	return array(
		'cp_general_invoice_title'                  => $ctx['title'],
		'cp_general_invoice_client'                 => (string) $ctx['client_id'],
		'cp_general_invoice_payment_mode'           => $ctx['mode'],
		'cp_general_invoice_deposit_percent'        => (string) $ctx['deposit'],
		'cp_general_invoice_plan_months'            => (string) $ctx['months'],
		'cp_general_invoice_finance_charge_percent' => (string) $ctx['fee'],
		'cp_general_invoice_taxes_enabled'          => $ctx['tax_on'] ? '1' : '',
		'cp_general_invoice_save_as_draft'          => $ctx['is_draft'] ? '1' : '',
		'cp_general_invoice_due_date'               => $ctx['due'],
		'cp_general_invoice_rows'                   => $ctx['rows'],
	);
}

/**
 * The sheet the preview starts with: the saved invoice when it is locked
 * (payments and all), otherwise the form's own fields, exactly as the first
 * AJAX preview would render them.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return string Complete HTML document.
 */
function mankai_portal_invoice_editor_initial_sheet( array $ctx ) {
	if ( ! empty( $ctx['locked'] ) ) {
		$model = mankai_portal_invoice_sheet_model( (int) $ctx['id'] );
	} else {
		// The model reads request fields, which arrive slashed.
		$model = mankai_portal_invoice_sheet_model_from_input( wp_slash( mankai_portal_invoice_editor_context_input( $ctx ) ), (int) $ctx['id'] );
	}
	return mankai_portal_invoice_sheet_html( $model, 'screen' );
}

/**
 * Queue the Close bar: Close on the left, the heading, Save on the right.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_register_bar( array $ctx ) {
	if ( ! function_exists( 'mankai_admin_portal_register_close_command_bar' ) ) {
		return;
	}
	$save = '';
	if ( empty( $ctx['locked'] ) ) {
		$save = '<button type="button" class="crm-btn crm-btn--success cp-doc-editor__save" id="cp-doc-editor-save">'
			. '<span class="dashicons dashicons-saved" aria-hidden="true"></span>'
			. '<span class="cp-doc-editor__save-label">' . esc_html__( 'Save', 'mankai-crm' ) . '</span></button>';
	}
	mankai_admin_portal_register_close_command_bar(
		(string) $ctx['close_url'],
		(string) $ctx['heading'],
		'invoices-edit',
		array(
			'replaces_nav' => true,
			// Close | Save stay one row at every desktop width (shell/command-bar.css).
			'class'        => 'cp-ap-context-command-bar--one-row',
			'right_html'   => $save,
		)
	);
}

/**
 * Data for assets/js/invoice-editor.js (window.mankaiInvoiceEditor).
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return array<string,mixed>
 */
function mankai_portal_invoice_editor_script_data( array $ctx ) {
	return array(
		'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
		'nonce'         => wp_create_nonce( 'mankai_portal_invoice_editor' ),
		'previewAction' => 'mankai_portal_invoice_editor_preview',
		'saveAction'    => 'mankai_portal_invoice_editor_save',
		'locked'        => empty( $ctx['locked'] ) ? '0' : '1',
		'readyEmail'    => empty( $ctx['open_mail'] ) ? '0' : '1',
		'presets'       => array_values( $ctx['presets'] ),
		'i18n'          => array(
			'save'          => __( 'Save', 'mankai-crm' ),
			'saving'        => __( 'Saving…', 'mankai-crm' ),
			'savedTitle'    => __( 'Saved', 'mankai-crm' ),
			'failedTitle'   => __( 'Not saved', 'mankai-crm' ),
			'failed'        => __( 'The invoice could not be saved. Check your connection and try again.', 'mankai-crm' ),
			'needClient'    => __( 'Choose a client, or keep the invoice as a draft.', 'mankai-crm' ),
			'openTitle'     => __( 'Open this invoice?', 'mankai-crm' ),
			/* translators: %s: the client's name */
			'openMessage'   => __( 'This emails %s the invoice.', 'mankai-crm' ),
			'openConfirm'   => __( 'Open and email', 'mankai-crm' ),
			'cancel'        => __( 'Cancel', 'mankai-crm' ),
			'updating'      => __( 'Updating…', 'mankai-crm' ),
			'previewFailed' => __( 'The preview could not update. Your changes are still here.', 'mankai-crm' ),
		),
	);
}

/**
 * Enqueue the editor script. Its CSS comes with the route's staff bundle.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_enqueue( array $ctx ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	$rel  = 'assets/js/invoice-editor.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	$deps = array();
	// cp-invoice-sheet-frame (workspace-detail.php) fits the preview sheet; this script calls it.
	foreach ( array( 'mankai-invoice-sheet-frame', 'mankai-portal-toast', 'mankai-portal-dialog', 'mankai-portal-unsaved-guard' ) as $dep ) {
		if ( wp_script_is( $dep, 'registered' ) || wp_script_is( $dep, 'enqueued' ) ) {
			$deps[] = $dep;
		}
	}
	wp_enqueue_script( 'mankai-invoice-editor', plugins_url( $rel, MANKAI_PORTAL_FILE ), $deps, $ver, true );
	wp_localize_script( 'mankai-invoice-editor', 'mankaiInvoiceEditor', mankai_portal_invoice_editor_script_data( $ctx ) );
}

/**
 * The page: the tabbed pane (a form posting the save's field names) and the preview.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_render( array $ctx ) {
	$locked = ! empty( $ctx['locked'] );

	echo '<div class="cp-doc-editor' . ( $locked ? ' is-locked' : '' ) . '" id="cp-doc-editor">';
	echo '<h1 class="screen-reader-text">' . esc_html( (string) $ctx['heading'] ) . '</h1>';
	echo '<form class="cp-doc-editor__rail" id="cp-doc-editor-form" novalidate autocomplete="off" aria-label="' . esc_attr__( 'Invoice fields', 'mankai-crm' ) . '">';
	echo '<input type="hidden" name="cp_general_invoice_id" id="cp-doc-editor-id" value="' . esc_attr( (string) $ctx['id'] ) . '" />';
	mankai_portal_invoice_editor_echo_tabs();
	if ( $locked ) {
		echo '<div class="cp-doc-editor__locked" role="note"><strong>' . esc_html__( 'This invoice has payments, so its charges are locked.', 'mankai-crm' ) . '</strong> '
			. esc_html__( 'Record a change as a payment or a refund instead.', 'mankai-crm' ) . '</div>';
	}
	echo '<div class="cp-doc-editor__alert" id="cp-doc-editor-alert" role="alert" hidden></div>';
	echo '<fieldset class="cp-doc-editor__fields"' . ( $locked ? ' disabled' : '' ) . '>';
	echo '<legend class="screen-reader-text">' . esc_html__( 'Invoice fields', 'mankai-crm' ) . '</legend>';
	mankai_portal_invoice_editor_echo_items_panel( $ctx );
	mankai_portal_invoice_editor_echo_details_panel( $ctx );
	mankai_portal_invoice_editor_echo_payment_panel( $ctx );
	mankai_portal_invoice_editor_echo_notes_panel( $ctx );
	echo '</fieldset>';
	echo '</form>';

	echo '<section class="cp-doc-editor__preview" id="cp-doc-editor-preview" aria-label="' . esc_attr__( 'Invoice preview', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor__preview-bar"><span class="cp-doc-editor__preview-title">' . esc_html__( 'Preview: what your client sees', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-editor__preview-state" id="cp-doc-editor-preview-state" aria-live="polite"></span></div>';
	echo '<div class="cp-doc-editor__stage" id="cp-doc-editor-stage"><div class="cp-doc-editor__paper" id="cp-doc-editor-paper">';
	// srcdoc holds a whole document, so it is encoded once more: esc_attr() alone keeps the entities
	// already in it (a client's "&lt;b&gt;"), and the browser would decode them into markup.
	$sheet = htmlspecialchars( mankai_portal_invoice_editor_initial_sheet( $ctx ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	echo '<iframe class="cp-doc-editor__frame" id="cp-doc-editor-frame" title="' . esc_attr__( 'Invoice preview', 'mankai-crm' ) . '" sandbox="allow-same-origin" srcdoc="' . esc_attr( $sheet ) . '"></iframe>';
	echo '</div></div></section>';
	echo '</div>';
}

/**
 * Route callback for `invoices-edit`.
 *
 * @return void
 */
function mankai_portal_invoice_editor_page() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		echo '<div class="cp-admin-card"><p>' . esc_html__( 'You are not allowed to manage invoices.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	$ctx = mankai_portal_invoice_editor_context();
	if ( null === $ctx ) {
		echo '<div class="cp-admin-card"><p>' . esc_html__( 'This invoice is not available.', 'mankai-crm' ) . ' <a href="' . esc_url( mankai_portal_invoice_editor_list_url() ) . '">' . esc_html__( 'Back to invoices', 'mankai-crm' ) . '</a></p></div>';
		return;
	}
	mankai_portal_invoice_editor_register_bar( $ctx );
	mankai_portal_invoice_editor_enqueue( $ctx );
	mankai_portal_invoice_editor_render( $ctx );
}
