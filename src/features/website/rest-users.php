<?php
/**
 * Which people WordPress's public REST users list may name.
 *
 * Anyone, logged in or not, can read /wp-json/wp/v2/users: it lists every user with a published
 * post in a post type that is in REST, with the login-derived slug. A client who writes a
 * testimonial used to become one of them (the testimonial was saved in their name), and that
 * published part of their email address. Three things keep clients out of it:
 *
 *  1. a testimonial is never saved in a client's name (the studio's owner is its author;
 *     the client stays in _mankai_client_user_id);
 *  2. the list leaves client accounts out for anyone who can't list users;
 *  3. so does a single user's route, for testimonials saved before this.
 *
 * Staff are not affected: they can list users, and the block editor's authors list only holds
 * people who can write posts.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_insert_post_data', 'mankai_website_testimonial_author_is_staff' );
add_filter( 'rest_user_query', 'mankai_website_rest_users_leave_out_clients' );
add_filter( 'rest_request_before_callbacks', 'mankai_website_rest_user_route_leaves_out_clients', 10, 3 );

/**
 * Role slugs of client accounts (the same list the Clients directory uses).
 *
 * @return string[]
 */
function mankai_website_rest_client_roles() {
	return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'mankai_portal_client_directory_roles', array( 'subscriber', 'customer', 'client' ) ) ) ) );
}

/**
 * A testimonial is saved in the name of someone who can write posts, never of the client it is about.
 *
 * @param array<string,mixed> $data Post data about to be saved.
 * @return array<string,mixed>
 */
function mankai_website_testimonial_author_is_staff( $data ) {
	if ( ! is_array( $data ) || 'mankai_testimonial' !== ( $data['post_type'] ?? '' ) ) {
		return $data;
	}
	$author = (int) ( $data['post_author'] ?? 0 );
	if ( $author > 0 && ! user_can( $author, 'edit_posts' ) && function_exists( 'mankai_contact_get_system_user_id' ) ) {
		$data['post_author'] = mankai_contact_get_system_user_id();
	}
	return $data;
}

/**
 * The users list leaves out client accounts unless the person may list users.
 *
 * @param array<string,mixed> $args WP_User_Query arguments built from the request.
 * @return array<string,mixed>
 */
function mankai_website_rest_users_leave_out_clients( $args ) {
	if ( ! is_array( $args ) || current_user_can( 'list_users' ) ) {
		return $args;
	}
	$args['role__not_in'] = array_values( array_unique( array_merge( (array) ( $args['role__not_in'] ?? array() ), mankai_website_rest_client_roles() ) ) );
	return $args;
}

/**
 * One user's route answers "not found" for a client account unless the person may list users or it is their own.
 *
 * @param mixed  $response Response so far (null before the route's own callback runs).
 * @param mixed  $handler  Route handler (unused).
 * @param object $request  The REST request.
 * @return mixed
 */
function mankai_website_rest_user_route_leaves_out_clients( $response, $handler, $request ) {
	if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || 'GET' !== $request->get_method() || current_user_can( 'list_users' ) ) {
		return $response;
	}
	if ( ! preg_match( '#^/wp/v2/users/(\d+)$#', (string) $request->get_route(), $match ) || get_current_user_id() === (int) $match[1] ) {
		return $response;
	}
	$user = get_userdata( (int) $match[1] );
	if ( $user && array_intersect( mankai_website_rest_client_roles(), (array) $user->roles ) ) {
		return new WP_Error( 'rest_user_invalid_id', __( 'Invalid user ID.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	return $response;
}
