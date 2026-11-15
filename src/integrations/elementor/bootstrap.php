<?php
/**
 * Optional Elementor widget compatibility.
 *
 * Mankai's website system is Gutenberg + a classic PHP theme. Elementor is not
 * required and is not part of the default architecture. This module exists for
 * one reason: customers who independently install Elementor keep working Mankai
 * widgets (sessions grid, portfolio, testimonials, forms, and the rest).
 *
 * Everything here loads only from `elementor/loaded`, so the file is inert when
 * Elementor is absent. The widgets render through the same shared renderers as
 * the Gutenberg blocks, so there is no duplicated business logic.
 *
 * Deliberately NOT here any more (removed with the Elementor theme system):
 * page/home/header/footer/view builders, Elementor document installers, kit
 * colour and typography sync, saved-template slots, theme location hooks, and
 * forced CPT support.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether ELEMENTOR_VERSION is 3.18.0 or newer.
 *
 * @return bool
 */
function mankai_elementor_version_ok() {
	return defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.18.0', '>=' );
}

/**
 * Whether Elementor is loaded and new enough for the widget layer.
 *
 * @return bool
 */
function mankai_elementor_active() {
	if ( ! class_exists( '\Elementor\Plugin' ) ) {
		return false;
	}
	if ( ! function_exists( 'did_action' ) || ! did_action( 'elementor/loaded' ) ) {
		return false;
	}
	return mankai_elementor_version_ok();
}

/**
 * Admin notice when Elementor is present but older than 3.18.
 *
 * @return void
 */
function mankai_elementor_version_notice() {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Mankai widgets for Elementor need Elementor 3.18 or newer. Your website itself does not require Elementor.', 'mankai-crm' );
	echo '</p></div>';
}

/**
 * Register the Mankai widget category.
 *
 * @param object $elements_manager Elementor elements manager.
 * @return void
 */
function mankai_elementor_register_category( $elements_manager ) {
	if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
		return;
	}
	$elements_manager->add_category(
		'mankai',
		array(
			'title' => esc_html__( 'Mankai', 'mankai-crm' ),
			'icon'  => 'fa fa-plug',
		)
	);
}

/**
 * Widget class files, in load order.
 *
 * @return array<int,string>
 */
function mankai_elementor_widget_files() {
	$files = array(
		'widgets/testimonials.php',
		'widgets/cta.php',
		'widgets/identity.php',
		'widgets/sessions-grid.php',
		'widgets/sessions-slider.php',
		'widgets/portfolio-grid.php',
		'widgets/portfolio-slider.php',
		'widgets/contact-form.php',
		'widgets/gift-card.php',
		'widgets/packages.php',
	);
	if ( mankai_elementor_catalog_widgets_enabled() ) {
		return $files;
	}
	return array_values(
		array_diff(
			$files,
			array(
				'widgets/sessions-grid.php',
				'widgets/sessions-slider.php',
				'widgets/portfolio-grid.php',
				'widgets/portfolio-slider.php',
			)
		)
	);
}

/**
 * Whether the four catalog widgets (sessions / portfolio) may be offered.
 *
 * D14 (2026-09-15): they list offerings and galleries and link to their
 * singles, which any-theme mode retired — the same reason `mankai/offerings`
 * and `mankai/portfolio` leave the block inserter. Legacy theme mode (the
 * companion Photography Theme) keeps all nine widgets. An Elementor page that
 * already holds one renders nothing for it: Elementor skips an element whose
 * widget type is not registered.
 *
 * D15 (2026-09-16): builder exposure brings them back on the same terms as the
 * two index blocks — the singles they link to are live again.
 *
 * @return bool
 */
function mankai_elementor_catalog_widgets_enabled() {
	if ( ! function_exists( 'mankai_website_legacy_theme_mode' ) || mankai_website_legacy_theme_mode() ) {
		return true;
	}
	return function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled();
}

/**
 * Widget classes to register.
 *
 * @return array<int,string>
 */
function mankai_elementor_widget_classes() {
	$classes = array(
		'Mankai_Elementor_Widget_Testimonials',
		'Mankai_Elementor_Widget_Cta',
		'Mankai_Elementor_Widget_Identity',
		'Mankai_Elementor_Widget_Sessions_Grid',
		'Mankai_Elementor_Widget_Sessions_Slider',
		'Mankai_Elementor_Widget_Portfolio_Grid',
		'Mankai_Elementor_Widget_Portfolio_Slider',
		'Mankai_Elementor_Widget_Contact_Form',
		'Mankai_Elementor_Widget_Gift_Card',
		'Mankai_Elementor_Widget_Packages',
	);
	if ( mankai_elementor_catalog_widgets_enabled() ) {
		return $classes;
	}
	return array_values(
		array_diff(
			$classes,
			array(
				'Mankai_Elementor_Widget_Sessions_Grid',
				'Mankai_Elementor_Widget_Sessions_Slider',
				'Mankai_Elementor_Widget_Portfolio_Grid',
				'Mankai_Elementor_Widget_Portfolio_Slider',
			)
		)
	);
}

/**
 * Register Mankai widgets with Elementor.
 *
 * @param object $widgets_manager Elementor widgets manager.
 * @return void
 */
function mankai_elementor_register_widgets( $widgets_manager ) {
	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		return;
	}
	require_once __DIR__ . '/allowed-html.php';
	require_once __DIR__ . '/widget-base.php';
	foreach ( mankai_elementor_widget_files() as $file ) {
		$path = __DIR__ . '/' . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
	if ( ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
		return;
	}
	foreach ( mankai_elementor_widget_classes() as $class ) {
		if ( class_exists( $class ) ) {
			$widgets_manager->register( new $class() );
		}
	}
}

/**
 * Elementor editor or preview iframe.
 *
 * @return bool
 */
function mankai_elementor_is_preview_or_edit() {
	if ( ! class_exists( '\Elementor\Plugin', false ) ) {
		return false;
	}
	if ( ! isset( \Elementor\Plugin::$instance ) || ! is_object( \Elementor\Plugin::$instance ) ) {
		return false;
	}
	$plugin = \Elementor\Plugin::$instance;
	if ( isset( $plugin->preview ) && is_object( $plugin->preview ) && method_exists( $plugin->preview, 'is_preview_mode' ) && $plugin->preview->is_preview_mode() ) {
		return true;
	}
	if ( isset( $plugin->editor ) && is_object( $plugin->editor ) && method_exists( $plugin->editor, 'is_edit_mode' ) && $plugin->editor->is_edit_mode() ) {
		return true;
	}
	return false;
}

/**
 * Make the website style and script handles known to Elementor.
 *
 * Widgets declare these through get_style_depends() / get_script_depends(), so
 * Elementor enqueues them per widget. Registering here means Mankai widgets
 * stay styled on any theme, including themes with no Mankai website support.
 *
 * wp_register_* is a no-op when a handle already exists, so calling this in
 * addition to the normal wp_enqueue_scripts registration is safe.
 *
 * @return void
 */
function mankai_elementor_register_asset_handles() {
	if ( function_exists( 'mankai_website_register_styles' ) ) {
		mankai_website_register_styles();
	}
	if ( function_exists( 'mankai_website_register_scripts' ) ) {
		mankai_website_register_scripts();
	}
	// The Packages widget declares `mankai-package-cards` in get_style_depends().
	// The handle is registered on init priority 5, which already precedes this
	// hook — registering again is a documented no-op and removes the ordering
	// assumption for a host that loads the card module later.
	if ( function_exists( 'mankai_package_cards_register_style' ) ) {
		mankai_package_cards_register_style();
	}
}

/**
 * Load the website CSS inside the Elementor editor and preview iframe.
 *
 * Without this the editor canvas shows unstyled widget markup even though the
 * published page is correct.
 *
 * @return void
 */
function mankai_elementor_enqueue_editor_assets() {
	if ( ! mankai_elementor_is_preview_or_edit() ) {
		return;
	}
	if ( function_exists( 'mankai_website_context_forbidden' ) && mankai_website_context_forbidden() ) {
		return;
	}
	mankai_elementor_register_asset_handles();
	if ( ! function_exists( 'wp_enqueue_style' ) || ! function_exists( 'mankai_website_style_handles' ) ) {
		return;
	}
	foreach ( mankai_website_style_handles() as $handle ) {
		wp_enqueue_style( $handle );
	}
	wp_enqueue_style( 'mankai-website-motion' );
	// mankai_website_style_handles() is the widget sheet plus skin slugs; the package
	// card sheet is its own handle, so without this line the Packages widget
	// renders unstyled on the editor canvas while the published page is right.
	wp_enqueue_style( 'mankai-package-cards' );
	if ( function_exists( 'wp_enqueue_script' ) ) {
		wp_enqueue_script( 'mankai-website-motion' );
		wp_enqueue_script( 'mankai-website-nav' );
	}
}

/**
 * Wire the widget compatibility layer. Runs only after elementor/loaded.
 *
 * @return void
 */
function mankai_elementor_on_loaded() {
	if ( ! mankai_elementor_version_ok() ) {
		add_action( 'admin_notices', 'mankai_elementor_version_notice' );
		return;
	}

	add_action( 'elementor/elements/categories_registered', 'mankai_elementor_register_category' );
	add_action( 'elementor/widgets/register', 'mankai_elementor_register_widgets' );

	// D15 (2026-09-16): the six Mankai dynamic tags. Required here, never at
	// file scope — this module must stay inert when Elementor is absent.
	require_once __DIR__ . '/allowed-html.php';
	require_once __DIR__ . '/dynamic-tags.php';
	add_action( 'elementor/dynamic_tags/register', 'mankai_elementor_register_dynamic_tags' );

	add_action( 'elementor/frontend/after_register_styles', 'mankai_elementor_register_asset_handles' );
	add_action( 'elementor/frontend/after_register_scripts', 'mankai_elementor_register_asset_handles' );
	add_action( 'elementor/frontend/after_enqueue_styles', 'mankai_elementor_enqueue_editor_assets' );
	add_action( 'elementor/preview/enqueue_styles', 'mankai_elementor_enqueue_editor_assets' );
}

/**
 * Attach the compatibility layer regardless of plugin load order.
 *
 * Elementor fires `elementor/loaded` while it boots. Depending on plugin order
 * that can happen before this file is included, in which case an add_action()
 * alone would never run and no Mankai widget would register. Run immediately
 * when the action already fired, otherwise wait for it.
 *
 * @return void
 */
function mankai_elementor_boot() {
	static $done = false;
	if ( $done ) {
		return;
	}
	if ( function_exists( 'did_action' ) && did_action( 'elementor/loaded' ) ) {
		$done = true;
		mankai_elementor_on_loaded();
		return;
	}
	if ( function_exists( 'add_action' ) ) {
		$done = true;
		add_action( 'elementor/loaded', 'mankai_elementor_on_loaded', 10 );
	}
}

mankai_elementor_boot();

/**
 * Notice for an outdated Elementor even if elementor/loaded already fired.
 *
 * @return void
 */
function mankai_elementor_maybe_notice_old_version() {
	if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
		return;
	}
	if ( mankai_elementor_version_ok() ) {
		return;
	}
	add_action( 'admin_notices', 'mankai_elementor_version_notice' );
}
add_action( 'plugins_loaded', 'mankai_elementor_maybe_notice_old_version', 20 );
