<?php
/**
 * Saving a document template: what the editor's Save stores, whoever asks (the admin-post handler of the PHP editor
 * and the `save` operation of the browser-drawn one), and the version a template carries so a stale save is refused.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores a template from the editor: a new one (no id) or the one the id names, sanitized by
 * mankai_portal_doc_sanitize_template() (the body keeps the tags a post may hold). The caller has checked who may do
 * this. An id that names no stored template adds one with that id, as the handler always did.
 *
 * @param array<string,mixed> $input The editor's fields, unslashed: id, title, body, category.
 * @return array<string,string> The template as stored.
 */
function mankai_portal_doc_store_template( array $input ) {
	$templates = mankai_portal_doc_get_templates();
	$now       = current_time( 'mysql' );

	$data = mankai_portal_doc_sanitize_template(
		array(
			'id'       => sanitize_key( (string) ( $input['id'] ?? '' ) ),
			'title'    => (string) ( $input['title'] ?? '' ),
			'body'     => (string) ( $input['body'] ?? '' ),
			'category' => (string) ( $input['category'] ?? 'general' ),
		)
	);

	if ( '' === $data['id'] ) {
		$data['id']         = mankai_portal_doc_generate_id();
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$templates[]        = $data;
	} else {
		$found = false;
		foreach ( $templates as &$t ) {
			if ( strtolower( $t['id'] ?? '' ) === strtolower( $data['id'] ) ) {
				$data['created_at'] = $t['created_at'] ?? $now;
				$data['updated_at'] = $now;
				$t                  = $data;
				$found              = true;
				break;
			}
		}
		unset( $t );
		if ( ! $found ) {
			$data['created_at'] = $now;
			$data['updated_at'] = $now;
			$templates[]        = $data;
		}
	}

	mankai_portal_doc_save_templates( $templates );
	return $data;
}

/**
 * The version of a stored template: it changes when anything the editor saves changes, so a save made from a copy of
 * the template that another save has since replaced can be told apart and refused.
 *
 * @param array<string,mixed> $tpl A stored template.
 * @return string
 */
function mankai_portal_doc_template_version( array $tpl ) {
	$parts = array();
	foreach ( array( 'id', 'title', 'body', 'category', 'created_at', 'updated_at' ) as $key ) {
		$parts[] = (string) ( $tpl[ $key ] ?? '' );
	}
	return md5( implode( "\n", $parts ) );
}

/**
 * The session a save was made for (the editor's hidden `cp_doc_entity_ctx`), kept only when it is still a published
 * post of a kind documents may be sent for.
 *
 * @param int $ctx_entity The session's post id from the form, 0 for none.
 * @return int The id to carry back to the editor, 0 for none.
 */
function mankai_portal_doc_saved_entity( $ctx_entity ) {
	$ctx_entity = absint( $ctx_entity );
	if ( ! $ctx_entity ) {
		return 0;
	}
	$chk = get_post( $ctx_entity );
	if ( $chk && 'publish' === $chk->post_status && function_exists( 'mankai_portal_doc_post_type_allowed' ) && mankai_portal_doc_post_type_allowed( (string) $chk->post_type ) ) {
		return $ctx_entity;
	}
	return 0;
}

/**
 * The address arguments a save returns the person to: the template just stored, with the notice flag, and the
 * session the page was opened for.
 *
 * @param array<string,string> $data   The stored template (mankai_portal_doc_store_template()).
 * @param int                  $entity The session from mankai_portal_doc_saved_entity(), 0 for none.
 * @return array<string,string>
 */
function mankai_portal_doc_saved_address_args( array $data, $entity ) {
	$args = array(
		'edit'                => $data['id'],
		'cp_portal_doc_saved' => '1',
	);
	if ( $entity ) {
		$args['cp_doc_entity'] = (string) (int) $entity;
	}
	return $args;
}
