<?php
/**
 * The website card lists (Blog posts, Portfolio, Session groups): the status tabs above the
 * cards (the shared list tabs, src/shell/list-tabs.php), one card, and the filters panel's
 * category options. mankai_website_render_post_type_card_grid() (editor-chrome.php) lays the list
 * out; the list helpers it uses (filter state, query, search) live there too.
 *
 * Every card is printed, so the tabs switch in place (assets/js/list-tabs.js) and keep
 * ?cp_filter_status= in the address; a link with it opens the same tab. The query, the search
 * form, the category links and the cards' Edit links all start from All.
 *
 * Loaded from editor-chrome.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/card-list-routes.php';

/**
 * Each post status's pill colour (a status-pill variant), shared by the cards' pills and the tabs.
 *
 * @return array<string,string> Status => tone.
 */
function mankai_website_post_status_tones() {
	return array(
		'publish' => 'success',
		'draft'   => 'neutral',
		'pending' => 'warning',
		'private' => 'accent',
		'future'  => 'info',
		'trash'   => 'neutral',
	);
}

/**
 * The status tabs, in workflow order, each count in its status pill's colour.
 *
 * @return array<string,array{label:string,tone:string}> Status => label and tone.
 */
function mankai_website_cpt_list_status_tabs() {
	$tones = mankai_website_post_status_tones();
	$tabs  = array(
		'draft'   => __( 'Drafts', 'mankai-crm' ),
		'pending' => __( 'Pending', 'mankai-crm' ),
		'future'  => __( 'Scheduled', 'mankai-crm' ),
		'publish' => __( 'Published', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
	);
	foreach ( $tabs as $status => $label ) {
		$tabs[ $status ] = array(
			'label' => $label,
			'tone'  => $tones[ $status ],
		);
	}
	return $tabs;
}

/**
 * The card lists that group their cards by status tabs, keyed by list id (the route): what the
 * row is for screen readers and the line a tab with no cards shows. Testimonials is a table and
 * keeps its Status column filter.
 *
 * @return array<string,array{label:string,empty:string}>
 */
function mankai_website_cpt_list_status_tab_lists() {
	return array(
		'website-blog'              => array(
			'label' => __( 'Blog posts by status', 'mankai-crm' ),
			'empty' => __( 'No blog posts with this status.', 'mankai-crm' ),
		),
		'website-public-galleries'  => array(
			'label' => __( 'Portfolio posts by status', 'mankai-crm' ),
			'empty' => __( 'No portfolio posts with this status.', 'mankai-crm' ),
		),
		'website-session-offerings' => array(
			'label' => __( 'Session groups by status', 'mankai-crm' ),
			'empty' => __( 'No session groups with this status.', 'mankai-crm' ),
		),
	);
}

/**
 * Take the chosen status out of a card list's filter state: it becomes the chosen tab, and the
 * query, the search form, the category links and the Edit links go on without it.
 *
 * @param array<string,mixed> $ctx From mankai_website_cpt_list_prepare_ctx().
 * @return array<string,mixed> The context, with status_tab set ('' for All) on a tabbed list.
 */
function mankai_website_cpt_list_with_status_tabs( array $ctx ) {
	if ( ! isset( mankai_website_cpt_list_status_tab_lists()[ (string) ( $ctx['id_base'] ?? '' ) ] ) ) {
		return $ctx;
	}
	$state = isset( $ctx['state'] ) && is_array( $ctx['state'] ) ? $ctx['state'] : array();
	$tab   = (string) ( $state['filter_status'] ?? '' );

	$ctx['status_tab']       = isset( mankai_website_cpt_list_status_tabs()[ $tab ] ) ? $tab : '';
	$state['filter_status']  = '';
	$state['filters_active'] = ( '' !== (string) ( $state['search'] ?? '' ) || ! empty( $state['filter_category'] ) || ! empty( $state['filter_rating'] ) || ! empty( $state['sort'] ) );
	$ctx['state']            = $state;
	return $ctx;
}

/**
 * How many of the listed posts each status tab holds.
 *
 * @param array<int,\WP_Post|object> $posts The list's posts.
 * @return array<string,int> Status => count, for statuses that have a tab.
 */
function mankai_website_cpt_list_status_counts( array $posts ) {
	$tabs   = mankai_website_cpt_list_status_tabs();
	$counts = array();
	foreach ( $posts as $post ) {
		$status = is_object( $post ) && isset( $post->post_status ) ? (string) $post->post_status : '';
		if ( isset( $tabs[ $status ] ) ) {
			$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
		}
	}
	return $counts;
}

/**
 * A tabbed card list's status tabs, as the list prints them above its grid (and the browser-drawn list draws them,
 * src/app/resources/website-lists-cards.php): the tabs, their counts over the listed posts, the tabs' arguments
 * (mankai_admin_portal_list_tabs_html()), how many cards the chosen tab shows, and the "nothing here" line.
 *
 * @param array<int,\WP_Post|object> $posts The list's posts.
 * @param array<string,mixed>        $ctx   From mankai_website_cpt_list_prepare_ctx().
 * @return array{tabs:array,counts:array<string,int>,args:array<string,string>,shown:int,empty:string}|null Null when the list has no tabs.
 */
function mankai_website_cpt_list_tabs_spec( array $posts, array $ctx ) {
	$list = mankai_website_cpt_list_status_tab_lists()[ (string) ( $ctx['id_base'] ?? '' ) ] ?? null;
	if ( null === $list || ! isset( $ctx['status_tab'] ) ) {
		return null;
	}
	$active = (string) $ctx['status_tab'];
	$counts = mankai_website_cpt_list_status_counts( $posts );
	$grid   = 'cp-' . $ctx['id_base'] . '-grid';
	// The tabs keep the search and the category; their state has no status left.
	$keep = array_map( 'rawurlencode', array_map( 'strval', mankai_website_cpt_list_context_query( $ctx['state'] ) ) );
	return array(
		'tabs'   => mankai_website_cpt_list_status_tabs(),
		'counts' => $counts,
		'args'   => array(
			'param'    => 'cp_filter_status',
			'active'   => $active,
			'base_url' => add_query_arg( $keep, (string) ( $ctx['base_url'] ?? '' ) ),
			'target'   => $grid,
			'empty'    => $grid . '-empty',
			'label'    => $list['label'],
		),
		'shown'  => '' === $active ? count( $posts ) : (int) ( $counts[ $active ] ?? 0 ),
		'empty'  => $list['empty'],
	);
}

/**
 * Load the card cover fallback script as an enqueued script (for the browser-drawn card lists, which name it in
 * their scripts; the PHP list prints the same file inline before its body). It is document-delegated: a cover that
 * fails to load later still becomes the neutral tile.
 *
 * @return void
 */
function mankai_website_card_media_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/website-card-media.js';
	wp_enqueue_script( 'mankai-website-card-media', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}

/**
 * Archives and Categories for a list hub's More menu (their screens used to be nested under the
 * list's nav item; this is the way in now).
 *
 * @param string $archives_route   Route of the archives screen.
 * @param string $categories_route Route of the categories screen.
 * @return array<int,array{url:string,label:string,icon:string}> Empty without the staff portal.
 */
function mankai_website_cpt_list_shell_sub_links( $archives_route, $categories_route ) {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return array();
	}
	$rows  = array(
		array( (string) $archives_route, __( 'Archives', 'mankai-crm' ), 'archive' ),
		array( (string) $categories_route, __( 'Categories', 'mankai-crm' ), 'categories' ),
	);
	$links = array();
	foreach ( $rows as list( $route, $label, $icon ) ) {
		$url = '' !== $route ? (string) mankai_admin_portal_url( $route ) : '';
		if ( '' !== $url ) {
			$links[] = array(
				'url'   => $url,
				'label' => $label,
				'icon'  => $icon,
			);
		}
	}
	return $links;
}

/**
 * A card's excerpt and its updated (or scheduled) line, shared with the browser-drawn card lists.
 *
 * @param \WP_Post            $post The post.
 * @param array<string,mixed> $c    What the card shows (status, hub, modified).
 * @return array{excerpt:string,meta:string}
 */
function mankai_website_cpt_list_card_words( WP_Post $post, array $c ) {
	$meta_line = ( 'future' === (string) $c['status'] && 'blog' === $c['hub'] ) ? mankai_website_blog_scheduled_at_label( $post ) : '';
	if ( '' === $meta_line && $c['modified'] ) {
		/* translators: %s: date */
		$meta_line = sprintf( __( 'Updated %s', 'mankai-crm' ), $c['modified'] );
	}
	return array(
		'excerpt' => wp_strip_all_tags( (string) get_the_excerpt( $post ) ),
		'meta'    => (string) $meta_line,
	);
}

/**
 * What a card shows of its post (the grid works it out once per post): its addresses, cover, status and last edit.
 *
 * @param \WP_Post            $post         The post.
 * @param string              $portal_route The list's route (its editor's address).
 * @param array<string,mixed> $list_query   The active filters, kept on the editor's address.
 * @return array{edit:string,view:string,thumb:string,status:string,status_lbl:string,modified:string}
 */
function mankai_website_cpt_list_card_view( WP_Post $post, $portal_route, array $list_query ) {
	$pid    = (int) $post->ID;
	$status = get_post_status( $post );
	return array(
		'edit'       => mankai_admin_portal_url( $portal_route, array_merge( array( 'mk_post' => $pid ), $list_query ) ),
		'view'       => (string) get_permalink( $pid ),
		'thumb'      => (string) get_the_post_thumbnail_url( $pid, 'medium_large' ),
		'status'     => (string) $status,
		'status_lbl' => $status ? ucfirst( (string) $status ) : '',
		'modified'   => (string) get_the_modified_date( '', $post ),
	);
}

/**
 * A post status pill's parts: its tone, whether it is solid, and its word (mankai_website_post_status_pill_html()).
 *
 * @param string $status Post status slug.
 * @return array{key:string,tone:string,solid:bool,label:string}
 */
function mankai_website_post_status_pill_parts( $status ) {
	$status = sanitize_key( (string) $status );
	$labels = array(
		'publish' => __( 'Published', 'mankai-crm' ),
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'pending' => __( 'Pending review', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
		'future'  => __( 'Scheduled', 'mankai-crm' ),
	);
	/* V2 solid variants: solid fill + white text; the list tabs use the same colours. */
	$map = mankai_website_post_status_tones();
	$mod = isset( $map[ $status ] ) ? $map[ $status ] : 'neutral';
	return array(
		'key'   => $status,
		'tone'  => $mod,
		'solid' => 'accent' !== $mod,
		'label' => isset( $labels[ $status ] ) ? $labels[ $status ] : ( $status ? ucfirst( $status ) : '' ),
	);
}

/**
 * How many posts of a list's type sit in each category, over the posts the list can show (the
 * statuses and the 200 most recently edited that mankai_website_cpt_list_query_posts() reads), for
 * the filters panel. Like the tabs' counts, the search doesn't narrow them.
 *
 * @param string $post_type Post type.
 * @param string $taxonomy  Category taxonomy.
 * @return array<int,int> Term id => count; 0 => every post.
 */
function mankai_website_cpt_list_category_counts( $post_type, $taxonomy ) {
	$ids    = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the same cap as the list's own query.
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$counts = array( 0 => count( $ids ) );
	$rows   = $ids ? wp_get_object_terms( $ids, $taxonomy, array( 'fields' => 'all_with_object_id' ) ) : array();
	if ( is_wp_error( $rows ) ) {
		return $counts;
	}
	foreach ( $rows as $row ) {
		$counts[ (int) $row->term_id ] = ( $counts[ (int) $row->term_id ] ?? 0 ) + 1;
	}
	return $counts;
}

/**
 * The filters panel's sections and arguments (mankai_admin_portal_filter_menu_html()), shared with the
 * browser-drawn card lists.
 *
 * @param array<string,mixed> $ctx From mankai_website_cpt_list_prepare_ctx().
 * @return array{sections:array<int,array<string,mixed>>,args:array<string,mixed>}
 */
function mankai_website_cpt_list_filter_menu_spec( array $ctx ) {
	$taxonomy  = (string) ( $ctx['taxonomy'] ?? '' );
	$state     = isset( $ctx['state'] ) && is_array( $ctx['state'] ) ? $ctx['state'] : array();
	$category  = (int) ( $state['filter_category'] ?? 0 );
	$sort      = (string) ( $state['sort'] ?? '' );
	$base      = (string) ( $ctx['base_url'] ?? '' );
	$url       = static fn( array $change ) => add_query_arg( array_map( 'rawurlencode', array_map( 'strval', array_filter( array_merge( mankai_website_cpt_list_context_query( $state ), $change ) ) ) ), $base );
	$post_type = (string) array_search( (string) ( $ctx['id_base'] ?? '' ), mankai_website_cpt_routes(), true );
	$terms     = ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) ) ? get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	) : array();
	$counts    = ( '' !== $post_type && ! is_wp_error( $terms ) && $terms ) ? mankai_website_cpt_list_category_counts( $post_type, $taxonomy ) : array();

	$categories = array();
	foreach ( is_wp_error( $terms ) ? array() : (array) $terms as $term ) {
		$on           = ( $category === (int) $term->term_id );
		$categories[] = array(
			'label'  => $term->name,
			'count'  => (int) ( $counts[ (int) $term->term_id ] ?? 0 ),
			'active' => $on,
			'url'    => $url( array( 'cp_filter_category' => $on ? '' : (int) $term->term_id ) ),
		);
	}
	// The most-used categories first: the menu shows three before "Show N more".
	usort(
		$categories,
		static function ( $a, $b ) {
			$by_count = $b['count'] <=> $a['count'];
			return 0 !== $by_count ? $by_count : strnatcasecmp( $a['label'], $b['label'] );
		}
	);
	$orders = array();
	foreach ( mankai_website_cpt_list_orders() as $key => $order ) {
		$orders[] = array(
			'label'  => $order['label'],
			'count'  => null,
			'active' => $sort === (string) $key,
			'url'    => $url( array( 'cp_sort' => (string) $key ) ),
		);
	}

	return array(
		'sections' => array(
			array(
				'label'   => (string) ( $ctx['category_section'] ?? __( 'Category', 'mankai-crm' ) ),
				'total'   => (int) ( $counts[0] ?? 0 ),
				'options' => $categories,
			),
			array(
				'label'   => _x( 'Order', 'sort order', 'mankai-crm' ),
				'layout'  => 'pills',
				'options' => $orders,
			),
		),
		'args'     => array(
			'clear_url' => $url(
				array(
					'cp_filter_category' => '',
					'cp_sort'            => '',
				)
			),
			'active'    => $category > 0 || '' !== $sort,
			'region'    => 'website-filters',
		),
	);
}
