<?php
/**
 * What the Messages composer's picker calls a contract: the document's own title, not a number
 * (loaded by card-staff.php).
 *
 * A Sign contract card is about a session's unsigned document, and the picker lists the client's sessions, so
 * each is named for the document waiting on it ("Portrait Session Agreement"). Two sessions waiting on a
 * document of the same name would read as one choice, so those say which session each belongs to.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The picker label of a session's contract: the title of the document waiting for a signature, or, when none is
 * attached yet, the contract the session needs.
 *
 * @param int $session_id Session post ID.
 * @return string Plain text.
 */
function mankai_conv_card_staff_contract_label( $session_id ) {
	$session_id = absint( $session_id );
	$doc        = function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ? mankai_portal_doc_get_primary_unsigned_instance( $session_id ) : null;
	$title      = is_array( $doc ) ? sanitize_text_field( html_entity_decode( wp_strip_all_tags( mankai_portal_doc_instance_label( $doc, '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
	if ( '' !== $title ) {
		return $title;
	}
	return sprintf(
		/* translators: %s: the session's title */
		__( 'Contract for %s', 'mankai-crm' ),
		mankai_conv_card_staff_object_name( $session_id, __( 'this session', 'mankai-crm' ) )
	);
}

/**
 * Tell apart picker choices that share a label by adding the session each belongs to and its day: two sessions
 * waiting on the same agreement, say. Choices with a label of their own are left alone.
 *
 * @param array<int, array<string,mixed>> $objects Picker choices (id, type, label, usable, reason).
 * @param string                          $action_type Card type; only a contract's labels can repeat.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_card_staff_distinct_labels( array $objects, $action_type ) {
	if ( 'sign_contract' !== $action_type ) {
		return $objects;
	}
	$count = array_count_values( array_map( static fn( $obj ) => (string) ( $obj['label'] ?? '' ), $objects ) );
	foreach ( $objects as $i => $obj ) {
		if ( ( $count[ (string) ( $obj['label'] ?? '' ) ] ?? 0 ) > 1 ) {
			$id   = (int) ( $obj['id'] ?? 0 );
			$day  = (string) get_post_meta( $id, 'mankai_session_date', true );
			$name = mankai_conv_card_staff_object_name( $id, __( 'session', 'mankai-crm' ) );
			/* translators: 1: a document's title, 2: the session it is waiting on, with its day when it has one */
			$objects[ $i ]['label'] = sprintf( __( '%1$s (%2$s)', 'mankai-crm' ), $obj['label'], '' !== $day ? $name . ', ' . mankai_portal_client_date( 'short', (int) strtotime( $day . ' 12:00:00' ) ) : $name );
		}
	}
	return $objects;
}
