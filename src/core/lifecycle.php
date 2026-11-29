<?php
/**
 * Canonical lifecycle registry (DATA-002 / DATA-003).
 *
 * ONE reviewed list of everything this plugin creates outside its own folder:
 * custom tables, cron hooks, option families, CPTs, and upload directories.
 * Consumed by:
 *   - System Health              (required tables, schema self-heal)
 *   - Deactivation               (clear every cron hook)
 *   - Freemius after_uninstall   (mankai_portal_run_uninstall retention wipe)
 *   - Tests/CI                   (registry completeness assertions)
 *
 * Adding a table/cron/option family anywhere in the plugin REQUIRES adding it
 * here — tests/LifecycleRegistryTest.php cross-checks the source tree.
 *
 * This file must stay standalone-loadable (Freemius after_uninstall / early
 * require without the full plugin bootstrap): only define functions, no hooks,
 * no WP calls at file scope.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/lifecycle-names.php'; // The names it clears (cron hooks, option and meta prefixes, taxonomies, post types).

/**
 * Custom tables (suffixes WITHOUT the wpdb prefix) with their installers.
 *
 * @return array<string, array{installer:string,version_option:string}>
 */
function mankai_portal_lifecycle_tables() {
	return array(
		'mankai_portal_activity_log'       => array(
			'installer'      => 'mankai_portal_activity_log_install',
			'version_option' => 'mankai_portal_activity_log_db_version',
		),
		'mankai_calendar_availability'     => array(
			'installer'      => 'mankai_cal_maybe_create_tables',
			'version_option' => 'mankai_cal_db_version',
		),
		'mankai_calendar_blocked'          => array(
			'installer'      => 'mankai_cal_maybe_create_tables',
			'version_option' => 'mankai_cal_db_version',
		),
		'mankai_media_refs'                => array(
			'installer'      => 'mankai_filebase_refs_install',
			'version_option' => 'mankai_fb_refs_schema_v',
		),
		'mankai_portal_jobs'               => array(
			'installer'      => 'mankai_portal_jobs_install',
			'version_option' => 'mankai_portal_jobs_db_version',
		),
		// Agent 2 integration request IR-4: indexed gallery-images child table.
		'mankai_gallery_images'            => array(
			'installer'      => 'mankai_gallery_images_install',
			'version_option' => 'mankai_gallery_images_db_version',
		),
		'mankai_gallery_blobs'             => array(
			'installer'      => 'mankai_gallery_blobs_install',
			'version_option' => 'mankai_gallery_blobs_db_version',
		),
		'mankai_contacts'                  => array(
			'installer'      => 'mankai_contact_schema_install',
			'version_option' => 'mankai_contacts_db_version',
		),
		'mankai_contact_emails'            => array(
			'installer'      => 'mankai_contact_schema_install',
			'version_option' => 'mankai_contacts_db_version',
		),
		'mankai_mail_log'                  => array(
			'installer'      => 'mankai_mail_log_install',
			'version_option' => 'mankai_mail_log_db_version',
		),
		'mankai_conversations'             => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_messages'     => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_participants' => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_email_claims' => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_events'       => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_tokens'       => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		'mankai_conversation_action_cards' => array(
			'installer'      => 'mankai_conv_schema_install',
			'version_option' => 'mankai_conversations_db_version',
		),
		// Files: the index of what private storage holds (src/features/studio-storage/index-table.php).
		'mankai_storage_items'             => array(
			'installer'      => 'mankai_portal_storage_index_install',
			'version_option' => 'mankai_portal_storage_db_version',
		),
		'mankai_storage_folders'           => array(
			'installer'      => 'mankai_portal_storage_index_install',
			'version_option' => 'mankai_portal_storage_db_version',
		),
		// Consent to marketing email and the suppression list (src/features/consent/schema.php).
		'mankai_consent'                   => array(
			'installer'      => 'mankai_consent_schema_install',
			'version_option' => 'mankai_consent_db_version',
		),
		'mankai_suppression'               => array(
			'installer'      => 'mankai_consent_schema_install',
			'version_option' => 'mankai_consent_db_version',
		),
	);
}

/**
 * Upload-directory subfolders the plugin writes (relative to uploads basedir).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_upload_dirs() {
	/*
	 * Audit A6-04. This listed only 'comm-attachments', a folder belonging to a
	 * module that has since been removed, so a full opt-in wipe left every live
	 * media store on disk - potentially gigabytes of client photography that the
	 * operator explicitly asked to be removed.
	 *
	 * The three added here are the uploads-relative roots the plugin actually
	 * creates, each taken from a literal in the code that creates it rather than
	 * from the finding's list:
	 *   cp-gallery-watermarked  watermark cache
	 *   cp-portal-tmp           transient working files
	 *   mankai-canvas-stock     sample images the removed website system copied in at import
	 *
	 * comm-attachments is KEPT even though its module is gone: an install that
	 * ran an older version still has the folder, and an uninstall is the one
	 * moment it should go.
	 *
	 * The confidential-media vault is NOT here: its path is saved as an option
	 * (new sites: uploads/mankai-crm/mankai-vault-<token>/mankai-private; sites
	 * from before 2026-11 may still read older files from a folder beside WordPress or in
	 * wp-content until they move it), so it is resolved and checked by
	 * mankai_portal_lifecycle_private_media_root_for_wipe() below.
	 */
	return array(
		'comm-attachments',
		'cp-conv', // Message attachments from before the private folder (features/conversations/media-legacy.php moves them).
		'cp-gallery-watermarked',
		'cp-portal-tmp',
		'cp-private', // Private files from before the private folder sat outside uploads (private-media/physical.php).
		'mankai-canvas-stock',
	);
}

/**
 * Upload-directory subfolders that only hold copies the plugin makes again when they are missing, so every
 * uninstall removes them, wipe or not (relative to uploads basedir).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_cache_upload_dirs() {
	return array(
		'mankai-crm/static', // Copies of the plugin's CSS and JS that 1.2.1 could keep, when a site turned them on (removed since; src/core/static-urls.php).
		'mankai-crm/beacon', // The one small file that tells a staff screen a live chat request changed (features/guided-chat/request-beacon.php); made again when it is missing.
		'mankai-crm-static', // Where versions before 1.2.1 kept those copies.
		'mankai-crm-beacon', // Where versions before 1.2.1 kept the beacon.
		'quote-pdfs', // Quote PDFs older versions kept here, readable by anyone on nginx; made again on each send (features/quotes/pdf-migrate.php).
		'mankai-crm/pdf-fonts', // Dompdf's font cache (private-media/pdf-security.php, mankai_pdf_work_dirs()); made again on the next PDF.
		'mankai-crm/pdf-tmp', // Dompdf's temp folder, same place.
	);
}

/**
 * Absolute confidential-media vault path, ONLY when it is safe to remove.
 *
 * Audit A6-04. The vault is not a fixed uploads-relative folder: mankai_private_media_storage_root()
 * reads the saved choice (new sites: uploads/mankai-crm/mankai-vault-<token>/mankai-private;
 * older sites may still read older files from a folder beside WordPress or in wp-content until System Health moves them,
 * features/private-media/storage-root.php) and is filterable, so an operator can put it anywhere. That makes it the one store an
 * operator is least likely to clean up by hand - and the one where a wrong path
 * would be most destructive, since the caller deletes recursively.
 *
 * Every guard below is deliberate. The path must resolve, must exist, must be a
 * directory, must not be a filesystem root, must not be ABSPATH or any ancestor
 * of it, and its final segment must still be the storage slug the plugin owns.
 * The last check is what stops a filter pointed at a shared directory from being
 * wiped: if the operator relocated the vault somewhere that is not named after
 * the plugin, this declines and the files are simply left behind - the safe
 * failure, and the one an operator can recover from.
 *
 * @return string Absolute path, or '' when it must not be touched.
 */
function mankai_portal_lifecycle_private_media_root_for_wipe() {
	if ( ! function_exists( 'mankai_private_media_storage_root' ) ) {
		return '';
	}
	$root = (string) mankai_private_media_storage_root();
	return mankai_portal_lifecycle_private_media_root_is_safe( $root ) ? rtrim( str_replace( chr( 92 ), '/', $root ), '/' ) : '';
}

/**
 * Whether an absolute path may be recursively deleted as the media vault.
 *
 * Audit A6-04. Split out as a PURE predicate so the refusal cases can be driven
 * directly in a test. The resolver above reads a filterable root, which a test
 * cannot safely steer once the real module is loaded - and these are exactly the
 * cases where being wrong is catastrophic, so they must be exercised rather than
 * asserted from source.
 *
 * Every guard is deliberate. The path must be non-empty, must exist, must be a
 * directory, must not be a filesystem or drive root, must not be ABSPATH or any
 * ancestor of it, and its final segment must still be the storage slug this
 * plugin owns. That last check is what stops a filter pointed at a shared
 * directory from being wiped: if the vault was relocated somewhere not named
 * after the plugin, this declines and the files are left on disk - the
 * recoverable failure.
 *
 * @param string $root            Absolute directory path.
 * @param bool   $saved_by_plugin Whether the path is one the plugin saved itself (the old folder outside uploads).
 * @return bool
 */
function mankai_portal_lifecycle_private_media_root_is_safe( $root, $saved_by_plugin = false ) {
	$root = rtrim( str_replace( chr( 92 ), '/', (string) $root ), '/' );
	if ( '' === $root || ! is_dir( $root ) ) {
		return false;
	}

	// A filesystem root, a drive root, or anything suspiciously short.
	if ( strlen( $root ) < 8 || preg_match( '#^(/|[A-Za-z]:)$#', $root ) ) {
		return false;
	}

	// Never ABSPATH itself, and never an ancestor of it.
	// The empty case is covered by the '' !== $abs test below, so ABSPATH's
	// own truthiness need not be retested here.
	if ( defined( 'ABSPATH' ) ) {
		$abs = rtrim( str_replace( chr( 92 ), '/', (string) ABSPATH ), '/' );
		if ( '' !== $abs && ( $root === $abs || 0 === strpos( $abs . '/', $root . '/' ) ) ) {
			return false;
		}
	}

	// The folder must still be the one this plugin names: mankai-private, inside a mankai-vault-<token> folder the
	// plugin made (uploads/mankai-crm/ on new sites, wp-content/ on older ones). Without that wrapper only the folder
	// an earlier version chose itself and saved (beside the WordPress folder, before 2026-10-07) is the plugin's; a
	// mankai-private anywhere else (a host filter, a shared folder) is not the plugin's to delete.
	$slug   = defined( 'MANKAI_PRIVATE_MEDIA_STORAGE_SLUG' ) ? (string) MANKAI_PRIVATE_MEDIA_STORAGE_SLUG : '';
	$prefix = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : '';
	if ( '' === $slug || '' === $prefix || basename( $root ) !== $slug ) {
		return false;
	}
	return 0 === strpos( basename( dirname( $root ) ), $prefix ) || $saved_by_plugin;
}

/**
 * Every private media folder a full wipe removes: the one in use, the old folder outside uploads an earlier version
 * saved and the site still reads from (mankai_private_media_legacy_root), and, after a move from System Health, the
 * one the site moved away from (mankai_private_media_previous_root; the move leaves it for the studio to delete by
 * hand, and a wipe is the studio asking for all of it to go). Each must pass
 * mankai_portal_lifecycle_private_media_root_is_safe(); a previous folder that does not (a host's own folder) is
 * left on disk. Read before the option wipe deletes the options that name them.
 *
 * @return string[] Absolute paths, each safe to remove.
 */
function mankai_portal_lifecycle_private_media_folders_for_wipe() {
	$folders = array();
	$current = mankai_portal_lifecycle_private_media_root_for_wipe();
	if ( '' !== $current ) {
		$folders[] = $current;
	}
	$job   = function_exists( 'get_option' ) ? get_option( 'mankai_private_media_move', array() ) : array();
	$moved = is_array( $job ) && ! empty( $job['merge'] ) ? rtrim( str_replace( chr( 92 ), '/', (string) ( $job['source'] ?? '' ) ), '/' ) : '';
	foreach ( array( 'mankai_private_media_legacy_root', 'mankai_private_media_previous_root' ) as $option ) {
		$dir = function_exists( 'get_option' ) ? rtrim( str_replace( chr( 92 ), '/', (string) get_option( $option, '' ) ), '/' ) : '';
		// The old folder the plugin saved itself: the one it still reads from, or the one a move copied out of.
		$own = 'mankai_private_media_legacy_root' === $option || ( '' !== $moved && $moved === $dir );
		if ( '' !== $dir && mankai_portal_lifecycle_private_media_root_is_safe( $dir, $own ) && ! in_array( $dir, $folders, true ) ) {
			$folders[] = $dir;
		}
	}
	return $folders;
}

/**
 * Verify physical schema and self-heal missing tables (DATA-003).
 *
 * Runs each registered installer when its table is physically absent — even
 * if the version option claims it is installed (clones, partial restores).
 *
 * @return string[] Table suffixes that are still missing after self-heal.
 */
function mankai_portal_lifecycle_verify_schema() {
	global $wpdb;

	$missing = array();
	foreach ( mankai_portal_lifecycle_tables() as $suffix => $spec ) {
		$table  = $wpdb->prefix . $suffix;
		$ver    = ( ! empty( $spec['version_option'] ) ) ? (string) get_option( $spec['version_option'], '' ) : '';
		$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . $ver );
		if ( get_transient( $ok_key ) ) {
			continue;
		}
		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $exists ) {
			set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
			continue;
		}
		// Force the installer past its version-option fast path.
		if ( '' !== $spec['version_option'] ) {
			delete_option( $spec['version_option'] );
		}
		if ( is_callable( $spec['installer'] ) ) {
			call_user_func( $spec['installer'] );
		}
		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $exists ) {
			$missing[] = $suffix;
		} else {
			$ver    = ( ! empty( $spec['version_option'] ) ) ? (string) get_option( $spec['version_option'], '' ) : '';
			$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . $ver );
			set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
		}
	}
	return $missing;
}

/**
 * Clear every plugin cron hook (deactivation + uninstall), whatever arguments its events were queued with
 * (wp_clear_scheduled_hook() only takes the events queued with no arguments, such as the undo finalizer's, which carry a token).
 */
function mankai_portal_lifecycle_clear_cron() {
	foreach ( mankai_portal_lifecycle_cron_hooks() as $hook ) {
		wp_unschedule_hook( $hook );
	}
}

/**
 * Delete plugin transients (value + timeout + site variants) by prefix.
 */
function mankai_portal_uninstall_delete_transients() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_transient_prefixes() as $prefix ) {
		foreach ( array(
			'_transient_' . $prefix,
			'_transient_timeout_' . $prefix,
			'_site_transient_' . $prefix,
			'_site_transient_timeout_' . $prefix,
		) as $like ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $like ) . '%'
				)
			);
		}
	}
}

/**
 * Uninstall cleanup (DATA-002). Registered on Freemius `after_uninstall`.
 *
 * Retention contract:
 *  - Default (wipe flag OFF): remove only temporary data - plugin transients,
 *    scheduled cron hooks and the copies of the CSS and JS. All business data (CPT records, tables,
 *    settings, uploads) is RETAINED for reinstalls.
 *  - Wipe (mankai_portal_wipe_on_uninstall truthy): remove everything the plugin
 *    created - every registered custom table, every plugin option family,
 *    every plugin CPT post (batched, with meta), the terms of the plugin's
 *    taxonomies, plugin upload folders, the private media folder, cron
 *    hooks, the capabilities it added to roles, and user meta under the plugin
 *    prefixes, and the Media Library rows of the files it kept private (their
 *    files are in the private folder). The studio's own Media Library uploads
 *    stay: they may be used by other content (docs/hardening/). The
 *    pages the plugin created for the client portal go to the Trash (they would
 *    print raw shortcodes) unless the studio changed their content, in which
 *    case they stay, without the plugin's marks.
 *
 * The lifecycle registry in this file is the single source of truth for what
 * exists; this function must never hard-code its own lists.
 */
function mankai_portal_run_uninstall() {
	// WordPress loads the plugin file to run this hook, so the plugin's own shutdown work (the opportunistic
	// conversation tick, for one) would still run at the end of this request, against the data being removed, and
	// write its transients back. This flag stands that work down.
	if ( ! defined( 'MANKAI_PORTAL_UNINSTALLING' ) ) {
		define( 'MANKAI_PORTAL_UNINSTALLING', true );
	}

	// Always: clear every plugin cron hook (ghost jobs - DATA-002), and the caches.
	mankai_portal_lifecycle_clear_cron();
	mankai_portal_uninstall_delete_transients();
	mankai_portal_uninstall_wipe_upload_dirs( mankai_portal_lifecycle_cache_upload_dirs() );
	delete_option( 'mankai_static_mirror' );

	if ( ! get_option( 'mankai_portal_wipe_on_uninstall', false ) ) {
		return; // Safe default: retain all business data.
	}

	// ── Full wipe (explicit operator opt-in) ────────────────────────────────

	// The private media folder is found through an option (mankai_private_media_root) that the option wipe below
	// deletes, so its address is read first.
	$mankai_uninstall_vaults = mankai_portal_lifecycle_private_media_folders_for_wipe();
	// The sites of a network share that folder: it stays while another site still has CRM data (src/core/single-site.php).
	if ( function_exists( 'mankai_portal_single_site_other_sites_have_tables' ) && mankai_portal_single_site_other_sites_have_tables( array_keys( mankai_portal_lifecycle_tables() ) ) ) {
		$mankai_uninstall_vaults = array();
	}

	mankai_portal_uninstall_trash_portal_pages();
	mankai_portal_uninstall_wipe_posts();
	mankai_portal_uninstall_wipe_private_attachments(); // lifecycle-wipe-media.php: the Media Library rows of the private files.
	mankai_portal_uninstall_wipe_tables();
	mankai_portal_uninstall_wipe_options();
	mankai_portal_uninstall_wipe_terms();
	mankai_portal_uninstall_wipe_user_data();
	mankai_portal_uninstall_wipe_postmeta();
	mankai_portal_uninstall_wipe_orphan_postmeta();
	mankai_portal_uninstall_wipe_upload_dirs();
	foreach ( $mankai_uninstall_vaults as $mankai_uninstall_vault ) {
		mankai_portal_uninstall_wipe_private_media( $mankai_uninstall_vault );
	}
	mankai_portal_uninstall_wipe_uploads_home( array() !== $mankai_uninstall_vaults );

	// Deleting the posts above ran the plugin's own delete hooks, which can set a transient again (the jobs table's
	// "schema is fine" mark, for one) while the tables still existed. Last, so none is left behind.
	mankai_portal_uninstall_delete_transients();
}

require_once __DIR__ . '/lifecycle-wipe-media.php'; // Wipe step 1b, kept beside this file: this one is at its size limit.

/**
 * The statuses a page the studio can still see has (the Trash and auto-drafts are not).
 *
 * @return string[]
 */
function mankai_portal_uninstall_live_page_statuses() {
	return array( 'publish', 'draft', 'pending', 'private', 'future' );
}

/**
 * Whether a client portal page still holds exactly what the plugin wrote: one bare plugin shortcode, such as [mankai_dashboard].
 *
 * @param WP_Post $page A page that carries the portal route mark.
 * @return bool
 */
function mankai_portal_uninstall_portal_page_is_untouched( $page ) {
	return 1 === preg_match( '/^\[(?:mankai|cp)_[a-z0-9_]+\]$/', trim( (string) $page->post_content ) );
}

/**
 * The ids of the pages directly under a page that the studio can still see.
 *
 * @param int $page_id Parent page.
 * @return int[]
 */
function mankai_portal_uninstall_live_child_page_ids( $page_id ) {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'   => 'page',
				'post_parent' => (int) $page_id,
				'post_status' => mankai_portal_uninstall_live_page_statuses(),
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		)
	);
}

/**
 * Whether a page is a parent the plugin made so the portal paths nest: marked, empty, and with no page left under it.
 *
 * @param WP_Post $page The parent page.
 * @return bool
 */
function mankai_portal_uninstall_page_is_empty_branch( $page ) {
	if ( 'page' !== $page->post_type || ! in_array( $page->post_status, mankai_portal_uninstall_live_page_statuses(), true ) ) {
		return false;
	}
	if ( '1' !== (string) get_post_meta( $page->ID, '_mankai_system_page', true ) || '' !== trim( (string) $page->post_content ) ) {
		return false;
	}
	return empty( mankai_portal_uninstall_live_child_page_ids( (int) $page->ID ) );
}

/**
 * Sorts the portal route pages into the ones that go to the Trash and the ones held back. A page goes only when it still
 * holds exactly what the plugin wrote and no page that stays is under it (the page under it would be left with a
 * trashed parent in its address); the check repeats until nothing more is held back.
 *
 * @param WP_Post[] $pages The live pages that carry the portal route mark.
 * @return array{0:array<int,WP_Post>,1:array<int,WP_Post>} The pages to trash and the untouched pages held back, by id.
 */
function mankai_portal_uninstall_sort_portal_pages( array $pages ) {
	$go   = array();
	$held = array();
	foreach ( $pages as $page ) {
		if ( mankai_portal_uninstall_portal_page_is_untouched( $page ) ) {
			$go[ (int) $page->ID ] = $page;
		}
	}
	do {
		$moved = false;
		foreach ( $go as $id => $page ) {
			if ( array_diff( mankai_portal_uninstall_live_child_page_ids( $id ), array_keys( $go ) ) ) {
				$held[ $id ] = $page;
				unset( $go[ $id ] );
				$moved = true;
			}
		}
	} while ( $moved );
	return array( $go, $held );
}

/**
 * Wipe step 0: the client portal pages the plugin made on activation go to the Trash, since without the plugin each
 * would print a raw shortcode. Only a page that still holds exactly what the plugin wrote goes; a page the studio
 * changed stays (its marks come off in step 5b), and so does a page with such a page under it, which is left empty
 * instead of printing its shortcode.
 */
function mankai_portal_uninstall_trash_portal_pages() {
	if ( ! function_exists( 'get_posts' ) || ! function_exists( 'wp_trash_post' ) ) {
		return;
	}
	list( $mankai_uninstall_go, $mankai_uninstall_held ) = mankai_portal_uninstall_sort_portal_pages(
		get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => mankai_portal_uninstall_live_page_statuses(),
				'meta_key'       => '_mankai_portal_managed_route', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one pass at uninstall.
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		)
	);

	// The pages that go, and the parents to look at once they are gone.
	$mankai_uninstall_parents = array();
	foreach ( $mankai_uninstall_go as $mankai_uninstall_id => $mankai_uninstall_page ) {
		wp_trash_post( $mankai_uninstall_id );
		if ( $mankai_uninstall_page->post_parent ) {
			$mankai_uninstall_parents[] = (int) $mankai_uninstall_page->post_parent;
		}
	}
	foreach ( array_keys( $mankai_uninstall_held ) as $mankai_uninstall_id ) {
		wp_update_post(
			array(
				'ID'           => $mankai_uninstall_id,
				'post_content' => '',
			)
		);
	}
	// Then the parents, walking up from each trashed page: one goes only once nothing is left under it.
	while ( $mankai_uninstall_parents ) {
		$mankai_uninstall_parent = get_post( array_shift( $mankai_uninstall_parents ) );
		if ( ! $mankai_uninstall_parent || ! mankai_portal_uninstall_page_is_empty_branch( $mankai_uninstall_parent ) ) {
			continue;
		}
		wp_trash_post( (int) $mankai_uninstall_parent->ID );
		if ( $mankai_uninstall_parent->post_parent ) {
			$mankai_uninstall_parents[] = (int) $mankai_uninstall_parent->post_parent;
		}
	}
}

/**
 * Wipe step 1: the plugin's CPT posts and their meta, batched until exhausted (no silent cap).
 */
function mankai_portal_uninstall_wipe_posts() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_post_types() as $mankai_uninstall_pt ) {
		do {
			$mankai_uninstall_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 200",
					$mankai_uninstall_pt
				)
			);
			foreach ( (array) $mankai_uninstall_ids as $mankai_uninstall_id ) {
				wp_delete_post( (int) $mankai_uninstall_id, true );
			}
		} while ( ! empty( $mankai_uninstall_ids ) );
	}
}

/**
 * Wipe step 2: every registered custom table.
 */
function mankai_portal_uninstall_wipe_tables() {
	global $wpdb;
	foreach ( array_merge( array_keys( mankai_portal_lifecycle_tables() ), MANKAI_PORTAL_PREFIXED_OLD_TABLES ) as $mankai_uninstall_suffix ) {
		$mankai_uninstall_table = $wpdb->prefix . $mankai_uninstall_suffix;
		$wpdb->query( "DROP TABLE IF EXISTS `{$mankai_uninstall_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

/**
 * Wipe step 3: every plugin option family.
 */
function mankai_portal_uninstall_wipe_options() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_option_prefixes() as $mankai_uninstall_prefix ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $mankai_uninstall_prefix ) . '%'
			)
		);
	}
}

/**
 * Wipe step 4: the terms of the plugin's taxonomies, with their term meta and post relationships. A term row, and its
 * term meta, is kept when another taxonomy still uses it (terms shared before WordPress 4.2): that meta belongs to
 * the other taxonomy's term as much as to ours.
 */
function mankai_portal_uninstall_wipe_terms() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_taxonomies() as $mankai_uninstall_tax ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s",
				$mankai_uninstall_tax
			)
		);
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE tm FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tt.taxonomy = %s AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_taxonomy} other WHERE other.term_id = tm.term_id AND other.taxonomy <> %s )",
				$mankai_uninstall_tax,
				$mankai_uninstall_tax
			)
		);
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_taxonomy} other WHERE other.term_id = t.term_id AND other.taxonomy <> %s )",
				$mankai_uninstall_tax,
				$mankai_uninstall_tax
			)
		);
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
				$mankai_uninstall_tax
			)
		);
	}
}

/**
 * Wipe step 5: the user meta under the plugin's prefixes, and the capabilities the plugin added to roles.
 */
function mankai_portal_uninstall_wipe_user_data() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_usermeta_prefixes() as $mankai_uninstall_prefix ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( $mankai_uninstall_prefix ) . '%'
			)
		);
	}
	if ( function_exists( 'wp_roles' ) ) {
		foreach ( wp_roles()->role_objects as $mankai_uninstall_role ) {
			foreach ( mankai_portal_lifecycle_capabilities() as $mankai_uninstall_cap ) {
				if ( isset( $mankai_uninstall_role->capabilities[ $mankai_uninstall_cap ] ) ) {
					$mankai_uninstall_role->remove_cap( $mankai_uninstall_cap );
				}
			}
		}
	}
}

/**
 * Wipe step 5b: the plugin's marks on posts it does not own (see mankai_portal_lifecycle_postmeta_prefixes()).
 */
function mankai_portal_uninstall_wipe_postmeta() {
	global $wpdb;
	foreach ( mankai_portal_lifecycle_postmeta_prefixes() as $mankai_uninstall_prefix ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( $mankai_uninstall_prefix ) . '%'
			)
		);
	}
}

/**
 * Wipe step 6: post meta whose post is gone (safety net after the CPT posts were deleted).
 */
function mankai_portal_uninstall_wipe_orphan_postmeta() {
	global $wpdb;
	$wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Wipe step 7: the plugin's upload folders (watermark cache, working files, sample images, old comm attachments).
 * Every uninstall also calls it with the cache folders (mankai_portal_lifecycle_cache_upload_dirs()).
 *
 * @param string[]|null $dirs Folders relative to uploads; the registry's upload folders when null.
 */
function mankai_portal_uninstall_wipe_upload_dirs( $dirs = null ) {
	$mankai_uninstall_uploads = wp_get_upload_dir();
	if ( ! empty( $mankai_uninstall_uploads['error'] ) || empty( $mankai_uninstall_uploads['basedir'] ) ) {
		return;
	}
	foreach ( null === $dirs ? mankai_portal_lifecycle_upload_dirs() : (array) $dirs as $mankai_uninstall_dir ) {
		mankai_portal_uninstall_remove_tree( trailingslashit( $mankai_uninstall_uploads['basedir'] ) . $mankai_uninstall_dir );
	}
}

/**
 * Wipe step 8: the confidential-media vault (audit A6-04).
 *
 * Deliberately separate from the uploads folders: this root is a saved absolute path (in uploads under a random
 * folder name; the old folder outside uploads an older site still reads from is another saved path), so the
 * uploads-relative loop can't name it. It is also the store an operator is
 * least likely to find by hand, which is exactly why leaving it behind on an explicit wipe was the worst of the
 * gaps. The resolver (mankai_portal_lifecycle_private_media_root_for_wipe()) refuses to return anything unsafe;
 * if it declined, $root is '' and the files stay on disk - the recoverable failure.
 *
 * When the folder sat in a vault folder the plugin made for it (uploads/mankai-crm/mankai-vault-<token>/, or
 * wp-content/mankai-vault-<token>/ on older sites), that wrapper is removed too, with its guard files, if nothing
 * else is in it.
 *
 * @param string $root The folder from mankai_portal_lifecycle_private_media_root_for_wipe(), or ''.
 */
function mankai_portal_uninstall_wipe_private_media( $root ) {
	if ( '' === $root || ! is_dir( $root ) ) {
		return;
	}
	mankai_portal_uninstall_remove_tree( $root );
	$mankai_uninstall_wrapper = dirname( $root );
	$mankai_uninstall_prefix  = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : 'mankai-vault-';
	if ( 0 === strpos( basename( $mankai_uninstall_wrapper ), $mankai_uninstall_prefix ) ) {
		mankai_portal_uninstall_remove_guarded_folder( $mankai_uninstall_wrapper );
	}
}

/**
 * Wipe step 9: the plugin's own folder in uploads (uploads/mankai-crm/, private-media/storage-guards.php). Every
 * mankai-vault-<token>/mankai-private in it goes when the private folders may go (a move stopped half way or undone
 * leaves a copy there), then the folder's guard files and the folder, when nothing else is left in it. The Dompdf
 * caches in it went with the cache folders. Only folders the plugin names are deleted whole; anything else in the
 * folder keeps it on disk.
 *
 * @param bool $with_vaults Whether private folders may be deleted (false while another site of a network has CRM data).
 * @return void
 */
function mankai_portal_uninstall_wipe_uploads_home( $with_vaults ) {
	$mankai_uninstall_uploads = wp_get_upload_dir();
	if ( ! empty( $mankai_uninstall_uploads['error'] ) || empty( $mankai_uninstall_uploads['basedir'] ) ) {
		return;
	}
	$mankai_uninstall_home = trailingslashit( $mankai_uninstall_uploads['basedir'] ) . ( defined( 'MANKAI_PRIVATE_MEDIA_UPLOADS_SLUG' ) ? MANKAI_PRIVATE_MEDIA_UPLOADS_SLUG : 'mankai-crm' );
	if ( ! is_dir( $mankai_uninstall_home ) ) {
		return;
	}
	$mankai_uninstall_prefix = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : '';
	if ( $with_vaults && '' !== $mankai_uninstall_prefix && defined( 'MANKAI_PRIVATE_MEDIA_STORAGE_SLUG' ) ) {
		foreach ( (array) glob( $mankai_uninstall_home . '/' . $mankai_uninstall_prefix . '*', GLOB_ONLYDIR ) as $mankai_uninstall_wrapper ) {
			$mankai_uninstall_root = (string) $mankai_uninstall_wrapper . '/' . MANKAI_PRIVATE_MEDIA_STORAGE_SLUG;
			if ( mankai_portal_lifecycle_private_media_root_is_safe( $mankai_uninstall_root ) ) {
				mankai_portal_uninstall_wipe_private_media( $mankai_uninstall_root );
			} else {
				mankai_portal_uninstall_remove_guarded_folder( (string) $mankai_uninstall_wrapper );
			}
		}
	}
	mankai_portal_uninstall_remove_guarded_folder( $mankai_uninstall_home );
}

/**
 * Remove a folder the plugin guarded once only its guard files are left in it (index.php, .htaccess, web.config,
 * README.txt, as private-media/storage-guards.php writes them). A folder with anything else in it stays.
 *
 * @param string $dir Absolute folder path.
 * @return void
 */
function mankai_portal_uninstall_remove_guarded_folder( $dir ) {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}
	$mankai_uninstall_guards = array( 'index.php', '.htaccess', 'web.config', 'README.txt' );
	foreach ( (array) scandir( $dir ) as $mankai_uninstall_name ) {
		if ( '.' !== $mankai_uninstall_name && '..' !== $mankai_uninstall_name && ! in_array( $mankai_uninstall_name, $mankai_uninstall_guards, true ) ) {
			return; // Something else is here: keep the folder and its guards.
		}
	}
	foreach ( $mankai_uninstall_guards as $mankai_uninstall_name ) {
		if ( is_file( $dir . '/' . $mankai_uninstall_name ) ) {
			@unlink( $dir . '/' . $mankai_uninstall_name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- uninstall context.
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall context; only an emptied folder.
}

/**
 * Delete a folder and everything in it (uninstall context: WP_Filesystem may be unavailable). A path that is not
 * a folder is left alone.
 *
 * @param string $path Absolute folder path.
 */
function mankai_portal_uninstall_remove_tree( $path ) {
	if ( '' === $path || ! is_dir( $path ) ) {
		return;
	}
	$mankai_uninstall_iter = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $mankai_uninstall_iter as $mankai_uninstall_file ) {
		if ( $mankai_uninstall_file->isDir() ) {
			@rmdir( $mankai_uninstall_file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall context.
		} else {
			@unlink( $mankai_uninstall_file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- uninstall context.
		}
	}
	@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall context.
}
