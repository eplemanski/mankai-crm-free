<?php
/**
 * Milestone invoice creation (central service).
 *
 * Due date: reads global `invoicing.milestone_invoice_net_due_days` (CRM Settings → Billing & Tax).
 * Only applied when a new draft is created; existing invoices are never rewritten.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global default: days after invoice generation (site “today”) for new milestone invoice due date (`next_due_date_override`).
 *
 * Per-project overrides are not implemented here (separate prompt).
 *
 * @return int 0–3650 (0 = do not set a due date meta).
 */
function mankai_portal_get_milestone_invoice_net_due_days() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$inv      = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$d        = isset( $inv['milestone_invoice_net_due_days'] ) ? absint( $inv['milestone_invoice_net_due_days'] ) : 30;
	$d        = max( 0, min( 3650, $d ) );
	/**
	 * Filter net days before writing milestone invoice due date.
	 *
	 * @param int $d Days (0 = skip due meta).
	 */
	return (int) apply_filters( 'mankai_portal_milestone_invoice_net_due_days', $d );
}

/**
 * Due date string (Y-m-d) at creation time from the global default offset, or empty when disabled (0 days).
 *
 * @param DateTimeInterface|null $from Instant to count from; default now (tests pass one).
 * @return string
 */
function mankai_portal_milestone_invoice_compute_due_ymd( $from = null ) {
	$days = mankai_portal_get_milestone_invoice_net_due_days();
	if ( $days < 1 ) {
		return '';
	}
	return mankai_portal_local_ymd_plus_days( $days, $from );
}

/**
 * Default post title for a phase invoice: `{session title} - {phase title}` (session code only as fallback).
 *
 * @param int    $project_id         Session post ID.
 * @param string $milestone_title    Phase title (may be empty).
 * @param string $milestone_row_id   Milestone row id (for filters).
 * @param int    $milestone_index    1-based row index for `Phase #n` when title is empty.
 * @return string
 */
function mankai_portal_build_milestone_invoice_post_title( $project_id, $milestone_title, $milestone_row_id = '', $milestone_index = 0 ) {
	$project_id       = absint( $project_id );
	$milestone_title  = trim( sanitize_text_field( (string) $milestone_title ) );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	$milestone_index  = max( 0, absint( $milestone_index ) );

	$code = $project_id ? sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_session_code', true ) ) : '';
	$pt   = $project_id ? get_the_title( $project_id ) : '';
	$pt   = sanitize_text_field( (string) $pt );

	if ( '' === $milestone_title ) {
		$milestone_title = $milestone_index > 0
			? sprintf(
				/* translators: %d: phase ordinal (1-based). */
				__( 'Phase #%d', 'mankai-crm' ),
				$milestone_index
			)
			: __( 'Phase', 'mankai-crm' );
	}

	if ( '' !== $pt ) {
		$prefix = $pt;
	} elseif ( '' !== $code ) {
		$prefix = $code;
	} elseif ( $project_id > 0 ) {
		$prefix = sprintf(
			/* translators: %d: session post ID. */
			__( 'Session #%d', 'mankai-crm' ),
			$project_id
		);
	} else {
		$prefix = __( 'Session', 'mankai-crm' );
	}

	$title = trim( $prefix . ' - ' . $milestone_title );

	/**
	 * Filter milestone invoice post_title at creation time.
	 *
	 * @param string $title              Computed title.
	 * @param int    $project_id         Session ID.
	 * @param string $milestone_title    Milestone title (possibly defaulted).
	 * @param string $milestone_row_id   Milestone row id.
	 * @param int    $milestone_index    1-based index passed in (0 if unknown).
	 */
	return (string) apply_filters( 'mankai_portal_milestone_invoice_post_title', $title, $project_id, $milestone_title, $milestone_row_id, $milestone_index );
}

/**
 * Whether a mankai_crm_invoice post can be used as the linked bill for a milestone (not trash / wrong type).
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_milestone_invoice_post_is_linkable( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! MANKAI_PORTAL_INVOICE_CPT ) {
		return false;
	}
	$p = get_post( $invoice_id );
	if ( ! ( $p instanceof WP_Post ) || MANKAI_PORTAL_INVOICE_CPT !== $p->post_type ) {
		return false;
	}
	if ( 'trash' === $p->post_status ) {
		return false;
	}
	return in_array( $p->post_status, array( 'publish', 'draft', 'pending', 'future', 'private', 'auto-draft' ), true );
}

/**
 * Recompute and store `post_title` from the current session + phase row (Session title - Phase title / Phase #n).
 *
 * @param int    $invoice_id       mankai_crm_invoice ID.
 * @param int    $project_id       Session post ID.
 * @param string $milestone_row_id Milestone row id.
 * @return bool True when title was checked (updated or already correct).
 */
function mankai_portal_milestone_invoice_refresh_post_title( $invoice_id, $project_id, $milestone_row_id ) {
	$invoice_id       = absint( $invoice_id );
	$project_id       = absint( $project_id );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	if ( $invoice_id < 1 || $project_id < 1 || '' === $milestone_row_id ) {
		return false;
	}
	$milestones      = mankai_portal_get_project_milestones( $project_id );
	$found_index     = 0;
	$milestone_index = 0;
	$ms_title        = '';
	foreach ( $milestones as $m ) {
		++$milestone_index;
		if ( ! is_array( $m ) ) {
			continue;
		}
		$mid = isset( $m['id'] ) ? sanitize_key( (string) $m['id'] ) : '';
		if ( $mid === $milestone_row_id ) {
			$found_index = $milestone_index;
			$ms_title    = isset( $m['title'] ) ? (string) $m['title'] : '';
			break;
		}
	}
	if ( $found_index < 1 ) {
		return false;
	}
	$new_title = mankai_portal_build_milestone_invoice_post_title( $project_id, $ms_title, $milestone_row_id, $found_index );
	$cur       = (string) get_post_field( 'post_title', $invoice_id, 'raw' );
	if ( $cur === $new_title ) {
		return true;
	}
	wp_update_post(
		array(
			'ID'         => $invoice_id,
			'post_title' => $new_title,
		)
	);
	return true;
}

/**
 * Find at most one milestone invoice for project + milestone row (any linkable status).
 *
 * @param int    $project_id       Session post ID.
 * @param string $milestone_row_id Milestone row id.
 * @return int 0 or invoice post ID.
 */
function mankai_portal_find_milestone_invoice_id_for_milestone_row( $project_id, $milestone_row_id ) {
	$project_id       = absint( $project_id );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	if ( $project_id < 1 || '' === $milestone_row_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return 0;
	}
	$ms_type_slug = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ? sanitize_key( (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE ) : 'project_milestone';
	$statuses     = array( 'publish', 'draft', 'pending', 'future', 'private', 'auto-draft' );
	$dup          = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'    => $statuses,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => 'mankai_invoice_source_project_id',
					'value' => (string) $project_id,
				),
				array(
					'key'   => 'mankai_invoice_milestone_id',
					'value' => $milestone_row_id,
				),
				array(
					'key'     => 'mankai_invoice_type',
					'value'   => $ms_type_slug,
					'compare' => '=',
				),
			),
		)
	);
	if ( ! empty( $dup ) ) {
		return (int) $dup[0];
	}
	$dup = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'    => $statuses,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => 'mankai_invoice_source_project_id',
					'value' => (string) $project_id,
				),
				array(
					'key'   => 'mankai_invoice_milestone_id',
					'value' => $milestone_row_id,
				),
			),
		)
	);
	return ! empty( $dup ) ? (int) $dup[0] : 0;
}

/**
 * All mankai_crm_invoice post IDs linked to a milestone via project + milestone meta (any invoice_type), linkable statuses only.
 *
 * @param int    $project_id       Session post ID.
 * @param string $milestone_row_id Milestone row id.
 * @return array<int, int> Sorted ascending by post ID.
 */
function mankai_portal_find_all_milestone_invoice_ids_for_milestone_row( $project_id, $milestone_row_id ) {
	$project_id       = absint( $project_id );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	if ( $project_id < 1 || '' === $milestone_row_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return array();
	}
	$statuses = array( 'publish', 'draft', 'pending', 'future', 'private', 'auto-draft' );
	$dup      = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'    => $statuses,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => 'mankai_invoice_source_project_id',
					'value' => (string) $project_id,
				),
				array(
					'key'   => 'mankai_invoice_milestone_id',
					'value' => $milestone_row_id,
				),
			),
		)
	);
	if ( empty( $dup ) ) {
		return array();
	}
	return array_map( 'absint', array_values( $dup ) );
}

/**
 * Ensure meta, type, category, title, and milestone row pointer match this project milestone (idempotent repair).
 *
 * @param int    $invoice_id       mankai_crm_invoice ID.
 * @param int    $project_id       Session post ID.
 * @param string $milestone_row_id Milestone row id.
 * @return array<string, mixed> Return shape for {@see mankai_portal_create_milestone_invoice_for_project()}.
 */
function mankai_portal_milestone_invoice_finalize_existing_link( $invoice_id, $project_id, $milestone_row_id ) {
	$invoice_id       = absint( $invoice_id );
	$project_id       = absint( $project_id );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	$ms_type_slug     = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ? (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE : 'project_milestone';
	$sk               = sanitize_key( $ms_type_slug );
	update_post_meta( $invoice_id, 'mankai_invoice_source_project_id', $project_id );
	update_post_meta( $invoice_id, 'mankai_invoice_milestone_id', $milestone_row_id );
	$cur_t = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true ) );
	if ( $cur_t !== $sk ) {
		update_post_meta( $invoice_id, 'mankai_invoice_type', $sk );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE' ) ) {
		update_post_meta( $invoice_id, 'mankai_invoice_account_category', MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE );
	}
	mankai_portal_milestone_invoice_refresh_post_title( $invoice_id, $project_id, $milestone_row_id );
	mankai_portal_project_link_milestone_to_invoice( $project_id, $milestone_row_id, $invoice_id );
	return array(
		'invoice_id' => $invoice_id,
		'created'    => false,
		'idempotent' => true,
	);
}

/**
 * Create (or return) a draft mankai_crm_invoice post for one session phase and link the milestone row.
 *
 * Idempotent: if the milestone already references a valid invoice, or an invoice already exists for the same
 * project + milestone meta pair, returns that invoice without creating another.
 *
 * @param int                  $project_id      Session post ID.
 * @param string               $milestone_row_id Milestone row `id` (sanitized key).
 * @param array<string, mixed> $args {
 *     Optional arguments.
 *
 *     @type bool $require_milestone_billing When true (default), the session must resolve to `milestones` billing mode.
 *     @type bool $publish                 When true, set status to publish after link (default false = leave draft).
 * }
 * @return array<string, mixed>|\WP_Error {
 *     @type int  $invoice_id  mankai_crm_invoice post ID.
 *     @type bool $created     True when a new post was inserted this call.
 *     @type bool $idempotent  True when an existing invoice was reused.
 * }
 */
function mankai_portal_create_milestone_invoice_for_project( $project_id, $milestone_row_id, array $args = array() ) {
	// Two saves at once (staff double-click, booking plus staff edit) both passed the "already has an
	// invoice?" checks before either inserted, so the client got two invoices for one phase. One
	// request at a time per phase; the next one in finds the invoice the first made and reuses it.
	$lock_key = 'milestone_invoice_' . absint( $project_id ) . '_' . sanitize_key( (string) $milestone_row_id );
	$tries    = 30;
	while ( ! mankai_portal_lock_acquire( $lock_key, 30 ) ) {
		if ( --$tries < 1 ) {
			return new WP_Error( 'busy', __( 'This phase invoice is being created right now. Please try again.', 'mankai-crm' ) );
		}
		usleep( 100000 );
	}
	$result = mankai_portal_create_milestone_invoice_unlocked( $project_id, $milestone_row_id, $args );
	mankai_portal_lock_release( $lock_key );
	return $result;
}

/**
 * The body of mankai_portal_create_milestone_invoice_for_project(), run while that phase's lock is held.
 *
 * @param int                  $project_id       Session post ID.
 * @param string               $milestone_row_id Milestone row `id`.
 * @param array<string, mixed> $args             See mankai_portal_create_milestone_invoice_for_project().
 * @return array<string, mixed>|\WP_Error
 */
function mankai_portal_create_milestone_invoice_unlocked( $project_id, $milestone_row_id, array $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size the unchanged body of mankai_portal_create_milestone_invoice_for_project(), renamed so the lock can wrap it.
	$project_id       = absint( $project_id );
	$milestone_row_id = sanitize_key( (string) $milestone_row_id );
	$require_ms_mode  = array_key_exists( 'require_milestone_billing', $args ) ? (bool) $args['require_milestone_billing'] : true;
	$do_publish       = ! empty( $args['publish'] );

	if ( $project_id < 1 || '' === $milestone_row_id ) {
		return new WP_Error( 'invalid', __( 'Invalid session or phase.', 'mankai-crm' ) );
	}
	$host_ok = mankai_portal_entity_is_milestone_billing_host( $project_id );
	if ( ! $host_ok ) {
		return new WP_Error( 'invalid', __( 'Invalid session or phase.', 'mankai-crm' ) );
	}
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return new WP_Error( 'unavailable', __( 'Invoice type is not registered.', 'mankai-crm' ) );
	}
	if ( $require_ms_mode && 'milestones' !== mankai_portal_project_get_billing_mode( $project_id ) ) {
		return new WP_Error( 'not_milestones', __( 'This session is not billed by phase.', 'mankai-crm' ) );
	}

	$milestones      = mankai_portal_get_project_milestones( $project_id );
	$found           = null;
	$found_index     = 0;
	$milestone_index = 0;
	foreach ( $milestones as $m ) {
		++$milestone_index;
		if ( ! is_array( $m ) ) {
			continue;
		}
		$mid = isset( $m['id'] ) ? sanitize_key( (string) $m['id'] ) : '';
		if ( $mid === $milestone_row_id ) {
			$found       = $m;
			$found_index = $milestone_index;
			break;
		}
	}
	if ( null === $found ) {
		return new WP_Error( 'no_milestone', __( 'Phase not found on this session.', 'mankai-crm' ) );
	}

	$ms_type_slug = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ? (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE : 'project_milestone';

	$existing_inv = isset( $found['invoice_id'] ) ? absint( $found['invoice_id'] ) : 0;
	if ( $existing_inv > 0 && mankai_portal_milestone_invoice_post_is_linkable( $existing_inv ) ) {
		$src     = absint( get_post_meta( $existing_inv, 'mankai_invoice_source_project_id', true ) );
		$ms_meta = sanitize_key( (string) get_post_meta( $existing_inv, 'mankai_invoice_milestone_id', true ) );
		if ( $src === $project_id && $ms_meta === $milestone_row_id ) {
			return mankai_portal_milestone_invoice_finalize_existing_link( $existing_inv, $project_id, $milestone_row_id );
		}
	}

	$dup_id = mankai_portal_find_milestone_invoice_id_for_milestone_row( $project_id, $milestone_row_id );
	if ( $dup_id > 0 && mankai_portal_milestone_invoice_post_is_linkable( $dup_id ) ) {
		return mankai_portal_milestone_invoice_finalize_existing_link( $dup_id, $project_id, $milestone_row_id );
	}

	$client_id = absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) );
	if ( $client_id < 1 ) {
		return new WP_Error( 'no_client', __( 'Session has no client assigned.', 'mankai-crm' ) );
	}

	$ms_title = isset( $found['title'] ) ? sanitize_text_field( (string) $found['title'] ) : '';

	$amount_f = 0.0;
	if ( isset( $found['amount'] ) ) {
		$amount_f = mankai_portal_to_float( (string) $found['amount'] );
	} elseif ( isset( $found['amount'] ) ) {
		$amount_f = (float) $found['amount'];
	}
	if ( $amount_f <= 0 ) {
		return new WP_Error( 'bad_amount', __( 'Milestone amount must be greater than zero.', 'mankai-crm' ) );
	}

	$currency = mankai_portal_get_currency( $project_id );
	$currency = mankai_portal_sanitize_currency_meta( (string) $currency );
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}

	$post_title = mankai_portal_build_milestone_invoice_post_title( $project_id, $ms_title, $milestone_row_id, $found_index );

	$race_id = mankai_portal_find_milestone_invoice_id_for_milestone_row( $project_id, $milestone_row_id );
	if ( $race_id > 0 && mankai_portal_milestone_invoice_post_is_linkable( $race_id ) ) {
		return mankai_portal_milestone_invoice_finalize_existing_link( $race_id, $project_id, $milestone_row_id );
	}

	$invoice_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_INVOICE_CPT,
			'post_status' => 'draft',
			'post_title'  => $post_title,
		),
		true
	);
	if ( is_wp_error( $invoice_id ) || ! $invoice_id ) {
		return new WP_Error( 'create_failed', __( 'Could not create invoice.', 'mankai-crm' ) );
	}

	$rollback = static function () use ( $invoice_id ) {
		wp_delete_post( $invoice_id, true );
	};

	update_post_meta( $invoice_id, 'mankai_client_user_id', $client_id );
	update_post_meta( $invoice_id, 'mankai_currency', $currency );
	update_post_meta( $invoice_id, 'mankai_payment_mode', 'pay_in_full' );
	update_post_meta( $invoice_id, 'mankai_deposit_percent', 0 );
	update_post_meta( $invoice_id, 'mankai_plan_months', 0 );
	update_post_meta( $invoice_id, 'mankai_finance_charge_percent', 0 );
	update_post_meta( $invoice_id, 'mankai_billing_start_date', '' );
	update_post_meta( $invoice_id, 'mankai_billing_due_day', 0 );

	$due_ymd = mankai_portal_milestone_invoice_compute_due_ymd();
	if ( '' !== $due_ymd && mankai_portal_parse_date_ymd( $due_ymd ) ) {
		update_post_meta( $invoice_id, 'mankai_next_due_date_override', $due_ymd );
	} else {
		delete_post_meta( $invoice_id, 'mankai_next_due_date_override' );
	}

	update_post_meta( $invoice_id, 'mankai_invoice_source_project_id', $project_id );
	update_post_meta( $invoice_id, 'mankai_invoice_milestone_id', $milestone_row_id );
	update_post_meta( $invoice_id, 'mankai_invoice_type', sanitize_key( $ms_type_slug ) );

	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE' ) ) {
		update_post_meta( $invoice_id, 'mankai_invoice_account_category', MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_PROJECT_MILESTONE );
	}
	update_post_meta( $invoice_id, 'mankai_invoice_status', 'open' );

	// Phase invoices start with tax off. They used to copy the client project's tax flag,
	// which sessions never carry, so this keeps what every session phase invoice got.
	$tax_key = defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled';
	update_post_meta( $invoice_id, $tax_key, 0 );

	mankai_portal_set_tax_recalculation( $invoice_id, 0 );

	$line_id = 'ms_' . $milestone_row_id;
	if ( strlen( $line_id ) > 64 ) {
		$line_id = sanitize_key( substr( $line_id, 0, 64 ) );
	}

	$line_label = '' !== $ms_title ? $ms_title : ( $found_index > 0
		? sprintf(
			/* translators: %d: phase ordinal (1-based). */
			__( 'Phase #%d', 'mankai-crm' ),
			$found_index
		)
		: __( 'Phase', 'mankai-crm' ) );

	$ms_desc = '';
	if ( isset( $found['description'] ) ) {
		$ms_desc = mankai_portal_project_milestone_sanitize_description( $found['description'] );
		if ( strlen( $ms_desc ) > 4000 ) {
			$ms_desc = substr( $ms_desc, 0, 4000 );
		}
	}

	$row0 = array(
		'id'      => $line_id,
		'label'   => $line_label,
		'amount'  => $amount_f,
		'source'  => 'milestone',
		'taxable' => 1,
	);
	if ( '' !== $ms_desc ) {
		$row0['note'] = $ms_desc;
	}
	$rows_raw = array( $row0 );
	$norm     = mankai_portal_normalize_invoice_line_items_list( $rows_raw );
	if ( empty( $norm ) ) {
		$rollback();
		return new WP_Error( 'bad_amount', __( 'Milestone amount must be greater than zero.', 'mankai-crm' ) );
	}
	update_post_meta( $invoice_id, 'mankai_invoice_line_items', $norm );

	$sum = 0.0;
	foreach ( (array) $norm as $r ) {
		$sum += isset( $r['amount'] ) ? (float) $r['amount'] : 0.0;
	}
	$sum = mankai_portal_round_money( $sum );
	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		update_post_meta( $invoice_id, 'mankai_total_amount', mankai_portal_sanitize_decimal( (string) $sum ) );
	} else {
		update_post_meta( $invoice_id, 'mankai_total_amount', (string) $sum );
	}

	// The rate lock, and tax on at the session's rate for a plan that carries it (shared/phase-tax.php).
	mankai_portal_phase_invoice_set_tax( $project_id, $invoice_id );

	if ( ! mankai_portal_project_link_milestone_to_invoice( $project_id, $milestone_row_id, $invoice_id ) ) {
		$rollback();
		return new WP_Error( 'link_failed', __( 'Could not link invoice to milestone.', 'mankai-crm' ) );
	}

	if ( $do_publish ) {
		wp_update_post(
			array(
				'ID'          => $invoice_id,
				'post_status' => 'publish',
			)
		);
	}

	mankai_portal_invalidate_ledger_cache( $invoice_id );
	mankai_portal_invalidate_ledger_cache( $project_id );

	if ( $do_publish && null !== mankai_portal_get_billable_total_snapshot( $invoice_id ) ) {
		mankai_portal_lock_entity_billable_total( $invoice_id, true );
	}

	mankai_portal_maybe_log_invoice_tax_inconsistency_after_save( $invoice_id );

	do_action( 'mankai_portal_milestone_invoice_created', $invoice_id, $project_id, $milestone_row_id, $args );

	return array(
		'invoice_id' => $invoice_id,
		'created'    => true,
		'idempotent' => false,
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	/**
	 * Create a draft milestone invoice: `wp cp-portal milestone-invoice create <project_id> <milestone_row_id> [--force]`
	 */
	$mankai_portal_cli_milestone_invoice_create = static function ( $args, $assoc_args ) {
		if ( count( $args ) < 2 ) {
			WP_CLI::error( 'Usage: wp cp-portal milestone-invoice create <project_id> <milestone_row_id> [--force]' );
		}
		$project_id = absint( $args[0] );
		$ms_id      = sanitize_key( (string) $args[1] );
		$force      = ! empty( $assoc_args['force'] );
		$r = mankai_portal_create_milestone_invoice_for_project(
			$project_id,
			$ms_id,
			array(
				'require_milestone_billing' => ! $force,
			)
		);
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		WP_CLI::success(
			sprintf(
				'Invoice #%d %s',
				(int) $r['invoice_id'],
				! empty( $r['idempotent'] ) ? '(existing, idempotent)' : '(new draft)'
			)
		);
	};

	WP_CLI::add_command( 'cp-portal milestone-invoice create', $mankai_portal_cli_milestone_invoice_create );

	/**
	 * Verify billing rollups for one project: `wp cp-portal milestone-billing verify --project-id=<id>`
	 */
	WP_CLI::add_command(
		'cp-portal milestone-billing verify',
		static function ( $args, $assoc_args ) {
			$pid = isset( $assoc_args['project-id'] ) ? absint( $assoc_args['project-id'] ) : 0;
			if ( $pid < 1 ) {
				WP_CLI::error( 'Usage: wp cp-portal milestone-billing verify --project-id=<id>' );
			}
			$mode = mankai_portal_project_get_billing_mode( $pid );
			if ( null === $mode ) {
				WP_CLI::error( 'Not a session post.' );
			}
			WP_CLI::log( 'Billing mode: ' . $mode );
			if ( 'milestones' === $mode ) {
				$rollup = mankai_portal_project_milestone_financial_rollup( $pid );
				WP_CLI::log( 'Contract total (sum milestone amounts): ' . wp_json_encode( $rollup['contract_total'] ) );
				WP_CLI::log( 'get_billable_total_amount(project): ' . wp_json_encode( mankai_portal_get_billable_total_amount( $pid ) ) );
				WP_CLI::log( 'calc_remaining(project): ' . wp_json_encode( mankai_portal_calc_remaining( $pid ) ) );
				WP_CLI::log( 'Linked milestone invoice IDs: ' . implode( ',', array_map( 'strval', $rollup['invoice_ids'] ) ) );
				if ( ! empty( $rollup['invoice_ids'][0] ) ) {
					$sid = absint( $rollup['invoice_ids'][0] );
					WP_CLI::log(
						'Sample linked invoice #' . (string) $sid . ' meta: invoice_type='
						. (string) get_post_meta( $sid, 'mankai_invoice_type', true )
						. ' mankai_invoice_account_category=' . (string) get_post_meta( $sid, 'mankai_invoice_account_category', true )
					);
				}
				$pay = mankai_portal_get_ledger_summary( $pid );
				WP_CLI::log( 'paid_to_date (project rollup): ' . wp_json_encode( $pay['paid_to_date'] ?? 0 ) );
				$n_non_ms = mankai_portal_project_count_non_milestone_invoices_linked_to_project( $pid );
				WP_CLI::log( 'Non-milestone mankai_crm_invoice with mankai_invoice_source_project_id = project (expect 0 for clean milestone ownership): ' . (string) $n_non_ms );
				if ( ! empty( $assoc_args['assert-no-non-milestone-invoices'] ) && $n_non_ms > 0 ) {
					WP_CLI::error( 'Expected 0 non-milestone mankai_crm_invoice linked to this milestone project.' );
				}
				$ms_rows  = mankai_portal_get_project_milestones( $pid );
				$checked  = 0;
				$dup_rows = 0;
				foreach ( $ms_rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$mid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
					if ( '' === $mid ) {
						continue;
					}
					++$checked;
					$ids = mankai_portal_find_all_milestone_invoice_ids_for_milestone_row( $pid, $mid );
					$n   = count( $ids );
					if ( $n > 1 ) {
						++$dup_rows;
						WP_CLI::warning(
							'Milestone row ' . $mid . ' has ' . (string) $n . ' invoices with mankai_invoice_source_project_id + mankai_invoice_milestone_id: '
							. implode( ',', array_map( 'strval', $ids ) )
						);
					}
				}
				WP_CLI::log( 'Per-milestone invoice meta check: ' . (string) $checked . ' milestone row(s) with id; duplicate rows: ' . (string) $dup_rows );
				if ( ! empty( $assoc_args['assert-one-invoice-per-milestone'] ) && $dup_rows > 0 ) {
					WP_CLI::error( 'Expected at most one linkable invoice per milestone row (see warnings above).' );
				}
			} else {
				WP_CLI::log( 'get_billable_total_amount(project): ' . wp_json_encode( mankai_portal_get_billable_total_amount( $pid ) ) );
				WP_CLI::log( 'calc_remaining(project): ' . wp_json_encode( mankai_portal_calc_remaining( $pid ) ) );
			}
			WP_CLI::success( 'Verification output complete.' );
		},
		array(
			'shortdesc' => 'Print milestone vs pay-in-full rollup diagnostics for one project. Flags: --assert-no-non-milestone-invoices, --assert-one-invoice-per-milestone (milestone mode; fails when multiple invoices share the same milestone meta).',
		)
	);
}
