<?php
/**
 * Filebase - media usage index ("Used in" + safe delete).
 *
 * A small reverse index ({prefix}mankai_media_refs) records every place an
 * attachment is referenced across the CRM, the WordPress site, and the
 * Photography Theme: options (site settings, login, email, watermark, doc
 * templates), post meta (thumbnails, galleries, print orders, session files,
 * receipts), post content (embedded images), user meta (client photos), and
 * term meta (category heroes).
 *
 * The index is maintained incrementally by save/meta/option hooks and can be
 * rebuilt in full at any time. Consumers register additional scanners via the
 * `mankai_filebase_usage_scanners` filters below.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The refs table (name, installer, existence check) and its option names live in usage-table.php.

// ─────────────────────────────────────────────────────────────────────────────
// Low-level ref helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Replace all refs for one source with a fresh set.
 *
 * @param string $source_type option|post|user|term.
 * @param string $source_key  Option name / meta key family / 'content'. '' = all keys for the source.
 * @param int    $source_id   Owning object ID (0 for options).
 * @param array  $refs        List of {attachment_id, context, is_url, source_key?}.
 */
function mankai_filebase_refs_replace( $source_type, $source_key, $source_id, array $refs ) {
	if ( ! mankai_filebase_refs_table_exists() ) {
		return;
	}
	global $wpdb;
	$table = mankai_filebase_refs_table();

	if ( '' === $source_key ) {
		$wpdb->delete(
			$table,
			array(
				'source_type' => $source_type,
				'source_id'   => (int) $source_id,
			),
			array( '%s', '%d' )
		);
	} else {
		$wpdb->delete(
			$table,
			array(
				'source_type' => $source_type,
				'source_key'  => $source_key,
				'source_id'   => (int) $source_id,
			),
			array( '%s', '%s', '%d' )
		);
	}

	$seen = array();
	foreach ( $refs as $ref ) {
		$att = absint( $ref['attachment_id'] ?? 0 );
		if ( ! $att ) {
			continue;
		}
		$key     = isset( $ref['source_key'] ) ? (string) $ref['source_key'] : $source_key;
		$context = sanitize_key( (string) ( $ref['context'] ?? '' ) );
		$dedupe  = $att . '|' . $key . '|' . $context;
		if ( isset( $seen[ $dedupe ] ) ) {
			continue;
		}
		$seen[ $dedupe ] = true;
		$wpdb->insert(
			$table,
			array(
				'attachment_id' => $att,
				'source_type'   => $source_type,
				'source_key'    => $key,
				'source_id'     => (int) $source_id,
				'context'       => $context,
				'is_url'        => ! empty( $ref['is_url'] ) ? 1 : 0,
			),
			array( '%d', '%s', '%s', '%d', '%s', '%d' )
		);
	}
}

/**
 * Resolve a URL to an attachment ID (tolerates -WxH size suffixes). Cached.
 *
 * @param string $url URL.
 * @return int
 */
function mankai_filebase_usage_url_to_id( $url ) {
	static $cache = array();
	$url          = trim( (string) $url );
	if ( '' === $url || false === strpos( $url, '/' ) ) {
		return 0;
	}
	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}
	$id = (int) attachment_url_to_postid( $url );
	if ( ! $id ) {
		$stripped = preg_replace( '/-\d+x\d+(\.[a-z0-9]{2,5})$/i', '$1', $url );
		if ( $stripped && $stripped !== $url ) {
			$id = (int) attachment_url_to_postid( $stripped );
		}
	}
	$cache[ $url ] = $id;
	return $id;
}

/**
 * Extract attachment IDs from an HTML blob (wp-image-N classes + upload URLs).
 *
 * @param string $html HTML.
 * @return array<int,int> Attachment IDs.
 */
function mankai_filebase_usage_ids_from_html( $html ) {
	$html = (string) $html;
	if ( '' === $html ) {
		return array();
	}
	$ids = array();
	if ( preg_match_all( '/wp-image-(\d+)/', $html, $m ) ) {
		foreach ( $m[1] as $id ) {
			$ids[] = (int) $id;
		}
	}
	$uploads  = wp_get_upload_dir();
	$base_url = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
	if ( '' !== $base_url && preg_match_all( '#' . preg_quote( $base_url, '#' ) . '[^\s"\'<>\)]+#', $html, $mu ) ) {
		foreach ( array_unique( $mu[0] ) as $url ) {
			$id = mankai_filebase_usage_url_to_id( $url );
			if ( $id ) {
				$ids[] = $id;
			}
		}
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// Scanners: options
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Watched options and their extractors.
 *
 * @return array<string,callable> option name => extractor returning refs.
 */
function mankai_filebase_usage_option_scanners() {
	$scanners = array(
		'mankai_engine_options'                => 'mankai_filebase_usage_scan_engine_options',
		'mankai_portal_portal_foundation_settings' => 'mankai_filebase_usage_scan_foundation',
		'mankai_portal_login_settings'             => 'mankai_filebase_usage_scan_login',
		'mankai_portal_email_events_config'        => 'mankai_filebase_usage_scan_email',
		'mankai_portal_watermark_settings'         => 'mankai_filebase_usage_scan_watermark',
		'mankai_portal_document_templates'         => 'mankai_filebase_usage_scan_doc_templates',
	);
	return apply_filters( 'mankai_filebase_usage_scanners', $scanners );
}

/**
 * Theme engine options: website hero/logo/gallery imagery (stored as IDs).
 *
 * @return array
 */
function mankai_filebase_usage_scan_engine_options() {
	$opts = get_option( 'mankai_engine_options' );
	if ( ! is_array( $opts ) ) {
		return array();
	}
	$refs = array();

	$image_keys = array(
		'logo_light_url'             => 'site_logo',
		'logo_dark_url'              => 'site_logo',
		'favicon_url'                => 'site_favicon',
		'hero_home_image'            => 'site_hero',
		'investment_hero_image'      => 'site_hero',
		'about_teaser_image'         => 'site_section',
		'photo_break_image'          => 'site_section',
		'cta_background_image'       => 'site_section',
		'final_cta_background_image' => 'site_section',
		'og_image_url'               => 'site_og',
		'four_oh_four_image'         => 'site_section',
	);
	foreach ( $image_keys as $key => $context ) {
		if ( empty( $opts[ $key ] ) ) {
			continue;
		}
		$val = $opts[ $key ];
		$id  = is_numeric( $val ) ? absint( $val ) : 0;
		$url = 0 === $id ? mankai_filebase_usage_url_to_id( (string) $val ) : 0;
		if ( $id > 0 || $url > 0 ) {
			$refs[] = array(
				'attachment_id' => $id > 0 ? $id : $url,
				'context'       => $context,
				'is_url'        => $id > 0 ? 0 : 1,
				'source_key'    => $key,
			);
		}
	}

	foreach ( array( 'hero_slides', 'modern_intro_slides' ) as $key ) {
		if ( empty( $opts[ $key ] ) ) {
			continue;
		}
		foreach ( explode( ',', (string) $opts[ $key ] ) as $piece ) {
			$id = absint( trim( $piece ) );
			if ( $id ) {
				$refs[] = array(
					'attachment_id' => $id,
					'context'       => 'site_slideshow',
					'source_key'    => $key,
				);
			}
		}
	}

	return $refs;
}

/**
 * CRM foundation settings: shell logos (URL-stored, ID companions preferred)
 * + session type images.
 *
 * @return array
 */
function mankai_filebase_usage_scan_foundation() {
	$opts = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: get_option( 'mankai_portal_portal_foundation_settings' );
	if ( ! is_array( $opts ) ) {
		return array();
	}
	$refs  = array();
	$shell = isset( $opts['shell'] ) && is_array( $opts['shell'] ) ? $opts['shell'] : array();

	$brand = array(
		'logo_url'          => array(
			'id_key'  => 'logo_id',
			'context' => 'crm_logo',
		),
		'logo_url_light'    => array(
			'id_key'  => 'logo_id_light',
			'context' => 'crm_logo',
		),
		'support_cta_image' => array(
			'id_key'  => 'support_cta_image_id',
			'context' => 'crm_support',
		),
	);
	foreach ( $brand as $url_key => $def ) {
		$id = absint( $shell[ $def['id_key'] ] ?? 0 );
		if ( $id && 'attachment' === get_post_type( $id ) ) {
			$refs[] = array(
				'attachment_id' => $id,
				'context'       => $def['context'],
				'source_key'    => 'shell.' . $url_key,
			);
			continue;
		}
		if ( empty( $shell[ $url_key ] ) ) {
			continue;
		}
		$id = mankai_filebase_usage_url_to_id( (string) $shell[ $url_key ] );
		if ( $id ) {
			$refs[] = array(
				'attachment_id' => $id,
				'context'       => $def['context'],
				'is_url'        => 1,
				'source_key'    => 'shell.' . $url_key,
			);
		}
	}

	if ( ! empty( $opts['session_types'] ) && is_array( $opts['session_types'] ) ) {
		foreach ( $opts['session_types'] as $st ) {
			$id = is_array( $st ) ? absint( $st['featured_image'] ?? 0 ) : 0;
			if ( $id ) {
				$refs[] = array(
					'attachment_id' => $id,
					'context'       => 'session_type',
					'source_key'    => 'session_types',
				);
			}
		}
	}

	return $refs;
}

/**
 * Login screen settings: logo + slides.
 *
 * @return array
 */
function mankai_filebase_usage_scan_login() {
	$opts = get_option( 'mankai_portal_login_settings' );
	if ( ! is_array( $opts ) ) {
		return array();
	}
	$refs = array();

	$logo_id = absint( $opts['logo_id'] ?? 0 );
	if ( ! $logo_id && ! empty( $opts['logo_url'] ) ) {
		$logo_id = mankai_filebase_usage_url_to_id( (string) $opts['logo_url'] );
	}
	if ( $logo_id ) {
		$refs[] = array(
			'attachment_id' => $logo_id,
			'context'       => 'login_logo',
			'source_key'    => 'logo',
		);
	}

	if ( ! empty( $opts['slides'] ) && is_array( $opts['slides'] ) ) {
		foreach ( $opts['slides'] as $slide ) {
			if ( ! is_array( $slide ) ) {
				continue;
			}
			$sid = absint( $slide['image_id'] ?? 0 );
			if ( ! $sid && ! empty( $slide['image_url'] ) ) {
				$sid = mankai_filebase_usage_url_to_id( (string) $slide['image_url'] );
			}
			if ( $sid ) {
				$refs[] = array(
					'attachment_id' => $sid,
					'context'       => 'login_slide',
					'source_key'    => 'slides',
				);
			}
		}
	}

	return $refs;
}

/**
 * Email events config: the email header logo (ID companion preferred,
 * URL-resolved fallback).
 *
 * @return array
 */
function mankai_filebase_usage_scan_email() {
	$opts = get_option( 'mankai_portal_email_events_config' );
	if ( ! is_array( $opts ) ) {
		return array();
	}
	$id = absint( $opts['global']['email_logo_id'] ?? 0 );
	if ( $id && 'attachment' === get_post_type( $id ) ) {
		return array(
			array(
				'attachment_id' => $id,
				'context'       => 'email_logo',
				'source_key'    => 'global.email_logo_url',
			),
		);
	}
	$url = isset( $opts['global']['email_logo_url'] ) ? (string) $opts['global']['email_logo_url'] : '';
	if ( '' === $url ) {
		return array();
	}
	$id = mankai_filebase_usage_url_to_id( $url );
	return $id ? array(
		array(
			'attachment_id' => $id,
			'context'       => 'email_logo',
			'is_url'        => 1,
			'source_key'    => 'global.email_logo_url',
		),
	) : array();
}

/**
 * Gallery watermark image.
 *
 * @return array
 */
function mankai_filebase_usage_scan_watermark() {
	$opts = get_option( 'mankai_portal_watermark_settings' );
	$id   = is_array( $opts ) ? absint( $opts['attachment_id'] ?? 0 ) : 0;
	return $id ? array(
		array(
			'attachment_id' => $id,
			'context'       => 'watermark',
			'source_key'    => 'attachment_id',
		),
	) : array();
}

/**
 * Document templates: images embedded in template bodies.
 *
 * @return array
 */
function mankai_filebase_usage_scan_doc_templates() {
	$templates = get_option( 'mankai_portal_document_templates' );
	if ( ! is_array( $templates ) ) {
		return array();
	}
	$refs = array();
	foreach ( $templates as $tpl ) {
		$body = is_array( $tpl ) ? (string) ( $tpl['body'] ?? '' ) : '';
		foreach ( mankai_filebase_usage_ids_from_html( $body ) as $id ) {
			$refs[] = array(
				'attachment_id' => $id,
				'context'       => 'doc_template',
				'is_url'        => 1,
				'source_key'    => 'body',
			);
		}
	}
	return $refs;
}

/**
 * Rescan one watched option into the index. Ref keys are namespaced as
 * "{option}::{subkey}" so a whole option can be cleared with one prefix match.
 *
 * @param string $option Option name.
 */
function mankai_filebase_usage_rescan_option( $option ) {
	$scanners = mankai_filebase_usage_option_scanners();
	if ( ! isset( $scanners[ $option ] ) || ! is_callable( $scanners[ $option ] ) ) {
		return;
	}
	if ( ! mankai_filebase_refs_table_exists() ) {
		return;
	}
	$refs = (array) call_user_func( $scanners[ $option ] );

	global $wpdb;
	$table = mankai_filebase_refs_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE source_type = 'option' AND source_key LIKE %s", $wpdb->esc_like( $option . '::' ) . '%' ) );

	// Group refs per namespaced key, then insert each group (rows were cleared above).
	$grouped = array();
	foreach ( $refs as $ref ) {
		$key               = $option . '::' . (string) ( $ref['source_key'] ?? '' );
		$ref['source_key'] = $key;
		$grouped[ $key ][] = $ref;
	}
	foreach ( $grouped as $key => $key_refs ) {
		mankai_filebase_refs_replace( 'option', $key, 0, $key_refs );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Scanners: posts (meta + content)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Watched post meta keys and how to read attachment IDs out of them.
 *
 * Shapes: id (single ID), csv (comma IDs), ids (array of IDs),
 * rows (array of arrays with attachment_id).
 *
 * @return array<string,array{shape:string,context:string}>
 */
function mankai_filebase_usage_post_meta_keys() {
	return apply_filters(
		'mankai_filebase_usage_post_meta_scanners',
		array(
			'_thumbnail_id'          => array(
				'shape'   => 'id',
				'context' => 'featured',
			),
			'_mk_hero_image'         => array(
				'shape'   => 'id',
				'context' => 'page_hero',
			),
			'_mankai_client_photo'       => array(
				'shape'   => 'id',
				'context' => 'testimonial',
			),
			'_mankai_gallery_images'     => array(
				'shape'   => 'csv',
				'context' => 'portfolio',
			),
			'_mankai_session_gallery'    => array(
				'shape'   => 'csv',
				'context' => 'offering_gallery',
			),
			'_mankai_nudge_cta_image'    => array(
				'shape'   => 'id',
				'context' => 'offering_nudge',
			),
			'_mankai_gallery_cta_image'  => array(
				'shape'   => 'id',
				'context' => 'portfolio_cta',
			),
			'mankai_gallery_cover_image'    => array(
				'shape'   => 'id',
				'context' => 'gallery_cover',
			),
			'mankai_gallery_images'         => array(
				'shape'   => 'rows',
				'context' => 'gallery',
			),
			'mankai_asset_submissions'      => array(
				'shape'   => 'rows',
				'context' => 'project_file',
			),
			'mankai_delivered_files'        => array(
				'shape'   => 'rows',
				'context' => 'session_deliverable',
			),
			'mankai_print_order_items'      => array(
				'shape'   => 'rows',
				'context' => 'print_order',
			),
			'mankai_receipt_attachment_ids' => array(
				'shape'   => 'ids',
				'context' => 'expense_receipt',
			),
			'attachment_ids'         => array(
				'shape'   => 'ids',
				'context' => 'message',
			),
		)
	);
}

/**
 * Post types whose post_content is scanned for embedded images.
 *
 * @return array<string>
 */
function mankai_filebase_usage_content_post_types() {
	return apply_filters( 'mankai_filebase_usage_content_post_types', array( 'post', 'page', 'mankai_portfolio', 'mankai_session' ) );
}

/**
 * Extract refs from one meta value given its shape.
 *
 * @param mixed  $value   Meta value.
 * @param string $shape   id|csv|ids|rows.
 * @param string $context Context key.
 * @param string $key     Meta key.
 * @return array
 */
function mankai_filebase_usage_refs_from_meta( $value, $shape, $context, $key ) {
	$refs = array();
	if ( 'id' === $shape ) {
		$id = absint( is_scalar( $value ) ? $value : 0 );
		if ( $id ) {
			$refs[] = array(
				'attachment_id' => $id,
				'context'       => $context,
				'source_key'    => $key,
			);
		}
	} elseif ( 'csv' === $shape ) {
		foreach ( explode( ',', (string) ( is_scalar( $value ) ? $value : '' ) ) as $piece ) {
			$id = absint( trim( $piece ) );
			if ( $id ) {
				$refs[] = array(
					'attachment_id' => $id,
					'context'       => $context,
					'source_key'    => $key,
				);
			}
		}
	} elseif ( 'ids' === $shape ) {
		foreach ( (array) $value as $piece ) {
			$id = absint( is_scalar( $piece ) ? $piece : 0 );
			if ( $id ) {
				$refs[] = array(
					'attachment_id' => $id,
					'context'       => $context,
					'source_key'    => $key,
				);
			}
		}
	} elseif ( 'rows' === $shape ) {
		foreach ( (array) $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = absint( $row['attachment_id'] ?? 0 );
			if ( $id ) {
				$refs[] = array(
					'attachment_id' => $id,
					'context'       => $context,
					'source_key'    => $key,
				);
			}
			// Nested deliverable / session delivery file lists.
			if ( ! empty( $row['attachments'] ) && is_array( $row['attachments'] ) ) {
				foreach ( $row['attachments'] as $sub ) {
					if ( ! is_array( $sub ) ) {
						continue;
					}
					$sid = absint( $sub['attachment_id'] ?? 0 );
					if ( $sid ) {
						$refs[] = array(
							'attachment_id' => $sid,
							'context'       => $context,
							'source_key'    => $key,
						);
					}
				}
			}
		}
	}
	return $refs;
}

/**
 * Rescan one post (all watched meta + content) into the index.
 *
 * @param int $post_id Post ID.
 */
function mankai_filebase_usage_rescan_post( $post_id ) {
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );

	if ( ! $post || 'attachment' === $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
		mankai_filebase_refs_replace( 'post', '', $post_id, array() );
		return;
	}

	$refs = array();
	foreach ( mankai_filebase_usage_post_meta_keys() as $key => $def ) {
		$value = get_post_meta( $post_id, $key, true );
		if ( empty( $value ) ) {
			continue;
		}
		$refs = array_merge( $refs, mankai_filebase_usage_refs_from_meta( $value, $def['shape'], $def['context'], $key ) );
	}

	if ( in_array( $post->post_type, mankai_filebase_usage_content_post_types(), true ) ) {
		foreach ( mankai_filebase_usage_ids_from_html( (string) $post->post_content ) as $id ) {
			$refs[] = array(
				'attachment_id' => $id,
				'context'       => 'content',
				'source_key'    => 'content',
				'is_url'        => 1,
			);
		}
	}

	mankai_filebase_refs_replace( 'post', '', $post_id, $refs );
}

/**
 * Rescan one user (client photo) into the index.
 *
 * @param int $user_id User ID.
 */
function mankai_filebase_usage_rescan_user( $user_id ) {
	$user_id = (int) $user_id;
	$id      = absint( get_user_meta( $user_id, '_mankai_portal_avatar', true ) );
	$refs    = $id ? array(
		array(
			'attachment_id' => $id,
			'context'       => 'client_photo',
			'source_key'    => '_mankai_portal_avatar',
		),
	) : array();
	mankai_filebase_refs_replace( 'user', '_mankai_portal_avatar', $user_id, $refs );
}

/**
 * Rescan one term (category hero) into the index.
 *
 * @param int $term_id Term ID.
 */
function mankai_filebase_usage_rescan_term( $term_id ) {
	$term_id = (int) $term_id;
	$id      = absint( get_term_meta( $term_id, '_mankai_category_hero_image', true ) );
	$refs    = $id ? array(
		array(
			'attachment_id' => $id,
			'context'       => 'category_hero',
			'source_key'    => '_mankai_category_hero_image',
		),
	) : array();
	mankai_filebase_refs_replace( 'term', '_mankai_category_hero_image', $term_id, $refs );
}

// ─────────────────────────────────────────────────────────────────────────────
// Full rebuild
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Rebuild the whole index (bounded by site size; content scan capped).
 */
function mankai_filebase_usage_rebuild() {
	global $wpdb;

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- a scan of every attachment can outlast the default limit; set_time_limit() is guarded by function_exists() because some hosts disable it.
	}

	$table = mankai_filebase_refs_table();
	$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Options.
	foreach ( array_keys( mankai_filebase_usage_option_scanners() ) as $option ) {
		mankai_filebase_usage_rescan_option( $option );
	}

	// Posts owning watched meta (one query across all keys).
	$meta_keys = array_keys( mankai_filebase_usage_post_meta_keys() );
	// Audit A7-33: the key list is a hardcoded array wrapped in apply_filters(),
	// so nothing reaches SQL today - but it was the one place among 545 $wpdb
	// call sites where a non-constant arrived via esc_sql() rather than a
	// placeholder, and a future refactor routing an admin setting through that
	// filter would turn it into real injection with no local signal.
	if ( empty( $meta_keys ) ) {
		return;
	}
	$post_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.post_id
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key IN (" . implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) ) . ") AND p.post_status NOT IN ('trash','auto-draft') AND p.post_type != 'attachment'",
			...array_values( $meta_keys )
		)
	);

	// Posts with embedded upload URLs / wp-image classes in content.
	$types       = array_values( mankai_filebase_usage_content_post_types() );
	$content_ids = empty( $types ) ? array() : $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND post_status NOT IN ('trash','auto-draft','inherit') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 2000",
			...array_merge( $types, array( '%wp-image-%', '%/uploads/%' ) )
		)
	);

	$all = array_unique( array_map( 'intval', array_merge( (array) $post_ids, (array) $content_ids ) ) );
	foreach ( $all as $pid ) {
		mankai_filebase_usage_rescan_post( $pid );
	}

	// Users with client photos.
	$user_ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value != ''", '_mankai_portal_avatar' ) );
	foreach ( array_map( 'intval', (array) $user_ids ) as $uid ) {
		mankai_filebase_usage_rescan_user( $uid );
	}

	// Terms with hero images.
	$term_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value != ''", '_mankai_category_hero_image' ) );
	foreach ( array_map( 'intval', (array) $term_ids ) as $tid ) {
		mankai_filebase_usage_rescan_term( $tid );
	}

	update_option( MANKAI_FILEBASE_REFS_BUILT_OPTION, time(), false );
}

/**
 * Build the index once (first Filebase page view after upgrade).
 */
function mankai_filebase_usage_maybe_build() {
	if ( get_option( MANKAI_FILEBASE_REFS_BUILT_OPTION ) && mankai_filebase_refs_table_exists() ) {
		return;
	}
	mankai_filebase_refs_install();
	mankai_filebase_usage_rebuild();
}

// ─────────────────────────────────────────────────────────────────────────────
// Brand-surface hardening: backfill attachment-ID companions for URL-stored
// brand imagery so usage tracking survives URL drift. Render paths keep using
// the URLs, so this migration is invisible to output.
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'admin_init', 'mankai_filebase_migrate_brand_ids', 20 );
/**
 * One-time, idempotent URL-to-ID companion backfill for shell logos, the
 * email logo, and login screen imagery.
 */
function mankai_filebase_migrate_brand_ids() {
	if ( get_option( 'mankai_fb_brand_ids_v1' ) ) {
		return;
	}

	// CRM shell logos + support image.
	$opts = get_option( 'mankai_portal_portal_foundation_settings' );
	if ( is_array( $opts ) ) {
		$shell   = isset( $opts['shell'] ) && is_array( $opts['shell'] ) ? $opts['shell'] : array();
		$changed = false;
		$pairs   = array(
			'logo_url'          => 'logo_id',
			'logo_url_light'    => 'logo_id_light',
			'support_cta_image' => 'support_cta_image_id',
		);
		foreach ( $pairs as $url_key => $id_key ) {
			if ( ! empty( $shell[ $url_key ] ) && empty( $shell[ $id_key ] ) ) {
				$id = mankai_filebase_usage_url_to_id( (string) $shell[ $url_key ] );
				if ( $id ) {
					$shell[ $id_key ] = $id;
					$changed          = true;
				}
			}
		}
		if ( $changed ) {
			$opts['shell'] = $shell;
			update_option( 'mankai_portal_portal_foundation_settings', $opts );
		}
	}

	// Email header logo.
	$email = get_option( 'mankai_portal_email_events_config' );
	if ( is_array( $email ) && ! empty( $email['global']['email_logo_url'] ) && empty( $email['global']['email_logo_id'] ) ) {
		$id = mankai_filebase_usage_url_to_id( (string) $email['global']['email_logo_url'] );
		if ( $id ) {
			$email['global']['email_logo_id'] = $id;
			update_option( 'mankai_portal_email_events_config', $email );
		}
	}

	// Login logo + slides.
	$login = get_option( 'mankai_portal_login_settings' );
	if ( is_array( $login ) ) {
		$changed = false;
		if ( ! empty( $login['logo_url'] ) && empty( $login['logo_id'] ) ) {
			$id = mankai_filebase_usage_url_to_id( (string) $login['logo_url'] );
			if ( $id ) {
				$login['logo_id'] = $id;
				$changed          = true;
			}
		}
		if ( ! empty( $login['slides'] ) && is_array( $login['slides'] ) ) {
			foreach ( $login['slides'] as &$slide ) {
				if ( is_array( $slide ) && ! empty( $slide['image_url'] ) && empty( $slide['image_id'] ) ) {
					$id = mankai_filebase_usage_url_to_id( (string) $slide['image_url'] );
					if ( $id ) {
						$slide['image_id'] = $id;
						$changed           = true;
					}
				}
			}
			unset( $slide );
		}
		if ( $changed ) {
			update_option( 'mankai_portal_login_settings', $login );
		}
	}

	update_option( 'mankai_fb_brand_ids_v1', 1, false );
}

// ─────────────────────────────────────────────────────────────────────────────
// Incremental maintenance hooks
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'save_post', 'mankai_filebase_usage_on_save_post', 30, 2 );
/**
 * Re-index a post when it is saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function mankai_filebase_usage_on_save_post( $post_id, $post ) {
	if ( ! get_option( MANKAI_FILEBASE_REFS_BUILT_OPTION ) || 'attachment' === $post->post_type ) {
		return;
	}
	mankai_filebase_usage_rescan_post( $post_id );
}

add_action( 'updated_post_meta', 'mankai_filebase_usage_on_post_meta', 30, 4 );
add_action( 'added_post_meta', 'mankai_filebase_usage_on_post_meta', 30, 4 );
add_action( 'deleted_post_meta', 'mankai_filebase_usage_on_post_meta', 30, 4 );
/**
 * Re-index a post when a watched meta key changes (covers meta-only AJAX saves).
 *
 * @param int|array $meta_id  Meta row ID(s).
 * @param int       $post_id  Post ID.
 * @param string    $meta_key Meta key.
 * @param mixed     $value    Meta value from the hook.
 */
function mankai_filebase_usage_on_post_meta( $meta_id, $post_id, $meta_key, $value = null ) {
	unset( $meta_id, $value );
	if ( ! get_option( MANKAI_FILEBASE_REFS_BUILT_OPTION ) ) {
		return;
	}
	if ( ! array_key_exists( $meta_key, mankai_filebase_usage_post_meta_keys() ) ) {
		return;
	}
	mankai_filebase_usage_rescan_post( (int) $post_id );
}

add_action( 'updated_option', 'mankai_filebase_usage_on_option', 30, 1 );
add_action( 'added_option', 'mankai_filebase_usage_on_option', 30, 1 );
/**
 * Re-index a watched option when it changes.
 *
 * @param string $option Option name.
 */
function mankai_filebase_usage_on_option( $option ) {
	if ( ! get_option( MANKAI_FILEBASE_REFS_BUILT_OPTION ) ) {
		return;
	}
	$scanners = mankai_filebase_usage_option_scanners();
	if ( isset( $scanners[ $option ] ) ) {
		mankai_filebase_usage_rescan_option( $option );
	}
}

add_action( 'updated_user_meta', 'mankai_filebase_usage_on_user_meta', 30, 4 );
add_action( 'added_user_meta', 'mankai_filebase_usage_on_user_meta', 30, 4 );
add_action( 'deleted_user_meta', 'mankai_filebase_usage_on_user_meta', 30, 4 );
/**
 * Re-index a user's client photo ref.
 *
 * @param int|array $meta_id  Meta row ID(s).
 * @param int       $user_id  User ID.
 * @param string    $meta_key Meta key.
 * @param mixed     $value    Meta value from the hook.
 */
function mankai_filebase_usage_on_user_meta( $meta_id, $user_id, $meta_key, $value = null ) {
	unset( $meta_id, $value );
	if ( '_mankai_portal_avatar' === $meta_key && get_option( MANKAI_FILEBASE_REFS_BUILT_OPTION ) ) {
		mankai_filebase_usage_rescan_user( (int) $user_id );
	}
}

add_action( 'deleted_post', 'mankai_filebase_usage_on_deleted_post', 30, 1 );
/**
 * Drop refs owned by a deleted post; drop refs pointing at a deleted attachment.
 *
 * @param int $post_id Post ID.
 */
function mankai_filebase_usage_on_deleted_post( $post_id ) {
	if ( ! mankai_filebase_refs_table_exists() ) {
		return; // Nothing to clean: the table is made on activation or on the first admin request.
	}
	global $wpdb;
	$table = mankai_filebase_refs_table();
	$wpdb->delete(
		$table,
		array(
			'source_type' => 'post',
			'source_id'   => (int) $post_id,
		),
		array( '%s', '%d' )
	);
	$wpdb->delete( $table, array( 'attachment_id' => (int) $post_id ), array( '%d' ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// Reading the index (Used In + delete guard)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Human label + link for one ref row.
 *
 * @param object $ref Row from mankai_media_refs.
 * @return array{label:string,url:string}
 */
function mankai_filebase_usage_describe( $ref ) {
	$context = (string) $ref->context;
	$type    = (string) $ref->source_type;
	$sid     = (int) $ref->source_id;

	if ( 'option' === $type ) {
		$labels = array(
			'site_logo'      => __( 'Website: logo', 'mankai-crm' ),
			'site_favicon'   => __( 'Website: favicon', 'mankai-crm' ),
			'site_hero'      => __( 'Website: hero image', 'mankai-crm' ),
			'site_section'   => __( 'Website: page section', 'mankai-crm' ),
			'site_og'        => __( 'Website: social share image', 'mankai-crm' ),
			'site_slideshow' => __( 'Website: slideshow', 'mankai-crm' ),
			'crm_logo'       => __( 'CRM: portal logo', 'mankai-crm' ),
			'crm_support'    => __( 'CRM: support card image', 'mankai-crm' ),
			'login_logo'     => __( 'Login screen: logo', 'mankai-crm' ),
			'login_slide'    => __( 'Login screen: slideshow', 'mankai-crm' ),
			'email_logo'     => __( 'Email header logo', 'mankai-crm' ),
			'watermark'      => __( 'Gallery watermark', 'mankai-crm' ),
			'doc_template'   => __( 'Document template', 'mankai-crm' ),
			'session_type'   => __( 'Session type image', 'mankai-crm' ),
		);
		return array(
			'label' => $labels[ $context ] ?? __( 'Site settings', 'mankai-crm' ),
			'url'   => '',
		);
	}

	if ( 'user' === $type ) {
		$user = get_userdata( $sid );
		return array(
			'label' => sprintf( /* translators: %s: client name */ __( 'Client photo: %s', 'mankai-crm' ), $user ? $user->display_name : ( '#' . $sid ) ),
			'url'   => function_exists( 'mankai_workspace_url' ) ? mankai_workspace_url(
				array(
					'entity' => 'client',
					'route'  => 'users',
				),
				array( 'cp_user_id' => $sid )
			) : '',
		);
	}

	if ( 'term' === $type ) {
		$term = get_term( $sid );
		return array(
			'label' => sprintf( /* translators: %s: category name */ __( 'Category hero: %s', 'mankai-crm' ), ( $term && ! is_wp_error( $term ) ) ? $term->name : ( '#' . $sid ) ),
			'url'   => '',
		);
	}

	// Posts: label by owner type + title, deep-link into the owning surface.
	$post_type = get_post_type( $sid );
	$title     = html_entity_decode( (string) get_the_title( $sid ), ENT_QUOTES, 'UTF-8' );
	if ( '' === $title ) {
		$title = '#' . $sid;
	}

	$url    = '';
	$prefix = __( 'Post', 'mankai-crm' );
	$portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	if ( 'print_order' === $context || ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && MANKAI_PORTAL_PAYMENT_CPT === $post_type ) ) {
		$prefix = __( 'Print order', 'mankai-crm' );
		$title  = '#' . $sid;
		$url    = $portal ? mankai_admin_portal_url( 'print-orders', array( 'cp_print_order_id' => $sid ) ) : '';
	} elseif ( in_array( $context, array( 'gallery', 'gallery_cover' ), true ) ) {
		$prefix = __( 'Gallery', 'mankai-crm' );
		$url    = $portal ? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $sid ) ) : '';
	} elseif ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		$prefix = __( 'Session', 'mankai-crm' );
		$url    = function_exists( 'mankai_workspace_url' ) ? mankai_workspace_url(
			array(
				'entity' => 'session',
				'route'  => 'sessions',
			),
			array( 'cp_session_id' => $sid )
		) : '';
	} elseif ( 'post' === $post_type ) {
		$prefix = __( 'Blog post', 'mankai-crm' );
		$url    = (string) get_edit_post_link( $sid, 'raw' );
	} elseif ( 'page' === $post_type ) {
		$prefix = __( 'Page', 'mankai-crm' );
		$url    = (string) get_edit_post_link( $sid, 'raw' );
	} elseif ( 'mankai_session' === $post_type ) {
		$prefix = __( 'Session group', 'mankai-crm' );
		$url    = $portal
			? mankai_admin_portal_url( 'website-session-offerings', array( 'mk_post' => $sid ) )
			: (string) get_edit_post_link( $sid, 'raw' );
	} elseif ( 'mankai_portfolio' === $post_type ) {
		$prefix = __( 'Portfolio', 'mankai-crm' );
		$url    = (string) get_edit_post_link( $sid, 'raw' );
	} elseif ( 'mankai_testimonial' === $post_type ) {
		$prefix = __( 'Testimonial', 'mankai-crm' );
		$url    = (string) get_edit_post_link( $sid, 'raw' );
	} elseif ( $post_type ) {
		$pto    = get_post_type_object( $post_type );
		$prefix = $pto ? $pto->labels->singular_name : $post_type;
		$url    = (string) get_edit_post_link( $sid, 'raw' );
	}

	return array(
		'label' => $prefix . ': ' . $title,
		'url'   => $url,
	);
}

// Removed (audit A6-48): cp_filebase_usage_unused_ids() - no references; no "Unused" filter consumes it.
