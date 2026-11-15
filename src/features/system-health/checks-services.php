<?php
/**
 * System Health: payment, email, background delivery, database, job queue and
 * storage checks.
 *
 * One function per check, each returning its row normalized by mankai_portal_health_check().
 * mankai_portal_run_health_checks() (health.php) calls them in a fixed order; the System
 * Health page groups the rows and keeps that order within each group. The payment and
 * email checks read configuration only: none of them makes a network call.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stripe (configuration only, no network call): warns when Stripe is the active
 * gateway without keys and PayPal is not configured either.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_stripe() {
	return mankai_portal_health_check(
		'stripe',
		__( 'Stripe', 'mankai-crm' ),
		'integrations',
		static function () {
			$secret    = (string) mankai_portal_gateway_secret_get( 'mankai_portal_stripe_secret_key' );
			$pub       = (string) get_option( 'mankai_portal_stripe_publishable_key', '' );
			$mode      = (string) get_option( 'mankai_portal_stripe_mode', 'test' );
			$stripe_ok = ( '' !== $secret && '' !== $pub );
			if ( $stripe_ok ) {
				/* translators: %s: Stripe mode (test or live). */
				return array( MANKAI_HEALTH_OK, sprintf( __( 'configured (%s)', 'mankai-crm' ), $mode ), '' );
			}

			$pp_client = (string) get_option( 'mankai_portal_paypal_client_id', '' );
			$pp_secret = (string) mankai_portal_gateway_secret_get( 'mankai_portal_paypal_secret' );
			if ( '' !== $pp_client && '' !== $pp_secret ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'not used', 'mankai-crm' ),
					__( 'PayPal is configured as your payment provider.', 'mankai-crm' ),
				);
			}

			$active = function_exists( 'mankai_portal_get_active_gateway' )
			? (string) mankai_portal_get_active_gateway()
			: (string) get_option( defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ? MANKAI_PORTAL_OPT_PAYMENT_GATEWAY : 'mankai_portal_payment_gateway', 'paypal' );
			if ( 'stripe' !== $active ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'not used', 'mankai-crm' ),
					__( 'PayPal is selected as the active gateway. Configure it in Settings, or switch to Stripe.', 'mankai-crm' ),
				);
			}

			return array( MANKAI_HEALTH_WARN, __( 'not configured', 'mankai-crm' ), __( 'Add Stripe keys in Settings, or switch the active gateway to PayPal and configure that instead.', 'mankai-crm' ) );
		}
	);
}

/**
 * PayPal (configuration only, no network call): warns when PayPal is the active
 * gateway without credentials and Stripe is not configured either.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_paypal() {
	return mankai_portal_health_check(
		'paypal',
		__( 'PayPal', 'mankai-crm' ),
		'integrations',
		static function () {
			$client    = (string) get_option( 'mankai_portal_paypal_client_id', '' );
			$secret    = (string) mankai_portal_gateway_secret_get( 'mankai_portal_paypal_secret' );
			$mode      = (string) get_option( 'mankai_portal_paypal_mode', 'sandbox' );
			$paypal_ok = ( '' !== $client && '' !== $secret );
			if ( $paypal_ok ) {
				/* translators: %s: PayPal mode (sandbox or live). */
				return array( MANKAI_HEALTH_OK, sprintf( __( 'configured (%s)', 'mankai-crm' ), $mode ), '' );
			}

			$st_secret = (string) mankai_portal_gateway_secret_get( 'mankai_portal_stripe_secret_key' );
			$st_pub    = (string) get_option( 'mankai_portal_stripe_publishable_key', '' );
			if ( '' !== $st_secret && '' !== $st_pub ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'not used', 'mankai-crm' ),
					__( 'Stripe is configured as your payment provider.', 'mankai-crm' ),
				);
			}

			$active = function_exists( 'mankai_portal_get_active_gateway' )
			? (string) mankai_portal_get_active_gateway()
			: (string) get_option( defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ? MANKAI_PORTAL_OPT_PAYMENT_GATEWAY : 'mankai_portal_payment_gateway', 'paypal' );
			if ( 'paypal' !== $active ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'not used', 'mankai-crm' ),
					__( 'Stripe is selected as the active gateway. Configure it in Settings, or switch to PayPal.', 'mankai-crm' ),
				);
			}

			return array( MANKAI_HEALTH_WARN, __( 'not configured', 'mankai-crm' ), __( 'Add PayPal credentials in Settings, or switch the active gateway to Stripe and configure that instead.', 'mankai-crm' ) );
		}
	);
}

/**
 * Whether no payment processor is set up or chosen: no Stripe keys, no PayPal credentials, and no gateway
 * picked (the setup wizard's "Not now" picks none, so the stored default of PayPal means nothing yet).
 *
 * @return bool
 */
function mankai_portal_health_payments_unset() {
	$stripe = '' !== (string) mankai_portal_gateway_secret_get( 'mankai_portal_stripe_secret_key' ) && '' !== (string) get_option( 'mankai_portal_stripe_publishable_key', '' );
	$paypal = '' !== (string) get_option( 'mankai_portal_paypal_client_id', '' ) && '' !== (string) mankai_portal_gateway_secret_get( 'mankai_portal_paypal_secret' );
	$chosen = false !== get_option( defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ? MANKAI_PORTAL_OPT_PAYMENT_GATEWAY : 'mankai_portal_payment_gateway', false );
	return ! $stripe && ! $paypal && ! $chosen;
}

/**
 * Payments while no processor is set up or chosen: one calm line in place of the Stripe and PayPal rows.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_payments_unset() {
	return mankai_portal_health_check(
		'payments',
		__( 'Payments', 'mankai-crm' ),
		'integrations',
		static function () {
			return array( MANKAI_HEALTH_OK, __( 'not set up', 'mankai-crm' ), __( 'Clients cannot pay online yet. Connect Stripe or PayPal in Settings when you want them to.', 'mankai-crm' ) );
		}
	);
}

/**
 * Email: who really sends (a mail plugin, the sending account, or host mail) and why.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_smtp() {
	return mankai_portal_health_check(
		'smtp',
		__( 'Email', 'mankai-crm' ),
		'integrations',
		static function () {
			if ( ! function_exists( 'mankai_mail_delivery_status_text' ) ) {
				return array( MANKAI_HEALTH_WARN, __( 'unknown', 'mankai-crm' ), __( 'The mail module is not loaded.', 'mankai-crm' ) );
			}
			$text = mankai_mail_delivery_status_text();
			return array( $text['ok'] ? MANKAI_HEALTH_OK : MANKAI_HEALTH_WARN, $text['value'], $text['detail'] );
		}
	);
}

/**
 * WP-Cron configuration: how scheduled work is triggered; warns on ALTERNATE_WP_CRON.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_wp_cron_mode() {
	return mankai_portal_health_check(
		'wp_cron_mode',
		__( 'WP-Cron configuration', 'mankai-crm' ),
		'integrations',
		static function () {
			$crontab = '* * * * * curl -s ' . home_url( '/wp-cron.php' ) . ' >/dev/null 2>&1';
			if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'real system cron', 'mankai-crm' ),
					sprintf(
						/* translators: %s: crontab line */
						__( 'DISABLE_WP_CRON is on, so a real scheduler must run: %s', 'mankai-crm' ),
						$crontab
					),
				);
			}
			if ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) {
				return array( MANKAI_HEALTH_WARN, __( 'alternate cron', 'mankai-crm' ), __( 'ALTERNATE_WP_CRON redirects visitors to trigger cron. Delivery is best-effort and can be delayed; a real system cron is the reliable configuration.', 'mankai-crm' ) );
			}
			return array(
				MANKAI_HEALTH_OK,
				__( 'traffic-driven', 'mankai-crm' ),
				sprintf(
					/* translators: %s: crontab line */
					__( 'Scheduled work runs when someone visits the site, so timing is best-effort. For reliable delivery add a real system cron and set DISABLE_WP_CRON: %s', 'mankai-crm' ),
					$crontab
				),
			);
		}
	);
}

/**
 * Scheduled tasks running: warns when the one-minute conversation tick has never
 * run or last ran over 15 minutes ago.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_wp_cron_age() {
	return mankai_portal_health_check(
		'wp_cron_age',
		__( 'Scheduled tasks running', 'mankai-crm' ),
		'integrations',
		static function () {
			if ( ! function_exists( 'mankai_conv_tick_handler' ) ) {
				return array( MANKAI_HEALTH_OK, __( 'not applicable', 'mankai-crm' ), '' );
			}
			$last = (string) get_option( 'mankai_conv_last_tick', '' );
			if ( '' === $last ) {
				return array( MANKAI_HEALTH_WARN, __( 'never run', 'mankai-crm' ), __( 'The one-minute conversation tick has not run yet. It fires on the first request after activation.', 'mankai-crm' ) );
			}
			$age = time() - (int) strtotime( $last . ' UTC' );
			if ( $age > 15 * MINUTE_IN_SECONDS ) {
				return array(
					MANKAI_HEALTH_WARN,
					__( 'stale', 'mankai-crm' ),
					sprintf(
						/* translators: %s: human-readable duration */
						__( 'No scheduled run in %s. Notifications will sit in the queue until the next request. A real system cron fixes this.', 'mankai-crm' ),
						human_time_diff( time() - $age, time() )
					),
				);
			}
			return array(
				MANKAI_HEALTH_OK,
				__( 'running', 'mankai-crm' ),
				sprintf(
				/* translators: %s: human-readable duration */
					__( 'last run %s ago', 'mankai-crm' ),
					human_time_diff( time() - $age, time() )
				),
			);
		}
	);
}

/**
 * Notification queue: warns when the oldest pending conv_notify job has been due for
 * over 5 minutes.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_conv_notify_age() {
	return mankai_portal_health_check(
		'conv_notify_age',
		__( 'Notification queue', 'mankai-crm' ),
		'integrations',
		static function () {
			global $wpdb;
			if ( ! function_exists( 'mankai_portal_jobs_table' ) || ! function_exists( 'mankai_portal_jobs_ready' ) || ! mankai_portal_jobs_ready() ) {
				return array( MANKAI_HEALTH_OK, __( 'not applicable', 'mankai-crm' ), '' );
			}
			$table = mankai_portal_jobs_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$oldest = $wpdb->get_var( "SELECT MIN(scheduled_at) FROM {$table} WHERE queue = 'conv_notify' AND status = 'pending'" );

			$counts = function_exists( 'mankai_portal_jobs_counts' ) ? mankai_portal_jobs_counts( 'conv_notify' ) : array();
			$detail = sprintf(
			/* translators: 1: pending count, 2: failed count */
				__( 'conv_notify: %1$d pending, %2$d failed', 'mankai-crm' ),
				(int) ( $counts['pending'] ?? 0 ),
				(int) ( $counts['failed'] ?? 0 )
			);

			if ( ! $oldest ) {
				return array( MANKAI_HEALTH_OK, __( 'clear', 'mankai-crm' ), $detail );
			}
			$overdue = time() - (int) strtotime( (string) $oldest . ' UTC' );
			if ( $overdue > 5 * MINUTE_IN_SECONDS ) {
				return array( MANKAI_HEALTH_WARN, __( 'backlog', 'mankai-crm' ), $detail . '. ' . __( 'The oldest notification has been due for over 5 minutes. Timing is best-effort without a real system cron.', 'mankai-crm' ) );
			}
			return array( MANKAI_HEALTH_OK, __( 'clear', 'mankai-crm' ), $detail );
		}
	);
}

/**
 * Conversation integrity: warns when a contact has more than one open conversation.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_conv_duplicates() {
	return mankai_portal_health_check(
		'conv_duplicates',
		__( 'Conversation integrity', 'mankai-crm' ),
		'integrations',
		static function () {
			global $wpdb;
			if ( ! function_exists( 'mankai_conv_table' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
				return array( MANKAI_HEALTH_OK, __( 'not applicable', 'mankai-crm' ), '' );
			}
			$table = mankai_conv_table();
			// One conversation per contact is an application invariant, not a unique
			// key, so a duplicate is reportable rather than fatal.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$dupes = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM ( SELECT contact_id FROM %i WHERE contact_id > 0 AND merged_into_conversation_id = 0 AND deleted_at IS NULL GROUP BY contact_id HAVING COUNT(*) > 1 ) d',
					$table
				)
			);
			if ( $dupes > 0 ) {
				return array(
					MANKAI_HEALTH_WARN,
					__( 'duplicates found', 'mankai-crm' ),
					sprintf(
						/* translators: %d: number of contacts */
						__( '%d contacts have more than one open conversation. They should be merged.', 'mankai-crm' ),
						$dupes
					),
				);
			}
			return array( MANKAI_HEALTH_OK, __( 'one conversation per contact', 'mankai-crm' ), '' );
		}
	);
}

/*
 * 5b. "Companion extensions" (ARCH-002) was removed here.
 *
 * It compared the route map against two "companion route families":
 * `website` (website / website-testimonials / website-blog /
 * website-public-galleries / website-session-offerings) and `licensing`
 * (licensing / licensing/settings). Both halves of that signal are gone:
 *
 *  - The website catalogs are plugin-owned now. src/features/website/routes.php
 *    registers website-session-offerings, website-public-galleries,
 *    website-testimonials and website-blog unconditionally on every install, so
 *    the `website` family was always "present" and could never mean "a
 *    companion registered this".
 *  - Nothing registers a `licensing` route any more, so that family was always
 *    "absent".
 *
 * Always-present + always-absent meant the check could only ever return WARN,
 * on every install, telling operators a companion plugin/theme "may be
 * partially active" when none exists. Narrowing it to `licensing` alone would
 * have inverted the dead end (always OK — a check that can never fire), so the
 * row is gone rather than rewritten. The companion theme is retired (see
 * docs/PLAN-STANDALONE-STYLING.md).
 */

/**
 * Custom database tables: fails when a table the plugin relies on is missing.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_db_tables() {
	return mankai_portal_health_check(
		'db_tables',
		__( 'Custom database tables', 'mankai-crm' ),
		'database',
		static function () {
			global $wpdb;
			if ( ! ( $wpdb instanceof wpdb ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'no database', 'mankai-crm' ), '' );
			}
			// Tables the plugin creates via dbDelta and relies on at runtime.
			$required = mankai_portal_health_required_tables();
			$missing  = array();
			foreach ( $required as $suffix ) {
				$table  = $wpdb->prefix . $suffix;
				$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $exists !== $table ) {
					$missing[] = $suffix;
				}
			}
			if ( $missing ) {
				return array(
					MANKAI_HEALTH_FAIL,
					/* translators: %d: number of missing tables. */
					sprintf( _n( '%d table missing', '%d tables missing', count( $missing ), 'mankai-crm' ), count( $missing ) ),
					__( 'Re-run setup or reactivate the plugin to create: ', 'mankai-crm' ) . implode( ', ', $missing ),
				);
			}
			/* translators: %d: number of required tables. */
			return array( MANKAI_HEALTH_OK, sprintf( __( 'all %d present', 'mankai-crm' ), count( $required ) ), '' );
		}
	);
}

/**
 * Background job queues (DATA-001): pending jobs per queue; warns on permanently
 * failed jobs and names the most recent ones.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_job_queues() {
	return mankai_portal_health_check(
		'job_queues',
		__( 'Background job queues', 'mankai-crm' ),
		'database',
		static function () {
			if ( ! function_exists( 'mankai_portal_jobs_counts' ) || ! mankai_portal_jobs_ready() ) {
				return array( MANKAI_HEALTH_FAIL, __( 'jobs table unavailable', 'mankai-crm' ), __( 'The mankai_portal_jobs table is missing and could not self-heal. Automations and email retries are degraded.', 'mankai-crm' ) );
			}
			$parts  = array();
			$failed = 0;
			// Audit A6-30: this was a second hardcoded queue list. It carried the
			// phantom queue email_receipt_retry and missed conv_csat_notify, so a
			// backed-up rating-request queue never showed here. One canonical list
			// now, shared with `wp mankai jobs-status`.
			$queues = function_exists( 'mankai_portal_jobs_queues' )
			? mankai_portal_jobs_queues()
			: array( 'automation', 'email_retry', 'mail_retry', 'conv_notify', 'conv_card_notify', 'conv_csat_notify', 'conv_maint' );
			foreach ( $queues as $queue ) {
				$counts  = mankai_portal_jobs_counts( $queue );
				$failed += (int) ( $counts['failed'] ?? 0 );
				$parts[] = $queue . ': ' . (int) ( $counts['pending'] ?? 0 ) . ' pending';
			}
			if ( $failed > 0 ) {
				// Audit B5-24: this told the operator to go read last_error in the
				// jobs table. Nothing in the product ever showed a job's queue,
				// entity_id, attempts or error, so the one place that knew a job
				// had died permanently pointed at SQL. The newest failures are
				// named here instead - same screen, no new surface.
				$detail = sprintf(
				/* translators: %d: number of permanently failed jobs. */
					_n( '%d job failed permanently.', '%d jobs failed permanently.', $failed, 'mankai-crm' ),
					$failed
				);
				global $wpdb;
				$named = array();
				if ( $wpdb instanceof wpdb && function_exists( 'mankai_portal_jobs_table' ) ) {
					$jobs_table = mankai_portal_jobs_table();
					$fail_rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						"SELECT id, queue, entity_id, attempts, max_attempts, last_error FROM {$jobs_table} WHERE status = 'failed' ORDER BY updated_at DESC, id DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						ARRAY_A
					);
					foreach ( (array) $fail_rows as $fail_row ) {
						if ( ! is_array( $fail_row ) ) {
							continue;
						}
							$err = trim( (string) ( $fail_row['last_error'] ?? '' ) );
						if ( '' === $err ) {
							$err = __( 'no error recorded', 'mankai-crm' );
						}
						if ( strlen( $err ) > 140 ) {
							$err = substr( $err, 0, 137 ) . '...';
						}
						$named[] = sprintf(
							'%s#%d (%d/%d) entity %d: %s',
							sanitize_key( (string) ( $fail_row['queue'] ?? '' ) ),
							(int) ( $fail_row['id'] ?? 0 ),
							(int) ( $fail_row['attempts'] ?? 0 ),
							(int) ( $fail_row['max_attempts'] ?? 0 ),
							(int) ( $fail_row['entity_id'] ?? 0 ),
							$err
						);
					}
				}
				if ( $named ) {
					$detail .= ' ' . __( 'Most recent:', 'mankai-crm' ) . ' ' . implode( ' · ', $named );
					if ( $failed > count( $named ) ) {
						$detail .= ' · ' . sprintf(
						/* translators: %d: number of further failed jobs not listed. */
							__( '(+%d more)', 'mankai-crm' ),
							$failed - count( $named )
						);
					}
				}
				return array( MANKAI_HEALTH_WARN, implode( ' · ', $parts ), $detail );
			}
			return array( MANKAI_HEALTH_OK, implode( ' · ', $parts ), '' );
		}
	);
}

/**
 * Deleted gallery storage (audit B5-19): see mankai_portal_health_gallery_orphans_result().
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_gallery_orphans() {
	return mankai_portal_health_check(
		'gallery_orphans',
		__( 'Deleted gallery storage', 'mankai-crm' ),
		'filesystem',
		static function () {
			return mankai_portal_health_gallery_orphans_result();
		}
	);
}

/**
 * Action request migration: see mankai_legacy_requests_health_result().
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_legacy_requests_migration() {
	return mankai_portal_health_check(
		'legacy_requests_migration',
		__( 'Action request migration', 'mankai-crm' ),
		'database',
		static function () {
			if ( ! function_exists( 'mankai_legacy_requests_health_result' ) ) {
				return array( MANKAI_HEALTH_OK, __( 'not loaded', 'mankai-crm' ), '' );
			}
			return mankai_legacy_requests_health_result();
		}
	);
}
