<?php
/**
 * The browser-drawn app's server side: WordPress keeps the data, the permissions and the business rules, and the
 * browser draws a route's screen from data. docs/implementation/browser-app/CONTRACT.md is the agreement with the
 * browser shell (assets/js/src/app/) and the comparison tool (tools/parity/).
 *
 * - switch.php: which routes the browser draws (mankai_app_route_is_on()) and the screens registered for them
 *   (the `mankai_app_screens` filter).
 * - site-switch.php: the one off switch for the whole site (a System Health row, or MANKAI_APP_OFF in wp-config.php).
 * - answers.php: the answer's parts: a result, a refusal with its code, a date or an amount as { raw, text }.
 * - shapes.php: the shapes of the shell's shared parts (an avatar, a column filter, a date range, the pages).
 * - dispatch.php: the one dispatcher (mankai_app_dispatch()), the resource map (the `mankai_app_resources` filter)
 *   and the rules every operation goes through.
 * - writes.php: a write sent twice (a retry) is done once, by its `request_id`.
 * - list-memory.php: a remembered list view applied by a `list` asked plainly on an in-place visit.
 * - doors.php: the two ways in (admin-ajax `mankai_app`, REST `mankai-crm/v1/app`), the signed-out answer and the
 *   fresh nonces through Heartbeat.
 * - heartbeat.php: a tab left open across an update, for the old scripts it hosts: the build in every Heartbeat beat,
 *   the stale marker, and the refusal of a hosted script's own request from an old build.
 * - page.php: what a staff page prints when the browser draws its route: the mount, `window.mankaiApp` and the
 *   boot module found through assets/js/dist/app/manifest.json.
 * - frame.php: the parts of the shell that change from route to route, as data, and the router's rules for them.
 * - screen-data.php: what `mankaiApp.screens` says about each screen, its shell keys (kept) and its reused scripts.
 * - memo.php: what one page build works out once (the screens and the resource map).
 * - table.php: the table of screens as its own cacheable request, so no page carries it.
 * - screen-assets.php: a screen from a module's own folder: its chunk from that folder's build, and the
 *   stylesheets a screen needs beyond its route bundle.
 * - shell-strings.php: the shell's own words.
 * - retired.php: routes whose PHP page is deleted: always on, and a card when the browser cannot draw them.
 * - old-links.php: old addresses the old PHP pages took, sent before anything is printed to the address a screen draws.
 * - screens.php: the list of the screens the free plugin registers, one file each in screens/ (the screen, its
 *   resource and its words), read when the screens or the resources are first asked for. A resource's callbacks
 *   (resources/) are read only when a request asks for one of its operations.
 *
 * Free code: nothing here switches a screen on or off. An add-on adds its screens and resources through the two
 * filters, from its own folder (CONTRACT.md section 5f).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/memo.php';
require_once __DIR__ . '/switch.php';
require_once __DIR__ . '/site-switch.php';
require_once __DIR__ . '/answers.php';
require_once __DIR__ . '/shapes.php';
require_once __DIR__ . '/dispatch.php';
require_once __DIR__ . '/writes.php';
require_once __DIR__ . '/list-memory.php';
require_once __DIR__ . '/doors.php';
require_once __DIR__ . '/heartbeat.php';
require_once __DIR__ . '/page.php';
require_once __DIR__ . '/pane-scripts.php';
require_once __DIR__ . '/frame.php';
require_once __DIR__ . '/screen-data.php';
require_once __DIR__ . '/screen-scripts.php';
require_once __DIR__ . '/screen-assets.php';
require_once __DIR__ . '/prepare.php';
require_once __DIR__ . '/table.php';
require_once __DIR__ . '/shell-facts.php';
require_once __DIR__ . '/shell-first.php';
require_once __DIR__ . '/shell-strings.php';
require_once __DIR__ . '/retired.php';
require_once __DIR__ . '/old-links.php';
require_once __DIR__ . '/screens.php';
