<?php
/**
 * The session group terms the plugin creates (Seasonal, Full Sessions) read in the language of whoever sees them.
 *
 * They are stored in English. A term still named exactly so reads as the shipped word of the language now in force; a term
 * the studio renamed, or one it added, is never touched, and nothing is written back (mankai_i18n_stock_text()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shipped session group terms: a function whose body is the translatable name, for each English name.
 *
 * @return array<string,callable>
 */
function mankai_website_session_type_term_stock() {
	return array(
		'Seasonal'      => static fn() => __( 'Seasonal', 'mankai-crm' ),
		'Full Sessions' => static fn() => __( 'Full Sessions', 'mankai-crm' ),
	);
}

/**
 * A term of the session group taxonomy with its shipped name read in the current language.
 *
 * @param mixed  $term     The term (a WP_Term when read for display).
 * @param string $taxonomy The term's taxonomy.
 * @return mixed
 */
function mankai_website_session_type_term_follow_stock( $term, $taxonomy = '' ) {
	if ( ! is_object( $term ) || ! isset( $term->name ) || 'mankai_session_type' !== ( $term->taxonomy ?? $taxonomy ) ) {
		return $term;
	}
	$stock = mankai_website_session_type_term_stock();
	if ( isset( $stock[ $term->name ] ) ) {
		$term       = clone $term; // A copy: the object cache's term keeps its stored name.
		$term->name = mankai_i18n_stock_text( $term->name, $stock[ $term->name ] );
	}
	return $term;
}

/**
 * Whether this request is WordPress's own screen for editing terms, where a name shown is a name saved: the stored
 * name stays there.
 *
 * @return bool
 */
function mankai_website_session_type_terms_on_edit_screen() {
	return function_exists( 'is_admin' ) && is_admin() && in_array( (string) ( $GLOBALS['pagenow'] ?? '' ), array( 'edit-tags.php', 'term.php' ), true );
}

/**
 * The same for a list of terms (get_terms() answers objects unless it was asked for fields).
 *
 * @param mixed $terms The terms.
 * @return mixed
 */
function mankai_website_session_type_terms_follow_stock( $terms ) {
	if ( is_array( $terms ) && ! mankai_website_session_type_terms_on_edit_screen() ) {
		foreach ( $terms as $i => $term ) {
			$terms[ $i ] = mankai_website_session_type_term_follow_stock( $term );
		}
	}
	return $terms;
}

// Lists read for display only. A single get_term() is also how wp_update_term() reads the term it saves, so it is not
// filtered: a translated name must never be written back.
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'get_terms', 'mankai_website_session_type_terms_follow_stock' );
	add_filter( 'get_the_terms', 'mankai_website_session_type_terms_follow_stock' );
}
