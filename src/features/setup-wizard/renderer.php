<?php
/**
 * Setup wizard page (admin.php?page=mankai-crm-menu-setup): the frame.
 *
 * Steps on a rail at the left, the current step on the right, Back / Continue
 * underneath. The steps themselves are in steps.php, the add-on steps in
 * addons.php, the values they show in state.php, and saving in save.php.
 * Loaded on admin_init for this screen only
 * (src/core/lazy-staff-map.php), or on every request when lazy boot is off.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/state.php';
require_once __DIR__ . '/steps.php';
require_once __DIR__ . '/addons.php';
require_once __DIR__ . '/chat.php';

add_action( 'admin_enqueue_scripts', 'mankai_portal_setup_wizard_enqueue', 20 );
add_filter( 'admin_body_class', 'mankai_portal_setup_wizard_body_class' );

/**
 * Whether the current admin screen is the wizard.
 *
 * @return bool
 */
function mankai_portal_setup_wizard_is_screen() {
	global $plugin_page;
	return 'mankai-crm-menu-setup' === $plugin_page;
}

/**
 * The wizard page.
 *
 * @return void
 */
function mankai_portal_admin_setup_wizard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}

	wp_enqueue_media();

	$state = mankai_portal_setup_wizard_state();
	$steps = mankai_portal_setup_wizard_steps();
	$total = count( $steps );
	?>
	<div class="wrap cp-admin-wrap cp-setup-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Set up Mankai CRM', 'mankai-crm' ); ?></h1>
		<div class="cp-setup" id="cp-setup">
			<?php mankai_portal_setup_wizard_render_rail( $steps, $state ); ?>
			<form class="cp-setup__main" id="cp-setup-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<?php wp_nonce_field( 'mankai_portal_complete_wizard', 'cp_portal_wizard_nonce' ); ?>
				<input type="hidden" name="action" value="mankai_portal_complete_wizard" />
				<div class="cp-setup__topbar">
					<span class="cp-setup__save-state" id="cp-setup-save-state" role="status" aria-live="polite"></span>
					<span class="cp-setup__count" id="cp-setup-count">
						<?php
						/* translators: 1: step number, 2: number of steps. */
						echo esc_html( sprintf( __( 'Step %1$d of %2$d', 'mankai-crm' ), 1, $total ) );
						?>
					</span>
				</div>
				<div class="cp-setup__scroll" id="cp-setup-scroll">
					<?php
					$index = 0;
					foreach ( $steps as $key => $step ) :
						++$index;
						?>
						<section class="cp-setup__panel" id="cp-setup-panel-<?php echo esc_attr( $key ); ?>" data-step="<?php echo esc_attr( $key ); ?>" aria-labelledby="cp-setup-title-<?php echo esc_attr( $key ); ?>" <?php echo 1 === $index ? '' : 'hidden'; ?>>
							<?php
							call_user_func(
								$step['render'],
								$state,
								array(
									'key'   => $key,
									'index' => $index,
									'total' => $total,
								)
							);
							?>
						</section>
					<?php endforeach; ?>
				</div>
				<?php mankai_portal_setup_wizard_render_footer( $total, $state ); ?>
			</form>
		</div>
	</div>
	<?php
}

/**
 * The rail: Mankai mark, the steps (done ones jump back), and Exit.
 *
 * On a re-run every step is open from the start.
 *
 * @param array<string,array<string,mixed>> $steps Steps from mankai_portal_setup_wizard_steps().
 * @param array<string,mixed>               $state Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_render_rail( array $steps, array $state ) {
	$first = (string) array_key_first( $steps );
	?>
	<aside class="cp-setup__rail">
		<div class="cp-setup__brand">
			<img src="<?php echo esc_url( trailingslashit( MANKAI_PORTAL_URL ) . 'assets/branding/mankai-logo-white.svg' ); ?>" alt="" width="24" height="24" />
			<span>Mankai CRM</span>
			<?php if ( '' !== $state['plan_label'] ) : ?>
				<span class="cp-setup__pill<?php echo $state['plan_active'] ? ' cp-setup__pill--pro' : ''; ?>"><?php echo esc_html( $state['plan_label'] ); ?></span>
			<?php endif; ?>
		</div>
		<nav aria-label="<?php esc_attr_e( 'Setup steps', 'mankai-crm' ); ?>">
			<ol class="cp-setup__steps">
				<?php foreach ( $steps as $key => $step ) : ?>
					<li class="cp-setup__step<?php echo $first === $key ? ' is-current' : ''; ?>" data-step-item="<?php echo esc_attr( $key ); ?>">
						<button type="button" class="cp-setup__step-btn" data-goto="<?php echo esc_attr( $key ); ?>" <?php disabled( $first !== $key && ! $state['is_rerun'] ); ?> <?php echo $first === $key ? 'aria-current="step"' : ''; ?>>
							<span class="cp-setup__step-dot">
								<?php
								mankai_portal_setup_wizard_icon( $step['icon'], 'cp-setup__step-icon' );
								mankai_portal_setup_wizard_icon( 'check', 'cp-setup__step-check' );
								?>
							</span>
							<span class="cp-setup__step-text">
								<span class="cp-setup__step-title"><?php echo esc_html( $step['title'] ); ?></span>
								<span class="cp-setup__step-sub"><?php echo esc_html( $step['sub'] ); ?></span>
							</span>
						</button>
					</li>
				<?php endforeach; ?>
			</ol>
		</nav>
		<div class="cp-setup__rail-foot">
			<a class="cp-setup__exit" href="<?php echo esc_url( $state['exit_url'] ); ?>">
				<?php mankai_portal_setup_wizard_icon( 'arrow-left' ); ?>
				<?php esc_html_e( 'Exit setup', 'mankai-crm' ); ?>
			</a>
		</div>
	</aside>
	<?php
}

/**
 * Back, one progress bar per step, and Continue (Finish on the last step).
 *
 * @param int                 $total Number of steps.
 * @param array<string,mixed> $state Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_render_footer( $total, array $state ) {
	?>
	<div class="cp-setup__footer">
		<button type="button" class="crm-btn crm-btn--secondary cp-setup__back" id="cp-setup-back" hidden>
			<?php mankai_portal_setup_wizard_icon( 'arrow-left' ); ?>
			<span><?php esc_html_e( 'Back', 'mankai-crm' ); ?></span>
		</button>
		<div class="cp-setup__progress" aria-hidden="true">
			<?php for ( $i = 1; $i <= $total; $i++ ) : ?>
				<span class="cp-setup__progress-bar<?php echo 1 === $i ? ' is-done' : ''; ?>"></span>
			<?php endfor; ?>
		</div>
		<button type="button" class="crm-btn crm-btn--primary cp-setup__next" id="cp-setup-next">
			<span class="cp-setup__btn-label"><?php echo $state['is_rerun'] ? esc_html__( 'Continue', 'mankai-crm' ) : esc_html__( 'Get started', 'mankai-crm' ); ?></span>
			<?php mankai_portal_setup_wizard_icon( 'arrow-right' ); ?>
		</button>
		<button type="submit" class="crm-btn crm-btn--success cp-setup__finish" id="cp-setup-finish" hidden>
			<?php mankai_portal_setup_wizard_icon( 'check' ); ?>
			<span class="cp-setup__btn-label"><?php echo $state['is_rerun'] ? esc_html__( 'Save changes', 'mankai-crm' ) : esc_html__( 'Finish setup', 'mankai-crm' ); ?></span>
		</button>
	</div>
	<?php
}

/**
 * Body class for the wizard screen (it hides the WordPress footer line).
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function mankai_portal_setup_wizard_body_class( $classes ) {
	return mankai_portal_setup_wizard_is_screen() ? $classes . ' cp-setup-screen' : $classes;
}

/**
 * Load the wizard's stylesheet and script, and hand the script its data as
 * window.mankaiSetupWizard.
 *
 * The stylesheets are queued after the wp-admin cascade (admin.css, the
 * shell base sheets, the desktop sheets), so they print last: the add-on steps' sheet,
 * the Chat assistant step's sheet, then setup-wizard.css, whose closing [hidden] rule
 * has to stay the last word.
 *
 * @return void
 */
function mankai_portal_setup_wizard_enqueue() {
	if ( ! mankai_portal_setup_wizard_is_screen() ) {
		return;
	}
	$dir = trailingslashit( MANKAI_PORTAL_DIR );
	$url = trailingslashit( MANKAI_PORTAL_URL );
	$key = function_exists( 'mankai_portal_get_cache_key' ) ? mankai_portal_get_cache_key() : '';

	$css_deps = wp_style_is( 'mankai-admin-portal-shell', 'registered' ) ? array( 'mankai-admin-portal-shell' ) : array();
	/**
	 * Filters the wizard's stylesheets, handle => path from the plugin folder, in print order.
	 *
	 * @param array<string,string> $sheets Stylesheets.
	 */
	$sheets = (array) apply_filters(
		'mankai_portal_setup_wizard_sheets',
		array(
			'mankai-components-card-slider'       => 'assets/css/components/card-slider.css',
			'mankai-surfaces-setup-wizard-addons' => 'assets/css/surfaces/setup-wizard-addons.css',
			'mankai-surfaces-setup-wizard-chat'   => 'assets/css/surfaces/setup-wizard-chat.css',
			'mankai-surfaces-setup-wizard'        => 'assets/css/surfaces/setup-wizard.css',
		)
	);
	foreach ( $sheets as $handle => $css ) {
		if ( file_exists( $dir . $css ) ) {
			wp_enqueue_style( $handle, $url . $css, $css_deps, $key . '.' . filemtime( $dir . $css ) );
			$css_deps = array( $handle );
		}
	}

	$js = 'assets/js/setup-wizard.js';
	if ( ! file_exists( $dir . $js ) ) {
		return;
	}
	$deps = wp_script_is( 'mankai-portal-unsaved-guard', 'registered' ) ? array( 'mankai-portal-unsaved-guard' ) : array();
	wp_enqueue_script( 'mankai-setup-wizard', $url . $js, $deps, $key . '.' . filemtime( $dir . $js ), true );
	// The chat step's voices slider (shared component).
	wp_enqueue_script( 'mankai-card-slider', $url . 'assets/js/card-slider.js', array(), $key . '.' . filemtime( $dir . 'assets/js/card-slider.js' ), true );

	$state = mankai_portal_setup_wizard_state();
	wp_localize_script(
		'mankai-setup-wizard',
		'mankaiSetupWizard',
		array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'stepNonce'        => wp_create_nonce( 'mankai_portal_wizard_step_save' ),
			'testNonce'        => wp_create_nonce( 'mankai_portal_wizard_test_email' ),
			'addonsNonce'      => wp_create_nonce( 'mankai_portal_wizard_addons' ),
			'isRerun'          => $state['is_rerun'] ? '1' : '0',
			'paypalCurrencies' => $state['paypal_currencies'],
			'emailDeliveryUrl' => $state['email_delivery_url'],
			'i18n'             => mankai_portal_setup_wizard_i18n(),
		)
	);
}

/**
 * Text the wizard script shows, translated here because JS translation is not wired.
 *
 * @return array<string,string>
 */
function mankai_portal_setup_wizard_i18n() {
	return array(
		'show'           => __( 'Show', 'mankai-crm' ),
		'hide'           => __( 'Hide', 'mankai-crm' ),
		'saving'         => __( 'Saving…', 'mankai-crm' ),
		'saved'          => __( 'Saved', 'mankai-crm' ),
		'saveFailed'     => __( 'Couldn’t save. Check your connection.', 'mankai-crm' ),
		'finishing'      => __( 'Finishing…', 'mankai-crm' ),
		'continue'       => __( 'Continue', 'mankai-crm' ),
		/* translators: 1: step number, 2: number of steps. */
		'stepCount'      => __( 'Step %1$d of %2$d', 'mankai-crm' ),
		'sending'        => __( 'Sending…', 'mankai-crm' ),
		'sendTest'       => __( 'Send a test', 'mankai-crm' ),
		'testFailed'     => __( 'Your site couldn’t send it.', 'mankai-crm' ),
		'emailSettings'  => __( 'Set up FluentSMTP', 'mankai-crm' ),
		'upload'         => _x( 'Upload', 'button: upload a file', 'mankai-crm' ),
		'replace'        => __( 'Replace', 'mankai-crm' ),
		'chooseLogo'     => __( 'Choose logo', 'mankai-crm' ),
		'useLogo'        => __( 'Use this logo', 'mankai-crm' ),
		/* translators: 1: session price, 2: tax name, 3: tax rate, 4: tax amount, 5: total. */
		'exampleTax'     => __( 'A %1$s session: %2$s (%3$s) %4$s, total %5$s.', 'mankai-crm' ),
		/* translators: 1: session price. */
		'exampleNoTax'   => __( 'A %1$s session: no sales tax, total %1$s.', 'mankai-crm' ),
		/* translators: %d: number of days. */
		'balanceDue'     => __( 'Balance due %d days before the session.', 'mankai-crm' ),
		'balanceDueDay'  => __( 'Balance due on the day of the session.', 'mankai-crm' ),
		'noTax'          => __( 'No sales tax', 'mankai-crm' ),
		'logoAdded'      => __( 'Logo added', 'mankai-crm' ),
		'darkLogoAdded'  => __( 'Logo added, with one for dark backgrounds', 'mankai-crm' ),
		'noLogo'         => __( 'No logo yet', 'mankai-crm' ),
		/* translators: %d: number of days. */
		'dueSummary'     => __( 'balance due %d days before', 'mankai-crm' ),
		'stripeTest'     => __( 'Stripe, test mode', 'mankai-crm' ),
		'stripeLive'     => __( 'Stripe, live', 'mankai-crm' ),
		'paypalSandbox'  => __( 'PayPal, sandbox', 'mankai-crm' ),
		'paypalLive'     => __( 'PayPal, live', 'mankai-crm' ),
		'keysMissing'    => __( 'keys not entered yet', 'mankai-crm' ),
		'notConnected'   => __( 'Not connected. You’ll record payments by hand.', 'mankai-crm' ),
		/* translators: %s: currency code, e.g. JPY. */
		'paypalCurrency' => __( 'PayPal doesn’t accept %s. Choose Stripe, or change your currency in the Money step.', 'mankai-crm' ),
		'copied'         => __( 'Copied', 'mankai-crm' ),
		'copy'           => __( 'Copy', 'mankai-crm' ),
		'leaveTitle'     => __( 'Leave setup?', 'mankai-crm' ),
		'leaveMsg'       => __( 'This step has changes that haven’t been saved yet. If you leave now, they’ll be lost.', 'mankai-crm' ),
		'leaveConfirm'   => __( 'Leave setup', 'mankai-crm' ),
		'leaveCancel'    => __( 'Keep editing', 'mankai-crm' ),
		'chatOn'         => __( 'On', 'mankai-crm' ),
		'chatSkip'       => __( 'Not set up now', 'mankai-crm' ),
		'chatKeepVoice'  => __( 'wording as it is', 'mankai-crm' ),
		/* translators: %s: the studio's name. */
		'chatDefault'    => __( '%s assistant', 'mankai-crm' ),
	);
}
