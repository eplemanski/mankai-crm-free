<?php
/**
 * Admin Clients list: revenue, outstanding, activity, risk.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visit every published post of a type, in ID order, a batch at a time.
 *
 * The four scans in mankai_admin_portal_client_list_metrics_for_uids() used to be
 * single get_posts() calls capped at 3000 / 3000 / 3000 / 8000 with no paging.
 * Past those caps records were simply dropped: Total Revenue, Outstanding, Last
 * Activity and the at-risk flags on the Clients list came back short, with no
 * error and nothing on screen to say the numbers were partial (audit A6-32).
 * This is the same batched walk financial-standing.php already uses for the
 * same kind of whole-table scan.
 *
 * Each batch is loaded into the cache in one go before it is visited, so the
 * visits read posts and meta from memory.
 *
 * @param string   $post_type Post type to walk.
 * @param callable $visit     Receives one post ID per record.
 * @param string[] $link_keys Meta keys on these records that hold another post's ID (warmed too).
 * @return void
 */
function mankai_admin_portal_client_list_metrics_walk_posts( $post_type, callable $visit, array $link_keys = array() ) {
	$post_type = (string) $post_type;
	if ( '' === $post_type ) {
		return;
	}

	$batch  = 400;
	$offset = 0;
	// Sessions and invoices have balances, which the visits read: sum a batch's in one query, not one query each.
	$bills = in_array( $post_type, array( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session', defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : '' ), true );

	while ( true ) {
		// `offset` rather than `paged`: identical to WP_Query with no_found_rows,
		// and it keeps the walk expressible without a page cursor.
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $batch,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
			)
		);

		if ( empty( $ids ) ) {
			return;
		}

		mankai_portal_prime_records( $ids, $link_keys );
		if ( $bills ) {
			mankai_portal_ledger_prime_summaries( $ids );
		}

		foreach ( $ids as $raw_id ) {
			$post_id = absint( $raw_id );
			if ( $post_id > 0 ) {
				$visit( $post_id );
			}
		}

		if ( count( $ids ) < $batch ) {
			return;
		}
		$offset += $batch;
	}
}

/**
 * Revenue: completed payments (net applied), attributed to the client on the payment or on its record.
 *
 * @param array<int, array<string, mixed>> $out         Metrics by user ID, added to in place.
 * @param float                            $tol         Money tolerance.
 * @param string                           $default_cur Site default currency.
 * @return void
 */
function mankai_admin_portal_client_list_metrics_add_payments( array &$out, $tol, $default_cur ) {
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! MANKAI_PORTAL_PAYMENT_CPT ) {
		return;
	}
	mankai_admin_portal_client_list_metrics_walk_posts(
		MANKAI_PORTAL_PAYMENT_CPT,
		static function ( $pay_id ) use ( &$out, $tol, $default_cur ) {
			$st = sanitize_key( (string) get_post_meta( $pay_id, 'mankai_payment_status', true ) );
			if ( 'completed' !== $st ) {
				return;
			}
			if ( ! function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ) {
				return;
			}
			$net = (float) mankai_portal_payment_get_net_applied_amount( $pay_id );
			if ( $net <= $tol ) {
				return;
			}

			$uid = absint( get_post_meta( $pay_id, 'mankai_client_user_id', true ) );
			if ( ! $uid ) {
				$ent = absint( get_post_meta( $pay_id, 'mankai_project_id', true ) );
				if ( $ent ) {
					$uid = absint( get_post_meta( $ent, 'mankai_client_user_id', true ) );
				}
			}
			if ( ! $uid || ! isset( $out[ $uid ] ) ) {
				return;
			}

			$out[ $uid ]['has_records'] = true;
			$pcur = function_exists( 'mankai_portal_get_currency' ) ? strtoupper( (string) mankai_portal_get_currency( $pay_id ) ) : $default_cur;
			$out[ $uid ]['total_revenue_by_currency'][ $pcur ] = (float) ( $out[ $uid ]['total_revenue_by_currency'][ $pcur ] ?? 0.0 ) + $net;
			if ( $pcur === $default_cur ) {
				$out[ $uid ]['total_revenue'] = (float) $out[ $uid ]['total_revenue'] + $net;
			}

			$paid_raw = (string) get_post_meta( $pay_id, 'mankai_paid_at', true );
			$ts       = $paid_raw ? strtotime( $paid_raw ) : strtotime( get_post_field( 'post_date', $pay_id ) );
			if ( $ts > 0 ) {
				$out[ $uid ]['last_activity_ts'] = max( (int) $out[ $uid ]['last_activity_ts'], $ts );
			}
		},
		array( 'mankai_project_id' )
	);
}

/**
 * Per-user metrics for the Clients admin table.
 *
 * @param int[] $uids WordPress user IDs.
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_client_list_metrics_for_uids( array $uids ) {
	$uids = array_values( array_unique( array_filter( array_map( 'absint', $uids ) ) ) );
	$out  = array();
	if ( empty( $uids ) ) {
		return $out;
	}

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	// 2026-09 multi-currency audit: total_revenue/outstanding are a client-wide
	// sum across every invoice/payment, which can legitimately span currencies.
	// Blending them into one float and labeling it with whatever the site
	// default happens to be *right now* would silently re-price real balances
	// the moment an admin changes that setting - so each entry is grouped by
	// its own currency first; total_revenue/outstanding keep their existing
	// meaning (the site-default-currency figure, for every caller that already
	// reads them) and the full breakdown rides alongside additively.
	$default_cur = function_exists( 'mankai_portal_get_default_currency' ) ? strtoupper( (string) mankai_portal_get_default_currency() ) : 'USD';

	foreach ( $uids as $uid ) {
		$out[ $uid ] = array(
			'total_revenue'             => 0.0,
			'outstanding'               => 0.0,
			'total_revenue_by_currency' => array(),
			'outstanding_by_currency'   => array(),
			'last_activity_ts'          => 0,
			'has_open_balance'          => false,
			'has_overdue'               => false,
			'has_records'               => false,
		);
	}

	$ms_inv_slug = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' )
		? sanitize_key( (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE )
		: 'project_milestone';

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$inv_cpt     = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : '';

	// ── Sessions: ledger balance / overdue only (not “last activity”) ──
	mankai_admin_portal_client_list_metrics_walk_posts(
		$session_cpt,
		static function ( $sid ) use ( &$out, $tol, $default_cur ) {
			$uid = absint( get_post_meta( $sid, 'mankai_client_user_id', true ) );
			if ( ! $uid || ! isset( $out[ $uid ] ) ) {
				return;
			}
			$out[ $uid ]['has_records'] = true;
			if ( function_exists( 'mankai_portal_calc_remaining' ) ) {
				$rem = (float) mankai_portal_calc_remaining( $sid );
				if ( $rem > $tol ) {
					$sscur = function_exists( 'mankai_portal_get_currency' ) ? strtoupper( (string) mankai_portal_get_currency( $sid ) ) : $default_cur;
					$out[ $uid ]['outstanding_by_currency'][ $sscur ] = (float) ( $out[ $uid ]['outstanding_by_currency'][ $sscur ] ?? 0.0 ) + $rem;
					if ( $sscur === $default_cur ) {
						$out[ $uid ]['outstanding'] = (float) $out[ $uid ]['outstanding'] + $rem;
					}
					$out[ $uid ]['has_open_balance'] = true;
				}
			}
			if ( function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $sid ) ) {
				$out[ $uid ]['has_overdue'] = true;
			}
		}
	);

	// ── Standalone mankai_crm_invoice (exclude milestone rows; the parent session covers those) ──
	if ( $inv_cpt && post_type_exists( $inv_cpt ) ) {
		mankai_admin_portal_client_list_metrics_walk_posts(
			$inv_cpt,
			static function ( $iid ) use ( &$out, $tol, $ms_inv_slug, $default_cur ) {
				$uid = absint( get_post_meta( $iid, 'mankai_client_user_id', true ) );
				if ( ! $uid || ! isset( $out[ $uid ] ) ) {
					return;
				}
				$out[ $uid ]['has_records'] = true;
				$it   = sanitize_key( (string) get_post_meta( $iid, 'mankai_invoice_type', true ) );
				$post = get_post( $iid );
				if ( $post ) {
					$mod                             = strtotime( $post->post_modified );
					$out[ $uid ]['last_activity_ts'] = max(
						(int) $out[ $uid ]['last_activity_ts'],
						strtotime( $post->post_date ),
						$mod ? $mod : 0
					);
				}
				// Milestone rows: balance is on the session ledger; count activity only here.
				if ( $it === $ms_inv_slug ) {
					return;
				}
				if ( function_exists( 'mankai_portal_calc_remaining' ) ) {
					$rem = (float) mankai_portal_calc_remaining( $iid );
					if ( $rem > $tol ) {
						$icur = function_exists( 'mankai_portal_get_currency' ) ? strtoupper( (string) mankai_portal_get_currency( $iid ) ) : $default_cur;
						$out[ $uid ]['outstanding_by_currency'][ $icur ] = (float) ( $out[ $uid ]['outstanding_by_currency'][ $icur ] ?? 0.0 ) + $rem;
						if ( $icur === $default_cur ) {
							$out[ $uid ]['outstanding'] = (float) $out[ $uid ]['outstanding'] + $rem;
						}
						$out[ $uid ]['has_open_balance'] = true;
					}
				}
				if ( function_exists( 'mankai_portal_admin_invoice_account_billing_bucket' ) ) {
					$bk = mankai_portal_admin_invoice_account_billing_bucket( $iid );
					if ( 'overdue' === $bk ) {
						$out[ $uid ]['has_overdue'] = true;
					}
				}
			}
		);
	}

	// ── Revenue: completed payments ──
	mankai_admin_portal_client_list_metrics_add_payments( $out, $tol, $default_cur );

	foreach ( $uids as $uid ) {
		if ( function_exists( 'mankai_portal_round_money' ) ) {
			$out[ $uid ]['total_revenue'] = mankai_portal_round_money( (float) $out[ $uid ]['total_revenue'] );
			$out[ $uid ]['outstanding']   = mankai_portal_round_money( (float) $out[ $uid ]['outstanding'] );
			foreach ( $out[ $uid ]['total_revenue_by_currency'] as $c => $v ) {
				$out[ $uid ]['total_revenue_by_currency'][ $c ] = mankai_portal_round_money( (float) $v );
			}
			foreach ( $out[ $uid ]['outstanding_by_currency'] as $c => $v ) {
				$out[ $uid ]['outstanding_by_currency'][ $c ] = mankai_portal_round_money( (float) $v );
			}
		}
	}

	return $out;
}

/**
 * Relationship status badge key for Client rows (Lead/email-only, and a client with no sessions, invoices or payments → none).
 *
 * @param array<string, mixed> $entry   Classified row.
 * @param array<string, mixed> $metrics Metrics row.
 * @return string none|active|completed|at_risk
 */
function mankai_admin_portal_client_list_status_key( array $entry, array $metrics ) {
	if ( ! empty( $entry['is_email_only_lead'] ) ) {
		return 'none';
	}
	$type = (string) ( $entry['type'] ?? '' );
	if ( 'Lead' === $type ) {
		return 'none';
	}

	// Nothing booked or billed yet: there is no relationship to call completed.
	if ( empty( $metrics['has_records'] ) ) {
		return 'none';
	}

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	if ( ! empty( $metrics['has_overdue'] ) ) {
		return 'at_risk';
	}

	$out  = (float) ( $metrics['outstanding'] ?? 0 );
	$open = ! empty( $metrics['has_open_balance'] ) || $out > $tol;

	if ( $open ) {
		return 'active';
	}

	return 'completed';
}

/**
 * Client Type column key (Lead, Active, Past, VIP).
 *
 * @param array<string, mixed> $entry   Classified row.
 * @param array<string, mixed> $metrics Metrics row.
 * @param \WP_User|null        $user    User or null for email-only lead.
 * @return string lead|client_visitor|lead_no_account (lead_no_account: email-only lead; list UI shows Lead pill + small “No account” hint)
 */
function mankai_admin_portal_client_list_type_key( array $entry, array $metrics, $user ) {
	if ( ! empty( $entry['is_email_only_lead'] ) ) {
		return 'lead_no_account';
	}
	$type = (string) ( $entry['type'] ?? '' );
	$uid  = ( $user instanceof WP_User ) ? (int) $user->ID : 0;
	return mankai_admin_portal_client_list_derive_client_type_key( $type, $uid, $user instanceof WP_User ? $user : null, $metrics );
}

/**
 * Client Type column: Lead, or lead_no_account for email-only leads (badge still "Lead" on the list).
 *
 * @param string               $type Client|Lead.
 * @param int                  $uid  User ID.
 * @param \WP_User|null        $user User object.
 * @param array<string, mixed> $metrics Metrics row.
 * @return string Machine key: lead|client
 */
function mankai_admin_portal_client_list_derive_client_type_key( $type, $uid, $user, array $metrics ) {
	$type = (string) $type;
	if ( 'Client' === $type ) {
		return 'client';
	}

	return 'lead';
}

/**
 * Client or Lead for one account, by the same rule as the Clients list (mankai_admin_portal_classify_users()):
 * a published session for the account makes it a Client, and so does the studio adding it as a client
 * (mankai_portal_client_type, list-hub.php). Always loaded, so the hub's card can ask on its
 * own AJAX call, where the list's file (users-page.php) is not loaded.
 *
 * @param int $user_id WordPress user ID.
 * @return string Client|Lead.
 */
function mankai_admin_portal_client_type_for_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return 'Lead';
	}
	if ( 'client' === get_user_meta( $user_id, 'mankai_portal_client_type', true ) ) {
		return 'Client';
	}
	$session_ids = get_posts(
		array(
			'post_type'              => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed meta lookup, as the list does.
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	return empty( $session_ids ) ? 'Lead' : 'Client';
}

/**
 * Warm the cache for a list of lead records, and say which of their addresses already belong to a WordPress account.
 *
 * Reading a lead one at a time cost a query for its post, one for its meta, one for the account it links to and one
 * to ask whether its address has an account. This does each of those once for the whole list.
 *
 * @param int[] $lead_ids Lead post IDs.
 * @return array<string, true> Lowercase address => true, for each lead address with an account.
 */
function mankai_admin_portal_lead_emails_with_accounts( array $lead_ids ) {
	mankai_portal_prime_records( $lead_ids );

	$user_ids = array();
	$emails   = array();
	foreach ( $lead_ids as $lead_id ) {
		$user_ids[] = absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) );
		$email      = strtolower( trim( (string) sanitize_email( get_post_meta( $lead_id, 'mankai_client_email', true ) ) ) );
		if ( is_email( $email ) ) {
			$emails[ $email ] = $email;
		}
	}
	mankai_portal_prime_users( $user_ids );

	global $wpdb;
	$known = array();
	foreach ( array_chunk( array_values( $emails ), 200 ) as $chunk ) {
		$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT user_email FROM {$wpdb->users} WHERE user_email IN ({$marks})", $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core table name; one %s per address.
		foreach ( (array) $found as $found_email ) {
			$known[ strtolower( (string) $found_email ) ] = true;
		}
	}
	return $known;
}
