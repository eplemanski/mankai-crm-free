<?php
/**
 * The session a documents page was opened for (?cp_doc_entity=ID): validated against the enabled Sessions module.
 * The Documents list prints the id in every address it makes, and the browser-drawn list asks for it by argument.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates ?cp_doc_entity=ID against the enabled Sessions module.
 *
 * @return array{id:int,title:string,type:string}|null
 */
function mankai_portal_doc_locked_entity_from_request() {
	if ( empty( $_GET['cp_doc_entity'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return null;
	}
	return mankai_portal_doc_locked_entity( absint( $_GET['cp_doc_entity'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * The session a documents page was opened for, when it is a published one of a kind documents may be sent for.
 *
 * @param int $id The session's post ID (the page's cp_doc_entity).
 * @return array{id:int,title:string,type:string}|null
 */
function mankai_portal_doc_locked_entity( $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return null;
	}
	$post = get_post( $id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return null;
	}
	$pt = (string) $post->post_type;
	if ( function_exists( 'mankai_portal_doc_post_type_allowed' ) && ! mankai_portal_doc_post_type_allowed( $pt ) ) {
		return null;
	}
	$kind = function_exists( 'mankai_portal_doc_entity_kind_from_post_type' )
		? mankai_portal_doc_entity_kind_from_post_type( $pt )
		: '';
	if ( '' === $kind ) {
		return null;
	}
	return array(
		'id'    => $id,
		'title' => (string) get_the_title( $id ),
		'type'  => $kind,
	);
}
