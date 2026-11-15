<?php
/**
 * Resource `website-editors`: the website content editors (src/features/website/) as data. Every operation names
 * the route the editor opens on (`route`); the route table (mankai_app_website_editors_table(), in
 * website-editors-registry.php) says which editor it is, what it edits, the capability its list page checks and the
 * form fields its save honours. Each editor's model and save are in a file of its own beside this one.
 *
 * - `open` (`route`, `mk_post`): the editor's model as its PHP page prints it, or null when the address names no item.
 * - `strings` (`route`): the editor's words.
 * - `save` (`route`, `id`, `version`, `form`): the form's fields, saved by the function the editor's form handler
 *   calls, at the version the screen showed; answers the model as it now is.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/website-editors-session.php';
require_once __DIR__ . '/website-editors-portfolio.php';
require_once __DIR__ . '/website-editors-blog.php';

/**
 * The editor an operation serves, from the route table.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,mixed>|null The table's entry with `route`, or null for a route that has no editor.
 */
function mankai_app_website_editors_route( array $args ) {
	$route  = (string) ( $args['route'] ?? '' );
	$routes = mankai_app_website_editors_table();
	return isset( $routes[ $route ] ) ? array_merge( array( 'route' => $route ), $routes[ $route ] ) : null;
}

/**
 * Permission for every operation: staff, the capability the route's list page checks, and for an item that exists
 * of the editor's type the right to edit it (`edit_post`, as the editor's page checks before it opens one).
 *
 * @param array<string,mixed> $args The operation's arguments (`route`, `mk_post` or `id`).
 * @return bool
 */
function mankai_app_website_editors_may( array $args ) {
	$editor = mankai_app_website_editors_route( $args );
	if ( null === $editor || ! mankai_app_is_staff() || ! current_user_can( $editor['gate'] ) ) {
		return false;
	}
	$id = (int) ( $args['id'] ?? $args['mk_post'] ?? 0 );
	if ( $id > 0 && get_post_type( $id ) === $editor['post_type'] ) {
		return current_user_can( 'edit_post', $id );
	}
	return true;
}

/**
 * The item an address or a write names, when it is one of the editor's type that the person may edit.
 *
 * @param array<string,mixed> $editor The route table's entry.
 * @param int                 $id     Post ID.
 * @return WP_Post|null
 */
function mankai_app_website_editors_post( array $editor, $id ) {
	$post = $id > 0 ? get_post( $id ) : null;
	return ( $post instanceof WP_Post && $post->post_type === $editor['post_type'] && current_user_can( 'edit_post', $id ) ) ? $post : null;
}

/**
 * The editor's model for an item, by the editor's kind.
 *
 * @param array<string,mixed> $editor The route table's entry.
 * @param WP_Post             $post   The item.
 * @return array<string,mixed>
 */
function mankai_app_website_editors_model( array $editor, WP_Post $post ) {
	if ( 'blog' === $editor['kind'] ) {
		return mankai_app_shape_website_editor_blog( $post );
	}
	return 'portfolio' === $editor['kind'] ? mankai_app_shape_website_editor_portfolio( $post ) : mankai_app_shape_website_editor_session( $post );
}

/**
 * `open`: the model of the item the address names.
 *
 * @param array<string,mixed> $args `route`, `mk_post`.
 * @return array<string,mixed>
 */
function mankai_app_website_editors_op_open( array $args ) {
	$editor = mankai_app_website_editors_route( $args );
	if ( null === $editor ) {
		return mankai_app_fail( 'not_found' );
	}
	$id = (int) ( $args['mk_post'] ?? 0 );
	if ( $id < 1 ) {
		return mankai_app_ok( null, array( 'editor' => false ) );
	}
	$post = mankai_app_website_editors_post( $editor, $id );
	if ( null === $post ) {
		return mankai_app_fail( 'not_found', __( 'This page was not found, or you cannot edit it.', 'mankai-crm' ) );
	}
	$model = mankai_app_website_editors_model( $editor, $post );
	return mankai_app_ok(
		$model,
		array(
			'editor'    => true,
			'version'   => $model['version'],
			'may'       => array( 'save' => true ),
			// Whether the PHP page docks this editor's bar as the page scrolls (the shell's list of bars that do).
			'work_mode' => ! empty( mankai_admin_portal_get_context_command_bar_work_mode_contexts()[ sanitize_key( (string) ( $args['route'] ?? '' ) ) . '-edit' ] ),
		)
	);
}

/**
 * `strings`: the editor's words.
 *
 * @param array<string,mixed> $args `route`.
 * @return array<string,mixed>
 */
function mankai_app_website_editors_op_strings( array $args ) {
	$editor = mankai_app_website_editors_route( $args );
	if ( null === $editor ) {
		return mankai_app_fail( 'not_found' );
	}
	$words = array(
		'blog'      => 'mankai_app_website_editors_blog_strings',
		'portfolio' => 'mankai_app_website_editors_portfolio_strings',
	);
	$make  = $words[ $editor['kind'] ] ?? 'mankai_app_website_editors_session_strings';
	return mankai_app_ok(
		$make(),
		array( 'writes' => mankai_app_resource_writes( 'website-editors' ) )
	);
}

/**
 * `save`: the form's fields saved at the version the screen showed, by the function the editor's form handler calls.
 *
 * @param array<string,mixed> $args `route`, `id`, `version`, `form`.
 * @return array<string,mixed> The model as it now is, with `meta.saved`.
 */
function mankai_app_website_editors_op_save( array $args ) {
	$editor = mankai_app_website_editors_route( $args );
	if ( null === $editor ) {
		return mankai_app_fail( 'not_found' );
	}
	$id   = (int) ( $args['id'] ?? 0 );
	$post = mankai_app_website_editors_post( $editor, $id );
	if ( null === $post ) {
		return mankai_app_fail( 'not_found', __( 'This page was not found, or you cannot edit it.', 'mankai-crm' ) );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_website_editors_model( $editor, $post );
	if ( $now['version'] !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
	}
	$fields = mankai_app_form_post( is_array( $args['form'] ?? null ) ? $args['form'] : array(), $editor['fields'] );
	$saved  = mankai_app_website_editors_save( $editor, $id, $fields );
	if ( is_wp_error( $saved ) ) {
		return mankai_app_fail( 'forbidden' === $saved->get_error_code() ? 'forbidden' : 'server', $saved->get_error_message() );
	}
	clean_post_cache( $id );
	$model = mankai_app_website_editors_model( $editor, get_post( $id ) );
	return mankai_app_ok(
		$model,
		array(
			'editor'  => true,
			'version' => $model['version'],
			'may'     => array( 'save' => true ),
			'saved'   => true,
		)
	);
}

/**
 * `preview_state`: stores the form's unsaved values for the item's preview frame, as the editor's admin-ajax action
 * does (the same function), and writes nothing to the item.
 *
 * @param array<string,mixed> $args `route`, `id`, `form`.
 * @return array<string,mixed>
 */
function mankai_app_website_editors_op_preview_state( array $args ) {
	$editor = mankai_app_website_editors_route( $args );
	if ( null === $editor ) {
		return mankai_app_fail( 'not_found' );
	}
	$id = (int) ( $args['id'] ?? 0 );
	if ( null === mankai_app_website_editors_post( $editor, $id ) ) {
		return mankai_app_fail( 'not_found', __( 'This page was not found, or you cannot edit it.', 'mankai-crm' ) );
	}
	if ( ! mankai_website_builder_preview_capable( $id ) || ! get_current_user_id() ) {
		return mankai_app_fail( 'forbidden', __( 'You cannot preview this page.', 'mankai-crm' ) );
	}
	$fields = mankai_app_form_post( is_array( $args['form'] ?? null ) ? $args['form'] : array(), $editor['fields'] );
	mankai_website_builder_preview_store_state( $id, get_current_user_id(), $fields );
	return mankai_app_ok( array( 'saved' => true ) );
}

/**
 * Save the fields through the editor's own save function (the one its form handler calls).
 *
 * @param array<string,mixed> $editor The route table's entry.
 * @param int                 $id     Post ID.
 * @param array<string,mixed> $fields The form's fields, not slashed.
 * @return true|WP_Error
 */
function mankai_app_website_editors_save( array $editor, $id, array $fields ) {
	if ( 'blog' === $editor['kind'] ) {
		return mankai_website_save_blog_post( $id, $fields );
	}
	return 'portfolio' === $editor['kind'] ? mankai_website_save_portfolio( $id, $fields ) : mankai_website_save_offering( $id, $fields );
}
