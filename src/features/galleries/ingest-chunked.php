<?php
/**
 * Chunked, resumable uploads for the gallery editor (assets/js/gallery-editor-upload.js): big
 * photos and videos go up in pieces small enough for any host, a dropped connection resumes
 * where it stopped, and adding the same file again after a reload carries on with it.
 *
 * AJAX, staff only. Every action checks the mankai_gallery_ingest nonce, manage_options and that the
 * gallery exists; an action on an upload also checks its id (32 letters and digits) and that it
 * belongs to the same user and gallery.
 * - mankai_gallery_upload_start: name, size, type, last_modified. Checks the type, the kind's size
 *   limit and free disk space; answers id, offset (0, or how far a matching upload got) and the
 *   chunk size.
 * - mankai_gallery_upload_chunk: id, offset, chunk (a file). Appended under an exclusive lock; a wrong
 *   offset answers 409 with the real one.
 * - mankai_gallery_upload_status: id. Answers offset and size.
 * - mankai_gallery_upload_finish: id. Checks the whole file's content and stores it
 *   (mankai_gallery_ingest_store()); answers what a one-request upload does.
 * - mankai_gallery_upload_abort: id. Deletes the upload.
 *
 * An upload lives in {gallery storage}/.tmp/up-{id}/: state.json (who, which gallery, the file's
 * name, size, type and last change) and data.part. Uploads untouched for a day are deleted on the
 * three-hourly cron.
 *
 * Loaded from ingest.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An upload id: 32 letters and digits.
 */
const MANKAI_GALLERY_UPLOAD_ID_PATTERN = '/^[A-Za-z0-9]{32}\z/';

/**
 * The largest chunk asked for, in bytes (8 MB).
 */
const MANKAI_GALLERY_UPLOAD_MAX_CHUNK = 8388608;

/**
 * Seconds without a chunk after which an upload is deleted.
 */
const MANKAI_GALLERY_UPLOAD_STALE_SECONDS = 86400;

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_gallery_upload_start', 'mankai_gallery_upload_ajax_start' );
	add_action( 'wp_ajax_mankai_gallery_upload_chunk', 'mankai_gallery_upload_ajax_chunk' );
	add_action( 'wp_ajax_mankai_gallery_upload_status', 'mankai_gallery_upload_ajax_status' );
	add_action( 'wp_ajax_mankai_gallery_upload_finish', 'mankai_gallery_upload_ajax_finish' );
	add_action( 'wp_ajax_mankai_gallery_upload_abort', 'mankai_gallery_upload_ajax_abort' );
	add_action( 'mankai_portal_webhook_cron', 'mankai_gallery_upload_sweep' );
}

/**
 * The chunk size to ask for: what one request may carry on this host, less room for the form
 * fields, and never more than 8 MB. The editor halves it when a request is still too big (413).
 *
 * @return int Bytes.
 */
function mankai_gallery_upload_chunk_size() {
	$max  = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
	$size = MANKAI_GALLERY_UPLOAD_MAX_CHUNK;
	if ( $max > 0 ) {
		$size = $max > 131072 ? $max - 65536 : (int) ( $max * 3 / 4 );
	}
	$size = function_exists( 'apply_filters' ) ? (int) apply_filters( 'mankai_gallery_upload_chunk_bytes', $size ) : $size;
	return max( 16384, min( $size, MANKAI_GALLERY_UPLOAD_MAX_CHUNK ) );
}

/**
 * The folder of one upload, when its id is well formed.
 *
 * @param string $id Upload id.
 * @return string '' when the id is malformed or there is no private storage.
 */
function mankai_gallery_upload_dir( $id ) {
	$id = (string) $id;
	if ( ! preg_match( MANKAI_GALLERY_UPLOAD_ID_PATTERN, $id ) ) {
		return '';
	}
	$tmp = mankai_gallery_ingest_tmp_dir();
	return '' === $tmp ? '' : $tmp . '/up-' . $id;
}

/**
 * An upload's state (state.json), or null when it isn't there.
 *
 * @param string $dir Upload folder.
 * @return array<string,mixed>|null
 */
function mankai_gallery_upload_state( $dir ) {
	$file = (string) $dir . '/state.json';
	if ( '' === (string) $dir || ! is_file( $file ) ) {
		return null;
	}
	$state = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small private state file.
	return is_array( $state ) && ! empty( $state['user_id'] ) ? $state : null;
}

/**
 * Bytes received so far.
 *
 * @param string $dir Upload folder.
 * @return int
 */
function mankai_gallery_upload_received( $dir ) {
	$file = (string) $dir . '/data.part';
	clearstatcache( true, $file );
	return is_file( $file ) ? (int) filesize( $file ) : 0;
}

/**
 * Whether a file came in with this request (a real HTTP upload).
 *
 * @param string $path Temporary path PHP gave it.
 * @return bool
 */
function mankai_gallery_upload_is_http_upload( $path ) {
	return '' !== (string) $path && is_uploaded_file( (string) $path );
}

/**
 * Send a JSON error and end the request.
 *
 * @param string              $code    Short code.
 * @param string              $message What went wrong, in words for staff.
 * @param int                 $status  HTTP status.
 * @param array<string,mixed> $extra   More fields (offset for a 409).
 * @return void
 */
function mankai_gallery_upload_fail( $code, $message, $status, array $extra = array() ) {
	wp_send_json_error(
		array_merge(
			array(
				'code'    => (string) $code,
				'message' => (string) $message,
			),
			$extra
		),
		(int) $status
	);
}

/**
 * The checks every upload action starts with: nonce, capability, gallery; with $existing, also the
 * upload's id, that it exists, and that it belongs to this user and this gallery. Ends the request
 * with an error otherwise.
 *
 * @param bool $existing Whether the request names an upload.
 * @return array{gallery_id:int,id:string,dir:string,state:array<string,mixed>}
 */
function mankai_gallery_upload_request( $existing ) {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce check.
	if ( ! mankai_gallery_ingest_nonce_is_valid( $nonce ) ) {
		mankai_gallery_upload_fail( 'bad_nonce', __( 'This page has expired. Reload it and add the file again.', 'mankai-crm' ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		mankai_gallery_upload_fail( 'forbidden', __( 'You don’t have permission to add files here.', 'mankai-crm' ), 403 );
	}
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	if ( ! mankai_gallery_ingest_gallery_exists( $gallery_id ) ) {
		mankai_gallery_upload_fail( 'unknown_gallery', __( 'This gallery isn’t there any more.', 'mankai-crm' ), 404 );
	}
	$out = array(
		'gallery_id' => $gallery_id,
		'id'         => '',
		'dir'        => '',
		'state'      => array(),
	);
	if ( ! $existing ) {
		return $out;
	}
	$id  = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	$dir = mankai_gallery_upload_dir( $id );
	if ( '' === $dir ) {
		mankai_gallery_upload_fail( 'bad_id', __( 'That upload isn’t valid. Add the file again.', 'mankai-crm' ), 400 );
	}
	$state = mankai_gallery_upload_state( $dir );
	if ( null === $state ) {
		mankai_gallery_upload_fail( 'gone', __( 'This upload is gone. Add the file again.', 'mankai-crm' ), 404 );
	}
	$owner = (int) $state['user_id'];
	if ( (int) get_current_user_id() !== $owner || (int) ( $state['gallery_id'] ?? 0 ) !== $gallery_id ) {
		mankai_gallery_upload_fail( 'not_yours', __( 'This upload belongs to someone else.', 'mankai-crm' ), 403 );
	}
	return array_merge(
		$out,
		array(
			'id'    => $id,
			'dir'   => $dir,
			'state' => $state,
		)
	);
}

/**
 * The file an upload is for, as the editor saw it: who, which gallery, and the file's name, size
 * and last change. The same file added again (after a reload) finds its upload by this.
 *
 * @param int    $user_id       User ID.
 * @param int    $gallery_id    Gallery post ID.
 * @param string $name          File name.
 * @param int    $size          Bytes.
 * @param int    $last_modified The file's last change (milliseconds, from the browser).
 * @return string
 */
function mankai_gallery_upload_fingerprint( $user_id, $gallery_id, $name, $size, $last_modified ) {
	return hash( 'sha256', (int) $user_id . '|' . (int) $gallery_id . '|' . (string) $name . '|' . (int) $size . '|' . (int) $last_modified );
}

/**
 * The unfinished upload of this very file, to carry on with.
 *
 * @param string $fingerprint mankai_gallery_upload_fingerprint().
 * @return array{id:string,dir:string}|null
 */
function mankai_gallery_upload_find( $fingerprint ) {
	$tmp = mankai_gallery_ingest_tmp_dir();
	foreach ( '' === $tmp ? array() : (array) glob( $tmp . '/up-*', GLOB_ONLYDIR ) as $dir ) {
		$id    = substr( basename( (string) $dir ), 3 );
		$state = preg_match( MANKAI_GALLERY_UPLOAD_ID_PATTERN, $id ) ? mankai_gallery_upload_state( (string) $dir ) : null;
		if ( $state && hash_equals( (string) ( $state['fingerprint'] ?? '' ), (string) $fingerprint ) && is_file( $dir . '/data.part' ) ) {
			return array(
				'id'  => $id,
				'dir' => (string) $dir,
			);
		}
	}
	return null;
}

/**
 * Whether the disk has room for a file this big (and some to spare). Hosts that hide the free
 * space are given the benefit of the doubt.
 *
 * @param string $dir  Folder on the disk in question.
 * @param int    $size Bytes needed.
 * @return bool
 */
function mankai_gallery_upload_has_room( $dir, $size ) {
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( (string) $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false where the host hides it.
	return ! is_numeric( $free ) || (float) $free >= (float) $size + 67108864.0;
}

/**
 * AJAX mankai_gallery_upload_start: begin (or carry on with) the upload of one file.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_upload_ajax_start() {
	$req  = mankai_gallery_upload_request( false );
	$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in mankai_gallery_upload_request().
	$size = absint( wp_unslash( $_POST['size'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in mankai_gallery_upload_request().
	$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in mankai_gallery_upload_request().
	$when = absint( wp_unslash( $_POST['last_modified'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in mankai_gallery_upload_request().
	$kind = mankai_gallery_ingest_type_for_name( $name );
	if ( null === $kind ) {
		$refusal = mankai_gallery_ingest_type_refusal();
		mankai_gallery_upload_fail( 'mime_rejected', $refusal->get_error_message(), 400 );
	}
	if ( $size < 1 ) {
		mankai_gallery_upload_fail( 'empty_file', __( 'This file is empty.', 'mankai-crm' ), 400 );
	}
	$max = mankai_gallery_ingest_max_bytes( $kind['kind'] );
	if ( $size > $max ) {
		$refusal = mankai_gallery_ingest_size_refusal( $max );
		mankai_gallery_upload_fail( 'file_too_large', $refusal->get_error_message(), 400 );
	}

	$fingerprint = mankai_gallery_upload_fingerprint( get_current_user_id(), $req['gallery_id'], $name, $size, $when );
	$found       = mankai_gallery_upload_find( $fingerprint );
	if ( $found ) {
		wp_send_json_success(
			array(
				'id'      => $found['id'],
				'offset'  => mankai_gallery_upload_received( $found['dir'] ),
				'chunk'   => mankai_gallery_upload_chunk_size(),
				'resumed' => true,
			)
		);
	}

	$tmp = mankai_gallery_ingest_tmp_dir();
	if ( '' === $tmp ) {
		mankai_gallery_upload_fail( 'storage_root', __( 'Private gallery storage isn’t available. Check System Health.', 'mankai-crm' ), 500 );
	}
	if ( ! mankai_gallery_upload_has_room( $tmp, $size ) ) {
		mankai_gallery_upload_fail( 'no_space', __( 'The server doesn’t have room for this file.', 'mankai-crm' ), 507 );
	}
	$id = mankai_gallery_upload_create( $req['gallery_id'], $name, $size, $type, $when, $fingerprint, $kind['kind'] );
	if ( '' === $id ) {
		mankai_gallery_upload_fail( 'tmp_dir', __( 'The upload couldn’t start. Check System Health.', 'mankai-crm' ), 500 );
	}
	wp_send_json_success(
		array(
			'id'      => $id,
			'offset'  => 0,
			'chunk'   => mankai_gallery_upload_chunk_size(),
			'resumed' => false,
		)
	);
}

/**
 * Make a new upload's folder, state and empty data file.
 *
 * @param int    $gallery_id  Gallery post ID.
 * @param string $name        File name.
 * @param int    $size        Bytes.
 * @param string $type        MIME type the browser gave.
 * @param int    $when        The file's last change (ms).
 * @param string $fingerprint mankai_gallery_upload_fingerprint().
 * @param string $kind        photo|video.
 * @return string The new id, '' when the folder couldn't be made.
 */
function mankai_gallery_upload_create( $gallery_id, $name, $size, $type, $when, $fingerprint, $kind ) {
	$id  = wp_generate_password( 32, false, false );
	$dir = mankai_gallery_upload_dir( $id );
	if ( '' === $dir || ! mankai_private_media_mkdir( $dir ) || ! mankai_gallery_path_is_safe( $dir ) ) {
		return '';
	}
	$state = array(
		'user_id'       => (int) get_current_user_id(),
		'gallery_id'    => (int) $gallery_id,
		'name'          => (string) $name,
		'size'          => (int) $size,
		'type'          => (string) $type,
		'last_modified' => (int) $when,
		'kind'          => (string) $kind,
		'fingerprint'   => (string) $fingerprint,
		'created'       => time(),
	);
	$ok    = false !== file_put_contents( $dir . '/state.json', (string) wp_json_encode( $state ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small private file next to the upload.
		&& false !== file_put_contents( $dir . '/data.part', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- see above.
	if ( ! $ok ) {
		mankai_gallery_upload_delete( $dir );
		return '';
	}
	return $id;
}

/**
 * Append one chunk at $offset, under an exclusive lock so two requests can't interleave. A write
 * cut short (a full disk) is taken back off, so the file only ever holds whole chunks.
 *
 * @param string $dir        Upload folder.
 * @param int    $offset     Where the chunk starts.
 * @param string $chunk_path The chunk's file.
 * @param int    $total      The whole file's size.
 * @return int|WP_Error Bytes received after this chunk; 'offset_mismatch' (409, data offset) when $offset isn't the end.
 */
function mankai_gallery_upload_append( $dir, $offset, $chunk_path, $total ) {
	$len = is_file( (string) $chunk_path ) ? (int) filesize( (string) $chunk_path ) : 0;
	$out = fopen( (string) $dir . '/data.part', 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- locked append to a private upload; WP_Filesystem has no append or lock.
	if ( ! $out || $len < 1 ) {
		if ( $out ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
		}
		return new WP_Error( 'chunk_failed', __( 'A piece of the file didn’t arrive.', 'mankai-crm' ), array( 'status' => 400 ) );
	}
	flock( $out, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- see fopen above.
	fseek( $out, 0, SEEK_END );
	$have = (int) ftell( $out );
	$fail = null;
	if ( (int) $offset !== $have ) {
		$fail = new WP_Error(
			'offset_mismatch',
			__( 'Carrying on from where the upload got to.', 'mankai-crm' ),
			array(
				'status' => 409,
				'offset' => $have,
			)
		);
	} elseif ( $have + $len > (int) $total ) {
		$fail = new WP_Error( 'too_long', __( 'The file is bigger than it said it was. Add it again.', 'mankai-crm' ), array( 'status' => 400 ) );
	} else {
		$in     = fopen( (string) $chunk_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- see above.
		$copied = $in ? (int) stream_copy_to_stream( $in, $out ) : 0;
		if ( $in ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
		}
		fflush( $out );
		if ( $copied !== $len ) {
			ftruncate( $out, $have );
			$fail = new WP_Error( 'chunk_failed', __( 'A piece of the file couldn’t be saved. The server may be out of space.', 'mankai-crm' ), array( 'status' => 500 ) );
		}
	}
	flock( $out, LOCK_UN ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- see fopen above.
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
	return null === $fail ? $have + $len : $fail;
}

/**
 * AJAX mankai_gallery_upload_chunk: append one piece of the file.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_upload_ajax_chunk() {
	$req    = mankai_gallery_upload_request( true );
	$offset = absint( wp_unslash( $_POST['offset'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in mankai_gallery_upload_request().
	$chunk  = isset( $_FILES['chunk'] ) && is_array( $_FILES['chunk'] ) ? $_FILES['chunk'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in mankai_gallery_upload_request(); only the temporary path is used, after is_uploaded_file().
	$tmp    = (string) ( $chunk['tmp_name'] ?? '' );
	if ( 0 !== (int) ( $chunk['error'] ?? 4 ) || ! mankai_gallery_upload_is_http_upload( $tmp ) ) {
		mankai_gallery_upload_fail( 'chunk_failed', __( 'A piece of the file didn’t arrive.', 'mankai-crm' ), 400 );
	}
	$result = mankai_gallery_upload_append( $req['dir'], $offset, $tmp, (int) $req['state']['size'] );
	if ( is_wp_error( $result ) ) {
		$data = (array) $result->get_error_data();
		mankai_gallery_upload_fail( $result->get_error_code(), $result->get_error_message(), (int) ( $data['status'] ?? 400 ), isset( $data['offset'] ) ? array( 'offset' => (int) $data['offset'] ) : array() );
	}
	touch( $req['dir'] . '/state.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- marks the upload as active for the clean-up.
	wp_send_json_success(
		array(
			'offset' => (int) $result,
			'done'   => (int) $result === (int) $req['state']['size'],
		)
	);
}

/**
 * AJAX mankai_gallery_upload_status: how far an upload got.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_upload_ajax_status() {
	$req = mankai_gallery_upload_request( true );
	wp_send_json_success(
		array(
			'offset' => mankai_gallery_upload_received( $req['dir'] ),
			'size'   => (int) $req['state']['size'],
		)
	);
}

/**
 * AJAX mankai_gallery_upload_finish: check the whole file and store it in the gallery.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_upload_ajax_finish() {
	$req  = mankai_gallery_upload_request( true );
	$have = mankai_gallery_upload_received( $req['dir'] );
	if ( $have !== (int) $req['state']['size'] ) {
		mankai_gallery_upload_fail( 'incomplete', __( 'The upload isn’t complete yet.', 'mankai-crm' ), 409, array( 'offset' => $have ) );
	}
	// Claimed by renaming, so a second finish for the same upload can't store it twice.
	$work = $req['dir'] . '/data.finish';
	if ( ! rename( $req['dir'] . '/data.part', $work ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- within the upload's private folder.
		mankai_gallery_upload_fail( 'busy', __( 'This file is already being saved.', 'mankai-crm' ), 409 );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- checksumming a multi-gigabyte upload can outlast the default limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
		set_time_limit( 0 ); // Reading a file of a few GB for its checksums takes a while.
	}
	mankai_gallery_ingest_install_tables();
	$result = mankai_gallery_ingest_inspect_path( $work, (string) $req['state']['name'], (string) ( $req['state']['type'] ?? '' ) );
	if ( ! is_wp_error( $result ) ) {
		$result = mankai_gallery_ingest_store( $req['gallery_id'], $work, $result, array( 'move' => 'rename' ) );
	}
	mankai_gallery_upload_delete( $req['dir'] );
	if ( is_wp_error( $result ) ) {
		$data = (array) $result->get_error_data();
		mankai_gallery_upload_fail( $result->get_error_code(), $result->get_error_message(), (int) ( $data['status'] ?? 400 ) );
	}
	wp_send_json_success( mankai_gallery_ingest_response( $req['gallery_id'], $result ) );
}

/**
 * AJAX mankai_gallery_upload_abort: stop an upload and delete what it sent.
 *
 * @return void Sends JSON.
 */
function mankai_gallery_upload_ajax_abort() {
	$req = mankai_gallery_upload_request( true );
	mankai_gallery_upload_delete( $req['dir'] );
	wp_send_json_success( array( 'deleted' => true ) );
}

/**
 * Delete an upload's folder (only inside private storage; see mankai_gallery_fail_closed_delete_dir()).
 *
 * @param string $dir Upload folder.
 * @return void
 */
function mankai_gallery_upload_delete( $dir ) {
	if ( '' !== (string) $dir && 0 === strpos( basename( (string) $dir ), 'up-' ) ) {
		mankai_gallery_fail_closed_delete_dir( (string) $dir );
	}
}

/**
 * Cron: delete uploads nobody has added to for a day (a closed tab, a file never finished).
 *
 * @return int Uploads deleted.
 */
function mankai_gallery_upload_sweep() {
	$tmp  = mankai_gallery_ingest_tmp_dir();
	$gone = 0;
	foreach ( '' === $tmp ? array() : (array) glob( $tmp . '/up-*', GLOB_ONLYDIR ) as $dir ) {
		$dir   = (string) $dir;
		$state = $dir . '/state.json';
		$last  = is_file( $state ) ? (int) filemtime( $state ) : (int) filemtime( $dir );
		if ( $last > 0 && $last < time() - MANKAI_GALLERY_UPLOAD_STALE_SECONDS ) {
			mankai_gallery_upload_delete( $dir );
			++$gone;
		}
	}
	return $gone;
}
