<?php
/**
 * The one sentence an exposed offering or portfolio prints when nothing claims it.
 *
 * D15 §5. Once builder exposure is on, `mankai_session` and `mankai_portfolio`
 * singles are live URLs again — but Mankai still does not render them (D14 is
 * not reopened). The page belongs to whatever the studio built in their page
 * builder. When nothing has been built, the request would otherwise fall
 * through to the host theme's bare `single.php`, which prints `post_content`
 * alone: "The Experience" prose with no images, no packages, no price. That
 * half-rendered page is exactly what D14 retired.
 *
 * So this file answers with one honest sentence instead. Note the deliberate
 * consequence: the sentence **replaces** `post_content` rather than appending
 * to it. There are no cards, no story, no wrapper and no stylesheet — the
 * markup is one `<p class="mk-builder-empty">` and nothing else.
 *
 * Legacy theme mode branches first and never reaches any of this: the companion
 * theme still paints both singles itself.
 *
 * Listed in src/bootstrap.php after features/website/legacy-redirects.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two marketing types this file speaks for.
 *
 * @return array<int,string>
 */
function mankai_website_builder_empty_state_types() {
	return array( 'mankai_session', 'mankai_portfolio' );
}

/**
 * Does a builder template, or a theme template, claim this single view?
 *
 * Three sources, any one of which is a claim:
 *
 * 1. **Elementor Pro Theme Builder.** Asks Elementor exactly what Elementor
 *    asks itself: `Locations_Manager::template_include()` sets
 *    `$location = 'single'` for `is_singular()` and hands the theme's own
 *    template straight back when `get_documents_for_location( 'single' )`
 *    comes back empty. So an empty list here means the same thing it means
 *    there — nothing is going to paint this page. The method is public and
 *    result-cached inside Elementor; every hop is existence-checked so the
 *    branch stays inert when Elementor Pro is absent or has moved the API.
 * 2. **Theme template.** `single-mankai_session.php` /
 *    `single-mankai_portfolio.php` in the theme. The generic path, which also
 *    covers the quiet compatibility theme. A bare `single.php` is NOT a claim:
 *    that is the fall-through this file exists to answer for.
 * 3. **Bricks / JetEngine.** Placeholder. Neither plugin is installed on any
 *    machine we can verify against, and neither template-conditions API has
 *    been checked end to end (plan §4, tasks B2 / J2), so this returns false
 *    rather than guessing at an API. Fill it in when a verification lands.
 *
 * Result-cached per request and per type: `the_content` can fire more than once
 * on a page, and the Elementor hop walks every Theme Builder template.
 *
 * @param string $type Optional. `mankai_session` or `mankai_portfolio`.
 *                     Defaults to the type of the current singular request.
 * @return bool True when something will render this single.
 */
function mankai_website_builder_template_claimed( $type = '' ) {
	$type = (string) $type;
	if ( '' === $type ) {
		$type = mankai_website_builder_empty_state_current_type();
	}
	if ( '' === $type ) {
		return false;
	}

	$cache = isset( $GLOBALS['mankai_website_builder_claim_cache'] ) && is_array( $GLOBALS['mankai_website_builder_claim_cache'] )
		? $GLOBALS['mankai_website_builder_claim_cache']
		: array();
	if ( array_key_exists( $type, $cache ) ) {
		return (bool) $cache[ $type ];
	}

	$claimed = false;

	// 1. Elementor Pro Theme Builder.
	if ( ! $claimed && class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) && method_exists( '\ElementorPro\Modules\ThemeBuilder\Module', 'instance' ) ) {
		$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
		if ( is_object( $module ) && method_exists( $module, 'get_conditions_manager' ) ) {
			$conditions = $module->get_conditions_manager();
			if ( is_object( $conditions ) && method_exists( $conditions, 'get_documents_for_location' ) ) {
				$documents = $conditions->get_documents_for_location( 'single' );
				if ( ! empty( $documents ) ) {
					$claimed = true;
				}
			}
		}
	}

	// 2. A theme shipping its own single for the type.
	if ( ! $claimed && function_exists( 'locate_template' ) ) {
		$found = locate_template( array( 'single-' . $type . '.php' ) );
		if ( '' !== (string) $found ) {
			$claimed = true;
		}
	}

	// 3. Bricks / JetEngine — placeholder, plan §4 tasks B2 / J2. Detection
	// ships (`mankai_website_builder_consumers()` names both), but neither
	// template-conditions API has been checked on a real install, so neither
	// may claim yet: guessing wrong here hides a working page behind the
	// sentence, or prints the sentence over a working page. The real probe
	// replaces the `false` below once a verification lands.
	if ( ! $claimed && ( defined( 'BRICKS_VERSION' ) || defined( 'JET_ENGINE_VERSION' ) ) ) {
		$claimed = false;
	}

	$cache[ $type ]                                = $claimed;
	$GLOBALS['mankai_website_builder_claim_cache'] = $cache;

	return $claimed;
}

/**
 * Drop the per-request claim memo.
 *
 * Tests use it; so would anything that registers a Theme Builder template
 * mid-request.
 *
 * @return void
 */
function mankai_website_builder_template_claimed_reset() {
	unset( $GLOBALS['mankai_website_builder_claim_cache'] );
}

/**
 * Which of the two marketing types this request is a singular view of.
 *
 * `is_singular()` reads the queried object, which — inside the main loop — is
 * the post `the_content` is filtering. Empty string for everything else,
 * including an archive, a page, and a `mankai_session` rendered inside some
 * other page's secondary query.
 *
 * @return string `mankai_session`, `mankai_portfolio`, or ''.
 */
function mankai_website_builder_empty_state_current_type() {
	if ( ! function_exists( 'is_singular' ) ) {
		return '';
	}
	foreach ( mankai_website_builder_empty_state_types() as $type ) {
		if ( is_singular( $type ) ) {
			return $type;
		}
	}
	return '';
}

/**
 * The sentence itself, per type.
 *
 * @param string $type `mankai_session` or `mankai_portfolio`.
 * @return string Plain text, translated, unescaped.
 */
function mankai_website_builder_empty_state_sentence( $type ) {
	if ( 'mankai_portfolio' === (string) $type ) {
		return __( 'Nothing to show yet. This portfolio item is designed in your page builder, and no template exists for it.', 'mankai-crm' );
	}
	return __( 'Nothing to show yet. This session group is designed in your page builder, and no template exists for it.', 'mankai-crm' );
}

/**
 * `the_content` filter: replace the body with the sentence, or leave it alone.
 *
 * Five guards, all of which must hold before a single character changes:
 *
 * (a) legacy theme mode is off — it branches first everywhere it branches, and
 *     there the companion theme owns the template;
 * (b) builder exposure is on — with the gate off these URLs 301 and never
 *     reach `the_content` at all;
 * (c) this is a main-query, in-the-loop singular view of one of the two types;
 * (d) this is not Elementor's editor or preview iframe — without this guard a
 *     studio building the very template that fixes the page would see the
 *     sentence staring back at them from inside their own Post Content widget;
 * (e) nothing claims the single.
 *
 * Registered at priority 9 so it runs before `wpautop` (10): the return value
 * is finished markup, not a paragraph waiting to be wrapped.
 *
 * @param string $content Post content.
 * @return string Either `$content` untouched, or one `<p class="mk-builder-empty">`.
 */
function mankai_website_builder_empty_state_content( $content ) {
	// (a) Legacy theme mode always branches first.
	if ( function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode() ) {
		return $content;
	}

	// (b) The gate.
	if ( ! function_exists( 'mankai_website_builder_exposure_enabled' ) || ! mankai_website_builder_exposure_enabled() ) {
		return $content;
	}

	// (c) Main-query, in-the-loop singular of one of the two types.
	$type = mankai_website_builder_empty_state_current_type();
	if ( '' === $type ) {
		return $content;
	}
	if ( ! function_exists( 'in_the_loop' ) || ! in_the_loop() ) {
		return $content;
	}
	if ( ! function_exists( 'is_main_query' ) || ! is_main_query() ) {
		return $content;
	}

	// (d) Never inside the Elementor editor or its preview iframe.
	if ( function_exists( 'mankai_elementor_is_preview_or_edit' ) && mankai_elementor_is_preview_or_edit() ) {
		return $content;
	}

	// (e) Something is going to render this page properly.
	if ( mankai_website_builder_template_claimed( $type ) ) {
		return $content;
	}

	return '<p class="mk-builder-empty">' . esc_html( mankai_website_builder_empty_state_sentence( $type ) ) . '</p>';
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'the_content', 'mankai_website_builder_empty_state_content', 9 );
}
