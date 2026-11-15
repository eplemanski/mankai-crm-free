<?php
/**
 * Desktop-only omnibar: global search (AJAX) + aggregated “+ New” actions.
 *
 * @package MankaiCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/command-modules.php';

/**
 * Register AJAX handlers for portal global search.
 */
function mankai_admin_portal_omnibar_register_ajax() {
	add_action( 'wp_ajax_mankai_portal_global_search', 'mankai_portal_ajax_global_search' );
}

/**
 * Plain-text post title for palette rows (decode en-dashes etc.).
 *
 * @param WP_Post|int $post Post or ID.
 * @return string
 */
function mankai_portal_search_plain_title( $post ) {
	return html_entity_decode( wp_strip_all_tags( (string) get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * AJAX: search clients, sessions, invoices, payments, expenses, attachments (documents).
 */
function mankai_portal_ajax_global_search() {
	check_ajax_referer( 'mankai_portal_global_search', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}

	$q            = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
	$empty_groups = array(
		'clients'    => array(),
		'financials' => array(),
		'sessions'   => array(),
		'documents'  => array(),
	);
	if ( strlen( $q ) < 2 ) {
		wp_send_json_success( array( 'groups' => $empty_groups ) );
	}

	$groups = $empty_groups;

	$mods     = function_exists( 'mankai_shell_command_work_modules' ) ? mankai_shell_command_work_modules() : array();
	$is_photo = ! empty( $mods['sessions'] );

	global $wpdb;
	$q_like = $wpdb->esc_like( $q );

	// Clients (WP users).
	$uq = new WP_User_Query(
		array(
			'number'         => 6,
			/* esc_attr() is for HTML; it breaks queries (e.g. &). $q is already sanitize_text_field. */
			'search'         => '*' . $q_like . '*',
			'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
			'orderby'        => 'display_name',
			'order'          => 'ASC',
		)
	);
	foreach ( $uq->get_results() as $u ) {
		if ( ! $u instanceof WP_User ) {
			continue;
		}
		$uid = (int) $u->ID;
		if ( $uid <= 0 ) {
			continue;
		}
		$url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users', array( 'cp_user_id' => $uid ) ) : '';
		if ( ! $url ) {
			continue;
		}
		$groups['clients'][] = array(
			'title'    => $u->display_name ? $u->display_name : $u->user_login,
			'subtitle' => $u->user_email,
			'url'      => $url,
			'kind'     => 'client',
		);
	}

	// Sessions.
	if ( ! empty( $mods['sessions'] ) && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && post_type_exists( MANKAI_PORTAL_SESSION_CPT ) ) {
		$sq = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_SESSION_CPT,
				'post_status'            => 'publish',
				's'                      => $q,
				'posts_per_page'         => 6,
				'no_found_rows'          => true,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the CRM search must find the studio's own records whatever other plugins filter.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $sq->posts as $p ) {
			if ( ! $p instanceof WP_Post ) {
				continue;
			}
			$sid = (int) $p->ID;
			$url = function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $sid ) )
				: '';
			if ( ! $url ) {
				continue;
			}
			$groups['sessions'][] = array(
				'title'    => mankai_portal_search_plain_title( $p ),
				'subtitle' => __( 'Session', 'mankai-crm' ),
				'url'      => $url,
				'kind'     => 'session',
			);
		}
	}

	// Standalone invoices (mankai_crm_invoice CPT).
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) && function_exists( 'mankai_admin_portal_url' ) ) {
		$iq = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_INVOICE_CPT,
				'post_status'            => 'publish',
				's'                      => $q,
				'posts_per_page'         => 6,
				'no_found_rows'          => true,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the CRM search must find the studio's own records whatever other plugins filter.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $iq->posts as $p ) {
			if ( ! $p instanceof WP_Post ) {
				continue;
			}
			$iid                    = (int) $p->ID;
			$url                    = mankai_admin_portal_url( 'invoices', array( 'cp_invoice_id' => (string) $iid ) );
			$groups['financials'][] = array(
				'title'    => mankai_portal_search_plain_title( $p ),
				'subtitle' => __( 'Invoice', 'mankai-crm' ),
				'url'      => $url,
				'kind'     => 'invoice',
			);
		}
	}

	// Payments.
	if ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && post_type_exists( MANKAI_PORTAL_PAYMENT_CPT ) ) {
		$pay_q = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'            => 'publish',
				's'                      => $q,
				'posts_per_page'         => 6,
				'no_found_rows'          => true,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the CRM search must find the studio's own records whatever other plugins filter.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $pay_q->posts as $p ) {
			if ( ! $p instanceof WP_Post ) {
				continue;
			}
			$pay_title = mankai_portal_search_plain_title( $p );
			$url       = function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'payment-records', array( 'cp_pr_search' => $pay_title ) )
				: '';
			if ( ! $url ) {
				continue;
			}
			$groups['financials'][] = array(
				'title'    => $pay_title,
				'subtitle' => __( 'Payment', 'mankai-crm' ),
				'url'      => $url,
				'kind'     => 'payment',
			);
		}
	}

	// Expenses.
	if ( defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) && function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ) {
		$ex_q = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_EXPENSE_CPT,
				'post_status'            => 'publish',
				's'                      => $q,
				'posts_per_page'         => 6,
				'no_found_rows'          => true,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the CRM search must find the studio's own records whatever other plugins filter.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $ex_q->posts as $p ) {
			if ( ! $p instanceof WP_Post ) {
				continue;
			}
			$eid                    = (int) $p->ID;
			$url                    = mankai_portal_get_admin_expenses_page_url( array( 'cp_ex_edit' => (string) $eid ) );
			$groups['financials'][] = array(
				'title'    => mankai_portal_search_plain_title( $p ),
				'subtitle' => __( 'Expense', 'mankai-crm' ),
				'url'      => $url,
				'kind'     => 'expense',
			);
		}
	}

	// Media / documents (titles).
	$dq = new WP_Query(
		array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			's'                      => $q,
			'posts_per_page'         => 5,
			'no_found_rows'          => true,
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; the CRM search must find the studio's own records whatever other plugins filter.
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	foreach ( $dq->posts as $p ) {
		if ( ! $p instanceof WP_Post ) {
			continue;
		}
		$url = function_exists( 'mankai_private_media_delivery_url' )
			? (string) mankai_private_media_delivery_url( (int) $p->ID )
			: (string) wp_get_attachment_url( $p->ID );
		if ( ! $url ) {
			continue;
		}
		$groups['documents'][] = array(
			'title'    => mankai_portal_search_plain_title( $p ),
			'subtitle' => __( 'File', 'mankai-crm' ),
			'url'      => $url,
			'kind'     => 'document',
		);
	}

	$groups = apply_filters( 'mankai_portal_global_search_results', $groups, $q, $is_photo );

	if ( ! is_array( $groups ) ) {
		$groups = $empty_groups;
	} else {
		foreach ( array_keys( $empty_groups ) as $gk ) {
			if ( ! isset( $groups[ $gk ] ) || ! is_array( $groups[ $gk ] ) ) {
				$groups[ $gk ] = array();
			}
		}
	}

	wp_send_json_success( array( 'groups' => $groups ) );
}

/**
 * Aggregated “create” links for the + New menu. Extensible via filter.
 *
 * @param bool $is_photographer Current portal mode.
 * @return array<string, array<int, array<string,mixed>>>
 */
function mankai_admin_portal_get_create_actions( $is_photographer ) {
	$financial = array();
	$clients   = array();
	$sessions  = array();
	$other     = array();

	$icon_doc  = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';
	$icon_user = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>';
	$icon_cal  = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';

	if ( function_exists( 'mankai_portal_get_admin_new_invoice_job_url' ) ) {
		$financial[] = array(
			'id'       => 'new_invoice',
			'label'    => __( 'New invoice', 'mankai-crm' ),
			'url'      => mankai_portal_get_admin_new_invoice_job_url(),
			'icon'     => $icon_doc,
			'priority' => 5,
		);
	}
	if ( function_exists( 'mankai_portal_get_admin_new_payment_record_url' ) ) {
		$financial[] = array(
			'id'       => 'new_payment',
			'label'    => __( 'New payment', 'mankai-crm' ),
			// Payment records, which opens Record a payment (who paid, what it is for) by itself for cp_new.
			'url'      => mankai_portal_get_admin_new_payment_record_url( 'bookkeeping' ),
			'icon'     => $icon_doc,
			'priority' => 15,
		);
	}
	if ( function_exists( 'mankai_portal_get_admin_expenses_page_url' ) && defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		$financial[] = array(
			'id'         => 'new_expense',
			'label'      => __( 'New expense', 'mankai-crm' ),
			'url'        => mankai_portal_get_admin_expenses_page_url( array( 'cp_ex_edit' => '0' ) ),
			'icon'       => $icon_doc,
			'priority'   => 25,
			// Opens the global quick-create expense modal in-place; URL is the no-JS fallback.
			'link_attrs' => array( 'data-cp-open-quick-expense' => '1' ),
		);
	}
	$new_quote_url = function_exists( 'mankai_quote_portal_new_quote_url' )
		? mankai_quote_portal_new_quote_url()
		: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'quotes', array( 'cp_quote_pick' => 1 ) ) : '' );
	if ( $new_quote_url ) {
		$financial[] = array(
			'id'       => 'new_quote',
			'label'    => __( 'New quote', 'mankai-crm' ),
			'url'      => $new_quote_url,
			'icon'     => $icon_doc,
			'priority' => 10,
		);
	}

	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$clients[] = array(
			'id'         => 'new_client',
			'label'      => __( 'New client / lead', 'mankai-crm' ),
			'url'        => mankai_admin_portal_url( 'users', array( 'cp_open_add_client' => '1' ) ),
			'icon'       => $icon_user,
			'priority'   => 10,
			// Opens the global quick-create modal in-place; URL is the no-JS fallback.
			'link_attrs' => array( 'data-cp-open-add-client' => '1' ),
		);
	}

	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$work = function_exists( 'mankai_shell_command_work_modules' )
			? mankai_shell_command_work_modules()
			: array( 'sessions' => (bool) $is_photographer );
		if ( ! empty( $work['sessions'] ) ) {
			$sessions[] = array(
				'id'         => 'new_session',
				'label'      => __( 'New session', 'mankai-crm' ),
				'url'        => mankai_admin_portal_url( 'sessions', array( 'cp_add_session' => '1' ) ),
				'icon'       => $icon_cal,
				'priority'   => 5,
				// Opens the global quick-session modal in-place; URL is the no-JS fallback.
				'link_attrs' => array( 'data-cp-open-quick-session' => '1' ),
			);
		}
	}

	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$other[] = array(
			'id'       => 'new_calendar',
			'label'    => __( 'Calendar', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'calendar' ),
			'icon'     => $icon_cal,
			'priority' => 80,
		);
		$other[] = array(
			'id'       => 'doc_templates',
			'label'    => __( 'Documents', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'doc-templates' ),
			'icon'     => $icon_doc,
			'priority' => 90,
		);
	}

	usort(
		$financial,
		static function ( $a, $b ) {
			return (int) ( $a['priority'] ?? 100 ) <=> (int) ( $b['priority'] ?? 100 );
		}
	);
	usort(
		$clients,
		static function ( $a, $b ) {
			return (int) ( $a['priority'] ?? 100 ) <=> (int) ( $b['priority'] ?? 100 );
		}
	);
	usort(
		$sessions,
		static function ( $a, $b ) {
			return (int) ( $a['priority'] ?? 100 ) <=> (int) ( $b['priority'] ?? 100 );
		}
	);
	usort(
		$other,
		static function ( $a, $b ) {
			return (int) ( $a['priority'] ?? 100 ) <=> (int) ( $b['priority'] ?? 100 );
		}
	);

	$out = compact( 'financial', 'clients', 'sessions', 'other' );
	return apply_filters( 'mankai_admin_portal_create_actions', $out, $is_photographer );
}

mankai_admin_portal_omnibar_register_ajax();
