<?php
/**
 * Client financial standing: batch overdue detection for admin lists.
 *
 * @package MankaiCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reset in-request caches used by standing / ledger (tests, WP-CLI).
 */
function mankai_portal_client_financial_standing_reset_runtime_caches() {
	unset( $GLOBALS['mankai_portal_client_overdue_user_map_v1'] );
	if ( isset( $GLOBALS['mankai_portal_ledger_summary_cache'] ) && is_array( $GLOBALS['mankai_portal_ledger_summary_cache'] ) ) {
		$GLOBALS['mankai_portal_ledger_summary_cache'] = array();
	}
}

/**
 * User IDs with at least one overdue billing account (session or general invoice).
 *
 * Uses the same overdue rules as the invoices hub ({@see mankai_portal_admin_invoice_account_billing_bucket()}).
 * One batched pass per post type with post meta cache primed; ledger summaries cache per entity in-request.
 *
 * @return array<int,bool> User ID => true.
 */
function mankai_portal_client_overdue_user_map() {
	if ( isset( $GLOBALS['mankai_portal_client_overdue_user_map_v1'] ) && is_array( $GLOBALS['mankai_portal_client_overdue_user_map_v1'] ) ) {
		return $GLOBALS['mankai_portal_client_overdue_user_map_v1'];
	}

	$map = array();

	if ( ! function_exists( 'mankai_portal_admin_invoice_account_billing_bucket' ) ) {
		$GLOBALS['mankai_portal_client_overdue_user_map_v1'] = $map;
		return $map;
	}

	$types = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT && post_type_exists( MANKAI_PORTAL_SESSION_CPT ) ) {
		$types[] = MANKAI_PORTAL_SESSION_CPT;
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT && post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		$types[] = MANKAI_PORTAL_INVOICE_CPT;
	}

	$batch = 400;

	foreach ( $types as $post_type ) {
		$paged = 1;
		while ( true ) {
			$ids = get_posts(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'posts_per_page'         => $batch,
					'paged'                  => $paged,
					'fields'                 => 'ids',
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
				)
			);

			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $post_id ) {
				$post_id = absint( $post_id );
				if ( $post_id < 1 ) {
					continue;
				}
				$uid = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
				if ( $uid < 1 ) {
					continue;
				}
				if ( 'overdue' === mankai_portal_admin_invoice_account_billing_bucket( $post_id ) ) {
					$map[ $uid ] = true;
				}
			}

			if ( count( $ids ) < $batch ) {
				break;
			}
			++$paged;
		}
	}

	$GLOBALS['mankai_portal_client_overdue_user_map_v1'] = $map;

	return $map;
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	/**
	 * Debug / seed client financial standing (admin list "Standing" column).
	 *
	 * ## OPTIONS
	 *
	 * [--seed]
	 * : Create two test users and invoices, then verify overdue map.
	 *
	 * @when after_wp_load
	 */
	$mankai_portal_cli_debug_client_standing = static function ( $args, $assoc_args ) {
		$do_seed = ! empty( $assoc_args['seed'] );

		if ( $do_seed ) {
			if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
				WP_CLI::error( 'Invoice CPT not available.' );
			}

			$suffix = (string) wp_generate_password( 6, false, false );
			$suffix = preg_replace( '/[^a-z0-9]/i', '', $suffix );
			if ( '' === $suffix ) {
				$suffix = (string) time();
			}

			$over_login = 'cp_stnd_o_' . $suffix;
			$good_login = 'cp_stnd_g_' . $suffix;
			$over_email = 'cp-standing-over+' . $suffix . '@example.invalid';
			$good_email = 'cp-standing-good+' . $suffix . '@example.invalid';

			$over_uid = wp_create_user( $over_login, wp_generate_password( 20, true, true ), $over_email );
			if ( is_wp_error( $over_uid ) ) {
				WP_CLI::error( $over_uid->get_error_message() );
			}
			$good_uid = wp_create_user( $good_login, wp_generate_password( 20, true, true ), $good_email );
			if ( is_wp_error( $good_uid ) ) {
				WP_CLI::error( $good_uid->get_error_message() );
			}

			$inv_over = wp_insert_post(
				array(
					'post_type'    => MANKAI_PORTAL_INVOICE_CPT,
					'post_status'  => 'publish',
					'post_title'   => 'CLI seed - overdue',
					'post_content' => '',
				),
				true
			);
			if ( is_wp_error( $inv_over ) ) {
				WP_CLI::error( $inv_over->get_error_message() );
			}
			update_post_meta( $inv_over, 'mankai_client_user_id', (int) $over_uid );
			update_post_meta( $inv_over, 'mankai_invoice_status', 'open' );
			update_post_meta( $inv_over, 'mankai_total_amount', '100' );

			$inv_good = wp_insert_post(
				array(
					'post_type'    => MANKAI_PORTAL_INVOICE_CPT,
					'post_status'  => 'publish',
					'post_title'   => 'CLI seed - paid',
					'post_content' => '',
				),
				true
			);
			if ( is_wp_error( $inv_good ) ) {
				WP_CLI::error( $inv_good->get_error_message() );
			}
			update_post_meta( $inv_good, 'mankai_client_user_id', (int) $good_uid );
			update_post_meta( $inv_good, 'mankai_invoice_status', 'paid' );
			update_post_meta( $inv_good, 'mankai_total_amount', '50' );

			mankai_portal_client_financial_standing_reset_runtime_caches();

			$bucket_o = mankai_portal_admin_invoice_account_billing_bucket( $inv_over );
			$bucket_g = mankai_portal_admin_invoice_account_billing_bucket( $inv_good );
			WP_CLI::log( sprintf( 'Seed overdue invoice #%d bucket=%s user=%d', (int) $inv_over, $bucket_o, (int) $over_uid ) );
			WP_CLI::log( sprintf( 'Seed paid invoice #%d bucket=%s user=%d', (int) $inv_good, $bucket_g, (int) $good_uid ) );

			if ( 'overdue' !== $bucket_o ) {
				WP_CLI::warning( 'Overdue seed invoice did not classify as overdue (check totals / status).' );
			}
		}

		mankai_portal_client_financial_standing_reset_runtime_caches();
		$map = mankai_portal_client_overdue_user_map();
		WP_CLI::log( 'Overdue user IDs: ' . ( $map ? implode( ', ', array_map( 'strval', array_keys( $map ) ) ) : '(none)' ) );

		if ( $do_seed ) {
			if ( ! isset( $over_uid, $good_uid ) ) {
				WP_CLI::error( 'Seed failed: user IDs missing.' );
			}
			if ( empty( $map[ (int) $over_uid ] ) ) {
				WP_CLI::error( 'Assertion failed: overdue seed user not in map.' );
			}
			if ( ! empty( $map[ (int) $good_uid ] ) ) {
				WP_CLI::error( 'Assertion failed: good seed user should not be overdue.' );
			}
			WP_CLI::success( 'Standing seed + assertions passed.' );
		}
	};

	WP_CLI::add_command( 'cp-portal debug-client-standing', $mankai_portal_cli_debug_client_standing );

	/**
	 * Verify clients list “Total Revenue” (metrics: sum of completed payment net applied amounts).
	 *
	 * ## OPTIONS
	 *
	 * [--seed]
	 * : Create a user with a completed payment; assert total_revenue matches net applied.
	 *
	 * @when after_wp_load
	 */
	$mankai_portal_cli_debug_total_value = static function ( $args, $assoc_args ) {
		if ( ! function_exists( 'mankai_admin_portal_client_list_metrics_for_uids' ) ) {
			WP_CLI::error( 'mankai_admin_portal_client_list_metrics_for_uids not loaded (admin portal).' );
		}
		if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! post_type_exists( MANKAI_PORTAL_PAYMENT_CPT ) ) {
			WP_CLI::error( 'Payment CPT not available.' );
		}

		$do_seed = ! empty( $assoc_args['seed'] );

		if ( $do_seed ) {
			$suffix = (string) wp_generate_password( 6, false, false );
			$suffix = preg_replace( '/[^a-z0-9]/i', '', $suffix );
			if ( '' === $suffix ) {
				$suffix = (string) time();
			}

			$login = 'cp_tv_' . $suffix;
			$email = 'cp-total-revenue+' . $suffix . '@example.invalid';

			$uid = wp_create_user( $login, wp_generate_password( 20, true, true ), $email );
			if ( is_wp_error( $uid ) ) {
				WP_CLI::error( $uid->get_error_message() );
			}

			$pay = wp_insert_post(
				array(
					'post_type'    => MANKAI_PORTAL_PAYMENT_CPT,
					'post_status'  => 'publish',
					'post_title'   => 'CLI seed revenue payment',
					'post_content' => '',
				),
				true
			);
			if ( is_wp_error( $pay ) ) {
				WP_CLI::error( $pay->get_error_message() );
			}
			update_post_meta( $pay, 'mankai_client_user_id', (int) $uid );
			update_post_meta( $pay, 'mankai_amount', '150.00' );
			update_post_meta( $pay, 'mankai_payment_status', 'completed' );

			$expect = function_exists( 'mankai_portal_payment_get_net_applied_amount' )
				? (float) mankai_portal_payment_get_net_applied_amount( (int) $pay )
				: 150.0;

			WP_CLI::log( sprintf( 'Seeded user=%d payment=%d expect total_revenue=%s', (int) $uid, (int) $pay, (string) $expect ) );
		}

		if ( $do_seed && isset( $uid, $expect ) ) {
			$metrics = mankai_admin_portal_client_list_metrics_for_uids( array( (int) $uid ) );
			$got     = isset( $metrics[ (int) $uid ]['total_revenue'] ) ? (float) $metrics[ (int) $uid ]['total_revenue'] : 0.0;
			if ( abs( $got - (float) $expect ) > 0.02 ) {
				WP_CLI::error( sprintf( 'Assertion failed: total_revenue=%s expected=%s', (string) $got, (string) $expect ) );
			}
			WP_CLI::success( 'Total Revenue (metrics) seed + assertions passed.' );
			return;
		}

		WP_CLI::log( 'Run with --seed to create fixtures and assert total_revenue (metrics).' );
	};

	WP_CLI::add_command( 'cp-portal debug-total-value', $mankai_portal_cli_debug_total_value );
}
