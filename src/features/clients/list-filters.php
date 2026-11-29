<?php
/**
 * Clients' list filters: the hub's Type column (the shared column filter, src/shell/column-filter.php)
 * and the classic list's toolbar (?cp_ws_classic=1: the type pills, the search box and the Filters
 * popup holding the shared filter menu, src/shell/filter-menu.php). Both lists load their filters,
 * search, order and pages in place (src/shell/live-list.php); the classic list's stay on it.
 *
 * Loaded from users-page.php. The tag filter reads the client tags (tags.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/tags.php';

/**
 * The list's address with its type, tag, search and order, some of them changed, on the first page.
 *
 * @param array<string,mixed>  $list_data From mankai_clients_get_list_data().
 * @param array<string,string> $set       cp_type and cp_tag to set ('' for none).
 * @param string               $base      The list's URL; default the list data's base_url.
 * @return string
 */
function mankai_admin_portal_clients_list_url( array $list_data, array $set, $base = '' ) {
	$query = array_merge(
		array(
			'cp_type'   => (string) ( $list_data['type_filter'] ?? '' ),
			'cp_tag'    => (string) ( $list_data['tag_filter'] ?? '' ),
			'cp_search' => (string) ( $list_data['search_term'] ?? '' ),
		),
		$set,
		(array) ( $list_data['sort_preserve'] ?? array() )
	);
	$query = array_filter( array_map( 'strval', $query ), 'strlen' );
	return add_query_arg( array_map( 'rawurlencode', $query ), '' !== (string) $base ? (string) $base : (string) ( $list_data['base_url'] ?? '' ) );
}

/**
 * The list's address with its tag, search and order and a type ('' for everyone), on the first page.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @param string              $type      'client', 'lead' or ''.
 * @param string              $base      The list's URL; default the list data's base_url.
 * @return string
 */
function mankai_admin_portal_clients_list_type_url( array $list_data, $type, $base = '' ) {
	return mankai_admin_portal_clients_list_url( $list_data, array( 'cp_type' => (string) $type ), $base );
}

/**
 * The type and tag the list is narrowed to, as address arguments (those in force only).
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @return array<string,string>
 */
function mankai_admin_portal_clients_list_view_args( array $list_data ) {
	$args = array(
		'cp_type' => (string) ( $list_data['type_filter'] ?? '' ),
		'cp_tag'  => (string) ( $list_data['tag_filter'] ?? '' ),
	);
	return array_filter( $args, 'strlen' );
}

/**
 * The tag the list is narrowed to, from its address arguments (slashed, as read from $_GET), or ''.
 *
 * @param array<string,mixed> $get_args The address arguments.
 * @return string A clean tag.
 */
function mankai_admin_portal_clients_list_tag_arg( $get_args ) {
	$raw = is_array( $get_args ) && isset( $get_args['cp_tag'] ) && is_scalar( $get_args['cp_tag'] ) ? (string) $get_args['cp_tag'] : '';
	return '' === $raw ? '' : mankai_client_tag_clean( wp_unslash( $raw ) );
}

/**
 * The directory rows that have the tag the address asks for (everyone when it asks for none). A lead with no
 * account has no tags.
 *
 * @param array<int,array<string,mixed>> $classified Directory rows.
 * @param array<string,mixed>            $get_args   The address arguments.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_clients_list_in_tag( array $classified, $get_args ) {
	$tag = mankai_admin_portal_clients_list_tag_arg( $get_args );
	if ( '' === $tag ) {
		return $classified;
	}
	return array_filter(
		$classified,
		static function ( $item ) use ( $tag ) {
			$user = $item['user'] ?? null;
			return empty( $item['is_email_only_lead'] ) && is_object( $user ) && mankai_client_has_tag( (int) $user->ID, $tag );
		}
	);
}

/**
 * The list data with the tag the address asks for carried: `tag_filter`, and in the view's arguments and the Last
 * activity order link.
 *
 * @param array<string,mixed> $list_data The list data mankai_clients_get_list_data() built.
 * @param array<string,mixed> $get_args  The address arguments.
 * @return array<string,mixed>
 */
function mankai_admin_portal_clients_list_with_tag( array $list_data, $get_args ) {
	$tag                     = mankai_admin_portal_clients_list_tag_arg( $get_args );
	$list_data['tag_filter'] = $tag;
	if ( '' !== $tag ) {
		$list_data['list_profile_args']['cp_tag'] = $tag;
		$list_data['last_activity_sort_url']      = add_query_arg( 'cp_tag', rawurlencode( $tag ), (string) $list_data['last_activity_sort_url'] );
	}
	return $list_data;
}

/**
 * The studio's tags in use as a filter menu section, each with how many clients have it; picking the one in force
 * takes it off. No section when no client is tagged.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @param string              $base      The list's URL; default the list data's base_url.
 * @return array<string,mixed>|null
 */
function mankai_admin_portal_clients_list_tag_section( array $list_data, $base = '' ) {
	$current = mankai_client_tag_key( (string) ( $list_data['tag_filter'] ?? '' ) );
	$options = array();
	foreach ( mankai_client_tags_in_use() as $row ) {
		$on        = '' !== $current && mankai_client_tag_key( $row['tag'] ) === $current;
		$options[] = array(
			'label'  => $row['tag'],
			'count'  => (int) $row['count'],
			'active' => $on,
			'url'    => mankai_admin_portal_clients_list_url( $list_data, array( 'cp_tag' => $on ? '' : $row['tag'] ), $base ),
		);
	}
	if ( array() === $options ) {
		return null;
	}
	return array(
		'label'   => __( 'Tag', 'mankai-crm' ),
		'limit'   => 5,
		'options' => $options,
	);
}

/**
 * The Type column's filter: the Type choices and, below them, the tags in use. Its words name the type, else the
 * tag, in force; Clear takes both off.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @return array{display:string,active:bool,sections:array<int,array<string,mixed>>,clear_url:string}
 */
function mankai_admin_portal_clients_list_column_filter( array $list_data ) {
	$type    = (string) ( $list_data['type_filter'] ?? '' );
	$tag     = (string) ( $list_data['tag_filter'] ?? '' );
	$choices = mankai_admin_portal_clients_list_type_choices();
	$section = mankai_admin_portal_clients_list_type_section( $list_data );
	unset( $section['label'] ); // The column's menu is titled Type already.
	$tags = mankai_admin_portal_clients_list_tag_section( $list_data );
	return array(
		'display'   => $choices[ $type ] ?? ( '' !== $tag ? $tag : __( 'Type', 'mankai-crm' ) ),
		'active'    => isset( $choices[ $type ] ) || '' !== $tag,
		'sections'  => $tags ? array( $section, $tags ) : array( $section ),
		'clear_url' => mankai_admin_portal_clients_list_url(
			$list_data,
			array(
				'cp_type' => '',
				'cp_tag'  => '',
			)
		),
	);
}

/**
 * The Type choices as a filter menu section, each with how many of the searched people it holds.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @param string              $base      The list's URL; default the list data's base_url.
 * @return array<string,mixed>
 */
function mankai_admin_portal_clients_list_type_section( array $list_data, $base = '' ) {
	$counts  = (array) ( $list_data['type_counts'] ?? array() );
	$current = (string) ( $list_data['type_filter'] ?? '' );
	$by_key  = array(
		'client'  => 'Client',
		'lead'    => 'Lead',
		'inquiry' => 'Inquiry',
	);
	$options = array();
	foreach ( mankai_admin_portal_clients_list_type_choices() as $key => $label ) {
		$on        = $key === $current;
		$options[] = array(
			'label'  => $label,
			'count'  => (int) ( $counts[ $by_key[ $key ] ?? 'Lead' ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_admin_portal_clients_list_type_url( $list_data, $on ? '' : $key, $base ),
		);
	}
	return array(
		'label'   => __( 'Type', 'mankai-crm' ),
		'total'   => (int) ( $counts['Client'] ?? 0 ) + (int) ( $counts['Lead'] ?? 0 ),
		'limit'   => count( $options ),
		'options' => $options,
	);
}

/**
 * The people a list can be narrowed to. New inquiries are the people whose inquiry is still in the New
 * stage (new-inquiries.php): the rows the Overview's To do card counts under New inquiries.
 *
 * @return array<string,string> cp_type => label.
 */
function mankai_admin_portal_clients_list_type_choices() {
	return array(
		'client'  => __( 'Clients', 'mankai-crm' ),
		'lead'    => __( 'Leads', 'mankai-crm' ),
		'inquiry' => __( 'New inquiries', 'mankai-crm' ),
	);
}

/**
 * How many of these people each Type choice holds, keyed Client, Lead and Inquiry.
 *
 * @param array<int,array<string,mixed>> $classified Directory rows (mankai_admin_portal_classify_users()).
 * @return array<string,int>
 */
function mankai_admin_portal_clients_list_type_counts( array $classified ) {
	$counts            = array_count_values( array_column( $classified, 'type' ) );
	$counts['Inquiry'] = count( mankai_clients_filter_new_inquiries( $classified ) );
	return $counts;
}

/**
 * The directory rows a Type choice holds (everyone for no choice or one this list doesn't know).
 *
 * @param array<int,array<string,mixed>> $classified Directory rows.
 * @param string                         $type       'client', 'lead', 'inquiry' or ''.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_clients_list_in_type( array $classified, $type ) {
	if ( 'inquiry' === $type ) {
		return mankai_clients_filter_new_inquiries( $classified );
	}
	if ( ! in_array( $type, array( 'client', 'lead' ), true ) ) {
		return $classified;
	}
	$want = 'client' === $type ? 'Client' : 'Lead';
	return array_filter(
		$classified,
		static function ( $item ) use ( $want ) {
			return ( $item['type'] ?? '' ) === $want;
		}
	);
}

/**
 * The hub table's header cells: Type filters the list and Last activity orders it, both in place.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @return void
 */
function mankai_admin_portal_clients_hub_echo_table_head( array $list_data ) {
	$filter = mankai_admin_portal_column_filter_html(
		array(
			'key'   => 'cl-type',
			'label' => __( 'Type', 'mankai-crm' ),
		) + mankai_admin_portal_clients_list_column_filter( $list_data )
	);
	echo '<th scope="col" class="cp-cl-th cp-admin-col-client">' . esc_html__( 'Client', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-cl-th cp-admin-col-type">' . $filter . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_column_filter_html() returns escaped markup.
	echo '<th scope="col" class="cp-cl-th cp-admin-col-total">' . esc_html__( 'Revenue', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-cl-th cp-admin-col-last-activity" data-cp-live-links>';
	echo '<a href="' . esc_url( (string) ( $list_data['last_activity_sort_url'] ?? '' ) ) . '" class="crm-th-sort-link">';
	echo esc_html__( 'Last activity', 'mankai-crm' );
	if ( 'last_activity' === ( $list_data['users_sort'] ?? '' ) ) {
		echo '<span class="crm-th-sort-link__hint" aria-hidden="true">' . ( 'asc' === ( $list_data['users_order'] ?? '' ) ? ' ↑' : ' ↓' ) . '</span>';
	}
	echo '</a></th>';
	echo '<th scope="col" class="cp-cl-th cp-admin-col-status">' . esc_html__( 'Status', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-cl-th cp-admin-col-actions">' . esc_html__( 'Actions', 'mankai-crm' ) . '</th>';
}

/**
 * The hub's list when it has nobody to show. When the search or type leave nobody, it says so and
 * Clear filters (in place) goes back to everyone; otherwise there are no clients yet.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @return void
 */
function mankai_admin_portal_clients_hub_echo_empty( array $list_data ) {
	echo '<div class="crm-empty crm-empty--ap-list" role="status" data-cp-live-links>';
	if ( '' !== (string) ( $list_data['type_filter'] ?? '' ) . (string) ( $list_data['tag_filter'] ?? '' ) . (string) ( $list_data['search_term'] ?? '' ) ) {
		echo '<p class="crm-empty__title">' . esc_html__( 'No people match your filters', 'mankai-crm' ) . '</p>';
		echo '<p class="crm-empty__text">' . esc_html__( 'Try a different search or clear the filters.', 'mankai-crm' ) . '</p>';
		echo '<a href="' . esc_url( (string) ( $list_data['base_url'] ?? '' ) ) . '" class="crm-btn crm-btn--secondary crm-empty__cta">' . esc_html__( 'Clear filters', 'mankai-crm' ) . '</a>';
	} else {
		echo '<p class="crm-empty__title">' . esc_html__( 'No clients yet', 'mankai-crm' ) . '</p>';
		echo '<p class="crm-empty__text">' . esc_html__( 'Clients are the foundation of your CRM - every session, invoice, gallery, and payment belongs to one. Add your first client to unlock the rest.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
}

/**
 * The hub's pages; they load in place with the list.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @param int                 $paged     The page shown.
 * @param int                 $per_page  People per page.
 * @param int                 $total     People in the list.
 * @return void
 */
function mankai_admin_portal_clients_hub_echo_pages( array $list_data, $paged, $per_page, $total ) {
	if ( ! function_exists( 'mankai_ap_render_list_pagination_bar' ) ) {
		return;
	}
	$max_pages = max( 1, (int) ceil( $total / max( 1, $per_page ) ) );
	$page_urls = array();
	for ( $i = 1; $i <= $max_pages; $i++ ) {
		$page_urls[ $i ] = mankai_admin_portal_clients_hub_list_url( $list_data, $i );
	}
	echo '<div class="cp-cl-pages" data-cp-live-links>';
	mankai_ap_render_list_pagination_bar(
		array(
			'paged'            => $paged,
			'per_page'         => $per_page,
			'total_items'      => $total,
			'max_pages'        => $max_pages,
			'aria_label'       => __( 'Client list pagination', 'mankai-crm' ),
			'prev_label'       => __( 'Previous', 'mankai-crm' ),
			'next_label'       => __( 'Next', 'mankai-crm' ),
			'page_urls'        => $page_urls,
			'show_when_single' => true,
			'item_label'       => __( 'people', 'mankai-crm' ),
		)
	);
	echo '</div>';
}

/**
 * The classic list's toolbar (?cp_ws_classic=1): the type pills, the search box and the Filters popup
 * (the shared filter menu), all loading the list in place and staying on the classic list.
 *
 * @param array<string,mixed> $list_data From mankai_clients_get_list_data().
 * @return void
 */
function mankai_admin_portal_users_list_echo_table_toolbar( array $list_data ) {
	$base    = add_query_arg( 'cp_ws_classic', '1', (string) ( $list_data['base_url'] ?? '' ) );
	$current = (string) ( $list_data['type_filter'] ?? '' );
	$sort    = (array) ( $list_data['sort_preserve'] ?? array() );

	echo '<div class="cp-ap-list-toolbar">';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_live_region_attrs() returns an escaped attribute.
	echo '<div class="cp-ap-list-toolbar__scope" role="tablist" aria-label="' . esc_attr__( 'Client type', 'mankai-crm' ) . '" data-cp-live-links' . mankai_admin_portal_live_region_attrs( 'users-classic-scope' ) . '>';
	foreach ( array( '' => __( 'All', 'mankai-crm' ) ) + mankai_admin_portal_clients_list_type_choices() as $key => $label ) {
		$on = (string) $key === $current;
		echo '<a href="' . esc_url( mankai_admin_portal_clients_list_type_url( $list_data, (string) $key, $base ) ) . '" class="cp-ap-list-scope-pill' . ( $on ? ' is-active' : '' ) . '"' . ( $on ? ' aria-current="page"' : '' ) . ' role="tab">' . esc_html( $label ) . '</a>';
	}
	echo '</div>';

	echo '<div class="cp-ap-list-toolbar__actions" role="search">';
	mankai_portal_echo_get_form_open( $base, 'cp-admin-filter-search cp-ap-list-search-form cp-ap-list-search-form--joined cp-ap-list-toolbar__form', array( 'cp_type', 'cp_users_sort', 'cp_users_order', 'cp_search' ), '', '', mankai_admin_portal_live_form_attrs( 'users-classic-search' ) );
	foreach ( array_filter( array( 'cp_type' => $current ) + $sort, 'strlen' ) as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
	}
	echo '<input type="search" name="cp_search" value="' . esc_attr( (string) ( $list_data['search_term'] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Search by name or email', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Search by name or email…', 'mankai-crm' ) . '" class="cp-admin-filter-search__input" />';
	echo '<button type="submit" class="crm-btn crm-btn--secondary cp-ap-list-search-submit cp-ap-list-search-submit--icon" aria-label="' . esc_attr__( 'Search', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-search cp-ap-list-search-submit__icon" aria-hidden="true"></span>';
	echo '<span class="screen-reader-text">' . esc_html__( 'Search', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</form>';

	echo '<div class="cp-projects-shell-filters-wrap cp-users-shell-filters-wrap cp-ap-list-toolbar__filters">';
	$btn_cls = 'cp-projects-content-search__filters-btn' . ( '' !== $current ? ' cp-projects-shell-filters-btn--active cp-users-shell-filters-btn--active' : '' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_live_sync_attrs() returns an escaped attribute.
	echo '<button type="button" class="' . esc_attr( $btn_cls ) . '" id="cp-users-shell-filters-toggle" aria-expanded="false" aria-controls="cp-users-shell-filters-panel" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Filter clients', 'mankai-crm' ) . '" title="' . esc_attr__( 'Filters', 'mankai-crm' ) . '"' . mankai_admin_portal_live_sync_attrs( 'users-classic-filters-btn' ) . '>';
	echo '<span class="dashicons dashicons-filter" aria-hidden="true"></span></button>';
	if ( function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_start' ) ) {
		mankai_admin_portal_echo_shell_filters_dialog_start( 'cp-users-shell-filters-panel', 'cp-users-shell-filters-title', __( 'Client filters', 'mankai-crm' ) );
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_filter_menu_html() returns escaped markup.
	echo mankai_admin_portal_filter_menu_html(
		array( mankai_admin_portal_clients_list_type_section( $list_data, $base ) ),
		array(
			'clear_url' => mankai_admin_portal_clients_list_type_url( $list_data, '', $base ),
			'active'    => '' !== $current,
			'region'    => 'users-classic-filters',
		)
	);
	if ( function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_end' ) ) {
		mankai_admin_portal_echo_shell_filters_dialog_end();
	}
	echo '</div></div></div>';
}
