<?php
/**
 * Staff Messages workspace page: the query-string request and the detail column.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the workspace request from the query string: the search text, the bucket and the page number.
 *
 * @return array{search: string, bucket: string, page: int}
 */
function mankai_conv_staff_workspace_request() {
	$search = mankai_request_get_text( 'cp_conv_search' );
	if ( '' === $search ) {
		$search = mankai_request_get_text( 'csearch' );
	}
	$bucket = mankai_request_get_key( 'bucket' );
	if ( '' === $bucket && mankai_request_has_get( 'cp_conv_status' ) ) {
		$legacy = mankai_request_get_key( 'cp_conv_status' );
		$map    = array(
			'closed' => 'closed',
			'open'   => 'needs_reply',
		);
		$bucket = isset( $map[ $legacy ] ) ? $map[ $legacy ] : 'all';
	}
	$bucket = mankai_conv_staff_bucket_normalize( $bucket );

	$page = mankai_request_get_int( 'cp_conv_paged', 1 );
	if ( $page < 1 ) {
		$page = 1;
	}

	return array(
		'search' => $search,
		'bucket' => $bucket,
		'page'   => $page,
	);
}

/**
 * Echoes the detail column: the selected conversation's pane, or the prompt to select one.
 *
 * @param int $selected Selected conversation ID, or 0.
 * @return void
 */
function mankai_conv_staff_workspace_echo_detail( $selected ) {
	echo '<section class="cp-conv-workspace__detail" data-cp-conv-detail="1" aria-live="polite">';
	if ( $selected ) {
		mankai_conv_staff_workspace_echo_pane( $selected );
	} else {
		echo '<div class="cp-conv-workspace__empty empty-state">';
		if ( function_exists( 'mankai_illust_echo' ) ) {
			mankai_illust_echo( 'new-message', array( 'placement' => 'empty' ) );
		}
		echo '<p class="cp-conv-workspace__empty-title">' . esc_html__( 'Select a conversation', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-conv-workspace__empty-text">' . esc_html__( 'The thread opens here. Filters and search stay where they are.', 'mankai-crm' ) . '</p>';
		echo '</div>';
	}
	echo '</section>';
}
