<?php
/**
 * Conversation attachment storage, caps, and signed delivery handler.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/media-legacy.php';

/**
 * Deny directory listing and script execution in a conversation upload folder.
 *
 * Files are delivered only through the signed handler. Direct HTTP to
 * `uploads/cp-conv/` must not execute PHP or serve an index.
 *
 * @param string $dir Absolute directory.
 * @return void
 */
function mankai_conv_attachment_protect_dir( $dir ) {
	$dir = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $dir ) : (string) $dir;
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}

	$index = $dir . '/index.php';
	if ( ! file_exists( $index ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard file.
		file_put_contents( $index, "<?php\n// Silence is golden.\n" );
	}

	$htaccess = $dir . '/.htaccess';
	if ( ! file_exists( $htaccess ) ) {
		$rules = "# Conversation attachments — deny script execution.\n"
			. "# Delivery is the signed cp_conv_media handler, not this path.\n"
			. "Options -ExecCGI -Indexes\n"
			. "<IfModule mod_php.c>\n\tphp_flag engine off\n</IfModule>\n"
			. "<IfModule mod_php7.c>\n\tphp_flag engine off\n</IfModule>\n"
			. "<IfModule mod_php8.c>\n\tphp_flag engine off\n</IfModule>\n"
			. "<FilesMatch \"\\.(?i:php|phtml|phar|cgi|pl|py|exe|js)$\">\n"
			. "\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n"
			. "\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n"
			. "</FilesMatch>\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $htaccess, $rules );
	}
}

/**
 * Private conversations root: {mankai-private}/conversations.
 *
 * Same vault as galleries and print-orders. Not a second store.
 *
 * @return string Normalized path with no trailing slash, or empty.
 */
function mankai_conv_storage_root() {
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}

	$base = '';
	if ( function_exists( 'mankai_private_media_storage_root' ) ) {
		$base = (string) mankai_private_media_storage_root();
	}
	if ( function_exists( 'apply_filters' ) ) {
		$base = (string) apply_filters( 'mankai_private_media_storage_root', $base );
	}
	$base = $base && function_exists( 'wp_normalize_path' )
		? wp_normalize_path( rtrim( $base, '/\\' ) )
		: rtrim( str_replace( '\\', '/', $base ), '/' );
	if ( '' === $base ) {
		return '';
	}

	$root = $base . '/conversations';
	mankai_private_media_mkdir( $root );

	return $root;
}

/**
 * Normalize a filesystem path for jail compares (forward slashes, no trailing slash).
 *
 * @param string $path Absolute or relative path.
 * @return string
 */
function mankai_conv_fs_path( $path ) {
	$path = function_exists( 'wp_normalize_path' )
		? wp_normalize_path( (string) $path )
		: str_replace( '\\', '/', (string) $path );
	return rtrim( $path, '/' );
}

/**
 * Whether this host treats drive-letter paths as case-insensitive.
 *
 * @param string $path Normalized path.
 * @return bool
 */
function mankai_conv_fs_casefold( $path ) {
	return ( defined( 'DIRECTORY_SEPARATOR' ) && '\\' === DIRECTORY_SEPARATOR )
		|| (bool) preg_match( '/^[A-Za-z]:\//', (string) $path );
}

/**
 * Resolve $abs through the nearest existing ancestor.
 *
 * New upload dests do not exist yet; realpath() of the file is false. Walking
 * up to an existing folder (then appending the missing tail) keeps the jail
 * aligned with the vault's realpath — including Windows drive-letter case and
 * junctions.
 *
 * @param string $abs Absolute path.
 * @return string Normalized path.
 */
function mankai_conv_fs_logical_realpath( $abs ) {
	$abs   = mankai_conv_fs_path( $abs );
	$extra = array();
	$probe = $abs;
	for ( $n = 0; $n < 48 && '' !== $probe && '/' !== $probe && ! preg_match( '/^[A-Za-z]:$/', $probe ); $n++ ) {
		$real = realpath( $probe );
		if ( false !== $real ) {
			$base = mankai_conv_fs_path( $real );
			if ( ! $extra ) {
				return $base;
			}
			return mankai_conv_fs_path( $base . '/' . implode( '/', array_reverse( $extra ) ) );
		}
		$name = basename( $probe );
		if ( '' === $name ) {
			break;
		}
		$extra[] = $name;
		$next    = mankai_conv_fs_path( dirname( $probe ) );
		if ( $next === $probe ) {
			break;
		}
		$probe = $next;
	}
	return $abs;
}

/**
 * Whether $path is the conversations root or a child of it.
 *
 * @param string $path Normalized candidate.
 * @param string $root Normalized conversations root.
 * @return bool
 */
function mankai_conv_fs_under_root( $path, $root ) {
	$path = mankai_conv_fs_path( $path );
	$root = mankai_conv_fs_path( $root );
	if ( '' === $path || '' === $root ) {
		return false;
	}
	if ( mankai_conv_fs_casefold( $path ) || mankai_conv_fs_casefold( $root ) ) {
		$path = strtolower( $path );
		$root = strtolower( $root );
	}
	return ( $path === $root || 0 === strpos( $path, $root . '/' ) );
}

/**
 * Create a jailed conversation directory (and defense-in-depth guards).
 *
 * Treats a successful mkdir by a concurrent request as success.
 *
 * @param string $dir Absolute directory.
 * @return bool
 */
function mankai_conv_ensure_dir( $dir ) {
	$dir = mankai_conv_fs_path( $dir );
	if ( '' === $dir || ! mankai_conv_path_is_safe( $dir ) ) {
		return false;
	}
	if ( ! is_dir( $dir ) ) {
		mankai_private_media_mkdir( $dir );
	}
	if ( ! is_dir( $dir ) && function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $dir );
	}
	if ( ! is_dir( $dir ) ) {
		return false;
	}
	mankai_conv_attachment_protect_dir( $dir );
	return true;
}

/**
 * Directory for one conversation: {storage_root}/{conversation_id}.
 *
 * @param int $conversation_id Conversation row id.
 * @return string Normalized path or empty.
 */
function mankai_conv_conversation_dir( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return '';
	}
	$root = mankai_conv_storage_root();
	if ( '' === $root ) {
		return '';
	}
	$path = mankai_conv_fs_path( $root . '/' . $conversation_id );
	if ( ! mankai_conv_path_is_safe( $path ) ) {
		return '';
	}
	return $path;
}

/**
 * Whether $abs is jailed under the private conversations root.
 *
 * Integer id segment required. Refuses `..` and anything outside the root.
 * Missing dest files are allowed when an existing ancestor stays in the vault.
 *
 * @param string $abs Absolute path.
 * @return bool
 */
function mankai_conv_path_is_safe( $abs ) {
	$abs = mankai_conv_fs_path( $abs );
	if ( '' === $abs || false !== strpos( $abs, "\0" ) || false !== strpos( $abs, '..' ) ) {
		return false;
	}

	$root = mankai_conv_storage_root();
	if ( '' === $root ) {
		return false;
	}
	$root      = mankai_conv_fs_path( $root );
	$root_real = realpath( $root );
	if ( false !== $root_real ) {
		$root = mankai_conv_fs_path( $root_real );
	}

	$check = mankai_conv_fs_logical_realpath( $abs );
	if ( ! mankai_conv_fs_under_root( $check, $root ) ) {
		return false;
	}

	$rel_path = $check;
	$rel_root = $root;
	if ( mankai_conv_fs_casefold( $rel_path ) || mankai_conv_fs_casefold( $rel_root ) ) {
		$rel_path = strtolower( $rel_path );
		$rel_root = strtolower( $rel_root );
	}
	$rel = trim( (string) substr( $rel_path, strlen( $rel_root ) ), '/' );
	if ( '' === $rel ) {
		return true;
	}
	$parts = explode( '/', $rel );
	if ( ! preg_match( '/^[1-9][0-9]*$/', (string) $parts[0] ) ) {
		return false;
	}
	foreach ( $parts as $part ) {
		if ( '' === $part || '.' === $part || '..' === $part ) {
			return false;
		}
	}
	return true;
}

/**
 * Classify a stored relative path. Empty when unsafe.
 *
 * @param string $rel Relative path from meta.
 * @return array{kind:string,id:int,name:string,rel:string}|null
 */
function mankai_conv_attachment_parse_rel( $rel ) {
	$rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
	if ( '' === $rel || false !== strpos( $rel, "\0" ) || false !== strpos( $rel, '..' ) ) {
		return null;
	}
	if ( 0 === strpos( $rel, 'conversations/' ) ) {
		$rest = substr( $rel, strlen( 'conversations/' ) );
		if ( ! preg_match( '/^([1-9][0-9]*)\/([^\/]+)$/', $rest, $m ) ) {
			return null;
		}
		return array(
			'kind' => 'private',
			'id'   => (int) $m[1],
			'name' => (string) $m[2],
			'rel'  => $rel,
		);
	}
	if ( 0 === strpos( $rel, 'cp-conv/' ) ) {
		$rest = substr( $rel, strlen( 'cp-conv/' ) );
		if ( ! preg_match( '/^([1-9][0-9]*)\/([^\/]+)$/', $rest, $m ) ) {
			return null;
		}
		return array(
			'kind' => 'legacy',
			'id'   => (int) $m[1],
			'name' => (string) $m[2],
			'rel'  => $rel,
		);
	}
	return null;
}

/**
 * `accept` attribute for the file input.
 *
 * @return string
 */
function mankai_conv_attachment_accept_attr() {
	$out = array();
	foreach ( mankai_conv_attachment_allowed_extensions() as $ext ) {
		$ext = strtolower( preg_replace( '/[^a-z0-9]/', '', (string) $ext ) );
		if ( '' !== $ext ) {
			$out[] = '.' . $ext;
		}
	}
	return implode( ',', $out );
}

/**
 * Maximum files on one message.
 *
 * @return int
 */
function mankai_conv_attachment_max_per_message() {
	return max( 1, (int) apply_filters( 'mankai_conv_attachment_max_per_message', 5 ) );
}

/**
 * Combined size cap for one message.
 *
 * @return int
 */
function mankai_conv_attachment_max_message_bytes() {
	$mb = defined( 'MB_IN_BYTES' ) ? MB_IN_BYTES : 1048576;
	return max( 1, (int) apply_filters( 'mankai_conv_attachment_max_message_bytes', 25 * $mb ) );
}

/**
 * Combined size cap for one conversation.
 *
 * @return int
 */
function mankai_conv_attachment_max_conversation_bytes() {
	$mb = defined( 'MB_IN_BYTES' ) ? MB_IN_BYTES : 1048576;
	return max( 1, (int) apply_filters( 'mankai_conv_attachment_max_conversation_bytes', 100 * $mb ) );
}

/**
 * Normalize one stored attachment record. Never includes a path or URL.
 *
 * @param mixed $item Raw record.
 * @return array{id:int,filename:string,type:string,size:int,size_label:string,unavailable:bool}|null
 */
function mankai_conv_attachment_normalize_record( $item ) {
	if ( ! is_array( $item ) ) {
		return null;
	}
	$id   = absint( $item['id'] ?? $item['attachment_id'] ?? 0 );
	$name = sanitize_file_name( (string) ( $item['filename'] ?? $item['name'] ?? '' ) );
	if ( ! $id || '' === $name ) {
		return null;
	}
	$type = strtolower( (string) ( $item['type'] ?? pathinfo( $name, PATHINFO_EXTENSION ) ) );
	$type = preg_replace( '/[^a-z0-9]/', '', $type );
	$size = absint( $item['size'] ?? $item['bytes'] ?? 0 );
	return array(
		'id'          => $id,
		'filename'    => $name,
		'type'        => $type,
		'size'        => $size,
		'size_label'  => mankai_conv_attachment_size_label( $size ),
		'unavailable' => ! empty( $item['unavailable'] ) || ! empty( $item['deleted'] ),
	);
}

/**
 * Attachment records stored on a message row.
 *
 * @param array<string,mixed> $row Message row.
 * @return array<int, array{id:int,filename:string,type:string,size:int,size_label:string}>
 */
function mankai_conv_attachment_records_from_row( array $row ) {
	$raw   = $row['ctx_extra'] ?? '';
	$extra = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
	if ( ! is_array( $extra ) || empty( $extra['attachments'] ) || ! is_array( $extra['attachments'] ) ) {
		return array();
	}
	$out = array();
	foreach ( $extra['attachments'] as $item ) {
		$norm = mankai_conv_attachment_normalize_record( $item );
		if ( $norm ) {
			$out[] = $norm;
		}
	}
	return $out;
}

/**
 * Human size label.
 *
 * @param int $bytes Bytes.
 * @return string
 */
function mankai_conv_attachment_size_label( $bytes ) {
	$bytes = absint( $bytes );
	if ( function_exists( 'size_format' ) ) {
		$label = size_format( $bytes );
		return is_string( $label ) ? $label : (string) $bytes;
	}
	if ( $bytes >= 1048576 ) {
		return (string) round( $bytes / 1048576, 1 ) . ' MB';
	}
	if ( $bytes >= 1024 ) {
		return (string) round( $bytes / 1024 ) . ' KB';
	}
	return (string) $bytes . ' B';
}

/**
 * Filename + type lines for notification emails. Never a URL.
 *
 * @param array<int, array<string,mixed>> $rows Message rows.
 * @return array<int, string>
 */
function mankai_conv_attachment_email_lines( array $rows ) {
	$lines = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		foreach ( mankai_conv_attachment_records_from_row( $row ) as $item ) {
			if ( ! empty( $item['unavailable'] ) ) {
				continue;
			}
			$label = (string) $item['filename'];
			$type  = strtoupper( (string) $item['type'] );
			if ( '' !== $type ) {
				$label .= ' (' . $type . ')';
			}
			$lines[] = $label;
		}
	}
	return $lines;
}

/**
 * Whether adding these bytes/files would exceed a storage cap.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $new_bytes       Incoming bytes.
 * @param int $message_count   Files about to land on one message.
 * @param int $message_bytes   Combined bytes about to land on one message.
 * @return true|WP_Error
 */
function mankai_conv_attachment_check_caps( $conversation_id, $new_bytes, $message_count = 1, $message_bytes = 0 ) {
	$conversation_id = absint( $conversation_id );
	$new_bytes       = absint( $new_bytes );
	$message_count   = absint( $message_count );
	$message_bytes   = absint( $message_bytes ? $message_bytes : $new_bytes );

	if ( $message_count > mankai_conv_attachment_max_per_message() ) {
		return new WP_Error(
			'cp_conv_att_message_count',
			sprintf(
				/* translators: %d: file count */
				__( 'You can attach up to %d files to one message.', 'mankai-crm' ),
				mankai_conv_attachment_max_per_message()
			)
		);
	}
	if ( $message_bytes > mankai_conv_attachment_max_message_bytes() ) {
		return new WP_Error(
			'cp_conv_att_message_size',
			sprintf(
				/* translators: %s: human-readable size */
				__( 'Those files together are larger than the %s limit for one message.', 'mankai-crm' ),
				mankai_conv_attachment_size_label( mankai_conv_attachment_max_message_bytes() )
			)
		);
	}

	$used = $conversation_id ? mankai_conv_attachment_conversation_bytes( $conversation_id ) : 0;
	if ( ( $used + $new_bytes ) > mankai_conv_attachment_max_conversation_bytes() ) {
		return new WP_Error(
			'cp_conv_att_conversation_size',
			sprintf(
				/* translators: %s: human-readable size */
				__( 'This conversation has reached its %s file limit.', 'mankai-crm' ),
				mankai_conv_attachment_size_label( mankai_conv_attachment_max_conversation_bytes() )
			)
		);
	}

	return true;
}

/**
 * Bytes already stored for a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return int
 */
function mankai_conv_attachment_conversation_bytes( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! isset( $wpdb ) ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$total = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(CAST(bytes.meta_value AS UNSIGNED)), 0)
			 FROM {$wpdb->postmeta} conv
			 INNER JOIN {$wpdb->postmeta} bytes
			   ON bytes.post_id = conv.post_id AND bytes.meta_key = %s
			 WHERE conv.meta_key = %s AND conv.meta_value = %s",
			'_mankai_conv_bytes',
			'_mankai_conv_conversation_id',
			(string) $conversation_id
		)
	);
	return absint( $total );
}

/**
 * Resolve attachment records that belong to this conversation.
 *
 * @param int   $conversation_id Conversation ID.
 * @param int[] $ids             Attachment IDs.
 * @return array{ok:bool,error:string,items:array<int, array{id:int,filename:string,type:string,size:int,size_label:string}>}
 */
function mankai_conv_attachment_rows_from_ids( $conversation_id, array $ids ) {
	$conversation_id = absint( $conversation_id );
	$out             = array(
		'ok'    => false,
		'error' => '',
		'items' => array(),
	);
	$clean           = array();
	foreach ( $ids as $id ) {
		$id = absint( $id );
		if ( $id && ! in_array( $id, $clean, true ) ) {
			$clean[] = $id;
		}
	}
	if ( ! $clean ) {
		$out['ok'] = true;
		return $out;
	}

	$bytes = 0;
	foreach ( $clean as $id ) {
		$cid = absint( get_post_meta( $id, '_mankai_conv_conversation_id', true ) );
		if ( $cid !== $conversation_id || ( function_exists( 'get_post_type' ) && 'attachment' !== get_post_type( $id ) ) ) {
			$out['error'] = __( 'One of those files is no longer available.', 'mankai-crm' );
			return $out;
		}
		$item = mankai_conv_attachment_normalize_record(
			array(
				'id'       => $id,
				'filename' => (string) get_post_meta( $id, '_mankai_conv_original_name', true ),
				'type'     => (string) get_post_meta( $id, '_mankai_conv_type', true ),
				'size'     => absint( get_post_meta( $id, '_mankai_conv_bytes', true ) ),
			)
		);
		if ( ! $item ) {
			$out['error'] = __( 'One of those files is no longer available.', 'mankai-crm' );
			return $out;
		}
		$bytes         += (int) $item['size'];
		$out['items'][] = $item;
	}

	$cap = mankai_conv_attachment_check_caps( $conversation_id, 0, count( $out['items'] ), $bytes );
	if ( is_wp_error( $cap ) ) {
		$out['error'] = $cap->get_error_message();
		$out['items'] = array();
		return $out;
	}

	$out['ok'] = true;
	return $out;
}

/**
 * Store an uploaded file under a randomised name.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $file            $_FILES element.
 * @return array{ok:bool,error:string,error_code:string,id:int,filename:string,type:string,size:int,size_label:string,stored:string}
 */
function mankai_conv_attachment_store( $conversation_id, array $file ) {
	$result = array(
		'ok'         => false,
		'error'      => '',
		'error_code' => '',
		'id'         => 0,
		'filename'   => '',
		'type'       => '',
		'size'       => 0,
		'size_label' => '',
		'stored'     => '',
	);

	$conversation_id = absint( $conversation_id );
	$name            = (string) ( $file['name'] ?? '' );
	$tmp             = (string) ( $file['tmp_name'] ?? '' );
	$size            = absint( $file['size'] ?? 0 );
	$error           = absint( $file['error'] ?? 0 );

	if ( ! $conversation_id || ! $tmp || $error ) {
		$result['error'] = __( 'That file could not be uploaded.', 'mankai-crm' );
		return $result;
	}

	$valid = mankai_conv_attachment_validate( $name, $tmp, $size );
	if ( is_wp_error( $valid ) ) {
		$result['error']      = $valid->get_error_message();
		$result['error_code'] = $valid->get_error_code();
		return $result;
	}

	$cap = mankai_conv_attachment_check_caps( $conversation_id, $size, 1, $size );
	if ( is_wp_error( $cap ) ) {
		$result['error']      = $cap->get_error_message();
		$result['error_code'] = $cap->get_error_code();
		return $result;
	}

	$stored = mankai_conv_attachment_storage_name( $name );
	$dir    = mankai_conv_conversation_dir( $conversation_id );
	if ( '' === $dir || ! mankai_conv_ensure_dir( $dir ) ) {
		$result['error']      = __( 'File storage is not available right now.', 'mankai-crm' );
		$result['error_code'] = 'cp_conv_att_storage';
		return $result;
	}
	$dest = mankai_conv_fs_path( $dir ) . '/' . $stored;
	if ( ! mankai_conv_path_is_safe( $dest ) ) {
		$result['error']      = __( 'File storage is not available right now.', 'mankai-crm' );
		$result['error_code'] = 'cp_conv_att_storage';
		return $result;
	}

	// wp_handle_upload() (WordPress.org Plugin Check) into this conversation's private folder under the random
	// name; a file that ends up anywhere else is deleted and refused (upload-placement.php). Its default mimes are
	// the get_allowed_mime_types() mankai_conv_attachment_validate() already sniffed against.
	$uploaded = function_exists( 'mankai_private_media_place_upload' )
		? mankai_private_media_place_upload( $file, mankai_conv_fs_path( $dir ), $stored, array( 'test_form' => false ) )
		: new WP_Error( 'mankai_private_upload_misplaced', '' );
	if ( is_wp_error( $uploaded ) ) {
		$result['error']      = __( 'That file could not be stored.', 'mankai-crm' );
		$result['error_code'] = $uploaded->get_error_code();
		return $result;
	}
	if ( function_exists( 'chmod' ) ) {
		@chmod( $dest, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod,WordPress.PHP.NoSilencedErrors.Discouraged -- same as core's upload handler: leave the stored file readable.
	}

	$rel  = 'conversations/' . $conversation_id . '/' . $stored;
	$ext  = strtolower( (string) pathinfo( $stored, PATHINFO_EXTENSION ) );
	$mime = 'application/octet-stream';
	if ( function_exists( 'wp_check_filetype' ) ) {
		$ft = wp_check_filetype( $stored );
		if ( ! empty( $ft['type'] ) ) {
			$mime = (string) $ft['type'];
		}
	}

	// Index post only — do not pass $dest or WP will rewrite it under uploads.
	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			'post_title'     => sanitize_file_name( $name ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		),
		false,
		0,
		true
	);
	if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
		wp_delete_file( $dest );
		$result['error'] = __( 'That file could not be stored.', 'mankai-crm' );
		return $result;
	}

	if ( function_exists( 'mankai_private_media_set_attached_file' ) ) {
		mankai_private_media_set_attached_file( (int) $attachment_id, $dest );
	} else {
		update_post_meta( (int) $attachment_id, '_wp_attached_file', '' );
	}
	update_post_meta( (int) $attachment_id, '_mankai_conv_conversation_id', $conversation_id );
	update_post_meta( (int) $attachment_id, '_mankai_conv_original_name', sanitize_file_name( $name ) );
	update_post_meta( (int) $attachment_id, '_mankai_conv_type', $ext );
	update_post_meta( (int) $attachment_id, '_mankai_conv_bytes', $size );
	update_post_meta( (int) $attachment_id, '_mankai_conv_relpath', $rel );

	if ( function_exists( 'mankai_private_media_mark' ) ) {
		$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
		mankai_private_media_mark( (int) $attachment_id, true, $uid ? $uid : null );
	}

	$norm                 = mankai_conv_attachment_normalize_record(
		array(
			'id'       => (int) $attachment_id,
			'filename' => $name,
			'type'     => $ext,
			'size'     => $size,
		)
	);
	$result['ok']         = true;
	$result['id']         = (int) $attachment_id;
	$result['filename']   = $norm ? $norm['filename'] : sanitize_file_name( $name );
	$result['type']       = $norm ? $norm['type'] : $ext;
	$result['size']       = $size;
	$result['size_label'] = $norm ? $norm['size_label'] : mankai_conv_attachment_size_label( $size );
	$result['stored']     = $stored;
	return $result;
}

/**
 * Whether staff already deleted this attachment's bytes.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function mankai_conv_attachment_is_deleted( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	return (bool) get_post_meta( $attachment_id, '_mankai_conv_deleted', true );
}

/**
 * Mark one attachment slot unavailable in stored ctx_extra JSON.
 *
 * @param mixed $extra          Decoded ctx_extra.
 * @param int   $attachment_id  Attachment ID.
 * @return array{0:mixed,1:bool} Extra and whether it changed.
 */
function mankai_conv_attachment_apply_unavailable_to_extra( $extra, $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! is_array( $extra ) || ! $attachment_id || empty( $extra['attachments'] ) || ! is_array( $extra['attachments'] ) ) {
		return array( $extra, false );
	}
	$changed = false;
	foreach ( $extra['attachments'] as $i => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$id = absint( $item['id'] ?? $item['attachment_id'] ?? 0 );
		if ( $id !== $attachment_id || ! empty( $item['unavailable'] ) ) {
			continue;
		}
		$extra['attachments'][ $i ]['unavailable'] = true;
		$changed                                   = true;
	}
	return array( $extra, $changed );
}

/**
 * Persist unavailable flags on every message in this conversation that lists the file.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $attachment_id   Attachment ID.
 * @return int Messages updated.
 */
function mankai_conv_attachment_mark_unavailable_in_messages( $conversation_id, $attachment_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$attachment_id   = absint( $attachment_id );
	if ( ! $conversation_id || ! $attachment_id || ! isset( $wpdb ) || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return 0;
	}
	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, ctx_extra FROM %i WHERE conversation_id = %d AND attachment_count > 0 AND deleted_at IS NULL',
			$table,
			$conversation_id
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		return 0;
	}
	$updated = 0;
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$raw                     = $row['ctx_extra'] ?? '';
		$extra                   = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		list( $extra, $changed ) = mankai_conv_attachment_apply_unavailable_to_extra( $extra, $attachment_id );
		if ( ! $changed ) {
			continue;
		}
		$json = wp_json_encode( $extra );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->update(
			$table,
			array( 'ctx_extra' => is_string( $json ) ? $json : '' ),
			array( 'id' => absint( $row['id'] ?? 0 ) )
		);
		if ( false !== $ok ) {
			++$updated;
		}
	}
	return $updated;
}

/**
 * Delete conversation attachment bytes. The message slot stays as unavailable.
 *
 * Staff-only caller. Jailed unlink. Does not leftover-delete the folder.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $attachment_id   Attachment ID.
 * @return array{ok:bool,error:string,error_code:string,already:bool}
 */
function mankai_conv_attachment_delete( $conversation_id, $attachment_id ) {
	$conversation_id = absint( $conversation_id );
	$attachment_id   = absint( $attachment_id );
	$out             = array(
		'ok'         => false,
		'error'      => '',
		'error_code' => '',
		'already'    => false,
	);
	if ( ! $conversation_id || ! $attachment_id ) {
		$out['error']      = __( 'That file is no longer available.', 'mankai-crm' );
		$out['error_code'] = 'cp_conv_att_missing';
		return $out;
	}
	if ( function_exists( 'get_post_type' ) && 'attachment' !== get_post_type( $attachment_id ) ) {
		$out['error']      = __( 'That file is no longer available.', 'mankai-crm' );
		$out['error_code'] = 'cp_conv_att_missing';
		return $out;
	}
	$bound = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $attachment_id, '_mankai_conv_conversation_id', true ) ) : 0;
	if ( $bound !== $conversation_id ) {
		$out['error']      = __( 'That file is no longer available.', 'mankai-crm' );
		$out['error_code'] = 'cp_conv_att_missing';
		return $out;
	}

	if ( mankai_conv_attachment_is_deleted( $attachment_id ) ) {
		mankai_conv_attachment_mark_unavailable_in_messages( $conversation_id, $attachment_id );
		$out['ok']      = true;
		$out['already'] = true;
		return $out;
	}

	$path = mankai_conv_attachment_path( $attachment_id );
	if ( '' !== $path && is_file( $path ) && mankai_conv_path_is_safe( $path ) ) {
		wp_delete_file( $path ); // A missing file counts as deleted.
	}

	if ( function_exists( 'update_post_meta' ) ) {
		update_post_meta( $attachment_id, '_mankai_conv_deleted', time() );
		update_post_meta( $attachment_id, '_mankai_conv_bytes', 0 );
	}

	mankai_conv_attachment_mark_unavailable_in_messages( $conversation_id, $attachment_id );

	$out['ok'] = true;
	return $out;
}

/**
 * Absolute path for a conversation attachment.
 *
 * New writes: {private}/conversations/{id}/…
 * Legacy:     {uploads}/cp-conv/{id}/…, moved into the vault on first read.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function mankai_conv_attachment_path( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return '';
	}
	if ( mankai_conv_attachment_is_deleted( $attachment_id ) ) {
		return '';
	}
	$rel = (string) get_post_meta( $attachment_id, '_mankai_conv_relpath', true );
	if ( '' === $rel ) {
		$rel = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
	}
	$parsed = mankai_conv_attachment_parse_rel( $rel );
	if ( ! $parsed ) {
		return '';
	}

	if ( 'private' === $parsed['kind'] ) {
		$dir = mankai_conv_conversation_dir( $parsed['id'] );
		if ( '' === $dir ) {
			return '';
		}
		$path = mankai_conv_fs_path( function_exists( 'mankai_private_media_pull_legacy' ) ? mankai_private_media_pull_legacy( $dir . '/' . $parsed['name'] ) : $dir . '/' . $parsed['name'] );
		if ( ! is_file( $path ) || ! mankai_conv_path_is_safe( $path ) ) {
			return '';
		}
		$real = realpath( $path );
		return ( false !== $real ) ? mankai_conv_fs_path( $real ) : $path;
	}

	return mankai_conv_legacy_move_to_vault( $attachment_id, $parsed );
}

/**
 * Live requester identity for a delivery URL.
 *
 * @param int $conversation_id Conversation ID.
 * @return array{staff:bool,participant_id:int}
 */
function mankai_conv_media_live_identity( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	$staff           = mankai_conv_user_is_staff();
	$pid             = 0;
	if ( $conversation_id && function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $conversation_id );
		if ( ! empty( $session['ok'] ) ) {
			$pid = absint( $session['participant_id'] ?? 0 );
		}
	}
	// Website chat visitors. Their per-conversation session cookie is scoped to
	// the portal and /wp-json/ paths, so it never reaches these root-path file
	// links and every image in the widget was refused. The widget's own visitor
	// cookie is sent site-wide and is signed; accept it only when it points at
	// this exact conversation, and bind to that chat's client participant.
	if ( ! $pid && $conversation_id
		&& function_exists( 'mankai_conv_public_visitor_payload' )
		&& function_exists( 'mankai_conv_public_resume_conversation_id' )
		&& function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$visitor = mankai_conv_public_visitor_payload();
		if ( is_array( $visitor ) && absint( mankai_conv_public_resume_conversation_id( $visitor ) ) === $conversation_id ) {
			$pid = absint( mankai_conv_claim_client_participant_id( $conversation_id ) );
		}
	}
	if ( ! $pid && $conversation_id && function_exists( 'get_current_user_id' ) && function_exists( 'mankai_conv_rest_participant_id_for_user' ) ) {
		$uid = absint( get_current_user_id() );
		$pid = $uid ? absint( mankai_conv_rest_participant_id_for_user( $conversation_id, $uid ) ) : 0;
	}
	if ( ! $pid && $conversation_id && function_exists( 'get_current_user_id' ) && function_exists( 'mankai_conv_participant_for' ) ) {
		$uid = absint( get_current_user_id() );
		if ( $uid ) {
			$pid = absint( mankai_conv_participant_for( $conversation_id, $staff ? 'staff' : 'client', '', $uid ) );
		}
	}
	$who = array(
		'staff'          => $staff,
		'participant_id' => $pid,
	);
	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_conv_media_live_identity', $who, $conversation_id );
		if ( is_array( $filtered ) ) {
			$who = $filtered;
		}
	}
	return $who;
}

/**
 * Echo one attachment row (filename, type, size). Links are signed URLs only.
 *
 * @param array<string,mixed> $att Attachment view.
 * @return void
 */
function mankai_conv_attachment_echo_item( array $att ) {
	$name        = (string) ( $att['filename'] ?? '' );
	$type        = strtolower( (string) ( $att['type'] ?? '' ) );
	$url         = (string) ( $att['url'] ?? '' );
	$preview     = (string) ( $att['preview_url'] ?? '' );
	$is_image    = ! empty( $att['is_image'] ) || ( function_exists( 'mankai_conv_attachment_is_image' ) && mankai_conv_attachment_is_image( $type ) );
	$unavailable = ! empty( $att['unavailable'] );
	$can_delete  = ! empty( $att['can_delete'] ) && $is_image && ! $unavailable;
	$badge       = strtoupper( $type );
	$kind        = $unavailable ? 'unavailable' : ( ( $is_image && '' !== $preview ) ? 'image' : 'file' );

	echo '<li class="cp-conv-msg__attachment cp-conv-msg__attachment--' . esc_attr( $kind ) . '"';
	if ( ! empty( $att['id'] ) ) {
		echo ' data-att-id="' . esc_attr( (string) (int) $att['id'] ) . '"';
	}
	echo '>';
	if ( $unavailable ) {
		$copy = $is_image
			? __( 'Image unavailable', 'mankai-crm' )
			: __( 'File unavailable', 'mankai-crm' );
		echo '<span class="cp-conv-msg__unavailable">' . esc_html( $copy ) . '</span>';
		echo '</li>';
		return;
	}
	// An image always has a preview ($kind says so); a file links to its signed URL when it has one.
	if ( 'image' === $kind ) {
		echo '<button type="button" class="cp-conv-msg__attachment-link" data-cp-conv-lightbox="1"><img class="cp-conv-msg__shot" src="' . esc_url( $preview ) . '" alt="' . esc_attr( $name ) . '" /></button>';
	} elseif ( '' !== $url ) {
		echo '<a class="cp-conv-msg__attachment-link" href="' . esc_url( $url ) . '"><span class="cp-conv-msg__filebadge">' . esc_html( $badge ? $badge : 'FILE' ) . '</span><span class="cp-conv-msg__filename">' . esc_html( $name ) . '</span></a>';
	} else {
		echo '<span class="cp-conv-msg__filebadge">' . esc_html( $badge ? $badge : 'FILE' ) . '</span><span class="cp-conv-msg__filename">' . esc_html( $name ) . '</span>';
	}
	if ( $can_delete ) {
		echo '<button type="button" class="cp-conv-msg__att-remove" data-att-id="' . esc_attr( (string) (int) ( $att['id'] ?? 0 ) ) . '" aria-label="' . esc_attr__( 'Remove image', 'mankai-crm' ) . '">&times;</button>';
	}
	echo '</li>';
}

/**
 * Handle `?cp_conv_media=&p=&c=&exp=&sig=` (and `&u=` when the link names a signed-in user).
 *
 * @return void
 */
function mankai_conv_handle_media_request() {
	// A signed link, not a form: the signature (compared with hash_equals() in mankai_conv_media_verify()) is the proof.
	if ( in_array( mankai_request_get_text( 'cp_conv_media' ), array( '', '0' ), true ) ) {
		return;
	}

	$attachment_id   = mankai_request_get_int( 'cp_conv_media' );
	$participant_id  = mankai_request_get_int( 'p' );
	$conversation_id = mankai_request_get_int( 'c' );
	$bound_user      = mankai_request_get_int( 'u' );
	$expires         = mankai_request_get_int( 'exp' );
	$signature       = mankai_request_get_text( 'sig' );
	$mode            = in_array( mankai_request_get_text( 'preview' ), array( '', '0' ), true ) ? '' : 'preview';

	$deny = static function () {
		if ( function_exists( 'status_header' ) ) {
			status_header( 403 );
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		exit;
	};

	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}

	if ( ! $attachment_id || ! $conversation_id || ! $participant_id ) {
		$deny();
	}
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' )
		&& is_wp_error( mankai_pi_rate_limit( 'conv_media', array( mankai_pi_client_ip(), (string) $conversation_id ), 60, 60 ) ) ) {
		$deny();
	}
	if ( ! mankai_conv_media_verify( $attachment_id, $participant_id, $conversation_id, $expires, $signature, $mode, $bound_user ) ) {
		$deny();
	}

	$bound = absint( get_post_meta( $attachment_id, '_mankai_conv_conversation_id', true ) );
	if ( $bound !== $conversation_id ) {
		$deny();
	}
	if ( function_exists( 'mankai_conv_get_participant' ) ) {
		$part = mankai_conv_get_participant( $participant_id );
		if ( ! is_array( $part ) || absint( $part['conversation_id'] ?? 0 ) !== $conversation_id || ! empty( $part['revoked_at'] ) ) {
			$deny();
		}
	}
	if ( ! mankai_conv_media_authorize_request( $conversation_id, $participant_id, $bound_user ) ) {
		$deny();
	}

	$path = mankai_conv_attachment_path( $attachment_id );
	if ( '' === $path || ! is_readable( $path ) ) {
		if ( function_exists( 'status_header' ) ) {
			status_header( 404 );
		}
		exit;
	}

	$display = (string) get_post_meta( $attachment_id, '_mankai_conv_original_name', true );
	if ( '' === $display ) {
		$display = basename( $path );
	}
	$display = str_replace( array( "\r", "\n", '"' ), '', $display );

	global $wp_query;
	if ( isset( $wp_query ) && is_object( $wp_query ) ) {
		$wp_query->is_404 = false;
	}
	if ( function_exists( 'status_header' ) ) {
		status_header( 200 );
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	$ext = strtolower( (string) get_post_meta( $attachment_id, '_mankai_conv_type', true ) );
	if ( '' === $ext ) {
		$ext = strtolower( (string) pathinfo( $display, PATHINFO_EXTENSION ) );
	}
	$ext  = preg_replace( '/[^a-z0-9]/', '', $ext );
	$mime = ( 'preview' === $mode && function_exists( 'mankai_conv_attachment_image_mime' ) )
		? mankai_conv_attachment_image_mime( $ext )
		: '';
	if ( 'preview' === $mode ) {
		if ( ! $mime || ( function_exists( 'mankai_conv_attachment_is_image' ) && ! mankai_conv_attachment_is_image( $ext ) ) ) {
			$deny();
		}
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: inline; filename="' . $display . '"' );
	} else {
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $display . '"' );
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Length: ' . (string) filesize( $path ) );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the attachment without loading it into memory.
	exit;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'mankai_conv_handle_media_request', 0 );
}
