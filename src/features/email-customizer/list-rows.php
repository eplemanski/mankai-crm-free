<?php
/**
 * The Emails list's rows (route email-customizer): what a template's subject says, its merge tags as small chips,
 * for the browser-drawn list (src/app/resources/email-customizer.php). The rows' data comes from
 * mankai_admin_portal_email_list_rows() (list-filters.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A subject line cut into its words and its {{merge_tags}} (a tag's text is its plain words, "client name").
 *
 * @param string $subject The subject as saved.
 * @return array<int,array{tag:bool,text:string}> In order; nothing for an empty stretch.
 */
function mankai_admin_portal_email_list_subject_parts( $subject ) {
	$parts = preg_split( '/\{\{\s*([a-z0-9_]+)\s*\}\}/i', (string) $subject, -1, PREG_SPLIT_DELIM_CAPTURE );
	$out   = array();
	foreach ( (array) $parts as $i => $part ) {
		$tag = 1 === $i % 2;
		if ( '' === (string) $part ) {
			continue;
		}
		$out[] = array(
			'tag'  => $tag,
			'text' => $tag ? str_replace( '_', ' ', strtolower( $part ) ) : (string) $part,
		);
	}
	return $out;
}
