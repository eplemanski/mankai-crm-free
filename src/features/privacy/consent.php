<?php
/**
 * Marketing consent in WordPress's privacy tools: the consent log and the suppression list
 * (src/features/consent/).
 *
 * Export lists every consent row of the address (what happened, when, how, on which basis, the words the person saw)
 * and every suppression row (what stops, why, since when). Erase deletes the consent rows and keeps the suppression
 * rows with the address blanked: an opt-out must still be honoured after the erase, and the row's hash is what
 * honours it (an email to that address is still stopped, and the address cannot be read back from the hash).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );

/**
 * Rows handled per request.
 *
 * @return int
 */
function mankai_privacy_consent_page_size() {
	return 200;
}

/**
 * What each consent action is called in an export.
 *
 * @param string $action given, confirmed or withdrawn.
 * @return string
 */
function mankai_privacy_consent_action_label( $action ) {
	$labels = array(
		'given'     => __( 'Agreed to marketing email', 'mankai-crm' ),
		'confirmed' => __( 'Confirmed the agreement', 'mankai-crm' ),
		'withdrawn' => __( 'Withdrew from marketing email', 'mankai-crm' ),
	);
	return $labels[ $action ] ?? (string) $action;
}

/**
 * One consent row as export rows.
 *
 * @param array<string,mixed> $row A stored consent row.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_consent_row_data( array $row ) {
	$data  = array(
		array(
			'name'  => __( 'What happened', 'mankai-crm' ),
			'value' => mankai_privacy_consent_action_label( (string) $row['action'] ),
		),
		array(
			'name'  => __( 'When (UTC)', 'mankai-crm' ),
			'value' => (string) $row['created_at'],
		),
	);
	$named = array(
		'source'          => __( 'Where', 'mankai-crm' ),
		'basis'           => __( 'Basis', 'mankai-crm' ),
		'wording'         => __( 'Words shown', 'mankai-crm' ),
		'wording_version' => __( 'Version of the words', 'mankai-crm' ),
		'topics'          => __( 'Topics', 'mankai-crm' ),
		'country'         => __( 'Country', 'mankai-crm' ),
		'first_name'      => __( 'First name', 'mankai-crm' ),
	);
	foreach ( $named as $key => $label ) {
		if ( '' !== (string) $row[ $key ] ) {
			$data[] = array(
				'name'  => $label,
				'value' => (string) $row[ $key ],
			);
		}
	}
	if ( ! empty( $row['optout_offered'] ) ) {
		$data[] = array(
			'name'  => __( 'A way to say no was offered', 'mankai-crm' ),
			'value' => __( 'Yes', 'mankai-crm' ),
		);
	}
	return $data;
}

/**
 * The consent export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_consent( $email, $page ) {
	$hash  = function_exists( 'mankai_consent_email_hash' ) ? mankai_consent_email_hash( $email ) : '';
	$size  = mankai_privacy_consent_page_size();
	$rows  = '' !== $hash ? mankai_consent_rows_for_hash( $hash, $size, ( $page - 1 ) * $size ) : array();
	$items = array();
	foreach ( $rows as $row ) {
		$items[] = array(
			'group_id'    => 'mankai-consent',
			'group_label' => __( 'Marketing consent', 'mankai-crm' ),
			'item_id'     => 'mankai-consent-' . (int) $row['id'],
			'data'        => mankai_privacy_consent_row_data( $row ),
		);
	}
	if ( 1 === (int) $page && '' !== $hash ) {
		foreach ( mankai_suppression_entries( $email ) as $i => $entry ) {
			$items[] = array(
				'group_id'    => 'mankai-consent',
				'group_label' => __( 'Marketing consent', 'mankai-crm' ),
				'item_id'     => 'mankai-suppression-' . $i,
				'data'        => array(
					array(
						'name'  => __( 'Emails stopped', 'mankai-crm' ),
						'value' => 'all' === $entry['stream'] ? __( 'Every email', 'mankai-crm' ) : __( 'Marketing emails', 'mankai-crm' ),
					),
					array(
						'name'  => __( 'Why', 'mankai-crm' ),
						'value' => (string) $entry['reason'],
					),
					array(
						'name'  => __( 'Since (UTC)', 'mankai-crm' ),
						'value' => (string) $entry['created_at'],
					),
				),
			);
		}
	}
	return array(
		'data' => $items,
		'done' => count( $rows ) < $size,
	);
}

/**
 * The consent erase: the consent rows go, the suppression rows stay without the address.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_consent( $email, $page ) {
	global $wpdb;
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$hash = function_exists( 'mankai_consent_email_hash' ) ? mankai_consent_email_hash( $email ) : '';
	if ( '' === $hash || ! mankai_consent_schema_known() ) {
		return mankai_privacy_erase_result( false, false, array(), true );
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$removed  = (int) $wpdb->delete( mankai_consent_table(), array( 'email_hash' => $hash ), array( '%s' ) );
	$retained = (int) $wpdb->update( mankai_suppression_table(), array( 'email' => '' ), array( 'email_hash' => $hash ), array( '%s' ), array( '%s' ) );
	$kept     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE email_hash = %s', mankai_suppression_table(), $hash ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$message = 1 === (int) $page && $kept > 0 ? __( 'The record that this address asked not to get marketing email was kept without the address, so the request is still honoured.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( $removed > 0 || $retained > 0, $kept > 0, array( $message ), true );
}
