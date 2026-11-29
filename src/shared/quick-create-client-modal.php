<?php
/**
 * Shell-global "New client / lead" quick-create modal.
 *
 * Renders a self-contained copy of the add-client/lead modal (markup + JS) that
 * can be opened in-place from ANY portal route via a `[data-cp-open-add-client]`
 * trigger (the header "New" menu uses this). On success it stays on the current
 * page and shows a toast (no redirect), then dispatches `cp:client-created` so a
 * list surface may refresh itself if it wants.
 *
 * The classic Clients list (`?cp_ws_classic=1`) renders its own modal with the
 * same IDs, and the older clients workspace (`?cp_ws=1`) prints this one inside
 * its page, so the shell skips its copy there (see
 * mankai_portal_quick_create_client_owned_by()). The clients hub keeps the
 * shell's copy, hidden: its own script sends add-client triggers to its New
 * client pane.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the page on a route prints its own add-client modal, so the shell leaves its copy out: `users` unless
 * the clients hub renders there (the classic list and the older workspace print their own).
 *
 * @param string $route The route.
 * @return bool
 */
function mankai_portal_quick_create_client_owned_by( $route ) {
	if ( 'users' !== (string) $route ) {
		return false;
	}
	// The rule lives with the hub, which loads only on its own route: load it to answer for another route too.
	if ( ! function_exists( 'mankai_admin_portal_clients_hub_should_render' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/list-hub.php' );
	}
	return ! ( function_exists( 'mankai_admin_portal_clients_hub_should_render' ) && mankai_admin_portal_clients_hub_should_render() );
}

/**
 * Echo the global add-client/lead modal once per request.
 *
 * @param bool $open_on_load Open it as soon as it prints (the clients workspace's ?cp_open_add_client=1 deep links).
 */
function mankai_render_quick_create_client_modal( $open_on_load = false ) {
	if ( ! mankai_portal_print_once( 'quick-create-client' ) ) {
		return;
	}
	?>
	<div id="cp-add-client-overlay" class="cp-add-client-overlay" aria-hidden="true" data-cp-quick-create-client<?php mankai_portal_print_attrs( mankai_portal_unsaved_guard_panel_attrs( '#cp-add-client-x, #cp-add-client-cancel', '#cp-add-client-overlay' ) ); ?>>
		<div class="cp-add-client-modal cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-add-client-title">
			<div class="cp-add-client-modal__hdr cp-shell-popup__header">
				<h2 class="cp-add-client-modal__title cp-shell-popup__title" id="cp-add-client-title"><?php esc_html_e( 'Add client or lead', 'mankai-crm' ); ?></h2>
				<button type="button" class="cp-add-client-modal__close cp-shell-popup__close" id="cp-add-client-x" aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-add-client-stepper" id="cp-add-client-stepper" aria-label="<?php esc_attr_e( 'Steps', 'mankai-crm' ); ?>">
				<div class="cp-add-client-stepper__step is-active" data-cp-ac-step-dot="1">
					<span class="cp-add-client-stepper__num">1</span>
					<span class="cp-add-client-stepper__label"><?php esc_html_e( 'Account type', 'mankai-crm' ); ?></span>
				</div>
				<div class="cp-add-client-stepper__line" aria-hidden="true"></div>
				<div class="cp-add-client-stepper__step" data-cp-ac-step-dot="2">
					<span class="cp-add-client-stepper__num">2</span>
					<span class="cp-add-client-stepper__label"><?php esc_html_e( 'Information', 'mankai-crm' ); ?></span>
				</div>
			</div>
			<div class="cp-add-client-modal__body cp-shell-popup__body">
				<div id="cp-add-client-pane-type" class="cp-add-client-pane" data-cp-ac-pane="type">
					<p class="cp-add-client-pane__prompt"><?php esc_html_e( 'What would you like to create?', 'mankai-crm' ); ?></p>
					<div class="cp-clients-add-choice-grid cp-clients-add-choice-grid--modal">
						<button type="button" class="cp-clients-add-choice cp-clients-add-choice--btn" data-cp-ac-pick="client">
							<span class="cp-clients-add-choice__title"><?php esc_html_e( 'Client account', 'mankai-crm' ); ?></span>
							<span class="cp-clients-add-choice__desc"><?php esc_html_e( 'Create an account so they can use the client portal, sessions and billing.', 'mankai-crm' ); ?></span>
						</button>
						<button type="button" class="cp-clients-add-choice cp-clients-add-choice--btn" data-cp-ac-pick="lead">
							<span class="cp-clients-add-choice__title"><?php esc_html_e( 'Lead (no account)', 'mankai-crm' ); ?></span>
							<span class="cp-clients-add-choice__desc"><?php esc_html_e( 'Save a name and email, with no login yet. Send quotes and convert them when they are ready.', 'mankai-crm' ); ?></span>
						</button>
					</div>
				</div>
				<div id="cp-add-client-pane-client" class="cp-add-client-pane" data-cp-ac-pane="client" hidden>
					<p class="cp-add-client-pane__hint"><?php esc_html_e( 'Creates a login for the client portal. They are not emailed.', 'mankai-crm' ); ?></p>
					<div id="cp-add-client-client-error" class="cp-add-client-error" role="alert" hidden></div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-client-first"><?php esc_html_e( 'First name', 'mankai-crm' ); ?> <span class="cp-add-client-req" aria-hidden="true">*</span></label>
						<input class="crm-field__input" type="text" id="cp-ac-client-first" required autocomplete="given-name" placeholder="<?php echo esc_attr__( 'e.g. Jane', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-client-last"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
						<input class="crm-field__input" type="text" id="cp-ac-client-last" autocomplete="family-name" placeholder="<?php echo esc_attr__( 'e.g. Smith', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-client-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cp-add-client-req" aria-hidden="true">*</span></label>
						<input class="crm-field__input" type="email" id="cp-ac-client-email" required autocomplete="email" placeholder="<?php echo esc_attr__( 'jane@example.com', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-client-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
						<input class="crm-field__input" type="text" id="cp-ac-client-phone" autocomplete="tel" placeholder="<?php echo esc_attr__( '(555) 123-4567', 'mankai-crm' ); ?>" />
					</div>
				</div>
				<div id="cp-add-client-pane-lead" class="cp-add-client-pane" data-cp-ac-pane="lead" hidden>
					<p class="cp-add-client-pane__hint"><?php esc_html_e( 'Saves a lead only, no portal login.', 'mankai-crm' ); ?></p>
					<div id="cp-add-client-lead-error" class="cp-add-client-error" role="alert" hidden></div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-lead-name"><?php esc_html_e( 'Name', 'mankai-crm' ); ?> <span class="cp-add-client-req" aria-hidden="true">*</span></label>
						<input class="crm-field__input" type="text" id="cp-ac-lead-name" autocomplete="name" placeholder="<?php echo esc_attr__( 'Jane Smith', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-lead-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cp-add-client-req" aria-hidden="true">*</span></label>
						<input class="crm-field__input" type="email" id="cp-ac-lead-email" autocomplete="email" placeholder="<?php echo esc_attr__( 'jane@example.com', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-lead-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
						<input class="crm-field__input" type="text" id="cp-ac-lead-phone" autocomplete="tel" placeholder="<?php echo esc_attr__( '(555) 123-4567', 'mankai-crm' ); ?>" />
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-ac-lead-notes"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
						<textarea class="crm-field__textarea" id="cp-ac-lead-notes" rows="2" placeholder="<?php echo esc_attr__( 'Optional notes…', 'mankai-crm' ); ?>"></textarea>
					</div>
				</div>
			</div>
			<div class="cp-add-client-modal__ft cp-shell-popup__footer cp-add-client-modal__ft--step1" id="cp-add-client-ft">
				<button type="button" class="crm-btn crm-btn--secondary" id="cp-add-client-back" style="display:none;"><?php esc_html_e( 'Back', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--secondary" id="cp-add-client-cancel"><?php esc_html_e( 'Cancel', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-add-client-submit-client" style="display:none;"><?php esc_html_e( 'Create client account', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-add-client-submit-lead" style="display:none;"><?php esc_html_e( 'Create lead only', 'mankai-crm' ); ?></button>
			</div>
		</div>
	</div>
	<?php
	mankai_portal_print_script_file( 'mankai-quick-create-client', 'assets/js/quick-create-client.js', array( 'mankaiQuickCreateClient' => mankai_quick_create_client_script_data( $open_on_load ) ) );
}

/**
 * What the modal's script reads (window.mankaiQuickCreateClient): the AJAX URL and nonces, whether it opens
 * at once, and its strings.
 *
 * @param bool $open_on_load Open the modal as soon as it prints.
 * @return array
 */
function mankai_quick_create_client_script_data( $open_on_load ) {
	return array(
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'clientNonce' => wp_create_nonce( 'mankai_add_client' ),
		'leadNonce'   => wp_create_nonce( 'mankai_quick_add_lead' ),
		'openOnLoad'  => (bool) $open_on_load,
		'i18n'        => array(
			'titleDone'             => __( 'Done', 'mankai-crm' ),
			'titleError'            => __( 'Error', 'mankai-crm' ),
			'clientAdded'           => __( 'Client added.', 'mankai-crm' ),
			'leadAdded'             => __( 'Lead added.', 'mankai-crm' ),
			'couldNotCreateAccount' => __( 'Could not create account.', 'mankai-crm' ),
			'couldNotCreateLead'    => __( 'Could not create lead.', 'mankai-crm' ),
			'requestFailed'         => __( 'Request failed.', 'mankai-crm' ),
			'pleaseEnterFirstName'  => __( 'Please enter a first name.', 'mankai-crm' ),
			'pleaseEnterValidEmail' => __( 'Please enter a valid email address.', 'mankai-crm' ),
			'pleaseEnterName'       => __( 'Please enter a name.', 'mankai-crm' ),
			'pleaseEnterEmail'      => __( 'Please enter an email.', 'mankai-crm' ),
		),
	);
}
