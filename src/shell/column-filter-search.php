<?php
/**
 * Search and select for a column filter: the people (or records) of a long column are never printed in the
 * page. The column's panel holds a search box over the shared client picker (src/shell/client-picker.php,
 * its compact look) and asks the server for a few rows as the person types, through the one handler here.
 *
 * How a list uses it:
 *   1. Registers a source on the 'mankai_admin_portal_column_filter_search_sources' filter: a key, who may ask
 *      (capability), what to offer before anything is typed (recent) and what a search finds (search).
 *   2. Gives its column filter 'kind' => 'search' and a 'search' array (source, url, chosen); see
 *      mankai_admin_portal_column_filter_html() (src/shell/column-filter.php).
 * The script is assets/js/column-filter-search.js; the picker's script and look are the shared ones.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_column_filter_search', 'mankai_admin_portal_ajax_column_filter_search' );

/**
 * What a search column filter can ask for. Each source: capability (a callable that says whether this
 * staff member may see it; manage_options is always required), recent (callable( int $limit ): rows
 * offered before anything is typed), search (callable( string $term, int $limit ): rows) and recent_label
 * (the small heading over the recent rows). A row is what mankai_admin_portal_column_filter_person_row()
 * returns, or the same keys for something that is not a person.
 *
 * @return array<string,array<string,mixed>> Source key => source.
 */
function mankai_admin_portal_column_filter_search_sources() {
	return (array) apply_filters( 'mankai_admin_portal_column_filter_search_sources', array() );
}

/**
 * The AJAX answer: rows for a search column filter. Staff only, with the filter script's nonce; one
 * more check when the source says so (money lists). Nothing typed, or one letter: what the source
 * offers first. Two letters or more: what it finds.
 *
 * @return void
 */
function mankai_admin_portal_ajax_column_filter_search() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'mankai-crm' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'mankai_column_filter_search', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload and try again.', 'mankai-crm' ) ), 400 );
	}

	$key     = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
	$sources = mankai_admin_portal_column_filter_search_sources();
	if ( ! isset( $sources[ $key ] ) ) {
		wp_send_json_error( array( 'message' => __( 'That list cannot be searched.', 'mankai-crm' ) ), 404 );
	}
	$source = (array) $sources[ $key ];
	if ( isset( $source['capability'] ) && is_callable( $source['capability'] ) && ! call_user_func( $source['capability'] ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'mankai-crm' ) ), 403 );
	}

	$term      = isset( $_POST['q'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['q'] ) ), 0, 80 ) : '';
	$searching = strlen( $term ) >= 2;
	$ask       = $source[ $searching ? 'search' : 'recent' ] ?? null;
	if ( ! is_callable( $ask ) ) {
		wp_send_json_error( array( 'message' => __( 'That list cannot be searched.', 'mankai-crm' ) ), 404 );
	}
	$rows = $searching ? call_user_func( $ask, $term, 6 ) : call_user_func( $ask, 5 );
	wp_send_json_success(
		array(
			'mode'  => $searching ? 'search' : 'recent',
			'label' => $searching ? '' : (string) ( $source['recent_label'] ?? '' ),
			'rows'  => array_values( array_filter( (array) $rows ) ),
		)
	);
}

/**
 * One person as a row of the client picker: their picture and the colour they have everywhere, their
 * name and a second line (their email unless the list has something better to say).
 *
 * @param int    $user_id WordPress user ID.
 * @param string $sub     The second line; the person's email when empty.
 * @return array<string,mixed>|array{} The row, or nothing when the account is gone.
 */
function mankai_admin_portal_column_filter_person_row( $user_id, $sub = '' ) {
	$person = mankai_admin_portal_column_filter_person( $user_id );
	if ( ! $person ) {
		return array();
	}
	return array(
		'id'         => (string) $person['id'],
		'name'       => $person['name'],
		'email'      => '' !== (string) $sub ? (string) $sub : $person['email'],
		'avatar_url' => $person['avatar_url'],
		'palette'    => absint( crc32( strtolower( $person['name'] . '#' . $person['id'] ) ) % 8 ),
	);
}

/**
 * A person as a column filter shows them: first and last name (the display name without them), email and
 * the photo they uploaded, if any.
 *
 * @param int $user_id WordPress user ID.
 * @return array{id:int,name:string,email:string,avatar_url:string}|array{} Nothing when the account is gone.
 */
function mankai_admin_portal_column_filter_person( $user_id ) {
	$user = get_userdata( absint( $user_id ) );
	return $user instanceof WP_User ? mankai_admin_portal_column_filter_person_of( $user ) : array();
}

/**
 * A user already in hand as a column filter shows them (see mankai_admin_portal_column_filter_person()).
 *
 * @param WP_User $user The user.
 * @return array{id:int,name:string,email:string,avatar_url:string}
 */
function mankai_admin_portal_column_filter_person_of( WP_User $user ) {
	$name = mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name );
	return array(
		'id'         => (int) $user->ID,
		'name'       => '' !== $name ? $name : (string) $user->display_name,
		'email'      => sanitize_email( (string) $user->user_email ),
		'avatar_url' => function_exists( 'mankai_ui_person_photo_url' ) ? (string) mankai_ui_person_photo_url( (int) $user->ID ) : '',
	);
}

/**
 * A round mark for a row that is not a person (an account): a solid slate circle with a white line
 * drawing, as the data address a row's picture takes. Fixed drawings, nothing from the request.
 *
 * @param string $name The drawing: 'document'.
 * @return string The data address, '' for a drawing there is none of.
 */
function mankai_admin_portal_column_filter_mark_url( $name ) {
	$shapes = array(
		'document' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M16 13H8M16 17H8"/>',
	);
	if ( ! isset( $shapes[ $name ] ) ) {
		return '';
	}
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 34 34"><circle cx="17" cy="17" r="17" fill="#64748b"/><g transform="translate(9 9) scale(0.67)" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' . $shapes[ $name ] . '</g></svg>';
	return 'data:image/svg+xml;charset=utf-8,' . rawurlencode( $svg );
}

/**
 * The users whose name, login or email holds every word of a search (first and last names count), most
 * likely first. A superset of what a list offers: the source keeps the ones that have rows.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most users to read per query.
 * @return int[] User IDs.
 */
function mankai_admin_portal_column_filter_find_users( $term, $limit = 100 ) {
	$words = array_values( array_filter( explode( ' ', strtolower( trim( (string) preg_replace( '/\s+/', ' ', (string) $term ) ) ) ) ) );
	if ( ! $words ) {
		return array();
	}
	// The longest word narrows the query; every word must then be in the name or the email.
	usort(
		$words,
		static function ( $a, $b ) {
			return strlen( $b ) <=> strlen( $a );
		}
	);
	$base  = array(
		'number'  => max( 1, (int) $limit ),
		'orderby' => 'display_name',
		'order'   => 'ASC',
	);
	$found = array_merge(
		(array) get_users(
			$base + array(
				'search'         => '*' . $words[0] . '*',
				'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
			)
		),
		(array) get_users(
			$base + array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one word, 100 users at most, on a search the person typed.
					'relation' => 'OR',
					array(
						'key'     => 'first_name',
						'value'   => $words[0],
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'last_name',
						'value'   => $words[0],
						'compare' => 'LIKE',
					),
				),
			)
		)
	);
	$ids   = array();
	foreach ( $found as $user ) {
		if ( ! $user instanceof WP_User ) {
			continue;
		}
		$person = mankai_admin_portal_column_filter_person_of( $user );
		$hay    = strtolower( $person['name'] . ' ' . $person['email'] . ' ' . (string) $user->user_login );
		$every  = true;
		foreach ( $words as $word ) {
			$every = $every && false !== strpos( $hay, $word );
		}
		if ( $every ) {
			$ids[ (int) $user->ID ] = $person['name'];
		}
	}
	natcasesort( $ids );
	return array_keys( $ids );
}

/**
 * Rows for people from a list of user IDs, in that order, up to a limit.
 *
 * @param int[] $ids   User IDs.
 * @param int   $limit Most rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_column_filter_person_rows( array $ids, $limit ) {
	if ( $ids && function_exists( 'cache_users' ) ) {
		cache_users( array_slice( array_map( 'absint', $ids ), 0, 200 ) );
	}
	$rows = array();
	foreach ( $ids as $id ) {
		$row = mankai_admin_portal_column_filter_person_row( (int) $id );
		if ( $row ) {
			$rows[] = $row;
		}
		if ( count( $rows ) >= (int) $limit ) {
			break;
		}
	}
	return $rows;
}

/**
 * The search box's markup for a column filter's panel: a small heading, the person in force (chosen
 * again, they are dropped), and the shared client picker in its compact look with a list the script fills.
 *
 * @param string              $key    The column's key.
 * @param array<string,mixed> $search source (the source's key), url (the list with the filter set to
 *                                    __ID__), label (heading over the box), placeholder, chosen (id,
 *                                    name, sub, avatar_url and url: the list without it).
 * @return string Escaped markup.
 */
function mankai_admin_portal_column_filter_search_html( $key, array $search ) {
	$placeholder = (string) ( $search['placeholder'] ?? __( 'Search by name or email…', 'mankai-crm' ) );
	$html        = '<div class="cp-colf-search" data-cp-colf-search data-cp-colf-source="' . esc_attr( sanitize_key( (string) ( $search['source'] ?? '' ) ) ) . '" data-cp-colf-url="' . esc_attr( (string) ( $search['url'] ?? '' ) ) . '">';
	if ( '' !== (string) ( $search['label'] ?? '' ) ) {
		$html .= '<p class="cp-filter-menu__label">' . esc_html( (string) $search['label'] ) . '</p>';
	}
	$html .= mankai_admin_portal_column_filter_chosen_html( (array) ( $search['chosen'] ?? array() ) );
	if ( function_exists( 'mankai_admin_portal_client_picker_html' ) ) {
		$html .= mankai_admin_portal_client_picker_html(
			array(
				'id'           => 'cp-colf-' . sanitize_html_class( (string) $key ) . '-q',
				'mode'         => 'go',
				'variant'      => 'compact',
				'remote'       => true,
				'first_active' => true,
				'placeholder'  => $placeholder,
				'label'        => $placeholder,
				'list_label'   => (string) ( $search['list_label'] ?? __( 'People', 'mankai-crm' ) ),
			)
		);
	}
	return $html . '</div>';
}

/**
 * The person in force, as the filter menu's chosen row: black with white text and a check, and a link
 * that drops the filter.
 *
 * @param array<string,mixed> $chosen id, name, sub (second line), avatar_url, url (the list without the filter).
 * @return string Escaped markup, '' without a person.
 */
function mankai_admin_portal_column_filter_chosen_html( array $chosen ) {
	$name = (string) ( $chosen['name'] ?? '' );
	if ( '' === $name ) {
		return '';
	}
	$id     = (int) ( $chosen['id'] ?? 0 );
	$avatar = function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( $name, $name . '#' . $id, 'sm', 'cp-colf-chosen__avatar', (string) ( $chosen['avatar_url'] ?? '' ) ) : '';
	$html   = '<a class="cp-filter-menu__option cp-filter-menu__option--row is-active cp-colf-chosen" href="' . esc_url( (string) ( $chosen['url'] ?? '' ) ) . '" aria-current="true">' . $avatar;
	$html  .= '<span class="cp-colf-chosen__text"><span class="cp-colf-chosen__name">' . esc_html( $name ) . '</span>';
	$html  .= '' !== (string) ( $chosen['sub'] ?? '' ) ? '<span class="cp-colf-chosen__sub">' . esc_html( (string) $chosen['sub'] ) . '</span>' : '';
	return $html . '</span></a>';
}

/**
 * The words the search script shows (it has no PHP of its own to ask).
 *
 * @return array<string,string>
 */
function mankai_admin_portal_column_filter_search_strings() {
	return array(
		'searching' => __( 'Searching…', 'mankai-crm' ),
		/* translators: %s: what was typed */
		'noMatch'   => __( 'Nobody matches “%s”. Try a different spelling.', 'mankai-crm' ),
		'nobody'    => __( 'Nobody to show yet.', 'mankai-crm' ),
		'failed'    => __( 'That did not work.', 'mankai-crm' ),
		'tryAgain'  => __( 'Try again', 'mankai-crm' ),
		'matches'   => __( 'Matches', 'mankai-crm' ),
	);
}

/**
 * Load the search script with the picker's (once per page). The nonce and the words go to the script
 * as window.mankaiColFilterSearch.
 *
 * @return void
 */
function mankai_admin_portal_column_filter_search_enqueue() {
	static $done = false;
	if ( $done || ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$done = true;
	if ( function_exists( 'mankai_admin_portal_column_filter_enqueue' ) ) {
		mankai_admin_portal_column_filter_enqueue();
	}
	if ( function_exists( 'mankai_admin_portal_client_picker_register' ) ) {
		mankai_admin_portal_client_picker_register();
	}
	$js = 'assets/js/column-filter-search.js';
	wp_enqueue_script( 'mankai-column-filter-search', trailingslashit( MANKAI_PORTAL_URL ) . $js, array( 'mankai-column-filter', 'mankai-client-picker' ), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-column-filter-search',
		'mankaiColFilterSearch',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mankai_column_filter_search' ),
			'i18n'    => mankai_admin_portal_column_filter_search_strings(),
		)
	);
}
