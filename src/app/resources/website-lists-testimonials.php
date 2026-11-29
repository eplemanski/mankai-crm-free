<?php
/**
 * The Testimonials kind of the `website-lists` resource: the testimonials table (mankai_website_render_testimonials_page()
 * and its pieces in src/features/website/), its side panel and Delete from select mode.
 *
 * - `list`: the rows as the page prints them (mankai_website_testimonial_row_parts()), the pending banner's parts
 *   (mankai_website_testimonial_pending_banner_parts()), the Status and Rating column filters' arguments
 *   (mankai_website_tm_column_filters()) and the select bar's data.
 * - `pane`: the side panel's form as data (mankai_website_testimonial_panel_data(), the values and defaults the PHP
 *   form prints from), with the checks the panel's admin-ajax handler makes.
 * - `save`: mankai_website_save_testimonial(), the function that handler calls, at the version the panel showed.
 *   Approving is a status change in the same form (Pending review to Published): there is no other approve action.
 *   Publishing a portal testimonial can issue its reward (a gift card and its email, once: the
 *   transition_post_status hook and the grant record).
 * - `trash`: Delete from select mode, through mankai_website_bulk_trash(), as the select bar's handler does.
 *
 * Read from website-lists.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';

/**
 * The address's filters the list reads: the card lists' and the Rating column's.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,string> The address arguments the list reads.
 */
function mankai_app_website_testimonials_query( array $args ) {
	$query = mankai_app_website_cards_query( $args );
	if ( ! empty( $args['cp_filter_rating'] ) ) {
		$query['cp_filter_rating'] = (string) (int) $args['cp_filter_rating'];
	}
	return $query;
}

/**
 * A testimonial's version: what the panel's form shows of it, so a change made elsewhere is a conflict.
 *
 * @param WP_Post $post The testimonial.
 * @return string
 */
function mankai_app_website_testimonial_version( WP_Post $post ) {
	$keys = array( '_mankai_client_name', '_mankai_subtitle', '_mankai_source', '_mankai_rating', '_mankai_featured', '_mankai_quote_text', '_mankai_client_photo' );
	$meta = array();
	foreach ( $keys as $key ) {
		$meta[] = get_post_meta( (int) $post->ID, $key, true );
	}
	return mankai_app_version_of( array( (int) $post->ID, (string) $post->post_title, (string) $post->post_status, (string) $post->post_modified_gmt, $meta ) );
}

/**
 * One row.
 *
 * @param WP_Post $post The testimonial.
 * @return array<string,mixed>
 */
function mankai_app_shape_website_testimonial( WP_Post $post ) {
	$r = mankai_website_testimonial_row_parts( $post );
	return array(
		'id'           => (int) $post->ID,
		'version'      => mankai_app_website_testimonial_version( $post ),
		'name'         => mankai_app_website_shown( $r['name'] ),
		'subtitle'     => mankai_app_website_shown( $r['subtitle'] ),
		'initials'     => mankai_app_website_shown( $r['initials'] ),
		'photo'        => mankai_app_url( $r['photo'] ),
		'status'       => mankai_website_post_status_pill_parts( $r['status'] ),
		'rating'       => array(
			'stars' => $r['stars'],
			'label' => mankai_website_testimonial_rating_label( $r['rating'] ),
		),
		'quote'        => mankai_app_website_shown( $r['quote'] ),
		'updated'      => mankai_app_website_shown( $r['modified'] ? $r['modified'] : '-' ),
		'select_label' => mankai_admin_portal_list_select_check_label( $r['name'] ),
	);
}

/**
 * The testimonials list as it is now.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  The operation's arguments (the address's filters).
 * @return array<string,mixed>
 */
function mankai_app_website_testimonials_answer( array $route, array $args ) {
	$a        = mankai_website_card_list_route_args( $route['route'] );
	$list_ctx = mankai_website_cpt_list_prepare_ctx( $a['ctx'] + array( 'query' => mankai_app_website_testimonials_query( $args ) ) );
	$posts    = mankai_website_cpt_list_query_posts( $a['post_type'], $list_ctx['state'] );
	$rows     = array();
	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post ) {
			$rows[] = mankai_app_shape_website_testimonial( $post );
		}
	}
	return mankai_app_ok( $rows, mankai_app_website_testimonials_meta( $a, $list_ctx, $posts ) );
}

/**
 * What the page draws around the rows.
 *
 * @param array<string,mixed> $a        The list's settings (mankai_website_card_list_route_args()).
 * @param array<string,mixed> $list_ctx The list's context.
 * @param array<int,WP_Post>  $posts    The listed posts.
 * @return array<string,mixed>
 */
function mankai_app_website_testimonials_meta( array $a, array $list_ctx, array $posts ) {
	$state   = $list_ctx['state'];
	$carry   = array_diff_key( mankai_website_cpt_list_context_query( $state ), array( 'cp_search' => 1 ) );
	$filters = mankai_website_tm_column_filters( $list_ctx );
	$banner  = mankai_website_testimonial_pending_banner_parts();
	$pto     = get_post_type_object( 'mankai_testimonial' );
	return array(
		'kind'         => 'testimonials',
		'hub'          => $a['hub'],
		'id_base'      => $list_ctx['id_base'],
		'wrap_classes' => (string) preg_replace( '/^wrap /', '', mankai_website_card_grid_wrap_classes( $a['hub'], true, true, true ) ),
		'search'       => array(
			'action'      => mankai_app_url( $list_ctx['base_url'] ),
			'carry'       => array_map( 'strval', $carry ),
			'value'       => (string) $state['search'],
			'placeholder' => $list_ctx['search_placeholder'],
			'aria'        => $list_ctx['search_aria'],
		),
		'filters'      => array( 'active' => ! empty( $state['filters_active'] ) ),
		'columns'      => array(
			'status' => mankai_app_shape_column_filter_args( $filters['status'] ),
			'rating' => mankai_app_shape_column_filter_args( $filters['rating'] ),
		),
		'banner'       => $banner ? array_merge( $banner, array( 'link_url' => mankai_app_url( $banner['link_url'] ) ) ) : null,
		'more'         => mankai_app_website_testimonials_more(),
		'add'          => array( 'label' => $a['add_label'] ),
		'has_items'    => (bool) $posts,
		'select'       => array( 'data' => mankai_admin_portal_list_select_bar_data( mankai_website_list_select_bar_args( $a['post_type'], $list_ctx['id_base'], 'cp-website-testimonials-table' ) ) ),
		'panel'        => array(
			'guard' => mankai_portal_unsaved_guard_attr_map(
				array(
					'exit'       => '.mk-tm-panel-cancel',
					'backdrop'   => '#mk-tm-panel-backdrop',
					'esc'        => true,
					'compare'    => true,
					'save_event' => true,
				)
			),
		),
		'may'          => array( 'create' => (bool) ( $pto && current_user_can( $pto->cap->create_posts ) ) ),
		'flag'         => '',
		'flags'        => array(),
	);
}

/**
 * The bar's Incentives pill (mankai_website_testimonials_echo_shell_tools()): a single More link, or none.
 *
 * @return array<int,array{url:string,label:string,icon:string}>
 */
function mankai_app_website_testimonials_more() {
	$url = function_exists( 'mankai_website_testimonial_incentives_url' ) ? (string) mankai_website_testimonial_incentives_url() : '';
	return '' === $url ? array() : array(
		array(
			'url'   => mankai_app_url( $url ),
			'label' => __( 'Incentives', 'mankai-crm' ),
			'icon'  => 'award',
		),
	);
}

/**
 * `pane`: the side panel's form for a testimonial (id 0 for a new one), with the checks the panel's admin-ajax
 * handler makes (edit_post on the record, create_posts for a new one).
 *
 * @param array<string,mixed> $args `id`.
 * @return array<string,mixed> { id, title, form } with meta.record { id, version }, or a refusal.
 */
function mankai_app_website_testimonials_pane( array $args ) {
	$id   = (int) ( $args['id'] ?? 0 );
	$post = null;
	if ( $id > 0 ) {
		$post = get_post( $id );
		if ( ! $post || 'mankai_testimonial' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return mankai_app_fail( 'not_found', __( 'Testimonial not found.', 'mankai-crm' ) );
		}
	} else {
		$pto = get_post_type_object( 'mankai_testimonial' );
		if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
			return mankai_app_fail( 'forbidden', __( 'You cannot create testimonials.', 'mankai-crm' ) );
		}
	}
	return mankai_app_ok(
		array(
			'id'    => $id,
			'title' => mankai_website_testimonial_panel_title( $post ),
			'form'  => mankai_app_website_testimonial_form( $post ),
		),
		array(
			'record' => array(
				'id'      => $id,
				'version' => $post ? mankai_app_website_testimonial_version( $post ) : '',
			),
		)
	);
}

/**
 * The panel's form as data: mankai_website_testimonial_panel_data() with the client photo's address made absolute.
 *
 * @param WP_Post|null $post The testimonial, or null for a new one.
 * @return array<string,mixed>
 */
function mankai_app_website_testimonial_form( $post ) {
	$d                 = mankai_website_testimonial_panel_data( $post );
	$d['photo']['url'] = mankai_app_url( $d['photo']['url'] );
	return $d;
}

/**
 * `save`: a new testimonial (no id) or a changed one, at the version the panel showed, through the function the
 * panel's admin-ajax save calls. The answer is the list as it now is, with the saved record's id and version.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  `id`, `version`, the panel's fields, and the address's filters.
 * @return array<string,mixed>
 */
function mankai_app_website_testimonials_save( array $route, array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( $id > 0 ) {
		$post = get_post( $id );
		if ( ! $post || 'mankai_testimonial' !== $post->post_type ) {
			return mankai_app_fail( 'not_found' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return mankai_app_fail( 'forbidden', __( 'You cannot edit this testimonial.', 'mankai-crm' ) );
		}
		if ( '' === (string) ( $args['version'] ?? '' ) ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( mankai_app_website_testimonial_version( $post ) !== (string) $args['version'] ) {
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_website_testimonial( $post ) ) );
		}
	}
	$saved = mankai_website_save_testimonial( mankai_app_website_testimonials_input( $id, $args ) );
	if ( ! $saved['ok'] ) {
		return mankai_app_fail( 'forbidden' === $saved['code'] ? 'forbidden' : 'server', $saved['message'] );
	}
	$list = mankai_app_website_testimonials_answer( $route, $args );
	if ( ! mankai_app_is_fail( $list ) ) {
		$list['meta']['record'] = array(
			'id'      => $saved['id'],
			'version' => mankai_app_website_testimonial_version( get_post( $saved['id'] ) ),
		);
	}
	return $list;
}

/**
 * The panel's fields from a save's arguments: what the panel's admin-ajax save reads from its form, unslashed.
 *
 * @param int                 $id   The testimonial (0 for a new one).
 * @param array<string,mixed> $args The `save` operation's arguments.
 * @return array<string,string>
 */
function mankai_app_website_testimonials_input( $id, array $args ) {
	$in = array( 'post_id' => (string) $id );
	foreach ( mankai_app_website_testimonials_fields() as $arg => $field ) {
		if ( array_key_exists( $arg, $args ) ) {
			$in[ $field ] = is_bool( $args[ $arg ] ) ? ( $args[ $arg ] ? '1' : '' ) : (string) $args[ $arg ];
		}
	}
	return $in;
}

/**
 * The save's arguments and the panel's field each stands for.
 *
 * @return array<string,string> Argument => field name.
 */
function mankai_app_website_testimonials_fields() {
	return array(
		'title'       => 'post_title',
		'status'      => 'post_status',
		'client_name' => '_mankai_client_name',
		'subtitle'    => '_mankai_subtitle',
		'source'      => '_mankai_source',
		'rating'      => '_mankai_rating',
		'featured'    => '_mankai_featured',
		'quote'       => '_mankai_quote_text',
		'photo'       => '_mankai_client_photo',
	);
}

/**
 * Delete from select mode: the picked testimonials go to the trash through the select bar handler's own function,
 * and the answer is the list as it now is, with what the toast says.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  `ids`, and the address's filters.
 * @return array<string,mixed>
 */
function mankai_app_website_testimonials_trash( array $route, array $args ) {
	$ids = array_values( array_filter( array_map( 'absint', (array) ( $args['ids'] ?? array() ) ) ) );
	if ( ! $ids ) {
		return mankai_app_fail( 'invalid', '', array( 'ids' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	$done = mankai_website_bulk_trash( 'mankai_testimonial', array_slice( $ids, 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX ) );
	$list = mankai_app_website_testimonials_answer( $route, $args );
	if ( mankai_app_is_fail( $list ) ) {
		return $list;
	}
	$list['meta']['trashed'] = mankai_app_website_cards_trashed_note( 'mankai_testimonial', $done );
	return $list;
}

/**
 * The Testimonials list's own words (the table, the side panel and the states without rows), as the page prints
 * them, with the card lists' (the bar, select mode, no matches).
 *
 * @return array<string,string|string[]>
 */
function mankai_app_website_testimonials_words() {
	return array(
		'col_author'    => __( 'Author', 'mankai-crm' ),
		'col_quote'     => _x( 'Quote', 'testimonial: the quote text', 'mankai-crm' ),
		'col_updated'   => __( 'Updated', 'mankai-crm' ),
		'col_actions'   => __( 'Actions', 'mankai-crm' ),
		'edit'          => __( 'Edit', 'mankai-crm' ),
		'panel_title'   => __( 'Testimonial', 'mankai-crm' ),
		'panel_new'     => __( 'New testimonial', 'mankai-crm' ),
		'panel_edit'    => __( 'Edit testimonial', 'mankai-crm' ),
		'loading'       => __( 'Loading…', 'mankai-crm' ),
		'network'       => __( 'Network error. Please try again.', 'mankai-crm' ),
		'photo_title'   => __( 'Select client photo', 'mankai-crm' ),
		'photo_use'     => __( 'Use photo', 'mankai-crm' ),
		'saving'        => __( 'Saving…', 'mankai-crm' ),
		'save_failed'   => __( 'Could not save.', 'mankai-crm' ),
		'save_changes'  => __( 'Save changes', 'mankai-crm' ),
		'error'         => __( 'Error', 'mankai-crm' ),
		'load_failed_p' => __( 'Could not load form.', 'mankai-crm' ),
	) + mankai_app_website_testimonials_form_words();
}

/**
 * The side panel form's words: its labels, placeholders and buttons, as the PHP form prints them.
 *
 * @return array<string,string>
 */
function mankai_app_website_testimonials_form_words() {
	return array(
		'f_photo'          => __( 'Select client photo', 'mankai-crm' ),
		'f_photo_add'      => __( 'Add client photo', 'mankai-crm' ),
		'f_photo_change'   => __( 'Change photo', 'mankai-crm' ),
		'f_photo_remove'   => __( 'Remove client photo', 'mankai-crm' ),
		'f_photo_remove_b' => __( 'Remove', 'mankai-crm' ),
		'f_title'          => __( 'Title', 'mankai-crm' ),
		'f_title_ph'       => __( 'Internal name', 'mankai-crm' ),
		'f_status'         => __( 'Status', 'mankai-crm' ),
		'f_client'         => __( 'Client name', 'mankai-crm' ),
		'f_client_ph'      => __( 'As shown on the site', 'mankai-crm' ),
		'f_subtitle'       => __( 'Subtitle', 'mankai-crm' ),
		'f_subtitle_ph'    => __( 'e.g. Photographer, 2024', 'mankai-crm' ),
		'f_quote'          => _x( 'Quote', 'testimonial: the quote text', 'mankai-crm' ),
		'f_quote_ph'       => __( 'The testimonial quote…', 'mankai-crm' ),
		'f_quote_grip'     => __( 'Resize quote field', 'mankai-crm' ),
		'f_source'         => __( 'Source', 'mankai-crm' ),
		'f_rating'         => __( 'Rating', 'mankai-crm' ),
		'f_featured'       => __( 'Featured testimonial', 'mankai-crm' ),
		'f_featured_hint'  => __( 'Show in featured sections on the site.', 'mankai-crm' ),
		'f_cancel'         => __( 'Cancel', 'mankai-crm' ),
		'f_create'         => __( 'Create testimonial', 'mankai-crm' ),
		'f_save'           => __( 'Save changes', 'mankai-crm' ),
	);
}
