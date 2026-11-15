<?php
/**
 * Which documents surface a request asks for, and the New template start-choice dialog.
 *
 * The free build starts a template from a blank document. A module may add more starts (cards in the dialog,
 * filter mankai_portal_doc_start_choice_cards), surfaces of its own (filter mankai_portal_doc_templates_surface,
 * drawn through the action mankai_portal_doc_templates_render_surface) and a seed for a new document (filter
 * mankai_portal_doc_starter_seed). Without one, the New template buttons open a blank document.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which documents surface this query asks for.
 *
 * A valid open editor always wins. ?new=1 opens a new document; anything else is the hub. A module may answer
 * another surface for the request (filter mankai_portal_doc_templates_surface); the renderer hands those to it.
 *
 * @param array<string,mixed> $query          Request query.
 * @param bool                $has_valid_edit Whether edit= points at a saved template.
 * @return string `edit`, `new`, `hub`, or a module's own surface.
 */
function mankai_portal_doc_templates_resolve_surface( $query, $has_valid_edit ) {
	$query = is_array( $query ) ? $query : array();
	if ( $has_valid_edit ) {
		return 'edit';
	}
	$surface = ! empty( $query['new'] ) ? 'new' : 'hub';

	/**
	 * Filters the documents surface a request opens (never asked for an open editor).
	 *
	 * @param string              $surface `new` or `hub`.
	 * @param array<string,mixed> $query   Request query.
	 */
	$surface = sanitize_key( (string) apply_filters( 'mankai_portal_doc_templates_surface', $surface, $query ) );
	return '' === $surface ? 'hub' : $surface;
}

/**
 * What a new template starts with: a blank document, or the starter a module seeds it from (filter
 * mankai_portal_doc_starter_seed, answered with a title, a body and a category). Both editors, the PHP page and the
 * browser-drawn one, open a new template through this function.
 *
 * @param string               $slug  The starter asked for (`starter` in the address), '' for none.
 * @param array<string,string> $blank The blank template: title, body and category.
 * @return array<string,string> title, body and category.
 */
function mankai_portal_doc_new_template_start( $slug, array $blank ) {
	$slug = sanitize_key( (string) $slug );
	if ( '' === $slug ) {
		return $blank;
	}
	/**
	 * Filters the seed of a new template started from a starter.
	 *
	 * @param array<string,string>|null $seed Null until a module answers; then title, body and category.
	 * @param string                    $slug The starter asked for.
	 */
	$seed = apply_filters( 'mankai_portal_doc_starter_seed', null, $slug );
	if ( ! is_array( $seed ) ) {
		return $blank;
	}
	$category = sanitize_key( (string) ( $seed['category'] ?? $blank['category'] ) );
	return array(
		'title'    => (string) ( $seed['title'] ?? $blank['title'] ),
		'body'     => (string) ( $seed['body'] ?? $blank['body'] ),
		'category' => '' === $category ? 'general' : $category,
	);
}

/**
 * The start-choice dialog's cards: a blank document, then any a module adds. Empty when no module adds one.
 *
 * @param string $page_url Documents hub URL.
 * @return array<int,array<string,mixed>> Cards for mankai_admin_portal_render_choice_dialog().
 */
function mankai_portal_doc_start_choice_cards( $page_url ) {
	$page_url = (string) $page_url;
	/**
	 * Filters the extra ways to start a new template, after Start from scratch.
	 *
	 * @param array<int,array<string,mixed>> $cards    Choice dialog cards.
	 * @param string                         $page_url Documents hub URL.
	 */
	$more = (array) apply_filters( 'mankai_portal_doc_start_choice_cards', array(), $page_url );
	if ( ! $more ) {
		return array();
	}
	return array_merge(
		array(
			array(
				'title'  => __( 'Start from scratch', 'mankai-crm' ),
				'text'   => __( 'Open a blank document and write your own.', 'mankai-crm' ),
				'illust' => 'good-morning',
				'tone'   => 'sand',
				'href'   => add_query_arg( 'new', '1', $page_url ),
			),
		),
		array_values( $more )
	);
}

/**
 * What the How do you want to start? dialog says (src/shell/choice-dialog.php), when a module offers a start besides a
 * blank document; null without one (there is no dialog, and the New template buttons follow their link to a blank
 * document). The page prints it and the browser-drawn Documents list draws it from the same spec.
 *
 * @param string $page_url Documents hub URL.
 * @return array<string,mixed>|null The dialog's spec, or null.
 */
function mankai_portal_doc_start_choice_spec( $page_url ) {
	$cards = mankai_portal_doc_start_choice_cards( $page_url );
	if ( ! $cards ) {
		return null;
	}
	return array(
		'id'    => 'cp-doc-start-choice',
		'label' => __( 'How do you want to start?', 'mankai-crm' ),
		'panes' => array(
			'pick' => array(
				'title' => __( 'How do you want to start?', 'mankai-crm' ),
				'lede'  => __( 'Write your own, or begin from a ready-made document.', 'mankai-crm' ),
				'cards' => $cards,
			),
		),
	);
}
