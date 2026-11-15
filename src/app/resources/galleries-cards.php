<?php
/**
 * The shapes of the `galleries` resource (galleries.php): a card, what the list draws around the cards (the bar's
 * search and filters, the stage tabs, Select's bar, the empty states), the New gallery dialog, and the screen's words.
 * Each is built from the data the PHP page prints from (src/features/galleries/), never from its markup.
 *
 * Loaded from galleries.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cards, in list order.
 *
 * @param array<int,array<string,mixed>> $items From mankai_portal_galleries_list_with_stages().
 * @return array<int,array<string,mixed>>
 */
function mankai_app_galleries_cards( array $items ) {
	$st_map = mankai_portal_galleries_list_session_type_map();
	$cards  = array();
	foreach ( $items as $item ) {
		$cards[] = mankai_app_shape_gallery_card( mankai_portal_galleries_list_card_row( $item, $st_map ) );
	}
	return $cards;
}

/**
 * One card (mankai_portal_galleries_list_echo_card()). `cover` is exactly the address, srcset and sizes the PHP card
 * prints (a private-media address PHP signs); `badges` are what add-ons answer through the
 * `mankai_app_gallery_card_badges` filter, each drawn as the card's badge line.
 *
 * @param array<string,mixed> $r From mankai_portal_galleries_list_card_row().
 * @return array<string,mixed>
 */
function mankai_app_shape_gallery_card( array $r ) {
	$stage           = (array) $r['gstage'];
	$src             = (string) $r['gcover_src'];
	$set             = '' !== $src ? mankai_portal_galleries_list_cover_srcset( $src ) : null;
	$pill            = empty( $stage['pill'] ) ? null : array(
		'tone'  => sanitize_html_class( (string) $stage['pill']['tone'] ),
		'text'  => (string) $stage['pill']['label'],
		'title' => (string) ( $stage['short'] ?? '' ),
	);
	$card            = array(
		'id'     => (int) $r['gid'],
		'tab'    => (string) $stage['group'],
		'url'    => mankai_app_url( (string) $r['gprimary_url'] ),
		'label'  => mankai_portal_galleries_list_card_label( $r ),
		'check'  => mankai_admin_portal_list_select_check_label( (string) $r['gtitle'] ),
		'name'   => (string) $r['gdisplay'],
		'cover'  => '' === $src ? null : array(
			'src'    => mankai_app_url( $src ),
			'srcset' => null === $set ? '' : $set['srcset'],
			'sizes'  => null === $set ? '' : $set['sizes'],
		),
		'pill'   => $pill,
		'status' => mankai_portal_gallery_status_badge_parts( (string) $r['gstatus'] ),
		'type'   => array(
			'label' => (string) $r['gstype_label'],
			'color' => (string) $r['gstype_color'],
		),
		'photos' => (string) $r['gimg_text'],
		'badges' => mankai_app_galleries_card_badges( (int) $r['gid'] ),
	);
	$card['version'] = mankai_app_version_of( $card );
	return $card;
}

/**
 * What add-ons show under a card's type and photo count, as data: the browser-drawn card's answer to the PHP card's
 * `mankai_portal_gallery_list_card_badges` hook. Each badge is a solid status pill (`tone`: success, info, warning,
 * danger, neutral or accent) with its words.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array{text:string,tone:string}>
 */
function mankai_app_galleries_card_badges( $gallery_id ) {
	/**
	 * The badges a browser-drawn gallery card shows under its type and photo count, one line each, as the PHP card
	 * prints what `mankai_portal_gallery_list_card_badges` listeners echo. Add `array( 'text' => …, 'tone' => … )`.
	 *
	 * @param array<int,array{text:string,tone:string}> $badges     Badges so far.
	 * @param int                                       $gallery_id Gallery post ID.
	 */
	$given = apply_filters( 'mankai_app_gallery_card_badges', array(), (int) $gallery_id );
	$out   = array();
	foreach ( is_array( $given ) ? $given : array() as $badge ) {
		$tone = is_array( $badge ) ? sanitize_key( (string) ( $badge['tone'] ?? '' ) ) : '';
		$text = is_array( $badge ) ? (string) ( $badge['text'] ?? '' ) : '';
		if ( '' !== $text && in_array( $tone, array( 'success', 'info', 'warning', 'danger', 'neutral', 'accent' ), true ) ) {
			$out[] = array(
				'text' => $text,
				'tone' => $tone,
			);
		}
	}
	return $out;
}

/**
 * What the list draws around its cards.
 *
 * @param array<int,array<string,mixed>> $all   Every gallery.
 * @param array<int,array<string,mixed>> $items The galleries the search and filters leave, with their stages.
 * @param array<string,mixed>            $state The view (mankai_portal_galleries_list_filter_state_from()).
 * @return array<string,mixed>
 */
function mankai_app_galleries_list_meta( array $all, array $items, array $state ) {
	$base     = mankai_admin_portal_url( 'galleries' );
	$settings = mankai_admin_portal_get_settings_tab_url( 'gallery' );
	$carry    = array();
	foreach ( array( 'mode', 'type', 'sort' ) as $key ) {
		if ( '' !== (string) $state[ $key ] ) {
			$carry[ 'cp_gal_' . $key ] = (string) $state[ $key ];
		}
	}
	return array(
		'has_any' => ! empty( $all ),
		'total'   => count( $items ),
		'filters' => array(
			'search' => (string) $state['search'],
			'stage'  => (string) $state['stage'],
			'mode'   => (string) $state['mode'],
			'type'   => (string) $state['type'],
			'sort'   => (string) $state['sort'],
			'active' => (bool) $state['filters_active'],
		),
		'base'    => mankai_app_url( $base ),
		'carry'   => (object) $carry,
		'menu'    => mankai_app_shape_galleries_menu( $all, $state, $base ),
		'tabs'    => mankai_app_shape_galleries_tabs( $items, $state, $base ),
		'more'    => '' === (string) $settings ? array() : array(
			array(
				'url'   => mankai_app_url( (string) $settings ),
				'label' => __( 'Settings', 'mankai-crm' ),
				'icon'  => 'settings',
			),
		),
		'select'  => (object) mankai_admin_portal_list_select_bar_data( mankai_portal_gallery_select_bar_args( 'cp-gal-grid-view' ) ),
		'illust'  => array(
			'none'     => function_exists( 'mankai_illust_parts' ) ? mankai_illust_parts(
				'empty-gallery',
				array(
					'placement' => 'empty',
					'class'     => 'crm-empty__illust',
				)
			) : null,
			'filtered' => function_exists( 'mankai_illust_parts' ) ? mankai_illust_parts(
				'no-search-results',
				array(
					'placement' => 'search',
					'class'     => 'crm-empty__illust',
				)
			) : null,
		),
		// The view as address arguments: the router writes them into the address (a remembered view too).
		'params'  => (object) array_filter(
			array(
				'cp_gal_search' => (string) $state['search'],
				'cp_gal_stage'  => (string) $state['stage'],
				'cp_gal_mode'   => (string) $state['mode'],
				'cp_gal_type'   => (string) $state['type'],
				'cp_gal_sort'   => (string) $state['sort'],
			),
			'strlen'
		),
	);
}

/**
 * The filters panel (mankai_portal_galleries_list_filter_menu()): its sections, Clear's address and whether a choice
 * is in force.
 *
 * @param array<int,array<string,mixed>> $all   Every gallery.
 * @param array<string,mixed>            $state The view.
 * @param string                         $base  The list's address.
 * @return array<string,mixed>
 */
function mankai_app_shape_galleries_menu( array $all, array $state, $base ) {
	list( $sections, $args ) = mankai_portal_galleries_list_filter_menu(
		array(
			'base_url'  => $base,
			'state'     => $state,
			'galleries' => $all,
		)
	);
	$out                     = array();
	foreach ( $sections as $section ) {
		$options = array();
		foreach ( (array) $section['options'] as $option ) {
			$options[] = array(
				'label'  => (string) $option['label'],
				'count'  => null === $option['count'] ? null : (int) $option['count'],
				'active' => ! empty( $option['active'] ),
				'url'    => mankai_app_url( (string) $option['url'] ),
				'color'  => (string) sanitize_hex_color( (string) ( $option['color'] ?? '' ) ),
			);
		}
		$out[] = array(
			'label'   => (string) $section['label'],
			'layout'  => (string) ( $section['layout'] ?? 'list' ),
			'total'   => isset( $section['total'] ) ? (int) $section['total'] : null,
			'dots'    => ! empty( $section['dots'] ),
			'options' => $options,
		);
	}
	return array(
		'sections' => $out,
		'clear'    => mankai_app_url( (string) $args['clear_url'] ),
		'active'   => ! empty( $args['active'] ),
	);
}

/**
 * The stage tabs (mankai_portal_galleries_list_echo_grid()): each stage with its count (formatted as the page
 * formats it) and its address, which keeps the search and filters.
 *
 * @param array<int,array<string,mixed>> $items The galleries shown, with their stages.
 * @param array<string,mixed>            $state The view.
 * @param string                         $base  The list's address.
 * @return array<string,mixed>
 */
function mankai_app_shape_galleries_tabs( array $items, array $state, $base ) {
	$counts = array_count_values( array_map( static fn( $item ) => (string) $item['stage']['group'], $items ) );
	$stage  = mankai_portal_galleries_list_url( $base, $state );
	$groups = mankai_portal_gallery_staff_stage_groups();
	$shown  = array(
		'' => array(
			'raw'  => count( $items ),
			'text' => number_format_i18n( count( $items ) ),
		),
	);
	$urls   = array( '' => mankai_app_url( remove_query_arg( 'cp_gal_stage', $stage ) ) );
	foreach ( array_keys( $groups ) as $key ) {
		$n             = (int) ( $counts[ $key ] ?? 0 );
		$shown[ $key ] = array(
			'raw'  => $n,
			'text' => number_format_i18n( $n ),
		);
		$urls[ $key ]  = mankai_app_url( add_query_arg( 'cp_gal_stage', $key, $stage ) );
	}
	return array(
		'groups' => $groups,
		'counts' => $shown,
		'urls'   => $urls,
		'label'  => __( 'Galleries by stage', 'mankai-crm' ),
		'all'    => __( 'All', 'mankai-crm' ),
	);
}

/**
 * The New gallery dialog: its panes (mankai_portal_gallery_new_dialog_spec()), the words of its bodies and footers
 * (mankai_portal_gallery_new_words()), and its client picker as the picker's markup carries it (the clients and the
 * picker's words as the JSON it prints).
 *
 * @return array<string,mixed>
 */
function mankai_app_shape_galleries_dialog() {
	$spec  = mankai_portal_gallery_new_dialog_spec();
	$words = mankai_portal_gallery_new_words();
	$cards = array();
	foreach ( (array) $spec['panes']['pick']['cards'] as $card ) {
		$cards[] = array(
			'title' => (string) $card['title'],
			'text'  => (string) $card['text'],
			'img'   => function_exists( 'mankai_illust_url' ) ? mankai_app_url( (string) mankai_illust_url( (string) $card['illust'] ) ) : '',
			'tone'  => sanitize_key( (string) $card['tone'] ),
			'href'  => '',
			'attrs' => array( 'data-cp-choice-dialog-go' => sanitize_key( (string) $card['go'] ) ),
		);
	}
	$panes = array();
	foreach ( $spec['panes'] as $name => $pane ) {
		$panes[ $name ] = array(
			'title' => (string) $pane['title'],
			'lede'  => (string) $pane['lede'],
		);
	}
	$panes['pick']['cards'] = $cards;
	$people                 = function_exists( 'mankai_admin_portal_client_picker_clients' ) ? mankai_admin_portal_client_picker_clients() : array();
	return array(
		'id'     => (string) $spec['id'],
		'label'  => (string) $spec['label'],
		'close'  => __( 'Close', 'mankai-crm' ),
		'panes'  => $panes,
		'words'  => array(
			'steps'        => array_map( static fn( $step ) => array_map( 'strval', $step ), $words['steps'] ),
			'sessions_url' => mankai_app_url( (string) $words['sessions_url'] ),
			'action'       => mankai_app_url( (string) $words['action'] ),
		) + array_intersect_key( $words, array_flip( array( 'note', 'back', 'sessions', 'title_label', 'title_placeholder', 'client_label', 'client_placeholder', 'client_search', 'client_list', 'client_hint', 'unpicked', 'create', 'creating' ) ) ),
		'picker' => array(
			'strings' => mankai_app_galleries_attr_value( (string) wp_json_encode( mankai_admin_portal_client_picker_strings() ) ),
			'people'  => $people ? mankai_app_galleries_attr_value( (string) wp_json_encode( array_values( $people ) ) ) : '',
		),
		'nonce'  => wp_create_nonce( 'mankai_portal_gallery_create' ),
	);
}

/**
 * The value a browser reads from an attribute the PHP markup prints with esc_attr(): esc_attr() leaves an entity
 * already in the text as it is (a name saved as "O&amp;B" prints so), and the browser then reads it as "O&B".
 *
 * @param string $text The text PHP prints in the attribute.
 * @return string
 */
function mankai_app_galleries_attr_value( $text ) {
	return html_entity_decode( esc_attr( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}
