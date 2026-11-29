<?php
/**
 * The move's controls: the panel under System Health's "Private media vault" row, the admin-ajax
 * door the panel calls (staff only), and the WP-Cron hook that carries on when the page is closed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_MOVE_HOOK  = 'mankai_private_media_move_tick';
const MANKAI_PRIVATE_MEDIA_MOVE_NONCE = 'mankai_private_media_move';

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_private_media_move', 'mankai_private_media_move_ajax' );
	add_action( MANKAI_PRIVATE_MEDIA_MOVE_HOOK, 'mankai_private_media_move_cron' );
}

/**
 * Schedules the next background batch (once).
 *
 * @param int $delay Seconds from now.
 * @return void
 */
function mankai_private_media_move_schedule( $delay ) {
	if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( MANKAI_PRIVATE_MEDIA_MOVE_HOOK ) ) {
		wp_schedule_single_event( time() + max( 0, (int) $delay ), MANKAI_PRIVATE_MEDIA_MOVE_HOOK );
	}
}

/**
 * WP-Cron: one batch, only inside a cron request (never inside a page someone is loading).
 *
 * @return void
 */
function mankai_private_media_move_cron() {
	if ( function_exists( 'wp_doing_cron' ) && ! wp_doing_cron() ) {
		return;
	}
	mankai_private_media_move_run_batch();
}

/**
 * Admin-ajax: status, start, start_anyway, stay, step, retry, cancel, undo. Staff with manage_options only (the nonce
 * and the capability are checked before any op). start_anyway is the explicit choice the move asks for when it would
 * make things weaker (mankai_private_media_move_start_checked()).
 *
 * @return void
 */
function mankai_private_media_move_ajax() {
	check_ajax_referer( MANKAI_PRIVATE_MEDIA_MOVE_NONCE, 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ), 403 );
	}
	$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'status';
	$result = array();
	switch ( $op ) {
		case 'start':
		case 'start_anyway':
			$result = mankai_private_media_move_start_checked( 'start_anyway' === $op );
			break;
		case 'undo':
			$result = mankai_private_media_move_start( 'undo' );
			break;
		case 'retry':
			$result = mankai_private_media_move_retry();
			break;
		case 'cancel':
			$result = mankai_private_media_move_cancel();
			break;
		case 'step':
			mankai_private_media_move_run_batch();
			break;
	}
	$job = mankai_private_media_move_state();
	wp_send_json_success(
		array(
			'html'   => mankai_private_media_move_panel_html( isset( $result['error'] ) ? (string) $result['error'] : '' ),
			'active' => mankai_private_media_move_is_active( $job ),
		) + ( isset( $result['error'] ) && 'confirm_weaker' === $result['error'] ? array( 'confirm' => mankai_private_media_move_confirm_words() ) : array() )
	);
}

/**
 * Prints the panel and its script (System Health, inside the private_media_root row).
 *
 * @return void
 */
function mankai_private_media_move_panel() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$body = mankai_private_media_move_panel_html();
	if ( '' === $body ) {
		return;
	}
	$job = mankai_private_media_move_state();
	echo '<div class="cp-syshealth-test cp-pm-move" data-active="' . esc_attr( mankai_private_media_move_is_active( $job ) ? '1' : '0' ) . '" aria-live="polite">' . wp_kses_post( $body ) . '</div>';
	if ( function_exists( 'mankai_portal_print_script_file' ) ) {
		mankai_portal_print_script_file(
			'mankai-private-storage-move',
			'assets/js/private-storage-move.js',
			array(
				'mankaiPrivateStorageMove' => array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( MANKAI_PRIVATE_MEDIA_MOVE_NONCE ),
					'error' => __( 'The server did not answer. The move carries on in the background; reload this page to see where it is.', 'mankai-crm' ),
				),
			)
		);
	}
}

/**
 * The panel's inside: what the folder is, where a move stands, and the buttons that apply.
 *
 * @param string $error Reason code from the last button press, if it was refused.
 * @return string Escaped HTML, '' when there is nothing to show.
 */
function mankai_private_media_move_panel_html( $error = '' ) {
	$job   = mankai_private_media_move_state();
	$root  = mankai_private_media_legacy_root();
	$lines = array();
	if ( '' !== $error ) {
		$lines[] = mankai_private_media_move_reason_text( $error, '' );
	}
	$buttons = array();
	$status  = (string) $job['status'];
	if ( 'confirm_weaker' === $error ) {
		$lines[] = '';
		return mankai_private_media_move_choice_html( $lines );
	}
	if ( mankai_private_media_move_is_active( $job ) ) {
		$lines[]   = mankai_private_media_move_progress_text( $job );
		$buttons[] = empty( $job['switched'] ) ? 'cancel' : '';
	} elseif ( 'stopped' === $status ) {
		$lines[] = mankai_private_media_move_reason_text( (string) $job['reason'], (string) ( $job['detail'] ?? '' ) );
		$lines[] = empty( $job['switched'] ) ? __( 'Your site still reads older files from the old folder; nothing was switched.', 'mankai-crm' ) : '';
		$buttons = array( 'retry', empty( $job['switched'] ) ? 'cancel' : '' );
	} elseif ( 'done' === $status ) {
		$lines[] = mankai_private_media_move_report_text( $job );
	} elseif ( 'cancelled' === $status ) {
		$lines[] = __( 'The move was cancelled before the switch. Your site still reads older files from the old folder. Copies already made stay in the new folder and are reused by the next move.', 'mankai-crm' );
	}
	if ( ! mankai_private_media_move_is_active( $job ) && 'stopped' !== $status ) {
		$buttons = array_merge( $buttons, mankai_private_media_move_idle_buttons( $root, $lines ) );
	}
	$lines   = array_filter( $lines, 'strlen' );
	$buttons = array_filter( $buttons, 'strlen' );
	if ( ! $lines && ! $buttons ) {
		return '';
	}
	$html = '';
	foreach ( $lines as $line ) {
		$html .= '<span class="cp-syshealth-detail-note">' . esc_html( $line ) . '</span>';
	}
	$html .= mankai_private_media_move_lists_html( $job );
	foreach ( $buttons as $op ) {
		$html .= mankai_private_media_move_button_html( $op );
	}
	return $html;
}

/**
 * Buttons when no job is running, plus the line that explains them.
 *
 * @param string   $root  Folder in use.
 * @param string[] $lines Panel lines (changed in place).
 * @return string[] Button ops.
 */
function mankai_private_media_move_idle_buttons( $root, array &$lines ) {
	if ( '' === mankai_private_media_move_blocker( 'move' ) ) {
		$lines[] = sprintf(
			/* translators: %s: absolute folder path on the server */
			__( 'Older client files are still in %s, outside the uploads folder. Your site only reads them there; new files already go to the protected folder in uploads. Move copies every old file into that folder, checks each copy, and stops reading the old folder only when all of them are there. The old folder is left exactly as it is: delete it yourself later. Your site keeps working while it runs.', 'mankai-crm' ),
			mankai_private_media_masked_path( $root )
		);
		return array( 'start' );
	}
	if ( '' === mankai_private_media_move_blocker( 'undo' ) ) {
		$lines[] = sprintf(
			/* translators: %s: absolute folder path on the server */
			__( 'The old folder is still at %s. Undo copies back anything new and points the site at it again. Delete the old folder by hand once you have checked your galleries; Undo is not offered after that.', 'mankai-crm' ),
			mankai_private_media_masked_path( mankai_private_media_move_previous_root() )
		);
		return array( 'undo' );
	}
	return array();
}

/**
 * One panel button.
 *
 * @param string $op start|undo|retry|cancel.
 * @return string Escaped HTML.
 */
function mankai_private_media_move_button_html( $op ) {
	$labels = array(
		'start'        => __( 'Move files to the uploads folder', 'mankai-crm' ),
		'stay'         => __( 'Stay where I am', 'mankai-crm' ),
		'start_anyway' => __( 'Move anyway', 'mankai-crm' ),
		'undo'         => __( 'Undo the move', 'mankai-crm' ),
		'retry'        => __( 'Try again', 'mankai-crm' ),
		'cancel'       => __( 'Cancel', 'mankai-crm' ),
	);
	if ( ! isset( $labels[ $op ] ) ) {
		return '';
	}
	$class = in_array( $op, array( 'start', 'stay' ), true ) ? 'crm-btn crm-btn--primary crm-btn--sm' : 'crm-btn crm-btn--secondary crm-btn--sm';
	return '<button type="button" class="' . esc_attr( $class ) . '" data-pm-move="' . esc_attr( $op ) . '">' . esc_html( $labels[ $op ] ) . '</button>';
}

/**
 * The short lists under the panel: files that failed, were skipped, or left the old folder.
 *
 * @param array<string,mixed> $job Job.
 * @return string Escaped HTML.
 */
function mankai_private_media_move_lists_html( array $job ) {
	$heads = array(
		'failed'   => __( 'Not copied:', 'mankai-crm' ),
		'skipped'  => __( 'Skipped (files a web server could run are never copied):', 'mankai-crm' ),
		'vanished' => __( 'Gone from the old folder during the move:', 'mankai-crm' ),
	);
	$html  = '';
	foreach ( $heads as $key => $head ) {
		$items = isset( $job['lists'][ $key ] ) ? (array) $job['lists'][ $key ] : array();
		if ( ! $items ) {
			continue;
		}
		$html .= '<span class="cp-syshealth-detail-note">' . esc_html( $head ) . '</span><ul class="cp-syshealth-detail-note">';
		foreach ( $items as $item ) {
			$why   = '' !== (string) $item[1] ? ' (' . (string) $item[1] . ')' : '';
			$html .= '<li>' . esc_html( (string) $item[0] . $why ) . '</li>';
		}
		$html .= '</ul>';
	}
	return $html;
}

/**
 * Where a running job stands.
 *
 * @param array<string,mixed> $job Job.
 * @return string
 */
function mankai_private_media_move_progress_text( array $job ) {
	$status = (string) $job['status'];
	if ( 'scanning' === $status ) {
		return __( 'Listing the files in the old folder…', 'mankai-crm' );
	}
	if ( 'checking' === $status ) {
		return __( 'Checking every copy against the old folder…', 'mankai-crm' );
	}
	if ( 'switching' === $status ) {
		return __( 'Every file is copied and checked. Switching the site to the new folder…', 'mankai-crm' );
	}
	if ( 'catching_up' === $status ) {
		return __( 'Switched. Waiting two minutes, then copying anything saved to the old folder during the switch…', 'mankai-crm' );
	}
	return sprintf(
		/* translators: 1: files done, 2: files in all, 3: size done, 4: size in all */
		__( 'Copying: %1$s of %2$s files (%3$s of %4$s). Keep this page open to go faster; it carries on in the background when you close it.', 'mankai-crm' ),
		number_format_i18n( (int) $job['copied'] + (int) $job['already'] ),
		number_format_i18n( (int) $job['total'] ),
		size_format( (int) $job['done_b'] ),
		size_format( (int) $job['bytes'] )
	);
}

/**
 * The finished job's report.
 *
 * @param array<string,mixed> $job Job.
 * @return string
 */
function mankai_private_media_move_report_text( array $job ) {
	$head = 'undo' === $job['mode']
		? __( 'Undone: the site uses the old folder again.', 'mankai-crm' )
		: __( 'Moved: client files are now in the uploads folder.', 'mankai-crm' );
	return $head . ' ' . sprintf(
		/* translators: 1: files found, 2: copied, 3: already there, 4: skipped, 5: gone during the move, 6: attachments updated */
		__( 'Found %1$s files: %2$s copied and checked, %3$s already there, %4$s skipped, %5$s gone from the old folder during the move. %6$s attachment records updated.', 'mankai-crm' ),
		number_format_i18n( (int) $job['total'] ),
		number_format_i18n( (int) $job['copied'] ),
		number_format_i18n( (int) $job['already'] ),
		number_format_i18n( (int) $job['skipped'] ),
		number_format_i18n( (int) $job['vanished'] ),
		number_format_i18n( (int) ( $job['rewritten'] ?? 0 ) )
	);
}

/**
 * What a stop or a refusal means, in the studio's words.
 *
 * @param string $reason Reason code.
 * @param string $detail Path, count, or "needed|free".
 * @return string
 */
function mankai_private_media_move_reason_text( $reason, $detail ) {
	if ( 'confirm_weaker' === $reason ) {
		return mankai_private_media_move_confirm_words()['message'] . ' ' . mankai_private_media_access_advice( 'open' === mankai_private_media_access_status( false, true ) ? 'open' : 'unknown' );
	}
	$sizes = explode( '|', $detail . '|' );
	$where = mankai_private_media_masked_path( $detail );
	$texts = array(
		'filtered'          => __( 'This site\'s code sets the private folder (the mankai_private_media_storage_root filter), so it can\'t be moved from here.', 'mankai-crm' ),
		'running'           => __( 'A move is already running.', 'mankai-crm' ),
		'already'           => __( 'Client files are already in the uploads folder.', 'mankai-crm' ),
		'uploads'           => '' !== mankai_private_media_uploads_problem() ? mankai_private_media_uploads_problem() : __( 'The uploads folder can\'t be used.', 'mankai-crm' ),
		'no_undo'           => __( 'There is no old folder to go back to.', 'mankai-crm' ),
		'not_stopped'       => __( 'There is nothing to try again.', 'mankai-crm' ),
		'not_cancellable'   => __( 'The site has already switched; use Undo instead.', 'mankai-crm' ),
		/* translators: %s: absolute folder path */
		'source_missing'    => sprintf( __( 'The old folder isn\'t at %s any more. If the site moved to another server, start the move again there.', 'mankai-crm' ), $where ),
		/* translators: %s: absolute folder path */
		'source_unreadable' => sprintf( __( 'WordPress can\'t read the old folder %s.', 'mankai-crm' ), $where ),
		/* translators: %s: absolute folder path */
		'target_unwritable' => sprintf( __( 'WordPress can\'t write to %s. Ask your host to make the uploads folder writable.', 'mankai-crm' ), $where ),
		/* translators: 1: space needed, 2: space free */
		'disk_space'        => sprintf( __( 'Not enough disk space: the copies need about %1$s and %2$s is free. Free up space or ask your host for more, then try again.', 'mankai-crm' ), $sizes[0], $sizes[1] ),
		'disk_full'         => __( 'The disk filled up during the copy. Free up space, then try again; it carries on where it stopped.', 'mankai-crm' ),
		/* translators: %s: number of files */
		'could_not_copy'    => sprintf( __( '%s files couldn\'t be copied after several tries (listed below).', 'mankai-crm' ), $detail ),
		/* translators: %s: number of files */
		'source_shrinking'  => sprintf( __( '%s files disappeared from the old folder during the move, which looks like a disk problem rather than deleted galleries. Nothing was switched.', 'mankai-crm' ), $detail ),
	);
	return isset( $texts[ $reason ] ) ? $texts[ $reason ] : __( 'The move stopped.', 'mankai-crm' );
}

/**
 * Starts the move from the button, after the choice when the move would make things weaker: files that are outside
 * the web root (where nothing can fetch them) going to the uploads folder, where this server is open to direct requests
 * or could not be checked (private-media/access-check.php). Without the explicit choice nothing starts.
 *
 * @param bool $accepted Whether the request carries "Move anyway".
 * @return array<string,mixed> The new job, or array( 'error' => reason code ).
 */
function mankai_private_media_move_start_checked( $accepted ) {
	if ( ! $accepted && '' === mankai_private_media_move_blocker( 'move' ) && mankai_private_media_move_makes_weaker() ) {
		return array( 'error' => 'confirm_weaker' );
	}
	return mankai_private_media_move_start( 'move' );
}

/**
 * Whether moving would put files that cannot be reached from the web where this server may hand them out: the folder in
 * use is outside the web root and the test of the uploads folder does not say blocked. A folder that is already
 * reachable from the web (the wp-content fallback) loses nothing by moving.
 *
 * @return bool
 */
function mankai_private_media_move_makes_weaker() {
	return 'outside' === mankai_private_media_access_reach() && 'blocked' !== mankai_private_media_access_status( true, true );
}

/**
 * The words of the question, for the dialog and the panel.
 *
 * @return array{title:string,message:string,ok:string,cancel:string}
 */
function mankai_private_media_move_confirm_words() {
	return array(
		'title'   => __( 'Move your files into the uploads folder?', 'mankai-crm' ),
		'message' => __( 'Your client files are in a folder outside your website, where they cannot be reached at all. Moving them puts them in the uploads folder, where on this server they would be protected only by a long random folder name until the server rule is added. Staying where you are is fine.', 'mankai-crm' ),
		'ok'      => __( 'Move anyway', 'mankai-crm' ),
		'cancel'  => __( 'Stay where I am', 'mankai-crm' ),
	);
}

/**
 * The panel while the question is open: the lines, then "Stay where I am" (the default) and "Move anyway".
 *
 * @param string[] $lines Panel lines.
 * @return string Escaped HTML.
 */
function mankai_private_media_move_choice_html( array $lines ) {
	$html = '';
	foreach ( array_filter( $lines, 'strlen' ) as $line ) {
		$html .= '<span class="cp-syshealth-detail-note">' . esc_html( $line ) . '</span>';
	}
	return $html . mankai_private_media_move_button_html( 'stay' ) . mankai_private_media_move_button_html( 'start_anyway' );
}
