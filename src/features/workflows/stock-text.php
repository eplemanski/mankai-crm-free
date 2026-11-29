<?php
/**
 * The system workflows' names and descriptions follow the language of whoever reads them.
 *
 * A system workflow is created once for each email event, named after the event's label and described with a sentence
 * that names it, both stored in the language in force then (English on a site set up in English). A name or description
 * that is still exactly the English one reads in the language now in force; one the studio changed is never touched, and
 * nothing is written back (mankai_i18n_stock_text()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The email events' labels in the language in force (English inside mankai_i18n_in_english()).
 *
 * @return array<string,string> Event key => label.
 */
function mankai_portal_wf_event_labels() {
	static $memo = array();
	$depth       = mankai_i18n_english_depth();
	$mode        = ( $depth > 0 ? 'en' : 'now' ) . '|' . ( function_exists( 'get_locale' ) ? get_locale() : '' );
	if ( ! isset( $memo[ $mode ] ) ) {
		$memo[ $mode ] = array();
		$defs          = function_exists( 'mankai_portal_email_events_get_event_definitions' ) ? mankai_portal_email_events_get_event_definitions() : array();
		foreach ( (array) $defs as $key => $def ) {
			$memo[ $mode ][ (string) $key ] = (string) ( $def['label'] ?? '' );
		}
	}
	return $memo[ $mode ];
}

/**
 * A system workflow with its stock name and description read in the language now in force.
 *
 * For showing only: a save reads the stored workflow itself.
 *
 * @param array<string,mixed> $wf The workflow, from mankai_portal_wf_get().
 * @return array<string,mixed>
 */
function mankai_portal_wf_follow_stock( array $wf ) {
	$key = (string) ( $wf['_event_key'] ?? '' );
	if ( empty( $wf['_system'] ) || '' === $key || '' === ( mankai_portal_wf_event_labels()[ $key ] ?? '' ) ) {
		return $wf;
	}
	$label = static function () use ( $key ) {
		return (string) ( mankai_portal_wf_event_labels()[ $key ] ?? '' );
	};
	if ( isset( $wf['title'] ) ) {
		$wf['title'] = mankai_i18n_stock_text( $wf['title'], $label );
	}
	if ( isset( $wf['description'] ) ) {
		$wf['description'] = mankai_i18n_stock_text(
			$wf['description'],
			static function () use ( $label ) {
				return sprintf(
					/* translators: %s: email / event label. */
					__( 'System workflow that sends the "%s" email automatically.', 'mankai-crm' ),
					$label()
				);
			}
		);
	}
	return $wf;
}
