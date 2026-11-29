<?php
/**
 * The slots: the named places in Mankai's screens an add-on fills, each a WordPress filter or action Mankai keeps by
 * the same rules as an ability (its name and the shape it passes stay within a major version). An add-on adds its
 * route, its menu column, its phone page and its buttons on Mankai's own screens here, and nowhere else.
 *
 * Documentation only: nothing here runs on a request. tools/api-docs.php writes docs/api/slots.md from this list, and
 * tests/MarketingUsesOnlyApiTest.php checks that Marketing hooks no Mankai hook that is not on it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every slot: hook name => what it is.
 *
 * - `kind`    filter or action.
 * - `area`    the screen it belongs to, for grouping.
 * - `where`   where in Mankai it shows, in words.
 * - `args`    each argument passed: name => type and meaning.
 * - `returns` what a filter answers (an action answers nothing).
 * - `since`   the API version it was promised in.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_slots() {
	return array_merge( mankai_api_slots_shell(), mankai_api_slots_screens(), mankai_api_slots_phone(), mankai_api_slots_work() );
}

/**
 * The staff app's frame: routes, titles, the workspace list and the menu.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_slots_shell() {
	return array(
		'mankai_admin_portal_route_map'                  => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The staff routes: add a route an add-on draws.',
			'args'    => array(
				'$routes'          => 'array, route => [ callback, title ]',
				'$is_photographer' => 'bool, kept for older listeners',
			),
			'returns' => 'The routes, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_admin_portal_route_titles'               => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The browser tab\'s title for each route.',
			'args'    => array( '$titles' => 'array, route => title' ),
			'returns' => 'The titles, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_admin_portal_workspace_registry'         => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The workspace list (search, the command menu): one entry per destination.',
			'args'    => array( '$registry' => 'array, destination key => entry' ),
			'returns' => 'The registry, with the add-on\'s entries.',
			'since'   => '1.0',
		),
		'mankai_admin_portal_unavailable_route'          => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'A route the add-on would draw but cannot now (its licence is not active): what the page says instead of "Page not found".',
			'args'    => array(
				'$hint'       => 'array, empty or { title, text, action: { label, url } } (the action is the page\'s button)',
				'$route_slug' => 'string, the path asked for',
			),
			'returns' => 'The hint: keep one already given, answer only for the add-on\'s own routes.',
			'since'   => '1.0',
		),
		'mankai_admin_portal_marketing_top_nav_children' => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The Marketing column of the staff menu: heading rows (mankai_api_staff_menu_heading()) and link rows.',
			'args'    => array( '$children' => 'array, the column\'s rows in order' ),
			'returns' => 'The rows, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_screens'                             => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The screens the browser draws itself, without a page load: route => what the screen needs.',
			'args'    => array( '$screens' => 'array, route => screen' ),
			'returns' => 'The screens, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_resources'                           => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The data a browser-drawn screen asks for: resource name => how it is answered.',
			'args'    => array( '$resources' => 'array, resource name => entry' ),
			'returns' => 'The resources, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_pane_globals'                        => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'The window globals a browser-drawn screen sets for the scripts it starts.',
			'args'    => array( '$names' => 'array, global names' ),
			'returns' => 'The names, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_slots'                               => array(
			'kind'    => 'filter',
			'area'    => 'Staff app',
			'where'   => 'Named places inside Mankai\'s own browser-drawn screens (the Overview\'s footers, a list\'s bar): each is filled by a small script of the add-on\'s that exports draw( el, kit ) and imports nothing from Mankai (mankai_api_app_module() gives its two parts).',
			'args'    => array( '$slots' => 'array, route => slot name => { chunk_url, chunk_file }' ),
			'returns' => 'The slots, with the add-on\'s.',
			'since'   => '1.1',
		),
	);
}

/**
 * Buttons and rows on Mankai's own screens: the gallery editor, the galleries list and the website editors.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_slots_screens() {
	return array(
		'mankai_portal_gallery_editor_client_options_after' => array(
			'kind'    => 'action',
			'area'    => 'Galleries',
			'where'   => 'The gallery editor\'s Client options section, after its own rows: print a row of the same markup.',
			'args'    => array( '$gallery' => 'array, the gallery record (ID, title, ...)' ),
			'returns' => '',
			'since'   => '1.0',
		),
		'mankai_portal_gallery_editor_header_actions' => array(
			'kind'    => 'filter',
			'area'    => 'Galleries',
			'where'   => 'The gallery editor\'s Actions menu.',
			'args'    => array(
				'$items'      => 'array, menu items',
				'$gallery_id' => 'int, the gallery',
			),
			'returns' => 'The items, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_gallery_card_badges'              => array(
			'kind'    => 'filter',
			'area'    => 'Galleries',
			'where'   => 'The pills under a gallery card in the galleries list.',
			'args'    => array(
				'$badges'     => 'array, each { text, tone }',
				'$gallery_id' => 'int, the gallery',
			),
			'returns' => 'The badges, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_website_card_actions'             => array(
			'kind'    => 'filter',
			'area'    => 'Website',
			'where'   => 'The buttons on a blog post, portfolio item or session offering card.',
			'args'    => array(
				'$actions' => 'array, each { label, href }',
				'$post_id' => 'int, the post',
				'$hub'     => 'string, blog, portfolio or session-offerings',
			),
			'returns' => 'The buttons, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_website_portfolio_edit_command_bar_actions' => array(
			'kind'    => 'action',
			'area'    => 'Website',
			'where'   => 'The portfolio editor\'s command bar, on a page load: print a button.',
			'args'    => array( '$post_id' => 'int, the portfolio item' ),
			'returns' => '',
			'since'   => '1.0',
		),
		'mankai_app_website_portfolio_bar_actions'    => array(
			'kind'    => 'filter',
			'area'    => 'Website',
			'where'   => 'The same command bar drawn by the browser: the buttons as data.',
			'args'    => array(
				'$actions' => 'array, each { id, label, href, icon }',
				'$post_id' => 'int, the portfolio item',
			),
			'returns' => 'The buttons, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_app_website_portfolio_bar_actions_replaced' => array(
			'kind'    => 'filter',
			'area'    => 'Website',
			'where'   => 'Names the print callbacks above whose buttons the data filter gives, so the browser may draw the editor.',
			'args'    => array( '$callbacks' => 'array, the callbacks hooked on the print action' ),
			'returns' => 'The callbacks, with the add-on\'s.',
			'since'   => '1.0',
		),
	);
}

/**
 * The phone app.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_slots_phone() {
	return array(
		'mankai_admin_portal_mobile_renderers' => array(
			'kind'    => 'filter',
			'area'    => 'Phone app',
			'where'   => 'The phone app\'s pages: route => [ data_prep, render ].',
			'args'    => array( '$renderers' => 'array, route => renderer' ),
			'returns' => 'The renderers, with the add-on\'s.',
			'since'   => '1.0',
		),
		'mankai_mobile_more_items'             => array(
			'kind'    => 'filter',
			'area'    => 'Phone app',
			'where'   => 'The rows of the phone app\'s More page (only for someone who may open the page).',
			'args'    => array( '$items' => 'array, each { key, label, route or url, icon, tone, badge }' ),
			'returns' => 'The rows, with the add-on\'s.',
			'since'   => '1.0',
		),
	);
}

/**
 * An add-on's own work: its hourly run, the emails it sends in Mankai's place, and the unsubscribe page's link to its
 * preferences.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_slots_work() {
	return array(
		'mankai_api_hourly'                  => array(
			'kind'    => 'action',
			'area'    => 'Add-on work',
			'where'   => 'Once an hour, on Mankai\'s own hourly run, after Mankai\'s work there: an add-on\'s hourly work goes here. Mankai adds no other timer, and an add-on needs none of its own.',
			'args'    => array(),
			'returns' => '',
			'since'   => '1.1',
		),
		'mankai_api_email_takeover'          => array(
			'kind'    => 'filter',
			'area'    => 'Add-on work',
			'where'   => 'Mankai\'s own emails an add-on sends its own version of instead. Only lead_auto_reply (the reply to a new inquiry) and review_request (after a gallery is delivered) may be taken; any other key is ignored. While a key is listed, Mankai does not send that email and its email settings say "Sent by <add-on> now"; once the add-on or its filter is gone, Mankai sends it again.',
			'args'    => array( '$keys' => 'array, email key => the add-on\'s name as the studio knows it' ),
			'returns' => 'The keys, with the add-on\'s.',
			'since'   => '1.1',
		),
		'mankai_unsubscribe_preferences_url' => array(
			'kind'    => 'filter',
			'area'    => 'Add-on work',
			'where'   => 'Mankai\'s unsubscribe page: a link "Choose what you get instead" to the add-on\'s own preferences page for this address, under the button.',
			'args'    => array(
				'$url'   => 'string, \'\' (no link) or a filter before the add-on\'s',
				'$email' => 'string, the address the unsubscribe link is for',
			),
			'returns' => 'The address of the preferences page, or \'\' for no link.',
			'since'   => '1.1',
		),
		'mankai_email_looks_import_sources'  => array(
			'kind'    => 'filter',
			'area'    => 'Add-on work',
			'where'   => 'The first time Mankai sets up email Looks: the brands an add-on keeps of its own, offered to become the studio\'s own Looks. Mankai reads them once, never the add-on\'s options.',
			'args'    => array( '$sources' => 'array, each { id, name, tokens (Look token names), hero (a public picture address, optional), from (the add-on\'s slug) }' ),
			'returns' => 'The sources, with the add-on\'s.',
			'since'   => '1.2',
		),
	);
}
