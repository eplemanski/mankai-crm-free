<?php
/**
 * The booking wizard's markup, split out of mankai_fb_render_form() (booking-form.php): the root, the context
 * banner, the progress bar, every step but payment (booking-render-payment.php), and the tail that closes
 * the root, then the body block that prints them in order and registers the footer scripts.
 *
 * Each function prints its part byte for byte as the one template in mankai_fb_render_form() did, whitespace
 * included: a <?php tag that sits flush left does so because an indent before it would be printed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The wizard's root element, opened.
 *
 * @param string $bf_btn_class  Button style class, ' cp-bf--btn-rounded' or ''.
 * @param string $bf_root_style Inline --bf-accent and --bf-radius.
 * @return string
 */
function mankai_fb_render_form_open_html( $bf_btn_class, $bf_root_style ) {
	ob_start();
	?>

	<div class="standalone-form-layout cp-bf<?php echo esc_attr( $bf_btn_class ); ?>" id="cp-bf-root" style="<?php echo esc_attr( $bf_root_style ); ?>">
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
	return ob_get_clean();
}

/**
 * The context banner: Booking or Inquiry, the session type or form name, and for a session type its
 * starting price and length.
 *
 * @param array<string,mixed> $context Render context (context_label, session_type_data).
 * @param bool                $is_ph   Photographer mode (a session booking).
 * @return string
 */
function mankai_fb_render_form_context_html( array $context, $is_ph ) {
	ob_start();
	?>
		<!-- Context banner -->
		<?php if ( $context['context_label'] ) : ?>
			<div class="crm-card cp-bf-context">
				<span class="cp-bf-context__label"><?php echo esc_html( $is_ph ? __( 'Booking', 'mankai-crm' ) : __( 'Inquiry', 'mankai-crm' ) ); ?></span>
				<h2 class="cp-bf-context__title"><?php echo esc_html( $context['context_label'] ); ?></h2>
				<?php
				if ( $is_ph && ! empty( $context['session_type_data'] ) ) :
					$st    = $context['session_type_data'];
					$price = (float) ( $st['base_price'] ?? 0 );
					$dur   = (int) ( $st['default_duration'] ?? 0 );
					?>
					<div class="cp-bf-context__meta">
						<?php
						$_bf_ctx_sym = mankai_portal_get_currency_symbol( mankai_portal_get_default_currency() );
						if ( $price > 0 ) :
							?>
						<span><?php echo esc_html( sprintf( /* translators: %s: the starting price with its currency symbol, e.g. $250. */ __( 'Starting at %s', 'mankai-crm' ), mankai_portal_money_text( $price, $_bf_ctx_sym, 0 ) ) ); ?></span>
						<?php endif; ?>
						<?php
						if ( $dur > 0 && function_exists( 'mankai_portal_st_duration_label' ) ) :
							// phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentAfterEnd -- the span follows the closing tag directly, as it always has.
							?><span><?php echo esc_html( mankai_portal_st_duration_label( $dur ) ); ?></span><?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
	return ob_get_clean();
}

/**
 * The progress bar and the numbered step indicator.
 *
 * @return string
 */
function mankai_fb_render_form_progress_html() {
	ob_start();
	?>

		<!-- Progress bar -->
		<div class="crm-progress cp-bf-progress" id="cp-bf-progress">
			<div class="cp-bf-progress__bar" id="cp-bf-progress-bar"></div>
		</div>

		<!-- Step indicator (numbered, responsive) -->
		<div class="cp-bf-stepper" id="cp-bf-step-pills"></div>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
	// The client script hides steps with a document-wide
	// querySelectorAll('.cp-bf-step'), so nothing outside the per-step divs
	// below may ever carry that class - relocated progress markup included.
	return ob_get_clean();
}

/**
 * The identification step, always first: the signed-in client's account, or the name, email and phone
 * fields with the spam trap and a sign-in link.
 *
 * @param bool         $logged_in    Whether a client is signed in.
 * @param WP_User|null $current_user The signed-in client.
 * @param bool         $is_ph        Photographer mode (a session booking, not an inquiry).
 * @return void
 */
function mankai_fb_render_form_ident_step( $logged_in, $current_user, $is_ph ) {
	?>

		<!-- Identification step (always first) -->
		<div class="crm-stepper__step cp-bf-step" id="cp-bf-step-ident" data-step="ident">
			<?php if ( $logged_in ) : ?>
				<div class="crm-alert crm-alert--success cp-bf-logged-in">
					<span class="cp-bf-logged-in__icon">&#10003;</span>
					<div>
						<p class="cp-bf-logged-in__text"><?php echo esc_html__( 'Logged in as', 'mankai-crm' ); ?> <strong><?php echo esc_html( $current_user->user_email ); ?></strong></p>
						<p class="cp-bf-logged-in__hint"><?php esc_html_e( 'Your submission will be linked to this account.', 'mankai-crm' ); ?></p>
					</div>
				</div>
			<?php else : ?>
				<h3 class="cp-bf-step__title"><?php esc_html_e( 'Your details', 'mankai-crm' ); ?></h3>
				<p class="cp-bf-step__desc"><?php echo esc_html( $is_ph ? __( 'A few basics so we can prepare for your session.', 'mankai-crm' ) : __( 'A few basics so we can prepare for your inquiry.', 'mankai-crm' ) ); ?></p>
				<fieldset class="cp-bf-fields mk-fieldgrid">
					<legend class="mk-eyebrow"><?php esc_html_e( 'Your info', 'mankai-crm' ); ?></legend>
					<?php foreach ( mankai_i18n_name_field_order() as $mankai_name_part ) : ?>
						<?php if ( 'first' === $mankai_name_part ) : ?>
							<div class="cp-bf-field cp-bf-field--half">
								<label class="cp-bf-label" for="cp-bf-fname"><?php esc_html_e( 'First Name', 'mankai-crm' ); ?> <span class="cp-bf-req">*</span></label>
								<input class="cp-bf-input" type="text" id="cp-bf-fname" name="_cp_bf_fname" placeholder="<?php echo esc_attr__( 'John', 'mankai-crm' ); ?>" required />
								<div class="cp-bf-error-msg"></div>
							</div>
						<?php else : ?>
							<div class="cp-bf-field cp-bf-field--half">
								<label class="cp-bf-label" for="cp-bf-lname"><?php esc_html_e( 'Last Name', 'mankai-crm' ); ?> <span class="cp-bf-req">*</span></label>
								<input class="cp-bf-input" type="text" id="cp-bf-lname" name="_cp_bf_lname" placeholder="<?php echo esc_attr__( 'Doe', 'mankai-crm' ); ?>" required />
								<div class="cp-bf-error-msg"></div>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
					<div class="cp-bf-field">
						<label class="cp-bf-label" for="cp-bf-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cp-bf-req">*</span></label>
						<input class="cp-bf-input" type="email" id="cp-bf-email" name="_cp_bf_email" placeholder="<?php echo esc_attr__( 'you@example.com', 'mankai-crm' ); ?>" required />
						<div class="cp-bf-error-msg"></div>
					</div>
					<div class="cp-bf-field">
						<label class="cp-bf-label" for="cp-bf-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
						<input class="cp-bf-input" type="tel" id="cp-bf-phone" name="_cp_bf_phone" placeholder="<?php echo esc_attr__( '(555) 123-4567', 'mankai-crm' ); ?>" />
					</div>
					<div style="position:absolute;left:-9999px;top:-9999px;height:1px;width:1px;overflow:hidden;" aria-hidden="true">
						<label for="cp-bf-website-field" tabindex="-1"><?php esc_html_e( 'Leave this field empty', 'mankai-crm' ); ?></label>
						<input type="text" id="cp-bf-website-field" name="cp_bf_hp" value="" autocomplete="off" tabindex="-1" />
					</div>
				</fieldset>
				<?php
				$current_url = home_url( add_query_arg( array(), isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ) );
				?>
				<p class="cp-bf-signin-hint"><?php echo esc_html__( 'Have a portal login?', 'mankai-crm' ); ?> <a href="<?php echo esc_url( wp_login_url( $current_url ) ); ?>"><?php esc_html_e( 'Sign in', 'mankai-crm' ); ?></a> <?php esc_html_e( 'You can also keep going. Booking with this email is enough.', 'mankai-crm' ); ?></p>
			<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
	// The marketing box, when the studio turned it on for this form: after the last field, before the button. Off, nothing is printed.
	if ( function_exists( 'mankai_consent_box_html' ) ) {
		echo mankai_consent_box_html( 'booking' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_consent_box_html().
	}
	?>

			<div class="cp-bf-nav">
				<div></div>
			<button type="button" class="cp-bf-btn cp-bf-btn--primary cp-bf-next" data-validate="ident" id="cp-bf-start-btn" <?php echo $logged_in ? '' : 'disabled'; ?>>
				<?php echo esc_html( $logged_in ? __( 'Continue', 'mankai-crm' ) : __( 'Start', 'mankai-crm' ) ); ?> &rarr;
			</button>
			</div>
		</div>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The date-and-time step of a session booking (photographer mode with a session type).
 *
 * @param bool                $is_ph              Photographer mode.
 * @param array<string,mixed> $context            Render context (session_type_data).
 * @return void
 */
function mankai_fb_render_form_booking_step( $is_ph, array $context ) {
	?>

		<!-- Booking calendar step (photographer mode, hard-baked) -->
		<?php if ( $is_ph && ! empty( $context['session_type_data'] ) ) : ?>
		<div class="crm-stepper__step cp-bf-step" id="cp-bf-step-booking" data-step="booking" style="display:none;">
			<h3 class="cp-bf-step__title"><?php esc_html_e( 'Choose your date & time', 'mankai-crm' ); ?></h3>
			<p class="cp-bf-step__desc"><?php esc_html_e( 'Select a date and time for your session. Dates that are fully booked or too soon will be unavailable.', 'mankai-crm' ); ?></p>
			<div class="cp-bf-booking-calendar">
				<div class="cp-bf-cal-header">
					<button type="button" id="cp-bf-book-prev" class="cp-bf-cal-nav" aria-label="<?php esc_attr_e( 'Previous month', 'mankai-crm' ); ?>">&larr;</button>
					<span id="cp-bf-book-month" class="cp-bf-cal-month-label"></span>
					<button type="button" id="cp-bf-book-next" class="cp-bf-cal-nav" aria-label="<?php esc_attr_e( 'Next month', 'mankai-crm' ); ?>">&rarr;</button>
				</div>
				<div class="cp-bf-cal-grid" id="cp-bf-book-grid"></div>
				<p class="cp-bf-book-empty" id="cp-bf-book-empty" hidden></p>
			</div>
			<p class="cp-bf-book-duration-note" id="cp-bf-book-duration-note" hidden></p>
			<div class="cp-bf-booking-slots" id="cp-bf-book-slots" style="display:none;">
				<h4 class="cp-bf-slots-title"><?php echo esc_html__( 'Available times for', 'mankai-crm' ); ?> <span id="cp-bf-book-date-label"></span></h4>
				<div class="cp-bf-slot-list" id="cp-bf-book-slot-list"></div>
			</div>
			<input type="hidden" id="cp-bf-book-date" name="_cp_bf_book_date" />
			<input type="hidden" id="cp-bf-book-time" name="_cp_bf_book_time" />
			<div class="cp-bf-nav">
				<button type="button" class="cp-bf-btn cp-bf-btn--ghost cp-bf-prev">&larr; <?php esc_html_e( 'Back', 'mankai-crm' ); ?></button>
				<button type="button" class="cp-bf-btn cp-bf-btn--primary cp-bf-next" data-validate="booking" disabled><?php esc_html_e( 'Continue', 'mankai-crm' ); ?> &rarr;</button>
			</div>
		</div>
		<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The container the script renders the questionnaire steps into, then the optional add-ons step (the
 * add-on's) when the session type has an add-on catalog.
 *
 * @param bool $is_ph            Photographer mode.
 * @param bool $bf_addon_catalog Whether the session type offers add-ons.
 * @return void
 */
function mankai_fb_render_form_addons_step( $is_ph, $bf_addon_catalog ) {
	?>

		<!-- Dynamic questionnaire steps (rendered by JS) -->
		<div id="cp-bf-dynamic-steps"></div>

		<?php
		if ( $is_ph && $bf_addon_catalog ) {
			// The optional add-ons step: the add-on's markup.
			do_action( 'mankai_bf_render_addons_step' );
		}
}

/**
 * The appointment step, when the form has appointments on.
 *
 * @param bool $appointment_step_active Whether the appointment step is on.
 * @param bool $is_ph                   Photographer mode.
 * @return void
 */
function mankai_fb_render_form_appointment_step( $appointment_step_active, $is_ph ) {
	?>

		<!-- Appointment step (if enabled and configured) -->
		<?php if ( ! empty( $appointment_step_active ) ) : ?>
		<div class="cp-bf-step" id="cp-bf-step-appointment" data-step="appointment" style="display:none;">
			<h3 class="cp-bf-step__title"><?php esc_html_e( 'Choose a date & time', 'mankai-crm' ); ?></h3>
			<p class="cp-bf-step__desc"><?php echo esc_html( $is_ph ? __( 'Select an available slot for your session.', 'mankai-crm' ) : __( 'Select an available slot for your planning meeting.', 'mankai-crm' ) ); ?></p>
			<div id="cp-bf-calendar-wrap" class="cp-bf-calendar-wrap">
				<div class="cp-bf-calendar">
					<div class="cp-bf-calendar__header">
						<button type="button" class="cp-bf-calendar__nav" id="cp-bf-cal-prev">&larr;</button>
						<span class="cp-bf-calendar__month" id="cp-bf-cal-month"></span>
						<button type="button" class="cp-bf-calendar__nav" id="cp-bf-cal-next">&rarr;</button>
					</div>
					<div class="cp-bf-calendar__grid" id="cp-bf-cal-grid"></div>
				</div>
				<div class="cp-bf-timeslots" id="cp-bf-timeslots">
					<p class="cp-bf-timeslots__hint"><?php esc_html_e( 'Select a date to see available times.', 'mankai-crm' ); ?></p>
				</div>
			</div>
			<input type="hidden" id="cp-bf-appt-date" name="_cp_bf_appt_date" />
			<input type="hidden" id="cp-bf-appt-slot" name="_cp_bf_appt_slot" />
			<input type="hidden" id="cp-bf-appt-slot-end" name="_cp_bf_appt_slot_end" />
			<div class="cp-bf-nav">
				<button type="button" class="cp-bf-btn cp-bf-btn--ghost cp-bf-prev">&larr; <?php esc_html_e( 'Back', 'mankai-crm' ); ?></button>
				<button type="button" class="cp-bf-btn cp-bf-btn--primary cp-bf-next" data-validate="appointment" disabled><?php esc_html_e( 'Continue', 'mankai-crm' ); ?> &rarr;</button>
			</div>
		</div>
		<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The contract step, when checkout includes a contract: the agreement (drawn by the server when the step opens,
 * assets/js/booking-contract.js) and the signature.
 *
 * @param bool $bf_contract_at_checkout Whether checkout includes a contract.
 * @return void
 */
function mankai_fb_render_form_contract_step( $bf_contract_at_checkout ) {
	?>

		<!-- Contract step (if enabled) -->
		<?php
		if ( $bf_contract_at_checkout ) :
			?>
		<div class="cp-bf-step" id="cp-bf-step-contract" data-step="contract" style="display:none;">
			<h3 class="cp-bf-step__title"><?php esc_html_e( 'Review & sign contract', 'mankai-crm' ); ?></h3>
			<p class="cp-bf-step__desc"><?php esc_html_e( 'Please read the agreement below and sign to continue.', 'mankai-crm' ); ?></p>
			<div class="cp-bf-contract-body" id="cp-bf-contract-text" aria-live="polite">
				<p><?php esc_html_e( 'Loading the agreement…', 'mankai-crm' ); ?></p>
			</div>
			<div class="cp-bf-contract-sign">
				<label class="cp-bf-label" for="cp-bf-signature"><?php esc_html_e( 'Your full name (as signature)', 'mankai-crm' ); ?> <span class="cp-bf-req">*</span></label>
				<input class="cp-bf-input" type="text" id="cp-bf-signature" name="_cp_bf_signature" placeholder="<?php echo esc_attr__( 'Type your full legal name', 'mankai-crm' ); ?>" required />
				<div class="cp-bf-contract-agree">
					<input type="checkbox" id="cp-bf-agree" name="_cp_bf_agree" />
					<label for="cp-bf-agree"><?php esc_html_e( 'I have read and agree to the terms above.', 'mankai-crm' ); ?></label>
				</div>
			</div>
			<div class="cp-bf-nav">
				<button type="button" class="cp-bf-btn cp-bf-btn--ghost cp-bf-prev">&larr; <?php esc_html_e( 'Back', 'mankai-crm' ); ?></button>
				<button type="button" class="cp-bf-btn cp-bf-btn--primary cp-bf-next" data-validate="contract" disabled><?php esc_html_e( 'Continue', 'mankai-crm' ); ?> &rarr;</button>
			</div>
		</div>
		<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The wizard's tail: the confirmation, the loading overlay, the uploader's assets when a question takes
 * files, the submission error banner, and the root's closing tag.
 *
 * @param array<string,mixed>  $settings         Form settings (confirmation message).
 * @param array<string,string> $bf_upload_fields Upload areas by field id.
 * @return void
 */
function mankai_fb_render_form_closing_html( array $settings, array $bf_upload_fields ) {
	?>

		<!-- Confirmation (shown after successful submit) -->
		<div class="cp-bf-step cp-bf-confirmation" id="cp-bf-step-done" style="display:none;">
			<div class="cp-bf-done-icon">&#10003;</div>
			<h3 class="cp-bf-step__title" id="cp-bf-done-title"><?php esc_html_e( 'You’re all set!', 'mankai-crm' ); ?></h3>
			<p class="cp-bf-step__desc" id="cp-bf-done-msg"><?php echo wp_kses_post( $settings['confirmation_msg'] ?? '' ); ?></p>
			<?php
			// No payment processor connected: this booking had no Payment step, so say plainly that nothing was charged.
			$bf_pay_later_note = function_exists( 'mankai_bf_pay_later_client_note' ) ? mankai_bf_pay_later_client_note( $settings, function_exists( 'mankai_fb_booking_app_brand' ) ? (string) ( mankai_fb_booking_app_brand( 'light' )['name'] ?? '' ) : '' ) : '';
			if ( '' !== $bf_pay_later_note ) :
				?>
			<p class="cp-bf-step__desc"><?php echo esc_html( $bf_pay_later_note ); ?></p>
			<?php endif; ?>
		</div>

		<!-- Loading overlay -->
		<div class="cp-bf-loading" id="cp-bf-loading" style="display:none;">
			<div class="cp-bf-spinner"></div>
			<p><?php esc_html_e( 'Processing your submission…', 'mankai-crm' ); ?></p>
		</div>

		<?php
		if ( ! empty( $bf_upload_fields ) && function_exists( 'mankai_fu_uploader_assets' ) ) {
			echo mankai_fu_uploader_assets(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script and styles.
		}
		?>

		<!-- Submission error banner -->
		<div id="cp-bf-submit-error" class="cp-bf-submit-error" role="alert" aria-live="assertive"></div>
	</div>

	<?php
}

/**
 * The wizard's body, everything after the progress bar: every step in order, the tail, then the footer
 * script registration, which belongs inside this block because the $opts of mankai_fb_render_form() only
 * relocate markup and must never decide whether the scripts print.
 *
 * @param array<string,mixed> $context   Render context.
 * @param array<string,mixed> $state     mankai_fb_render_form_state().
 * @param string|false        $js_config The script config JSON, false when it could not be encoded.
 * @return string
 */
function mankai_fb_render_form_body_html( array $context, array $state, $js_config ) {
	ob_start();
	mankai_fb_render_form_ident_step( $state['logged_in'], $state['current_user'], $state['is_ph'] );
	mankai_fb_render_form_booking_step( $state['is_ph'], $context );
	mankai_fb_render_form_addons_step( $state['is_ph'], $state['bf_addon_catalog'] );
	mankai_fb_render_form_appointment_step( $state['appointment_step_active'], $state['is_ph'] );
	mankai_fb_render_form_contract_step( $state['bf_contract_at_checkout'] );
	mankai_fb_render_form_payment_step( $state['bf_payment_step'], $state['settings'], $context, $state['active_gw'] );
	mankai_fb_render_form_closing_html( $state['settings'], $state['bf_upload_fields'] );
	mankai_fb_render_form_register_scripts( $js_config, $state );
	// The body always ended with this one printed tab, between its last two PHP blocks.
	?>
	<?php
	return ob_get_clean();
}

/**
 * Registers the booking data and engine scripts for the page footer, once per page, with a shutdown
 * fallback for a theme that never calls wp_footer(). Uses the minimal config when the full one could not
 * be encoded.
 *
 * @param string|false        $js_config The script config JSON, false when it could not be encoded.
 * @param array<string,mixed> $state     mankai_fb_render_form_state().
 * @return void
 */
function mankai_fb_render_form_register_scripts( $js_config, array $state ) {
	$settings        = $state['settings'];
	$active_gw       = $state['active_gw'];
	$paypal_id       = $state['paypal_id'];
	$bf_payment_step = $state['bf_payment_step'];

	if ( ! $js_config || false === $js_config ) {
		$js_config = mankai_fb_render_form_fallback_js_config( $state['nonce'], $state['ajax_url'], $state['mode'], $state['logged_in'], $active_gw );
	}

	$mankai_bf_js_config    = $js_config;
	$mankai_bf_paypal_id    = $paypal_id;
	$mankai_bf_pay_enabled  = ! empty( $bf_payment_step );
	$mankai_bf_pay_currency = $settings['payment_currency'] ?? mankai_portal_get_default_currency();
	$mankai_bf_active_gw    = $active_gw;

	$mankai_bf_curr_sym = mankai_portal_get_currency_symbol( $mankai_bf_pay_currency );

	$bf_print_scripts = function () use ( $mankai_bf_js_config, $mankai_bf_paypal_id, $mankai_bf_pay_enabled, $mankai_bf_pay_currency, $mankai_bf_active_gw, $mankai_bf_curr_sym ) {
		if ( $mankai_bf_pay_enabled && 'paypal' === $mankai_bf_active_gw && $mankai_bf_paypal_id ) {
			// Printed with the footer scripts already; a page whose theme never calls wp_footer() gets it here, before the engine.
			wp_print_scripts( mankai_bf_paypal_sdk_handle() );
		}
		mankai_bf_render_script( mankai_bf_script_data( $mankai_bf_js_config, $mankai_bf_curr_sym ) );
	};

	// Print once per page even if the form renders twice (page builders and SEO
	// plugins sometimes run the content more than once). This registration has to
	// stay inside the always-captured body block above: the $opts flags relocate
	// markup, they must never decide whether the script gets printed at all.
	if ( empty( $GLOBALS['mankai_bf_footer_registered'] ) ) {
		$GLOBALS['mankai_bf_footer_registered'] = true;
		if ( $mankai_bf_pay_enabled && 'paypal' === $mankai_bf_active_gw && $mankai_bf_paypal_id ) {
			mankai_bf_enqueue_paypal_sdk( $mankai_bf_paypal_id, $mankai_bf_pay_currency );
		}
		add_action( 'wp_footer', $bf_print_scripts, 99 );
		// A theme template that never calls wp_footer() would otherwise leave a
		// booking form whose buttons do nothing. Browsers still run scripts
		// printed after </html>, so print them at the very end instead.
		add_action(
			'shutdown',
			static function () use ( $bf_print_scripts ) {
				if ( did_action( 'wp_footer' ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'is_feed' ) && is_feed() ) ) {
					return;
				}
				$bf_print_scripts();
			},
			0
		);
	}
}
