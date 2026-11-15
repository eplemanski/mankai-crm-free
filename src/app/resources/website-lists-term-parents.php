<?php
/**
 * The Parent choices of the category managers' popup (src/app/resources/website-lists-terms.php): WordPress's own
 * category walker, as wp_dropdown_categories() walks the terms for the page's Parent dropdown, collecting the
 * choices instead of printing them.
 *
 * Read by mankai_app_website_terms_parents() when a hierarchical taxonomy's choices are asked for.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parent choices of a hierarchical taxonomy, in the order and with the indent the page's Parent dropdown
 * prints them (WordPress's own category walker, as wp_dropdown_categories() walks it). Collects instead of printing.
 */
class Mankai_App_Term_Parents extends Walker {

	/**
	 * What the walker walks.
	 *
	 * @var string
	 */
	public $tree_type = 'category';

	/**
	 * The fields that link a term to its parent.
	 *
	 * @var array<string,string>
	 */
	public $db_fields = array(
		'parent' => 'parent',
		'id'     => 'term_id',
	);

	/**
	 * The choices so far.
	 *
	 * @var array<int,array{value:string,label:string,level:int}>
	 */
	public $rows = array();

	/**
	 * One choice: its value, its name after WordPress's `list_cats` filter with three no-break spaces per level, and
	 * its level (the option's `level-N` class).
	 *
	 * @param string  $output            Unused (the walker's printed output).
	 * @param WP_Term $data_object       The term.
	 * @param int     $depth             Its depth.
	 * @param array   $args              Unused.
	 * @param int     $current_object_id Unused.
	 * @return void
	 */
	public function start_el( &$output, $data_object, $depth = 0, $args = array(), $current_object_id = 0 ) {
		unset( $output, $args, $current_object_id );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter (wp-includes/category-template.php), applied as wp_dropdown_categories() applies it.
		$name         = (string) apply_filters( 'list_cats', $data_object->name, $data_object );
		$this->rows[] = array(
			'value' => (string) $data_object->term_id,
			'label' => str_repeat( "\u{00a0}", $depth * 3 ) . mankai_app_html_text( $name ),
			'level' => (int) $depth,
		);
	}
}
