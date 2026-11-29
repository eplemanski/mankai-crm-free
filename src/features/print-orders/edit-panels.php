<?php
/**
 * Print-order workspace slide-in editors: tracking, shipping,
 * and the problem note pane (not an Actions edit module). Stage lives on
 * the order view as an AJAX picker.
 *
 * Replaces the leftover full-page Edit order screen. Notes already use the
 * shared entity notes pane. Field names match the slice persist helpers in
 * workspace-provider.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persist slugs (not notes — that panel already exists).
 *
 * @return string[]
 */
function mankai_portal_print_order_edit_panel_slugs() {
	return array( 'tracking', 'shipping', 'problem' );
}

/**
 * Labels and dashicons for print-order edit modules, including Notes.
 *
 * @return array<string, array{label:string,icon:string}>
 */
function mankai_portal_print_order_edit_panel_catalog() {
	return array(
		'tracking' => array(
			'label' => __( 'Tracking', 'mankai-crm' ),
			'icon'  => 'location',
		),
		'shipping' => array(
			'label' => __( 'Shipping address', 'mankai-crm' ),
			'icon'  => 'car',
		),
		'notes'    => array(
			'label' => __( 'Internal notes', 'mankai-crm' ),
			'icon'  => 'edit',
		),
	);
}

/**
 * Print-order view URL, optionally opening a slide-in panel.
 *
 * @param int    $order_id Order post ID.
 * @param string $panel    Optional panel key.
 * @return string
 */
function mankai_portal_admin_print_order_view_panel_url( $order_id, $panel = '' ) {
	$order_id = absint( $order_id );
	$panel    = sanitize_key( (string) $panel );
	if ( $order_id < 1 ) {
		return '';
	}
	$args = array( 'cp_print_order_id' => $order_id );
	$ok   = array_merge( mankai_portal_print_order_edit_panel_slugs(), array( 'notes' ) );
	if ( in_array( $panel, $ok, true ) ) {
		$args['cp_open_panel'] = $panel;
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'print-orders', $args );
	}
	if ( function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
		return (string) add_query_arg( array_merge( array( 'page' => 'mankai-crm-menu-print-orders' ), $args ), admin_url( 'admin.php' ) );
	}
	return '';
}

/**
 * Send ?cp_edit_print_order= to the order view and open a panel.
 *
 * Prefer {@see mankai_portal_admin_print_order_redirect_edit_to_panels_early()} so this
 * never runs after admin HTML has started. If headers are already out, remap
 * the query and return so the workspace can render the view.
 *
 * @param int $order_id Order post ID.
 * @return void
 */
function mankai_portal_admin_print_order_redirect_edit_to_panels( $order_id ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 ) {
		return;
	}
	$panel = isset( $_GET['cp_open_panel'] ) ? sanitize_key( (string) wp_unslash( $_GET['cp_open_panel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$ok    = array_merge( mankai_portal_print_order_edit_panel_slugs(), array( 'notes' ) );
	if ( ! in_array( $panel, $ok, true ) ) {
		$panel = '';
	}
	$dest = mankai_portal_admin_print_order_view_panel_url( $order_id, $panel );
	if ( '' === $dest ) {
		return;
	}
	if ( function_exists( 'headers_sent' ) && headers_sent() ) {
		$_GET['cp_print_order_id']     = $order_id; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_REQUEST['cp_print_order_id'] = $order_id;
		$_GET['cp_open_panel']         = $panel; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_REQUEST['cp_open_panel']     = $panel;
		unset( $_GET['cp_edit_print_order'], $_REQUEST['cp_edit_print_order'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( ! function_exists( 'wp_safe_redirect' ) ) {
		return;
	}
	wp_safe_redirect( $dest );
	exit;
}

/**
 * Move ?cp_edit_print_order= to the view + panel before admin HTML starts.
 *
 * @return void
 */
function mankai_portal_admin_print_order_redirect_edit_to_panels_early() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$edit_id = isset( $_GET['cp_edit_print_order'] ) ? absint( $_GET['cp_edit_print_order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $edit_id < 1 ) {
		return;
	}
	if ( ! function_exists( 'mankai_workspace_porders_validate_record' ) || ! mankai_workspace_porders_validate_record( $edit_id ) ) {
		return;
	}
	mankai_portal_admin_print_order_redirect_edit_to_panels( $edit_id );
}

/**
 * Catalog rows for one or more edit-module slugs.
 *
 * @param string[]|null $slugs Slugs to keep, or null for the full catalog.
 * @return array<string, array{label:string,icon:string}>
 */
function mankai_portal_print_order_edit_module_rows( $slugs = null ) {
	$catalog = mankai_portal_print_order_edit_panel_catalog();
	if ( null === $slugs ) {
		return $catalog;
	}
	$out = array();
	foreach ( (array) $slugs as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( isset( $catalog[ $slug ] ) ) {
			$out[ $slug ] = $catalog[ $slug ];
		}
	}
	return $out;
}

/**
 * Shared context for print-order edit panels.
 *
 * @param int $order_id Order post ID.
 * @return array<string, mixed>|null
 */
function mankai_portal_admin_print_order_panel_edit_context( $order_id ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 || ! function_exists( 'mankai_workspace_porders_validate_record' ) || ! mankai_workspace_porders_validate_record( $order_id ) ) {
		return null;
	}
	return array(
		'order_id' => $order_id,
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'live'     => function_exists( 'mankai_workspace_porders_live' ) ? mankai_workspace_porders_live( $order_id ) : array(),
	);
}

/**
 * A print-order edit panel's data (view porder, kind porder-panel-form): its heading, lede, text fields and save
 * button. The PHP page prints the form from it; a screen that draws the panel itself gets the same data and saves the
 * fields through its own write.
 *
 * @param array<string,mixed>             $ctx    Context from {@see mankai_portal_admin_print_order_panel_edit_context()}.
 * @param string                          $panel  Panel slug.
 * @param string                          $title  Visible heading.
 * @param string                          $lede   Short description.
 * @param array<int,array<string,string>> $fields Each: id, name, label, value, placeholder.
 * @param string                          $submit Save button's words.
 * @return array<string,mixed>
 */
function mankai_portal_admin_print_order_panel_form_data( array $ctx, $panel, $title, $lede, array $fields, $submit ) {
	$panel = sanitize_key( (string) $panel );
	return array(
		'panel'    => $panel,
		'order_id' => (int) $ctx['order_id'],
		'ajax_url' => (string) $ctx['ajax_url'],
		'form_id'  => 'cp-pof-panel-' . $panel . '-form',
		'title'    => (string) $title,
		'lede'     => (string) $lede,
		'fields'   => $fields,
		'submit'   => (string) $submit,
	);
}

/**
 * One text field of a print-order edit panel.
 *
 * @param string $id          Field element id.
 * @param string $name        Field name.
 * @param string $label       Visible label.
 * @param string $value       Stored value.
 * @param string $placeholder Placeholder words.
 * @return array<string,string>
 */
function mankai_portal_admin_print_order_panel_field( $id, $name, $label, $value, $placeholder ) {
	return array(
		'id'          => (string) $id,
		'name'        => (string) $name,
		'label'       => (string) $label,
		'value'       => (string) $value,
		'placeholder' => (string) $placeholder,
	);
}

/**
 * A print-order edit panel's markup, from its data.
 *
 * @param array<string,mixed> $data mankai_portal_admin_print_order_panel_form_data().
 * @return string Escaped markup.
 */
function mankai_portal_admin_print_order_render_panel_form( array $data ) {
	$panel = (string) $data['panel'];
	$html  = '<div class="cp-entity-panel-embed cp-entity-panel-embed--basics cp-entity-panel-embed--print-order-' . esc_attr( $panel ) . '">';
	$html .= '<div class="cp-ep-basics-panel">';
	$html .= '<header class="cp-ep-basics-panel__header">';
	$html .= '<h2 class="cp-ep-basics-panel__title">' . esc_html( (string) $data['title'] ) . '</h2>';
	$html .= '</header>';
	$html .= '<form id="' . esc_attr( (string) $data['form_id'] ) . '" class="cp-pu-update-shell cp-pu-update-shell--embed cp-pe-job-panel-form" method="post" action="' . esc_url( (string) $data['ajax_url'] ) . '" data-cp-porder-panel="' . esc_attr( $panel ) . '">';
	if ( function_exists( 'wp_nonce_field' ) ) {
		$html .= wp_nonce_field( 'mankai_portal_print_order_panel_save', 'cp_portal_print_order_panel_nonce', true, false );
	}
	$html .= '<input type="hidden" name="action" value="mankai_portal_save_print_order_panel" />';
	$html .= '<input type="hidden" name="cp_pof_panel" value="' . esc_attr( $panel ) . '" />';
	$html .= '<input type="hidden" name="cp_porder_id" value="' . esc_attr( (string) (int) $data['order_id'] ) . '" />';
	if ( '' !== $data['lede'] ) {
		$html .= '<p class="cp-ep-panel-lede">' . esc_html( (string) $data['lede'] ) . '</p>';
	}
	$html .= '<div class="cp-pe-job-panel-fields">';
	foreach ( (array) $data['fields'] as $field ) {
		$html .= '<div class="cp-ep-field">';
		$html .= '<label class="cp-ep-field__label" for="' . esc_attr( $field['id'] ) . '">' . esc_html( $field['label'] ) . '</label>';
		$html .= '<input type="text" id="' . esc_attr( $field['id'] ) . '" class="cp-ep-input" name="' . esc_attr( $field['name'] ) . '" value="' . esc_attr( $field['value'] ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '" />';
		$html .= '</div>';
	}
	$html .= '</div>';
	$html .= '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	$html .= '<button type="submit" class="crm-btn crm-btn--success">' . esc_html( (string) $data['submit'] ) . '</button>';
	$html .= '</div>';
	return $html . '</form></div></div>';
}

/**
 * Prints a print-order edit panel: its form (or, for a screen that draws the panel itself, a placeholder) and, on the
 * PHP page only, the save script. A browser-drawn screen saves the form through its own write
 * (src/app/resources/print-orders.php) and takes the panel without the script (CONTRACT.md section 5e).
 *
 * @param array<string,mixed> $data mankai_portal_admin_print_order_panel_form_data().
 * @return void
 */
function mankai_portal_admin_print_order_print_panel( array $data ) {
	echo mankai_workspace_porders_view_part( 'porder-panel-form', $data, 'mankai_portal_admin_print_order_render_panel_form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
	if ( ! ( function_exists( 'mankai_app_capturing' ) && mankai_app_capturing() ) ) {
		mankai_portal_admin_print_print_order_panel_save_script( (string) $data['ajax_url'] );
	}
}

/**
 * Print the panels' save script (assets/js/print-order-panels.js), which saves any
 * print-order panel form over AJAX and reloads the view on success. The panel arrives over AJAX and its
 * form is live as soon as the workspace injects it, so the script prints inline: it runs at that moment,
 * where a script file would load later and a save before then would post the form to admin-ajax.php
 * natively. The file binds once and returns early on later opens.
 *
 * @param string $ajax_url admin-ajax.php URL.
 * @return void
 */
function mankai_portal_admin_print_print_order_panel_save_script( $ajax_url ) {
	mankai_portal_print_script_file_inline(
		'mankai-print-order-panels',
		'assets/js/print-order-panels.js',
		array(
			'mankaiPrintOrderPanels' => array(
				'ajaxUrl' => (string) $ajax_url,
				'i18n'    => mankai_portal_print_order_panel_words(),
			),
		)
	);
}

/**
 * AJAX: save one print-order edit module.
 *
 * @return void
 */
function mankai_portal_ajax_save_print_order_panel() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_print_order_panel_save', 'cp_portal_print_order_panel_nonce' );

	$order_id = isset( $_POST['cp_porder_id'] ) ? absint( wp_unslash( $_POST['cp_porder_id'] ) ) : 0;
	$panel    = isset( $_POST['cp_pof_panel'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_pof_panel'] ) ) : '';
	if ( $order_id < 1 || ! in_array( $panel, mankai_portal_print_order_edit_panel_slugs(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}
	if ( ! function_exists( 'mankai_workspace_porders_validate_record' ) || ! mankai_workspace_porders_validate_record( $order_id ) ) {
		wp_send_json_error( array( 'message' => __( 'This is not a print order.', 'mankai-crm' ) ) );
	}

	$map = array(
		'tracking' => 'mankai_workspace_porders_persist_tracking',
		'shipping' => 'mankai_workspace_porders_persist_shipping',
		'problem'  => 'mankai_workspace_porders_persist_problem',
	);
	$fn  = $map[ $panel ];
	if ( ! function_exists( $fn ) ) {
		wp_send_json_error( array( 'message' => __( 'Save is unavailable.', 'mankai-crm' ) ) );
	}
	$result = call_user_func( $fn, $order_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	$notice = ( is_array( $result ) && ! empty( $result['notice'] ) ) ? (string) $result['notice'] : '';
	wp_send_json_success(
		array(
			'message' => $notice ? $notice : __( 'Order updated.', 'mankai-crm' ),
			'notice'  => $notice,
		)
	);
}

/**
 * Slide-in: problem note. Saving flags the order as a problem.
 *
 * @param int $order_id Order post ID.
 * @return void
 */
function mankai_portal_admin_print_order_render_problem_panel( $order_id ) {
	$ctx = mankai_portal_admin_print_order_panel_edit_context( $order_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'This order is no longer available.', 'mankai-crm' ) . '</p>';
		return;
	}
	$live    = is_array( $ctx['live'] ) ? $ctx['live'] : array();
	$flagged = ! empty( $live['prob'] );
	mankai_portal_admin_print_order_print_panel(
		mankai_portal_admin_print_order_panel_form_data(
			$ctx,
			'problem',
			$flagged ? __( 'Problem', 'mankai-crm' ) : __( 'Flag a problem', 'mankai-crm' ),
			$flagged
				? __( 'Update what is wrong. Resolve the flag from the order when it is fixed.', 'mankai-crm' )
				: __( 'This stays on the order and in Problem orders until you resolve it. The client is not emailed.', 'mankai-crm' ),
			array(
				mankai_portal_admin_print_order_panel_field( 'cp-pof-problem-note', 'cp_pof_problem_note', __( 'What went wrong', 'mankai-crm' ), (string) ( $live['pnote'] ?? '' ), __( 'Reprint needed, damaged in transit…', 'mankai-crm' ) ),
			),
			$flagged ? __( 'Save note', 'mankai-crm' ) : __( 'Flag problem', 'mankai-crm' )
		)
	);
}

/**
 * Slide-in: tracking URL / number and note.
 *
 * @param int $order_id Order post ID.
 * @return void
 */
function mankai_portal_admin_print_order_render_tracking_panel( $order_id ) {
	$ctx = mankai_portal_admin_print_order_panel_edit_context( $order_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'This order is no longer available.', 'mankai-crm' ) . '</p>';
		return;
	}
	$tracking = function_exists( 'mankai_portal_print_order_get_tracking' )
		? mankai_portal_print_order_get_tracking( (int) $ctx['order_id'] )
		: array(
			'url'  => '',
			'note' => '',
		);
	mankai_portal_admin_print_order_print_panel(
		mankai_portal_admin_print_order_panel_form_data(
			$ctx,
			'tracking',
			__( 'Tracking', 'mankai-crm' ),
			__( 'A new tracking link emails the client when that notification is enabled.', 'mankai-crm' ),
			array(
				mankai_portal_admin_print_order_panel_field( 'cp-pof-tracking-url', 'cp_pof_tracking_url', __( 'Tracking link or number', 'mankai-crm' ), (string) ( $tracking['url'] ?? '' ), __( 'https://… or tracking number', 'mankai-crm' ) ),
				mankai_portal_admin_print_order_panel_field( 'cp-pof-tracking-note', 'cp_pof_tracking_note', __( 'Tracking note', 'mankai-crm' ), (string) ( $tracking['note'] ?? '' ), __( 'Carrier, expected delivery…', 'mankai-crm' ) ),
			),
			__( 'Save tracking', 'mankai-crm' )
		)
	);
}

/**
 * The shipping address panel's fields, in print order: the stored address key (the field name's end) and the field's
 * element id, label and placeholder.
 *
 * @return array<string,array<string,string>>
 */
function mankai_portal_admin_print_order_shipping_fields() {
	return array(
		'line1'   => array(
			'id'          => 'cp-pof-addr1',
			'label'       => __( 'Address line 1', 'mankai-crm' ),
			'placeholder' => __( 'Street address', 'mankai-crm' ),
		),
		'line2'   => array(
			'id'          => 'cp-pof-addr2',
			'label'       => __( 'Address line 2', 'mankai-crm' ),
			'placeholder' => __( 'Apt, suite, unit…', 'mankai-crm' ),
		),
		'city'    => array(
			'id'          => 'cp-pof-city',
			'label'       => __( 'City', 'mankai-crm' ),
			'placeholder' => __( 'City', 'mankai-crm' ),
		),
		'state'   => array(
			'id'          => 'cp-pof-state',
			'label'       => __( 'State', 'mankai-crm' ),
			'placeholder' => __( 'State', 'mankai-crm' ),
		),
		'zip'     => array(
			'id'          => 'cp-pof-zip',
			'label'       => __( 'ZIP', 'mankai-crm' ),
			'placeholder' => __( 'ZIP code', 'mankai-crm' ),
		),
		'country' => array(
			'id'          => 'cp-pof-country',
			'label'       => __( 'Country', 'mankai-crm' ),
			'placeholder' => __( 'Country', 'mankai-crm' ),
		),
	);
}

/**
 * Slide-in: shipping address.
 *
 * @param int $order_id Order post ID.
 * @return void
 */
function mankai_portal_admin_print_order_render_shipping_panel( $order_id ) {
	$ctx = mankai_portal_admin_print_order_panel_edit_context( $order_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'This order is no longer available.', 'mankai-crm' ) . '</p>';
		return;
	}
	$addr   = (array) get_post_meta( (int) $ctx['order_id'], 'mankai_print_order_shipping_address', true );
	$fields = array();
	foreach ( mankai_portal_admin_print_order_shipping_fields() as $key => $field ) {
		$fields[] = mankai_portal_admin_print_order_panel_field( $field['id'], 'cp_pof_addr_' . $key, $field['label'], isset( $addr[ $key ] ) ? (string) $addr[ $key ] : '', $field['placeholder'] );
	}
	mankai_portal_admin_print_order_print_panel(
		mankai_portal_admin_print_order_panel_form_data( $ctx, 'shipping', __( 'Shipping address', 'mankai-crm' ), '', $fields, __( 'Save address', 'mankai-crm' ) )
	);
}
