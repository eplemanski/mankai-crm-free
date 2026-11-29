<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// SEC-001: load the protected-media service so its signed delivery endpoint and core REST
// hardening register on every request. The bootstrap manifest is Agent-4-owned; the
// integration manifest records the preferred bootstrap entry. Loading here (a file that
// already boots on every request) is a safe, non-duplicative way to activate the service
// without editing bootstrap.php.
if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/migration.php';
}

// Plugin-owned CPT registration and native admin field ownership.

require_once __DIR__ . '/posted-meta.php'; // The classic editor boxes' posted fields, cleaned as they are read.

add_action( 'init', 'mankai_portal_register_core_post_types', 1 );
/**
 * Registers the core CRM post types.
 *
 * @return void
 */
function mankai_portal_register_core_post_types() {
	$payment_labels = array(
		'name'               => _x( 'Client Payments', 'post type general name', 'mankai-crm' ),
		'singular_name'      => _x( 'Client Payment', 'post type singular name', 'mankai-crm' ),
		'menu_name'          => _x( 'Client Payments', 'admin menu', 'mankai-crm' ),
		'name_admin_bar'     => _x( 'Client Payment', 'add new on admin bar', 'mankai-crm' ),
		'add_new'            => _x( 'Add New', 'record', 'mankai-crm' ),
		'add_new_item'       => __( 'Add New Client Payment', 'mankai-crm' ),
		'edit_item'          => __( 'Edit Client Payment', 'mankai-crm' ),
		'new_item'           => __( 'New Client Payment', 'mankai-crm' ),
		'view_item'          => __( 'View Client Payment', 'mankai-crm' ),
		'search_items'       => __( 'Search Client Payments', 'mankai-crm' ),
		'not_found'          => __( 'No client payments found.', 'mankai-crm' ),
		'not_found_in_trash' => __( 'No client payments found in Trash.', 'mankai-crm' ),
		'all_items'          => __( 'All Client Payments', 'mankai-crm' ),
	);

	$payment_args = array(
		'labels'              => $payment_labels,
		'public'              => false,
		'publicly_queryable'  => false,
		'show_ui'             => true,
		'show_in_menu'        => false,
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		// SEC-002: confidential CRM data must never be anonymously REST-enumerable.
		// The core WP_REST_Posts_Controller allows reading published records without
		// authentication, so these post types are removed from the REST index entirely.
		// Staff editing uses classic meta boxes (not the block editor / REST), and no
		// first-party JS consumes these collections, so this is a safe deny-by-default.
		'show_in_rest'        => false,
		'rest_base'           => MANKAI_PORTAL_PAYMENT_CPT,
		'rewrite'             => false,
		'query_var'           => false,
		'exclude_from_search' => true,
		'has_archive'         => false,
		'hierarchical'        => false,
		'menu_icon'           => 'dashicons-money-alt',
		'supports'            => array( 'title', 'editor', 'revisions' ),
		'map_meta_cap'        => true,
		'capability_type'     => 'post',
	);

	if ( ! post_type_exists( MANKAI_PORTAL_PAYMENT_CPT ) ) {
		register_post_type( MANKAI_PORTAL_PAYMENT_CPT, $payment_args );
	}

	// Session CPT - always registered so payments/queries work; menu visibility is mode-gated.
	$session_labels = array(
		'name'               => _x( 'Client Sessions', 'post type general name', 'mankai-crm' ),
		'singular_name'      => _x( 'Client Session', 'post type singular name', 'mankai-crm' ),
		'menu_name'          => _x( 'Client Sessions', 'admin menu', 'mankai-crm' ),
		'name_admin_bar'     => _x( 'Client Session', 'add new on admin bar', 'mankai-crm' ),
		'add_new'            => _x( 'Add New', 'record', 'mankai-crm' ),
		'add_new_item'       => __( 'Add New Client Session', 'mankai-crm' ),
		'edit_item'          => __( 'Edit Client Session', 'mankai-crm' ),
		'new_item'           => __( 'New Client Session', 'mankai-crm' ),
		'view_item'          => __( 'View Client Session', 'mankai-crm' ),
		'search_items'       => __( 'Search Client Sessions', 'mankai-crm' ),
		'not_found'          => __( 'No client sessions found.', 'mankai-crm' ),
		'not_found_in_trash' => __( 'No client sessions found in Trash.', 'mankai-crm' ),
		'all_items'          => __( 'All Client Sessions', 'mankai-crm' ),
	);

	$session_args = array(
		'labels'              => $session_labels,
		'public'              => false,
		'publicly_queryable'  => false,
		'show_ui'             => true,
		'show_in_menu'        => false,
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		// SEC-002: deny anonymous REST enumeration of session records.
		'show_in_rest'        => false,
		'rest_base'           => MANKAI_PORTAL_SESSION_CPT,
		'rewrite'             => false,
		'query_var'           => false,
		'exclude_from_search' => true,
		'has_archive'         => false,
		'hierarchical'        => false,
		'menu_icon'           => 'dashicons-camera',
		'supports'            => array( 'title', 'revisions' ),
		'map_meta_cap'        => true,
		'capability_type'     => 'post',
	);

	if ( ! post_type_exists( MANKAI_PORTAL_SESSION_CPT ) ) {
		register_post_type( MANKAI_PORTAL_SESSION_CPT, $session_args );
	}

	// Standalone invoice accounts (Strategy A: payments use project_id meta = this post ID).
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		$inv_labels = array(
			'name'               => _x( 'Invoices', 'post type general name', 'mankai-crm' ),
			'singular_name'      => _x( 'Invoice', 'post type singular name', 'mankai-crm' ),
			'menu_name'          => _x( 'Invoices', 'admin menu', 'mankai-crm' ),
			'name_admin_bar'     => _x( 'Invoice', 'add new on admin bar', 'mankai-crm' ),
			'add_new'            => _x( 'Add New', 'record', 'mankai-crm' ),
			'add_new_item'       => __( 'Add New Invoice', 'mankai-crm' ),
			'edit_item'          => __( 'Edit Invoice', 'mankai-crm' ),
			'new_item'           => __( 'New Invoice', 'mankai-crm' ),
			'view_item'          => __( 'View Invoice', 'mankai-crm' ),
			'search_items'       => __( 'Search Invoices', 'mankai-crm' ),
			'not_found'          => __( 'No invoices found.', 'mankai-crm' ),
			'not_found_in_trash' => __( 'No invoices found in Trash.', 'mankai-crm' ),
			'all_items'          => __( 'All Invoices', 'mankai-crm' ),
		);
		$inv_args   = array(
			'labels'              => $inv_labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			// SEC-002: deny anonymous REST enumeration of invoice records.
			'show_in_rest'        => false,
			'rest_base'           => MANKAI_PORTAL_INVOICE_CPT,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'hierarchical'        => false,
			'supports'            => array( 'title', 'revisions' ),
			'map_meta_cap'        => true,
			'capability_type'     => 'post',
		);
		register_post_type( MANKAI_PORTAL_INVOICE_CPT, $inv_args );
	}

	// Gallery CPT - always registered; menu visibility is mode-gated.
	$gallery_labels = array(
		'name'               => _x( 'Client Galleries', 'post type general name', 'mankai-crm' ),
		'singular_name'      => _x( 'Client Gallery', 'post type singular name', 'mankai-crm' ),
		'menu_name'          => _x( 'Galleries', 'admin menu', 'mankai-crm' ),
		'name_admin_bar'     => _x( 'Gallery', 'add new on admin bar', 'mankai-crm' ),
		'add_new'            => _x( 'Add New', 'record', 'mankai-crm' ),
		'add_new_item'       => __( 'Add New Gallery', 'mankai-crm' ),
		'edit_item'          => __( 'Edit Gallery', 'mankai-crm' ),
		'new_item'           => __( 'New Gallery', 'mankai-crm' ),
		'view_item'          => __( 'View Gallery', 'mankai-crm' ),
		'search_items'       => __( 'Search Galleries', 'mankai-crm' ),
		'not_found'          => __( 'No galleries found.', 'mankai-crm' ),
		'not_found_in_trash' => __( 'No galleries found in Trash.', 'mankai-crm' ),
		'all_items'          => __( 'All Galleries', 'mankai-crm' ),
	);

	$gallery_args = array(
		'labels'              => $gallery_labels,
		'public'              => false,
		'publicly_queryable'  => false,
		'show_ui'             => false,  // fully managed by plugin UI
		'show_in_menu'        => false,
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		'show_in_rest'        => false,
		'rewrite'             => false,
		'query_var'           => false,
		'exclude_from_search' => true,
		'has_archive'         => false,
		'hierarchical'        => false,
		'supports'            => array( 'title' ),
		'map_meta_cap'        => true,
		'capability_type'     => 'post',
	);

	if ( ! post_type_exists( MANKAI_PORTAL_GALLERY_CPT ) ) {
		register_post_type( MANKAI_PORTAL_GALLERY_CPT, $gallery_args );
	}

	// Expenses (bookkeeping cost tracking; UI primarily plugin/Bookkeeping).
	if ( defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		$exp_labels = array(
			'name'               => _x( 'Expenses', 'post type general name', 'mankai-crm' ),
			'singular_name'      => _x( 'Expense', 'post type singular name', 'mankai-crm' ),
			'menu_name'          => _x( 'Expenses', 'admin menu', 'mankai-crm' ),
			'name_admin_bar'     => _x( 'Expense', 'add new on admin bar', 'mankai-crm' ),
			'add_new'            => _x( 'Add New', 'record', 'mankai-crm' ),
			'add_new_item'       => __( 'Add New Expense', 'mankai-crm' ),
			'edit_item'          => __( 'Edit Expense', 'mankai-crm' ),
			'new_item'           => __( 'New Expense', 'mankai-crm' ),
			'view_item'          => __( 'View Expense', 'mankai-crm' ),
			'search_items'       => __( 'Search Expenses', 'mankai-crm' ),
			'not_found'          => __( 'No expenses found.', 'mankai-crm' ),
			'not_found_in_trash' => __( 'No expenses found in Trash.', 'mankai-crm' ),
			'all_items'          => __( 'All Expenses', 'mankai-crm' ),
		);
		$exp_args   = array(
			'labels'              => $exp_labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'hierarchical'        => false,
			'menu_icon'           => 'dashicons-chart-area',
			'supports'            => array( 'title', 'revisions' ),
			'map_meta_cap'        => true,
			'capability_type'     => array( 'mankai_expense', 'mankai_expenses' ),
			'capabilities'        => mankai_portal_expense_post_type_caps(),
		);
		register_post_type( MANKAI_PORTAL_EXPENSE_CPT, $exp_args );
	}
}

/**
 * List the confidential CRM post types that must never be exposed over the core REST API.
 *
 * @return string[] Post type slugs (also used as their rest_base).
 */
function mankai_portal_confidential_rest_post_types() {
	$types = array( defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? (string) MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow' );
	foreach ( array( 'MANKAI_PORTAL_PAYMENT_CPT', 'MANKAI_PORTAL_SESSION_CPT', 'MANKAI_PORTAL_INVOICE_CPT', 'MANKAI_PORTAL_GALLERY_CPT', 'MANKAI_PORTAL_EXPENSE_CPT', 'MANKAI_QUOTE_CPT', 'MANKAI_PORTAL_LEAD_CPT', 'MANKAI_PORTAL_INTAKE_FORM_CPT', 'MANKAI_PORTAL_TRIP_CPT' ) as $const ) {
		if ( defined( $const ) ) {
			$slug = (string) constant( $const );
			if ( '' !== $slug ) {
				$types[] = $slug;
			}
		}
	}
	return $types;
}

/**
 * SEC-002 defense in depth: strip confidential CRM post-type endpoints from the REST
 * index even if some future change re-enables `show_in_rest`. This guarantees the
 * collections and single-item routes are absent (HTTP 404, no existence signal) rather
 * than relying solely on the registration flag above.
 *
 * @param array $endpoints REST endpoints keyed by route regex.
 * @return array
 */
function mankai_portal_strip_confidential_rest_endpoints( $endpoints ) {
	if ( ! is_array( $endpoints ) ) {
		return $endpoints;
	}
	$bases = mankai_portal_confidential_rest_post_types();
	if ( empty( $bases ) ) {
		return $endpoints;
	}
	$quoted  = array_map( 'preg_quote', $bases );
	$pattern = '#^/wp/v2/(?:' . implode( '|', $quoted ) . ')(?:/|$)#';
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( preg_match( $pattern, (string) $route ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'mankai_portal_strip_confidential_rest_endpoints', 20 );

add_action( 'admin_menu', 'mankai_portal_register_native_cpt_submenus', 40 );
/**
 * Registers the native Payments submenu when the staff portal is inactive.
 *
 * @return void
 */
function mankai_portal_register_native_cpt_submenus() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return;
	}

	add_submenu_page(
		'mankai-crm-menu',
		__( 'Payments', 'mankai-crm' ),
		'&nbsp;&nbsp;' . __( 'Payments', 'mankai-crm' ),
		'manage_options',
		'edit.php?post_type=' . MANKAI_PORTAL_PAYMENT_CPT
	);
}

/**
 * Body class for native Client Payments CPT list when MkPortal list is off (U-09).
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function mankai_portal_native_payment_cpt_list_body_class( $classes ) {
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) {
		return $classes;
	}
	if ( ! is_admin() ) {
		return $classes;
	}
	global $pagenow;
	// List screen context for presentation only.
	$post_type = mankai_request_get_key( 'post_type' );
	if ( 'edit.php' !== $pagenow || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return $classes;
	}
	if ( MANKAI_PORTAL_PAYMENT_CPT !== $post_type ) {
		return $classes;
	}
	return $classes . ' cp-native-cpt-payment-list';
}
add_filter( 'admin_body_class', 'mankai_portal_native_payment_cpt_list_body_class' );

add_action( 'add_meta_boxes', 'mankai_portal_register_native_meta_boxes', 20 );
/**
 * Registers the native payment meta box.
 *
 * @return void
 */
function mankai_portal_register_native_meta_boxes() {
	add_meta_box(
		'mankai-portal-payment-core-meta',
		__( 'Mankai Payment Details', 'mankai-crm' ),
		'mankai_portal_render_payment_meta_box',
		MANKAI_PORTAL_PAYMENT_CPT,
		'normal',
		'high'
	);
}

/**
 * Returns payment meta keys mapped to admin field types.
 *
 * @return array Meta key to type pairs.
 */
function mankai_portal_get_payment_admin_field_map() {
	return array(
		'project_id'                 => 'integer',
		'client_user_id'             => 'integer',
		'client_username'            => 'string',
		'amount'                     => 'number',
		'currency'                   => 'string',
		'paid_at'                    => 'string',
		'payment_status'             => 'string',
		'payment_method'             => 'string',
		'payment_type'               => 'string',
		'applies_to_project_balance' => 'integer',
		'payment_category'           => 'string',
		'gateway_provider'           => 'string',
		'gateway_transaction_id'     => 'string',
		'payment_note'               => 'html',
	);
}


/**
 * Renders the native payment details meta box.
 *
 * @param WP_Post $post Payment post being edited.
 * @return void
 */
function mankai_portal_render_payment_meta_box( $post ) {
	wp_nonce_field( 'mankai_portal_payment_meta_save', 'cp_portal_payment_meta_nonce' );

	$meta = array();
	foreach ( mankai_portal_get_payment_admin_field_map() as $meta_key => $type ) {
		$meta[ $meta_key ] = get_post_meta( $post->ID, mankai_portal_meta_key( $meta_key ), true );
	}

	$status_options = array(
		'completed' => __( 'Completed', 'mankai-crm' ),
		'pending'   => __( 'Pending', 'mankai-crm' ),
		'failed'    => __( 'Failed', 'mankai-crm' ),
		'refunded'  => __( 'Refunded', 'mankai-crm' ),
		'canceled'  => __( 'Canceled', 'mankai-crm' ),
	);

	$type_options = array(
		'deposit'      => __( 'Deposit', 'mankai-crm' ),
		'installment'  => __( 'Installment', 'mankai-crm' ),
		'payoff'       => __( 'Payoff', 'mankai-crm' ),
		'pay_in_full'  => __( 'Pay in Full', 'mankai-crm' ),
		'planning_fee' => __( 'Planning Fee', 'mankai-crm' ),
		'manual'       => __( 'Manual', 'mankai-crm' ),
	);

	echo '<table class="form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="cp-payment-project-id">' . esc_html__( 'Linked record', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-project-id" class="small-text" type="number" min="0" step="1" name="cp_portal_payment_meta[project_id]" value="' . esc_attr( (string) $meta['project_id'] ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-client-user-id">' . esc_html__( 'Client', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-client-user-id" class="small-text" type="number" min="0" step="1" name="cp_portal_payment_meta[client_user_id]" value="' . esc_attr( (string) $meta['client_user_id'] ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-client-username">' . esc_html__( 'Client name', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-client-username" class="regular-text" type="text" name="cp_portal_payment_meta[client_username]" value="' . esc_attr( (string) $meta['client_username'] ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-amount">' . esc_html__( 'Amount', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-amount" class="regular-text" type="number" min="0" step="0.01" name="cp_portal_payment_meta[amount]" value="' . esc_attr( (string) $meta['amount'] ) . '" /></td></tr>';
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		echo '<tr><th scope="row"><label for="cp-payment-currency">' . esc_html__( 'Currency', 'mankai-crm' ) . '</label></th><td>';
		echo '<input type="hidden" name="cp_portal_payment_meta[currency]" value="USD" />';
		echo '<input id="cp-payment-currency" class="regular-text cp-currency-control--locked" type="text" value="USD" disabled="disabled" readonly="readonly" aria-readonly="true" />';
		echo '</td></tr>';
	} else {
		echo '<tr><th scope="row"><label for="cp-payment-currency">' . esc_html__( 'Currency', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-currency" class="regular-text" type="text" name="cp_portal_payment_meta[currency]" value="' . esc_attr( (string) $meta['currency'] ) . '" placeholder="USD" /></td></tr>';
	}
	echo '<tr><th scope="row"><label for="cp-payment-paid-at">' . esc_html__( 'Date paid', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-paid-at" class="regular-text" type="text" name="cp_portal_payment_meta[paid_at]" value="' . esc_attr( (string) $meta['paid_at'] ) . '" placeholder="2026-01-15 14:30:00" /></td></tr>';

	$current_status = sanitize_key( (string) $meta['payment_status'] );
	echo '<tr><th scope="row"><label for="cp-payment-status">' . esc_html__( 'Payment Status', 'mankai-crm' ) . '</label></th><td><select id="cp-payment-status" name="cp_portal_payment_meta[payment_status]">';
	foreach ( $status_options as $status_key => $status_label ) {
		echo '<option value="' . esc_attr( (string) $status_key ) . '"' . selected( $current_status, (string) $status_key, false ) . '>' . esc_html( (string) $status_label ) . '</option>';
	}
	echo '</select></td></tr>';

	$current_type = sanitize_key( (string) $meta['payment_type'] );
	echo '<tr><th scope="row"><label for="cp-payment-type">' . esc_html__( 'Payment Type', 'mankai-crm' ) . '</label></th><td><select id="cp-payment-type" name="cp_portal_payment_meta[payment_type]">';
	echo '<option value="">' . esc_html__( 'Choose a type...', 'mankai-crm' ) . '</option>';
	foreach ( $type_options as $type_key => $type_label ) {
		echo '<option value="' . esc_attr( (string) $type_key ) . '"' . selected( $current_type, (string) $type_key, false ) . '>' . esc_html( (string) $type_label ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '<tr><th scope="row"><label for="cp-payment-method">' . esc_html__( 'Method', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-method" class="regular-text" type="text" name="cp_portal_payment_meta[payment_method]" value="' . esc_attr( (string) $meta['payment_method'] ) . '" placeholder="' . esc_attr__( 'PayPal, card, or manual', 'mankai-crm' ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-category">' . esc_html__( 'Category', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-category" class="regular-text" type="text" name="cp_portal_payment_meta[payment_category]" value="' . esc_attr( (string) $meta['payment_category'] ) . '" placeholder="' . esc_attr__( 'Session payment, planning fee, or adjustment', 'mankai-crm' ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-provider">' . esc_html__( 'Gateway Provider', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-provider" class="regular-text" type="text" name="cp_portal_payment_meta[gateway_provider]" value="' . esc_attr( (string) $meta['gateway_provider'] ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-txn">' . esc_html__( 'Gateway Transaction ID', 'mankai-crm' ) . '</label></th><td><input id="cp-payment-txn" class="regular-text" type="text" name="cp_portal_payment_meta[gateway_transaction_id]" value="' . esc_attr( (string) $meta['gateway_transaction_id'] ) . '" /></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Applies to balance', 'mankai-crm' ) . '</th><td><label><input type="hidden" name="cp_portal_payment_meta[applies_to_project_balance]" value="0" /><input type="checkbox" name="cp_portal_payment_meta[applies_to_project_balance]" value="1"' . checked( ! empty( $meta['applies_to_project_balance'] ), true, false ) . ' /> ' . esc_html__( 'Count toward the balance', 'mankai-crm' ) . '</label></td></tr>';
	echo '<tr><th scope="row"><label for="cp-payment-note">' . esc_html__( 'Payment Note', 'mankai-crm' ) . '</label></th><td><textarea id="cp-payment-note" class="large-text" rows="4" name="cp_portal_payment_meta[payment_note]">' . esc_textarea( (string) $meta['payment_note'] ) . '</textarea></td></tr>';
	echo '</table>';
}

/**
 * Sanitizes one admin meta value for its field type.
 *
 * @param string $meta_key Meta key.
 * @param mixed  $value    Submitted value.
 * @param string $type     Field type. Default string.
 * @return mixed Sanitized value.
 */
function mankai_portal_sanitize_admin_meta_field( $meta_key, $value, $type = 'string' ) {
	$meta_key = sanitize_key( (string) $meta_key );
	$type     = sanitize_key( (string) $type );

	if ( 'mankai_project_billing_mode' === $meta_key ) {
		$v = sanitize_key( trim( is_scalar( $value ) ? (string) $value : '' ) );
		if ( '' === $v ) {
			return '';
		}
		$valid = function_exists( 'mankai_portal_project_get_valid_billing_modes' )
			? mankai_portal_project_get_valid_billing_modes()
			: array( 'pay_in_full', 'milestones' );
		return in_array( $v, $valid, true ) ? $v : '';
	}

	if ( 'mankai_invoice_milestone_id' === $meta_key ) {
		return sanitize_key( trim( is_scalar( $value ) ? (string) $value : '' ) );
	}

	if ( 'contract_required' === $meta_key ) {
		return absint( $value ) ? 1 : 0;
	}

	if ( is_array( $value ) ) {
		return 'array' === $type ? $value : ''; // A list posted for a single-value field is invalid, never stored as posted.
	}

	if ( 'payment_mode' === $meta_key ) {
		$raw = trim( (string) $value );
		if ( '' === $raw ) {
			return '';
		}
		$v = sanitize_key( $raw );
		return in_array( $v, array( 'pay_in_full', 'deposit_and_plan' ), true ) ? $v : 'pay_in_full';
	}

	switch ( $type ) {
		case 'integer':
			return absint( $value );

		case 'number':
			if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
				return mankai_portal_sanitize_decimal( $value );
			}
			$sanitized = preg_replace( '/[^0-9\.\-]/', '', (string) $value );
			return (string) $sanitized;

		case 'url':
			return esc_url_raw( (string) $value );

		case 'html':
			return wp_kses_post( (string) $value );

		case 'textarea':
			return sanitize_textarea_field( (string) $value );

		default:
			return sanitize_text_field( (string) $value );
	}
}

add_action( 'save_post', 'mankai_portal_save_native_meta_boxes', 20, 2 );
/**
 * Save the classic editor's payment box behind its own nonce. Sessions have no box: they are edited only in
 * the CRM (sessions/classic-editor-guard.php).
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    The post.
 */
function mankai_portal_save_native_meta_boxes( $post_id, $post ) {
	// Only the payment type has a box here; checked before anything asks about the post: another plugin's post of a type that is
	// not registered yet (Elementor's first kit, made while Elementor activates) makes a permission check misfire.
	if ( ! ( $post instanceof WP_Post ) || MANKAI_PORTAL_PAYMENT_CPT !== $post->post_type ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( MANKAI_PORTAL_PAYMENT_CPT === $post->post_type ) {
		if ( ! isset( $_POST['cp_portal_payment_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_POST['cp_portal_payment_meta_nonce'] ) ), 'mankai_portal_payment_meta_save' ) ) {
			return;
		}

		$posted = mankai_portal_posted_admin_meta_fields( 'cp_portal_payment_meta', mankai_portal_get_payment_admin_field_map(), 'cp_portal_payment_meta_nonce', 'mankai_portal_payment_meta_save' );
		if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
			$posted['currency'] = 'USD';
		}

		foreach ( mankai_portal_get_payment_admin_field_map() as $meta_key => $type ) {
			if ( ! array_key_exists( $meta_key, $posted ) ) {
				continue;
			}

			$sanitized = mankai_portal_sanitize_admin_meta_field( $meta_key, $posted[ $meta_key ], $type );

			if ( is_string( $sanitized ) && '' === trim( $sanitized ) ) {
				delete_post_meta( $post_id, mankai_portal_meta_key( $meta_key ) );
				continue;
			}

			update_post_meta( $post_id, mankai_portal_meta_key( $meta_key ), wp_slash( $sanitized ) );
		}
	}
}

/**
 * Returns session meta keys mapped to admin field types.
 *
 * @return array Meta key to type pairs.
 */
function mankai_portal_get_session_admin_field_map() {
	return array(
		'client_user_id'             => 'integer',
		'session_type'               => 'string',
		'session_status'             => 'string',
		'session_date'               => 'string',
		'session_time'               => 'string',
		'session_duration'           => 'integer',
		'session_location'           => 'string',
		'session_day_timeline'       => 'textarea',
		'session_notes'              => 'html',
		'currency'                   => 'string',
		'total_amount'               => 'number',
		'mankai_session_pricing_lines'   => 'array',
		'payment_mode'               => 'string',
		'payment_plan_preset'        => 'string',
		'deposit_percent'            => 'number',
		'plan_months'                => 'integer',
		'finance_charge_percent'     => 'number',
		'retainer_amount'            => 'number',
		'session_code'               => 'string',
		'gallery_id'                 => 'integer',
		'questionnaire_completed'    => 'integer',
		'contract_signed'            => 'integer',
		'contract_required'          => 'integer',
		'included_images'            => 'integer',
		'mankai_tax_allow_recalculation' => 'integer',
	);
}

/**
 * Canonical session status slugs (admin UI, automation, quick status).
 *
 * @return string[]
 */
function mankai_portal_get_valid_session_status_slugs() {
	$canon  = function_exists( 'mankai_get_session_status_options' )
		? array_keys( mankai_get_session_status_options() )
		: array( 'payment_pending', 'booked', 'shoot_completed', 'delivered', 'cancelled', 'no_show' );
	$legacy = array( 'confirmed', 'completed', 'editing', 'culling', 'awaiting_gallery' );
	return array_values( array_unique( array_merge( $canon, $legacy ) ) );
}

/**
 * Normalize session status for comparison (aliases → canonical).
 *
 * @param string $slug Raw status.
 * @return string
 */
function mankai_portal_normalize_session_status_slug( $slug ) {
	$s = sanitize_key( (string) $slug );
	if ( function_exists( 'mankai_portal_session_status_alias_map' ) ) {
		$aliases = mankai_portal_session_status_alias_map();
		if ( isset( $aliases[ $s ] ) ) {
			return $aliases[ $s ];
		}
	} elseif ( 'canceled' === $s ) {
		return 'cancelled';
	}
	return $s;
}

/**
 * Allowed target statuses per source. Key '' = no prior meta (new session). Default is a full graph; use the
 * `mankai_portal_session_status_transition_whitelist` filter to restrict transitions.
 *
 * @return array<string, string[]>
 */
function mankai_portal_get_session_status_transition_whitelist() {
	$canon = function_exists( 'mankai_get_session_status_options' )
		? array_keys( mankai_get_session_status_options() )
		: array( 'payment_pending', 'booked', 'shoot_completed', 'delivered', 'cancelled', 'no_show' );
	$map   = array( '' => $canon );
	foreach ( $canon as $from ) {
		$map[ $from ] = $canon;
	}
	return apply_filters( 'mankai_portal_session_status_transition_whitelist', $map );
}

/**
 * Whether a session may move from $from to $to.
 *
 * @param string $from Previous status (use empty string when none / first save).
 * @param string $to   Target status.
 * @return bool
 */
function mankai_portal_validate_session_status_transition( $from, $to ) {
	$from = mankai_portal_normalize_session_status_slug( $from );
	$to   = mankai_portal_normalize_session_status_slug( $to );

	if ( $from === $to ) {
		return true;
	}

	$valid = mankai_portal_get_valid_session_status_slugs();
	if ( ! in_array( $to, $valid, true ) ) {
		return (bool) apply_filters( 'mankai_portal_validate_session_status_transition', false, $from, $to );
	}

	// Legacy / unknown stored value: allow correcting to any canonical status.
	if ( '' !== $from && ! in_array( $from, $valid, true ) ) {
		return (bool) apply_filters( 'mankai_portal_validate_session_status_transition', true, $from, $to );
	}

	$whitelist = mankai_portal_get_session_status_transition_whitelist();
	$allowed   = isset( $whitelist[ $from ] ) ? $whitelist[ $from ] : array();
	$ok        = in_array( $to, $allowed, true );

	return (bool) apply_filters( 'mankai_portal_validate_session_status_transition', $ok, $from, $to );
}

// ── Cascade cleanup on entity deletion ─────────────────────────
// Detach linked records to prevent orphan references. Conservative
// approach: mark children as orphaned rather than cascade-delete.
// Trash is reversible (product Delete uses wp_trash_post). Detach only
// on permanent delete so restore keeps payment, gallery, and finance links.

add_action( 'before_delete_post', 'mankai_portal_cascade_cleanup_on_delete', 10, 1 );

require_once __DIR__ . '/delete-cleanup.php';

/**
 * Point every gallery linked to a Session at that Session's current client.
 * Does not rewrite payment or print-order client_user_id (financial ownership).
 *
 * @param int $session_id     Session post ID.
 * @param int $client_user_id New client user ID.
 * @return int Number of galleries updated.
 */
function mankai_portal_sync_session_linked_gallery_client( $session_id, $client_user_id ) {
	$session_id     = absint( $session_id );
	$client_user_id = absint( $client_user_id );
	if ( ! $session_id || ! $client_user_id || ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		return 0;
	}

	$ids    = array();
	$linked = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $linked ) {
		$ids[] = $linked;
	}

	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'            => 'any',
			'posts_per_page'         => 50,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_key'               => 'mankai_session_id',
			'meta_value'             => $session_id,
		)
	);
	if ( ! empty( $q->posts ) ) {
		$ids = array_merge( $ids, array_map( 'absint', $q->posts ) );
	}
	$ids = array_values( array_unique( array_filter( $ids ) ) );

	$updated = 0;
	foreach ( $ids as $gid ) {
		if ( $gid < 1 || MANKAI_PORTAL_GALLERY_CPT !== get_post_type( $gid ) ) {
			continue;
		}
		if ( absint( get_post_meta( $gid, 'mankai_client_user_id', true ) ) === $client_user_id ) {
			continue;
		}
		update_post_meta( $gid, 'mankai_client_user_id', $client_user_id );
		++$updated;
	}

	return $updated;
}

/**
 * After Edit Session (or any update_post_meta) changes client_user_id, keep galleries aligned.
 *
 * @param int    $meta_id    Unused.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value New value.
 */
function mankai_portal_on_session_client_meta_updated( $meta_id, $object_id, $meta_key, $meta_value ) {
	unset( $meta_id );
	if ( 'mankai_client_user_id' !== $meta_key ) {
		return;
	}
	$object_id = absint( $object_id );
	if ( ! $object_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $object_id ) ) {
		return;
	}
	$client = absint( $meta_value );
	if ( $client ) {
		mankai_portal_sync_session_linked_gallery_client( $object_id, $client );
	}
}
add_action( 'updated_post_meta', 'mankai_portal_on_session_client_meta_updated', 10, 4 );

add_action( 'delete_user', 'mankai_portal_cleanup_on_user_delete', 10, 1 );

/**
 * Detaches a deleted user from their sessions, invoices and galleries.
 *
 * The old user ID is kept in the `_deleted_client_user_id` meta and the live
 * `client_user_id` meta is removed.
 *
 * @param int $user_id Deleted user ID.
 * @return void
 */
function mankai_portal_cleanup_on_user_delete( $user_id ) {
	global $wpdb;

	$cpts = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) )  $cpts[]  = MANKAI_PORTAL_SESSION_CPT;
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) )  $cpts[]  = MANKAI_PORTAL_INVOICE_CPT;
	if ( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) )   $cpts[] = MANKAI_PORTAL_GALLERY_CPT;

	if ( empty( $cpts ) ) {
		return;
	}

	$entity_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = 'mankai_client_user_id'
			 AND pm.meta_value = %s
			 AND p.post_type IN (" . implode( ',', array_fill( 0, count( $cpts ), '%s' ) ) . ')',
			array_merge( array( (string) $user_id ), $cpts )
		)
	);

	foreach ( $entity_ids as $eid ) {
		update_post_meta( (int) $eid, '_mankai_deleted_client_user_id', $user_id );
		delete_post_meta( (int) $eid, 'mankai_client_user_id' );
	}
}
