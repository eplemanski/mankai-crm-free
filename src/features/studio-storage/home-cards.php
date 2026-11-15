<?php
/**
 * Files home: the three cards under and beside the tiles (home-page.php).
 *
 * "Time to clean out?" says in figures what the index found (index-clean.php) and its Review button opens the
 * Clean out screen (clean-page.php); it deletes nothing. Recent files lists what was added lately, one line per upload: a
 * gallery upload is hundreds of files at once, and a list of single files would only ever show the tail of the
 * last one. Folders lists the four areas with their sizes and the biggest folders right now.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The head of a home card: a solid icon circle, the title, one line about it, and a pill link on the right.
 *
 * @param string $icon  Icon name (mankai_portal_storage_icon()).
 * @param string $tone  The circle's colour (a cp-files-tone-- name).
 * @param string $title The card's title.
 * @param string $desc  One line under it.
 * @param string $link  Escaped markup of the pill on the right; '' for none.
 * @return void
 */
function mankai_portal_storage_home_echo_card_head( $icon, $tone, $title, $desc, $link = '' ) {
	echo '<header class="cp-files-card__head">';
	echo '<span class="cp-files-circle cp-files-tone--' . esc_attr( $tone ) . '">' . mankai_portal_storage_icon( $icon ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<div class="cp-files-card__heading"><h2 class="cp-files-card__title">' . esc_html( $title ) . '</h2>';
	echo '<p class="cp-files-card__desc">' . esc_html( $desc ) . '</p></div>';
	echo $link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
	echo '</header>';
}

/**
 * A pill link for a card head or a card's action.
 *
 * @param string $label The words.
 * @param string $url   Where it goes.
 * @param bool   $blue  The card's main action.
 * @return string Escaped markup; '' without a URL.
 */
function mankai_portal_storage_home_pill( $label, $url, $blue = false ) {
	if ( '' === (string) $url ) {
		return '';
	}
	return '<a class="cp-files-pill' . ( $blue ? ' cp-files-pill--blue' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . mankai_portal_storage_icon( 'chevron' ) . '</a>';
}

/**
 * The clean-out card, at the right end of the tiles: not a figure of its own, a question. It names what
 * Clean out lists: what is left over, the closed galleries, and the photos galleries hold (held.php).
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return void
 */
function mankai_portal_storage_home_echo_clean_card( array $clean ) {
	$safe   = (int) $clean['safe_bytes'];
	$closed = (int) $clean['closed']['galleries'];
	$held   = mankai_portal_storage_held_summary();
	echo '<section class="cp-files-card cp-files-clean" aria-labelledby="cp-files-clean-title">';
	if ( $safe <= 0 && $closed <= 0 && $held['photos'] <= 0 ) {
		echo '<span class="cp-files-circle cp-files-tone--green">' . mankai_portal_storage_icon( 'check' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		echo '<h2 class="cp-files-clean__title" id="cp-files-clean-title">' . esc_html__( 'Nothing to clean out', 'mankai-crm' ) . '</h2>';
		echo '<p class="cp-files-clean__text">' . esc_html__( 'Your files match your records. Nothing is left over.', 'mankai-crm' ) . '</p>';
		echo '</section>';
		return;
	}
	echo '<span class="cp-files-circle cp-files-tone--amber">' . mankai_portal_storage_icon( 'sparkle' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<h2 class="cp-files-clean__title" id="cp-files-clean-title">' . esc_html__( 'Time to clean out?', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-files-clean__text">';
	if ( $safe > 0 ) {
		/* translators: %s: a size, e.g. 64 MB */
		echo wp_kses( sprintf( __( '%s is left over and safe to clear.', 'mankai-crm' ), '<b>' . esc_html( mankai_studio_storage_format_bytes( $safe ) ) . '</b>' ), array( 'b' => array() ) ) . ' ';
	}
	if ( $closed > 0 ) {
		$size = '<b>' . esc_html( mankai_studio_storage_format_bytes( (int) $clean['closed']['bytes'] ) ) . '</b>';
		/* translators: 1: number of galleries past their closing date, 2: their size, e.g. 65 MB */
		echo wp_kses( sprintf( _n( '%1$s closed gallery holds %2$s.', '%1$s closed galleries hold %2$s.', $closed, 'mankai-crm' ), esc_html( number_format_i18n( $closed ) ), $size ), array( 'b' => array() ) ) . ' ';
	}
	if ( $held['photos'] > 0 ) {
		// Proofs taken out of galleries and still stored (held.php): listed on Clean out, deleted in the gallery.
		$size = '<b>' . esc_html( mankai_studio_storage_format_bytes( $held['bytes'] ) ) . '</b>';
		/* translators: 1: number of held photos, 2: their size, e.g. 12 MB */
		echo wp_kses( sprintf( _n( '%1$s held photo takes %2$s.', '%1$s held photos take %2$s.', $held['photos'], 'mankai-crm' ), esc_html( number_format_i18n( $held['photos'] ) ), $size ), array( 'b' => array() ) );
	}
	echo '</p>';
	echo '<div class="cp-files-clean__go">' . mankai_portal_storage_home_pill( __( 'Review', 'mankai-crm' ), mankai_portal_storage_url( 'clean' ), true ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	echo '</section>';
}

/**
 * Recent files: what was added lately, one line per upload.
 *
 * @param array<int,array<string,mixed>> $uploads From mankai_portal_storage_recent_uploads().
 * @return void
 */
function mankai_portal_storage_home_echo_recent_card( array $uploads ) {
	echo '<section class="cp-files-card cp-files-recent">';
	mankai_portal_storage_home_echo_card_head(
		'clock',
		'blue',
		__( 'Recent files', 'mankai-crm' ),
		__( 'What was added lately, one line per upload', 'mankai-crm' ),
		mankai_portal_storage_view_exists( 'all' ) ? mankai_portal_storage_home_pill( __( 'All files', 'mankai-crm' ), mankai_portal_storage_url( 'all' ) ) : ''
	);
	if ( ! $uploads ) {
		echo '<p class="cp-files-empty">' . esc_html__( 'Nothing yet. Photos you add to a gallery, files sent in messages and uploads show up here.', 'mankai-crm' ) . '</p></section>';
		return;
	}
	echo '<table class="cp-files-flat"><thead><tr>';
	echo '<th scope="col">' . esc_html__( 'Files', 'mankai-crm' ) . '</th><th scope="col">' . esc_html__( 'In', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="is-num">' . esc_html__( 'Size', 'mankai-crm' ) . '</th><th scope="col">' . esc_html__( 'Added', 'mankai-crm' ) . '</th>';
	echo '</tr></thead><tbody data-cp-files-fit="rows">';
	$areas = mankai_portal_storage_areas();
	foreach ( $uploads as $upload ) {
		mankai_portal_storage_home_echo_recent_row( $upload, $areas );
	}
	echo '</tbody></table></section>';
}

/**
 * One upload's row: up to three of its small pictures, what it holds and its first names, the folder and its
 * area, the size, and when.
 *
 * @param array<string,mixed>               $upload One entry of mankai_portal_storage_recent_uploads().
 * @param array<string,array<string,mixed>> $areas  mankai_portal_storage_areas().
 * @return void
 */
function mankai_portal_storage_home_echo_recent_row( array $upload, array $areas ) {
	$sample = (array) $upload['sample'];
	$one    = 1 === (int) $upload['items'] && $sample;
	$names  = array();
	foreach ( $sample as $item ) {
		$names[] = (string) $item['name'];
	}
	$title = $one ? (string) $sample[0]['name'] : mankai_portal_storage_kinds_words( (array) $upload['kinds'] );
	$more  = (int) $upload['items'] - min( 2, count( $names ) );
	$sub   = implode( ', ', array_slice( $names, 0, 2 ) );
	if ( $one ) {
		$sub = mankai_portal_storage_item_about( $sample[0] );
	} elseif ( $more > 0 ) {
		/* translators: 1: the first file names of an upload, 2: how many more files it holds */
		$sub = sprintf( __( '%1$s and %2$s more', 'mankai-crm' ), $sub, number_format_i18n( $more ) );
	}
	$folder = mankai_portal_storage_folder_identity( $upload );
	$where  = ( 'message' === $upload['area'] && '' !== $folder['client_name'] )
		/* translators: %s: a client's name */
		? sprintf( __( 'Chat with %s', 'mankai-crm' ), $folder['client_name'] )
		: $folder['name'];
	$when  = mankai_portal_storage_when_words( (int) $upload['newest'] );
	$stack = array_values( array_filter( $sample, 'mankai_portal_storage_has_preview' ) );
	$stack = $stack ? $stack : array_slice( $sample, 0, 1 );

	echo '<tr>';
	// Several pictures of one upload overlap as circles; a single file keeps its tile.
	echo '<td><span class="cp-files-file"><span class="cp-files-stack' . ( count( $stack ) > 1 ? ' cp-files-stack--many' : '' ) . '">';
	foreach ( $stack as $item ) {
		echo mankai_portal_storage_thumb_html( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	}
	echo '</span><span class="cp-files-file__text"><span class="cp-files-file__name">' . esc_html( $title ) . '</span>';
	echo '<span class="cp-files-file__sub">' . esc_html( $sub ) . '</span></span></span></td>';
	echo '<td><span class="cp-files-where">';
	echo '' !== $folder['url']
		? '<a class="cp-files-where__folder" href="' . esc_url( $folder['url'] ) . '">' . esc_html( $where ) . '</a>'
		: '<span class="cp-files-where__folder">' . esc_html( $where ) . '</span>';
	echo '<span class="cp-files-where__area"><i class="cp-files-dot cp-files-tone--' . esc_attr( (string) $upload['area'] ) . '"></i>' . esc_html( (string) ( $areas[ $upload['area'] ]['label'] ?? '' ) ) . '</span></span></td>';
	echo '<td class="is-num cp-files-strong">' . esc_html( mankai_studio_storage_format_bytes( (int) $upload['bytes'] ) ) . '</td>';
	echo '<td><time class="cp-files-where" datetime="' . esc_attr( gmdate( 'c', (int) $upload['newest'] ) ) . '" title="' . esc_attr( $when['full'] ) . '"><span>' . esc_html( $when['day'] ) . '</span><span class="cp-files-where__area">' . esc_html( $when['time'] ) . '</span></time></td>';
	echo '</tr>';
}

/**
 * One line about a stored thing: what it is, its pixels and its length ("Photo · 5184 × 3888").
 *
 * @param array<string,mixed> $item An index row.
 * @return string
 */
function mankai_portal_storage_item_about( array $item ) {
	$words = array(
		'photo'    => __( 'Photo', 'mankai-crm' ),
		'video'    => __( 'Video', 'mankai-crm' ),
		'document' => __( 'Document', 'mankai-crm' ),
	);
	$ext   = strtoupper( preg_replace( '/[^a-z0-9]/i', '', (string) ( $item['ext'] ?? '' ) ) );
	/* translators: %s: a file type such as PDF or ZIP */
	$what  = $words[ (string) ( $item['kind'] ?? '' ) ] ?? ( '' !== $ext ? sprintf( __( '%s file', 'mankai-crm' ), $ext ) : __( 'File', 'mankai-crm' ) );
	$parts = array( $what, mankai_studio_storage_format_pixels( (int) ( $item['width'] ?? 0 ), (int) ( $item['height'] ?? 0 ) ) );
	if ( ! empty( $item['duration_ms'] ) ) {
		$parts[] = mankai_studio_storage_format_duration( (int) $item['duration_ms'] );
	}
	return implode( ' · ', array_filter( $parts ) );
}

/**
 * Folders: the four areas with what they hold and their size, then the biggest folders right now.
 *
 * @param array<string,mixed> $totals From mankai_portal_storage_totals().
 * @return void
 */
function mankai_portal_storage_home_echo_folders_card( array $totals ) {
	$areas = mankai_portal_storage_areas();
	echo '<section class="cp-files-card cp-files-folders">';
	mankai_portal_storage_home_echo_card_head( 'folder', 'teal', __( 'Folders', 'mankai-crm' ), __( 'One for every gallery, order and chat', 'mankai-crm' ) );
	echo '<ul class="cp-files-rows" data-cp-files-fit="areas">';
	foreach ( array( 'gallery', 'print', 'message', 'upload' ) as $area ) {
		$sum = $totals['areas'][ $area ];
		/* translators: 1: a count, 2: what is counted ("12", "galleries") */
		$count = sprintf( __( '%1$s %2$s', 'mankai-crm' ), number_format_i18n( (int) $sum['folders'] ), 1 === (int) $sum['folders'] ? $areas[ $area ]['one'] : $areas[ $area ]['many'] );
		mankai_portal_storage_home_echo_folder_row(
			$area,
			(string) $areas[ $area ]['label'],
			'upload' === $area ? mankai_portal_storage_count_words( (int) $sum['items'], 'other' ) : $count,
			'upload' === $area ? __( 'forms, receipts and more', 'mankai-crm' ) : mankai_portal_storage_count_words( (int) $sum['items'], 'other' ),
			(int) $sum['bytes'],
			mankai_portal_storage_url( 'folders', array( 'in' => $area ) )
		);
	}
	echo '</ul>';
	mankai_portal_storage_home_echo_biggest();
	$outside = (int) $totals['areas']['left']['bytes'] + (int) $totals['areas']['system']['bytes'];
	if ( $outside > 0 ) {
		echo '<p class="cp-files-note" data-cp-files-fit="note">';
		/* translators: %s: a size, e.g. 72 MB */
		echo esc_html( sprintf( __( 'Another %s sits outside these folders: leftovers and copies the CRM made.', 'mankai-crm' ), mankai_studio_storage_format_bytes( $outside ) ) );
		echo ' <a class="cp-files-note__link" href="' . esc_url( mankai_portal_storage_url( 'clean' ) ) . '">' . esc_html__( 'See Clean out', 'mankai-crm' ) . '</a>';
		echo '</p>';
	}
	echo '</section>';
}

/**
 * One folder line of the Folders card: a solid folder, the name, what it holds, the size.
 *
 * @param string $area   The area whose colour the folder wears.
 * @param string $name   The folder's name.
 * @param string $count  What it holds, always shown.
 * @param string $detail More about it, shown where there is room.
 * @param int    $bytes  Its size.
 * @param string $url    Where it opens; '' for a line that opens nothing.
 * @return void
 */
function mankai_portal_storage_home_echo_folder_row( $area, $name, $count, $detail, $bytes, $url ) {
	echo '<li>';
	echo '' !== (string) $url ? '<a class="cp-files-row" href="' . esc_url( $url ) . '">' : '<span class="cp-files-row">';
	echo mankai_portal_storage_folder_icon( $area ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<span class="cp-files-row__main"><span class="cp-files-row__title">' . esc_html( $name ) . '</span>';
	echo '<span class="cp-files-row__sub">' . esc_html( $count );
	if ( '' !== (string) $detail ) {
		echo '<span class="cp-files-narrow-hide"> · ' . esc_html( $detail ) . '</span>';
	}
	echo '</span></span>';
	echo '<span class="cp-files-row__size">' . esc_html( mankai_studio_storage_format_bytes( (int) $bytes ) ) . '</span>';
	echo '' !== (string) $url ? mankai_portal_storage_icon( 'chevron' ) . '</a>' : '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</li>';
}

/**
 * "Biggest right now": the largest folders that belong to a gallery, an order or a chat. The page's script
 * shows as many as the window has room for (assets/js/files-home.js).
 *
 * @return void
 */
function mankai_portal_storage_home_echo_biggest() {
	$found = mankai_portal_storage_folders(
		array(
			'area'     => array( 'gallery', 'print', 'message' ),
			'order'    => 'bytes',
			'per_page' => 10,
		)
	);
	if ( ! $found['rows'] ) {
		return;
	}
	echo '<p class="cp-files-label" data-cp-files-fit="label">' . esc_html__( 'Biggest right now', 'mankai-crm' ) . '</p>';
	echo '<ul class="cp-files-rows cp-files-rows--biggest" data-cp-files-fit="biggest">';
	foreach ( $found['rows'] as $folder ) {
		$who = mankai_portal_storage_folder_identity( $folder );
		mankai_portal_storage_home_echo_folder_row(
			(string) $folder['area'],
			$who['name'],
			'' !== $who['client_name'] ? $who['client_name'] : mankai_portal_storage_count_words( (int) $folder['items'], 'other' ),
			'' !== $who['client_name'] ? mankai_portal_storage_count_words( (int) $folder['items'], 'other' ) : '',
			(int) $folder['bytes'],
			$who['url']
		);
	}
	echo '</ul>';
}
