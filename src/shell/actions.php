<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_flush_output_buffers' ) ) {
	/**
	 * Drop buffered output so redirects / JSON responses can send headers (fixes stray notices/BOM breaking saves & AJAX).
	 */
	function mankai_portal_flush_output_buffers() {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
	}
}

if ( ! function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
	/**
	 * Redirect after clearing buffers and sending no-cache headers (avoids stale shell/settings after POST).
	 *
	 * @param string $location URL from wp_safe_redirect-compatible sources.
	 */
	function mankai_portal_safe_redirect_nocache( $location ) {
		mankai_portal_flush_output_buffers();
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		wp_safe_redirect( $location );
		exit;
	}
}

if ( ! function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
	/**
	 * Drop persistent object-cache entries for the portal foundation option (fixes stale reads on some Redis setups).
	 */
	function mankai_portal_invalidate_foundation_option_cache() {
		if ( ! defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ) {
			return;
		}
		wp_cache_delete( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, 'options' );
		// Autoloaded options are read from the alloptions blob. Redis/Memcached
		// hosts keep that blob across requests; deleting only the single key
		// leaves a stale list (create "succeeds" then the type is missing).
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		// The site currency lives in this same option and is memoised in a static
		// for the request. Clearing only the object cache left the request that
		// saved a new currency formatting money in the old one until it ended.
		if ( function_exists( 'mankai_portal_reset_default_currency_cache' ) ) {
			mankai_portal_reset_default_currency_cache();
		}
	}
}

// Admin post actions and page URL helpers.

add_action( 'admin_post_mankai_portal_change_mode', 'mankai_portal_handle_change_mode' );
add_action( 'wp_ajax_mankai_portal_change_mode', 'mankai_portal_handle_change_mode' );
add_action( 'wp_ajax_mankai_portal_toggle_mode', 'mankai_portal_ajax_toggle_mode' );
/* wp_ajax_mankai_admin_portal_save_settings registered in admin-portal-settings.php (mkportal form posts to admin-ajax.php). */
add_action( 'admin_post_mankai_portal_save_email_events', 'mankai_portal_handle_admin_email_events_save' );
add_action( 'admin_post_mankai_portal_admin_add_session_update_native', 'mankai_portal_handle_admin_add_session_update_native' );
add_action( 'admin_post_mankai_portal_admin_manual_payment_native', 'mankai_portal_handle_admin_manual_payment_native' );
add_action( 'wp_ajax_mankai_portal_quick_save_payment', 'mankai_portal_ajax_quick_save_payment' );
add_action( 'admin_post_mankai_portal_add_session', 'mankai_portal_handle_add_session' );
add_action( 'admin_post_mankai_portal_save_user_edit', 'mankai_portal_handle_save_user_edit' );
add_action( 'admin_post_mankai_portal_user_avatar_remove', 'mankai_portal_handle_user_avatar_remove' );
add_action( 'admin_post_mankai_portal_save_single_session_type', 'mankai_portal_handle_save_single_session_type' );
add_action( 'admin_post_mankai_portal_delete_session_type', 'mankai_portal_handle_delete_session_type' );
add_action( 'admin_post_mankai_portal_admin_record_session_payment', 'mankai_portal_handle_admin_record_session_payment' );
add_action( 'admin_post_mankai_portal_mobile_quick_session', 'mankai_portal_handle_mobile_quick_session' );
add_action( 'admin_post_mankai_portal_mobile_session_addons', 'mankai_portal_handle_mobile_session_addons' );
add_action( 'admin_post_mankai_portal_mobile_account_save', 'mankai_portal_handle_mobile_account_save' );
add_action( 'admin_post_mankai_portal_mobile_avatar_upload', 'mankai_portal_handle_mobile_avatar_upload' );
add_action( 'admin_post_mankai_portal_mobile_avatar_remove', 'mankai_portal_handle_mobile_avatar_remove' );

/*
 * Removed (audit B4-05): cp_portal_handle_admin_theme_save() and its
 * admin_post_cp_portal_save_admin_theme registration - part of the legacy wp-admin
 * Portal Foundation settings POST surface, superseded by the mkportal AJAX path
 * mankai_admin_portal_save_settings. Checks run before deleting: the action name appeared
 * only in its own add_action; the gate nonce 'cp_portal_admin_theme_nonce' is issued
 * NOWHERE (no wp_nonce_field / wp_create_nonce / wp_nonce_url anywhere in src/,
 * includes/, assets/**, tests/ or tools/), so check_admin_referer() could only
 * wp_die(); no .js posts the action; no test, template, WP-CLI command or
 * src/core/lazy-staff-map.php entry names either symbol. The option it wrote,
 * 'cp_portal_admin_theme', had no reader anywhere in the codebase - this path was
 * dead end to end. Existing option rows are left in place on upgraded sites.
 * (assets/js/cp-portal-toast.js still carries the now-unreachable
 * 'cp_admin_theme_saved' toast key; harmless, left for the JS owner.)
 */

/*
 * Removed (audit B4-05, second pass): four more handlers from the same legacy
 * wp-admin Portal Foundation POST surface, with their registrations:
 *   cp_portal_handle_admin_portal_foundation_save()     admin_post + wp_ajax cp_portal_save_portal_foundation
 *   cp_portal_handle_save_session_types()               admin_post cp_portal_save_session_types
 *   cp_portal_handle_save_payment_plan_presets()        admin_post cp_portal_save_payment_plan_presets
 *   cp_portal_handle_save_portal_foundation_invoicing() admin_post cp_portal_save_portal_foundation_invoicing
 * Each gate nonce action appeared ONLY in its own check_admin_referer() - never
 * minted by wp_nonce_field / wp_create_nonce / wp_nonce_url, and no nonce action in
 * src/ or includes/ is assembled with a matching prefix - so every request could only
 * wp_die(). No .js posts any of the actions; no test, lazy-staff-map entry or string
 * callback names the handlers.
 *
 * The blocker recorded on the first pass does not hold. The foundation save was the
 * only thing firing 'cp_portal_save_portal_foundation_extra', whose one listener is
 * cp_fb_save_booking_settings() (src/features/calendar/booking-settings.php) - but
 * that listener reads $_POST['mankai_portal_foundation']['booking'], the retired form's
 * field shape, and booking settings DO have a live save: Settings > Routing posts
 * cps[booking][base_slug|default_redirect|gc_slug] to mankai_admin_portal_handle_save_settings(),
 * which writes them itself (src/shell/settings.php, 'routing' tab branch). Nothing
 * reachable fired the hook, so nothing reachable is lost. The listener and its
 * add_action were removed from booking-settings.php in the same pass.
 *
 * Also removed in the same pass: admin_post_cp_portal_admin_save_invoice_line_items and
 * its handler cp_portal_handle_admin_save_invoice_line_items() (formerly in
 * src/features/payment-records/native-manual-form.php). Its nonce action
 * 'cp_portal_admin_invoice_line_items' was never minted either, and the panel that would
 * have posted it, cp_portal_render_admin_invoice_line_items_panel(), rendered nothing (it
 * is gone too). No stored line items are touched; the line-item helpers it called all have
 * other live callers.
 */

/*
 * The setup wizard's save path (mankai_portal_wizard_persist_from_post() and its
 * AJAX / admin-post handlers) lives in src/features/setup-wizard/save.php.
 */

/*
 * Removed (audit B4-05): cp_portal_handle_dismiss_update_recap() and its
 * admin_post_cp_portal_dismiss_update_recap registration. Checks run before deleting:
 * the action name appeared only in its own add_action; the gate nonce
 * 'cp_portal_recap_nonce' is issued NOWHERE in live source - the wp_nonce_field() that
 * issued it lived in the Portal Foundation settings form, which is now a redirect stub
 * (includes/admin/settings-page.php), so check_admin_referer() could only wp_die();
 * no .js posts the action; no test, template, WP-CLI command or lazy-staff-map entry
 * names either symbol. The recap itself is retired: updates no longer send admins
 * back through the setup wizard, and the upgrade routine deletes the old
 * 'mankai_portal_update_recap_version' flag (src/core/settings.php).
 */

add_action( 'wp_ajax_mankai_portal_send_invoice_reminder', 'mankai_portal_ajax_send_invoice_reminder' );
/**
 * Sends a payment reminder for an invoice account and returns JSON.
 *
 * @return void This function exits with a JSON response.
 */
function mankai_portal_ajax_send_invoice_reminder() {
	$entity_id = isset( $_POST['entity_id'] ) ? absint( $_POST['entity_id'] ) : 0;
	$can       = function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
	if ( ! $can && $entity_id && function_exists( 'mankai_portal_user_can_staff_access_entity' ) && mankai_portal_user_can_staff_access_entity( get_current_user_id(), $entity_id ) ) {
		$can = true;
	}
	if ( ! $can ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_invoice_reminder', 'nonce' );

	require_once dirname( __DIR__ ) . '/features/invoices/reminder-send.php';
	$pay_type = isset( $_POST['pay_type'] ) ? sanitize_key( wp_unslash( $_POST['pay_type'] ) ) : '';
	$outcome  = mankai_portal_invoice_reminder_send( $entity_id, $pay_type );
	if ( ! $outcome['ok'] ) {
		wp_send_json_error( array( 'message' => $outcome['message'] ) + $outcome['data'], $outcome['status'] ? $outcome['status'] : null );
	}
	wp_send_json_success( $outcome['data'] );
}

add_action( 'wp_ajax_mankai_portal_send_contract_reminder', 'mankai_portal_ajax_send_contract_reminder' );
/**
 * Sends a contract signature reminder for a session and returns JSON.
 *
 * @return void This function exits with a JSON response.
 */
function mankai_portal_ajax_send_contract_reminder() {
	$project_id = isset( $_POST['project_id'] ) ? absint( $_POST['project_id'] ) : 0;
	// Audit A7-13: this sends an email to the studio's client, so it needs the
	// staff gate every other handler in this file uses, not a stock post
	// capability. The session CPT is registered with capability_type 'post', so
	// edit_post alone admits any Editor. Both checks apply: staff, and this
	// particular record.
	if ( $project_id < 1
		|| ! current_user_can( 'manage_options' )
		|| ! current_user_can( 'edit_post', $project_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_contract_reminder', 'nonce' );

	$sv_pt = (string) get_post_type( $project_id );
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== $sv_pt ) {
		wp_send_json_error( array( 'message' => __( 'Invalid session.', 'mankai-crm' ) ), 400 );
	}

	if ( '1' === (string) get_post_meta( $project_id, '_mankai_contract_reminder_disabled', true ) ) {
		wp_send_json_error( array( 'message' => __( 'Contract reminders are disabled for this session.', 'mankai-crm' ) ), 400 );
	}

	if ( ! function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) || ! function_exists( 'mankai_portal_doc_get_view_url' ) ) {
		wp_send_json_error( array( 'message' => __( 'Documents are not available.', 'mankai-crm' ) ), 400 );
	}

	$inst = mankai_portal_doc_get_primary_unsigned_instance( $project_id );
	if ( ! $inst || empty( $inst['instance_id'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No unsigned contract found.', 'mankai-crm' ) ), 400 );
	}

	$client_uid = absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) );
	$client     = $client_uid ? get_userdata( $client_uid ) : null;
	if ( ! $client || ! is_email( $client->user_email ) ) {
		wp_send_json_error( array( 'message' => __( 'Client email is missing.', 'mankai-crm' ) ), 400 );
	}

	$result = function_exists( 'mankai_portal_obligation_remind' )
		? mankai_portal_obligation_remind( 'sign', $project_id, array( 'force' => true ) )
		: array( 'ok' => false );

	if ( empty( $result['ok'] ) ) {
		$msg = ! empty( $result['message'] ) ? (string) $result['message'] : __( 'Could not send reminder.', 'mankai-crm' );
		wp_send_json_error(
			array(
				'message'  => $msg,
				'cooldown' => ! empty( $result['cooldown'] ),
			),
			400
		);
	}

	$sub_base = __( 'A contract is awaiting the client’s signature.', 'mankai-crm' );
	$sub      = $sub_base . ' ' . __( 'Reminder sent just now.', 'mankai-crm' );

	wp_send_json_success(
		array(
			'message' => __( 'Reminder sent to client', 'mankai-crm' ),
			'subtext' => $sub,
			'event'   => (string) ( $result['event'] ?? 'document_sign_reminder' ),
		)
	);
}

/**
 * AJAX: mode switching is retired (PRM-14 left one portal mode). Do not write
 * portal_mode. Operators change job areas in Settings → Modules.
 */
function mankai_portal_ajax_toggle_mode() {
	mankai_portal_flush_output_buffers();
	wp_send_json_error(
		array(
			'code'    => 'mode_switch_retired',
			'message' => __( 'Mode switching is retired. Use Settings → Modules.', 'mankai-crm' ),
		),
		403
	);
}

/**
 * Mode switching is retired (see mankai_portal_ajax_toggle_mode()); unreachable from any
 * current UI, kept only so a stale cached page's admin_post/wp_ajax call gets a clean
 * error instead of a redirect built from a settings tab slug that no longer exists.
 */
function mankai_portal_handle_change_mode() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_change_mode', 'cp_portal_change_mode_nonce' );

	wp_send_json_error(
		array(
			'code'    => 'mode_switch_retired',
			'message' => __( 'Mode switching is retired.', 'mankai-crm' ),
		),
		403
	);
}

/**
 * Compatibility shim for the removed Bookkeeping page.
 *
 * Bookkeeping was replaced by the Dashboard Actions menu + contextual CSV
 * export buttons on Payment records + Expense records pages. This function
 * is kept because many call sites across the plugin (help-center, session
 * detail view, omnibar, redirect-after-save flows, etc.) ask "what's the
 * URL of the Bookkeeping page?" Rather than rewrite every caller, we point
 * every legacy caller at the portal dashboard (the new home for financial
 * overviews). Any query args a caller passed in are dropped - bookkeeping's
 * filter params (cp_book_client, cp_book_month) don't exist on the dashboard.
 *
 * @param array $args Ignored (kept for signature compat).
 * @return string Dashboard URL.
 */
function mankai_portal_get_admin_bookkeeping_page_url( $args = array() ) {
	unset( $args );
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( '' );
	}
	return admin_url( 'index.php' );
}

/**
 * URL to invoice account detail (Invoices screen + entity id).
 *
 * @param int $entity_id Session post ID.
 * @return string
 */
function mankai_portal_get_admin_invoice_account_detail_url( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return '';
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'invoices', array( ( function_exists( 'mankai_workspace_invoices_link_key' ) ? mankai_workspace_invoices_link_key( $entity_id ) : 'cp_invoice_account' ) => (string) $entity_id ) );
	}
	$args = array( 'cp_invoice_account' => (string) $entity_id );
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-invoices' ),
			$args
		),
		admin_url( 'admin.php' )
	);
}

/**
 * URL to the Invoices hub (list). Merges query args for pagination/sort.
 *
 * @param array<string,scalar> $args Query args (e.g. cp_invoice_id).
 * @return string
 */
function mankai_portal_get_admin_invoices_page_url( $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$clean = array();
	foreach ( $args as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$clean[ (string) $k ] = $v;
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'invoices', $clean );
	}
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-invoices' ),
			$clean
		),
		admin_url( 'admin.php' )
	);
}

/**
 * URL to create a standalone general invoice (not tied to a session):
 * a new invoice in the invoice editor (route invoices-edit).
 *
 * @return string
 */
function mankai_portal_get_admin_new_invoice_job_url() {
	if ( function_exists( 'mankai_portal_invoice_editor_url' ) ) {
		return mankai_portal_invoice_editor_url();
	}
	return add_query_arg(
		array(
			'page'    => 'mankai',
			'route'   => 'invoices-edit',
			'invoice' => 'new',
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Save core for a standalone general invoice (CPT mankai_crm_invoice).
 *
 * Reads the invoice editor's fields ($input, or $_POST) and writes title + billing meta.
 * Caller must have verified capability, nonce, post type, and the payments
 * lock: the editor's save (mankai_portal_invoice_editor_save()).
 *
 * @param int        $post_id Existing invoice post ID.
 * @param bool       $is_new  Whether the post was just created (activity log wording).
 * @param array|null $input   The editor's fields as WordPress delivers $_POST (slashed); null reads $_POST.
 * @return array{id:int,tax_zero:bool}|WP_Error `client_required` when no client was chosen.
 */
function mankai_portal_save_general_invoice_core( $post_id, $is_new = false, $input = null ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $post_id ) ) {
		return new WP_Error( 'invalid_invoice', __( 'Invalid invoice.', 'mankai-crm' ) );
	}

	$input         = is_array( $input ) ? $input : $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller verifies the nonce first (mankai_portal_ajax_invoice_editor_save(), or the app's door).
	$save_as_draft = ! empty( $input['cp_general_invoice_save_as_draft'] );

	$title = isset( $input['cp_general_invoice_title'] ) ? sanitize_text_field( wp_unslash( $input['cp_general_invoice_title'] ) ) : '';
	wp_update_post(
		array(
			'ID'         => $post_id,
			'post_title' => wp_slash( $title ? $title : __( 'General invoice', 'mankai-crm' ) ),
		)
	);

	$client_id = isset( $input['cp_general_invoice_client'] ) ? absint( wp_unslash( $input['cp_general_invoice_client'] ) ) : 0;
	if ( $client_id < 1 && ! $save_as_draft ) {
		return new WP_Error( 'client_required', __( 'Choose a client before saving this invoice.', 'mankai-crm' ) );
	}
	if ( $client_id > 0 ) {
		update_post_meta( $post_id, 'mankai_client_user_id', $client_id );
	} else {
		delete_post_meta( $post_id, 'mankai_client_user_id' );
	}

	$existing_inv_type = sanitize_key( (string) get_post_meta( $post_id, 'mankai_invoice_type', true ) );
	$lock_print_type   = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) && MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER === $existing_inv_type;

	// Create-invoice flow: always general/standalone; internal linkage is not set from this form.
	if ( $is_new && ! $lock_print_type ) {
		delete_post_meta( $post_id, 'mankai_invoice_type' );
		delete_post_meta( $post_id, 'mankai_invoice_source_project_id' );
		delete_post_meta( $post_id, 'mankai_invoice_milestone_id' );
	}
	// Edits: preserve invoice_type and project/milestone meta (milestone linkage is managed outside this form).

	// Edits must not silently re-price an invoice by relabeling it to whatever the
	// site default happens to be today — only a brand-new invoice gets a fresh
	// default currency; an existing one keeps what it was created with.
	$existing_currency = strtoupper( sanitize_text_field( (string) get_post_meta( $post_id, 'mankai_currency', true ) ) );
	if ( ! $is_new && preg_match( '/^[A-Z]{3}$/', $existing_currency ) ) {
		$currency = $existing_currency;
	} else {
		$currency = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
		if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
			$currency = 'USD';
		}
		if ( function_exists( 'mankai_portal_sanitize_currency_meta' ) ) {
			$currency = mankai_portal_sanitize_currency_meta( $currency );
		} else {
			$currency = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $currency ), 0, 3 ) );
			if ( strlen( $currency ) !== 3 ) {
				$currency = 'USD';
			}
		}
	}
	update_post_meta( $post_id, 'mankai_currency', $currency );

	$mode = isset( $input['cp_general_invoice_payment_mode'] ) ? sanitize_key( wp_unslash( $input['cp_general_invoice_payment_mode'] ) ) : 'pay_in_full';
	if ( ! in_array( $mode, array( 'pay_in_full', 'deposit_and_plan' ), true ) ) {
		$mode = 'pay_in_full';
	}
	update_post_meta( $post_id, 'mankai_payment_mode', $mode );

	if ( 'deposit_and_plan' === $mode ) {
		$deposit_pct = isset( $input['cp_general_invoice_deposit_percent'] ) ? absint( wp_unslash( $input['cp_general_invoice_deposit_percent'] ) ) : 25;
		$deposit_pct = max( 0, min( 100, $deposit_pct ) );
		update_post_meta( $post_id, 'mankai_deposit_percent', $deposit_pct );

		$plan_months = isset( $input['cp_general_invoice_plan_months'] ) ? absint( wp_unslash( $input['cp_general_invoice_plan_months'] ) ) : 0;
		update_post_meta( $post_id, 'mankai_plan_months', $plan_months );

		$fin_pct = isset( $input['cp_general_invoice_finance_charge_percent'] ) && function_exists( 'mankai_portal_to_float' )
			? mankai_portal_to_float( sanitize_text_field( wp_unslash( $input['cp_general_invoice_finance_charge_percent'] ) ) )
			: 0.0;
		if ( $fin_pct < 0 ) {
			$fin_pct = 0.0;
		}
		update_post_meta( $post_id, 'mankai_finance_charge_percent', $fin_pct );

		$bill_start = isset( $input['cp_general_invoice_billing_start'] ) ? sanitize_text_field( wp_unslash( $input['cp_general_invoice_billing_start'] ) ) : '';
		update_post_meta( $post_id, 'mankai_billing_start_date', $bill_start );

		$due_day = isset( $input['cp_general_invoice_billing_due_day'] ) ? absint( wp_unslash( $input['cp_general_invoice_billing_due_day'] ) ) : 0;
		if ( $due_day > 31 ) {
			$due_day = 0;
		}
		update_post_meta( $post_id, 'mankai_billing_due_day', $due_day );

		$preset_in = isset( $input['cp_general_invoice_payment_plan_preset'] ) ? sanitize_key( wp_unslash( $input['cp_general_invoice_payment_plan_preset'] ) ) : '';
		if ( '' !== $preset_in && function_exists( 'mankai_portal_get_payment_plan_preset_by_key' ) && mankai_portal_get_payment_plan_preset_by_key( $preset_in ) ) {
			update_post_meta( $post_id, 'mankai_payment_plan_preset', $preset_in );
		} else {
			delete_post_meta( $post_id, 'mankai_payment_plan_preset' );
		}
	} else {
		// Standard invoice: no deposit/plan schedule - clear plan meta so nothing installment-related applies.
		update_post_meta( $post_id, 'mankai_deposit_percent', 0 );
		update_post_meta( $post_id, 'mankai_plan_months', 0 );
		update_post_meta( $post_id, 'mankai_finance_charge_percent', 0 );
		update_post_meta( $post_id, 'mankai_billing_start_date', '' );
		update_post_meta( $post_id, 'mankai_billing_due_day', 0 );
		delete_post_meta( $post_id, 'mankai_payment_plan_preset' );
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL' ) ) {
		$inv_cat        = MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL;
		$saved_inv_type = sanitize_key( (string) get_post_meta( $post_id, 'mankai_invoice_type', true ) );
		if ( defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) && MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE === $saved_inv_type
			&& defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE' ) ) {
			$inv_cat = MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE;
		}
		update_post_meta( $post_id, 'mankai_invoice_account_category', $inv_cat );
	}

	$inv_tax_on = ! empty( $input['cp_general_invoice_taxes_enabled'] );
	if ( defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ) {
		update_post_meta( $post_id, MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY, $inv_tax_on ? 1 : 0 );
	} else {
		update_post_meta( $post_id, 'mankai_invoice_taxes_enabled', $inv_tax_on ? 1 : 0 );
	}

	$inv_tax_recalc = ! empty( $input['cp_general_invoice_tax_recalc'] );
	if ( function_exists( 'mankai_portal_set_tax_recalculation' ) ) {
		mankai_portal_set_tax_recalculation( $post_id, $inv_tax_recalc );
	}

	if ( isset( $input['cp_general_invoice_admin_notes'] ) ) {
		update_post_meta( $post_id, 'mankai_invoice_admin_notes', wp_slash( sanitize_textarea_field( (string) wp_unslash( $input['cp_general_invoice_admin_notes'] ) ) ) );
	}

	// The posted rows, matched to the stored lines by id so the keys the form doesn't edit (a print order's group, a booking line's source) stay.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is unslashed and sanitized in mankai_portal_invoice_line_items_from_request().
	$rows_raw = isset( $input['cp_general_invoice_rows'] ) ? $input['cp_general_invoice_rows'] : array();
	$norm = mankai_portal_invoice_line_items_from_request( $rows_raw, mankai_portal_invoice_line_items_stored( $post_id ) );
	update_post_meta( $post_id, 'mankai_invoice_line_items', wp_slash( $norm ) ); // Meta writes unslash; keep typed backslashes.

	$sum = 0.0;
	foreach ( (array) $norm as $r ) {
		$sum += isset( $r['amount'] ) ? (float) $r['amount'] : 0.0;
	}
	$sum = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $sum ) : round( $sum, 2 );
	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		update_post_meta( $post_id, 'mankai_total_amount', mankai_portal_sanitize_decimal( (string) $sum ) );
	} else {
		update_post_meta( $post_id, 'mankai_total_amount', (string) $sum );
	}

	if ( function_exists( 'mankai_portal_sync_project_milestone_amount_from_milestone_invoice' ) ) {
		mankai_portal_sync_project_milestone_amount_from_milestone_invoice( $post_id );
	}

	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $post_id, true );
	}

	// Promote draft → publish now that all meta is written (prevents partial-save orphans).
	// Milestone invoices are created as draft; first save uses an existing ID so $is_new is false - still publish.
	// Explicit "Save as draft" keeps post_status = draft.
	$mankai_inv_status = get_post_status( $post_id );
	if ( ! $save_as_draft && $mankai_inv_status && in_array( $mankai_inv_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);
	}

	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $post_id );
	}

	if ( function_exists( 'mankai_portal_sync_cp_invoice_status_from_ledger' ) ) {
		mankai_portal_sync_cp_invoice_status_from_ledger( $post_id );
	}

	if ( ! $save_as_draft && function_exists( 'mankai_portal_get_billable_total_snapshot' ) && null !== mankai_portal_get_billable_total_snapshot( $post_id ) ) {
		mankai_portal_lock_entity_billable_total( $post_id, true );
	}

	if ( function_exists( 'mankai_portal_maybe_log_invoice_tax_inconsistency_after_save' ) ) {
		mankai_portal_maybe_log_invoice_tax_inconsistency_after_save( $post_id );
	}

	if ( function_exists( 'mankai_portal_log_activity' ) ) {
		$inv_project = absint( get_post_meta( $post_id, 'mankai_invoice_source_project_id', true ) );
		if ( $save_as_draft ) {
			mankai_portal_log_activity(
				array(
					'project_id' => $inv_project,
					'type'       => $is_new ? 'invoice_draft_created' : 'invoice_draft_updated',
					'title'      => $is_new ? __( 'Invoice draft saved', 'mankai-crm' ) : __( 'Invoice draft updated', 'mankai-crm' ),
					'metadata'   => array(
						'invoice_id' => $post_id,
					),
				)
			);
		} elseif ( $is_new ) {
			mankai_portal_log_activity(
				array(
					'project_id' => $inv_project,
					'type'       => 'invoice_created',
					'title'      => __( 'Invoice created', 'mankai-crm' ),
					'metadata'   => array(
						'invoice_id' => $post_id,
					),
				)
			);
		} else {
			mankai_portal_log_activity(
				array(
					'project_id' => $inv_project,
					'type'       => 'invoice_updated',
					'title'      => __( 'Invoice updated', 'mankai-crm' ),
					'metadata'   => array(
						'invoice_id' => $post_id,
					),
				)
			);
		}
	}

	return array(
		'id'            => $post_id,
		'save_as_draft' => $save_as_draft,
		// Sales tax ON while the global rate is 0% is a silent no-op - callers surface a notice.
		'tax_zero'      => ( $inv_tax_on && function_exists( 'mankai_portal_get_sales_tax_rate_percent' ) && mankai_portal_get_sales_tax_rate_percent() <= 0 ),
	);
}

/**
 * URL for the master Finance payment records list (wp-admin + mkportal).
 *
 * @param array<string,scalar> $args Query args (e.g. cp_pr_page, filters).
 * @return string
 */
function mankai_portal_get_admin_payment_records_page_url( $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$clean = array();
	foreach ( $args as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$clean[ (string) $k ] = $v;
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'payment-records', $clean );
	}
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-payment-records' ),
			$clean
		),
		admin_url( 'admin.php' )
	);
}

/**
 * URL for the Expenses list / CRUD (Bookkeeping hub).
 *
 * @param array<string,scalar> $args Query args (e.g. cp_ex_edit, cp_ex_account, filters).
 * @return string
 */
function mankai_portal_get_admin_expenses_page_url( $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$clean = array();
	foreach ( $args as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$clean[ (string) $k ] = $v;
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'expenses', $clean );
	}
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-expenses' ),
			$clean
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Appointment types (developer mode; calendar submenu).
 *
 * @param array<string,scalar> $args Query args.
 * @return string
 */
function mankai_portal_get_admin_appointment_types_url( $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$clean = array();
	foreach ( $args as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$clean[ (string) $k ] = $v;
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'appointment-types', $clean );
	}
	return add_query_arg(
		array_merge(
			array( 'page' => 'cp-ledger-portal-appointment-types' ),
			$clean
		),
		admin_url( 'admin.php' )
	);
}

/**
 * No-JS fallback URL for recording a manual payment. The quick-create payment
 * modal is the primary path; this lands on the Payment Records list.
 *
 * @param string $from Context slug, e.g. bookkeeping.
 * @return string
 */
function mankai_portal_get_admin_new_payment_record_url( $from = 'bookkeeping' ) {
	$args = array( 'cp_new' => 1 );
	if ( $from ) {
		$args['cp_from'] = sanitize_key( (string) $from );
	}
	return mankai_portal_get_admin_payment_records_page_url( $args );
}

// ====== SESSION HANDLERS ======

/**
 * Creates a session from the admin add-session form and redirects to it.
 *
 * @return void This function redirects or exits.
 */
function mankai_portal_handle_add_session() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_add_session', 'cp_portal_add_session_nonce' );

	$title = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
	if ( ! $title ) {
		$title = 'Untitled Session';
	}

	$raw = isset( $_POST['cp_portal_session_meta'] ) && is_array( $_POST['cp_portal_session_meta'] ) ? wp_unslash( $_POST['cp_portal_session_meta'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field goes through mankai_portal_sanitize_admin_meta_field() below.

	// Written under its day's lock, and only when its time collides with no other session (sessions/schedule-guard-saves.php).
	$slot_held = mankai_portal_session_slot_begin_new( mankai_portal_session_new_changes( $raw ) );
	if ( is_wp_error( $slot_held ) ) {
		mankai_portal_session_new_refused( $slot_held );
	}
	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_title'  => $title,
			'post_status' => 'publish',
		)
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		wp_die( esc_html__( 'Could not create session.', 'mankai-crm' ) );
	}

	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$raw['currency'] = 'USD';
	}

	foreach ( mankai_portal_get_session_admin_field_map() as $meta_key => $type ) {
		if ( in_array( $meta_key, array( 'included_images', 'contract_required' ), true ) ) {
			continue;
		}
		if ( ! array_key_exists( $meta_key, $raw ) ) {
			continue;
		}
		$sanitized = mankai_portal_sanitize_admin_meta_field( $meta_key, $raw[ $meta_key ], $type );
		if ( is_string( $sanitized ) && '' === trim( $sanitized ) ) {
			continue;
		}
		if ( 'session_status' === $meta_key ) {
			$sanitized_key = mankai_portal_normalize_session_status_slug( $sanitized );
			if ( ! mankai_portal_validate_session_status_transition( '', $sanitized_key ) ) {
				continue;
			}
			$sanitized = $sanitized_key;
		}
		if ( 'array' === $type && 'mankai_session_pricing_lines' === $meta_key && function_exists( 'mankai_portal_normalize_project_pricing_lines_storage' ) ) {
			if ( ! is_array( $sanitized ) ) {
				continue;
			}
			$sanitized = mankai_portal_normalize_project_pricing_lines_storage( $sanitized );
			if ( empty( $sanitized ) ) {
				continue;
			}
		}
		update_post_meta( $post_id, mankai_portal_meta_key( $meta_key ), wp_slash( $sanitized ) );
	}

	mankai_portal_session_write_code( $post_id, sanitize_key( (string) ( $raw['session_type'] ?? '' ) ) ); // Only when the form gave it none.
	mankai_portal_session_slot_end( $slot_held );

	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $post_id );
	}

	$posted_billing = sanitize_key( (string) ( $raw['mankai_project_billing_mode'] ?? '' ) );
	$posted_phases  = ( isset( $raw['mankai_project_milestones'] ) && is_array( $raw['mankai_project_milestones'] ) )
		? $raw['mankai_project_milestones']
		: array();
	$type_row_add   = null;
	if ( function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
		$type_row_add = mankai_portal_get_session_type_by_key( sanitize_key( (string) ( $raw['session_type'] ?? '' ) ) );
	}
	$type_is_phases = function_exists( 'mankai_portal_session_type_uses_phase_billing' )
		&& is_array( $type_row_add )
		&& mankai_portal_session_type_uses_phase_billing( $type_row_add );

	if ( 'pay_in_full' === $posted_billing ) {
		if ( function_exists( 'mankai_portal_persist_session_milestone_billing_from_raw' ) ) {
			mankai_portal_persist_session_milestone_billing_from_raw( $post_id, $raw );
		}
	} elseif ( ! empty( $posted_phases ) && function_exists( 'mankai_portal_persist_session_milestone_billing_from_raw' ) ) {
		$raw['mankai_project_billing_mode'] = 'milestones';
		mankai_portal_persist_session_milestone_billing_from_raw( $post_id, $raw );
	} elseif ( $type_is_phases && function_exists( 'mankai_portal_apply_session_type_phase_billing' ) ) {
		mankai_portal_apply_session_type_phase_billing( $post_id, $type_row_add, array( 'persist' => true ) );
	} elseif ( 'milestones' === $posted_billing && function_exists( 'mankai_portal_persist_session_milestone_billing_from_raw' ) ) {
		mankai_portal_persist_session_milestone_billing_from_raw( $post_id, $raw );
	}

	do_action( 'mankai_portal_session_created', $post_id, 'admin' );

	if ( function_exists( 'mankai_portal_session_sync_questionnaire_form_from_type' ) ) {
		mankai_portal_session_sync_questionnaire_form_from_type( $post_id );
	}

	$posted_return = isset( $_POST['cp_mkportal_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['cp_mkportal_return_url'] ) ) : '';
	$mobile_create = $posted_return && false !== strpos( $posted_return, 'cp_surface=mobile' );
	if ( $mobile_create && defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		$redir = mankai_admin_portal_url(
			'sessions',
			array(
				'cp_session_id'    => $post_id,
				'cp_surface'       => 'mobile',
				'cp_session_saved' => '1',
			)
		);
		wp_safe_redirect( $redir );
		exit;
	}

	$redir = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url(
			'sessions',
			array(
				'cp_edit_session'  => $post_id,
				'cp_session_saved' => '1',
			)
		)
		: admin_url( 'admin.php?page=cp-ledger-portal-sessions&cp_edit_session=' . $post_id . '&cp_session_saved=1' );
	wp_safe_redirect( $redir );
	exit;
}

/**
 * Persist an Edit Session submission from $_POST (the session panels' save,
 * sessions/schedule-guard-saves.php). Caller is responsible for capability +
 * nonce + post-type checks.
 *
 * @param int $post_id Session post ID.
 * @return array<string,mixed> {@see mankai_portal_session_edit_save_result()}: `notice`, plus how to show it when a stale value was left out.
 */
function mankai_portal_persist_session_edit_from_post( $post_id ) {
	$post_id = absint( $post_id );

	$new_title = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller verifies the nonce first (see the docblock).
	if ( $new_title ) {
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => $new_title,
			)
		);
	}

	$raw = isset( $_POST['cp_portal_session_meta'] ) ? wp_unslash( $_POST['cp_portal_session_meta'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the callers verify the nonce; each field goes through mankai_portal_sanitize_admin_meta_field() below.
	$raw = mankai_portal_session_keep_newer( $post_id, is_array( $raw ) ? $raw : array(), $stale_dropped ); // A date, time or status changed since the form opened stays, and staff are told (sessions/stale-forms.php).

	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$raw['currency'] = 'USD';
	}

	// Audit B2-14, write side of the Value panel gate. mankai_portal_ajax_entity_panel_html()
	// withholds the Value panel from a user the `mankai_portal_user_can_manage_finance`
	// filter denies, but every save that lands here - wp_ajax mankai_portal_save_session_panel
	// (with any panel slug, e.g. basics) - accepted whatever
	// cp_portal_session_meta keys were posted, so a hand-built POST could still rewrite
	// price, deposit, plan, currency, tax recalculation and phase billing. Those keys
	// are dropped for such a user. Strictly narrowing: the caller already requires
	// manage_options, and with no filter installed the helper IS manage_options, so
	// nothing changes on a default site. Add-ons are deliberately not in this list;
	// whether they count as finance is an owner decision.
	$finance_denied = function_exists( 'mankai_portal_user_can_manage_finance' ) && ! mankai_portal_user_can_manage_finance();
	if ( $finance_denied ) {
		$finance_keys = array(
			'currency',
			'total_amount',
			'mankai_session_pricing_lines',
			'payment_mode',
			'payment_plan_preset',
			'deposit_percent',
			'plan_months',
			'finance_charge_percent',
			'retainer_amount',
			'mankai_tax_allow_recalculation',
			'mankai_project_billing_mode',
			'mankai_project_milestones',
		);
		foreach ( $finance_keys as $finance_key ) {
			unset( $raw[ $finance_key ] );
		}
	}

	$old_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );

	// The date and time are written with the other fields below; the move is recorded and announced after them.
	$schedule_before = function_exists( 'mankai_portal_session_schedule_snapshot' ) ? mankai_portal_session_schedule_snapshot( $post_id ) : array();

	foreach ( mankai_portal_get_session_admin_field_map() as $meta_key => $type ) {
		if ( in_array( $meta_key, array( 'included_images', 'contract_required' ), true ) ) {
			continue;
		}
		if ( ! array_key_exists( $meta_key, $raw ) ) {
			continue;
		}
		$sanitized = mankai_portal_sanitize_admin_meta_field( $meta_key, $raw[ $meta_key ], $type );
		if ( is_string( $sanitized ) && '' === trim( $sanitized ) ) {
			delete_post_meta( $post_id, mankai_portal_meta_key( $meta_key ) );
			continue;
		}
		if ( 'session_status' === $meta_key ) {
			$sanitized_key = mankai_portal_normalize_session_status_slug( $sanitized );
			if ( ! mankai_portal_validate_session_status_transition( $old_status, $sanitized_key ) ) {
				continue;
			}
			$sanitized = $sanitized_key;
		}
		if ( 'array' === $type && 'mankai_session_pricing_lines' === $meta_key && function_exists( 'mankai_portal_normalize_project_pricing_lines_storage' ) ) {
			if ( ! is_array( $sanitized ) ) {
				continue;
			}
			$sanitized = mankai_portal_normalize_project_pricing_lines_storage( $sanitized );
			if ( empty( $sanitized ) ) {
				delete_post_meta( $post_id, mankai_portal_meta_key( $meta_key ) );
				continue;
			}
		}
		update_post_meta( $post_id, mankai_portal_meta_key( $meta_key ), wp_slash( $sanitized ) );
	}

	// B2-14: the phase-billing persist always writes mankai_project_billing_mode and, when
	// phases are posted, re-derives retainer_amount / total_amount - skip it for a
	// finance-denied user as well.
	if ( ! $finance_denied ) {
		if ( function_exists( 'mankai_portal_persist_session_milestone_billing_from_raw' ) ) {
			mankai_portal_persist_session_milestone_billing_from_raw( $post_id, $raw );
		}
	}

	// A changed date or start time fires mankai_portal_session_rescheduled (sessions/reschedule.php).
	if ( function_exists( 'mankai_portal_session_finish_schedule_change' ) ) {
		mankai_portal_session_finish_schedule_change( $post_id, $schedule_before, array( 'source' => 'edit' ) );
	}

	$new_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );
	if ( $new_status && $new_status !== $old_status ) {
		do_action( 'mankai_portal_session_status_changed', $post_id, $new_status );
	}

	if ( function_exists( 'mankai_portal_set_tax_recalculation' ) && isset( $raw['mankai_tax_allow_recalculation'] ) ) {
		mankai_portal_set_tax_recalculation( $post_id, (bool) absint( $raw['mankai_tax_allow_recalculation'] ) );
	}

	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $post_id, true );
	}

	if ( function_exists( 'mankai_portal_get_billable_total_snapshot' ) && null !== mankai_portal_get_billable_total_snapshot( $post_id ) ) {
		mankai_portal_lock_entity_billable_total( $post_id, true );
	}

	if ( function_exists( 'mankai_portal_questionnaire_sync_from_type_and_send' ) ) {
		mankai_portal_questionnaire_sync_from_type_and_send( $post_id );
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'session' );
	}

	return mankai_portal_session_edit_save_result( $stale_dropped );
}

/**
 * Build redirect URL for the in-portal Edit User screen (works from admin-post.php).
 *
 * @param int                  $user_id    Target user.
 * @param array<string, mixed> $query_args Extra query args.
 * @return string
 */
function mankai_portal_user_edit_redirect_url( $user_id, array $query_args = array() ) {
	$user_id = absint( $user_id );
	$args    = array_merge( array( 'cp_edit_user' => $user_id ), $query_args );

	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'users', $args );
	}

	return add_query_arg( $args, admin_url( 'admin.php?page=cp-ledger-portal-users' ) );
}

/**
 * Save handler for the in-portal Edit User screen (posts to admin-post.php).
 * Updates account email, role, name fields, contact info, bio, CRM internal notes, and (optionally) password.
 */
function mankai_portal_handle_save_user_edit() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_user_edit_save', 'cp_portal_user_edit_nonce' );

	$user_id = isset( $_POST['cp_user_id'] ) ? absint( $_POST['cp_user_id'] ) : 0;
	$user    = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user ) {
		wp_die( esc_html__( 'Invalid user.', 'mankai-crm' ) );
	}

	$redirect_error = static function ( $code ) use ( $user_id ) {
		if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( array( 'cp_user_save_error' => $code ) ) ) {
			return;
		}
		mankai_portal_safe_redirect_nocache( mankai_portal_user_edit_redirect_url( $user_id, array( 'cp_user_save_error' => $code ) ) );
	};

	$result = mankai_portal_save_user_edit_core( $user_id );
	if ( is_wp_error( $result ) ) {
		$redirect_error( $result->get_error_code() );
		return;
	}

	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( array( 'cp_user_saved' => '1' ) ) ) {
		return;
	}
	mankai_portal_safe_redirect_nocache( mankai_portal_user_edit_redirect_url( $user_id, array( 'cp_user_saved' => '1' ) ) );
}

/**
 * Persist the client account edit form from $_POST. Shared by the admin-post
 * handler (redirect flow) and the workspace AJAX save (JSON flow).
 *
 * Caller must have verified capability + nonce.
 *
 * @param int $user_id Target user ID.
 * @return true|WP_Error Error codes: invalid_email | email_exists | save_failed.
 */
function mankai_portal_save_user_edit_core( $user_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- all callers verify a nonce first (mankai_portal_handle_save_user_edit(), mankai_workspace_ajax_save(), mankai_portal_ajax_client_hub_save()).
	$user_id = absint( $user_id );
	$user    = $user_id ? get_userdata( $user_id ) : null;
	$refusal = mankai_admin_portal_user_edit_refusal( $user ); // rules-allow: file-size main's edit-user refusal, merged as main has it.
	if ( $refusal ) {
		return $refusal;
	}

	$new_email = isset( $_POST['cp_user_email'] ) ? sanitize_email( wp_unslash( $_POST['cp_user_email'] ) ) : '';
	if ( '' === $new_email || ! is_email( $new_email ) ) {
		return new WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'mankai-crm' ) );
	}
	if ( strtolower( $new_email ) !== strtolower( (string) $user->user_email ) ) {
		$owner = email_exists( $new_email );
		if ( $owner && (int) $owner !== $user_id ) {
			return new WP_Error( 'email_exists', __( 'That email address is already in use by another account.', 'mankai-crm' ) );
		}
	}

	$userdata = array(
		'ID'         => $user_id,
		'user_email' => $new_email,
	);

	if ( isset( $_POST['cp_user_first_name'] ) ) {
		$userdata['first_name'] = sanitize_text_field( wp_unslash( $_POST['cp_user_first_name'] ) );
	}
	if ( isset( $_POST['cp_user_last_name'] ) ) {
		$userdata['last_name'] = sanitize_text_field( wp_unslash( $_POST['cp_user_last_name'] ) );
	}
	if ( isset( $_POST['cp_user_nickname'] ) ) {
		$userdata['nickname'] = sanitize_text_field( wp_unslash( $_POST['cp_user_nickname'] ) );
	}
	if ( isset( $_POST['cp_user_display_name'] ) ) {
		$userdata['display_name'] = sanitize_text_field( wp_unslash( $_POST['cp_user_display_name'] ) );
	}
	if ( isset( $_POST['cp_user_url'] ) ) {
		$userdata['user_url'] = esc_url_raw( wp_unslash( $_POST['cp_user_url'] ) );
	}
	if ( isset( $_POST['cp_user_description'] ) ) {
		$userdata['description'] = sanitize_textarea_field( wp_unslash( $_POST['cp_user_description'] ) );
	}

	// Role - only when allowed to edit roles and not editing self.
	if ( isset( $_POST['cp_user_role'] ) && get_current_user_id() !== $user_id ) {
		$new_role       = sanitize_key( wp_unslash( $_POST['cp_user_role'] ) );
		$editable_roles = function_exists( 'mankai_portal_get_editable_roles_safe' ) ? mankai_portal_get_editable_roles_safe() : array();
		if ( $new_role && isset( $editable_roles[ $new_role ] ) ) {
			$userdata['role'] = $new_role;
		}
	}

	// Optional new password, kept as $_POST delivered it (wp_signon() checks $_POST['pwd'] slashed) but trimmed, as wp_authenticate() trims it at sign-in.
	$new_password = isset( $_POST['cp_user_new_password'] ) ? (string) $_POST['cp_user_new_password'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- all callers verify a nonce first (mankai_portal_handle_save_user_edit(), mankai_workspace_ajax_save(), mankai_portal_ajax_client_hub_save()); WordPress hashes and checks passwords slashed (wp_signon(), edit_user(), reset_password()), so unslashing or sanitizing would change the password.
	if ( '' !== trim( $new_password ) ) {
		$userdata['user_pass'] = trim( $new_password );
	}

	$result = wp_update_user( wp_slash( array_diff_key( $userdata, array( 'user_pass' => 1 ) ) ) + $userdata ); // Slashed, as WordPress's own edit_user() passes it; the password is already as $_POST delivered it.
	if ( is_wp_error( $result ) ) {
		return new WP_Error( 'save_failed', __( 'Could not save the account. Please review the fields and try again.', 'mankai-crm' ) );
	}

	// Billing phone (CRM meta).
	if ( isset( $_POST['cp_user_billing_phone'] ) ) {
		$phone = sanitize_text_field( wp_unslash( $_POST['cp_user_billing_phone'] ) );
		mankai_portal_set_user_phone( $user_id, $phone );
	}

	// Internal notes (CRM staff-only meta).
	if ( isset( $_POST['cp_user_internal_notes'] ) ) {
		$notes = sanitize_textarea_field( wp_unslash( $_POST['cp_user_internal_notes'] ) );
		if ( '' === $notes ) {
			delete_user_meta( $user_id, 'mankai_user_preferences' );
		} else {
			update_user_meta( $user_id, 'mankai_user_preferences', wp_slash( $notes ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	return true;
}

/**
 * Workspace persist adapter for the client edit form (JSON save path).
 *
 * @param int $user_id Target user ID.
 * @return array|WP_Error
 */
function mankai_portal_persist_user_edit_from_post( $user_id ) {
	$result = mankai_portal_save_user_edit_core( $user_id );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return array( 'notice' => '' );
}

/**
 * Redirect back to the in-portal Edit User screen.
 *
 * @param int                  $user_id    Target user.
 * @param array<string, mixed> $query_args Extra query args.
 */
function mankai_portal_redirect_user_edit_screen( $user_id, array $query_args = array() ) {
	$user_id = absint( $user_id );
	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $query_args ) ) {
		return;
	}
	mankai_portal_safe_redirect_nocache( mankai_portal_user_edit_redirect_url( $user_id, $query_args ) );
}

/**
 * Assign an existing media attachment as the user's CRM profile photo.
 *
 * @param int $user_id       User ID.
 * @param int $attachment_id Attachment post ID.
 * @return true|WP_Error
 */
function mankai_portal_assign_user_avatar_attachment( $user_id, $attachment_id ) {
	$user_id       = absint( $user_id );
	$attachment_id = absint( $attachment_id );

	if ( ! $user_id || ! $attachment_id ) {
		return new WP_Error( 'cp_portal_avatar_invalid', __( 'Invalid profile photo.', 'mankai-crm' ) );
	}

	$attachment = get_post( $attachment_id );
	if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
		return new WP_Error( 'cp_portal_avatar_invalid', __( 'That file could not be found.', 'mankai-crm' ) );
	}

	$mime = get_post_mime_type( $attachment_id );
	if ( ! $mime || 0 !== strpos( $mime, 'image/' ) ) {
		return new WP_Error( 'cp_portal_avatar_type', __( 'Please choose an image file.', 'mankai-crm' ) );
	}

	update_user_meta( $user_id, '_mankai_portal_avatar', $attachment_id );

	return true;
}

/**
 * Remove a user's custom CRM profile photo.
 */
function mankai_portal_handle_user_avatar_remove() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_user_avatar', 'cp_portal_user_avatar_nonce' );

	$user_id = isset( $_POST['cp_user_id'] ) ? absint( $_POST['cp_user_id'] ) : 0;
	$user    = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user ) {
		wp_die( esc_html__( 'Invalid user.', 'mankai-crm' ) );
	}

	delete_user_meta( $user_id, '_mankai_portal_avatar' );
	// Legacy JetForm / portal keys - clear so Gravatar/default shows consistently.
	delete_user_meta( $user_id, 'profile-picture' );
	delete_user_meta( $user_id, 'profile picture' );

	mankai_portal_redirect_user_edit_screen( $user_id, array( 'cp_user_avatar_removed' => '1' ) );
}

/**
 * Save one session type from its editor form: checks who is asking and that the form is the editor's own, hands the
 * posted fields to mankai_portal_session_type_save() (src/features/session-types/save.php), which rebuilds and stores
 * the row, and goes back to the editor.
 */
function mankai_portal_handle_save_single_session_type() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_save_session_type', 'cp_portal_session_type_nonce' );

	$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce is checked above; mankai_portal_session_type_save() sanitises each field where it reads it.
	$result = mankai_portal_session_type_save( is_array( $posted ) ? $posted : array(), get_current_user_id() );
	if ( empty( $result['ok'] ) ) {
		wp_die( esc_html( (string) ( $result['message'] ?? '' ) ) );
	}
	$new_key = (string) $result['key'];

	$redir = function_exists( 'mankai_portal_admin_session_type_edit_url' )
		? mankai_portal_admin_session_type_edit_url( $new_key, array( 'cp_st_saved' => '1' ) )
		: ( function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url(
				'session-types',
				array(
					'cp_edit_st'  => $new_key,
					'cp_st_saved' => '1',
				)
			)
			: admin_url( 'admin.php?page=cp-ledger-portal-session-types&cp_edit_st=' . rawurlencode( $new_key ) . '&cp_st_saved=1' ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redir );
	}
	wp_safe_redirect( $redir );
	exit;
}

/**
 * Deletes a session type from portal foundation settings and redirects.
 *
 * @return void This function redirects or exits.
 */
function mankai_portal_handle_delete_session_type() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	// $_REQUEST, not $_POST: this is "Delete permanently" on the Archive screen
	// now, and that screen's row action is a nonced link like every other
	// Archives screen's. Archiving (the editor's own button) is a different
	// action - see mankai_portal_handle_archive_session_type(). The nonce is the key's own.
	$del_key = isset( $_REQUEST['cp_st_key'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['cp_st_key'] ) ) : '';
	check_admin_referer( 'mankai_portal_delete_session_type_' . $del_key, 'cp_portal_delete_st_nonce' );
	// Only an archived type is deleted; a live one, or none, goes back to the Archive without a notice.
	if ( '' === $del_key || 'deleted' !== mankai_session_type_delete( $del_key ) ) {
		$redir = function_exists( 'mankai_session_type_archive_admin_url' )
			? mankai_session_type_archive_admin_url()
			: ( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
				? mankai_admin_portal_url( 'session-types' )
				: admin_url( 'admin.php?page=cp-ledger-portal-session-types' ) );
		wp_safe_redirect( $redir );
		exit;
	}

	$redir = function_exists( 'mankai_session_type_archive_admin_url' )
		? mankai_session_type_archive_admin_url( array( 'cp_st_arch' => 'purged' ) )
		: ( function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url( 'session-types', array( 'cp_st_saved' => 'deleted' ) )
			: admin_url( 'admin.php?page=cp-ledger-portal-session-types&cp_st_saved=deleted' ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redir );
	}
	wp_safe_redirect( $redir );
	exit;
}

/**
 * Records a manual payment on a session and redirects back to it.
 *
 * @return void This function redirects or exits.
 */
function mankai_portal_handle_admin_record_session_payment() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}
	// Audit B2-14: recording a manual payment is a finance operation - it is
	// named as one in the mankai_portal_user_can_manage_finance() docblock - but
	// this handler only ever checked manage_options, so the finance gate now
	// applied to the payment slide-over could be walked around by posting the
	// form directly. Strictly a narrowing: on a default site the helper IS
	// manage_options, so nothing changes unless a site filters finance away.
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}

	check_admin_referer( 'mankai_portal_admin_record_session_payment', 'cp_portal_session_payment_nonce' );

	$session_id = absint( (string) wp_unslash( $_POST['session_id'] ?? '0' ) );
	$back_url   = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) )
		: admin_url( 'admin.php?page=cp-ledger-portal-sessions&cp_edit_session=' . $session_id );

	$idem_token = sanitize_text_field( (string) wp_unslash( $_POST['cp_idempotency_token'] ?? '' ) );
	if ( '' !== $idem_token ) {
		$idem_key = 'mankai_sp_idem_' . md5( $idem_token );
		if ( get_transient( $idem_key ) ) {
			wp_safe_redirect( add_query_arg( 'cp_payment_error', 'already_recorded', $back_url ) );
			exit;
		}
		set_transient( $idem_key, 1, 5 * MINUTE_IN_SECONDS );
	}

	if ( ! $session_id || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_safe_redirect( add_query_arg( 'cp_payment_error', 'invalid_session', $back_url ) );
		exit;
	}
	if ( '' !== mankai_portal_manual_payment_target_error( $session_id ) ) { // Phase billing: the money goes on a phase invoice.
		wp_safe_redirect( add_query_arg( 'cp_native_notice', 'payment_error_phase_billed', $back_url ) );
		exit;
	}

	$amount = mankai_portal_to_float( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '0' ) ) );
	if ( $amount <= 0 ) {
		// Back to the session with Record payment open again; the toast reads cp_payment_error.
		wp_safe_redirect( mankai_portal_session_payment_panel_url( $session_id, array( 'cp_payment_error' => '1' ) ) );
		exit;
	}

	$rounded = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( $amount, 2 );
	if ( function_exists( 'mankai_portal_calc_remaining' ) ) {
		$remaining = mankai_portal_calc_remaining( $session_id );
		if ( $remaining > 0 && $rounded > $remaining + 0.01 ) {
			$rounded = mankai_portal_round_money( $remaining );
		}
	}
	$amount = $rounded;

	$paid_at       = current_time( 'mysql' );
	$paid_at_input = sanitize_text_field( (string) wp_unslash( $_POST['paid_at'] ?? '' ) );
	if ( '' !== $paid_at_input && function_exists( 'mankai_portal_parse_datetime_flexible' ) ) {
		$dt = mankai_portal_parse_datetime_flexible( $paid_at_input, false );
		if ( $dt instanceof DateTimeInterface ) {
			$paid_at = $dt->format( 'Y-m-d H:i:s' );
		}
	}

	$method_whitelist = array( 'manual', 'paypal', 'bank_transfer', 'cash', 'check', 'card', 'other' );
	$payment_method   = sanitize_key( (string) wp_unslash( $_POST['payment_method'] ?? 'manual' ) );
	if ( ! in_array( $payment_method, $method_whitelist, true ) ) {
		$payment_method = 'manual';
	}

	// The retainer only while some of it is unpaid; anything else is the remainder ('session').
	$payment_category = mankai_portal_session_payment_category( $session_id, sanitize_key( (string) wp_unslash( $_POST['payment_category'] ?? '' ) ) );

	$payment_note = sanitize_text_field( (string) wp_unslash( $_POST['payment_note'] ?? '' ) );
	$currency     = strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) ) ? strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) ) : mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}
	$client_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => 'Manual payment - ' . get_the_title( $session_id ),
		),
		true
	);

	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		wp_safe_redirect( mankai_portal_session_payment_panel_url( $session_id, array( 'cp_payment_error' => '1' ) ) );
		exit;
	}

	update_post_meta( $payment_post_id, 'mankai_project_id', $session_id );
	update_post_meta( $payment_post_id, 'mankai_client_user_id', $client_id );
	update_post_meta( $payment_post_id, 'mankai_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_payment_amount', $rounded );
	update_post_meta( $payment_post_id, 'mankai_currency', $currency );
	update_post_meta( $payment_post_id, 'mankai_paid_at', $paid_at );
	update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_post_id, 'mankai_payment_method', $payment_method );
	update_post_meta( $payment_post_id, 'mankai_payment_category', $payment_category );
	$computed_type = function_exists( 'mankai_portal_calc_payment_type' )
		? mankai_portal_calc_payment_type( $session_id, $rounded )
		: 'manual';
	update_post_meta( $payment_post_id, 'mankai_payment_type', $computed_type );
	update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'manual' );
	update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 1 );
	update_post_meta( $payment_post_id, 'mankai_session_id', $session_id ); // Checked to be a session above.
	if ( '' !== $payment_note ) {
		update_post_meta( $payment_post_id, 'mankai_payment_note', $payment_note );
	}

	// Balance read again, the panel's "Email <client> a receipt" choice noted, then announced (payment-records/native-manual-form.php).
	mankai_portal_manual_payment_announce( $payment_post_id, $session_id, $client_id );

	$redir_ok = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url(
			'sessions',
			array(
				'cp_session_id'    => $session_id,
				'cp_payment_added' => '1',
			)
		)
		: admin_url( 'admin.php?page=cp-ledger-portal-sessions&cp_edit_session=' . $session_id . '&cp_payment_added=1' );
	wp_safe_redirect( $redir_ok );
	exit;
}

// Removed (audit B4-06): cp_portal_ajax_client_delete_asset() and its wp_ajax_cp_client_delete_asset
// registration. A Projects-UI remnant: its nonce (cp_client_asset_actions) was minted nowhere, so it
// could only ever die, and leaving an unreachable endpoint that deletes customer files is the larger
// risk. No stored data is touched by removing code.

/**
 * Mobile sheet: quick update session date + status (photographer T2), then redirect back to mkportal.
 */
function mankai_portal_handle_mobile_quick_session() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_mobile_quick_session', 'cp_portal_mobile_quick_session_nonce' );

	$session_id = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_die( esc_html__( 'Invalid session.', 'mankai-crm' ) );
	}

	// A date or status the session changed since the sheet opened stays (sessions/stale-forms.php).
	$date_in = isset( $_POST['session_date'] ) ? sanitize_text_field( wp_unslash( $_POST['session_date'] ) ) : '';
	$date_in = mankai_portal_session_schedule_date_to_write( $session_id, $date_in, isset( $_POST['session_date_loaded'] ) ? sanitize_text_field( wp_unslash( $_POST['session_date_loaded'] ) ) : null, $date_dropped );

	$status_in  = isset( $_POST['session_status'] ) ? sanitize_key( wp_unslash( $_POST['session_status'] ) ) : '';
	$status_in  = mankai_portal_session_status_to_write( $session_id, $status_in, isset( $_POST['session_status_loaded'] ) ? sanitize_key( wp_unslash( $_POST['session_status_loaded'] ) ) : null, $status_dropped );
	$old_status = function_exists( 'mankai_portal_normalize_session_status_slug' )
		? mankai_portal_normalize_session_status_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) )
		: ( sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) ? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) : 'booked' );

	// The sheet moves the date only; the start time stays. The date and the status are one save
	// (sessions/schedule-guard-saves.php): it announces the move and the status change the way the desktop does, and
	// writes nothing when the session would land on top of another one. A rejected status change is never reported as saved.
	$status_rejected = mankai_portal_session_quick_sheet_save( $session_id, $date_in, $status_in, $old_status );

	$redirect_args = is_wp_error( $status_rejected )
		? mankai_portal_session_slot_refused_redirect_args( $status_rejected )
		: mankai_portal_session_quick_sheet_redirect_args( $status_rejected, $date_dropped || $status_dropped );

	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $redirect_args ) ) {
		return;
	}

	$fallback = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url(
			'sessions',
			array_merge(
				array(
					'cp_session_id' => $session_id,
					'cp_surface'    => 'mobile',
				),
				$redirect_args
			)
		)
		: add_query_arg(
			array_merge(
				array(
					'page'          => 'cp-ledger-portal-sessions',
					'cp_session_id' => $session_id,
				),
				$redirect_args
			),
			admin_url( 'admin.php' )
		);
	wp_safe_redirect( $fallback );
	exit;
}

/**
 * Mobile sheet: save session-type catalog add-ons, then redirect back to mkportal.
 */
function mankai_portal_handle_mobile_session_addons() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_mobile_session_addons', 'cp_portal_mobile_session_addons_nonce' );

	$session_id = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_die( esc_html__( 'Invalid session.', 'mankai-crm' ) );
	}

	if ( ! function_exists( 'mankai_portal_persist_session_addons_from_post' ) ) {
		wp_die( esc_html__( 'Add-ons are not available.', 'mankai-crm' ) );
	}

	$result = mankai_portal_persist_session_addons_from_post( $session_id );
	if ( is_wp_error( $result ) ) {
		// A longer session that would run into another one saves nothing; the session page shows why (sessions/schedule-guard-addons.php).
		$refused = 'slot_conflict' === $result->get_error_code() ? mankai_portal_session_slot_refused_redirect_args( $result ) : array( 'cp_session_addons_error' => '1' );
		if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $refused ) ) {
			return;
		}
		wp_die( esc_html( $result->get_error_message() ) );
	}

	$query = array( 'cp_session_addons_saved' => '1' );

	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $query ) ) {
		return;
	}

	$fallback = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url(
			'sessions',
			array_merge(
				$query,
				array(
					'cp_session_id' => $session_id,
					'cp_surface'    => 'mobile',
				)
			)
		)
		: add_query_arg(
			array_merge(
				$query,
				array(
					'page'          => 'cp-ledger-portal-sessions',
					'cp_session_id' => $session_id,
					'cp_surface'    => 'mobile',
				)
			),
			admin_url( 'admin.php' )
		);
	wp_safe_redirect( $fallback );
	exit;
}

/**
 * Mobile account page: display name + subset of portal foundation (shell brand + accent).
 */
function mankai_portal_handle_mobile_account_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_mobile_account', 'cp_portal_mobile_account_nonce' );

	$uid = get_current_user_id();
	if ( $uid && ( isset( $_POST['cp_mobile_first_name'] ) || isset( $_POST['cp_mobile_last_name'] ) ) ) {
		$first   = isset( $_POST['cp_mobile_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_mobile_first_name'] ) ) : '';
		$last    = isset( $_POST['cp_mobile_last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_mobile_last_name'] ) ) : '';
		$dn      = trim( $first . ' ' . $last );
		$payload = array(
			'ID'         => $uid,
			'first_name' => $first,
			'last_name'  => $last,
		);
		if ( '' !== $dn ) {
			$payload['display_name'] = $dn;
		}
		wp_update_user( $payload );
	} elseif ( $uid && isset( $_POST['cp_mobile_display_name'] ) ) {
		$dn = sanitize_text_field( wp_unslash( $_POST['cp_mobile_display_name'] ) );
		wp_update_user(
			array(
				'ID'           => $uid,
				'display_name' => $dn,
			)
		);
	}
	if ( $uid && isset( $_POST['cp_mobile_phone'] ) ) {
		mankai_portal_set_user_phone( $uid, sanitize_text_field( wp_unslash( $_POST['cp_mobile_phone'] ) ) );
	}

	if ( isset( $_POST['cp_mobile_brand_text'] ) ) {
		$merged = function_exists( 'mankai_portal_get_portal_foundation_settings' )
			? mankai_portal_get_portal_foundation_settings( true )
			: array();
		if ( ! isset( $merged['shell'] ) || ! is_array( $merged['shell'] ) ) {
			$merged['shell'] = array();
		}
		$merged['shell']['brand_text'] = sanitize_text_field( wp_unslash( $_POST['cp_mobile_brand_text'] ) );
		$clean                         = function_exists( 'mankai_portal_sanitize_portal_foundation_settings' )
			? mankai_portal_sanitize_portal_foundation_settings( $merged )
			: $merged;

		if ( defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ) {
			update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $clean, false );
		}
		if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
			mankai_portal_invalidate_foundation_option_cache();
		}
		if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
			mankai_portal_get_portal_foundation_settings( true );
		}
		if ( function_exists( 'mankai_portal_mark_portal_routes_dirty' ) ) {
			mankai_portal_mark_portal_routes_dirty();
		}
		if ( function_exists( 'mankai_portal_maybe_sync_managed_pages' ) ) {
			mankai_portal_maybe_sync_managed_pages();
		}
	}

	$query = array(
		'cp_mobile_account_saved' => '1',
		'cp_account'              => '1',
	);
	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $query ) ) {
		return;
	}

	$fallback = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $query ) )
		: admin_url( 'admin.php' );
	wp_safe_redirect( $fallback );
	exit;
}

/**
 * Upload staff avatar (_mankai_portal_avatar) from mobile account settings.
 */
function mankai_portal_handle_mobile_avatar_upload() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_mobile_avatar', 'cp_portal_mobile_avatar_nonce' );

	$err_query = array(
		'cp_mobile_avatar_error' => '1',
		'cp_account'             => '1',
	);

	if ( empty( $_FILES['cp_mobile_avatar_file']['name'] ) || ! empty( $_FILES['cp_mobile_avatar_file']['error'] ) ) {
		if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $err_query ) ) {
			return;
		}
		$fb = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $err_query ) )
			: admin_url( 'admin.php' );
		wp_safe_redirect( $fb );
		exit;
	}

	$allowed_avatar = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
	$finfo          = wp_check_filetype( (string) $_FILES['cp_mobile_avatar_file']['name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only checked here, the same way media_handle_upload() checks it; sanitize_file_name() first could turn a refused name into an allowed one.
	if ( empty( $finfo['type'] ) || ! in_array( $finfo['type'], $allowed_avatar, true ) ) {
		if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $err_query ) ) {
			return;
		}
		$fb = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $err_query ) )
			: admin_url( 'admin.php' );
		wp_safe_redirect( $fb );
		exit;
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$attachment_id = media_handle_upload( 'cp_mobile_avatar_file', 0 );
	if ( is_wp_error( $attachment_id ) ) {
		if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $err_query ) ) {
			return;
		}
		$fb = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $err_query ) )
			: admin_url( 'admin.php' );
		wp_safe_redirect( $fb );
		exit;
	}

	update_user_meta( get_current_user_id(), '_mankai_portal_avatar', absint( $attachment_id ) );

	$ok = array(
		'cp_mobile_avatar_saved' => '1',
		'cp_account'             => '1',
	);
	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $ok ) ) {
		return;
	}
	$fallback = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $ok ) )
		: admin_url( 'admin.php' );
	wp_safe_redirect( $fallback );
	exit;
}

/**
 * Remove custom staff avatar.
 */
function mankai_portal_handle_mobile_avatar_remove() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_mobile_avatar', 'cp_portal_mobile_avatar_nonce' );

	delete_user_meta( get_current_user_id(), '_mankai_portal_avatar' );

	$query = array(
		'cp_mobile_avatar_removed' => '1',
		'cp_account'               => '1',
	);
	if ( function_exists( 'mankai_portal_maybe_redirect_mkportal' ) && mankai_portal_maybe_redirect_mkportal( $query ) ) {
		return;
	}
	$fallback = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'account-settings', array_merge( array( 'cp_surface' => 'mobile' ), $query ) )
		: admin_url( 'admin.php' );
	wp_safe_redirect( $fallback );
	exit;
}
