<?php
/**
 * Setup wizard: the steps and what each one shows.
 *
 * Every renderer gets the wizard state (state.php) and its place in the flow.
 * Field names are the ones save.php reads.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The steps, in order: title and subtitle for the rail, icon, renderer. The
 * Chat assistant step (chat.php) comes after Get paid, then each add-on gets a
 * step before Finish (addons.php).
 *
 * @return array<string, array{title: string, sub: string, icon: string, render: callable}>
 */
function mankai_portal_setup_wizard_steps() {
	$steps  = mankai_portal_setup_wizard_core_steps();
	$finish = array( 'finish' => $steps['finish'] );
	unset( $steps['finish'] );
	$chat = function_exists( 'mankai_portal_setup_wizard_chat_steps' ) ? mankai_portal_setup_wizard_chat_steps() : array();
	return array_merge( $steps, $chat, mankai_portal_setup_wizard_addon_steps(), $finish );
}

/**
 * How many steps this studio will be shown, the same list the rail on the left shows: Welcome, Finish and every
 * add-on step included, so the number on the Welcome step always matches the rail.
 *
 * @return int
 */
function mankai_portal_setup_wizard_ready_step_count() {
	return count( mankai_portal_setup_wizard_steps() );
}

/**
 * The steps every studio gets.
 *
 * @return array<string, array{title: string, sub: string, icon: string, render: callable}>
 */
function mankai_portal_setup_wizard_core_steps() {
	return array(
		'welcome'  => array(
			'title'  => __( 'Welcome', 'mankai-crm' ),
			'sub'    => __( 'About 5 minutes', 'mankai-crm' ),
			'icon'   => 'sparkle',
			'render' => 'mankai_portal_setup_wizard_step_welcome',
		),
		'studio'   => array(
			'title'  => __( 'Your studio', 'mankai-crm' ),
			'sub'    => __( 'Name, email, timezone', 'mankai-crm' ),
			'icon'   => 'studio',
			'render' => 'mankai_portal_setup_wizard_step_studio',
		),
		'brand'    => array(
			'title'  => __( 'Brand', 'mankai-crm' ),
			'sub'    => __( 'Your logo', 'mankai-crm' ),
			'icon'   => 'image',
			'render' => 'mankai_portal_setup_wizard_step_brand',
		),
		'money'    => array(
			'title'  => __( 'Money', 'mankai-crm' ),
			'sub'    => __( 'Currency, tax, due dates', 'mankai-crm' ),
			'icon'   => 'receipt',
			'render' => 'mankai_portal_setup_wizard_step_money',
		),
		'payments' => array(
			'title'  => __( 'Get paid', 'mankai-crm' ),
			'sub'    => __( 'Stripe or PayPal', 'mankai-crm' ),
			'icon'   => 'card',
			'render' => 'mankai_portal_setup_wizard_step_payments',
		),
		'finish'   => array(
			'title'  => __( 'Finish', 'mankai-crm' ),
			'sub'    => __( 'Review and save', 'mankai-crm' ),
			'icon'   => 'flag',
			'render' => 'mankai_portal_setup_wizard_step_finish',
		),
	);
}

/**
 * Print one line icon (24px grid, drawn in currentColor).
 *
 * @param string $name        Icon key.
 * @param string $extra_class Extra class on the svg.
 * @return void
 */
function mankai_portal_setup_wizard_icon( $name, $extra_class = '' ) {
	$shapes = array(
		'sparkle'     => '<path d="M12 3.5l1.9 5 5.1 1.9-5.1 1.9-1.9 5-1.9-5-5.1-1.9 5.1-1.9z"/><path d="M18.5 16.5l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>',
		'studio'      => '<path d="M3.5 10.5 12 4l8.5 6.5V20H3.5z"/><path d="M9.5 20v-5.5h5V20"/>',
		'image'       => '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M20.5 15.5l-5-5-9 9"/>',
		'receipt'     => '<path d="M6 3.5h12v17l-3-2-3 2-3-2-3 2z"/><path d="M9 8.5h6M9 12h6"/>',
		'card'        => '<rect x="2.5" y="5.5" width="19" height="13" rx="2"/><path d="M2.5 10h19M6.5 14.5h4"/>',
		'flag'        => '<path d="M5.5 21V4h11l-2 4.5 2 4.5h-11"/>',
		'check'       => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'mail'        => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3.5 7 12 13l8.5-6"/>',
		'calendar'    => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/>',
		'arrow-left'  => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
		'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'home'        => '<path d="M3.5 11 12 4l8.5 7"/><path d="M6 9.5V20h12V9.5"/>',
		'people'      => '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6M18.5 20a6.5 6.5 0 0 0-2.8-5.3"/>',
		'clock'       => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'star'        => '<path d="M12 3.8l2.5 5.2 5.7.8-4.1 4 1 5.7L12 16.8l-5.1 2.7 1-5.7-4.1-4 5.7-.8z"/>',
		'chart'       => '<path d="M4 4v16h16"/><path d="M8.5 16v-4M12.5 16V8.5M16.5 16v-6"/>',
		'shield'      => '<path d="M12 3.5l7 2.6v5.4c0 4.3-2.9 7.6-7 9-4.1-1.4-7-4.7-7-9V6.1z"/><path d="M9 12l2.2 2.2L15 10.4"/>',
		'external'    => '<path d="M14 5h5v5M19 5l-8 8"/><path d="M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
		'chat'        => '<path d="M4.5 5.5h15a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H10l-4.5 3.5v-3.5h-1a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1z"/><path d="M8 10h8M8 13h5"/>',
	);
	if ( ! isset( $shapes[ $name ] ) ) {
		return;
	}
	$svg = '<svg class="cp-setup__icon' . ( $extra_class ? ' ' . $extra_class : '' ) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $shapes[ $name ] . '</svg>';

	$attrs = array_fill_keys( array( 'class', 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'aria-hidden', 'focusable' ), true );
	echo wp_kses(
		$svg,
		array(
			'svg'    => $attrs,
			'path'   => array( 'd' => true ),
			'rect'   => array_fill_keys( array( 'x', 'y', 'width', 'height', 'rx' ), true ),
			'circle' => array_fill_keys( array( 'cx', 'cy', 'r' ), true ),
		)
	);
}

/**
 * The centered heading and lead at the top of a step.
 *
 * @param array<string,mixed> $ctx   Step key, index and total.
 * @param string              $title Heading.
 * @param string              $lead  One or two sentences under it.
 * @return void
 */
function mankai_portal_setup_wizard_head( array $ctx, $title, $lead ) {
	?>
	<header class="cp-setup__head">
		<h2 class="cp-setup__title" id="cp-setup-title-<?php echo esc_attr( $ctx['key'] ); ?>" tabindex="-1"><?php echo esc_html( $title ); ?></h2>
		<p class="cp-setup__lead"><?php echo esc_html( $lead ); ?></p>
	</header>
	<?php
}

/**
 * Two or more options as one row of solid buttons (radio inputs underneath).
 *
 * @param string               $name    Input name.
 * @param array<string,string> $options Value => label.
 * @param string               $current Checked value.
 * @param string               $label   Accessible group name.
 * @return void
 */
function mankai_portal_setup_wizard_segmented( $name, array $options, $current, $label ) {
	?>
	<div class="cp-setup__segmented" role="radiogroup" aria-label="<?php echo esc_attr( $label ); ?>">
		<?php foreach ( $options as $value => $text ) : ?>
			<label class="cp-setup__segmented-opt">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?> />
				<span><?php echo esc_html( $text ); ?></span>
			</label>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * A secret key field with Show inside it: never prefilled, blank keeps the stored value.
 *
 * @param string $id          Input id.
 * @param string $name        Input name.
 * @param string $label       Label.
 * @param bool   $saved       Whether a value is stored.
 * @param string $placeholder Placeholder when nothing is stored.
 * @return void
 */
function mankai_portal_setup_wizard_secret_field( $id, $name, $label, $saved, $placeholder ) {
	?>
	<div class="cp-setup__field">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
		<div class="cp-setup__affix cp-setup__affix--quiet">
			<input type="password" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="" data-secret-saved="<?php echo $saved ? '1' : '0'; ?>" placeholder="<?php echo esc_attr( $saved ? __( 'Saved. Leave blank to keep it', 'mankai-crm' ) : $placeholder ); ?>" autocomplete="new-password" spellcheck="false" />
			<button type="button" class="cp-setup__affix-btn cp-setup__affix-btn--quiet" data-toggle="<?php echo esc_attr( $id ); ?>" aria-pressed="false"><?php esc_html_e( 'Show', 'mankai-crm' ); ?></button>
		</div>
	</div>
	<?php
}

/**
 * "Where do I find these?" steps, folded away until asked for.
 *
 * @param string               $summary Toggle text.
 * @param array<int,string>    $items   Steps (plain text).
 * @param array<string,string> $link    Optional url and text, shown after the steps.
 * @return void
 */
function mankai_portal_setup_wizard_help( $summary, array $items, array $link = array() ) {
	?>
	<details class="cp-setup__help">
		<summary><?php echo esc_html( $summary ); ?></summary>
		<ol>
			<?php foreach ( $items as $item ) : ?>
				<li><?php echo esc_html( $item ); ?></li>
			<?php endforeach; ?>
		</ol>
		<?php if ( $link ) : ?>
			<a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $link['text'] ); ?></a>
		<?php endif; ?>
	</details>
	<?php
}

/**
 * Step 1: greeting, what the studio will have at the end, and the plan.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_welcome( array $s, array $ctx ) {
	$name = (string) $s['first_name'];
	if ( $s['is_rerun'] ) {
		/* translators: %s: first name. */
		$title = '' !== $name ? sprintf( __( 'Welcome back, %s', 'mankai-crm' ), $name ) : __( 'Welcome back', 'mankai-crm' );
		$lead  = __( 'Your current settings are filled in. Change what you need and save at the end.', 'mankai-crm' );
	} else {
		/* translators: %s: first name. */
		$title = '' !== $name ? sprintf( __( 'Welcome, %s', 'mankai-crm' ), $name ) : __( 'Welcome to Mankai CRM', 'mankai-crm' );
		$count = mankai_portal_setup_wizard_ready_step_count();
		/* translators: %d: number of setup steps. */
		$lead  = sprintf( _n( 'Get your studio ready for clients in %d short step.', 'Get your studio ready for clients in %d short steps.', $count, 'mankai-crm' ), $count );
		$lead .= ' ' . __( 'Everything saves as you go.', 'mankai-crm' );
	}
	mankai_portal_setup_wizard_head( $ctx, $title, $lead );

	$outcomes = array(
		array( 'mail', 'amber', __( 'Email that arrives', 'mankai-crm' ), __( 'A test email now, so invoices don’t go missing later.', 'mankai-crm' ), __( 'Your studio', 'mankai-crm' ) ),
		array( 'receipt', 'blue', __( 'Invoices in your name', 'mankai-crm' ), __( 'Your name, logo, currency and sales tax on every quote and invoice.', 'mankai-crm' ), __( 'Money', 'mankai-crm' ) ),
		array( 'card', 'green', __( 'Online payments', 'mankai-crm' ), __( 'Clients pay deposits and invoices by card.', 'mankai-crm' ), __( 'Get paid', 'mankai-crm' ) ),
		array( 'chat', 'teal', __( 'Answers on your website', 'mankai-crm' ), __( 'A chat assistant that answers from your own setup, if you want one.', 'mankai-crm' ), __( 'Chat assistant', 'mankai-crm' ) ),
		array( 'calendar', 'violet', __( 'Links to share', 'mankai-crm' ), __( 'Your booking page and client portal, ready at the end.', 'mankai-crm' ), __( 'Finish', 'mankai-crm' ) ),
	);
	?>
	<div class="cp-setup__body">
		<?php mankai_portal_setup_wizard_plan_card( $s ); ?>
		<p class="cp-setup__subhead"><?php esc_html_e( 'When you’re done you’ll have', 'mankai-crm' ); ?></p>
		<ul class="cp-setup__outcomes">
			<?php foreach ( $outcomes as $outcome ) : ?>
				<li class="cp-setup__outcome">
					<span class="cp-setup__tile cp-setup__tile--<?php echo esc_attr( $outcome[1] ); ?>"><?php mankai_portal_setup_wizard_icon( $outcome[0] ); ?></span>
					<span class="cp-setup__outcome-text">
						<span class="cp-setup__outcome-title"><?php echo esc_html( $outcome[2] ); ?></span>
						<span class="cp-setup__outcome-sub"><?php echo esc_html( $outcome[3] ); ?></span>
					</span>
					<span class="cp-setup__outcome-step"><?php echo esc_html( $outcome[4] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}

/**
 * The plan line on the welcome step. The free build says in one plain line what a separate add-on plugin
 * adds; the add-on prints its own line instead (mankai_portal_setup_wizard_plan_note).
 *
 * @param array<string,mixed> $s Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_plan_card( array $s ) {
	if ( has_action( 'mankai_portal_setup_wizard_plan_note' ) ) {
		/**
		 * Fires in place of the free build's plan line.
		 *
		 * @param array<string,mixed> $s Wizard state.
		 */
		do_action( 'mankai_portal_setup_wizard_plan_note', $s );
		return;
	}
	echo '<p class="cp-setup__hint">' . esc_html__( 'Everything in this setup is part of Mankai CRM. The workflow builder, the email template editor and advanced forms come in a separate plugin, Mankai Pro.', 'mankai-crm' ) . '</p>';
}

/**
 * Step 2: studio name, client-facing email with a test send, timezone, modules.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_studio( array $s, array $ctx ) {
	mankai_portal_setup_wizard_head( $ctx, __( 'Your studio', 'mankai-crm' ), __( 'How clients see you, and the clock your bookings run on.', 'mankai-crm' ) );
	?>
	<div class="cp-setup__body">
		<div class="cp-setup__field">
			<label for="cp-setup-studio-name"><?php esc_html_e( 'Studio name', 'mankai-crm' ); ?></label>
			<input type="text" id="cp-setup-studio-name" name="cp_setup_studio_name" value="<?php echo esc_attr( $s['studio_name'] ); ?>" placeholder="<?php esc_attr_e( 'Golden Light Photography', 'mankai-crm' ); ?>" autocomplete="organization" />
			<p class="cp-setup__hint"><?php esc_html_e( 'On your invoices, emails, client portal and booking page.', 'mankai-crm' ); ?></p>
		</div>
		<div class="cp-setup__field">
			<label for="cp-setup-studio-email"><?php esc_html_e( 'Email clients see', 'mankai-crm' ); ?></label>
			<div class="cp-setup__affix">
				<input type="email" id="cp-setup-studio-email" name="cp_setup_studio_email" value="<?php echo esc_attr( $s['studio_email'] ); ?>" autocomplete="email" />
				<button type="button" class="cp-setup__affix-btn" id="cp-setup-test-email"><?php esc_html_e( 'Send a test', 'mankai-crm' ); ?></button>
			</div>
			<p class="cp-setup__hint"><?php esc_html_e( 'Printed on invoices and contracts. Send a test to check your site’s email reaches this inbox.', 'mankai-crm' ); ?></p>
			<p class="cp-setup__note" id="cp-setup-test-email-result" role="status" hidden></p>
		</div>
		<div class="cp-setup__field">
			<label for="cp-setup-timezone"><?php esc_html_e( 'Timezone', 'mankai-crm' ); ?></label>
			<select id="cp-setup-timezone" name="cp_setup_timezone">
				<?php if ( '' === $s['timezone'] ) : ?>
					<option value="" selected><?php esc_html_e( 'Choose your city', 'mankai-crm' ); ?></option>
				<?php endif; ?>
				<?php
				echo wp_kses(
					wp_timezone_choice( $s['timezone'], get_user_locale() ),
					array(
						'option'   => array(
							'value'    => true,
							'selected' => true,
						),
						'optgroup' => array( 'label' => true ),
					)
				);
				?>
			</select>
			<?php if ( '' === $s['timezone'] ) : ?>
				<p class="cp-setup__note cp-setup__note--warn"><?php esc_html_e( 'WordPress is set to a fixed UTC offset, which ignores daylight saving. Pick the city you work in so booking times and reminders stay right all year.', 'mankai-crm' ); ?></p>
			<?php else : ?>
				<p class="cp-setup__hint"><?php esc_html_e( 'Booking times, reminders and due dates use it.', 'mankai-crm' ); ?></p>
			<?php endif; ?>
		</div>
		<fieldset class="cp-setup__field">
			<legend><?php esc_html_e( 'What you’ll use', 'mankai-crm' ); ?></legend>
			<input type="hidden" name="cp_setup_modules[sessions]" value="1" />
			<div class="cp-setup__toggles">
				<?php
				mankai_portal_setup_wizard_module_toggle( 'galleries', __( 'Client galleries', 'mankai-crm' ), __( 'Deliver photos in private, branded galleries.', 'mankai-crm' ), $s['galleries_on'] );
				mankai_portal_setup_wizard_module_toggle( 'print', __( 'Print shop', 'mankai-crm' ), __( 'Let clients order prints from their galleries.', 'mankai-crm' ), $s['print_on'] );
				?>
			</div>
			<p class="cp-setup__hint"><?php esc_html_e( 'Sessions and the calendar are always on. You can change these later in Settings.', 'mankai-crm' ); ?></p>
		</fieldset>
	</div>
	<?php
}

/**
 * One on/off row for a module.
 *
 * @param string $key   Module key posted in cp_setup_modules[].
 * @param string $title Title.
 * @param string $text  One-line description.
 * @param bool   $on    Current state.
 * @return void
 */
function mankai_portal_setup_wizard_module_toggle( $key, $title, $text, $on ) {
	?>
	<label class="cp-setup__toggle">
		<input type="hidden" name="cp_setup_modules[<?php echo esc_attr( $key ); ?>]" value="0" />
		<input type="checkbox" name="cp_setup_modules[<?php echo esc_attr( $key ); ?>]" value="1" data-cp-module="<?php echo esc_attr( $key ); ?>" <?php checked( $on ); ?> />
		<span class="cp-setup__toggle-text">
			<span class="cp-setup__toggle-title"><?php echo esc_html( $title ); ?></span>
			<span class="cp-setup__toggle-sub"><?php echo esc_html( $text ); ?></span>
		</span>
		<span class="cp-setup__switch" aria-hidden="true"></span>
	</label>
	<?php
}

/**
 * Step 3: the logo for light backgrounds and, optionally, one for dark.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_brand( array $s, array $ctx ) {
	mankai_portal_setup_wizard_head( $ctx, __( 'Your logo', 'mankai-crm' ), __( 'It goes on everything clients see. Each box shows it on the background it’s used on.', 'mankai-crm' ) );
	?>
	<div class="cp-setup__body">
		<?php
		mankai_portal_setup_wizard_logo_field( 'cp-setup-logo', 'cp_setup_logo_url', __( 'Your logo', 'mankai-crm' ), __( 'Used on white: invoices, emails and your client portal. A PNG or SVG with a transparent background works best.', 'mankai-crm' ), $s['logo_url'] );
		mankai_portal_setup_wizard_logo_field( 'cp-setup-logo-light', 'cp_setup_logo_url_light', __( 'Logo for dark backgrounds (optional)', 'mankai-crm' ), __( 'Used on dark panels, like the side of your booking page. Skip it if your logo reads on both.', 'mankai-crm' ), $s['logo_url_light'] );
		?>
		<p class="cp-setup__note"><?php esc_html_e( 'No logo yet? Skip this step and add one later in Settings, under General.', 'mankai-crm' ); ?></p>
	</div>
	<?php
}

/**
 * One logo as a field: the logo on its background, its file name, Upload / Remove.
 *
 * @param string $id    Hidden input id.
 * @param string $name  Hidden input name.
 * @param string $label Label.
 * @param string $hint  Where it is used.
 * @param string $url   Current logo URL.
 * @return void
 */
function mankai_portal_setup_wizard_logo_field( $id, $name, $label, $hint, $url ) {
	$file = '' !== $url ? wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) : '';
	?>
	<div class="cp-setup__field">
		<span class="cp-setup__label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $label ); ?></span>
		<div class="cp-setup__upload" data-logo-slot="<?php echo esc_attr( $id ); ?>" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>-label">
			<span class="cp-setup__upload-thumb<?php echo 'cp-setup-logo-light' === $id ? ' cp-setup__upload-thumb--dark' : ''; ?>">
				<img src="<?php echo esc_url( $url ); ?>" alt="" <?php echo '' === $url ? 'hidden' : ''; ?> />
			</span>
			<span class="cp-setup__upload-name" data-empty="<?php esc_attr_e( 'No logo yet', 'mankai-crm' ); ?>"><?php echo '' !== $file ? esc_html( $file ) : esc_html__( 'No logo yet', 'mankai-crm' ); ?></span>
			<button type="button" class="cp-setup__upload-remove" data-logo-clear="<?php echo esc_attr( $id ); ?>" <?php echo '' === $url ? 'hidden' : ''; ?>><?php esc_html_e( 'Remove', 'mankai-crm' ); ?></button>
			<button type="button" class="cp-setup__affix-btn" data-logo-pick="<?php echo esc_attr( $id ); ?>"><?php echo '' === $url ? esc_html_x( 'Upload', 'button: upload a file', 'mankai-crm' ) : esc_html__( 'Replace', 'mankai-crm' ); ?></button>
			<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_url( $url ); ?>" />
		</div>
		<p class="cp-setup__hint"><?php echo esc_html( $hint ); ?></p>
	</div>
	<?php
}

/**
 * Step 4: currency, sales tax with a worked example, balance due.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_money( array $s, array $ctx ) {
	mankai_portal_setup_wizard_head( $ctx, __( 'How you charge', 'mankai-crm' ), __( 'Every quote and invoice uses these.', 'mankai-crm' ) );
	?>
	<div class="cp-setup__body">
		<?php mankai_portal_setup_wizard_currency_field( $s ); ?>
		<fieldset class="cp-setup__field">
			<legend><?php esc_html_e( 'Do you charge sales tax?', 'mankai-crm' ); ?></legend>
			<?php
			mankai_portal_setup_wizard_segmented(
				'cp_setup_tax_enabled',
				array(
					'yes' => __( 'Yes', 'mankai-crm' ),
					'no'  => __( 'No', 'mankai-crm' ),
				),
				$s['tax_on'] ? 'yes' : 'no',
				__( 'Do you charge sales tax?', 'mankai-crm' )
			);
			?>
		</fieldset>
		<div class="cp-setup__tax" id="cp-setup-tax-fields" <?php echo $s['tax_on'] ? '' : 'hidden'; ?>>
			<div class="cp-setup__pair">
				<div class="cp-setup__field">
					<label for="cp-setup-tax-rate"><?php esc_html_e( 'Rate (%)', 'mankai-crm' ); ?></label>
					<input type="number" id="cp-setup-tax-rate" name="cp_setup_tax_rate" value="<?php echo esc_attr( $s['tax_rate'] ); ?>" min="0" max="100" step="0.001" inputmode="decimal" placeholder="8.25" />
				</div>
				<div class="cp-setup__field">
					<label for="cp-setup-tax-label"><?php esc_html_e( 'Name on invoices', 'mankai-crm' ); ?></label>
					<input type="text" id="cp-setup-tax-label" name="cp_setup_tax_label" value="<?php echo esc_attr( $s['tax_label'] ); ?>" />
				</div>
			</div>
			<div class="cp-setup__chips" role="group" aria-label="<?php esc_attr_e( 'Common names', 'mankai-crm' ); ?>">
				<?php foreach ( array( __( 'Sales tax', 'mankai-crm' ), __( 'VAT', 'mankai-crm' ), __( 'GST', 'mankai-crm' ), __( 'HST', 'mankai-crm' ) ) as $chip ) : ?>
					<button type="button" class="cp-setup__chip" data-tax-label="<?php echo esc_attr( $chip ); ?>"><?php echo esc_html( $chip ); ?></button>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="cp-setup__field">
			<label for="cp-setup-balance-days"><?php esc_html_e( 'When is the balance due?', 'mankai-crm' ); ?></label>
			<div class="cp-setup__suffix">
				<input type="number" id="cp-setup-balance-days" name="cp_setup_balance_days" value="<?php echo esc_attr( (string) $s['balance_days'] ); ?>" min="0" max="365" step="1" inputmode="numeric" />
				<span><?php esc_html_e( 'days before the session', 'mankai-crm' ); ?></span>
			</div>
			<p class="cp-setup__hint"><?php esc_html_e( 'For sessions paid with a deposit or in full. Payment plans keep their own invoice dates.', 'mankai-crm' ); ?></p>
		</div>
		<div class="cp-setup__example" aria-live="polite">
			<span class="cp-setup__example-label"><?php esc_html_e( 'Example', 'mankai-crm' ); ?></span>
			<span class="cp-setup__example-text" data-preview="example"></span>
		</div>
	</div>
	<?php
}

/**
 * The currency select, or the locked USD field while the launch lock is on.
 *
 * @param array<string,mixed> $s Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_currency_field( array $s ) {
	$label = static function ( $code, $info ) {
		$name = ( is_array( $info ) && '' !== (string) ( $info['name'] ?? '' ) ) ? (string) $info['name'] : (string) $code;
		return $code . ' - ' . $name;
	};
	?>
	<div class="cp-setup__field">
		<label for="cp-setup-currency"><?php esc_html_e( 'Currency', 'mankai-crm' ); ?></label>
		<?php if ( $s['usd_lock'] ) : ?>
			<input type="hidden" name="cp_setup_currency" value="USD" />
			<select id="cp-setup-currency" disabled aria-disabled="true">
				<option value="USD" selected><?php echo esc_html( $label( 'USD', $s['currency_options']['USD'] ?? array() ) ); ?></option>
			</select>
		<?php else : ?>
			<select id="cp-setup-currency" name="cp_setup_currency">
				<?php foreach ( $s['currency_options'] as $code => $info ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( $label( $code, $info ) ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Step 5: Stripe, PayPal or not now.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_payments( array $s, array $ctx ) {
	mankai_portal_setup_wizard_head( $ctx, __( 'Get paid online', 'mankai-crm' ), __( 'Connect a provider so clients can pay deposits and invoices by card. You can record cash, check and bank transfers either way.', 'mankai-crm' ) );
	$choices = array(
		'stripe' => array( 'Stripe', __( 'Cards, Apple Pay, Google Pay', 'mankai-crm' ) ),
		'paypal' => array( 'PayPal', __( 'PayPal and cards', 'mankai-crm' ) ),
		'skip'   => array( __( 'Not now', 'mankai-crm' ), __( 'Record payments by hand', 'mankai-crm' ) ),
	);
	?>
	<div class="cp-setup__body">
		<div class="cp-setup__choices" role="radiogroup" aria-label="<?php esc_attr_e( 'Payment provider', 'mankai-crm' ); ?>">
			<?php foreach ( $choices as $value => $choice ) : ?>
				<label class="cp-setup__choice">
					<input type="radio" name="cp_setup_payment_gateway" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['gateway'], $value ); ?> />
					<span class="cp-setup__choice-title"><?php echo esc_html( $choice[0] ); ?></span>
					<span class="cp-setup__choice-sub"><?php echo esc_html( $choice[1] ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
		mankai_portal_setup_wizard_stripe_fields( $s );
		mankai_portal_setup_wizard_paypal_fields( $s );
		?>
		<p class="cp-setup__note" data-gateway-fields="skip" <?php echo 'skip' === $s['gateway'] ? '' : 'hidden'; ?>><?php esc_html_e( 'That’s fine. Invoices still go out, and you mark cash, check and bank transfers as paid yourself. Connect a provider any time in Settings, under Integrations.', 'mankai-crm' ); ?></p>
	</div>
	<?php
}

/**
 * Stripe: mode, keys and the webhook secret, with where to find them.
 *
 * @param array<string,mixed> $s Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_stripe_fields( array $s ) {
	?>
	<div class="cp-setup__gateway" data-gateway-fields="stripe" <?php echo 'stripe' === $s['gateway'] ? '' : 'hidden'; ?>>
		<?php
		mankai_portal_setup_wizard_help(
			__( 'Where do I find these?', 'mankai-crm' ),
			array(
				__( 'Sign in to Stripe and open Developers, then API keys.', 'mankai-crm' ),
				__( 'Copy the publishable key and the secret key into the fields below. Test keys start with pk_test_ and sk_test_.', 'mankai-crm' ),
				__( 'Under Developers, then Webhooks, add the endpoint shown under the last field and paste its signing secret there.', 'mankai-crm' ),
			),
			array(
				'url'  => 'https://dashboard.stripe.com/apikeys',
				'text' => 'dashboard.stripe.com/apikeys',
			)
		);
		mankai_portal_setup_wizard_segmented(
			'cp_setup_stripe_mode',
			array(
				'test' => __( 'Test mode', 'mankai-crm' ),
				'live' => __( 'Live', 'mankai-crm' ),
			),
			$s['stripe_mode'],
			__( 'Stripe mode', 'mankai-crm' )
		);
		?>
		<div class="cp-setup__field">
			<label for="cp-setup-stripe-pk"><?php esc_html_e( 'Publishable key', 'mankai-crm' ); ?></label>
			<input type="text" id="cp-setup-stripe-pk" name="cp_setup_stripe_pk" value="<?php echo esc_attr( $s['stripe_pk'] ); ?>" placeholder="pk_test_…" autocomplete="off" spellcheck="false" />
		</div>
		<?php
		mankai_portal_setup_wizard_secret_field( 'cp-setup-stripe-sk', 'cp_setup_stripe_sk', __( 'Secret key', 'mankai-crm' ), $s['has_stripe_sk'], 'sk_test_…' );
		mankai_portal_setup_wizard_secret_field( 'cp-setup-stripe-wh', 'cp_setup_stripe_webhook_secret', __( 'Webhook signing secret (recommended)', 'mankai-crm' ), $s['has_stripe_wh'], 'whsec_…' );
		?>
		<p class="cp-setup__hint">
			<?php esc_html_e( 'Webhook endpoint:', 'mankai-crm' ); ?>
			<code class="cp-setup__code"><?php echo esc_html( $s['stripe_webhook_url'] ); ?></code>
			<?php esc_html_e( 'Without it, payments still arrive, but only on the check that runs every three hours.', 'mankai-crm' ); ?>
		</p>
	</div>
	<?php
}

/**
 * PayPal: mode, client ID and secret, with where to find them.
 *
 * @param array<string,mixed> $s Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_paypal_fields( array $s ) {
	?>
	<div class="cp-setup__gateway" data-gateway-fields="paypal" <?php echo 'paypal' === $s['gateway'] ? '' : 'hidden'; ?>>
		<p class="cp-setup__note cp-setup__note--warn" id="cp-setup-paypal-currency" hidden></p>
		<?php
		mankai_portal_setup_wizard_help(
			__( 'Where do I find these?', 'mankai-crm' ),
			array(
				__( 'Sign in at the PayPal developer site and open Apps & Credentials.', 'mankai-crm' ),
				__( 'Open your REST API app, or create one, and copy its Client ID and Secret into the fields below.', 'mankai-crm' ),
				__( 'Use Sandbox credentials while you test, then switch to Live ones.', 'mankai-crm' ),
			),
			array(
				'url'  => 'https://developer.paypal.com/dashboard/applications/live',
				'text' => 'developer.paypal.com',
			)
		);
		mankai_portal_setup_wizard_segmented(
			'cp_setup_paypal_mode',
			array(
				'sandbox' => __( 'Sandbox', 'mankai-crm' ),
				'live'    => __( 'Live', 'mankai-crm' ),
			),
			$s['paypal_mode'],
			__( 'PayPal mode', 'mankai-crm' )
		);
		?>
		<div class="cp-setup__field">
			<label for="cp-setup-paypal-client"><?php esc_html_e( 'Client ID', 'mankai-crm' ); ?></label>
			<input type="text" id="cp-setup-paypal-client" name="cp_setup_paypal_client_id" value="<?php echo esc_attr( $s['paypal_client_id'] ); ?>" autocomplete="off" spellcheck="false" />
		</div>
		<?php mankai_portal_setup_wizard_secret_field( 'cp-setup-paypal-secret', 'cp_setup_paypal_secret', __( 'Secret', 'mankai-crm' ), $s['has_paypal_secret'], '' ); ?>
	</div>
	<?php
}

/**
 * Step 6: summary with edit links, the links to share, and where to go after saving.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_finish( array $s, array $ctx ) {
	mankai_portal_setup_wizard_head( $ctx, __( 'Everything look right?', 'mankai-crm' ), __( 'Check the summary, pick where to go next, then save.', 'mankai-crm' ) );
	$rows = array(
		'studio'   => array( 'studio', __( 'Studio', 'mankai-crm' ) ),
		'brand'    => array( 'image', __( 'Logo', 'mankai-crm' ) ),
		'money'    => array( 'receipt', __( 'Money', 'mankai-crm' ) ),
		'payments' => array( 'card', __( 'Payments', 'mankai-crm' ) ),
	);
	if ( function_exists( 'mankai_portal_setup_wizard_chat_steps' ) && mankai_portal_setup_wizard_chat_steps() ) {
		$rows['chat'] = array( 'chat', __( 'Chat assistant', 'mankai-crm' ) );
	}
	?>
	<div class="cp-setup__body">
		<ul class="cp-setup__review" id="cp-setup-review">
			<?php foreach ( $rows as $key => $row ) : ?>
				<li class="cp-setup__review-row">
					<span class="cp-setup__tile cp-setup__tile--blue"><?php mankai_portal_setup_wizard_icon( $row[0] ); ?></span>
					<span class="cp-setup__review-text">
						<span class="cp-setup__review-label"><?php echo esc_html( $row[1] ); ?></span>
						<span class="cp-setup__review-value" data-review="<?php echo esc_attr( $key ); ?>"></span>
					</span>
					<?php echo mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), '', array( 'data-goto' => $key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		mankai_portal_setup_wizard_share_links( $s );
		mankai_portal_setup_wizard_destinations();
		?>
	</div>
	<?php
}

/**
 * The booking page and client portal links, each with Copy inside its field.
 *
 * @param array<string,mixed> $s Wizard state.
 * @return void
 */
function mankai_portal_setup_wizard_share_links( array $s ) {
	$links = array(
		'booking' => array( __( 'Booking page', 'mankai-crm' ), $s['booking_url'] ),
		'portal'  => array( __( 'Client portal', 'mankai-crm' ), $s['portal_url'] ),
	);
	?>
	<div class="cp-setup__pair">
		<?php foreach ( $links as $key => $link ) : ?>
			<div class="cp-setup__field">
				<label for="cp-setup-link-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $link[0] ); ?></label>
				<div class="cp-setup__affix cp-setup__affix--quiet">
					<input type="url" id="cp-setup-link-<?php echo esc_attr( $key ); ?>" value="<?php echo esc_url( $link[1] ); ?>" readonly />
					<button type="button" class="cp-setup__affix-btn cp-setup__affix-btn--quiet" data-copy="<?php echo esc_url( $link[1] ); ?>"><?php esc_html_e( 'Copy', 'mankai-crm' ); ?></button>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( ! $s['permalinks_ok'] ) : ?>
		<p class="cp-setup__note cp-setup__note--warn">
			<?php esc_html_e( 'These links won’t open until WordPress uses readable addresses.', 'mankai-crm' ); ?>
			<a href="<?php echo esc_url( $s['permalinks_url'] ); ?>"><?php esc_html_e( 'Open Permalinks and choose Post name', 'mankai-crm' ); ?></a>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Where Save takes the studio: posted as cp_setup_next (save.php).
 *
 * @return void
 */
function mankai_portal_setup_wizard_destinations() {
	$places = array(
		'home'     => array( 'home', __( 'Dashboard', 'mankai-crm' ), __( 'Your CRM home', 'mankai-crm' ) ),
		'packages' => array( 'receipt', __( 'Packages', 'mankai-crm' ), __( 'Names and prices on your booking page', 'mankai-crm' ) ),
		'hours'    => array( 'clock', __( 'Weekly hours', 'mankai-crm' ), __( 'When clients can book you', 'mankai-crm' ) ),
		'clients'  => array( 'people', __( 'Clients', 'mankai-crm' ), __( 'Add or import your clients', 'mankai-crm' ) ),
	);
	?>
	<fieldset class="cp-setup__field">
		<legend><?php esc_html_e( 'After saving, take me to', 'mankai-crm' ); ?></legend>
		<div class="cp-setup__places">
			<?php foreach ( $places as $value => $place ) : ?>
				<label class="cp-setup__choice cp-setup__choice--row">
					<input type="radio" name="cp_setup_next" value="<?php echo esc_attr( $value ); ?>" <?php checked( 'home', $value ); ?> />
					<span class="cp-setup__choice-icon"><?php mankai_portal_setup_wizard_icon( $place[0] ); ?></span>
					<span class="cp-setup__choice-text">
						<span class="cp-setup__choice-title"><?php echo esc_html( $place[1] ); ?></span>
						<span class="cp-setup__choice-sub"><?php echo esc_html( $place[2] ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
	</fieldset>
	<?php
}
