<?php
/**
 * The names the uninstall registry (src/core/lifecycle.php) clears: the cron hooks, the option, transient and meta
 * prefixes, the taxonomies and the post types the plugin creates.
 *
 * Each list names them as the plugin first wrote them (cp_ and _cp_ ...) and adds the prefixed name of each
 * (mankai_portal_prefixed_names_both()): a wipe takes both, whichever a site still holds.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/prefixed-names-list.php';
require_once __DIR__ . '/prefixed-names.php';

/**
 * Every cron hook the plugin schedules.
 *
 * @return string[]
 */
function mankai_portal_lifecycle_cron_hooks() {
	return mankai_portal_prefixed_names_both(
		array(
			'cp_portal_automation_cron',
			'cp_conv_tick',
			'cp_portal_webhook_cron',
			'cp_pi_recon_cron',
			'cp_portal_pro_push_drain',
			'cp_portal_pro_push_sweep',
			'cp_portal_pro_push_reminders',
			// The phone app's push events since the rename from mankai_portal_pro_push_* (src/phone-app/push/cron-rename.php).
			'mankai_phone_push_drain',
			'mankai_phone_push_sweep',
			'mankai_phone_push_reminders',
			// One-off events the plugin queues for itself. Each queues itself again on the next admin load while it
			// still has work, so clearing them on deactivation loses nothing; after a wipe nothing would be left to run them.
			'cp_portal_activity_log_backfill',
			'cp_gallery_preview_rebuild_run',
			'mankai_gallery_preview_warm_run', // A gallery's photo sizes made ahead of time (src/features/galleries/preview-warm.php).
			'cp_portal_storage_scan_tick',
			'mankai_undo_finalize',
			'mankai_static_mirror_check',
			'mankai_private_media_move_tick', // The Move files job (src/features/private-media/storage-move-admin.php).
			'mankai_light_images_backfill_run', // Lighter copies of the photos already in the library (src/features/light-images/backfill.php).
			'mankai_light_images_webp_backfill_run', // WebP copies of the photos already in the library (src/features/light-images/webp-queue.php).
			'mankai_light_images_webp_photo', // The WebP copies of one new photo, queued with its ID (src/features/light-images/webp-queue.php).
		)
	);
}

/**
 * Option-name prefixes owned by the plugin (complete wipe scope).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_option_prefixes() {
	$prefixes = mankai_portal_prefixed_names_both(
		array(
			'cp_portal_',
			'cp_cal_',
			'cp_comm_',
			'cp_fb_',
			'cp_admin_portal_',
			'cp_bookkeeping_',
			'cp_expense_',
			'cp_filebase_',
			'cp_gc_',
			'cp_coupon_',
			'cp_mankai_',
			'cp_stp_',
			'cp_std_',
			'cp_ppc_',

			/*
			 * Audit A6-05. The twelve below were written by the plugin but absent
			 * from this list, so a full opt-in wipe left them behind. The docs
			 * predicted two of them; there were ten more, the largest being
			 * cp_canvas_ (23 distinct option names across 34 write sites - the whole
			 * website design system).
			 *
			 * Each is a plugin-owned family (cp_canvas_ belongs to the studio details and design kit
			 * of the public widgets, and to the website system that was removed from the plugin:
			 * sites that ran it still hold its options, and a wipe must still take them): cp_canvas_ and cp_conv_ are prefixes,
			 * the rest are exact option names listed individually rather than
			 * widened into a shorter prefix, because 'cp_contacts', 'mankai_mail' and
			 * 'cp_conversations' are close enough to generic that a prefix match
			 * could reach an option this plugin does not own. LIKE matching on an
			 * exact name is still correct - it simply matches only that row.
			 */
			'cp_canvas_',
			'cp_conv_',
			'cp_contacts_db_version',
			'cp_conversations_db_version',
			'cp_mail_log_db_version',
			'cp_mail_settings',
			'cp_mail_override_seen',
			'cp_mail_no_studio_seen',
			// From, Reply-To and the sender name of the CRM's email (src/core/mail-sender.php).
			'cp_mail_sender',

			/*
			 * Left behind by a wipe until now (measured on a clean install of the free zip, then read from the code):
			 * the gallery and private-media schema and settings versions, the address of the private media folder,
			 * the website's rewrite slugs, one-time migration flags, payment-integrity reconciliation events, the
			 * option-based locks and claims (quotes, questionnaires, sessions, contacts, refunds), the Stripe webhook
			 * flags, and the child-term caches WordPress keeps for the two hierarchical taxonomies. Each prefix names a
			 * family the plugin writes itself; none is short enough to reach another plugin's options.
			 */
			'cp_gallery_',
			'cp_private_media_',
			'cp_website_',
			'cp_legacy_',
			'cp_pi_',
			'cp_lock_',
			'cp_contact_lock_',
			'cp_studio_storage_',
			'cp_qf_submit_lock_',
			'cp_quote_approve_lock_',
			'cp_quote_convert_claim_',
			'cp_questionnaire_email_',
			'cp_paypal_refund_lock_',
			'cp_svp_lock_',
			'_cp_stripe_',
			'cp_file_folder_children',
			'mankai_session_type_children',
			'mankai_undo_', // The records behind the Undo toast (src/shared/undo-store.php), each gone within minutes.
			'mankai_email_consent_box', // The marketing box on the contact and booking forms (src/features/forms/consent-box.php).
			'mankai_abandoned_checkouts', // Unpaid online bookings, kept only while the API listens (src/features/payment-integrity/abandoned-checkouts.php).
			'mankai_gchat_', // The guided chat: its settings and wording (src/features/guided-chat/).
			'mankai_phone_push_cron_renamed', // The day the phone app's push events moved to their new hook names (src/phone-app/push/cron-rename.php).
			'mankai_static_mirror', // The state of the CSS and JS copies earlier versions made (removed once; src/core/static-urls.php).
			'mankai_stored_names', // The move to the prefixed record names (src/core/stored-names-migration.php).
			'mankai_prefixed_names', // The move to the mankai_ prefix and its lock (src/core/prefixed-names-migration.php).
			'mankai_legacy_shortcodes', // The old shortcode tags an older site's content still holds (src/core/legacy-shortcodes-in-use.php).
			'mankai_capability_names_moved', // The move of the capabilities to their prefixed names (src/core/prefixed-names-capabilities.php).
			'mankai_system_page_meta_backfill_v1', // cp_mankai_system_page_meta_backfill_v1 before the prefix.
			'mankai_app_', // The browser-drawn app: its route switch (mankai_app_routes) and its locks (mankai_app_refund_*).
			'mankai_light_images_', // Where the job making the library's photo copies lighter stands (src/features/light-images/backfill.php).
			'mankai_api_', // The Mankai API's connected apps (src/api/connections.php).
			'mankai_consent_db_version', // The consent and suppression tables' version (src/features/consent/schema.php).
			'mankai_marketing_', // Mankai Marketing's drafts, their pictures and its brand (its uninstall reads the setting this wipe deletes).
			'mankai_email_looks_', // The studio's own email Looks and the move to them (src/features/email-studio/looks.php).
		)
	);

	/**
	 * Option names and prefixes a separately delivered feature stores: it adds its own here, so this list never names it.
	 * They are removed by a full wipe only.
	 *
	 * @param string[] $prefixes The names above.
	 */
	$added = apply_filters( 'mankai_portal_lifecycle_option_prefixes', $prefixes );
	return is_array( $added ) ? $added : $prefixes;
}

/**
 * Transient-name prefixes owned by the plugin: one entry per family the plugin sets, never the whole cp_ or _cp_
 * namespace, so another plugin's cp_* transient (a different "cp") is never deleted. A transient is a cache, so a
 * family that is missing here only leaves a few rows behind until they expire; one that is too wide would take
 * someone else's data. tests/LifecycleRegistryTest.php reads the source, resolves the names it builds (literals,
 * constants, variables, key functions) and fails when a transient is set under a name none of these cover, so a new
 * family cannot slip past the wipe.
 *
 * @return string[]
 */
function mankai_portal_lifecycle_transient_prefixes() {
	$prefixes = mankai_portal_prefixed_names_both(
		array(
			// Schema checks, workspace counts and snapshots, and the portal's own caches.
			'cp_schema_ok_',
			'cp_portal_',
			'cp_ws_',
			'cp_quote_list_snapshot',
			'cp_dash_todo_kept_v3',
			'cp_dash_todo_sessions_v1',
			'cp_dash_todo_follow_v1',
			'cp_dash_overdue_',
			'cp_minibrain_',
			'cp_mail_log_pruned',
			'cp_legacy_requests_migration_lock',
			'cp_import_csv_',
			'cp_login_fail_',
			'cp_admin_paydet_fail_',
			'cp_slot_refused_',
			'cp_svp_hold_',
			'cp_push_test_',
			'cp_bk_exp_csv_',
			'cp_wf_hist_csv_',
			'cp_auto_disp_',
			'mankai_undo_swept', // The half-minute pause between sweeps of closed deletes (src/shared/undo-delete.php).
			'mankai_gchat_', // The guided chat: remembered months, time holds and live chat requests (src/features/guided-chat/).
			'mankai_stored_names_lock', // One runner at a time for the move to the prefixed record names.
			'mankai_prefixed_names_batch_lock', // One runner at a time for the posts' share of the move to the mankai_ prefix.
			'mankai_app_', // The browser-drawn app: its kept screen facts (mankai_app_screens_*) and write claims (mankai_app_req_*).
			'mankai_marketing_', // Mankai Marketing's once-a-day sweep of drafts no list names (its src/drafts.php).
			'mankai_light_images_', // One runner at a time for the job making the library's photo copies lighter.
			'mankai_api_', // The Mankai API: a write's first answer for its idempotency key, a new key shown once (src/api/).
			// Calendar, Messages, galleries, website, print shop.
			'cp_cal_geocode_',
			'cp_cal_gh_',
			'cp_cal_ics_rl_',
			'cp_cal_avail_rows_v1',
			'cp_cal_slot_',
			'cp_bf_gh_',
			'cp_conv_',
			'cp_gallery_',
			'mk_bp_',
			'cp_sel_extras_',
			'cp_sel_stripe_done_',
			'cp_ucart_',
			'cp_uc_stripe_done_',
			'cp_uc_pp_done_',
			'cp_print_order_success_',
			'cp_pcap_',
			// Payments: gateway flows, locks and duplicate guards.
			'cp_pi_pp_ctx_',
			'cp_pi_rl_',
			'cp_pp_order_',
			'cp_pp_wh_',
			'cp_paypal_refund_lock_',
			'cp_stripe_booking_',
			'cp_stripe_owner_cs_',
			'cp_stripe_pcap_',
			'cp_stripe_refund_lock_',
			'cp_gc_stripe_',
			'cp_mp_idem_',
			'cp_sp_idem_',
			'_cp_paypal_',
			'_cp_stripe_',
			'_cp_receipt_sent_',
			'_cp_refund_issued_sent_',
			'_cp_sel_pp_capture_',
		)
	);

	/**
	 * Transient names a separately delivered feature sets: it adds its own here, so this list never names it.
	 *
	 * @param string[] $prefixes The names above.
	 */
	$added = apply_filters( 'mankai_portal_lifecycle_transient_prefixes', $prefixes );
	return is_array( $added ) ? $added : $prefixes;
}

/**
 * Post-meta key prefixes the plugin wrote on posts it does not own (the studio's own pages).
 *
 * The removed website system marked its pages with the first, and the client portal pages carry the other two. The
 * pages the studio edited stay, since they are the studio's pages; a full wipe takes the plugin's marks off them.
 *
 * Mankai Marketing, which runs on this plugin, is named here and in the other lists: its own uninstall reads
 * mankai_portal_wipe_on_uninstall, which this wipe deletes, and this plugin usually goes first (Marketing needs it).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_postmeta_prefixes() {
	$prefixes = mankai_portal_prefixed_names_both(
		array(
			'_mankai_canvas_',
			// The marks on the client portal pages (src/portal/routing.php): the pages the studio edited stay, unmarked.
			'_cp_portal_managed_route',
			'_mankai_system_page',
			'_mankai_light_webp', // Which of a photo's resized copies have a WebP beside them (src/features/light-images/webp.php).
			'_mankai_marketing_', // Mankai Marketing's mark on a photo uploaded to it, which stays in the Media Library (its upload.php).
			'mankai_marketing_', // Mankai Marketing's "OK to use in marketing" on a gallery, with who and when (its consent.php).
		)
	);

	/**
	 * Post-meta key prefixes a separately delivered feature stores: it adds its own here, so this list never names it.
	 * They are removed by a full wipe only.
	 *
	 * @param string[] $prefixes The names above.
	 */
	$added = apply_filters( 'mankai_portal_lifecycle_postmeta_prefixes', $prefixes );
	return is_array( $added ) ? $added : $prefixes;
}

/**
 * User-meta keys and key prefixes owned by the plugin: the ones it writes, not the whole _cp_ namespace, so another
 * plugin's _cp_* user meta is never deleted. The ones that are exact names (no trailing underscore) also match
 * longer names that start with them (cp_login_code, cp_login_code_selector).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_usermeta_prefixes() {
	$prefixes = mankai_portal_prefixed_names_both(
		array(
			'cp_portal_',
			'_cp_portal_',
			'_cp_minibrain_',
			'_cp_privacy_erased',
			'cp_user_preferences',
			'cp_login_code',
			'_mankai_claim',
			'cp_minibrain_',
			'cp_mankai_chrome',
			'cp_conv_pins',
			'cp_client_notes',
			'_mk_testimonial_incentive_grant',
			'mankai_phone',
			'mankai_marketing_', // Whether a person put off Mankai Marketing's intro (its brand.php).
			'mankai_area_', // Each person's last page in each workspace (src/shell/area-memory.php).
			// Whether a person has seen the note on the move to email Looks (src/features/email-studio/looks-migrate.php).
			'mankai_email_looks_',
		)
	);

	/**
	 * User-meta key prefixes a separately delivered feature stores: it adds its own here, so this list never names it.
	 * They are removed by a full wipe only.
	 *
	 * @param string[] $prefixes The names above.
	 */
	$added = apply_filters( 'mankai_portal_lifecycle_usermeta_prefixes', $prefixes );
	return is_array( $added ) ? $added : $prefixes;
}

/**
 * Capabilities the plugin adds to roles (stored in the WordPress roles option).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_capabilities() {
	// Both spellings: a site that has not yet moved to the new names still holds the old ones.
	return array_merge( array_values( MANKAI_PORTAL_PREFIXED_OLD_CAPABILITIES ), array_keys( MANKAI_PORTAL_PREFIXED_OLD_CAPABILITIES ) );
}

/**
 * Taxonomies the plugin registers (the wipe removes their terms, term meta and relationships).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_taxonomies() {
	return mankai_portal_prefixed_names_both(
		array(
			'mankai_session_type',
			'cp_file_folder',
		)
	);
}

/**
 * Custom post types the plugin registers (wipe removes their posts + meta).
 *
 * @return string[]
 */
function mankai_portal_lifecycle_post_types() {
	return array_merge(
		array_values( mankai_portal_prefixed_post_types() ),
		array(
			// Client projects are retired, but old rows persist, so uninstall still clears them.
			'client-projects',
			'mankai_crm_payment',
			'mankai_crm_session',
			'mankai_crm_gallery',
			// Their names before November 2026, which a site still moving its data has (src/core/stored-names-migration.php).
			'client-payments',
			'client-sessions',
			'client-galleries',
			'cp-invoices',
			'cp-portal-expense',
			'cp-portal-trip',
			'cp-quotes',
			'cp-intake-forms',
			'cp-leads',
			// These three post types are no longer registered, but their rows persist
			// from before the inbox module was removed, so uninstall must still clear them.
			'cp-comm-threads',
			'cp-comm-messages',
			'cp-comm-convos',
			// The `cp_comm_` option prefix above stays: Quick Responses
			// (MANKAI_COMM_QE_OPTION) still uses it.
			'cp_workflow',
		)
	);
}
