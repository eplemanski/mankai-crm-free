<?php
/**
 * Workflow steps and email retries still waiting to run for a person.
 *
 * A workflow step with a delay, or after a Wait, is queued and runs later (src/features/workflows/).
 * It is stored with the record it runs against and the trigger's context, which can carry the
 * client's account number and email address. A workflow email that failed once, or a receipt that
 * did, is queued to be tried again, against the record it was about. Left alone, a step or retry
 * queued before an erase would still run after it, and a delayed "send a message" would write to an
 * address the person asked to be forgotten from. So the erase deletes the jobs still queued for the
 * person: the ones for their records, and the ones whose context holds their address, in the job
 * queue and in the older option queues the engine falls back to (and the copies it kept of them).
 *
 * There is no export for this unit. A queued step is an instruction about the future, not
 * information held about the person: the records it points at, and the address, are in the
 * exports of the units that keep them.
 *
 * This runs before the inquiries are deleted, because an inquiry is one of the records a step points at.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'post-specs.php' );

/**
 * The ids of the records a queued job can run against that are the person's: their inquiries,
 * sessions, quotes, invoices, payments (a print order's confirmation retry is queued against its
 * payment) and galleries.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return int[]
 */
function mankai_privacy_workflow_record_ids( array $subject ) {
	$specs = mankai_privacy_post_unit_specs();
	$ids   = $subject['lead_ids'];
	foreach ( array( 'sessions', 'quotes', 'invoices', 'payments' ) as $unit ) {
		$ids = array_merge( $ids, mankai_privacy_post_ids( $specs[ $unit ]['types'], $subject, $specs[ $unit ]['keys'] ) );
	}
	$ids = array_merge( $ids, mankai_privacy_post_ids( array( mankai_privacy_cpt( 'MANKAI_PORTAL_GALLERY_CPT', 'mankai_crm_gallery' ) ), $subject, array( 'user' => 'client_user_id' ) ) );
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * The job queues whose jobs run against one of the person's records, or carry their address in
 * the context the job was queued with. These are deleted with the person's records.
 *
 *  - automation: a delayed workflow step (the record is the entity, the trigger's context holds the address).
 *  - email_retry: a workflow email that failed once and is tried again; the address is looked up from
 *    the record when it runs, so it is found by the record.
 *  - email_receipt_retry: a payment receipt that failed to send (the entity is the session or invoice).
 *  - print_order_confirmation_retry: a print order confirmation that failed to send (the entity is the payment).
 *
 * The other queues are left alone on purpose. mail_retry holds a whole message and is deleted by
 * address with the email history (messages-erase.php). The conv_* queues (mankai_portal_jobs_queues())
 * hold only conversation and participant ids, and the participant row they send to is blanked by the
 * messages erase, so they find no address to send to; in a conversation shared with someone else the
 * same queue also holds that other person's notices. cp_push belongs to the staff's own phones.
 *
 * @return string[] Queue names.
 */
function mankai_privacy_record_job_queues() {
	return array( 'automation', 'email_retry', 'email_receipt_retry', 'print_order_confirmation_retry' );
}

/**
 * Deletes the person's jobs from the job queue.
 *
 * @param array<string,mixed> $subject    From mankai_privacy_subject().
 * @param int[]               $record_ids From mankai_privacy_workflow_record_ids().
 * @return int Rows deleted.
 */
function mankai_privacy_erase_workflow_jobs( array $subject, array $record_ids ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_portal_jobs_table' ) ) {
		return 0;
	}
	$removed = 0;
	$queues  = mankai_privacy_record_job_queues();
	$in_q    = implode( ', ', array_fill( 0, count( $queues ), '%s' ) );
	// The address is stored JSON-encoded in the context, the way the engine's own lookups read it. The
	// closing quote is part of the pattern, so ava@x.test does not take ava@x.test.au with it.
	$like = '%' . $wpdb->esc_like( '"client_email":' . wp_json_encode( $subject['email'] ) ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in_q is a list of %s.
	$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE queue IN ({$in_q}) AND payload LIKE %s", array_merge( array( mankai_portal_jobs_table() ), $queues, array( $like ) ) ) );
	foreach ( array_chunk( $record_ids, 200 ) as $chunk ) {
		$in = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $in_q and $in are lists of %s and %d.
		$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE queue IN ({$in_q}) AND entity_id IN ({$in})", array_merge( array( mankai_portal_jobs_table() ), $queues, $chunk ) ) );
	}
	return $removed;
}

/**
 * The options the engine falls back to when the job table is not there, and the copies it keeps of
 * them when it moves them into the table.
 *
 * @return string[] Option names whose constants are defined.
 */
function mankai_privacy_workflow_option_names() {
	$names = array();
	foreach ( array( 'MANKAI_PORTAL_OPT_AUTOMATION_QUEUE', 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE' ) as $constant ) {
		if ( defined( $constant ) ) {
			$names[] = (string) constant( $constant );
			$names[] = (string) constant( $constant ) . '_migrated_backup';
		}
	}
	return $names;
}

/**
 * Takes the person's steps and email retries out of the option queues the engine falls back to when
 * the job table is not there, and out of the copies it kept when it moved them into the table.
 *
 * @param array<string,mixed> $subject    From mankai_privacy_subject().
 * @param int[]               $record_ids From mankai_privacy_workflow_record_ids().
 * @return int Items removed.
 */
function mankai_privacy_erase_workflow_option_queue( array $subject, array $record_ids ) {
	$removed = 0;
	foreach ( mankai_privacy_workflow_option_names() as $option ) {
		$queue = get_option( $option, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			continue;
		}
		$kept = array();
		foreach ( $queue as $item ) {
			$item  = is_array( $item ) ? $item : array();
			$email = strtolower( trim( (string) ( $item['context']['client_email'] ?? '' ) ) );
			if ( in_array( (int) ( $item['entity_id'] ?? 0 ), $record_ids, true ) || ( '' !== $email && $email === $subject['email'] ) ) {
				continue;
			}
			$kept[] = $item;
		}
		if ( count( $kept ) === count( $queue ) ) {
			continue;
		}
		update_option( $option, $kept, false );
		$removed += count( $queue ) - count( $kept );
	}
	return $removed;
}

/**
 * The workflow steps erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything is done on the first.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_workflows( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	if ( '' === $subject['email'] ) {
		return mankai_privacy_erase_result( false, false, array(), true );
	}
	$ids     = mankai_privacy_workflow_record_ids( $subject );
	$removed = mankai_privacy_erase_workflow_jobs( $subject, $ids ) + mankai_privacy_erase_workflow_option_queue( $subject, $ids );
	$message = $removed ? __( 'Workflow steps and email retries still waiting to run for this person (a delayed email or message, say) were cancelled, so nothing is sent to them after the erase.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( (bool) $removed, false, array( $message ), true );
}
