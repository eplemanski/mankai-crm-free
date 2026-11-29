<?php
/**
 * The classic Login Page screen (admin.php?page=mankai-crm-menu-login): the sign-in address,
 * registration, the logo and the two button colors, and where it saves.
 *
 * The advanced design (layout, fonts, button shape, spacing, titles, background photos) is an
 * add-on's: it plugs into the filters and actions below. Whatever it
 * saved stays in the stored row when it is not there (a free build, or an add-on that is switched off).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


// ====== ENQUEUE MEDIA LIBRARY ON OUR PAGE ======

/**
 * Enqueues the media library and color picker on the login customizer screen.
 *
 * @param string $hook Admin page hook suffix.
 * @return void
 */
function mankai_portal_login_page_enqueue( $hook ) {
	if ( false === strpos( (string) $hook, 'mankai-crm-menu-login' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );
}


// ====== RENDER PAGE ======

/**
 * The words assets/js/login-customizer.js writes into the enable bar when the switch moves.
 *
 * @return array<string, string>
 */
function mankai_login_customizer_script_words() {
	return array(
		'active'   => __( 'Custom Login Page is Active', 'mankai-crm' ),
		'disabled' => __( 'Custom Login Page is Disabled', 'mankai-crm' ),
	);
}

/**
 * The screen's tabs: slug => label.
 *
 * Free has General and Branding. An add-on adds Titles and Image Slider through the filter.
 *
 * @return array<string,string>
 */
function mankai_portal_login_screen_tabs() {
	$tabs = array(
		'general'  => __( 'General', 'mankai-crm' ),
		'branding' => __( 'Branding', 'mankai-crm' ),
	);
	/**
	 * Filters the Login Page screen's tabs. A tab added here renders its panel on the
	 * mankai_portal_login_screen_panels action.
	 *
	 * @param array<string,string> $tabs Tab slug => label.
	 */
	return (array) apply_filters( 'mankai_portal_login_screen_tabs', $tabs );
}

/**
 * The address of one of the screen's tabs.
 *
 * @param string $tab Tab slug.
 * @return string
 */
function mankai_portal_login_screen_tab_url( $tab ) {
	return add_query_arg(
		array(
			'page'      => 'mankai-crm-menu-login',
			'cp_ls_tab' => $tab,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Renders the login page customizer settings screen.
 *
 * @return void
 */
function mankai_portal_admin_login_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}

	$cfg   = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	$saved = ! empty( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$tabs  = mankai_portal_login_screen_tabs();
	$tab   = sanitize_key( wp_unslash( $_GET['cp_ls_tab'] ?? 'general' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$tab   = isset( $tabs[ $tab ] ) ? $tab : 'general';

	?>

	<div class="wrap cp-admin-wrap cp-ls-wrap">
		<h1 class="cp-ls-page-title"><?php esc_html_e( 'Login Page Customizer', 'mankai-crm' ); ?></h1>

		<?php if ( $saved ) : ?>
			<div class="cp-ls-toast" role="status">
				<p class="cp-ls-toast__text"><?php esc_html_e( 'Login settings saved.', 'mankai-crm' ); ?></p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mankai_portal_save_login_settings', 'cp_ls_nonce' ); ?>
			<input type="hidden" name="action" value="mankai_portal_save_login_settings">
			<input type="hidden" name="cp_ls_tab" id="cp-ls-tab-input" value="<?php echo esc_attr( $tab ); ?>">

			<!-- Enable Toggle -->
			<div class="cp-ls-enable <?php echo empty( $cfg['enabled'] ) ? 'is-off' : 'is-on'; ?>" id="cp-ls-enable-bar">
				<span class="cp-ls-enable__label"><?php echo empty( $cfg['enabled'] ) ? esc_html__( 'Custom Login Page is Disabled', 'mankai-crm' ) : esc_html__( 'Custom Login Page is Active', 'mankai-crm' ); ?></span>
				<label class="cp-ls-enable__toggle">
					<input type="checkbox" name="cp_ls[enabled]" value="1" <?php checked( ! empty( $cfg['enabled'] ) ); ?> id="cp-ls-enable-cb">
					<?php echo esc_html__( 'Enable', 'mankai-crm' ); ?>
				</label>
			</div>

			<!-- Tabs -->
			<div class="cp-ls-tabs">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<a href="<?php echo esc_url( mankai_portal_login_screen_tab_url( $k ) ); ?>"
						class="cp-ls-tab <?php echo $tab === $k ? 'is-active' : ''; ?>"
						data-tab="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>

			<?php
			mankai_portal_login_screen_render_general( $cfg, $tab );
			mankai_portal_login_screen_render_branding( $cfg, $tab );
			/**
			 * Fires after the General and Branding panels, inside the form: an add-on renders the panels
			 * of the tabs it adds here.
			 *
			 * @param array<string,mixed> $cfg Login settings.
			 * @param string              $tab The tab in view.
			 */
			do_action( 'mankai_portal_login_screen_panels', $cfg, $tab );
			?>

			<div class="cp-ls-save-bar">
				<button type="submit" class="crm-btn crm-btn--success"><?php esc_html_e( 'Save Login Settings', 'mankai-crm' ); ?></button>
			</div>
		</form>
	</div>

	<?php
	mankai_portal_print_script_file( 'mankai-login-customizer', 'assets/js/login-customizer.js', array( 'mankaiLoginCustomizerWords' => mankai_login_customizer_script_words() ), array( 'jquery' ) );
	/**
	 * Fires after the screen's script: an add-on prints the script for the layout cards and the
	 * slides.
	 *
	 * @param array<string,mixed> $cfg Login settings.
	 */
	do_action( 'mankai_portal_login_screen_scripts', $cfg );
}

/**
 * The General tab: the login address and registration.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @param string              $tab The tab in view.
 * @return void
 */
function mankai_portal_login_screen_render_general( array $cfg, $tab ) {
	?>
	<!-- ═══════════ GENERAL TAB ═══════════ -->
	<div class="cp-ls-panel <?php echo 'general' === $tab ? 'is-active' : ''; ?>" data-panel="general">

		<div class="cp-ls-card">
			<div class="cp-ls-card__head">
				<h2 class="cp-ls-card__title"><span class="dashicons dashicons-admin-links"></span> <?php esc_html_e( 'Login URL', 'mankai-crm' ); ?></h2>
			</div>
			<p class="cp-ls-card__desc"><?php echo wp_kses_post( __( 'Set a custom URL slug for the login page. Every request to <code>wp-login.php</code> is redirected here &mdash; the sign-in POST included, plus password reset, registration and logout. This hides the default entrance; it is not a rate limiter and not a substitute for strong passwords.', 'mankai-crm' ) ); ?></p>

			<div class="cp-ls-row">
				<label class="cp-ls-label"><?php esc_html_e( 'Custom Slug', 'mankai-crm' ); ?></label>
				<div>
					<div class="cp-ls-slug-row">
						<span class="cp-ls-slug-row__base"><?php echo esc_html( home_url( '/' ) ); ?></span>
						<input type="text" class="cp-ls-slug-row__input" name="cp_ls[login_slug]" value="<?php echo esc_attr( $cfg['login_slug'] ); ?>" placeholder="access" />
					</div>
					<p class="cp-ls-help"><?php echo wp_kses_post( __( 'Leave blank to keep default <code>wp-login.php</code>. Password reset emails will use this URL too. Requires pretty permalinks &mdash; with Settings &rarr; Permalinks on &ldquo;Plain&rdquo; the slug cannot resolve, so it stays off rather than lock you out.', 'mankai-crm' ) ); ?></p>
				</div>
			</div>
		</div>

		<div class="cp-ls-card">
			<div class="cp-ls-card__head">
				<h2 class="cp-ls-card__title"><span class="dashicons dashicons-admin-users"></span> <?php esc_html_e( 'Registration', 'mankai-crm' ); ?></h2>
			</div>
			<p class="cp-ls-card__desc"><?php echo wp_kses_post( __( 'Control whether new users can register. This overrides WordPress Settings &rarr; General &rarr; "Anyone can register."', 'mankai-crm' ) ); ?></p>

			<div class="cp-ls-row">
				<label class="cp-ls-label"><?php esc_html_e( 'Allow Registration', 'mankai-crm' ); ?></label>
				<div>
					<label class="cp-ls-check">
						<input type="checkbox" name="cp_ls[registration_enabled]" value="1" <?php checked( ! empty( $cfg['registration_enabled'] ) ); ?>>
						<span><?php esc_html_e( 'Enable user registration on the login page', 'mankai-crm' ); ?></span>
					</label>
				</div>
			</div>
		</div>

		<?php
		/**
		 * Fires after the General tab's cards: an add-on adds the Page Layout card here.
		 *
		 * @param array<string,mixed> $cfg Login settings.
		 */
		do_action( 'mankai_portal_login_screen_general_cards', $cfg );
		?>
	</div>
	<?php
}

/**
 * The Branding tab: the logo and the two button colors.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @param string              $tab The tab in view.
 * @return void
 */
function mankai_portal_login_screen_render_branding( array $cfg, $tab ) {
	?>
	<!-- ═══════════ BRANDING TAB ═══════════ -->
	<div class="cp-ls-panel <?php echo 'branding' === $tab ? 'is-active' : ''; ?>" data-panel="branding">

		<div class="cp-ls-card">
			<div class="cp-ls-card__head">
				<h2 class="cp-ls-card__title"><span class="dashicons dashicons-format-image"></span> <?php esc_html_e( 'Logo', 'mankai-crm' ); ?></h2>
			</div>
			<p class="cp-ls-card__desc"><?php esc_html_e( 'Displayed above the login form. Select from your WordPress Media Library.', 'mankai-crm' ); ?></p>

			<div class="cp-ls-row">
				<label class="cp-ls-label"><?php esc_html_e( 'Logo Image', 'mankai-crm' ); ?></label>
				<div>
					<div class="cp-ls-media" id="cp-ls-logo-wrap">
						<?php if ( ! empty( $cfg['logo_url'] ) ) : ?>
							<img src="<?php echo esc_url( $cfg['logo_url'] ); ?>" id="cp-ls-logo-preview">
						<?php else : ?>
							<div class="cp-ls-media__empty" id="cp-ls-logo-preview">+</div>
						<?php endif; ?>
						<div class="cp-ls-media__btns">
							<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" id="cp-ls-logo-choose"><?php esc_html_e( 'Select from Media', 'mankai-crm' ); ?></button>
							<button type="button" class="crm-btn crm-btn--danger crm-btn--sm" id="cp-ls-logo-remove" <?php echo empty( $cfg['logo_url'] ) ? 'hidden' : ''; ?>><?php esc_html_e( 'Remove', 'mankai-crm' ); ?></button>
						</div>
					</div>
					<input type="hidden" name="cp_ls[logo_url]" id="cp-ls-logo-url" value="<?php echo esc_attr( $cfg['logo_url'] ); ?>">
					<input type="hidden" name="cp_ls[logo_id]" id="cp-ls-logo-id" value="<?php echo esc_attr( $cfg['logo_id'] ?? 0 ); ?>">
				</div>
			</div>
		</div>

		<div class="cp-ls-card">
			<div class="cp-ls-card__head">
				<h2 class="cp-ls-card__title"><span class="dashicons dashicons-admin-customizer"></span> <?php esc_html_e( 'Colors', 'mankai-crm' ); ?></h2>
			</div>
			<p class="cp-ls-card__desc"><?php esc_html_e( 'Button and link colors used on the login page.', 'mankai-crm' ); ?></p>

			<div class="cp-ls-row">
				<label class="cp-ls-label"><?php esc_html_e( 'Primary Color', 'mankai-crm' ); ?></label>
				<div>
					<input type="text" name="cp_ls[color_primary]" value="<?php echo esc_attr( $cfg['color_primary'] ); ?>" class="cp-ls-color" data-default-color="#0a0a0a">
					<p class="cp-ls-help"><?php esc_html_e( 'Button background, links.', 'mankai-crm' ); ?></p>
				</div>
			</div>
			<div class="cp-ls-row">
				<label class="cp-ls-label"><?php esc_html_e( 'Hover Color', 'mankai-crm' ); ?></label>
				<div>
					<input type="text" name="cp_ls[color_primary_hover]" value="<?php echo esc_attr( $cfg['color_primary_hover'] ); ?>" class="cp-ls-color" data-default-color="#262626">
					<p class="cp-ls-help"><?php echo wp_kses_post( __( 'Button &amp; link hover state.', 'mankai-crm' ) ); ?></p>
				</div>
			</div>
		</div>

		<?php
		/**
		 * Fires after the Branding tab's cards: an add-on adds the Typography and Form Style cards here.
		 *
		 * @param array<string,mixed> $cfg Login settings.
		 */
		do_action( 'mankai_portal_login_screen_branding_cards', $cfg );
		?>
	</div>
	<?php
}


// ====== SAVE HANDLER ======

/**
 * Saves the login customizer settings and redirects back to the screen.
 *
 * Free saves its own keys (on or off, address, registration, logo, button colors) and carries every
 * other key of the stored row forward untouched, so a studio's saved look (layout, fonts, button
 * shape, spacing, titles, slides) is never wiped by a save, whether or not the advanced design is
 * available. The filter is where an add-on writes those keys.
 *
 * @return void
 */
function mankai_portal_admin_save_login_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_save_login_settings', 'cp_ls_nonce' );

	$raw = mankai_request_post_form( 'cp_ls', array( 'url' => array( 'logo_url', 'image_url', 'credit_url' ) ) ); // Cleaned as it is read, then field by field below (esc_url_raw, absint, sanitize_hex_color, sanitize_title) or by the Pro filter.

	$previous = get_option( MANKAI_PORTAL_OPT_LOGIN, array() );
	$previous = is_array( $previous ) ? $previous : array();
	$primary  = sanitize_hex_color( (string) ( $raw['color_primary'] ?? '' ) );
	$hover    = sanitize_hex_color( (string) ( $raw['color_primary_hover'] ?? '' ) );
	$settings = array_merge(
		$previous,
		array(
			'enabled'              => ! empty( $raw['enabled'] ),
			'login_slug'           => mankai_portal_login_clean_slug( (string) ( $raw['login_slug'] ?? 'access' ) ),
			'registration_enabled' => ! empty( $raw['registration_enabled'] ),
			'logo_url'             => esc_url_raw( (string) ( $raw['logo_url'] ?? '' ) ),
			'logo_id'              => absint( $raw['logo_id'] ?? 0 ),
			'color_primary'        => $primary ? $primary : '#0a0a0a',
			'color_primary_hover'  => $hover ? $hover : '#262626',
		)
	);

	/**
	 * Filters the login row before the Login Page screen saves it: an add-on writes the advanced
	 * design keys (layout, fonts, button shape, spacing, titles, slides) from the posted fields.
	 *
	 * @param array<string,mixed> $settings The row to save: what is stored, with this save's free keys on top.
	 * @param array<string,mixed> $raw      Posted `cp_ls` fields, unslashed.
	 * @param array<string,mixed> $previous The row as stored before this save.
	 */
	$settings = apply_filters( 'mankai_portal_login_screen_row', $settings, $raw, $previous );

	update_option( MANKAI_PORTAL_OPT_LOGIN, $settings, false );

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'      => 'mankai-crm-menu-login',
				'cp_ls_tab' => sanitize_key( wp_unslash( $_POST['cp_ls_tab'] ?? 'general' ) ),
				'saved'     => '1',
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
