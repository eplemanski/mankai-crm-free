<?php
/**
 * The staff read-out in a testimonial's side panel: who sent a portal submission, for which session, and what became
 * of its reward. One list of finished lines that the PHP panel prints
 * (mankai_website_echo_testimonial_incentive_staff_meta(), testimonial-incentives.php) and the browser-drawn panel
 * draws (mankai_website_testimonial_panel_data(), testimonials.php).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The portal-submission lines for a testimonial, or null when it did not come from the portal and has no grant.
 *
 * @param int $post_id Testimonial ID.
 * @return array{heading:string,rows:array<int,array{text:string,warn:bool}>}|null
 */
function mankai_website_testimonial_incentive_staff_rows( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return null;
	}

	$source     = strtolower( (string) get_post_meta( $post_id, '_mankai_source', true ) );
	$user_id    = absint( get_post_meta( $post_id, '_mankai_client_user_id', true ) );
	$session_id = absint( get_post_meta( $post_id, '_mankai_session_id', true ) );
	$flag       = (int) get_post_meta( $post_id, '_mankai_incentivized', true );
	$grant      = mankai_testimonial_incentive_grant_record( $post_id );

	if ( 'website' !== $source && ! $user_id && ! $session_id && ! $flag && empty( $grant ) ) {
		return null;
	}

	$rows = array();
	if ( $user_id ) {
		$user   = get_userdata( $user_id );
		$who    = $user ? ( $user->display_name . ( $user->user_email ? ' (' . $user->user_email . ')' : '' ) ) : ( '#' . $user_id );
		$rows[] = array(
			/* translators: %s: the client's name and email address */
			'text' => sprintf( __( 'Client: %s', 'mankai-crm' ), $who ),
			'warn' => false,
		);
	}
	if ( $session_id ) {
		$stitle = get_the_title( $session_id );
		$rows[] = array(
			'text' => __( 'Session', 'mankai-crm' ) . ': ' . ( $stitle ? $stitle : ( '#' . $session_id ) ),
			'warn' => false,
		);
	}
	if ( $flag ) {
		$rows[] = mankai_website_testimonial_incentive_reward_row( $grant );
	}

	return array(
		'heading' => __( 'Portal submission', 'mankai-crm' ),
		'rows'    => $rows,
	);
}

/**
 * The reward line of a portal submission: what the grant record says became of it.
 *
 * @param mixed $grant The grant record (mankai_testimonial_incentive_grant_record()).
 * @return array{text:string,warn:bool}
 */
function mankai_website_testimonial_incentive_reward_row( $grant ) {
	$status = isset( $grant['status'] ) ? (string) $grant['status'] : '';
	if ( 'granted' === $status && isset( $grant['type'] ) && 'gift_card' === $grant['type'] ) {
		$code = (string) ( $grant['code'] ?? $grant['card_id'] ?? '' );
		return array(
			'text' => __( 'Reward', 'mankai-crm' ) . ': ' . __( 'Gift card issued', 'mankai-crm' ) . ( $code ? ' · ' . $code : '' ),
			'warn' => false,
		);
	}
	if ( 'granted' === $status && isset( $grant['type'] ) && 'extra_photos' === $grant['type'] ) {
		return array(
			'text' => sprintf(
				/* translators: %d: extra photo count */
				__( 'Reward: %d extra photos granted', 'mankai-crm' ),
				(int) ( $grant['count'] ?? 0 )
			),
			'warn' => false,
		);
	}
	if ( 'locked' === $status ) {
		return array(
			'text' => __( 'Reward: gift card was not issued. The testimonial was still saved.', 'mankai-crm' ),
			'warn' => true,
		);
	}
	return array(
		'text' => __( 'Reward: waiting for publish.', 'mankai-crm' ),
		'warn' => false,
	);
}
