<?php
/**
 * Canonical readers for project_documents instance rows.
 *
 * Product writes signed_at / rendered_at / title.
 * Legacy rows may use signed / sent_at / name.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks whether a document instance is signed.
 *
 * @param mixed $instance Document instance row.
 * @return bool
 */
function mankai_portal_doc_is_signed( $instance ) {
	return is_array( $instance ) && ( ! empty( $instance['signed_at'] ) || ! empty( $instance['signed'] ) );
}

/**
 * Whether a document was attached to a session without being announced to its client: the staff who made the
 * session chose to email the client nothing (the New session wizard with its confirmation unticked). The
 * document is on the session, but no email or portal update has gone out about it, so it counts as not sent
 * until a request for its signature goes out (shared/client-obligation-mail.php).
 *
 * @param mixed $instance Document instance row.
 * @return bool
 */
function mankai_portal_doc_is_email_held( $instance ) {
	return is_array( $instance ) && ! empty( $instance['email_held'] );
}

/**
 * Sent/rendered timestamp string from a document instance ('' while it is attached but not sent).
 *
 * @param mixed $instance Document instance row.
 * @return string
 */
function mankai_portal_doc_sent_at_raw( $instance ) {
	if ( ! is_array( $instance ) || mankai_portal_doc_is_email_held( $instance ) ) {
		return '';
	}
	if ( ! empty( $instance['sent_at'] ) && is_scalar( $instance['sent_at'] ) ) {
		return (string) $instance['sent_at'];
	}
	if ( ! empty( $instance['rendered_at'] ) && is_scalar( $instance['rendered_at'] ) ) {
		return (string) $instance['rendered_at'];
	}
	return '';
}

/**
 * Display title for a document instance.
 *
 * @param mixed       $instance Document instance row.
 * @param string|null $fallback Fallback when no title fields exist; null reads as "the document".
 * @return string
 */
function mankai_portal_doc_instance_label( $instance, $fallback = null ) {
	if ( null === $fallback ) {
		$fallback = __( 'the document', 'mankai-crm' );
	}
	if ( ! is_array( $instance ) ) {
		return $fallback;
	}
	foreach ( array( 'title', 'name', 'template_name' ) as $key ) {
		if ( ! empty( $instance[ $key ] ) && is_scalar( $instance[ $key ] ) ) {
			return (string) $instance[ $key ];
		}
	}
	return $fallback;
}

/**
 * Whether the instance is a contract (canonical category or legacy type).
 *
 * @param mixed $instance Document instance row.
 * @return bool
 */
function mankai_portal_doc_instance_is_contract( $instance ) {
	if ( ! is_array( $instance ) ) {
		return false;
	}
	$kind = $instance['category'] ?? $instance['type'] ?? '';
	return 'contract' === $kind;
}

/**
 * Signed contract instances on a session.
 *
 * @param int $entity_id Session post ID.
 * @return array<int, array{id:string,title:string,signed_at:string,url:string}>
 */
function mankai_portal_doc_list_signed_contracts( $entity_id ) {
	$entity_id = absint( $entity_id );
	$out       = array();
	if ( $entity_id < 1 ) {
		return $out;
	}

	$instances = function_exists( 'mankai_portal_doc_get_project_instances' )
		? mankai_portal_doc_get_project_instances( $entity_id )
		: get_post_meta( $entity_id, 'mankai_project_documents', true );
	if ( ! is_array( $instances ) ) {
		return $out;
	}

	foreach ( $instances as $inst ) {
		if ( ! is_array( $inst ) || ! mankai_portal_doc_instance_is_contract( $inst ) || ! mankai_portal_doc_is_signed( $inst ) ) {
			continue;
		}
		$iid = sanitize_key( (string) ( $inst['instance_id'] ?? $inst['id'] ?? '' ) );
		$url = '';
		if ( $iid && function_exists( 'mankai_portal_doc_get_admin_view_url' ) ) {
			$url = (string) mankai_portal_doc_get_admin_view_url( $entity_id, $iid );
		}
		$signed_at = '';
		if ( ! empty( $inst['signed_at'] ) && is_scalar( $inst['signed_at'] ) ) {
			$signed_at = (string) $inst['signed_at'];
		}
		$out[] = array(
			'id'        => $iid,
			'title'     => mankai_portal_doc_instance_label( $inst, __( 'Contract', 'mankai-crm' ) ),
			'signed_at' => $signed_at,
			'url'       => $url,
		);
	}

	return $out;
}
