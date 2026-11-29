<?php
/**
 * The classic clients list's pieces (?cp_ws_classic=1): what mankai_admin_portal_render_users_list() (users-page.php)
 * queues and prints, in order: the command bar, the empty states, the table with its two kinds of row, and the add
 * client or lead dialog with its script. Each template piece starts and ends at a PHP tag of the page, so the markup
 * and the whitespace between the tags are exactly the page's: keep a piece's first and last lines as they are.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queues the list's shell command bar: the phone's back-to-dashboard link, the title (Clients, or Leads) and the New
 * Client / Lead button.
 *
 * @param string $hub_label The list's title.
 */
function mankai_admin_portal_users_list_register_command_bar( $hub_label ) {
	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--clients-hub cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="clients">';
	echo '<div class="cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked">';

	echo '<div class="cp-hub-shell-row cp-hub-shell-row--title">';
	echo '<div class="cp-projects-shell-title-rail">';

	echo '<div class="cp-projects-shell-title-rail__lead cp-ap-hub-back-to-dashboard-wrap">';
	if ( function_exists( 'mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link' ) ) {
		mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link();
	}
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-projects-shell-heading-row">';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the title's text is escaped; the region attribute returns escaped.
	echo '<span class="cp-ap-context-command-bar__edit-heading-text"' . mankai_admin_portal_live_region_attrs( 'users-classic-title' ) . '>' . esc_html( $hub_label ) . '</span>';
	echo '</span>';
	echo '</div>';

	echo '<div class="cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions">';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-ap-clients-new-btn cp-projects-shell-header-new" data-cp-open-add-client="1" aria-label="' . esc_attr__( 'New client or lead', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long">' . esc_html__( 'New Client / Lead', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short" aria-hidden="true">' . esc_html__( '+ New', 'mankai-crm' ) . '</span></button>';

	echo '</div>';
	echo '</div>';
	echo '</div>';

	echo '</div>';
	echo '</div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * Prints the list's empty state: the first client prompt when nobody is in the directory, else the no-match message
 * with its Clear filters link.
 *
 * @param bool   $clients_list_has_any Whether anyone is in the directory before the search and type narrow it.
 * @param string $base_url             The clients list URL.
 */
function mankai_admin_portal_users_list_render_empty_state( $clients_list_has_any, $base_url ) {
	if ( ! $clients_list_has_any ) :
		?>
		<div class="crm-empty crm-empty--ap-list" role="status">
			<?php echo function_exists( 'mankai_illust_empty_markup' ) ? mankai_illust_empty_markup( 'no-clients' ) : '<span class="dashicons dashicons-groups crm-empty__icon-dash" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_illust_markup(); the fallback is a fixed string. ?>
			<p class="crm-empty__title"><?php echo esc_html__( 'No clients yet', 'mankai-crm' ); ?></p>
			<p class="crm-empty__text"><?php echo esc_html__( 'Clients are the foundation of your CRM - every session, invoice, gallery, and payment belongs to one. Add your first client to unlock the rest.', 'mankai-crm' ); ?></p>
			<button type="button" class="crm-btn crm-btn--primary crm-empty__cta" data-cp-open-add-client="1"><?php echo esc_html__( '+ Add First Client', 'mankai-crm' ); ?></button>
		</div>
			<?php
	else :
		?>
		<div class="crm-empty crm-empty--ap-list" role="status" data-cp-live-links>
			<?php echo function_exists( 'mankai_illust_empty_markup' ) ? mankai_illust_empty_markup( 'no-clients', true ) : '<span class="dashicons dashicons-search crm-empty__icon-dash" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_illust_markup(); the fallback is a fixed string. ?>
			<p class="crm-empty__title"><?php echo esc_html__( 'No people match your filters', 'mankai-crm' ); ?></p>
			<p class="crm-empty__text"><?php echo esc_html__( 'Try a different search or clear the filters.', 'mankai-crm' ); ?></p>
			<a href="<?php echo esc_url( add_query_arg( 'cp_ws_classic', '1', $base_url ) ); ?>" class="crm-btn crm-btn--secondary crm-empty__cta"><?php echo esc_html__( 'Clear filters', 'mankai-crm' ); ?></a>
		</div>
			<?php
	endif;
}

/**
 * Prints the list's table: its head (the Last Activity heading sorts), then one row per person on this page.
 *
 * @param array  $classified             The people on this page.
 * @param array  $list_profile_args      The list's type, search and sort, kept on each profile link.
 * @param array  $metrics_by_uid         List metrics by user ID.
 * @param string $last_activity_sort_url The Last Activity sort link.
 * @param string $users_sort             The sort: last_activity, or '' for none.
 * @param string $users_order            asc or desc.
 */
function mankai_admin_portal_users_list_render_table( $classified, $list_profile_args, $metrics_by_uid, $last_activity_sort_url, $users_sort, $users_order ) {
	?>
		<table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-ap-card-table--users" id="cp-users-table">
			<thead>
				<tr>
					<th class="cp-admin-col-client" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'client', __( 'Client Name', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th class="cp-admin-col-email" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'email', __( 'Email', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th class="cp-admin-col-type" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'type', __( 'Client Type', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th class="cp-admin-col-total cp-users-col-num cp-users-col-revenue" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'money', __( 'Total Revenue', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th class="cp-admin-col-status" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'status', __( 'Status', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th class="cp-admin-col-last-activity" scope="col" data-cp-live-links>
						<a href="<?php echo esc_url( add_query_arg( 'cp_ws_classic', '1', $last_activity_sort_url ) ); ?>" class="crm-th-sort-link">
							<?php echo mankai_portal_admin_table_th_inner( 'activity', __( 'Last Activity', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?>
							<?php if ( 'last_activity' === $users_sort ) : ?>
								<span class="crm-th-sort-link__hint" aria-hidden="true"><?php echo 'asc' === $users_order ? ' ↑' : ' ↓'; ?></span>
							<?php endif; ?>
						</a>
					</th>
					<th class="cp-admin-col-actions" scope="col"><?php echo mankai_portal_admin_table_th_inner( 'actions', __( 'Actions', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
				</tr>
			</thead>
			<tbody>
					<?php
					foreach ( $classified as $entry ) :
						if ( ! empty( $entry['is_email_only_lead'] ) ) {
							mankai_admin_portal_users_list_render_email_lead_row( $entry );
							continue;
						}
						mankai_admin_portal_users_list_render_user_row( $entry, $list_profile_args, $metrics_by_uid );
					endforeach;
					?>
			</tbody>
		</table>
		<?php
}

/**
 * Prints the row of a lead with no account: the name (to the lead), email, the lead badge with "No account", no
 * revenue or activity, and View.
 *
 * @param array $entry The lead's list entry.
 */
function mankai_admin_portal_users_list_render_email_lead_row( $entry ) {
	$lid           = absint( $entry['lead_id'] ?? 0 );
	$name          = $entry['lead_name'] ?? '';
	$email         = $entry['lead_email'] ?? '';
	$lead_url      = mankai_comm_get_lead_admin_url( $lid );
	$search_hay    = strtolower( $name . ' ' . $email );
	$empty_metrics = array(
		'total_revenue'    => 0.0,
		'outstanding'      => 0.0,
		'last_activity_ts' => 0,
		'has_open_balance' => false,
		'has_overdue'      => false,
	);
	$ctype_key     = mankai_admin_portal_client_list_type_key( $entry, $empty_metrics, null );
	$stat_key      = mankai_admin_portal_client_list_status_key( $entry, $empty_metrics );
	?>
					<tr class="cp-users-row cp-users-row--email-lead" data-search="<?php echo esc_attr( $search_hay ); ?>">
						<td class="cp-admin-col-client" data-label="<?php echo esc_attr__( 'Client Name', 'mankai-crm' ); ?>">
							<div class="cp-users-name-cell">
								<?php
								echo function_exists( 'mankai_ui_person_avatar_html' )
									? mankai_ui_person_avatar_html( $name, $name . '#lead' . $lid ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html().
									: '';
								?>
								<a class="cp-users-name-cell__link" href="<?php echo esc_url( $lead_url ); ?>"><?php echo esc_html( $name ); ?></a>
							</div>
						</td>
						<td class="cp-admin-col-email" data-label="<?php echo esc_attr__( 'Email', 'mankai-crm' ); ?>"><?php echo esc_html( $email ); ?></td>
						<td class="cp-admin-col-type" data-label="<?php echo esc_attr__( 'Client Type', 'mankai-crm' ); ?>">
							<div class="cp-users-type-cell cp-users-type-cell--email-lead">
								<?php echo mankai_admin_portal_get_client_segment_badge_html( $ctype_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_get_client_segment_badge_html() escapes its label and class. ?>
								<span class="cp-users-email-lead-hint"><?php echo esc_html__( 'No account', 'mankai-crm' ); ?></span>
							</div>
						</td>
						<td class="cp-admin-col-total cp-users-col-num cp-users-col-revenue" data-label="<?php echo esc_attr__( 'Total Revenue', 'mankai-crm' ); ?>"><?php echo wp_kses_post( mankai_admin_portal_format_client_list_money_html( 0 ) ); ?></td>
						<td class="cp-admin-col-status" data-label="<?php echo esc_attr__( 'Status', 'mankai-crm' ); ?>"><?php echo mankai_admin_portal_get_client_relationship_status_badge_html( $stat_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="cp-admin-col-last-activity cp-users-col-last-activity" data-label="<?php echo esc_attr__( 'Last Activity', 'mankai-crm' ); ?>"><?php echo mankai_admin_portal_format_client_list_last_activity_cell_html( $empty_metrics ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fully escaped in helper ?></td>
						<td class="cp-admin-col-actions" data-label="<?php echo esc_attr__( 'Actions', 'mankai-crm' ); ?>">
							<div class="cp-ap-row-actions">
								<a href="<?php echo esc_url( $lead_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php esc_html_e( 'View', 'mankai-crm' ); ?></a>
							</div>
						</td>
					</tr>
							<?php
}

/**
 * Prints a person's row: the avatar and name (to the profile, keeping the list's filters), email, type, total
 * revenue, status, last activity, and View.
 *
 * @param array $entry             The person's list entry.
 * @param array $list_profile_args The list's type, search and sort, kept on the profile link.
 * @param array $metrics_by_uid    List metrics by user ID.
 */
function mankai_admin_portal_users_list_render_user_row( $entry, $list_profile_args, $metrics_by_uid ) {
	$user = $entry['user'];
	$uid  = $user->ID;
	$name = mankai_i18n_full_name( $user->first_name, $user->last_name );
	if ( '' === $name ) {
		$name = $user->display_name;
	}
	$profile_url = mankai_admin_portal_url( 'users', array_merge( $list_profile_args, array( 'cp_user_id' => $uid ) ) );
	$m           = isset( $metrics_by_uid[ $uid ] ) && is_array( $metrics_by_uid[ $uid ] ) ? $metrics_by_uid[ $uid ] : array();
	$ctype_key   = mankai_admin_portal_client_list_type_key( $entry, $m, $user );
	$stat_key    = mankai_admin_portal_client_list_status_key( $entry, $m );
	$rev         = isset( $m['total_revenue'] ) ? (float) $m['total_revenue'] : 0.0;
	?>
					<tr class="cp-users-row" data-search="<?php echo esc_attr( strtolower( $name . ' ' . $user->user_email ) ); ?>">
						<td class="cp-admin-col-client" data-label="<?php echo esc_attr__( 'Client Name', 'mankai-crm' ); ?>">
							<div class="cp-users-name-cell">
								<?php
								echo function_exists( 'mankai_ui_person_avatar' )
									? mankai_ui_person_avatar( $uid, $name ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html().
									: '';
								?>
								<a class="cp-users-name-cell__link" href="<?php echo esc_url( $profile_url ); ?>"><?php echo esc_html( $name ); ?></a>
							</div>
						</td>
						<td class="cp-admin-col-email" data-label="<?php echo esc_attr__( 'Email', 'mankai-crm' ); ?>"><?php echo esc_html( $user->user_email ); ?></td>
						<td class="cp-admin-col-type" data-label="<?php echo esc_attr__( 'Client Type', 'mankai-crm' ); ?>"><?php echo mankai_admin_portal_get_client_segment_badge_html( $ctype_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="cp-admin-col-total cp-users-col-num cp-users-col-revenue" data-label="<?php echo esc_attr__( 'Total Revenue', 'mankai-crm' ); ?>"><?php echo wp_kses_post( mankai_admin_portal_format_client_list_money_html( $rev ) ); ?></td>
						<td class="cp-admin-col-status" data-label="<?php echo esc_attr__( 'Status', 'mankai-crm' ); ?>"><?php echo mankai_admin_portal_get_client_relationship_status_badge_html( $stat_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="cp-admin-col-last-activity cp-users-col-last-activity" data-label="<?php echo esc_attr__( 'Last Activity', 'mankai-crm' ); ?>"><?php echo mankai_admin_portal_format_client_list_last_activity_cell_html( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fully escaped in helper ?></td>
						<td class="cp-admin-col-actions" data-label="<?php echo esc_attr__( 'Actions', 'mankai-crm' ); ?>">
							<div class="cp-ap-row-actions">
								<a href="<?php echo esc_url( $profile_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php esc_html_e( 'View', 'mankai-crm' ); ?></a>
							</div>
						</td>
					</tr>
					<?php
}

/**
 * Closes the page's wrap, then prints the add client or lead dialog, hidden until opened: the account type step,
 * then the client account or lead form.
 */
function mankai_admin_portal_users_list_render_add_client_dialog() {
	?>
	</div>

	<div id="cp-add-client-overlay" class="cp-add-client-overlay" aria-hidden="true">
		<div class="cp-add-client-modal cp-shell-popup" role="dialog" aria-modal="true" aria-labelledby="cp-add-client-title">
			<div class="cp-add-client-modal__hdr cp-shell-popup__header">
				<h2 class="cp-add-client-modal__title cp-shell-popup__title" id="cp-add-client-title"><?php esc_html_e( 'Add client or lead', 'mankai-crm' ); ?></h2>
				<button type="button" class="cp-add-client-modal__close" id="cp-add-client-x" aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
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
							<span class="cp-clients-add-choice__desc"><?php esc_html_e( 'Create an account so they can use the client portal, sessions, and billing.', 'mankai-crm' ); ?></span>
						</button>
						<button type="button" class="cp-clients-add-choice cp-clients-add-choice--btn" data-cp-ac-pick="lead">
							<span class="cp-clients-add-choice__title"><?php esc_html_e( 'Lead (no account)', 'mankai-crm' ); ?></span>
							<span class="cp-clients-add-choice__desc"><?php esc_html_e( 'Save name and email only-no login yet. Send quotes and convert when they are ready.', 'mankai-crm' ); ?></span>
						</button>
					</div>
					<details class="cp-add-client-explainer">
						<summary class="cp-add-client-explainer__summary">
							<span class="cp-add-client-explainer__summary-inner">
								<svg class="cp-add-client-explainer__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
								<span class="cp-add-client-explainer__summary-text"><?php esc_html_e( 'Clients, leads, and accounts - what’s the difference?', 'mankai-crm' ); ?></span>
							</span>
						</summary>
						<div class="cp-add-client-explainer__body">
							<p><strong><?php esc_html_e( 'Client (with account)', 'mankai-crm' ); ?></strong> - <?php esc_html_e( 'A client with login access to the portal, sessions, and billing.', 'mankai-crm' ); ?></p>
							<p><strong><?php esc_html_e( 'Lead (no account)', 'mankai-crm' ); ?></strong> - <?php esc_html_e( 'Stored as a lead only until you give them portal access.', 'mankai-crm' ); ?></p>
						</div>
					</details>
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
				<button type="button" class="crm-link-action" id="cp-add-client-cancel"><?php esc_html_e( 'Cancel', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-add-client-submit-client" style="display:none;"><?php esc_html_e( 'Create client account', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-add-client-submit-lead" style="display:none;"><?php esc_html_e( 'Create lead only', 'mankai-crm' ); ?></button>
			</div>
		</div>
	</div>

	<?php
}

/**
 * Prints the dialog's script with its AJAX URL, the client and lead nonces, whether it opens on load, and its
 * strings.
 *
 * @param string $add_client_nonce The mankai_add_client nonce.
 * @param bool   $open_add_client  Whether the dialog opens on load (?cp_open_add_client=1).
 */
function mankai_admin_portal_users_list_print_add_client_script( $add_client_nonce, $open_add_client ) {
	mankai_portal_print_script_file(
		'mankai-users-add-client',
		'assets/js/users-add-client.js',
		array(
			'mankaiUsersAddClient' => array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'clientNonce' => $add_client_nonce,
				'leadNonce'   => wp_create_nonce( 'mankai_quick_add_lead' ),
				'autoOpen'    => (bool) $open_add_client,
				'i18n'        => array(
					'toastTitleError'       => __( 'Error', 'mankai-crm' ),
					'toastTitleDone'        => __( 'Done', 'mankai-crm' ),
					'leadAdded'             => __( 'Lead added.', 'mankai-crm' ),
					'couldNotCreateLead'    => __( 'Could not create lead.', 'mankai-crm' ),
					'requestFailed'         => __( 'Request failed.', 'mankai-crm' ),
					'pleaseEnterFirstName'  => __( 'Please enter a first name.', 'mankai-crm' ),
					'pleaseEnterValidEmail' => __( 'Please enter a valid email address.', 'mankai-crm' ),
					'clientAdded'           => __( 'Client added.', 'mankai-crm' ),
					'couldNotCreateAccount' => __( 'Could not create account.', 'mankai-crm' ),
					'pleaseEnterName'       => __( 'Please enter a name.', 'mankai-crm' ),
					'pleaseEnterEmail'      => __( 'Please enter an email.', 'mankai-crm' ),
				),
			),
		)
	);
}
