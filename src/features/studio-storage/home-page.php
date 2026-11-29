<?php
/**
 * Files home (route studio-storage): where the space goes, what was added lately, and the folders.
 *
 * Top to bottom: the page header (Files, when the files were counted, Count again, "?", All files); a row of
 * tiles (Storage, then Photos, Videos, Documents, Other) with the clean-out card at its right end; then Recent
 * files, one line per upload, beside Folders. Every figure comes from the index (index-query.php), so the page
 * never walks the disk; while a count is still running the page says so and its script carries it on
 * (assets/js/files-home.js). The cards are home-cards.php. Styles: assets/css/surfaces/files-home.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Files home.
 *
 * @return void
 */
function mankai_portal_storage_home_page() {
	$progress = mankai_portal_storage_index_refresh( 1.5 );
	$totals   = mankai_portal_storage_totals();

	mankai_portal_storage_home_command_bar( $progress );
	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-home-page">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Files', 'mankai-crm' ) . '</h1>';
	if ( $progress['running'] ) {
		mankai_portal_storage_home_echo_counting( $progress );
	}
	echo '<div class="cp-files-home">';
	echo '<section class="cp-files-tiles" aria-label="' . esc_attr__( 'Where the space goes', 'mankai-crm' ) . '">';
	mankai_portal_storage_home_echo_storage_tile( $totals );
	foreach ( mankai_portal_storage_kinds() as $kind => $label ) {
		mankai_portal_storage_home_echo_kind_tile( $kind, $label, $totals );
	}
	echo '</section>';
	mankai_portal_storage_home_echo_clean_card( mankai_portal_storage_clean_summary() );
	mankai_portal_storage_home_echo_recent_card( mankai_portal_storage_recent_uploads( 18 ) );
	mankai_portal_storage_home_echo_folders_card( $totals );
	echo '</div></div>';

	mankai_portal_storage_print_thumbs_script();
	mankai_portal_print_script_file(
		'mankai-files-home',
		'assets/js/files-home.js',
		array(
			'mankaiFilesHome' => array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'mankai_portal_storage' ),
				'action'   => 'mankai_portal_storage_scan_step',
				'counting' => (bool) $progress['running'],
				'plan'     => mankai_portal_storage_plan_script_data(),
				'i18n'     => array(
					/* translators: {percent} is replaced by how far the count of the files is; keep it as it is */
					'counting' => __( 'Counting your files… {percent}%', 'mankai-crm' ),
					'failed'   => __( 'The count stopped. Reload the page to carry on.', 'mankai-crm' ),
				),
			),
		),
		array( 'mankai-files-thumbs' )
	);
}

/**
 * Queue the page header: the title on the left; on the right when the files were counted, Count again, the
 * search and All files (once that screen exists), and the "?".
 *
 * @param array<string,mixed> $progress From mankai_portal_storage_index_refresh().
 * @return void
 */
function mankai_portal_storage_home_command_bar( array $progress ) {
	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--files-hub cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="studio-storage">';
	echo '<div class="cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked">';
	echo '<div class="cp-hub-shell-row cp-hub-shell-row--title"><div class="cp-projects-shell-title-rail">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-projects-shell-heading-row"><span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html__( 'Files', 'mankai-crm' ) . '</span></span>';
	echo '</div>';

	echo '<div class="cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions">';
	echo '<span class="cp-files-counted" id="cp-files-counted">' . esc_html( mankai_portal_storage_counted_words( $progress ) ) . '</span>';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-files-header-round" id="cp-files-recount" aria-label="' . esc_attr__( 'Count again', 'mankai-crm' ) . '" title="' . esc_attr__( 'Count again', 'mankai-crm' ) . '">';
	echo mankai_portal_storage_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</button>';
	echo mankai_portal_storage_header_help(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	if ( mankai_portal_storage_view_exists( 'all' ) ) {
		echo mankai_portal_storage_header_link( __( 'All files', 'mankai-crm' ), mankai_portal_storage_url( 'all' ), '', array( 'primary' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	}
	echo '</div>';

	echo '</div></div></div></div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	mankai_admin_portal_set_context_command_bar( (string) ob_get_clean() );
}

/**
 * "Counted 12 minutes ago", or that the count is running.
 *
 * @param array<string,mixed> $progress From mankai_portal_storage_index_refresh().
 * @return string
 */
function mankai_portal_storage_counted_words( array $progress ) {
	if ( ! empty( $progress['running'] ) ) {
		/* translators: %d: how far the count of the files is, in percent */
		return sprintf( __( 'Counting your files… %d%%', 'mankai-crm' ), (int) $progress['percent'] );
	}
	$counted = (int) ( $progress['counted'] ?? 0 );
	if ( ! $counted ) {
		return '';
	}
	if ( time() - $counted < MINUTE_IN_SECONDS ) {
		return __( 'Counted just now', 'mankai-crm' );
	}
	/* translators: %s: how long ago the files were counted, e.g. "12 mins ago" */
	return sprintf( __( 'Counted %s', 'mankai-crm' ), mankai_portal_time_ago( $counted, time() ) );
}

/**
 * The line across the top while the first count is still running: the figures below grow until it is done.
 *
 * @param array<string,mixed> $progress From mankai_portal_storage_index_refresh().
 * @return void
 */
function mankai_portal_storage_home_echo_counting( array $progress ) {
	echo '<div class="cp-files-counting" id="cp-files-counting" role="status">';
	echo '<span class="cp-files-counting__words" id="cp-files-counting-words">' . esc_html( mankai_portal_storage_counted_words( $progress ) ) . '</span>';
	echo '<span class="cp-files-counting__say">' . esc_html__( 'The figures below fill in as it goes. You can leave this page; the count carries on.', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-files-bar" aria-hidden="true"><i class="cp-files-tone--photo" id="cp-files-counting-bar" style="--cp-files-share:' . esc_attr( (string) (int) $progress['percent'] ) . '%"></i></span>';
	echo '</div>';
}

/**
 * A share as the tiles print it: "98%", "under 1%" for a sliver, "0%" for nothing.
 *
 * @param int $part  Bytes of the part.
 * @param int $whole Bytes of the whole.
 * @return string
 */
function mankai_portal_storage_share_words( $part, $whole ) {
	$part  = (int) $part;
	$whole = (int) $whole;
	if ( $part <= 0 || $whole <= 0 ) {
		return '0%';
	}
	$percent = 100 * $part / $whole;
	if ( $percent < 0.5 ) {
		return __( 'under 1%', 'mankai-crm' );
	}
	return (string) min( 100, max( 1, (int) round( $percent ) ) ) . '%';
}

/**
 * The width of a bar for a share: its percent, never so thin that a real amount disappears.
 *
 * @param int $part  Bytes of the part.
 * @param int $whole Bytes of the whole.
 * @return string A CSS percentage.
 */
function mankai_portal_storage_share_width( $part, $whole ) {
	if ( (int) $part <= 0 || (int) $whole <= 0 ) {
		return '0%';
	}
	return (string) round( min( 100, max( 1.5, 100 * (int) $part / (int) $whole ) ), 2 ) . '%';
}

/**
 * The Storage tile: everything stored, a bar split by kind, and what is left.
 *
 * The CRM knows no plan or limit by itself, so until the studio types its plan's size in (plan-size.php, the
 * button at the end of the tile's first line) the tile never claims "your space": the free figure is the
 * server's own disk, left out when the server will not say, and the bar is what the used space is made of.
 * With a plan's size the last line is what is left of it and the bar is a meter of it.
 *
 * @param array<string,mixed> $totals From mankai_portal_storage_totals().
 * @return void
 */
function mankai_portal_storage_home_echo_storage_tile( array $totals ) {
	$bytes = (int) $totals['bytes'];
	$left  = mankai_portal_storage_plan_left_html( $bytes );
	$whole = max( $bytes, mankai_portal_storage_plan_bytes() );
	echo '<div class="cp-files-tile cp-files-tile--storage">';
	echo '<div class="cp-files-tile__head"><span class="cp-files-circle cp-files-tone--ink">' . mankai_portal_storage_icon( 'disk' ) . '</span>' . esc_html__( 'Storage', 'mankai-crm' ) . mankai_portal_storage_plan_button() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the button is escaped by its helper.
	echo '<div class="cp-files-tile__value">' . esc_html( mankai_studio_storage_format_bytes( $bytes ) ) . '<small>' . esc_html__( 'used', 'mankai-crm' ) . '</small></div>';
	echo '<div class="cp-files-bar cp-files-bar--split' . ( '' !== $left ? ' cp-files-bar--meter' : '' ) . '" aria-hidden="true">';
	foreach ( $totals['kinds'] as $kind => $sum ) {
		if ( (int) $sum['bytes'] > 0 ) {
			echo '<i class="cp-files-tone--' . esc_attr( $kind ) . '" style="--cp-files-share:' . esc_attr( mankai_portal_storage_share_width( (int) $sum['bytes'], $whole ) ) . '"></i>';
		}
	}
	echo '</div>';
	echo '<div class="cp-files-tile__foot">';
	$free = '' === $left ? mankai_portal_storage_disk_free() : 0;
	if ( '' !== $left ) {
		echo '<span>' . wp_kses( $left, array( 'b' => array() ) ) . '</span>';
	} elseif ( $free > 0 ) {
		/* translators: %s: free space on the server's disk, e.g. 1.3 TB */
		echo '<span>' . wp_kses( sprintf( __( 'Server disk: %s free', 'mankai-crm' ), '<b>' . esc_html( mankai_portal_storage_big_bytes( $free ) ) . '</b>' ), array( 'b' => array() ) ) . '</span>';
	} else {
		echo '<span>' . esc_html( mankai_portal_storage_count_words( (int) $totals['items'], 'other' ) ) . '</span>';
	}
	echo '</div></div>';
}

/**
 * What the server reports as free on the disk that holds private storage. 0 when it will not say.
 *
 * @return float Bytes.
 */
function mankai_portal_storage_disk_free() {
	$root = mankai_portal_storage_root();
	$free = ( '' !== $root && function_exists( 'disk_free_space' ) ) ? @disk_free_space( $root ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false where the host hides it.
	return is_numeric( $free ) ? (float) $free : 0.0;
}

/**
 * A size in words that goes up to terabytes (a server's disk).
 *
 * @param float $bytes Size.
 * @return string
 */
function mankai_portal_storage_big_bytes( $bytes ) {
	$bytes = (float) $bytes;
	if ( $bytes >= 1099511627776 ) {
		return (string) round( $bytes / 1099511627776, 1 ) . ' TB';
	}
	if ( $bytes >= 1073741824 ) {
		return (string) round( $bytes / 1073741824, 1 ) . ' GB';
	}
	return mankai_studio_storage_format_bytes( (int) $bytes );
}

/**
 * One kind's tile: its size, its share of everything as a small solid bar, how many there are. It opens All
 * files on that kind once that screen exists.
 *
 * @param string              $kind   photo, video, document or other.
 * @param string              $label  Its name.
 * @param array<string,mixed> $totals From mankai_portal_storage_totals().
 * @return void
 */
function mankai_portal_storage_home_echo_kind_tile( $kind, $label, array $totals ) {
	$sum  = $totals['kinds'][ $kind ] ?? array(
		'items' => 0,
		'bytes' => 0,
	);
	$link = mankai_portal_storage_view_exists( 'all' );
	echo $link ? '<a class="cp-files-tile" href="' . esc_url( mankai_portal_storage_url( 'all', array( 'kind' => $kind ) ) ) . '">' : '<div class="cp-files-tile">';
	echo '<div class="cp-files-tile__head"><span class="cp-files-circle cp-files-tone--' . esc_attr( $kind ) . '">' . mankai_portal_storage_icon( $kind ) . '</span>' . esc_html( $label ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<div class="cp-files-tile__value">' . esc_html( mankai_studio_storage_format_bytes( (int) $sum['bytes'] ) ) . '</div>';
	echo '<div class="cp-files-bar" aria-hidden="true"><i class="cp-files-tone--' . esc_attr( $kind ) . '" style="--cp-files-share:' . esc_attr( mankai_portal_storage_share_width( (int) $sum['bytes'], (int) $totals['bytes'] ) ) . '"></i></div>';
	echo '<div class="cp-files-tile__foot"><span>' . esc_html( mankai_portal_storage_count_words( (int) $sum['items'], $kind ) ) . '</span><span>' . esc_html( mankai_portal_storage_share_words( (int) $sum['bytes'], (int) $totals['bytes'] ) ) . '</span></div>';
	echo $link ? '</a>' : '</div>';
}
