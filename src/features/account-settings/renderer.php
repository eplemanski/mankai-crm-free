<?php
/**
 * Staff account profile — global slide-over (any staff route).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the account panel's frame styles on the phone surface (desktop gets them from staff-core).
 *
 * The phone stylesheet (mobile.css) skins the panel but leaves its frame to this sheet: a fixed column
 * whose body scrolls between the header and the Save bar. The staff shell is an admin.php page, so this
 * runs on admin_enqueue_scripts, and early (priority 5) so mobile.css, which the shell queues at the
 * default priority, comes after it and keeps the last word.
 */
function mankai_portal_account_settings_enqueue_css() {
	/*
	 * Audit A2-04. The two old conditions were not context checks at all.
	 * MANKAI_ADMIN_PORTAL_ACTIVE is defined unconditionally on every request (see
	 * A2-12), and mankai_admin_portal_is_mobile_surface() is a pure query-arg /
	 * cookie / wp_is_mobile() test with no route awareness - true for any phone
	 * on any URL. So on a public page viewed from a phone this ran in full. The
	 * stylesheet itself did not print, but only by accident: its declared
	 * dependency cp-mobile-render is never registered on the frontend and
	 * WP_Dependencies silently drops the handle.
	 *
	 * The real damage was the surface check itself. mankai_admin_portal_is_mobile_surface()
	 * calls mankai_admin_portal_sync_surface_cookie(), which setcookie()s
	 * mankai_admin_surface on ANONYMOUS public traffic - and a response that sets a
	 * cookie is bypassed or varied by essentially every page cache. So this hook
	 * was quietly defeating full-page caching for every phone visitor to the
	 * marketing site.
	 *
	 * The staff-screen test now runs FIRST, so the cookie-setting helper is never
	 * reached on public traffic. The sheet no longer declares cp-mobile-render as a
	 * dependency (it has to print before that sheet), so these two tests are the
	 * whole gate.
	 */
	if ( ! function_exists( 'mankai_admin_portal_is_staff_screen' ) || ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mobile_surface' ) || ! mankai_admin_portal_is_mobile_surface() ) {
		return;
	}
	$rel  = 'assets/css/shell/account-panel.css';
	$path = ( defined( 'MANKAI_PORTAL_DIR' ) ? trailingslashit( MANKAI_PORTAL_DIR ) : '' ) . $rel;
	$url  = ( defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : '' ) . $rel;
	if ( '' === $url || ! file_exists( $path ) ) {
		return;
	}
	$ver = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: (string) filemtime( $path );
	wp_enqueue_style( 'mankai-staff-account-panel', $url, array(), $ver );
}
add_action( 'wp_enqueue_scripts', 'mankai_portal_account_settings_enqueue_css', 30 );
add_action( 'admin_enqueue_scripts', 'mankai_portal_account_settings_enqueue_css', 5 );

/**
 * Current page URL that should reopen the account panel after save.
 *
 * @return string
 */
function mankai_admin_portal_account_panel_return_url() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- becomes a return URL that is printed with esc_attr() and checked by wp_safe_redirect() when used.
	$url = ( '' !== $uri ) ? preg_replace( '#^(https?://[^/]+).*$#i', '$1', home_url() ) . $uri : ''; // The URI already starts with a sub-directory install's path; home_url( $uri ) doubled it.
	if ( '' === $url && function_exists( 'mankai_admin_portal_url' ) ) {
		$url = mankai_admin_portal_url( '' );
	}
	$strip = array(
		'cp_account',
		'cp_mobile_account_saved',
		'cp_mobile_avatar_saved',
		'cp_mobile_avatar_removed',
		'cp_mobile_avatar_error',
	);
	$url   = remove_query_arg( $strip, $url );
	if ( false !== strpos( $url, '/account-settings' ) && function_exists( 'mankai_admin_portal_url' ) ) {
		$url = mankai_admin_portal_url( '' );
	}
	return add_query_arg( 'cp_account', '1', $url );
}

/**
 * Whether this request should open the account panel.
 *
 * @return bool
 */
function mankai_admin_portal_account_panel_should_open() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only UI state.
	$requested = ! empty( $_GET['cp_account'] )
		|| ! empty( $_GET['cp_mobile_account_saved'] )
		|| ! empty( $_GET['cp_mobile_avatar_saved'] )
		|| ! empty( $_GET['cp_mobile_avatar_removed'] )
		|| ! empty( $_GET['cp_mobile_avatar_error'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! $requested ) {
		return false;
	}

	// Audit B1-05: the query arg alone used to decide, so the slide-over
	// rendered ALREADY OPEN on any staff route that happened to carry
	// ?cp_account=1 - a bookmark, a refresh, or a back navigation. Every
	// producer of this arg (src/shell/actions.php:2903, :2927, :2974, :2999 and
	// mankai_admin_portal_account_settings_redirect()) targets the default overview
	// route via mankai_admin_portal_url( '', ... ), so that is the only route on
	// which auto-open is intended.
	$route = function_exists( 'mankai_admin_portal_parse_admin_route_query' )
		? mankai_admin_portal_parse_admin_route_query()
		: '';

	/**
	 * Routes on which the account panel may open itself from a query arg.
	 *
	 * @param string[] $routes Route slugs ( '' is the overview route ).
	 */
	$routes = (array) apply_filters(
		'mankai_portal_account_panel_auto_open_routes',
		array( '', 'overview', 'dashboard' )
	);

	return in_array( $route, $routes, true );
}

/**
 * Redirect leftover /mkportal/account-settings/ bookmarks to Overview + panel.
 *
 * @param array<string, mixed> $query Extra query args.
 */
function mankai_admin_portal_account_settings_redirect( $query = array() ) {
	$query               = is_array( $query ) ? $query : array();
	$query['cp_account'] = '1';
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		$query['cp_surface'] = 'mobile';
	}
	$to = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '', $query ) : home_url( '/' );
	wp_safe_redirect( $to );
	exit;
}

/**
 * Shared args for the account profile partial.
 *
 * @param WP_User              $user       Current user.
 * @param array<string, mixed> $foundation Portal foundation settings.
 * @param string               $avatar_url Resolved custom avatar URL or empty.
 * @param string               $layout     Unused (kept for callers).
 * @return array<string, mixed>
 */
function mankai_portal_account_settings_partial_args( $user, $foundation, $avatar_url, $layout = 'desktop' ) {
	unset( $foundation, $layout );
	$return = function_exists( 'mankai_admin_portal_account_panel_return_url' )
		? mankai_admin_portal_account_panel_return_url()
		: '';

	return array(
		'user'           => $user,
		'avatar_url'     => $avatar_url,
		'return_url'     => $return,
		'nonce_account'  => wp_create_nonce( 'mankai_portal_mobile_account' ),
		'nonce_avatar'   => wp_create_nonce( 'mankai_portal_mobile_avatar' ),
		'saved_account'  => ! empty( $_GET['cp_mobile_account_saved'] ),
		'saved_avatar'   => ! empty( $_GET['cp_mobile_avatar_saved'] ),
		'removed_avatar' => ! empty( $_GET['cp_mobile_avatar_removed'] ),
		'avatar_error'   => ! empty( $_GET['cp_mobile_avatar_error'] ),
	);
}

/**
 * The panel's Save button: the phone kit's green button on the phone, the desktop CRM's green (success) button elsewhere.
 *
 * @return string Markup, escaped where it is built.
 */
function mankai_admin_portal_account_panel_save_button_html() {
	$label = __( 'Save', 'mankai-crm' );
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() && function_exists( 'mankai_mobile_button_inner' ) ) {
		return '<button type="submit" form="cpm-acct-save-form" class="cpm-action-primary cpm-action-primary--save">' . mankai_mobile_button_inner( $label, 'check' ) . '</button>';
	}
	// Ctrl/Cmd+S presses it (assets/js/cp-shortcuts.js): it only keeps what was typed into the person's own profile.
	$check = mankai_portal_account_panel_icon( 'check', 16 );
	return '<button type="submit" form="cpm-acct-save-form" class="crm-btn crm-btn--success cp-account-panel__save" data-cp-shortcut-save>' . $check . '<span>' . esc_html( $label ) . '</span></button>';
}

/**
 * The desktop panel's footer, two rows of which one shows at a time (the panel's data-cp-acct-mode decides, and
 * assets/js/account-panel.js changes it): in the view, the Clients pane's foot (icon buttons for the WordPress
 * profile and Log out on the left, Edit on the right); in the edit view, Cancel and the green Save.
 *
 * @return string Markup, escaped where it is built.
 */
function mankai_admin_portal_account_panel_footer_html() {
	$icon    = static function ( $name ) {
		return mankai_portal_account_panel_icon( $name, 18 );
	};
	$profile = __( 'Open your WordPress profile', 'mankai-crm' );
	$logout  = __( 'Log out', 'mankai-crm' );

	// The logout address is a plain link with its nonce: the page's click handler (assets/js/pwa-registration.js) knows it.
	$html  = '<div class="cp-pane-foot-row cp-account-panel__only-view">';
	$html .= '<div class="cp-pane-foot-left">';
	$html .= '<a class="cp-pane-iconbtn" href="' . esc_url( get_edit_profile_url( get_current_user_id() ) ) . '" title="' . esc_attr( $profile ) . '" aria-label="' . esc_attr( $profile ) . '">' . $icon( 'user' ) . '</a>';
	$html .= '<a class="cp-pane-iconbtn cp-pane-iconbtn--danger" href="' . esc_url( mankai_admin_portal_staff_logout_url() ) . '" title="' . esc_attr( $logout ) . '" aria-label="' . esc_attr( $logout ) . '">' . $icon( 'log-out' ) . '</a>';
	$html .= '</div>';
	$html .= '<button type="button" class="crm-btn crm-btn--primary" data-cp-acct-edit>' . esc_html__( 'Edit', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="cp-pane-foot-row cp-account-panel__only-edit">';
	$html .= '<button type="button" class="crm-btn crm-btn--secondary" data-cp-acct-cancel>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	$html .= mankai_admin_portal_account_panel_save_button_html();
	$html .= '</div>';
	return $html;
}

/**
 * The opening of one accordion section of the desktop panel's edit view: a native details element, closed, whose
 * summary is the section's title (and one line saying what is inside) with a chevron. Whoever opens one prints
 * the section's content and then mankai_portal_account_panel_accordion_close(). The sections modules add on the
 * mankai_mobile_account_settings_sections hook use it on the desktop; the phone app's page does not.
 *
 * @param string $id    Short name of the section (notifications, security).
 * @param string $title Title.
 * @param string $hint  One line under the title saying what is inside.
 * @return string Markup, escaped where it is built.
 */
function mankai_portal_account_panel_accordion_open( $id, $title, $hint = '' ) {
	$chevron = mankai_portal_account_panel_icon( 'chevron-down', 18 );
	$hint    = '' === $hint ? '' : '<span class="cp-account-acc__hint">' . esc_html( $hint ) . '</span>';
	return '<details class="cp-account-acc" data-cp-acct-acc="' . esc_attr( $id ) . '">'
		. '<summary class="cp-account-acc__head"><span class="cp-account-acc__text"><span class="cp-account-acc__title">' . esc_html( $title ) . '</span>' . $hint . '</span><span class="cp-account-acc__chev">' . $chevron . '</span></summary>'
		. '<div class="cp-account-acc__body">';
}

/**
 * The end of an accordion section opened by mankai_portal_account_panel_accordion_open().
 *
 * @return string Markup.
 */
function mankai_portal_account_panel_accordion_close() {
	return '</div></details>';
}

/**
 * The panel's Close button: the phone kit's Close pill on the phone, the desktop CRM's icon button elsewhere.
 * Either way it keeps the id and the data attribute admin-portal-shell.js wires to close the panel.
 *
 * @return string Markup, escaped where it is built.
 */
function mankai_admin_portal_account_panel_close_button_html() {
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() && function_exists( 'mankai_mobile_close_pill' ) ) {
		return mankai_mobile_close_pill(
			'',
			array(
				'id'                       => 'cp-account-panel-close',
				'data-cp-side-panel-close' => 'account',
			)
		);
	}
	$icon = '<svg class="cp-account-panel__close-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
	return '<button type="button" class="cp-account-panel__close cp-sv-side-panel__close" id="cp-account-panel-close" data-cp-side-panel-close="account" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">' . $icon . '<span class="cp-account-panel__close-label">' . esc_html__( 'Close', 'mankai-crm' ) . '</span></button>';
}

/**
 * The address that signs the person out of the desktop CRM: WordPress's own logout link with its nonce (so it
 * signs out at once instead of asking "do you really want to"), returning to the CRM, which sends a signed-out
 * visitor to the sign-in screen. The menu under the person's name and the account panel both print it as a plain
 * link, never a form or a script: the page's click handler (assets/js/pwa-registration.js) knows
 * a logout link, and before the page goes it drops this browser's push subscription and clears the saved pages,
 * as it does for the phone app's Log out.
 *
 * @return string
 */
function mankai_admin_portal_staff_logout_url() {
	$home = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '' ) : admin_url();
	return wp_logout_url( $home );
}

/**
 * The drawing of each icon the account panel uses, by name: the inside of a 24x24 SVG. They are the line icons the
 * phone app draws too, kept here so the desktop panel needs nothing from the phone app's render layer.
 *
 * @return array<string,string>
 */
function mankai_portal_account_panel_icon_shapes() {
	return array(
		'camera'        => '<path d="M23 19a2 2 0 01-2 2H3a2 2 0 01-2-2V8a2 2 0 012-2h4l2-3h6l2 3h4a2 2 0 012 2z"/><circle cx="12" cy="13" r="4"/>',
		'check'         => '<polyline points="20 6 9 17 4 12"/>',
		'chevron-down'  => '<polyline points="6 9 12 15 18 9"/>',
		'chevron-right' => '<polyline points="9 18 15 12 9 6"/>',
		'log-out'       => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
		'trash'         => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/>',
		'upload'        => '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
		'user'          => '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
	);
}

/**
 * One of the account panel's icons as inline SVG, or '' when the name is unknown.
 *
 * @param string $name Icon name, a key of mankai_portal_account_panel_icon_shapes().
 * @param int    $size Width and height in pixels.
 * @return string Static SVG markup, safe to print as is.
 */
function mankai_portal_account_panel_icon( $name, $size = 18 ) {
	$shapes = mankai_portal_account_panel_icon_shapes();
	$name   = (string) $name;
	if ( ! isset( $shapes[ $name ] ) ) {
		return '';
	}
	$size = max( 8, absint( $size ) );
	return '<svg class="cp-account-icon" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $shapes[ $name ] . '</svg>';
}

/**
 * Whether the panel is the phone app's: the phone surface, with the phone app's render layer loaded to print its page.
 *
 * @return bool
 */
function mankai_portal_account_panel_is_phone() {
	return function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() && function_exists( 'mankai_mobile_partial' );
}

/**
 * Print one of the desktop panel's partials (partials/index.php, which hands the phone app its own page, or
 * partials/desktop.php) with its values as plain variables. This is what the phone app's loader
 * (mankai_mobile_partial()) does for the phone's page; the desktop panel has its own, since the phone app's render
 * layer loads only on the phone surface.
 *
 * @param string               $name Partial file name without .php: 'index' or 'desktop'.
 * @param array<string, mixed> $data Values the partial reads as variables ($mankai_user, $mankai_avatar_url, ...).
 */
function mankai_portal_account_settings_partial( $name, array $data = array() ) {
	if ( ! in_array( $name, array( 'index', 'desktop' ), true ) ) {
		return;
	}
	// The partial reads each value as $mankai_<key>; the keys come from this feature's own code, never from the request.
	foreach ( $data as $mankai_key => $mankai_value ) {
		if ( is_string( $mankai_key ) && 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $mankai_key ) ) {
			${ 0 === strpos( $mankai_key, 'mankai_' ) ? $mankai_key : 'mankai_' . $mankai_key } = $mankai_value;
		}
	}
	unset( $mankai_key, $mankai_value );
	include __DIR__ . '/partials/' . $name . '.php';
}

/**
 * Global account slide-over markup (empty when the user cannot manage options).
 *
 * @return string
 */
function mankai_admin_portal_render_account_panel_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	// Once per page; whole in every shell the app draws to read (shared/print-once.php).
	if ( ! mankai_portal_print_once( 'account-panel' ) ) {
		return '';
	}

	$user       = wp_get_current_user();
	$avatar_url = function_exists( 'mankai_portal_get_user_profile_picture_url' )
		? mankai_portal_get_user_profile_picture_url( $user->ID )
		: '';
	$open       = function_exists( 'mankai_admin_portal_account_panel_should_open' )
		&& mankai_admin_portal_account_panel_should_open();
	// The phone's header holds only the Close pill; its content opens with the "Account" heading
	// (src/mobile/partials/account-settings/phone.php), like every phone page about one thing.
	$phone_panel = mankai_portal_account_panel_is_phone();
	// The desktop panel asks "Leave without saving?" before Close, Cancel, the backdrop, Esc or a link throws edits away.
	$guard_attrs = ( ! $phone_panel && function_exists( 'mankai_portal_unsaved_guard_panel_attrs' ) )
		? mankai_portal_unsaved_guard_panel_attrs( '#cp-account-panel-close, [data-cp-acct-cancel]', '#cp-account-panel-scrim', array( 'restore' => true ) )
		: '';
	// The desktop panel opens showing the person (view); Edit shows the fields (assets/js/account-panel.js).
	$mode_attr = $phone_panel ? '' : ' data-cp-acct-mode="view"';

	ob_start();
	?>
	<aside
		class="cp-account-panel<?php echo $open ? ' is-open' : ''; ?>"
		id="cp-account-panel"
		data-cp-side-panel="account"<?php echo $mode_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute. ?>
		aria-label="<?php echo esc_attr__( 'Account', 'mankai-crm' ); ?>"
		aria-hidden="<?php echo $open ? 'false' : 'true'; ?>"
		<?php echo $open ? '' : 'hidden'; ?>
		<?php echo $guard_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>
	>
		<div class="cp-account-panel__inner">
			<div class="cp-account-panel__header">
				<div class="cp-account-panel__header-row">
					<?php if ( ! $phone_panel ) : ?>
						<h2 class="cp-account-panel__title" id="cp-account-panel-title"><?php esc_html_e( 'Account', 'mankai-crm' ); ?></h2>
					<?php endif; ?>
					<?php echo mankai_admin_portal_account_panel_close_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
				</div>
			</div>
			<div class="cp-account-panel__body">
				<?php
				mankai_portal_account_settings_partial(
					'index',
					mankai_portal_account_settings_partial_args( $user, array(), $avatar_url, 'desktop' )
				);
				?>
			</div>
			<div class="cp-account-panel__footer">
				<?php echo $phone_panel ? mankai_admin_portal_account_panel_save_button_html() : mankai_admin_portal_account_panel_footer_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
			</div>
		</div>
	</aside>
	<?php
	$html     = (string) ob_get_clean();
	$html .= '<div class="cp-account-panel__scrim' . ( $open ? ' is-visible' : '' ) . '" id="cp-account-panel-scrim"' . ( $open ? '' : ' hidden' ) . '></div>';
	return $html;
}

/**
 * Print the account slide-over when the shell wrap did not (admin.php body).
 */
function mankai_admin_portal_print_account_panel_if_needed() {
	if ( ! function_exists( 'mankai_admin_portal_is_staff_screen' ) || ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	echo mankai_admin_portal_render_account_panel_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'admin_footer', 'mankai_admin_portal_print_account_panel_if_needed', 5 );
add_action( 'wp_footer', 'mankai_admin_portal_print_account_panel_if_needed', 5 );

/**
 * The account-settings route only opens the account panel on Overview, so redirect before the admin
 * header: from the page callback the redirect fails (headers already sent) and leaves a blank page.
 *
 * @return void
 */
function mankai_admin_portal_account_settings_route_redirect() {
	if ( function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) && mankai_admin_portal_is_mankai_admin_request()
		&& 'account-settings' === mankai_admin_portal_parse_admin_route_query() && current_user_can( 'manage_options' ) ) {
		mankai_admin_portal_account_settings_redirect();
	}
}
add_action( 'admin_init', 'mankai_admin_portal_account_settings_route_redirect', 1 );

/**
 * Legacy /mkportal/account-settings/ — open the panel on Overview instead.
 */
function mankai_portal_admin_account_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to view this page.', 'mankai-crm' ) );
	}
	mankai_admin_portal_account_settings_redirect();
}

/**
 * The phone's account route data: whether this user may not open the page.
 *
 * @param string               $route_slug   Route.
 * @param array<string, mixed> $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_account_settings( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );
	return array(
		'forbidden' => ! current_user_can( 'manage_options' ),
	);
}

/**
 * The phone's account route: the account panel opens over the home page; a user who may not gets a notice.
 *
 * @param string               $route_slug Route.
 * @param array<string, mixed> $data       From mankai_mobile_data_account_settings.
 */
function mankai_mobile_render_account_settings( $route_slug, $data ) {
	unset( $route_slug );

	// mankai_mobile_header() is in the phone app's render layer (src/mobile/bootstrap.php), loaded on the phone surface.
	if ( ! function_exists( 'mankai_mobile_header' ) ) {
		return;
	}
	if ( ! empty( $data['forbidden'] ) ) {
		mankai_mobile_header(
			array(
				'title'      => __( 'Account', 'mankai-crm' ),
				'show_back'  => true,
				'back_url'   => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '', array( 'cp_surface' => 'mobile' ) ) : '',
				'show_tasks' => false,
			)
		);
		echo '<div class="cpm-account-settings cpm-account-settings--surface"><p class="cpm-muted">' . esc_html__( 'You are not allowed to view this page.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	mankai_admin_portal_account_settings_redirect();
}
