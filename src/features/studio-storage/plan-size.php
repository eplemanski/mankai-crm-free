<?php
/**
 * Files: the size of the studio's hosting plan.
 *
 * The CRM cannot know how much storage a host sells with a plan, so the Storage tile on the Files home says
 * only what is used and what the server's own disk has free. Once the studio types its plan's size in (the
 * tile's "Plan size"), the tile says how much of the plan is left after the files the CRM stores, and its bar
 * becomes a meter of the plan. One option holds the size, in GB. Nothing else reads it and nothing is limited
 * by it: it is a figure for the tile.
 *
 * The question itself is the CRM's shared dialog, asked by assets/js/files-home.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PORTAL_STORAGE_PLAN_OPT    = 'mankai_portal_storage_plan_gb';
const MANKAI_PORTAL_STORAGE_PLAN_MAX_GB = 1048576;

if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_portal_storage_plan_save', 'mankai_portal_storage_ajax_plan_save' );
}

/**
 * Read a typed-in size as GB: "50", "50 GB", "1.5tb", "500 MB", "2,5" and "1,000" are all understood.
 *
 * A comma followed by exactly three digits separates thousands; any other comma is a decimal comma.
 *
 * @param string $typed What was typed.
 * @return float|null GB (0.0 for a typed zero: no plan); null when it cannot be read as a size.
 */
function mankai_portal_storage_plan_parse( $typed ) {
	$typed = strtolower( trim( (string) $typed ) );
	$typed = (string) preg_replace( '/,(?=[0-9]{3}(?![0-9]))/', '', $typed );
	if ( ! preg_match( '/^([0-9]+(?:[.,][0-9]+)?)\s*(mb|gb|tb|m|g|t)?$/', $typed, $m ) ) {
		return null;
	}
	$number = (float) str_replace( ',', '.', $m[1] );
	$unit   = isset( $m[2] ) ? $m[2][0] : 'g';
	if ( 'm' === $unit ) {
		$number /= 1024;
	} elseif ( 't' === $unit ) {
		$number *= 1024;
	}
	return (float) min( MANKAI_PORTAL_STORAGE_PLAN_MAX_GB, $number );
}

/**
 * The plan's size as the studio typed it in.
 *
 * @return float GB; 0.0 when none was typed in.
 */
function mankai_portal_storage_plan_gb() {
	$gb = get_option( MANKAI_PORTAL_STORAGE_PLAN_OPT, 0 );
	return is_numeric( $gb ) ? (float) min( MANKAI_PORTAL_STORAGE_PLAN_MAX_GB, max( 0, (float) $gb ) ) : 0.0;
}

/**
 * The plan's size in bytes.
 *
 * @return int 0 when none was typed in.
 */
function mankai_portal_storage_plan_bytes() {
	return (int) round( mankai_portal_storage_plan_gb() * 1073741824 );
}

/**
 * What the Storage tile says once a plan's size is known: how much is left, or by how much it is passed.
 *
 * @param int $used Bytes the CRM stores.
 * @return string An escaped line; '' when no plan's size was typed in.
 */
function mankai_portal_storage_plan_left_html( $used ) {
	$plan = mankai_portal_storage_plan_bytes();
	if ( $plan <= 0 ) {
		return '';
	}
	$used = (int) $used;
	$size = esc_html( mankai_portal_storage_big_bytes( $plan ) );
	if ( $used > $plan ) {
		/* translators: 1: how far over, e.g. 2.1 GB, 2: the plan's size, e.g. 50 GB */
		return sprintf( esc_html__( '%1$s over your %2$s plan', 'mankai-crm' ), '<b>' . esc_html( mankai_portal_storage_big_bytes( $used - $plan ) ) . '</b>', $size );
	}
	/* translators: 1: what is left, e.g. 49.5 GB, 2: the plan's size, e.g. 50 GB */
	return sprintf( esc_html__( '%1$s left of %2$s', 'mankai-crm' ), '<b>' . esc_html( mankai_portal_storage_big_bytes( $plan - $used ) ) . '</b>', $size );
}

/**
 * The Storage tile's way to the plan's size: a quiet button at the end of its last line.
 *
 * @return string Escaped markup.
 */
function mankai_portal_storage_plan_button() {
	$set   = mankai_portal_storage_plan_gb() > 0;
	$title = __( 'Your hosting plan\'s size', 'mankai-crm' );
	return '<button type="button" class="cp-files-tile__set" id="cp-files-plan" title="' . esc_attr( $title ) . '">' . esc_html( $set ? __( 'Change', 'mankai-crm' ) : __( 'Plan size', 'mankai-crm' ) ) . '</button>';
}

/**
 * What assets/js/files-home.js needs to ask for the plan's size and save it.
 *
 * @return array<string,mixed>
 */
function mankai_portal_storage_plan_script_data() {
	$gb = mankai_portal_storage_plan_gb();
	return array(
		'action' => 'mankai_portal_storage_plan_save',
		'nonce'  => wp_create_nonce( 'mankai_portal_storage_plan' ),
		'value'  => $gb > 0 ? (string) round( $gb, 3 ) : '',
		'i18n'   => array(
			'title'       => __( 'Your hosting plan\'s size', 'mankai-crm' ),
			'message'     => __( 'Type how much storage your hosting plan includes, in GB, and the Storage tile shows what is left after the files the CRM stores (the rest of your website is not counted). Type 0 to stop showing it.', 'mankai-crm' ),
			'placeholder' => __( 'For example 50', 'mankai-crm' ),
			'save'        => __( 'Save', 'mankai-crm' ),
			'cancel'      => __( 'Cancel', 'mankai-crm' ),
			'failed'      => __( 'The size was not saved. Reload the page and try again.', 'mankai-crm' ),
		),
	);
}

/**
 * Save the plan's size from what was typed (0 takes it away). The AJAX handler below and the app's plan
 * operation both save through this.
 *
 * @param string $typed What was typed.
 * @return array{ok:bool,message:string,plan:string} plan is the size in words ('' when none is set now).
 */
function mankai_portal_storage_plan_save( $typed ) {
	$gb = mankai_portal_storage_plan_parse( $typed );
	if ( null === $gb ) {
		return array(
			'ok'      => false,
			'message' => __( 'Type the size as a number of GB, like 50.', 'mankai-crm' ),
			'plan'    => '',
		);
	}
	if ( $gb > 0 ) {
		update_option( MANKAI_PORTAL_STORAGE_PLAN_OPT, $gb, false );
	} else {
		delete_option( MANKAI_PORTAL_STORAGE_PLAN_OPT );
	}
	return array(
		'ok'      => true,
		'message' => '',
		'plan'    => $gb > 0 ? mankai_portal_storage_big_bytes( (float) mankai_portal_storage_plan_bytes() ) : '',
	);
}

/**
 * Save the plan's size (0 takes it away). Answers with the size in words.
 *
 * @return void
 */
function mankai_portal_storage_ajax_plan_save() {
	check_ajax_referer( 'mankai_portal_storage_plan', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'mankai-crm' ) ), 403 );
	}
	$saved = mankai_portal_storage_plan_save( isset( $_POST['size'] ) ? sanitize_text_field( wp_unslash( $_POST['size'] ) ) : '' );
	if ( ! $saved['ok'] ) {
		wp_send_json_error( array( 'message' => $saved['message'] ), 400 );
	}
	wp_send_json_success( array( 'plan' => $saved['plan'] ) );
}
