<?php
/**
 * Form file uploads: booking forms and portal questionnaires.
 *
 * Flow:
 *  1. The page uploads each file as soon as it is picked (action mankai_form_upload).
 *     It becomes a confidential attachment only staff can open, flagged pending,
 *     and the page gets back an "id.token" reference.
 *  2. The submitted answer carries those references. mankai_fu_verify_answers()
 *     accepts only references whose token matches and that are still pending, so
 *     nobody can attach a file they did not upload through that form.
 *  3. Once the session / lead exists, mankai_fu_claim_answers() attaches the files
 *     to it; the private-media service then binds them to the client.
 *  4. Uploads that were never submitted are deleted after 7 days (the same time
 *     a draft of the answers is kept on the client's device). The action is open to
 *     anonymous visitors, so file-upload-limits.php caps how much it takes in.
 *
 * Answers render as square previews (images) or file tiles that open in a
 * popup viewer with a download button (mankai_fu_render_file_tiles()).
 *
 * The widget's CSS and scripts are files (assets/css/file-uploads.css, assets/js/file-upload.js,
 * assets/js/file-viewer.js), printed as tags where the first upload area or preview is. Only their
 * strings are inline, as JSON with "&" and "<" escaped: the markup can pass through the_content,
 * whose filters entity-encode those.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_FU_PENDING_META = '_mankai_fu_pending';
const MANKAI_FU_NAME_META    = '_mankai_fu_original_name';
const MANKAI_FU_NONCE_ACTION = 'mankai_form_upload';

require_once __DIR__ . '/file-upload-limits.php';

/** Unsubmitted uploads are kept this long (matches the answer-draft lifetime). */
function mankai_fu_pending_ttl() {
	return 7 * DAY_IN_SECONDS;
}

/** Maximum files per upload question. */
function mankai_fu_max_files() {
	return (int) apply_filters( 'mankai_fu_max_files', 10 );
}

/**
 * File types a form may accept at most (extension regex => mime).
 *
 * @return array<string,string>
 */
function mankai_fu_base_mimes() {
	$mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
		'heic'         => 'image/heic',
		'heif'         => 'image/heif',
		'pdf'          => 'application/pdf',
		'doc'          => 'application/msword',
		'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'txt'          => 'text/plain',
	);
	return (array) apply_filters( 'mankai_fu_base_mimes', $mimes );
}

/**
 * Types allowed for one question, narrowed by its "Allowed file types" setting
 * (e.g. "image/*, .pdf" or "jpg, png"). Unknown or empty settings keep the
 * full safe list rather than blocking every file.
 *
 * @param array<string,mixed> $field Form field.
 * @return array<string,string>
 */
function mankai_fu_field_mimes( array $field ) {
	$base   = mankai_fu_base_mimes();
	$accept = strtolower( trim( (string) ( $field['accept'] ?? '' ) ) );
	if ( '' === $accept ) {
		return $base;
	}
	$out = array();
	foreach ( preg_split( '/[\s,;]+/', $accept ) as $token ) {
		$token = trim( (string) $token );
		if ( '' === $token ) {
			continue;
		}
		foreach ( $base as $exts => $mime ) {
			$ext_list = explode( '|', $exts );
			if ( false !== strpos( $token, '/' ) ) {
				$prefix = rtrim( $token, '*' );
				if ( $mime === $token || ( '' !== $prefix && '/' === substr( $prefix, -1 ) && 0 === strpos( $mime, $prefix ) ) ) {
					$out[ $exts ] = $mime;
				}
			} elseif ( in_array( ltrim( $token, '.' ), $ext_list, true ) ) {
				$out[ $exts ] = $mime;
			}
		}
	}
	return ! empty( $out ) ? $out : $base;
}

/**
 * Value for an <input accept> attribute.
 *
 * @param array<string,string> $mimes Allowed types.
 * @return string
 */
function mankai_fu_accept_attr( array $mimes ) {
	$parts = array();
	foreach ( array_keys( $mimes ) as $exts ) {
		foreach ( explode( '|', $exts ) as $ext ) {
			$parts[] = '.' . $ext;
		}
	}
	return implode( ',', array_unique( $parts ) );
}

/**
 * Largest file one question accepts, in bytes.
 *
 * @param array<string,mixed> $field Form field.
 * @return int
 */
function mankai_fu_max_bytes( array $field ) {
	$mb    = (int) ( $field['max_size_mb'] ?? 10 );
	$mb    = max( 1, min( 100, $mb > 0 ? $mb : 10 ) );
	$bytes = $mb * 1024 * 1024;
	$cap   = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
	return $cap > 0 ? min( $bytes, $cap ) : $bytes;
}

/**
 * Short line under the upload area, e.g. "JPG, PNG, PDF · up to 10 MB each".
 *
 * @param array<string,string> $mimes    Allowed types.
 * @param int                  $max      Max bytes.
 * @param bool                 $multiple Multiple files allowed.
 * @return string
 */
function mankai_fu_hint( array $mimes, $max, $multiple ) {
	// Plain-language groups ("Photos, PDF, Word documents") rather than a wall of extensions.
	$groups = array();
	foreach ( $mimes as $exts => $mime ) {
		$mime = (string) $mime;
		if ( 0 === strpos( $mime, 'image/' ) ) {
			$groups['photos'] = __( 'Photos', 'mankai-crm' );
		} elseif ( 'application/pdf' === $mime ) {
			$groups['pdf'] = __( 'PDF', 'mankai-crm' );
		} elseif ( false !== strpos( $mime, 'word' ) ) {
			$groups['word'] = __( 'Word documents', 'mankai-crm' );
		} elseif ( 'text/plain' === $mime ) {
			$groups['text'] = __( 'Text files', 'mankai-crm' );
		} else {
			$first               = explode( '|', (string) $exts );
			$groups[ $first[0] ] = strtoupper( $first[0] );
		}
	}
	$types = implode( ', ', $groups );
	$size  = size_format( (int) $max );
	return $multiple
		/* translators: 1: file types, 2: size. */
		? sprintf( __( '%1$s · up to %2$s each', 'mankai-crm' ), $types, $size )
		/* translators: 1: file types, 2: size. */
		: sprintf( __( '%1$s · up to %2$s', 'mankai-crm' ), $types, $size );
}

/**
 * Field ids as they appear in markup and requests.
 *
 * @param mixed $id Raw id.
 * @return string
 */
function mankai_fu_clean_field_id( $id ) {
	return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $id );
}

/**
 * The upload question with this id, if the form has one.
 *
 * @param array<string,mixed> $form     Form definition.
 * @param string              $field_id Field id.
 * @return array<string,mixed>|null
 */
function mankai_fu_find_field( array $form, $field_id ) {
	$field_id = mankai_fu_clean_field_id( $field_id );
	if ( '' === $field_id || ! function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		return null;
	}
	foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
		if ( 'file_upload' === ( $field['type'] ?? '' ) && mankai_fu_clean_field_id( $field['id'] ?? '' ) === $field_id ) {
			return $field;
		}
	}
	return null;
}

/**
 * Whether a form has at least one upload question.
 *
 * @param array<string,mixed> $form Form definition.
 * @return bool
 */
function mankai_fu_form_has_uploads( array $form ) {
	if ( ! function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		return false;
	}
	foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
		if ( 'file_upload' === ( $field['type'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

// ─────────────────────────────────────────────────────────────
// References: "id.token"
// ─────────────────────────────────────────────────────────────

/**
 * Proof that a page uploaded this attachment through a form.
 *
 * @param int $attachment_id Attachment id.
 * @return string
 */
function mankai_fu_token( $attachment_id ) {
	return substr( hash_hmac( 'sha256', 'cp_fu|' . absint( $attachment_id ), wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * Returns the id.token reference for an uploaded attachment.
 *
 * @param int $attachment_id Attachment id.
 * @return string
 */
function mankai_fu_reference( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	return $attachment_id . '.' . mankai_fu_token( $attachment_id );
}

/**
 * Attachment id from a reference, or 0 when it is malformed or forged.
 *
 * @param mixed $ref Reference.
 * @return int
 */
function mankai_fu_parse_reference( $ref ) {
	if ( ! is_scalar( $ref ) || ! preg_match( '/^(\d+)\.([a-f0-9]{32})$/', trim( (string) $ref ), $m ) ) {
		return 0;
	}
	$id = absint( $m[1] );
	return ( $id && hash_equals( mankai_fu_token( $id ), $m[2] ) ) ? $id : 0;
}

// ─────────────────────────────────────────────────────────────
// Upload endpoint
// ─────────────────────────────────────────────────────────────

/**
 * Form an upload belongs to, with access checked.
 *
 * - booking: the public booking / intake form for a session type or intake post.
 * - questionnaire: a portal questionnaire the visitor may fill (its owner, staff,
 *   or someone holding the emailed questionnaire link), not yet submitted.
 *
 * @param array<string,mixed> $request From mankai_fu_upload_request().
 * @return array{form:array}|WP_Error
 */
function mankai_fu_resolve_upload_form( array $request ) {
	$context = $request['context'];
	$form    = null;

	if ( 'booking' === $context ) {
		$type_key     = $request['session_type_key'];
		$form_post_id = $request['form_post_id'];
		if ( '' !== $type_key && function_exists( 'mankai_fb_get_session_type_form' ) ) {
			$form = mankai_fb_get_session_type_form( $type_key );
		} elseif ( $form_post_id && function_exists( 'mankai_fb_get_intake_form' ) ) {
			$form = mankai_fb_get_intake_form( $form_post_id );
		}
	} elseif ( 'questionnaire' === $context ) {
		$post_id = $request['post_id'];
		$token   = $request['questionnaire_token'];
		if ( ! $post_id || ! get_post( $post_id ) ) {
			return new WP_Error( 'cp_fu_context', __( 'We could not find that questionnaire. Please open the link again.', 'mankai-crm' ) );
		}
		$allowed = false;
		if ( '' !== $token && function_exists( 'mankai_portal_questionnaire_validate_token' ) ) {
			$allowed = mankai_portal_questionnaire_validate_token( $post_id, $token );
		}
		if ( ! $allowed && is_user_logged_in() ) {
			$owner   = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
			$allowed = ( $owner && get_current_user_id() === $owner ) || current_user_can( 'manage_options' );
		}
		if ( ! $allowed ) {
			return new WP_Error( 'cp_fu_denied', __( 'Please sign in to add files to this questionnaire.', 'mankai-crm' ) );
		}
		if ( function_exists( 'mankai_portal_questionnaire_is_portal_submitted' ) && mankai_portal_questionnaire_is_portal_submitted( $post_id ) ) {
			return new WP_Error( 'cp_fu_done', __( 'This questionnaire has already been submitted.', 'mankai-crm' ) );
		}
		if ( function_exists( 'mankai_fb_resolve_questionnaire_form_for_post' ) ) {
			$form = mankai_fb_resolve_questionnaire_form_for_post( $post_id );
		}
	}

	if ( ! is_array( $form ) ) {
		return new WP_Error( 'cp_fu_context', __( 'This form is not available any more. Please refresh the page.', 'mankai-crm' ) );
	}
	return array( 'form' => $form );
}

/**
 * Ends the request when the upload's security check is missing or expired.
 *
 * @return void
 */
function mankai_fu_nonce_failure() {
	wp_send_json_error(
		array(
			'message' => __( 'This page was open for a while. Please add the file again.', 'mankai-crm' ),
			'code'    => 'cp_fu_nonce',
			'nonce'   => wp_create_nonce( MANKAI_FU_NONCE_ACTION ),
		),
		403
	);
}

/**
 * Reads what the upload form sent, once its security check passes.
 *
 * The file is reduced to its cleaned name, size, upload error and temporary location; the type the
 * browser claims is never read.
 *
 * @return array<string,mixed> context, session_type_key, form_post_id, post_id, questionnaire_token,
 *                             field_id and file (name, size, error, tmp_name; null when no single file arrived).
 */
function mankai_fu_upload_request() {
	if ( ! check_ajax_referer( MANKAI_FU_NONCE_ACTION, 'nonce', false ) ) {
		mankai_fu_nonce_failure();
	}
	$file = null;
	if ( isset( $_FILES['file']['name'], $_FILES['file']['tmp_name'], $_FILES['file']['size'] ) && is_string( $_FILES['file']['name'] ) && is_string( $_FILES['file']['tmp_name'] ) ) {
		$file = array(
			'name'     => sanitize_text_field( wp_unslash( $_FILES['file']['name'] ) ),
			'size'     => absint( $_FILES['file']['size'] ),
			'error'    => absint( $_FILES['file']['error'] ?? 0 ),
			// PHP's own temporary path, used exactly as given once is_uploaded_file() confirms PHP made it for this request.
			'tmp_name' => is_uploaded_file( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A path: is_uploaded_file() validates it, and a text cleaner could change it (two spaces become one).
		);
	}
	return array(
		'context'             => sanitize_key( (string) wp_unslash( $_POST['context'] ?? '' ) ),
		'session_type_key'    => sanitize_key( (string) wp_unslash( $_POST['session_type_key'] ?? '' ) ),
		'form_post_id'        => absint( wp_unslash( $_POST['form_post_id'] ?? 0 ) ),
		'post_id'             => absint( wp_unslash( $_POST['post_id'] ?? 0 ) ),
		'questionnaire_token' => sanitize_text_field( (string) wp_unslash( $_POST['cp_questionnaire_token'] ?? '' ) ),
		'field_id'            => sanitize_text_field( wp_unslash( $_POST['field_id'] ?? '' ) ),
		'file'                => $file,
	);
}

/**
 * Upload one file for a form question.
 */
function mankai_fu_ajax_upload() {
	if ( ! check_ajax_referer( MANKAI_FU_NONCE_ACTION, 'nonce', false ) ) {
		mankai_fu_nonce_failure();
	}
	mankai_fu_guard_upload_count();

	$request  = mankai_fu_upload_request();
	$resolved = mankai_fu_resolve_upload_form( $request );
	if ( is_wp_error( $resolved ) ) {
		wp_send_json_error( array( 'message' => $resolved->get_error_message() ), 400 );
	}
	$field = mankai_fu_find_field( $resolved['form'], $request['field_id'] );
	if ( ! $field ) {
		wp_send_json_error( array( 'message' => __( 'This question does not accept files.', 'mankai-crm' ) ), 400 );
	}

	// One file, validated below (upload error, size, wp_check_filetype_and_ext() against this question's types) and stored by media_handle_upload().
	$file = $request['file'];
	if ( ! $file ) {
		wp_send_json_error( array( 'message' => __( 'No file arrived. Please try again.', 'mankai-crm' ) ), 400 );
	}
	$max = mankai_fu_max_bytes( $field );
	if ( ! empty( $file['error'] ) ) {
		$too_big = in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
		wp_send_json_error(
			array(
				'message' => $too_big
					/* translators: %s: size. */
					? sprintf( __( 'This file is larger than %s.', 'mankai-crm' ), size_format( $max ) )
					: __( 'The file did not upload completely. Please try again.', 'mankai-crm' ),
			),
			400
		);
	}
	if ( '' === $file['tmp_name'] ) {
		wp_send_json_error( array( 'message' => __( 'No file arrived. Please try again.', 'mankai-crm' ) ), 400 );
	}
	if ( (int) $file['size'] > $max ) {
		/* translators: %s: size. */
		wp_send_json_error( array( 'message' => sprintf( __( 'This file is larger than %s.', 'mankai-crm' ), size_format( $max ) ) ), 400 );
	}

	mankai_fu_guard_upload_pending( (int) $file['size'] );

	$mimes = mankai_fu_field_mimes( $field );
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
	if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
		wp_send_json_error( array( 'message' => __( 'This type of file is not accepted here.', 'mankai-crm' ) ), 400 );
	}
	mankai_fu_charge_upload( (int) $file['size'] ); // Only a file that passed its checks uses up the site-wide budget.

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$original = $file['name'];
	// A guest's file is stored as it arrived: no thumbnails, no PDF or HEIC preview (those parsers are not for anonymous input).
	mankai_fu_skip_previews( true );
	$attachment_id = media_handle_upload(
		'file',
		0,
		array( 'post_title' => sanitize_text_field( (string) pathinfo( $original, PATHINFO_FILENAME ) ) ),
		array(
			'test_form' => false,
			'mimes'     => $mimes,
		)
	);
	mankai_fu_skip_previews( false );
	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ), 400 );
	}

	// Confidential from the first moment: only staff can open it until the
	// submitted booking or questionnaire hands it to the client.
	$protected = function_exists( 'mankai_private_media_mark_confidential' )
		? mankai_private_media_mark_confidential( $attachment_id, 0, 'questionnaire_file' )
		: false;
	if ( ! $protected && function_exists( 'mankai_private_media_mark' ) ) {
		mankai_private_media_mark( $attachment_id, true, null );
		$protected = mankai_private_media_is_private( $attachment_id );
	}
	if ( ! $protected ) {
		wp_delete_attachment( $attachment_id, true );
		wp_send_json_error( array( 'message' => __( 'We could not store this file securely. Please try again.', 'mankai-crm' ) ), 500 );
	}

	update_post_meta( $attachment_id, MANKAI_FU_PENDING_META, time() );
	update_post_meta( $attachment_id, MANKAI_FU_BYTES_META, (int) $file['size'] );
	update_post_meta( $attachment_id, MANKAI_FU_NAME_META, $original );

	$desc        = mankai_fu_describe( $attachment_id );
	$desc['ref'] = mankai_fu_reference( $attachment_id );
	wp_send_json_success( $desc );
}
/**
 * Turn WordPress's image processing off (or back on) around one upload, so a guest's file never reaches
 * Imagick, Ghostscript or libheif. The file keeps its size and type; it just gets no resized copies.
 *
 * @param bool $off True to switch the processing off, false to restore it.
 * @return void
 */
function mankai_fu_skip_previews( $off ) {
	$toggle = $off ? 'add_filter' : 'remove_filter';
	$toggle( 'wp_image_editors', '__return_empty_array', 99 );
	$toggle( 'intermediate_image_sizes_advanced', '__return_empty_array', 99 );
	$toggle( 'fallback_intermediate_image_sizes', '__return_empty_array', 99 );
	$toggle( 'big_image_size_threshold', '__return_false', 99 );
}

add_action( 'wp_ajax_mankai_form_upload', 'mankai_fu_ajax_upload' );
add_action( 'wp_ajax_nopriv_mankai_form_upload', 'mankai_fu_ajax_upload' );

// ─────────────────────────────────────────────────────────────
// Submit: verify, then claim
// ─────────────────────────────────────────────────────────────

/**
 * Turn submitted upload references into attachment ids.
 *
 * Only references this site issued for files that are still waiting to be
 * submitted count. A reference that no longer resolves (file removed after a
 * week, forged, or already used) becomes a field error so the client re-adds
 * the file instead of silently losing it.
 *
 * @param array<string,mixed>  $form       Form definition.
 * @param array<string,mixed>  $raw_values Answers keyed by field id.
 * @param array<string,string> $errors    Receives field errors.
 * @return array<string,mixed> Answers with upload fields as attachment id lists.
 */
function mankai_fu_verify_answers( array $form, array $raw_values, array &$errors ) {
	if ( ! function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		return $raw_values;
	}
	foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
		if ( 'file_upload' !== ( $field['type'] ?? '' ) ) {
			continue;
		}
		$fid = (string) ( $field['id'] ?? '' );
		if ( '' === $fid || ! array_key_exists( $fid, $raw_values ) ) {
			continue;
		}
		$items = $raw_values[ $fid ];
		if ( ! is_array( $items ) ) {
			$items = '' === trim( (string) $items ) ? array() : array( $items );
		}
		$ids  = array();
		$lost = false;
		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) || '' === trim( (string) $item ) ) {
				continue;
			}
			$id = mankai_fu_parse_reference( $item );
			if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
				$lost = true;
				continue;
			}
			// Still waiting to be submitted, or claimed moments ago by this same
			// submission (a retry after a timeout must reach the duplicate check).
			$pending    = (bool) get_post_meta( $id, MANKAI_FU_PENDING_META, true );
			$claimed_at = (int) get_post_meta( $id, '_mankai_fu_claimed_at', true );
			if ( ! $pending && ! ( $claimed_at && ( time() - $claimed_at ) < DAY_IN_SECONDS ) ) {
				$lost = true;
				continue;
			}
			$ids[] = $id;
		}
		$ids = array_values( array_unique( $ids ) );
		$ids = array_slice( $ids, 0, empty( $field['multiple'] ) ? 1 : mankai_fu_max_files() );
		if ( $lost ) {
			$errors[ $fid ] = __( 'One of your files is no longer available. Please add it again.', 'mankai-crm' );
		}
		$raw_values[ $fid ] = $ids;
	}
	return $raw_values;
}

/**
 * Attach a submission's uploaded files to the record that now exists.
 * Call mankai_private_media_mark_questionnaire_uploads() afterwards to bind the
 * files to the record's client.
 *
 * @param array<string,mixed> $form      Form definition.
 * @param array<string,mixed> $answers   Sanitized answers.
 * @param int                 $entity_id Session or lead id.
 * @return int[] Claimed attachment ids.
 */
function mankai_fu_claim_answers( array $form, array $answers, $entity_id ) {
	$entity_id = absint( $entity_id );
	$claimed   = array();
	if ( ! $entity_id || ! function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		return $claimed;
	}
	foreach ( mankai_fb_flatten_form_fields( $form ) as $field ) {
		if ( 'file_upload' !== ( $field['type'] ?? '' ) ) {
			continue;
		}
		$vals = $answers[ (string) ( $field['id'] ?? '' ) ] ?? array();
		foreach ( (array) $vals as $id ) {
			$id = absint( $id );
			if ( ! $id || ! get_post_meta( $id, MANKAI_FU_PENDING_META, true ) ) {
				continue;
			}
			delete_post_meta( $id, MANKAI_FU_PENDING_META );
			update_post_meta( $id, '_mankai_fu_entity', $entity_id );
			update_post_meta( $id, '_mankai_fu_claimed_at', time() );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_parent' => $entity_id,
				)
			);
			$claimed[] = $id;
		}
	}
	return $claimed;
}

/**
 * Delete uploads nobody submitted within the draft lifetime.
 */
function mankai_fu_cleanup_pending() {
	$ids = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => MANKAI_FU_PENDING_META,
					'value'   => time() - mankai_fu_pending_ttl(),
					'compare' => '<',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	foreach ( (array) $ids as $id ) {
		wp_delete_attachment( (int) $id, true );
	}
}
add_action( 'mankai_portal_webhook_cron', 'mankai_fu_cleanup_pending' );

// ─────────────────────────────────────────────────────────────
// Display: previews + popup viewer
// ─────────────────────────────────────────────────────────────

/**
 * Classifies a mime type as image, pdf, or file.
 *
 * @param string $mime Mime type.
 * @return string image|pdf|file
 */
function mankai_fu_kind( $mime ) {
	$mime = strtolower( (string) $mime );
	if ( 'application/pdf' === $mime ) {
		return 'pdf';
	}
	if ( 0 === strpos( $mime, 'image/' ) && false === strpos( $mime, 'hei' ) ) {
		return 'image';
	}
	return 'file';
}

/**
 * Display facts about an uploaded file.
 *
 * @param int $attachment_id Attachment id.
 * @return array{id:int,name:string,size:int,mime:string,kind:string,ext:string}
 */
function mankai_fu_describe( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$path          = (string) get_attached_file( $attachment_id );
	$ext           = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
	$name          = (string) get_post_meta( $attachment_id, MANKAI_FU_NAME_META, true );
	if ( '' === $name ) {
		$title = (string) get_the_title( $attachment_id );
		$name  = '' !== $title ? $title . ( $ext && ! preg_match( '/\.' . preg_quote( $ext, '/' ) . '$/i', $title ) ? '.' . $ext : '' ) : basename( $path );
	}
	$mime = (string) get_post_mime_type( $attachment_id );
	return array(
		'id'   => $attachment_id,
		'name' => '' !== $name ? $name : __( 'File', 'mankai-crm' ),
		'size' => ( '' !== $path && file_exists( $path ) ) ? (int) filesize( $path ) : 0,
		'mime' => $mime,
		'kind' => mankai_fu_kind( $mime ),
		'ext'  => '' !== $ext ? strtoupper( substr( $ext, 0, 4 ) ) : 'FILE',
	);
}

/**
 * Uploaded files as previews that open in the popup viewer.
 *
 * @param mixed  $value   Attachment id list (or a single id).
 * @param string $context html (tiles), pdf (file names), text (plain names).
 * @return string Escaped HTML (or plain text for "text").
 */
function mankai_fu_render_file_tiles( $value, $context = 'html' ) {
	$ids = array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : array( $value ) ) ) );
	if ( empty( $ids ) ) {
		return '';
	}
	$names = array();
	foreach ( $ids as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) {
			$names[ $id ] = mankai_fu_describe( $id );
		}
	}
	if ( empty( $names ) ) {
		return '';
	}
	if ( 'text' === $context ) {
		return implode( ', ', wp_list_pluck( $names, 'name' ) );
	}
	if ( 'pdf' === $context ) {
		return esc_html( implode( ', ', wp_list_pluck( $names, 'name' ) ) );
	}

	$html = '<div class="mk-files">';
	foreach ( $names as $id => $d ) {
		$private  = function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $id );
		$view     = function_exists( 'mankai_private_media_delivery_url' ) ? (string) mankai_private_media_delivery_url( $id ) : (string) wp_get_attachment_url( $id );
		$download = $private && function_exists( 'mankai_private_media_delivery_url' ) ? (string) mankai_private_media_delivery_url( $id, null, 0, true ) : $view;
		if ( '' === $view ) {
			$html .= '<span class="mk-file mk-file--locked"><span class="mk-file__thumb"><span class="mk-file__ext">' . esc_html( $d['ext'] ) . '</span></span><span class="mk-file__name">' . esc_html( $d['name'] ) . '</span></span>';
			continue;
		}
		$thumb = '';
		if ( 'image' === $d['kind'] ) {
			$src   = wp_get_attachment_image_src( $id, 'medium' );
			$thumb = ( is_array( $src ) && ! empty( $src[0] ) ) ? (string) $src[0] : $view;
		}
		$html .= '<a class="mk-file mk-file--' . esc_attr( $d['kind'] ) . '" href="' . esc_url( $view ) . '" target="_blank" rel="noopener" data-mk-file="1" data-kind="' . esc_attr( $d['kind'] ) . '" data-name="' . esc_attr( $d['name'] ) . '" data-download="' . esc_url( $download ) . '" title="' . esc_attr( $d['name'] ) . '">';
		$html .= '<span class="mk-file__thumb">';
		$html .= '' !== $thumb
			? '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async" />'
			: '<span class="mk-file__ext">' . esc_html( $d['ext'] ) . '</span>';
		$html .= '</span><span class="mk-file__name">' . esc_html( $d['name'] ) . '</span></a>';
	}
	$html .= '</div>';
	return $html . mankai_fu_viewer_assets();
}

/**
 * The stylesheet the previews, the upload area and the viewer share, as a <link> where the call is (once
 * per request; a link inside AJAX-inserted HTML still loads).
 *
 * @return string
 */
function mankai_fu_style_tag() {
	$rel  = 'assets/css/file-uploads.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return '';
	}
	wp_register_style( 'mankai-file-uploads', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ) );
	ob_start();
	wp_print_styles( 'mankai-file-uploads' );
	$styles = (string) ob_get_clean();
	return $styles;
}

/**
 * Popup viewer: its stylesheet and script, printed where the call is, once per request (the script
 * also guards against running twice).
 *
 * @return string
 */
function mankai_fu_viewer_assets() {
	$i18n = array(
		'download'  => __( 'Download', 'mankai-crm' ),
		'close'     => __( 'Close', 'mankai-crm' ),
		'noPreview' => __( 'There is no preview for this type of file. Use Download to open it.', 'mankai-crm' ),
	);
	ob_start();
	mankai_portal_print_script_file( 'mankai-file-viewer', 'assets/js/file-viewer.js', array( 'mankaiFileViewerI18n' => $i18n ) );
	$script = (string) ob_get_clean();
	return mankai_fu_style_tag() . $script;
}

/**
 * Upload area for one question (the page script mounts it with window.mankaiFileUpload).
 *
 * @param array<string,mixed> $field    Form field.
 * @param string              $name     Name for the submitted references (ends in []).
 * @param string              $input_id Id for the file input (label target).
 * @return string
 */
function mankai_fu_field_html( array $field, $name, $input_id = '' ) {
	$fid      = mankai_fu_clean_field_id( $field['id'] ?? '' );
	$mimes    = mankai_fu_field_mimes( $field );
	$max      = mankai_fu_max_bytes( $field );
	$multiple = ! empty( $field['multiple'] );
	$required = ! empty( $field['required'] );
	$hint_id  = 'mk-upload-hint-' . $fid;
	$html     = '<div class="mk-upload" data-mk-upload="1" data-field="' . esc_attr( $fid ) . '" data-name="' . esc_attr( $name ) . '" data-multiple="' . ( $multiple ? '1' : '0' ) . '" data-max-files="' . esc_attr( (string) mankai_fu_max_files() ) . '" data-max-bytes="' . esc_attr( (string) $max ) . '">';
	$html    .= '<div class="mk-upload__drop" role="button" tabindex="0" aria-describedby="' . esc_attr( $hint_id ) . '">';
	$html    .= '<span class="mk-upload__cta">' . esc_html( $multiple ? __( 'Add files', 'mankai-crm' ) : __( 'Add a file', 'mankai-crm' ) ) . '</span>';
	$html    .= '<span class="mk-upload__or">' . esc_html( $multiple ? __( 'or drag them here', 'mankai-crm' ) : __( 'or drag it here', 'mankai-crm' ) ) . '</span>';
	$html    .= '<span class="mk-upload__hint" id="' . esc_attr( $hint_id ) . '">' . esc_html( mankai_fu_hint( $mimes, $max, $multiple ) ) . '</span>';
	$html    .= '</div>';
	$html    .= '<input type="file" class="mk-upload__input"' . ( '' !== $input_id ? ' id="' . esc_attr( $input_id ) . '"' : '' ) . ' accept="' . esc_attr( mankai_fu_accept_attr( $mimes ) ) . '"' . ( $multiple ? ' multiple' : '' ) . ' hidden />';
	$html    .= '<input type="text" class="mk-upload__proxy" tabindex="-1" aria-hidden="true" autocomplete="off" value=""' . ( $required ? ' required' : '' ) . ' />';
	$html    .= '<div class="mk-files mk-upload__list" aria-live="polite"></div>';
	$html    .= '<div class="mk-upload__values"></div>';
	$html    .= '<p class="mk-upload__error" role="alert" hidden></p>';
	$html    .= '</div>';
	return $html;
}

/**
 * Upload component: its script, then the viewer and the shared stylesheet, printed where the call is,
 * once per request (the script also guards against running twice). Page scripts mount it with
 * window.mankaiFileUpload.
 *
 * @return string
 */
function mankai_fu_uploader_assets() {
	$i18n = array(
		'failed'   => __( 'The file could not be uploaded. Please try again.', 'mankai-crm' ),
		'network'  => __( 'The upload stopped - check your internet connection and add the file again.', 'mankai-crm' ),
		/* translators: %s: size. */
		'tooBig'   => __( 'That file is larger than %s.', 'mankai-crm' ),
		/* translators: %d: number of files. */
		'tooMany'  => __( 'You can add up to %d files here.', 'mankai-crm' ),
		/* translators: %s: file name. */
		'remove'   => __( 'Remove %s', 'mankai-crm' ),
		'wait'     => __( 'Please wait for your files to finish uploading.', 'mankai-crm' ),
		'required' => __( 'Please add a file.', 'mankai-crm' ),
	);
	ob_start();
	mankai_portal_print_script_file( 'mankai-file-upload', 'assets/js/file-upload.js', array( 'mankaiFileUploadI18n' => $i18n ) );
	$script = (string) ob_get_clean();
	return $script . mankai_fu_viewer_assets();
}
