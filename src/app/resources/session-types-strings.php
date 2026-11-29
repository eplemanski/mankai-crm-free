<?php
/**
 * Resource `session-types`, its words: everything the Session types list and its Select bar print or say that is not
 * in the data, each the same call the page makes (renderer.php, list-filters.php, bulk-archive.php and
 * src/shell/list-select.php, whose script's words came from window.mankaiListSelect).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `strings`.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_session_types_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Session types', 'mankai-crm' ),
			'subtitle'             => __( 'Used on booking forms and sessions - pricing, duration, and defaults per offering.', 'mankai-crm' ),
			'search'               => __( 'Search', 'mankai-crm' ),
			'search_label'         => __( 'Search session types', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search session types…', 'mankai-crm' ),
			'new_long'             => __( '+ New Session Type', 'mankai-crm' ),
			'select'               => __( 'Select', 'mankai-crm' ),
			'cancel'               => __( 'Cancel', 'mankai-crm' ),
			'more'                 => __( 'More', 'mankai-crm' ),
			'col_type'             => __( 'Session type', 'mankai-crm' ),
			'col_price'            => __( 'Base price', 'mankai-crm' ),
			'col_duration'         => __( 'Duration', 'mankai-crm' ),
			'col_location'         => __( 'Location', 'mankai-crm' ),
			'col_booking'          => __( 'Booking link', 'mankai-crm' ),
			'col_status'           => __( 'Status', 'mankai-crm' ),
			'col_actions'          => __( 'Actions', 'mankai-crm' ),
			'col_offering'         => __( 'Offering', 'mankai-crm' ),
			'edit'                 => __( 'Edit', 'mankai-crm' ),
			'copy_link'            => __( 'Copy link', 'mankai-crm' ),
			'copied'               => __( 'Copied!', 'mankai-crm' ),
			'no_color'             => __( 'No color', 'mankai-crm' ),
			'empty_title'          => __( 'No session types yet', 'mankai-crm' ),
			'empty_text'           => __( 'Session types are the packages you offer - each one sets the price, duration, deposit, and gallery rules. Booking, quotes, and galleries all build on them.', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No session types match your filters', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
			'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
			'load_failed'          => __( 'The session types could not be loaded.', 'mankai-crm' ),
			'selection'            => __( 'Selection', 'mankai-crm' ),
			'select_all'           => __( 'Select all', 'mankai-crm' ),
			'deselect_all'         => __( 'Deselect all', 'mankai-crm' ),
			'select_items'         => __( 'Select items', 'mankai-crm' ),
			/* translators: %d: how many items are picked */
			'selected'             => __( '%d selected', 'mankai-crm' ),
			'working'              => __( 'Working…', 'mankai-crm' ),
			'done'                 => __( 'Done', 'mankai-crm' ),
			'not_done'             => __( 'Not done', 'mankai-crm' ),
			'failed'               => __( 'Couldn’t reach the site. Check your connection and try again.', 'mankai-crm' ),
			/* translators: %d: how many picked items were left as they were */
			'partial'              => __( '%d couldn’t be changed.', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'session-types' ) )
	);
}
