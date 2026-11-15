<?php
/**
 * The website content editors (docs/implementation/browser-app/screens/website-editors.md): the resource they are
 * read and saved through, `website-editors`, with one route table, and the screen of each editor that has a browser
 * part. The editors share their address with the lists (`mk_post=<id>` on the list's route), so each is a screen of its
 * own name registered with `page` (CONTRACT.md section 5c, "An editor on a list's route"):
 * `website-session-offerings-edit` is drawn for `route=website-session-offerings&mk_post=<id>` and is switched on or
 * off apart from the list.
 *
 * Read from ../screens/website-lists.php, the screens file of the lists these editors open from.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_resources', 'mankai_app_resource_website_editors' );
add_filter( 'mankai_app_screens', 'mankai_app_screen_website_session_editor' );
add_filter( 'mankai_app_screens', 'mankai_app_screen_website_portfolio_editor' );
add_filter( 'mankai_app_screens', 'mankai_app_screen_website_blog_editor' );
add_filter( 'mankai_app_route_is_on', 'mankai_app_website_portfolio_editor_is_on', 10, 2 );

/**
 * The Session group editor's screen: the page of the Session groups route that has an item to edit, in the shell the
 * route has for an editor (so a visit to it or from it is a page load).
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_website_session_editor( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();

	$screens['website-session-offerings-edit'] = array(
		'chunk'       => 'website-editor',
		'css_route'   => 'website-session-offerings',
		'page'        => array(
			'route' => 'website-session-offerings',
			'query' => 'mk_post',
		),
		'shell_route' => 'website-session-offerings',
		'editor'      => true,
		// The picture fields choose through WordPress's media library, loaded with the page.
		'scripts'     => array( 'media' ),
		'first'       => array(
			array(
				'id'       => 'open',
				'resource' => 'website-editors',
				'op'       => 'open',
			),
			array(
				'id'       => 'strings',
				'resource' => 'website-editors',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The Portfolio editor's screen: the page of the public galleries route that has an item to edit, in the shell the
 * route has for an editor, switched on or off apart from the list.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_website_portfolio_editor( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();

	$screens['website-public-galleries-edit'] = array(
		'chunk'       => 'website-editor',
		'css_route'   => 'website-public-galleries',
		'page'        => array(
			'route' => 'website-public-galleries',
			'query' => 'mk_post',
		),
		'shell_route' => 'website-public-galleries',
		'editor'      => true,
		// The picture fields choose through WordPress's media library, loaded with the page.
		'scripts'     => array( 'media' ),
		'first'       => array(
			array(
				'id'       => 'open',
				'resource' => 'website-editors',
				'op'       => 'open',
			),
			array(
				'id'       => 'strings',
				'resource' => 'website-editors',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The blog post editor's screen: the page of the blog route that has a post to edit, in the shell the route has for an
 * editor, switched on or off apart from the list. Its canvas is the rich-text editor the document template editor
 * hosts (`doc-tiptap`). The editor's bar has no place a paid module adds to, so the screen waits for no module.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_website_blog_editor( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();

	$screens['website-blog-edit'] = array(
		'chunk'       => 'website-editor',
		'css_route'   => 'website-blog',
		'page'        => array(
			'route' => 'website-blog',
			'query' => 'mk_post',
		),
		'shell_route' => 'website-blog',
		'editor'      => true,
		// The cover and the pictures in the body choose through WordPress's media library; the body is the rich-text editor.
		'scripts'     => array( 'media', 'doc-tiptap' ),
		'first'       => array(
			array(
				'id'       => 'open',
				'resource' => 'website-editors',
				'op'       => 'open',
			),
			array(
				'id'       => 'strings',
				'resource' => 'website-editors',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The Portfolio editor may not be drawn by the browser while something is added to its command bar on the PHP page
 * that the data does not carry (mankai_app_website_portfolio_bar_unanswered()): that button would be missing. The
 * guard stays for third parties: no listener of the action is a theme's or another plugin's today (Marketing's is the
 * only one in the plugin and the photography theme has none), but a button added the old way by anyone else
 * would be dropped without it.
 *
 * @param bool   $on    The switch's answer.
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_website_portfolio_editor_is_on( $on, $route ) {
	if ( $on && 'website-public-galleries-edit' === $route && mankai_app_website_portfolio_bar_unanswered() ) {
		return false;
	}
	return $on;
}

/**
 * Whether a callback on the PHP editor's `mankai_website_portfolio_edit_command_bar_actions` action has no answer as
 * data: every one must be named by `mankai_app_website_portfolio_bar_actions_replaced`, the action callbacks whose
 * buttons an answer to `mankai_app_website_portfolio_bar_actions` gives as data (Marketing names its own in its
 * bootstrap). A theme's or another plugin's button on the old action keeps the editor on PHP,
 * whoever else answers the data filter.
 *
 * @return bool
 */
function mankai_app_website_portfolio_bar_unanswered() {
	if ( ! has_action( 'mankai_website_portfolio_edit_command_bar_actions' ) ) {
		return false;
	}
	$hook = $GLOBALS['wp_filter']['mankai_website_portfolio_edit_command_bar_actions'] ?? null;
	if ( ! is_object( $hook ) || ! isset( $hook->callbacks ) ) {
		return true;
	}
	$replaced = (array) apply_filters( 'mankai_app_website_portfolio_bar_actions_replaced', array() );
	foreach ( (array) $hook->callbacks as $at_priority ) {
		foreach ( (array) $at_priority as $entry ) {
			if ( ! in_array( $entry['function'] ?? null, $replaced, true ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The editors by the route they open on: what each edits, the capability its list page checks, the list it closes
 * to, and the form fields its save honours (the names its PHP form carries).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_website_editors_table() {
	return array(
		'website-session-offerings' => array(
			'kind'      => 'session',
			'post_type' => 'mankai_session',
			'gate'      => 'edit_posts',
			'fields'    => array(
				'post_title',
				'post_status',
				'post_excerpt',
				'post_content',
				'_thumbnail_id',
				'_mankai_featured',
				'_mankai_price_from',
				'_mankai_portfolio_gallery_id',
				'_mankai_session_gallery',
				'_mankai_story_label',
				'_mankai_session_story',
				'tax_mankai_session_type[]',
				'_mankai_st_packages_active',
				'_mankai_st_packages[__INDEX__][session_type_key]',
				'_mankai_st_packages[__INDEX__][highlight]',
			),
		),
		'website-public-galleries'  => array(
			'kind'      => 'portfolio',
			'post_type' => 'mankai_portfolio',
			'gate'      => 'manage_options',
			'fields'    => array(
				'post_title',
				'post_status',
				'_thumbnail_id',
				'tax_mankai_session_type[]',
				'_mankai_gallery_images',
				'_mankai_gallery_layout',
				'_mankai_gallery_description',
				'_mankai_gallery_cta_image',
				'_mankai_gallery_cta_eyebrow',
				'_mankai_gallery_cta_heading',
				'_mankai_gallery_cta_text',
				'_mankai_gallery_cta_url',
				'_mankai_project_facts[__INDEX__][label]',
				'_mankai_project_facts[__INDEX__][value]',
			),
		),
		'website-blog'              => array(
			'kind'      => 'blog',
			'post_type' => 'post',
			'gate'      => 'edit_posts',
			'fields'    => array(
				'post_title',
				'post_status',
				'post_schedule',
				'post_name',
				'_thumbnail_id',
				'post_category[]',
				'tags_input',
				'post_excerpt',
				'post_content',
			),
		),
	);
}

/**
 * The `website-editors` resource: the callbacks are in ../resources/website-editors.php.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_website_editors( $resources ) {
	$resources                    = is_array( $resources ) ? $resources : array();
	$may                          = 'mankai_app_website_editors_may';
	$resources['website-editors'] = array(
		'file' => __DIR__ . '/website-editors.php',
		'ops'  => array(
			'open'          => array(
				'callback'   => 'mankai_app_website_editors_op_open',
				'permission' => $may,
				'args'       => array(
					'route'   => 'key',
					'mk_post' => 'int',
				),
			),
			'strings'       => array(
				'callback'   => 'mankai_app_website_editors_op_strings',
				'permission' => $may,
				'args'       => array( 'route' => 'key' ),
			),
			// Stores the unsaved values for the editor's preview frame (a transient of this person and item, as the
			// editor's admin-ajax action did); the item itself is never written.
			'preview_state' => array(
				'callback'   => 'mankai_app_website_editors_op_preview_state',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'route' => 'key',
					'id'    => array(
						'type'     => 'int',
						'required' => true,
					),
					'form'  => array(
						'type'     => 'form',
						'required' => true,
					),
				),
			),
			'save'          => array(
				'callback'   => 'mankai_app_website_editors_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'route'   => 'key',
					'id'      => array(
						'type'     => 'int',
						'required' => true,
					),
					'version' => 'key',
					'form'    => array(
						'type'     => 'form',
						'required' => true,
					),
				),
			),
		),
	);
	return $resources;
}
