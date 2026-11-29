<?php
/**
 * The lines a client reads in their updates when a document is sent to them or signed, and the words the document emails
 * fill in for its type and status. They are stored as written, so they are written in the language for clients.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The update a client reads when a document has been shared with them.
 *
 * @param string $doc_title Document title.
 * @param string $cat_label Category label, or ''.
 * @param string $view_url  Address of the document in the portal.
 * @return array{title:string,message:string}
 */
function mankai_portal_doc_sent_update( $doc_title, $cat_label, $view_url ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $doc_title, $cat_label, $view_url ) {
			/* translators: %s: the document's title. */
			$msg = sprintf( __( 'A new document has been shared with you: %s.', 'mankai-crm' ), '<strong>' . esc_html( $doc_title ) . '</strong>' );
			if ( $cat_label ) {
				$msg .= ' <em>(' . esc_html( $cat_label ) . ')</em>';
			}
			$msg .= ' <a href="' . esc_url( $view_url ) . '">' . esc_html__( 'Review & Sign', 'mankai-crm' ) . '</a>';
			return array(
				/* translators: %s: the document's title. */
				'title'   => sprintf( __( 'New Document: %s', 'mankai-crm' ), $doc_title ),
				'message' => $msg,
			);
		}
	);
}

/**
 * The update a client reads when a document has been signed.
 *
 * @param string $doc_title   Document title.
 * @param string $signer_name Who signed.
 * @param string $cat_label   Category label, or ''.
 * @param string $view_url    Address of the signed document in the portal.
 * @return array{title:string,message:string}
 */
function mankai_portal_doc_signed_update( $doc_title, $signer_name, $cat_label, $view_url ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $doc_title, $signer_name, $cat_label, $view_url ) {
			/* translators: 1: the document's title, 2: the name that signed it. */
			$msg = sprintf( __( '%1$s has been signed by %2$s.', 'mankai-crm' ), '<strong>' . esc_html( $doc_title ) . '</strong>', esc_html( $signer_name ) );
			if ( $cat_label ) {
				$msg .= ' <em>(' . esc_html( $cat_label ) . ')</em>';
			}
			$msg .= ' <a href="' . esc_url( $view_url ) . '">' . esc_html__( 'View signed document', 'mankai-crm' ) . '</a>';
			return array(
				/* translators: %s: the document's title. */
				'title'   => sprintf( __( 'Document Signed: %s', 'mankai-crm' ), $doc_title ),
				'message' => $msg,
			);
		}
	);
}

/**
 * The status a document email names while it waits for the client's signature, and once it is signed, in the client's language.
 *
 * @param string $state 'needs_signature', 'signed' or 'document' (the type when it has no category).
 * @return string
 */
function mankai_portal_doc_mail_word( $state ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $state ) {
			if ( 'signed' === $state ) {
				return __( 'Signed', 'mankai-crm' );
			}
			return 'needs_signature' === $state ? __( 'Needs Signature', 'mankai-crm' ) : __( 'Document', 'mankai-crm' );
		}
	);
}
