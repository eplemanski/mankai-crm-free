<?php
/**
 * The Mankai API: one catalog of what Mankai can show and do (abilities) and of what happens in it (events), reached
 * from add-ons on the same site (mankai_api()), from outside services (the REST door, `mankai-crm/v2`), and from AI
 * assistants (WordPress's Abilities API and its MCP adapter, WordPress 6.9 and later). Plan:
 * docs/SPEC-2026-11-26-mankai-api-and-marketing-addon.md; reference: docs/api/.
 *
 * This file is read on every request and only adds hooks, with the add-on kit's small helpers (kit/): the catalog is
 * read the first time something asks for it (registry.php), so a page that never uses the API pays for a few
 * add_action() calls and a few function definitions.
 *
 * - registry.php   mankai_register_ability(), the catalog, the `mankai_api_init` action add-ons register on.
 * - schema.php     input checked and cleaned against an ability's JSON Schema; output checked against its own.
 * - run.php        mankai_api(): permission, scope, risk level, dry run, idempotency, the activity log.
 * - scopes.php     the scopes a connection may be given, and the risk levels.
 * - permissions.php the studio's AI and apps settings: Automatic, Ask first or Off, per area and ability.
 * - limits.php     how much one app may change, and send to clients, in an hour and a day.
 * - approvals.php  drafts waiting for the studio's approval.
 * - privacy.php    clients kept away from AI.
 * - webhooks.php   events sent to an app's web address, signed, from the jobs queue (webhooks-boot.php hooks them).
 * - connections.php the connected apps (add-ons, outside services, AI assistants) and who is calling now.
 * - key-routes.php what a connected app's key opens: the Mankai API, never the rest of the site.
 * - rest.php       the REST door, `/wp-json/mankai-crm/v2/`.
 * - wp-abilities.php the bridge to WordPress's Abilities API (6.9 and later), which its MCP adapter offers to AI.
 * - events.php     mankai_register_event(), the event catalog, and today's hooks bridged onto it.
 * - addons.php     add-ons that use the API: the version they need, and the connection they call as.
 * - abilities/     the abilities free Mankai registers.
 * - hourly.php     the hourly slot add-ons put their hourly work on (Mankai's own tick; no timer of its own).
 * - kit/           the add-on kit: documented helpers for drawing an add-on's staff screen and phone page.
 * - slots.php      the slots: the named places in Mankai's screens an add-on fills (documentation only).
 * - bookings-changed.php which clients' bookings changed when (a cancel, a move), for contacts.list's `since`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The API's version. Abilities and events marked stable keep their name and shape within a major version; a change
 * only adds fields (section 4.6 of the plan).
 *
 * @return string
 */
function mankai_api_version() {
	return '1.1';
}

/**
 * The folder the API's files are in.
 *
 * @return string With a trailing slash.
 */
function mankai_api_dir() {
	return __DIR__ . '/';
}

/**
 * Read the API's files, once, the first time something needs them.
 *
 * @return void
 */
function mankai_api_load() {
	static $loaded = false;
	if ( $loaded ) {
		return;
	}
	$loaded = true;
	foreach ( array( 'scopes', 'permissions', 'limits', 'schema', 'connections', 'registry', 'run', 'approvals', 'privacy', 'webhooks', 'addons', 'events' ) as $part ) {
		require_once mankai_api_dir() . $part . '.php';
	}
}

/**
 * Run an ability (see run.php for every rule it goes through). The one way add-ons and Mankai's own code call the API
 * on the same site.
 *
 * @param string              $name    Ability name, `clients.find` (the `mankai/` prefix may be left out).
 * @param array<string,mixed> $input   Its input, as its input schema describes.
 * @param array<string,mixed> $context `connection`: the add-on's slug it calls as (addons.php); `dry_run`: describe,
 *                                     change nothing; `channel` is set by the doors and never by a caller.
 * @return mixed|WP_Error What the ability answers, as its output schema describes, or why it did not run.
 */
function mankai_api( $name, $input = array(), $context = array() ) {
	mankai_api_load();
	return mankai_api_run( (string) $name, is_array( $input ) ? $input : array(), is_array( $context ) ? $context : array() );
}

/**
 * Declare an add-on that uses the API (addons.php): the version it needs and what it asks to touch.
 *
 * @param string              $slug The add-on's slug, its plugin folder's name.
 * @param array<string,mixed> $args `name`, `file`, `requires_api`, `scopes`.
 * @return bool Whether it may start. When not, Mankai tells the studio why.
 */
function mankai_api_register_addon( $slug, $args = array() ) {
	mankai_api_load();
	return mankai_api_register_addon_now( (string) $slug, is_array( $args ) ? $args : array() );
}

/**
 * Tell add-ons the API is there: they declare themselves (mankai_api_register_addon()) on this action.
 *
 * @return void
 */
function mankai_api_announce() {
	/**
	 * The Mankai API is ready: declare add-ons here.
	 *
	 * @param string $version The API's version.
	 */
	do_action( 'mankai_api_ready', mankai_api_version() );
}

/**
 * Register the REST door's routes (their callbacks read the API's files only when a route is asked for).
 *
 * @return void
 */
function mankai_api_rest_init() {
	require_once mankai_api_dir() . 'rest.php';
	mankai_api_rest_register();
}

/**
 * WordPress's Abilities API is asking for its categories: read the bridge and add Mankai's.
 *
 * @return void
 */
function mankai_api_wp_categories_init() {
	require_once mankai_api_dir() . 'wp-abilities.php';
	mankai_api_wp_register_category();
}

/**
 * WordPress's Abilities API is asking for its abilities: read the bridge and add Mankai's.
 *
 * @return void
 */
function mankai_api_wp_abilities_init() {
	require_once mankai_api_dir() . 'wp-abilities.php';
	mankai_api_wp_register_abilities();
}

/**
 * Today's hooks that are business events: each is bridged onto the event catalog (events.php) when it fires. Hook
 * name => [ event name, accepted args ]. Only the listener is added here; the catalog is read when one fires.
 *
 * @return array<string,array{0:string,1:int}>
 */
function mankai_api_event_hooks() {
	return array(
		'mankai_portal_session_created'              => array( 'session.created', 2 ),
		'mankai_portal_booking_submitted'            => array( 'session.booked', 2 ),
		'mankai_portal_session_rescheduled'          => array( 'session.rescheduled', 4 ),
		'mankai_portal_session_status_changed'       => array( 'session.status-changed', 2 ),
		'mankai_portal_payment_recorded'             => array( 'payment.received', 3 ),
		'mankai_portal_refund_recorded'              => array( 'payment.refunded', 4 ),
		'mankai_portal_invoice_overdue'              => array( 'invoice.overdue', 2 ),
		'mankai_quote_sent'                          => array( 'quote.sent', 1 ),
		'mankai_quote_approved'                      => array( 'quote.approved', 2 ),
		'mankai_quote_declined'                      => array( 'quote.declined', 1 ),
		'mankai_quote_changes_requested'             => array( 'quote.changes-requested', 1 ),
		'mankai_portal_document_sent'                => array( 'contract.sent', 2 ),
		'mankai_portal_document_signed'              => array( 'contract.signed', 3 ),
		'mankai_portal_gallery_created'              => array( 'gallery.created', 1 ),
		'mankai_portal_gallery_published'            => array( 'gallery.published', 1 ),
		'mankai_portal_gallery_delivered'            => array( 'gallery.delivered', 3 ),
		'mankai_portal_gallery_viewed'               => array( 'gallery.viewed', 2 ),
		'mankai_portal_gallery_selections_submitted' => array( 'gallery.favorites-submitted', 2 ),
		'mankai_portal_gallery_expiring'             => array( 'gallery.expiring', 3 ),
		'mankai_portal_print_order_placed'           => array( 'print-order.placed', 3 ),
		'mankai_portal_lead_created'                 => array( 'lead.created', 1 ),
		'mankai_portal_lead_converted'               => array( 'lead.converted', 2 ),
		'mankai_portal_questionnaire_completed'      => array( 'form.completed', 2 ),
		'mankai_conversation_client_message'         => array( 'message.received', 2 ),
		'mankai_quote_viewed'                        => array( 'quote.viewed', 1 ),
		'mankai_quote_expired'                       => array( 'quote.expired', 1 ),
		'mankai_portal_contact_form_submitted'       => array( 'contact-form.submitted', 4 ),
		'mankai_portal_intake_submitted'             => array( 'intake.submitted', 2 ),
		'mankai_portal_lead_status_changed'          => array( 'lead.status-changed', 4 ),
		'mankai_portal_client_created'               => array( 'client.created', 3 ),
		'mankai_portal_booking_abandoned'            => array( 'booking.abandoned', 2 ),
	);
}

/**
 * A business hook fired: hand it to the event catalog. The hook's own listeners have already run or will run as
 * before; this never changes what they get.
 *
 * @param mixed ...$args The hook's arguments.
 * @return void
 */
function mankai_api_on_hook( ...$args ) {
	$hook = (string) current_filter();
	$map  = mankai_api_event_hooks();
	// Nothing is read or built when nobody listens to the event.
	if ( ! isset( $map[ $hook ] ) || ( ! has_action( 'mankai/event/' . $map[ $hook ][0] ) && ! has_action( 'mankai/event' ) ) ) {
		return;
	}
	mankai_api_load();
	mankai_api_emit_from_hook( $map[ $hook ][0], $args );
}

/**
 * An add-on's "Requires Plugins: mankai-crm" (WordPress 6.5 and later) is met by this Mankai, whatever folder it runs
 * from: WordPress matches the slug to an installed plugin's folder, and Mankai Pro installs as mankai-crm-pro/.
 *
 * @param string $slug A slug a plugin's Requires Plugins header names.
 * @return string
 */
function mankai_api_dependency_slug( $slug ) {
	if ( 'mankai-crm' !== $slug || ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'plugin_basename' ) ) {
		return $slug;
	}
	$folder = dirname( plugin_basename( (string) MANKAI_PORTAL_FILE ) );
	return '' !== $folder && '.' !== $folder ? $folder : $slug;
}

/**
 * Add the API's hooks.
 *
 * @return void
 */
function mankai_api_add_hooks() {
	add_action( 'plugins_loaded', 'mankai_api_announce', 20 );
	add_filter( 'wp_plugin_dependencies_slug', 'mankai_api_dependency_slug' );
	add_action( 'rest_api_init', 'mankai_api_rest_init' );
	add_action( 'wp_abilities_api_categories_init', 'mankai_api_wp_categories_init' );
	add_action( 'wp_abilities_api_init', 'mankai_api_wp_abilities_init' );
	// Late, so every listener of the hook has run before the event goes out (a webhook never announces a change a
	// listener then undoes).
	foreach ( mankai_api_event_hooks() as $hook => $spec ) {
		add_action( $hook, 'mankai_api_on_hook', 1000, $spec[1] );
	}
	// The hourly slot (hourly.php): after Mankai's own work on its hourly tick.
	require_once mankai_api_dir() . 'hourly.php';
	add_action( defined( 'MANKAI_PORTAL_AUTOMATION_CRON' ) ? MANKAI_PORTAL_AUTOMATION_CRON : 'mankai_portal_automation_cron', 'mankai_api_hourly_tick', mankai_api_hourly_priority() );
	require_once mankai_api_dir() . 'connected-apps/hooks.php';
	require_once mankai_api_dir() . 'ai-settings/hooks.php';
	require_once mankai_api_dir() . 'webhooks-boot.php';
	require_once mankai_api_dir() . 'notify.php';
	require_once mankai_api_dir() . 'key-routes.php';
	// Which clients' bookings changed when, for contacts.list's `since` (a cancel or a move changes no session date).
	require_once mankai_api_dir() . 'bookings-changed.php';
}

/**
 * The add-on kit's files (kit/): documented helpers add-ons draw their screens with. They are small and always
 * read, because an add-on calls them by name.
 *
 * @return string[]
 */
function mankai_api_kit_files() {
	$dir = mankai_api_dir() . 'kit/';
	return array( $dir . 'screens.php', $dir . 'phone.php', $dir . 'mirror.php', $dir . 'records.php', $dir . 'language.php' );
}

foreach ( mankai_api_kit_files() as $mankai_api_kit_file ) {
	require_once $mankai_api_kit_file;
}
unset( $mankai_api_kit_file );

mankai_api_add_hooks();
