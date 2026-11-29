<?php
/**
 * Files: the pieces every Files screen is built from.
 *
 * A screen under the Files home is a full-page screen: mankai_portal_storage_subpage_header() queues the header the
 * CRM's editors use (Close on the left, the name in the middle, the screen's actions on the right, in place of
 * the navigation), and the body is flat on the page: one calm line that says where you are and what is here
 * (mankai_portal_storage_echo_summary()), then the records table (mankai_portal_storage_table_open(), styled by
 * assets/css/components/records-table.css), then the pages. No cards, no tiles.
 *
 * Also here: the icons, the small picture of a row (filled by assets/js/files-thumbs.js, one request for a
 * screenful), and the words for sizes and dates.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which Files screen the address asks for.
 *
 * @return string '' (the home), folders, browse, all or clean.
 */
function mankai_portal_storage_current_view() {
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	if ( '' === $route && isset( $_GET['route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; changes nothing.
		$route = sanitize_text_field( wp_unslash( $_GET['route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
	}
	$parts = explode( '/', strtolower( trim( $route, '/' ) ) );
	return sanitize_key( (string) ( $parts[1] ?? '' ) );
}

/**
 * A line icon (24 px grid, drawn in the text colour).
 *
 * @param string $name photo, video, document, other, disk, clock, folder, sparkle, chevron, refresh, help, out,
 *                     search, check, message, print, upload, download, list, grid, trash or close.
 * @return string Escaped SVG markup; '' for an unknown name.
 */
function mankai_portal_storage_icon( $name ) {
	$shapes = array(
		'photo'    => '<rect x="3" y="3" width="18" height="18" rx="2.5"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
		'video'    => '<rect x="2" y="5" width="14" height="14" rx="2.5"/><path d="m22 8-6 4 6 4z"/>',
		'document' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8"/>',
		'other'    => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
		'disk'     => '<path d="M22 12H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><path d="M6 16h.01M10 16h.01"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'folder'   => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
		'sparkle'  => '<path d="M11 3l1.8 4.9L18 9.5l-5.2 1.6L11 16l-1.8-4.9L4 9.5l5.2-1.6z"/><path d="M18.5 14.5l.9 2.3 2.3.9-2.3.9-.9 2.3-.9-2.3-2.3-.9 2.3-.9z"/>',
		'chevron'  => '<path d="m9 18 6-6-6-6"/>',
		'refresh'  => '<path d="M21 12a9 9 0 1 1-2.6-6.4M21 4v5h-5"/>',
		'help'     => '<path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.5-3 4.5M12 18h.01"/><circle cx="12" cy="12" r="9.5"/>',
		'out'      => '<path d="M7 17 17 7M8 7h9v9"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'message'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'print'    => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
		'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
		'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
		'list'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
		'grid'     => '<rect x="4" y="4" width="7" height="7" rx="1.4"/><rect x="13" y="4" width="7" height="7" rx="1.4"/><rect x="4" y="13" width="7" height="7" rx="1.4"/><rect x="13" y="13" width="7" height="7" rx="1.4"/>',
		'trash'    => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
		'close'    => '<path d="M18 6 6 18M6 6l12 12"/>',
	);
	if ( ! isset( $shapes[ $name ] ) ) {
		return '';
	}
	return '<svg class="cp-files-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $shapes[ $name ] . '</svg>';
}

/**
 * A solid folder, in its area's colour (the class sets it).
 *
 * @param string $area gallery, print, message, upload, left or system.
 * @return string Escaped SVG markup.
 */
function mankai_portal_storage_folder_icon( $area ) {
	return '<svg class="cp-files-folder cp-files-tone--' . esc_attr( sanitize_html_class( (string) $area ) ) . '" viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true" focusable="false"><path d="M3.5 4h5.2c.5 0 1 .2 1.3.6L11.6 6.5h8.9c1.1 0 2 .9 2 2V18c0 1.1-.9 2-2 2h-17c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/></svg>';
}

/**
 * A count with its word: "13 photos", "1 video".
 *
 * @param int    $count How many.
 * @param string $kind  photo, video, document or other.
 * @return string
 */
function mankai_portal_storage_count_words( $count, $kind ) {
	$count = (int) $count;
	if ( 'photo' === $kind ) {
		/* translators: %s: number of photos */
		return sprintf( _n( '%s photo', '%s photos', $count, 'mankai-crm' ), number_format_i18n( $count ) );
	}
	if ( 'video' === $kind ) {
		/* translators: %s: number of videos */
		return sprintf( _n( '%s video', '%s videos', $count, 'mankai-crm' ), number_format_i18n( $count ) );
	}
	if ( 'document' === $kind ) {
		/* translators: %s: number of documents */
		return sprintf( _n( '%s document', '%s documents', $count, 'mankai-crm' ), number_format_i18n( $count ) );
	}
	/* translators: %s: number of files */
	return sprintf( _n( '%s file', '%s files', $count, 'mankai-crm' ), number_format_i18n( $count ) );
}

/**
 * What a set of things holds, in words: "7 photos and 1 video".
 *
 * @param array<string,int> $kinds Counts by kind (photo, video, document, other).
 * @return string '' when there is nothing.
 */
function mankai_portal_storage_kinds_words( array $kinds ) {
	$parts = array();
	foreach ( array( 'photo', 'video', 'document', 'other' ) as $kind ) {
		if ( ! empty( $kinds[ $kind ] ) ) {
			$parts[] = mankai_portal_storage_count_words( (int) $kinds[ $kind ], $kind );
		}
	}
	if ( count( $parts ) < 2 ) {
		return (string) ( $parts[0] ?? '' );
	}
	$last = array_pop( $parts );
	/* translators: 1: a list such as "7 photos, 2 videos", 2: its last entry, such as "1 document" */
	return sprintf( __( '%1$s and %2$s', 'mankai-crm' ), implode( ', ', $parts ), $last );
}

/**
 * When something was added, as the lists say it: the day ("Today", "Yesterday", "Oct 7", with the year once it
 * is another year) and the time.
 *
 * @param int $ts Unix time.
 * @return array{day:string,time:string,full:string} Empty strings for no time.
 */
function mankai_portal_storage_when_words( $ts ) {
	$ts = (int) $ts;
	if ( $ts <= 0 ) {
		return array(
			'day'  => '',
			'time' => '',
			'full' => '',
		);
	}
	$today = wp_date( 'Y-m-d' );
	$day   = wp_date( 'Y-m-d', $ts );
	if ( $day === $today ) {
		$words = __( 'Today', 'mankai-crm' );
	} elseif ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
		$words = __( 'Yesterday', 'mankai-crm' );
	} else {
		$words = mankai_portal_client_date( substr( $day, 0, 4 ) === substr( $today, 0, 4 ) ? 'short' : 'short_year', $ts );
	}
	return array(
		'day'  => (string) $words,
		'time' => mankai_portal_client_date( 'time', $ts ),
		'full' => mankai_portal_client_date( 'long_fixed', $ts ) . ' ' . mankai_portal_client_date( 'time', $ts ),
	);
}

/**
 * The small picture of an index row: an empty frame the page's script fills (one request for every row on
 * screen), over a solid tile that says what the file is. A row with no small picture keeps the tile.
 *
 * @param array<string,mixed> $item  An index row.
 * @param string              $class One more class for the frame (a grid's larger picture).
 * @return string Escaped markup.
 */
function mankai_portal_storage_thumb_html( array $item, $class = '' ) {
	$kind = in_array( (string) ( $item['kind'] ?? '' ), array( 'photo', 'video', 'document' ), true ) ? (string) $item['kind'] : 'other';
	$ext  = strtoupper( preg_replace( '/[^a-z0-9]/i', '', (string) ( $item['ext'] ?? '' ) ) );
	$html = '<span class="cp-files-thumb cp-files-tone--' . esc_attr( $kind ) . ( '' !== (string) $class ? ' ' . esc_attr( sanitize_html_class( (string) $class ) ) : '' ) . '"';
	if ( mankai_portal_storage_has_preview( $item ) && ! empty( $item['id'] ) ) {
		$html .= ' data-cp-files-thumb="' . esc_attr( (string) (int) $item['id'] ) . '"';
	}
	$html .= ' aria-hidden="true">';
	$html .= ( 'document' === $kind && '' !== $ext && strlen( $ext ) <= 4 ) ? '<span class="cp-files-thumb__ext">' . esc_html( $ext ) . '</span>' : mankai_portal_storage_icon( $kind );
	return $html . '</span>';
}

/**
 * A client in a table cell: the shared avatar and the name, a link to the client when there is one.
 *
 * @param int    $user_id The client (0 when unknown).
 * @param string $name    Display name ('' prints "No client").
 * @param string $url     The client's page.
 * @return string Escaped markup.
 */
function mankai_portal_storage_client_html( $user_id, $name, $url = '' ) {
	$name = trim( (string) $name );
	if ( '' === $name ) {
		return '<span class="cp-files-quiet">' . esc_html__( 'No client', 'mankai-crm' ) . '</span>';
	}
	$avatar = function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( (int) $user_id, $name, 'sm' ) : '';
	$label  = '' !== (string) $url
		? '<a class="cp-files-who__name" href="' . esc_url( (string) $url ) . '">' . esc_html( $name ) . '</a>'
		: '<span class="cp-files-who__name">' . esc_html( $name ) . '</span>';
	return '<span class="cp-files-who">' . $avatar . $label . '</span>'; // $avatar is mankai_ui_person_avatar() markup, escaped by that helper.
}

/**
 * Queue the header of a screen under the Files home: Close on the left (up one level), the screen's name in
 * the middle with its size in a pill beside it, its actions on the right. The CRM's shared full-page header,
 * in place of the navigation.
 *
 * @param string   $title     The name of what the screen shows (a folder, "All files").
 * @param string   $close_url Where Close goes: one level up, the Files home in the end.
 * @param string[] $actions   Escaped markup of each action, left to right: mankai_portal_storage_header_link(),
 *                            mankai_portal_storage_header_help(), or the screen's own controls.
 * @param string   $pill      What the pill beside the name says: the total size of what the screen shows
 *                            ("129 MB"). '' for no pill.
 * @param string   $region    On a list that redraws in place (src/shell/live-list.php): the pill's region
 *                            key, so its figure follows the filters.
 * @return void
 */
function mankai_portal_storage_subpage_header( $title, $close_url, array $actions = array(), $pill = '', $region = '' ) {
	if ( ! function_exists( 'mankai_admin_portal_register_close_command_bar' ) ) {
		return;
	}
	mankai_admin_portal_register_close_command_bar(
		(string) $close_url,
		(string) $title,
		'studio-storage-sub',
		array(
			'replaces_nav'  => true,
			// --expand-search: the shared script (assets/js/cp-hub-expand-search.js) keeps a search in this bar
			// folded to its icon until it is asked for.
			'class'         => 'cp-ap-context-command-bar--one-row cp-ap-context-command-bar--files cp-ap-context-command-bar--expand-search',
			'heading_after' => '' !== (string) $pill ? '<span class="cp-files-header-pill"' . ( ( '' !== (string) $region && function_exists( 'mankai_admin_portal_live_region_attrs' ) ) ? mankai_admin_portal_live_region_attrs( (string) $region ) : '' ) . '>' . esc_html( (string) $pill ) . '</span>' : '',
			'right_html'    => '<div class="cp-files-header-actions">' . implode( '', $actions ) . '</div>',
		)
	);
}

/**
 * One action of a Files header: a pill with an icon and a label, in the header's own item look.
 *
 * @param string              $label The words.
 * @param string              $url   Where it goes.
 * @param string              $icon  An icon name (mankai_portal_storage_icon()); '' for none.
 * @param array<string,mixed> $args  primary (bool: the blue main action), new_tab (bool), class (string).
 * @return string Escaped markup; '' without a URL.
 */
function mankai_portal_storage_header_link( $label, $url, $icon = '', array $args = array() ) {
	if ( '' === (string) $url ) {
		return '';
	}
	$class = 'cp-ap-context-command-bar__item cp-files-header-link' . ( empty( $args['primary'] ) ? '' : ' cp-ap-context-command-bar__item--primary' );
	foreach ( preg_split( '/\s+/', trim( (string) ( $args['class'] ?? '' ) ) ) as $extra ) {
		$class .= '' !== $extra ? ' ' . sanitize_html_class( $extra ) : '';
	}
	$html  = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( (string) $url ) . '"' . ( empty( $args['new_tab'] ) ? '' : ' target="_blank" rel="noopener noreferrer"' ) . '>';
	$html .= '' !== (string) $icon ? mankai_portal_storage_icon( (string) $icon ) : '';
	return $html . '<span class="cp-ap-context-command-bar__label">' . esc_html( (string) $label ) . '</span></a>';
}

/**
 * The search of a Files header: the CRM's expanding search. At rest it is a round icon; a click grows it
 * into a field (leftward, over free header room, so the name in the middle stays put), and it stays open
 * while it holds words. The folding is the shared script's (assets/js/cp-hub-expand-search.js, asked for by
 * the bar's --expand-search class); the "x" that empties it is assets/js/files-search.js. It keeps the
 * screen's other choices and starts from the first page.
 *
 * @param string               $action      The screen's address.
 * @param string               $name        The address argument the search goes by.
 * @param string               $value       What is searched for now.
 * @param string               $placeholder What the empty field says.
 * @param array<string,string> $carry       The screen's other choices: argument => value.
 * @param string               $live        On a list that redraws in place: the form's key.
 * @return string Escaped markup.
 */
function mankai_portal_storage_header_search( $action, $name, $value, $placeholder, array $carry = array(), $live = '' ) {
	ob_start();
	mankai_portal_echo_get_form_open( (string) $action, 'cp-files-search', array_merge( array( (string) $name ), array_keys( $carry ) ), 'search', '', ( '' !== (string) $live && function_exists( 'mankai_admin_portal_live_form_attrs' ) ) ? mankai_admin_portal_live_form_attrs( (string) $live ) : '' );
	foreach ( $carry as $key => $kept ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $kept ) . '" />';
	}
	// The button comes first: folded, it is all there is to see, and the shared script opens the field from it.
	echo '<button type="submit" class="cp-files-search__go" aria-expanded="false" aria-label="' . esc_attr__( 'Search', 'mankai-crm' ) . '" title="' . esc_attr__( 'Search', 'mankai-crm' ) . '">' . mankai_portal_storage_icon( 'search' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<input type="search" class="cp-files-search__input" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( (string) $placeholder ) . '" aria-label="' . esc_attr( (string) $placeholder ) . '" autocomplete="off" />';
	echo '<button type="button" class="cp-files-search__clear" aria-label="' . esc_attr__( 'Clear the search', 'mankai-crm' ) . '" title="' . esc_attr__( 'Clear the search', 'mankai-crm' ) . '"' . ( '' === (string) $value ? ' hidden' : '' ) . '>' . mankai_portal_storage_icon( 'close' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</form>';
	$html = (string) ob_get_clean();
	// Printed where the screen's own output begins: the header, which comes before it, is there by then.
	mankai_portal_print_script_file( 'mankai-files-search', 'assets/js/files-search.js' );
	return $html;
}

/**
 * The list or grid switch of a Files header.
 *
 * @param string $list_url The screen as a list.
 * @param string $grid_url The screen as a grid.
 * @param string $view     list or grid: the one shown.
 * @return string Escaped markup.
 */
function mankai_portal_storage_header_views( $list_url, $grid_url, $view ) {
	$html  = '<span class="cp-files-views" role="group" aria-label="' . esc_attr__( 'Layout', 'mankai-crm' ) . '">';
	$views = array(
		'list' => array( $list_url, __( 'List', 'mankai-crm' ) ),
		'grid' => array( $grid_url, __( 'Grid', 'mankai-crm' ) ),
	);
	foreach ( $views as $key => $one ) {
		$on    = $key === $view;
		$html .= '<a class="cp-files-view' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( (string) $one[0] ) . '" aria-label="' . esc_attr( $one[1] ) . '" title="' . esc_attr( $one[1] ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . mankai_portal_storage_icon( $key ) . '</a>';
	}
	return $html . '</span>';
}

/**
 * The "?" of a Files header and the explanation it opens (the shared hub dialog): what Files is, said once.
 *
 * @return string Escaped markup.
 */
function mankai_portal_storage_header_help() {
	if ( ! function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_start' ) ) {
		return '';
	}
	$title = __( 'How Files works', 'mankai-crm' );
	ob_start();
	echo '<span class="cp-projects-shell-filters-wrap cp-files-help">';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-files-header-round" id="cp-files-help-toggle" aria-expanded="false" aria-controls="cp-files-help" aria-haspopup="dialog" aria-label="' . esc_attr( $title ) . '" title="' . esc_attr( $title ) . '">';
	echo mankai_portal_storage_icon( 'help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</button>';
	mankai_admin_portal_echo_shell_filters_dialog_start( 'cp-files-help', 'cp-files-help-title', $title );
	// The dialog's own title shows only on a narrow screen (a bottom sheet); as a pop-up it needs this one.
	echo '<p class="cp-files-help__title">' . esc_html( $title ) . '</p>';
	echo '<ul class="cp-files-help__list">';
	foreach ( mankai_portal_storage_help_lines() as $line ) {
		echo '<li>' . esc_html( $line ) . '</li>';
	}
	echo '</ul>';
	mankai_admin_portal_echo_shell_filters_dialog_end();
	echo '</span>';
	mankai_admin_portal_print_shell_filters_dialog_script( 'cp-files-help-toggle', 'cp-files-help' );
	return (string) ob_get_clean();
}

/**
 * What Files is and is not, in plain lines, for the "?".
 *
 * @return string[]
 */
function mankai_portal_storage_help_lines() {
	return array(
		__( 'Everything here is stored privately, not on your website: gallery photos and videos, print files, files sent in messages, and uploads such as form files and receipts.', 'mankai-crm' ),
		__( 'Each photo or video keeps its original. Thumbnails and previews are smaller copies made from it, and a file\'s size here includes them.', 'mankai-crm' ),
		__( 'The files are counted in the background, so these pages open fast. The header says when they were last counted; Count again counts them now.', 'mankai-crm' ),
		__( 'Server disk is the free space your server reports for its whole disk. On shared hosting that is the whole machine, not your plan\'s limit. Press Plan size on the Storage tile to type your plan\'s size in, and the tile shows what is left of it.', 'mankai-crm' ),
		__( 'Left behind means a folder nothing in the CRM points to any more, such as the files of a deleted conversation. Nothing is ever deleted for you: Clean out lists it, and you tick what should go.', 'mankai-crm' ),
		/* translators: %d: a number of days, e.g. 30 */
		sprintf( __( 'Held means a proof taken out of a gallery after the client picked. It stays stored until you delete it in the gallery, or until a delivered gallery has been closed for %d days.', 'mankai-crm' ), defined( 'MANKAI_GALLERY_HELD_DAYS' ) ? (int) MANKAI_GALLERY_HELD_DAYS : 30 ),
	);
}

/**
 * The one calm line at the top of a screen under the Files home: where you are, then what is here.
 *
 * @param array<int,array{0:string,1:string}> $path  The levels above this screen, top first: label and address.
 * @param string[]                            $facts What is here, each already escaped ("<b>10</b> galleries");
 *                                                   a fact may hold a status pill (span) or a link.
 * @param bool                                $live  On a list that redraws in place: its links load in place.
 * @return void
 */
function mankai_portal_storage_echo_summary( array $path, array $facts, $live = false ) {
	echo '<p class="cp-files-summary"' . ( $live ? ' data-cp-live-links' : '' ) . '>';
	if ( $path ) {
		echo '<span class="cp-files-summary__path">';
		foreach ( $path as $level ) {
			echo '<a class="cp-files-summary__up" href="' . esc_url( (string) $level[1] ) . '">' . esc_html( (string) $level[0] ) . '</a>';
			echo mankai_portal_storage_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		}
		echo '</span>';
	}
	$allowed = array(
		'b'    => array(),
		'span' => array( 'class' => true ),
		'a'    => array(
			'class' => true,
			'href'  => true,
		),
	);
	foreach ( $facts as $fact ) {
		if ( '' !== (string) $fact ) {
			echo '<span class="cp-files-summary__fact">' . wp_kses( (string) $fact, $allowed ) . '</span>';
		}
	}
	echo '</p>';
}

/**
 * Open the records table of a Files screen: flat on the page, hairline rows.
 *
 * @param array<string,array<string,mixed>> $columns Column key => label (string; '' with sr for a column that
 *                                                   only screen readers name), num (bool: right-aligned
 *                                                   figures), html (string: escaped header content instead of
 *                                                   the label, such as a column filter or a sort link).
 * @param string                            $label   What the table lists, for screen readers.
 * @param bool                              $live    On a list that redraws in place: the headings' links
 *                                                   (a sort) load in place.
 * @return void
 */
function mankai_portal_storage_table_open( array $columns, $label, $live = false ) {
	echo '<div class="cp-records"><table class="cp-records-table" aria-label="' . esc_attr( (string) $label ) . '"><thead' . ( $live ? ' data-cp-live-links' : '' ) . '><tr>';
	foreach ( $columns as $key => $column ) {
		$class = 'cp-records-table__th cp-records-table__th--' . sanitize_html_class( (string) $key ) . ( empty( $column['num'] ) ? '' : ' is-num' );
		echo '<th scope="col" class="' . esc_attr( $class ) . '">';
		if ( isset( $column['html'] ) ) {
			echo $column['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller (a column filter, a sort link).
		} elseif ( ! empty( $column['sr'] ) ) {
			echo '<span class="screen-reader-text">' . esc_html( (string) $column['sr'] ) . '</span>';
		} else {
			echo esc_html( (string) ( $column['label'] ?? '' ) );
		}
		echo '</th>';
	}
	echo '</tr></thead><tbody>';
}

/**
 * Close the records table.
 *
 * @return void
 */
function mankai_portal_storage_table_close() {
	echo '</tbody></table></div>';
}

/**
 * A column heading that sorts: a link that sorts by this column, or turns the order round when it already does.
 *
 * @param string $label    The heading.
 * @param string $key      The column's sort key (what the query calls it).
 * @param string $order    The sort key in force.
 * @param string $dir      asc or desc, in force.
 * @param string $base_url The list's address without order and dir.
 * @return string Escaped markup for a column's 'html'.
 */
function mankai_portal_storage_sort_heading( $label, $key, $order, $dir, $base_url ) {
	$on   = ( (string) $key === (string) $order );
	$next = ( $on && 'desc' === $dir ) ? 'asc' : 'desc';
	$url  = add_query_arg(
		array(
			'order' => (string) $key,
			'dir'   => $next,
		),
		(string) $base_url
	);
	$html = '<a class="cp-records-table__sort' . ( $on ? ' is-on is-' . esc_attr( 'asc' === $dir ? 'asc' : 'desc' ) : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( (string) $label );
	return $html . '<svg class="cp-records-table__sort-arrow" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 5v14M6 13l6 6 6-6"/></svg></a>';
}

/**
 * The pages under a records table (the shared numbered pagination).
 *
 * @param int    $total    Rows in all.
 * @param int    $per_page Rows a page.
 * @param int    $page     The page shown.
 * @param string $base_url The list's address with its filters and without the page.
 * @param string $noun     What the rows are, plural ("galleries").
 * @return void
 */
function mankai_portal_storage_echo_pages( $total, $per_page, $page, $base_url, $noun ) {
	if ( ! function_exists( 'mankai_ap_render_list_pagination_bar' ) ) {
		return;
	}
	$max = max( 1, (int) ceil( (int) $total / max( 1, (int) $per_page ) ) );
	echo '<div class="cp-files-pages">';
	mankai_ap_render_list_pagination_bar(
		array(
			'paged'            => min( $max, max( 1, (int) $page ) ),
			'per_page'         => (int) $per_page,
			'total_items'      => (int) $total,
			'max_pages'        => $max,
			'aria_label'       => __( 'Pages', 'mankai-crm' ),
			'item_label'       => (string) $noun,
			'list_url'         => (string) $base_url,
			'page_arg'         => 'cp_files_page',
			'show_when_single' => true,
		)
	);
	echo '</div>';
}

/**
 * Print the script that fills the small pictures, with what it needs. Once a page.
 *
 * @return void
 */
function mankai_portal_storage_print_thumbs_script() {
	mankai_portal_print_script_file(
		'mankai-files-thumbs',
		'assets/js/files-thumbs.js',
		array(
			'mankaiFilesThumbs' => array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mankai_portal_storage' ),
				'action'  => 'mankai_portal_storage_thumbs',
				'batch'   => MANKAI_PORTAL_STORAGE_THUMBS_PER_REQUEST,
			),
		)
	);
}
