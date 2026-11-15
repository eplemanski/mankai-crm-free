<?php
/**
 * Session phases (stored as milestones): read, sanitize, and link to their phase invoices.
 *
 * Stored meta key: mankai_project_milestones (the name is frozen; sessions use it).
 * Each milestone is a whitelisted object: id, title, description (optional), amount, work_complete, invoice_id, sort, status (derived).
 * Unknown keys on input are discarded. Invalid rows are skipped; valid rows are kept.
 * **Invalid top-level input (not an array, bad JSON, etc.) returns an empty array** - never WP_Error.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_PROJECT_MILESTONES_MAX' ) ) {
	define( 'MANKAI_PORTAL_PROJECT_MILESTONES_MAX', 30 );
}

// Sales tax on a phase plan: the rate a new plan keeps and what each phase owes.
require_once __DIR__ . '/phase-tax.php';

/**
 * Milestone status slugs that may appear in UI (all system-derived except legacy reads).
 *
 * @return string[]
 */

/**
 * Whether the milestone row is marked work-complete (delivery), independent of invoice state.
 *
 * @param array<string, mixed> $row Milestone row.
 * @return bool
 */
function mankai_portal_project_milestone_row_is_work_complete( array $row ) {
	return ! empty( $row['work_complete'] ) && ( '1' === (string) $row['work_complete'] || true === $row['work_complete'] || 1 === $row['work_complete'] );
}

/**
 * System-derived milestone status from invoice linkage, payment state, and optional work completion.
 *
 * Priority: paid invoice → paid; open invoice with balance → invoiced; else if work marked complete → completed; else not_invoiced.
 *
 * @param array<string, mixed> $row Milestone row (id, amount, invoice_id, work_complete, …).
 * @return string
 */
function mankai_portal_project_milestone_row_derived_status( array $row ) {
	$wc  = mankai_portal_project_milestone_row_is_work_complete( $row );
	$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
	if ( $iid > 0 && function_exists( 'get_post' ) ) {
		$inv = get_post( $iid );
		if ( $inv instanceof WP_Post && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $inv->post_type && 'trash' !== $inv->post_status ) {
			$inv_st = strtolower( (string) mankai_portal_get_project_status( $iid ) );
			if ( in_array( $inv_st, array( 'canceled', 'cancelled' ), true ) ) {
				// Treat as no active billable invoice for this milestone.
			} elseif ( 'paid' === $inv_st ) {
				return 'paid';
			} else {
				$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
				$rem = (float) mankai_portal_calc_remaining( $iid );
				if ( $rem <= $tol ) {
					return 'paid';
				}
				return 'invoiced';
			}
		}
	}
	if ( $wc ) {
		return 'completed';
	}
	return 'not_invoiced';
}

/**
 * Sanitize decimal-ish amount for a milestone (uses mankai_portal_sanitize_decimal when available).
 *
 * @param mixed $val Raw amount.
 * @return string Sanitized decimal string (may be empty before coercion to non-negative).
 */
function mankai_portal_project_milestone_sanitize_amount( $val ) {
	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		return mankai_portal_sanitize_decimal( $val );
	}
	$val = is_scalar( $val ) ? (string) $val : '';
	return (string) preg_replace( '/[^0-9\.\-]/', '', $val );
}

/**
 * Optional milestone description (invoice supporting text); plain text, bounded length.
 *
 * @param mixed $val Raw description.
 * @return string
 */
function mankai_portal_project_milestone_sanitize_description( $val ) {
	$s = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $val ) : trim( wp_strip_all_tags( (string) $val ) );
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $s, 'UTF-8' ) > 4000 ) {
			return mb_substr( $s, 0, 4000, 'UTF-8' );
		}
		return $s;
	}
	if ( strlen( $s ) > 4000 ) {
		return substr( $s, 0, 4000 );
	}
	return $s;
}

/**
 * Normalize raw milestone list input to a safe array of milestone structs.
 *
 * @param mixed $raw Post meta value: array, JSON string, or serialized-like string.
 * @param bool  $from_storage When true, interpret legacy stored rows (e.g. status=completed → work_complete). When false (admin POST), work_complete is never taken from legacy status (merge restores flags).
 * @return array<int, array<string, mixed>> List of milestones (empty if nothing valid).
 */
function mankai_portal_sanitize_project_milestones( $raw, $from_storage = false ) {
	$from_storage = (bool) $from_storage;
	$parsed       = mankai_portal_project_milestones_parse_raw( $raw );
	if ( null === $parsed ) {
		return array();
	}

	$seen_ids = array();
	$out      = array();
	$max      = (int) MANKAI_PORTAL_PROJECT_MILESTONES_MAX;
	if ( $max < 1 ) {
		$max = 30;
	}

	foreach ( $parsed as $row ) {
		if ( count( $out ) >= $max ) {
			break;
		}
		if ( ! is_array( $row ) ) {
			continue;
		}

		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		if ( strlen( $id ) > 64 ) {
			continue;
		}
		if ( '' === $id ) {
			do {
				$gen = 'ms_' . ( function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false, false ) : bin2hex( random_bytes( 6 ) ) );
				$id  = sanitize_key( $gen );
			} while ( '' === $id || isset( $seen_ids[ $id ] ) );
		} elseif ( isset( $seen_ids[ $id ] ) ) {
			continue;
		}

		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title ) {
			continue;
		}

		$description = mankai_portal_project_milestone_sanitize_description( $row['description'] ?? '' );

		$amount_raw = mankai_portal_project_milestone_sanitize_amount( $row['amount'] ?? '0' );
		$amount_f   = mankai_portal_to_float( $amount_raw );
		if ( $amount_f < 0 ) {
			$amount_f = 0.0;
		}
		$rounded = mankai_portal_round_money( $amount_f );
		$amount  = number_format( (float) $rounded, 2, '.', '' );

		$invoice_id = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;

		$sort = isset( $row['sort'] ) ? absint( $row['sort'] ) : 0;

		$work_complete = false;
		if ( isset( $row['work_complete'] ) && ( '1' === (string) $row['work_complete'] || true === $row['work_complete'] || 1 === $row['work_complete'] ) ) {
			$work_complete = true;
		} elseif ( $from_storage && ! array_key_exists( 'work_complete', $row ) && isset( $row['status'] ) && 'completed' === sanitize_key( (string) $row['status'] ) ) {
			$work_complete = true;
		}

		$seen_ids[ $id ] = true;
		$built           = array(
			'id'            => $id,
			'title'         => $title,
			'description'   => $description,
			'amount'        => $amount,
			'work_complete' => $work_complete ? '1' : '0',
			'invoice_id'    => $invoice_id,
			'sort'          => $sort,
		);
		$built['status'] = mankai_portal_project_milestone_row_derived_status( $built );
		$out[]           = $built;
	}

	usort(
		$out,
		static function ( $a, $b ) {
			$sa = isset( $a['sort'] ) ? (int) $a['sort'] : 0;
			$sb = isset( $b['sort'] ) ? (int) $b['sort'] : 0;
			if ( $sa !== $sb ) {
				return $sa <=> $sb;
			}
			return strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
		}
	);

	return $out;
}

/**
 * Parse raw meta into a list of row arrays (internal).
 *
 * @param mixed $raw Raw value.
 * @return array<int, array>|null Null if top-level input is unusable.
 */
function mankai_portal_project_milestones_parse_raw( $raw ) {
	if ( null === $raw || false === $raw || '' === $raw ) {
		return array();
	}

	if ( is_string( $raw ) ) {
		$trim = trim( $raw );
		if ( '' === $trim ) {
			return array();
		}
		$decoded = json_decode( $trim, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			if ( function_exists( 'is_serialized' ) && is_serialized( $trim ) ) {
				// Never build objects from text that came in on a form (PHP object injection); arrays only.
				$un = unserialize( $trim, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- classes are disallowed, see above.
				if ( is_array( $un ) ) {
					$raw = $un;
				} else {
					return null;
				}
			} else {
				return null;
			}
		} else {
			$raw = $decoded;
		}
	}

	if ( ! is_array( $raw ) ) {
		return null;
	}

	// Single milestone stored as one associative object (no numeric "0" key).
	if ( array_key_exists( 'id', $raw ) && ! array_key_exists( 0, $raw ) ) {
		$raw = array( $raw );
	}

	$list = array();
	foreach ( $raw as $item ) {
		$list[] = $item;
	}

	return $list;
}

/**
 * After sanitizing posted milestones, restore per-row work_complete from previously stored meta (admin cannot set it via form).
 *
 * @param int                              $project_id Project post ID.
 * @param array<int, array<string, mixed>> $milestones Rows from {@see mankai_portal_sanitize_project_milestones()} with $from_storage false.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_project_milestones_merge_work_complete_from_previous( $project_id, array $milestones ) {
	$project_id = absint( $project_id );
	$raw_prev   = $project_id ? get_post_meta( $project_id, 'mankai_project_milestones', true ) : false;
	$prev_parse = ( false !== $raw_prev && '' !== $raw_prev && null !== $raw_prev ) ? mankai_portal_project_milestones_parse_raw( $raw_prev ) : null;
	$prev_by_id = array();
	if ( is_array( $prev_parse ) ) {
		foreach ( $prev_parse as $pr ) {
			if ( ! is_array( $pr ) ) {
				continue;
			}
			$mid = isset( $pr['id'] ) ? sanitize_key( (string) $pr['id'] ) : '';
			if ( '' === $mid ) {
				continue;
			}
			$wc = false;
			if ( isset( $pr['work_complete'] ) && '1' === (string) $pr['work_complete'] ) {
				$wc = true;
			} elseif ( ! array_key_exists( 'work_complete', $pr ) && isset( $pr['status'] ) && 'completed' === sanitize_key( (string) $pr['status'] ) ) {
				$wc = true;
			}
			$prev_by_id[ $mid ] = $wc ? '1' : '0';
		}
	}
	$out = array();
	foreach ( $milestones as $row ) {
		if ( ! is_array( $row ) ) {
			$out[] = $row;
			continue;
		}
		$mid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		if ( '' !== $mid && isset( $prev_by_id[ $mid ] ) ) {
			$row['work_complete'] = $prev_by_id[ $mid ];
		} else {
			$row['work_complete'] = '0';
		}
		$row['status'] = mankai_portal_project_milestone_row_derived_status( $row );
		$out[]         = $row;
	}
	return $out;
}

/**
 * Sanitize and write mankai_project_milestones (or delete when empty). Session saves call it
 * through {@see mankai_portal_persist_session_milestone_billing_from_raw()}.
 *
 * @param int   $project_id Session post ID.
 * @param mixed $raw        Raw list (array, JSON string, etc.).
 * @return void
 */
function mankai_portal_project_persist_milestones_meta( $project_id, $raw ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return;
	}
	$clean = mankai_portal_sanitize_project_milestones( $raw, true );
	if ( empty( $clean ) ) {
		delete_post_meta( $project_id, 'mankai_project_milestones' );
		return;
	}
	// A plan set up for the first time keeps the session's sales tax rate (shared/phase-tax.php).
	mankai_portal_phase_plan_keep_tax_rate( $project_id );
	update_post_meta( $project_id, 'mankai_project_milestones', $clean );
}

/**
 * Get sanitized phases (milestones) for a session post.
 *
 * @param int $project_id Session post ID.
 * @return array<int, array<string, mixed>> Empty if not a session or no valid milestones.
 */
function mankai_portal_get_project_milestones( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array();
	}

	if ( ! mankai_portal_entity_is_milestone_billing_host( $project_id ) ) {
		return array();
	}

	$raw = get_post_meta( $project_id, 'mankai_project_milestones', true );

	return mankai_portal_sanitize_project_milestones( $raw, true );
}

/**
 * After creating a standalone invoice for a milestone, persist invoice_id on that milestone row (status is derived).
 *
 * @param int    $project_id   Project post ID.
 * @param string $milestone_id Milestone row id (sanitized key).
 * @param int    $invoice_id   New mankai_crm_invoice post ID.
 * @return bool True if the milestone row was found and meta was updated.
 */
function mankai_portal_project_link_milestone_to_invoice( $project_id, $milestone_id, $invoice_id ) {
	$project_id   = absint( $project_id );
	$invoice_id   = absint( $invoice_id );
	$milestone_id = sanitize_key( (string) $milestone_id );
	if ( ! $project_id || ! $invoice_id || '' === $milestone_id ) {
		return false;
	}
	$list = mankai_portal_get_project_milestones( $project_id );
	if ( empty( $list ) ) {
		return false;
	}
	$changed = false;
	$out     = array();
	foreach ( $list as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$mid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		if ( $mid === $milestone_id ) {
			$row['invoice_id'] = $invoice_id;
			$changed           = true;
		}
		$out[] = $row;
	}
	if ( ! $changed ) {
		return false;
	}
	mankai_portal_project_persist_milestones_meta( $project_id, $out );
	return true;
}

/**
 * Clear milestone invoice_id when the invoice post is missing, trashed, or not an invoice (mankai_crm_invoice).
 * Does not touch ledger or payments - only project milestone meta.
 *
 * @param int $project_id Project post ID.
 * @return int Number of milestone rows updated.
 */
function mankai_portal_project_repair_stale_milestone_invoice_ids( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id < 1 ) {
		return 0;
	}

	if ( ! mankai_portal_entity_is_milestone_billing_host( $project_id ) ) {
		return 0;
	}

	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || '' === MANKAI_PORTAL_INVOICE_CPT ) {
		return 0;
	}

	$raw  = get_post_meta( $project_id, 'mankai_project_milestones', true );
	$list = mankai_portal_sanitize_project_milestones( $raw, true );
	if ( empty( $list ) ) {
		return 0;
	}

	$cpt   = MANKAI_PORTAL_INVOICE_CPT;
	$fixed = 0;
	$out   = array();

	foreach ( $list as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		if ( $iid > 0 ) {
			$inv = get_post( $iid );
			$bad = ! ( $inv instanceof WP_Post ) || $cpt !== $inv->post_type || 'trash' === $inv->post_status;
			if ( $bad ) {
				$row['invoice_id'] = 0;
				++$fixed;
			}
		}

		$out[] = $row;
	}

	if ( $fixed > 0 ) {
		mankai_portal_project_persist_milestones_meta( $project_id, $out );
	}

	return $fixed;
}

/**
 * Sum of positive line amounts on an invoice (normalized subtotal), for milestone sync.
 *
 * @param int $invoice_id mankai_crm_invoice post ID.
 * @return float Rounded money.
 */
function mankai_portal_invoice_milestone_line_subtotal_sum( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 ) {
		return 0.0;
	}
	$norm = mankai_portal_normalize_invoice_line_items_list( mankai_portal_get_raw_invoice_line_items_array( $invoice_id ) );
	$sum  = 0.0;
	foreach ( (array) $norm as $r ) {
		$sum += isset( $r['amount'] ) ? (float) $r['amount'] : 0.0;
	}
	return mankai_portal_round_money( $sum );
}

/**
 * After invoice line items change: copy subtotal onto the linked project milestone `amount`.
 *
 * @param int $invoice_id mankai_crm_invoice post ID.
 * @return bool True when milestone meta was updated.
 */
function mankai_portal_sync_project_milestone_amount_from_milestone_invoice( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 ) {
		return false;
	}

	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return false;
	}

	$milestone_id = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_milestone_id', true ) );
	$project_id   = absint( get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true ) );
	if ( $project_id < 1 || '' === $milestone_id ) {
		return false;
	}

	if ( 'milestones' !== mankai_portal_project_get_billing_mode( $project_id ) ) {
		return false;
	}

	$sum        = mankai_portal_invoice_milestone_line_subtotal_sum( $invoice_id );
	$amount_str = number_format( (float) $sum, 2, '.', '' );

	$list = mankai_portal_get_project_milestones( $project_id );
	if ( empty( $list ) ) {
		return false;
	}

	$found = false;
	$out   = array();
	foreach ( $list as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$mid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		if ( $mid === $milestone_id && $iid === $invoice_id ) {
			$row['amount'] = $amount_str;
			$found         = true;
		}
		$out[] = $row;
	}

	if ( ! $found ) {
		return false;
	}

	mankai_portal_project_persist_milestones_meta( $project_id, $out );
	mankai_portal_invalidate_ledger_cache( $project_id );

	return true;
}

/**
 * Fires after {@see mankai_portal_save_invoice_line_items_array()}: sync linked milestone row amounts.
 *
 * @param int   $post_id Post ID.
 * @param array $rows    Stored rows (unused; invoice meta is canonical).
 * @return void
 */
function mankai_portal_maybe_sync_milestone_amount_on_invoice_line_items_saved( $post_id, $rows ) {
	unset( $rows );
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $post_id ) ) {
		return;
	}
	mankai_portal_sync_project_milestone_amount_from_milestone_invoice( $post_id );
}

add_action( 'mankai_portal_invoice_line_items_saved', 'mankai_portal_maybe_sync_milestone_amount_on_invoice_line_items_saved', 10, 2 );

/*
 * ---------------------------------------------------------------------------
 * Moved verbatim out of src/features/projects/ in Phase 08 so that nothing
 * outside that folder depends on it. Names are unchanged; every caller
 * resolves here without an edit.
 * ---------------------------------------------------------------------------
 */

/**
 * Milestone billing: whether any linked milestone invoice is overdue (admin/invoice hub billing bucket).
 *
 * Uses the same classification as the admin project milestone banner and
 * {@see mankai_portal_admin_invoice_account_billing_bucket()}. Returns false when no milestone invoice is
 * linked or none are overdue - callers should not render a warning solely to fill space.
 *
 * @param int $project_id Project post ID.
 * @return bool
 */
function mankai_portal_project_milestone_has_any_overdue_invoice( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id < 1 || ! mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return false;
	}

	foreach ( (array) mankai_portal_get_project_milestones( $project_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		if ( $iid < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $iid ) ) {
			continue;
		}
		if ( 'overdue' === mankai_portal_admin_invoice_account_billing_bucket( $iid ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Count mankai_crm_invoice linked to a session via {@see mankai_invoice_source_project_id} that are **not** milestone-type.
 *
 * Used to assert phase-billed sessions do not carry a separate umbrella invoice; phase bills use
 * {@see MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE}. Legacy rows are not deleted - this is for verification only.
 *
 * @param int $project_id Session post ID.
 * @return int
 */
function mankai_portal_project_count_non_milestone_invoices_linked_to_project( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return 0;
	}

	$ms_slug = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ? sanitize_key( (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE ) : 'project_milestone';

	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the milestone count must see every invoice whatever other plugins filter.
			'update_post_meta_cache' => true,
			'meta_query'             => array(
				array(
					'key'   => 'mankai_invoice_source_project_id',
					'value' => (string) $project_id,
				),
			),
		)
	);

	$n = 0;
	foreach ( (array) $q->posts as $iid ) {
		$iid = absint( $iid );
		if ( $iid < 1 ) {
			continue;
		}
		$t = sanitize_key( (string) get_post_meta( $iid, 'mankai_invoice_type', true ) );
		if ( $t === $ms_slug ) {
			continue;
		}
		++$n;
	}

	return $n;
}

/**
 * Invoice status for milestone card pill (linked mankai_crm_invoice post).
 *
 * @param int $invoice_id Invoice post ID or 0.
 * @return array{slug:string,label:string} slug is internal state; use {@see mankai_portal_admin_milestone_invoice_status_css_slug()} for `cp-admin-status--*`.
 */
function mankai_portal_admin_milestone_invoice_pill_data( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	$default    = array(
		'slug'  => 'not_invoiced',
		'label' => __( 'Not invoiced', 'mankai-crm' ),
	);
	if ( $invoice_id < 1 ) {
		return $default;
	}
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return $default;
	}
	mankai_portal_sync_cp_invoice_status_from_ledger( $invoice_id );
	$st = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) );
	if ( in_array( $st, array( 'canceled', 'cancelled' ), true ) ) {
		return array(
			'slug'  => 'canceled',
			'label' => __( 'Canceled', 'mankai-crm' ),
		);
	}
	if ( '' === $st ) {
		$st = mankai_portal_compute_invoice_billing_status( $invoice_id );
	}
	$map = array(
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'open'    => __( 'Sent', 'mankai-crm' ),
		'partial' => __( 'Partial', 'mankai-crm' ),
		'paid'    => __( 'Paid', 'mankai-crm' ),
		'overdue' => __( 'Overdue', 'mankai-crm' ),
	);
	if ( isset( $map[ $st ] ) ) {
		return array(
			'slug'  => $st,
			'label' => $map[ $st ],
		);
	}
	return array(
		'slug'  => 'open',
		'label' => __( 'Sent', 'mankai-crm' ),
	);
}

/**
 * Map internal milestone invoice state slug to a global status pill modifier (admin.css `.cp-admin-status--{slug}`).
 *
 * @param string $internal_slug not_invoiced|draft|open|partial|paid|overdue|canceled|cancelled.
 * @return string Sanitized slug for `cp-admin-status--*`.
 */
function mankai_portal_admin_milestone_invoice_status_css_slug( $internal_slug ) {
	$internal_slug = sanitize_key( (string) $internal_slug );
	$map           = array(
		'not_invoiced' => 'muted',
		'draft'        => 'draft',
		'open'         => 'sent',
		'partial'      => 'pending',
		'paid'         => 'paid',
		'overdue'      => 'overdue',
		'canceled'     => 'canceled',
		'cancelled'    => 'canceled',
	);
	if ( isset( $map[ $internal_slug ] ) ) {
		return $map[ $internal_slug ];
	}
	return 'muted';
}
