<?php
/**
 * WP-CLI maintenance commands (Agent 2 integration request IR-5 + platform ops).
 *
 * Usage:
 *   wp mankai verify-schema          Physical schema check + self-heal.
 *   wp mankai jobs-status [--failed] Background queue counts; --failed lists failed jobs.
 *   wp mankai jobs-retry <id>        Re-queue ONE failed job (same policy as System Health).
 *   wp mankai migrate-private-media [--stage=…] [--mode=physical|shadow]
 *   wp mankai migrate-private-media-rollback [--physical]
 *   wp mankai migrate-gallery <id>   Migrate one gallery to the indexed table.
 *   wp mankai migrate-gallery-blobs [--gallery=<id>] [--batch=N]
 *   wp mankai migrate-gallery-blobs-rollback [--gallery=<id>]
 *   wp mankai rollups-backfill       Run financial rollup backfill to completion.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

WP_CLI::add_command(
	'mankai verify-schema',
	function () {
		$missing = mankai_portal_lifecycle_verify_schema();
		if ( $missing ) {
			WP_CLI::error( 'Tables still missing after self-heal: ' . implode( ', ', $missing ) );
		}
		WP_CLI::success( 'All ' . count( mankai_portal_lifecycle_tables() ) . ' registered tables exist.' );
	}
);

/**
 * Usage:
 *   wp mankai jobs-status
 *   wp mankai jobs-status --failed [--queue=<name>] [--limit=<n>]
 */
WP_CLI::add_command(
	'mankai jobs-status',
	function ( $args, $assoc_args ) {
		// Audit A6-30: this listed 'automation', 'email_retry' and the phantom queue
		// email_receipt_retry, which nothing enqueues or claims, while hiding
		// mail_retry and the conversation queues - the ones that actually back
		// up when mail or notification delivery breaks. mankai_portal_jobs_queues()
		// is now the single list, shared with the System Health check.
		foreach ( mankai_portal_jobs_queues() as $queue ) {
			WP_CLI::line( $queue . ': ' . wp_json_encode( mankai_portal_jobs_counts( $queue ) ) );
		}

		// Audit B5-24: counts said jobs had died but never which or why. --failed
		// lists them read-only, across every queue (including rows left in a queue
		// no longer registered), with the same retry verdict System Health shows.
		// Payloads are never printed: they can hold an address or an email body.
		if ( empty( $assoc_args['failed'] ) ) {
			return;
		}
		$limit = isset( $assoc_args['limit'] ) ? max( 1, min( 100, absint( $assoc_args['limit'] ) ) ) : 20;
		$only  = isset( $assoc_args['queue'] ) ? sanitize_key( (string) $assoc_args['queue'] ) : '';
		$rows  = mankai_portal_jobs_recent_failed( $limit, $only );
		if ( ! $rows ) {
			WP_CLI::line( 'failed: none' );
			return;
		}
		foreach ( $rows as $row ) {
			$check = mankai_portal_jobs_retry_check( $row );
			WP_CLI::line(
				sprintf(
					'failed #%d %s attempts=%d/%d entity=%d updated=%s UTC error="%s" -> %s',
					(int) $row['id'],
					sanitize_key( (string) $row['queue'] ),
					(int) $row['attempts'],
					(int) $row['max_attempts'],
					(int) $row['entity_id'],
					(string) $row['updated_at'],
					str_replace( array( "\r", "\n" ), ' ', (string) $row['last_error'] ),
					$check['retryable']
						? 'retryable: wp mankai jobs-retry ' . (int) $row['id']
						: 'not retryable: ' . $check['reason']
				)
			);
		}
	}
);

/**
 * Usage:
 *   wp mankai jobs-retry <job_id>
 *
 * Re-queues ONE failed job through mankai_portal_jobs_retry(): the same safety
 * policy, idempotency and activity-log entry as the System Health Retry button.
 * There is deliberately no bulk or automatic form.
 */
WP_CLI::add_command(
	'mankai jobs-retry',
	function ( $args ) {
		$job_id = absint( $args[0] ?? 0 );
		if ( ! $job_id ) {
			WP_CLI::error( 'Usage: wp mankai jobs-retry <job_id>' );
		}
		$result = mankai_portal_jobs_retry(
			$job_id,
			array(
				'actor_user_id' => function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0,
				'source'        => 'wp_cli',
			)
		);
		if ( ! empty( $result['changed'] ) ) {
			WP_CLI::success( sprintf( 'Job #%d (%s) re-queued; logged to the activity log.', $job_id, $result['queue'] ) );
			return;
		}
		if ( ! empty( $result['ok'] ) ) {
			WP_CLI::warning( sprintf( 'Job #%d: %s', $job_id, $result['message'] ) );
			return;
		}
		WP_CLI::error( sprintf( 'Job #%d not retried (%s): %s', $job_id, $result['code'], $result['message'] ) );
	}
);

/**
 * Usage:
 *   wp mankai migrate-private-media
 *   wp mankai migrate-private-media --stage=dry_run --mode=physical
 *   wp mankai migrate-private-media --stage=classify --mode=physical --batch=50
 *   wp mankai migrate-private-media-rollback --physical
 */
WP_CLI::add_command(
	'mankai migrate-private-media',
	function ( $args, $assoc_args ) {
		if ( ! function_exists( 'mankai_private_media_migration_run_batch' ) ) {
			WP_CLI::error( 'Private-media migration module is not loaded.' );
		}

		$stage = sanitize_key( (string) ( $assoc_args['stage'] ?? '' ) );
		$mode  = sanitize_key( (string) ( $assoc_args['mode'] ?? '' ) );
		$batch = isset( $assoc_args['batch'] ) ? max( 1, absint( $assoc_args['batch'] ) ) : 100;

		if ( $stage || $mode ) {
			if ( ! function_exists( 'mankai_private_media_migration_begin' ) ) {
				WP_CLI::error( 'Private-media migration begin() is not available.' );
			}
			mankai_private_media_migration_begin(
				array(
					'stage' => $stage ? $stage : 'classify',
					'mode'  => $mode ? $mode : 'physical',
				)
			);
			WP_CLI::log( 'Started stage=' . ( $stage ? $stage : 'classify' ) . ' mode=' . ( $mode ? $mode : 'physical' ) );
		}

		$guard    = 0;
		$st_stage = '';
		do {
			$state    = mankai_private_media_migration_run_batch( $batch );
			$status   = (string) ( $state['status'] ?? '' );
			$st_stage = (string) ( $state['stage'] ?? '' );
			WP_CLI::line( 'batch: ' . wp_json_encode( $state ) );
			$guard++;
			if ( 'failed' === $status ) {
				WP_CLI::error( 'Migration paused with failures (safe to re-run after fixing sources). last_error=' . ( $state['last_error'] ?? '' ) );
			}
			if ( 'complete' === $status && 'dry_run' === $st_stage ) {
				WP_CLI::success( 'Dry run complete. Candidates=' . (int) ( $state['dry_run_candidates'] ?? 0 ) . '. Next: --stage=classify --mode=physical' );
				return;
			}
		} while ( 'complete' !== $status && $guard < 10000 );

		if ( 'complete' === $status ) {
			WP_CLI::success( 'Private-media migration complete (stage=' . $st_stage . ').' );
		} else {
			WP_CLI::error( 'Migration did not report completion (safe to re-run).' );
		}
	}
);

WP_CLI::add_command(
	'mankai migrate-private-media-rollback',
	function ( $args, $assoc_args ) {
		$physical = ! empty( $assoc_args['physical'] );
		$batch    = isset( $assoc_args['batch'] ) ? max( 1, absint( $assoc_args['batch'] ) ) : 100;
		$guard    = 0;

		if ( $physical ) {
			if ( ! function_exists( 'mankai_private_media_migration_rollback_physical_batch' ) ) {
				WP_CLI::error( 'Physical rollback is not available.' );
			}
			do {
				$result = mankai_private_media_migration_rollback_physical_batch( $batch );
				WP_CLI::line( 'physical-rollback: ' . wp_json_encode( $result ) );
				$guard++;
			} while ( ( (int) ( $result['restored'] ?? 0 ) + (int) ( $result['failed'] ?? 0 ) ) > 0 && $guard < 10000 );
			WP_CLI::success( 'Physical path rollback finished (private flags retained).' );
			return;
		}

		if ( ! function_exists( 'mankai_private_media_migration_rollback_batch' ) ) {
			WP_CLI::error( 'Shadow rollback is not available.' );
		}
		do {
			$n = mankai_private_media_migration_rollback_batch( $batch );
			WP_CLI::line( 'shadow-rollback unflagged=' . (int) $n );
			$guard++;
		} while ( $n > 0 && $guard < 10000 );
		WP_CLI::success( 'Shadow flag rollback finished.' );
	}
);

WP_CLI::add_command(
	'mankai migrate-gallery',
	function ( $args ) {
		if ( ! function_exists( 'mankai_gallery_migrate_gallery' ) ) {
			WP_CLI::error( 'Gallery storage migration module is not loaded.' );
		}
		$gallery_id = absint( $args[0] ?? 0 );
		if ( ! $gallery_id ) {
			WP_CLI::error( 'Usage: wp mankai migrate-gallery <gallery_id>' );
		}
		$result = mankai_gallery_migrate_gallery( $gallery_id );
		WP_CLI::line( wp_json_encode( $result ) );
		WP_CLI::success( 'Gallery migration ran (idempotent; safe to re-run).' );
	}
);

/**
 * Shadow-copy gallery attachments into blob dirs. Leaves attachment_id.
 * Does not delete Media Library posts. Resumable (skips rows that already
 * have blob_id). Rollback deletes the copied blob dirs and clears blob_id.
 */
WP_CLI::add_command(
	'mankai migrate-gallery-blobs',
	function ( $args, $assoc_args ) {
		if ( ! function_exists( 'mankai_gallery_migrate_blobs_run' ) ) {
			WP_CLI::error( 'Gallery blob migration module is not loaded.' );
		}
		$result = mankai_gallery_migrate_blobs_run(
			array(
				'gallery' => isset( $assoc_args['gallery'] ) ? absint( $assoc_args['gallery'] ) : 0,
				'batch'   => isset( $assoc_args['batch'] ) ? absint( $assoc_args['batch'] ) : 50,
			)
		);
		WP_CLI::line( wp_json_encode( $result ) );
		if ( ! empty( $result['failed'] ) ) {
			WP_CLI::warning( 'Some rows failed (attachments were not deleted). Safe to re-run.' );
		}
		WP_CLI::success(
			sprintf(
				'Migrated %d, skipped %d, failed %d.',
				(int) ( $result['migrated'] ?? 0 ),
				(int) ( $result['skipped'] ?? 0 ),
				(int) ( $result['failed'] ?? 0 )
			)
		);
	}
);

WP_CLI::add_command(
	'mankai migrate-gallery-blobs-rollback',
	function ( $args, $assoc_args ) {
		if ( ! function_exists( 'mankai_gallery_migrate_blobs_rollback_run' ) ) {
			WP_CLI::error( 'Gallery blob migration module is not loaded.' );
		}
		$result = mankai_gallery_migrate_blobs_rollback_run(
			array(
				'gallery' => isset( $assoc_args['gallery'] ) ? absint( $assoc_args['gallery'] ) : 0,
			)
		);
		WP_CLI::line( wp_json_encode( $result ) );
		WP_CLI::success(
			sprintf(
				'Cleared %d blob_id(s) and deleted %d copied blob dir(s). Attachments were not deleted.',
				(int) ( $result['cleared'] ?? 0 ),
				(int) ( $result['deleted_dirs'] ?? 0 )
			)
		);
	}
);

WP_CLI::add_command(
	'mankai rollups-backfill',
	function () {
		$total = 0;
		do {
			$done   = mankai_portal_rollup_backfill_step( 500 );
			$total += $done;
			WP_CLI::line( "backfilled {$done} entities…" );
		} while ( $done > 0 );
		WP_CLI::success( "Rollup backfill complete ({$total} entities)." );
	}
);
