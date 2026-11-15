<?php
/**
 * One step of a confirmed export or erase, run the way WordPress's own Tools screens run it.
 *
 * WordPress works through its exporters and erasers one page at a time, each call answered by the filter
 * wp_privacy_personal_data_export_page or wp_privacy_personal_data_erasure_page. Those filters are where
 * WordPress itself collects the pages into the export file (a zip, with the same layout the Tools screen
 * gives), emails the download link, marks the request completed and, for an erase, sends its "request
 * fulfilled" notice. These functions run exactly one exporter or eraser page, hand its answer to that filter,
 * and report where the walk goes next, so the pane can drive it (assets/js/client-privacy.js) with core's own
 * hooks and files untouched. The step is only run for a request the person confirmed
 * (mankai_privacy_client_confirmed_request()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One registered exporter or eraser, checked the way WordPress checks it before it calls it.
 *
 * @param string $kind export or erase.
 * @param int    $index Position in WordPress's list, from 1.
 * @param int    $page  Page, from 1.
 * @return array{key:string,label:string,callback:callable,total:int}|WP_Error
 */
function mankai_privacy_client_step_unit( $kind, $index, $page ) {
	if ( 'export' === $kind ) {
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		$units = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as its Export Personal Data screen applies it.
	} else {
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		$units = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as its Erase Personal Data screen applies it.
	}
	$units = is_array( $units ) ? $units : array();
	$total = count( $units );
	if ( $total < 1 || $index < 1 || $index > $total || $page < 1 ) {
		return new WP_Error( 'bad_step', __( 'That step is out of range, so nothing was done.', 'mankai-crm' ) );
	}
	$keys  = array_keys( $units );
	$key   = $keys[ $index - 1 ];
	$unit  = $units[ $key ];
	$label = is_array( $unit ) ? (string) ( $unit[ 'export' === $kind ? 'exporter_friendly_name' : 'eraser_friendly_name' ] ?? $key ) : (string) $key;
	if ( ! is_array( $unit ) || ! isset( $unit['callback'] ) || ! is_callable( $unit['callback'] ) ) {
		/* translators: %s: the name of one kind of data. */
		return new WP_Error( 'bad_unit', sprintf( __( 'The tool for "%s" is not working, so nothing was done.', 'mankai-crm' ), $label ) );
	}
	return array(
		'key'      => (string) $key,
		'label'    => $label,
		'callback' => $unit['callback'],
		'total'    => $total,
	);
}

/**
 * Where the walk goes after a step.
 *
 * @param int    $index Exporter or eraser just run.
 * @param int    $page  Page just run.
 * @param int    $total How many there are.
 * @param bool   $done  Whether that exporter or eraser has no more pages.
 * @param string $label Its name.
 * @return array<string,mixed>
 */
function mankai_privacy_client_step_result( $index, $page, $total, $done, $label ) {
	return array(
		'finished'   => $done && $index >= $total,
		'next_index' => $done ? $index + 1 : $index,
		'next_page'  => $done ? 1 : $page + 1,
		'index'      => $index,
		'total'      => $total,
		'label'      => $label,
	);
}

/**
 * Runs one exporter page for a confirmed export request. The last page of the last exporter makes
 * WordPress build the zip and email the person the link (the request then reads as completed).
 *
 * @param WP_User_Request $request A confirmed export request.
 * @param int             $index   Exporter, from 1.
 * @param int             $page    Page, from 1.
 * @return array<string,mixed>|WP_Error
 */
function mankai_privacy_client_export_step( $request, $index, $page ) {
	$unit = mankai_privacy_client_step_unit( 'export', $index, $page );
	if ( is_wp_error( $unit ) ) {
		return $unit;
	}
	$response = call_user_func( $unit['callback'], $request->email, $page );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( ! is_array( $response ) || ! isset( $response['data'] ) || ! is_array( $response['data'] ) || ! array_key_exists( 'done', $response ) ) {
		/* translators: %s: the name of one kind of data. */
		return new WP_Error( 'bad_answer', sprintf( __( 'The tool for "%s" gave an answer WordPress cannot use, so the export was not sent.', 'mankai-crm' ), $unit['label'] ) );
	}
	/** This filter is documented in wp-admin/includes/ajax-actions.php */
	$response = apply_filters( 'wp_privacy_personal_data_export_page', $response, $index, $request->email, $page, $request->ID, true, $unit['key'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter: it builds the export file and emails the link.
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	return mankai_privacy_client_step_result( $index, $page, $unit['total'], ! empty( $response['done'] ), $unit['label'] );
}

/**
 * Runs one eraser page for a confirmed erase request. The last page of the last eraser makes WordPress mark the
 * request completed and email the person its "request fulfilled" notice.
 *
 * @param WP_User_Request $request A confirmed erase request.
 * @param int             $index   Eraser, from 1.
 * @param int             $page    Page, from 1.
 * @return array<string,mixed>|WP_Error What was removed and kept by this step, and where the walk goes next.
 */
function mankai_privacy_client_erase_step( $request, $index, $page ) {
	$unit = mankai_privacy_client_step_unit( 'erase', $index, $page );
	if ( is_wp_error( $unit ) ) {
		return $unit;
	}
	$response = call_user_func( $unit['callback'], $request->email, $page );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( ! is_array( $response ) || ! isset( $response['messages'] ) || ! is_array( $response['messages'] ) || ! array_key_exists( 'done', $response ) || ! array_key_exists( 'items_removed', $response ) || ! array_key_exists( 'items_retained', $response ) ) {
		/* translators: %s: the name of one kind of data. */
		return new WP_Error( 'bad_answer', sprintf( __( 'The tool for "%s" gave an answer WordPress cannot use, so the erase stopped here. Nothing after this step was erased.', 'mankai-crm' ), $unit['label'] ) );
	}
	/** This filter is documented in wp-admin/includes/ajax-actions.php */
	$response = apply_filters( 'wp_privacy_personal_data_erasure_page', $response, $index, $request->email, $page, $request->ID, $unit['key'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter: it completes the request and sends the fulfilled notice.
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$result             = mankai_privacy_client_step_result( $index, $page, $unit['total'], ! empty( $response['done'] ), $unit['label'] );
	$result['removed']  = ! empty( $response['items_removed'] );
	$result['retained'] = ! empty( $response['items_retained'] );
	$result['messages'] = array_values( array_map( 'wp_strip_all_tags', array_map( 'strval', $response['messages'] ) ) );
	if ( $result['finished'] ) {
		// WordPress sets this once its "request fulfilled" email went out.
		$result['notified'] = (bool) get_post_meta( $request->ID, '_wp_user_notified', true );
	}
	return $result;
}
