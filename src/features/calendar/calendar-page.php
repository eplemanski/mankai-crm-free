<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The calendar's command bar: the range title, Previous, Today and Next, the search, Edit availability, Block off
 * time and Print. The PHP page prints the bar's script inside it; the browser-drawn page binds the bar itself.
 *
 * @param bool $with_script Print the command bar's script (shell-command-bar.js) inside the bar.
 * @return void
 */
function mankai_cal_echo_command_bar( $with_script ) {
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="calendar">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked">';
	echo '<div class="cp-hub-shell-row cp-hub-shell-row--title">';
	echo '<div class="cp-projects-shell-title-rail">';

	echo '<div class="cp-projects-shell-title-rail__lead cp-cal-portal-shell-lead-calendar">';
	echo '<div class="cp-ap-hub-back-to-dashboard-wrap">';
	if ( function_exists( 'mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link' ) ) {
		mankai_admin_portal_echo_mobile_hub_back_to_dashboard_link();
	}
	echo '</div>';
	echo '<p class="cp-cal-portal-shell-title-range" role="status" aria-live="polite">';
	echo '<span id="cp-cal-title" class="cp-cal-hero__range-text"></span>';
	echo '</p>';
	echo '<div class="cp-cal-portal-shell-combo cp-cal-portal-cal-controls cp-cal-portal-cal-controls--bar" role="toolbar" aria-label="' . esc_attr__( 'Calendar period', 'mankai-crm' ) . '">';
	echo '<button type="button" id="cp-cal-prev" class="cp-cal-combo-nav__btn cp-cal-combo-nav__btn--icon" aria-label="' . esc_attr__( 'Previous period', 'mankai-crm' ) . '"><span aria-hidden="true">&#8249;</span></button>';
	echo '<button type="button" id="cp-cal-today" class="cp-cal-combo-nav__btn cp-cal-combo-nav__btn--today">' . esc_html__( 'Today', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="cp-cal-next" class="cp-cal-combo-nav__btn cp-cal-combo-nav__btn--icon" aria-label="' . esc_attr__( 'Next period', 'mankai-crm' ) . '"><span aria-hidden="true">&#8250;</span></button>';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions">';
	echo '<div class="cp-project-view-shell-actions-row">';
	echo '<div class="cp-sv-entity-view-shell-actions cp-cal-portal-shell-side-actions">';
	echo '<div class="cp-cal-portal-shell-search cp-hub-expand-search">';
	echo '<button type="button" class="cp-hub-expand-search__toggle" aria-expanded="false" aria-label="' . esc_attr__( 'Search calendar', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-search" aria-hidden="true"></span>';
	echo '<span class="screen-reader-text">' . esc_html__( 'Search', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '<input type="search" id="cp-cal-search" class="cp-cal-hero__search-input cp-hub-expand-search__input" placeholder="' . esc_attr__( 'Search clients or events…', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Search clients or events', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-cal-shell-side-btn" id="cp-cal-btn-avail">';
	echo '<span class="cp-cal-shell-side-btn__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M12 8v4.4l2.8 1.6"/></svg></span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long">' . esc_html__( 'Edit availability', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short" aria-hidden="true">' . esc_html_x( 'Hours', 'button: edit the opening hours', 'mankai-crm' ) . '</span></button>';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-cal-shell-side-btn" id="cp-cal-fab-block">';
	echo '<span class="cp-cal-shell-side-btn__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" focusable="false"><rect x="4" y="6" width="16" height="14" rx="2" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M8 4v3M16 4v3M4 11h16M9 16h6"/></svg></span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--long">' . esc_html__( 'Block off time', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ap-context-command-bar__label cp-ap-context-command-bar__label--short" aria-hidden="true">' . esc_html__( 'Block', 'mankai-crm' ) . '</span></button>';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-cal-shell-side-btn cp-cal-shell-side-btn--primary" id="cp-cal-btn-print" title="' . esc_attr__( 'Download a PDF of this month', 'mankai-crm' ) . '">';
	echo '<span class="cp-cal-shell-side-btn__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" focusable="false"><path stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" d="M7 9V3.8A.8.8 0 0 1 7.8 3h8.4a.8.8 0 0 1 .8.8V9"/><path stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" d="M7 17H5.2A2.2 2.2 0 0 1 3 14.8v-3.6A2.2 2.2 0 0 1 5.2 9h13.6A2.2 2.2 0 0 1 21 11.2v3.6A2.2 2.2 0 0 1 18.8 17H17"/><rect x="7" y="13" width="10" height="8" rx="1" stroke="currentColor" stroke-width="1.75"/></svg></span>';
	echo '<span class="cp-ap-context-command-bar__label">' . esc_html_x( 'Print', 'button: print the calendar', 'mankai-crm' ) . '</span></button>';
	echo '</div>';
	echo '</div>';
	echo '</div>';

	echo '</div>';
	echo '</div>';
	echo '</div>';

	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	if ( $with_script && function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	echo '</div>';
}

/**
 * The Month, Day and List switch, with the view this visit opens on marked (the one last used, see
 * src/shell/list-memory.php; Month when nothing is remembered).
 *
 * @param string $view The view this visit opens on (mankai_cal_page_view()).
 * @return void
 */
function mankai_cal_echo_view_dock( $view ) {
	$views = array(
		'month' => __( 'Month', 'mankai-crm' ),
		'day'   => __( 'Day', 'mankai-crm' ),
		'list'  => __( 'List', 'mankai-crm' ),
	);
	echo '<div class="cp-cal-view-dock" role="group" aria-label="' . esc_attr__( 'Calendar view', 'mankai-crm' ) . '">';
	foreach ( $views as $key => $label ) {
		echo '<button type="button" class="cp-cal-view-btn' . ( $view === $key ? ' is-active' : '' ) . '" data-view="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
	}
	echo '</div>';
}

/**
 * The view a visit opens on: the one last used, or the Day view for a link to one day (src/shell/list-memory.php).
 *
 * @param array<string,mixed>|null $get The visit's address arguments; null for this request's own.
 * @return string month, day or list.
 */
function mankai_cal_page_view( $get = null ) {
	if ( null === $get ) {
		return function_exists( 'mankai_admin_portal_list_memory_calendar_current' ) ? mankai_admin_portal_list_memory_calendar_current() : 'month';
	}
	if ( ! function_exists( 'mankai_admin_portal_list_memory_calendar_view' ) ) {
		return 'month';
	}
	$saved = function_exists( 'mankai_admin_portal_list_memory_saved' ) ? (array) mankai_admin_portal_list_memory_saved() : array();
	return mankai_admin_portal_list_memory_calendar_view( $get, $saved['calendar'] ?? '' );
}

/**
 * The page's values: the nonce and addresses its script uses, the quick-add people and appointment types, the view.
 *
 * @param string $view The view this visit opens on (mankai_cal_page_view()).
 * @return array<string,mixed> See mankai_cal_page_script_data().
 */
function mankai_cal_page_context( $view ) {
	require_once __DIR__ . '/partials/quick-add-modal.php';
	require_once __DIR__ . '/partials/slot-choice-modal.php';
	require_once __DIR__ . '/partials/block-time-modal.php';
	require_once __DIR__ . '/calendar-page-script-data.php';

	// Path-only URL avoids mixed HTTP/HTTPS when siteurl is wrong or reverse-proxy SSL is mis-detected (fetch from /mkportal would otherwise block http://… admin-ajax).
	$ajax_url = admin_url( 'admin-ajax.php' );
	if ( function_exists( 'wp_make_link_relative' ) ) {
		$rel = wp_make_link_relative( $ajax_url );
		if ( is_string( $rel ) && '' !== $rel && '/' === $rel[0] ) {
			$ajax_url = $rel;
		}
	}
	$sessions_on = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	return array(
		'nonce'                   => wp_create_nonce( 'mankai_cal_nonce' ),
		'ajax_url'                => $ajax_url,
		'is_ph'                   => $sessions_on, // Historical photographer chrome: the Sessions module.
		'sessions_on'             => $sessions_on,
		'cal_sess_edit_tpl'       => function_exists( 'mankai_cal_entity_edit_url' ) ? mankai_cal_entity_edit_url( 'session', 88888888 ) : '',
		'cal_sess_view_tpl'       => function_exists( 'mankai_cal_session_view_url' ) ? mankai_cal_session_view_url( 88888888 ) : '',
		'cal_lead_edit_tpl'       => function_exists( 'mankai_cal_entity_edit_url' ) ? mankai_cal_entity_edit_url( 'lead', 88888888 ) : '',
		'gh_illust_url'           => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'golden-hour' ) : '',
		'gh_blue_url'             => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'blue-hour' ) : '',
		// The golden hour popup's "Open golden hour settings" link: the switches for sun times and address lookups.
		'cal_settings_url'        => mankai_cal_location_settings_url(),
		'quick_person_candidates' => function_exists( 'mankai_cal_collect_quick_person_candidates' ) ? mankai_cal_collect_quick_person_candidates() : array(),
		'appointment_types'       => ( ! $sessions_on && function_exists( 'mankai_portal_get_appointment_types' ) ) ? mankai_portal_get_appointment_types() : array(),
		'view'                    => (string) $view,
	);
}

/**
 * The page's markup inside the content area: the views' body, the view switch, the event pane, the availability
 * panel, the modals and the session layer. The page script draws into it (assets/js/cp-cal-page.js).
 *
 * @param array<string,mixed> $ctx The page's values (mankai_cal_page_context()).
 * @return void
 */
function mankai_cal_echo_page_markup( array $ctx ) {
	$sessions_on       = (bool) $ctx['sessions_on'];
	$is_ph             = (bool) $ctx['is_ph'];
	$appointment_types = (array) $ctx['appointment_types'];
	?>
	<div class="wrap cp-admin-wrap admin-page-layout cp-cal-wrap cp-portal-layout--builder cp-cal-wrap--portal-shell" id="cp-cal-app">
		<h1 class="screen-reader-text"><?php echo esc_html__( 'Calendar', 'mankai-crm' ); ?></h1>

		<div class="cp-cal-body" id="cp-cal-body"></div>

		<?php mankai_cal_echo_view_dock( (string) $ctx['view'] ); ?>

		<div id="cp-cal-print-root" class="cp-cal-print-root" aria-hidden="true"></div>

		<!-- Event Detail Panel -->
		<div class="cp-cal-panel cp-cal-panel--detail cp-shell-staff-overlay" id="cp-cal-detail-panel" style="display:none;" aria-hidden="true">
			<div class="cp-cal-panel__header cp-cal-panel__header--detail">
				<div class="cp-cal-detail-head">
					<h3 id="cp-cal-detail-title"></h3>
					<p class="cp-cal-detail-sub" id="cp-cal-detail-sub"><span id="cp-cal-detail-sub-line"></span></p>
				</div>
				<button type="button" class="cp-cal-panel__close" id="cp-cal-detail-close" aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-cal-panel__body cp-cal-panel__body--detail" id="cp-cal-detail-inner">
				<div class="cp-cal-detail__scroll" id="cp-cal-detail-scroll"></div>
				<div class="cp-cal-detail__footer" id="cp-cal-detail-footer"></div>
			</div>
		</div>

		<!-- Availability Panel (full-width sheet on small screens) -->
		<div class="cp-cal-panel cp-cal-panel--avail cp-cal-avail-panel cp-shell-staff-overlay" id="cp-cal-avail-panel" style="display:none;" aria-hidden="true"<?php echo mankai_portal_unsaved_guard_panel_attrs( '#cp-cal-avail-close, #cp-cal-avail-cancel', '', array( 'esc' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>
			<div class="cp-cal-panel__header cp-cal-avail-panel__header cp-shell-popup__header">
				<div class="cp-cal-avail-panel__headcopy">
					<h3 class="cp-shell-popup__title" id="cp-cal-avail-heading"><?php echo esc_html__( 'Weekly Availability', 'mankai-crm' ); ?></h3>
					<p class="cp-cal-avail-panel__sub"><?php echo esc_html__( 'Set your regular working hours for each day.', 'mankai-crm' ); ?></p>
				</div>
				<button type="button" class="cp-cal-panel__close" id="cp-cal-avail-close" aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-cal-panel__body cp-shell-popup__body" id="cp-cal-avail-body"></div>
			<div class="cp-cal-panel__footer cp-cal-avail-panel__footer cp-shell-popup__footer">
				<button type="button" class="crm-link-action" id="cp-cal-avail-cancel"><?php echo esc_html__( 'Cancel', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-cal-avail-save" data-cp-shortcut-save><?php echo esc_html__( 'Save availability', 'mankai-crm' ); ?></button>
			</div>
		</div>

		<?php mankai_portal_admin_calendar_echo_block_modal(); ?>

		<?php if ( $is_ph ) : ?>
		<div class="cp-cal-modal cp-cal-golden-hour-modal cp-shell-staff-overlay cp-shell-overlay" id="cp-cal-golden-hour-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="cp-cal-golden-hour-title" aria-hidden="true">
			<div class="cp-cal-modal__overlay"></div>
			<div class="cp-cal-modal__content cp-shell-popup cp-shell-popup--dialog">
				<div class="cp-cal-modal__header cp-shell-popup__header">
					<h3 class="cp-shell-popup__title" id="cp-cal-golden-hour-title"><?php echo esc_html__( 'Golden hour for this day', 'mankai-crm' ); ?></h3>
					<button type="button" class="cp-cal-modal__close cp-shell-popup__close" id="cp-cal-golden-hour-close" aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
				</div>
				<div class="cp-cal-modal__body cp-shell-popup__body" id="cp-cal-golden-hour-body">
					<p class="cp-cal-golden-hour__loading"><?php echo esc_html__( 'Loading…', 'mankai-crm' ); ?></p>
				</div>
			</div>
		</div>
		<?php endif; ?>

		<!-- Quick add session / lead -->
		<?php
		mankai_cal_render_quick_add_modal(
			array(
				'is_ph'             => $sessions_on,
				'appointment_types' => $appointment_types,
				'own_document'      => ! empty( $ctx['own_document'] ),
			)
		);
		mankai_cal_render_slot_choice_modal( $sessions_on );
		?>

		<?php mankai_cal_echo_notes_and_layer( $is_ph ); ?>

	</div>

	<?php
}

/**
 * The internal notes modal (team only, never emailed) and the layer stacked over the event pane for the
 * questionnaire, contract, retainer and balance.
 *
 * @param bool $is_ph The Sessions module is on (the words name a session, else an appointment).
 * @return void
 */
function mankai_cal_echo_notes_and_layer( $is_ph ) {
	?>
		<!-- Internal notes (session / lead) - does not email the client -->
		<div class="cp-cal-modal cp-shell-staff-overlay cp-shell-overlay" id="cp-cal-notes-modal" style="display:none;" aria-hidden="true"<?php echo mankai_portal_unsaved_guard_panel_attrs( '#cp-cal-notes-modal-close, #cp-cal-notes-modal-cancel', '#cp-cal-notes-modal .cp-cal-modal__overlay' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>
			<div class="cp-cal-modal__overlay"></div>
			<div class="cp-cal-modal__content cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-cal-notes-modal-title">
				<div class="cp-cal-modal__header cp-shell-popup__header">
					<h3 class="cp-shell-popup__title" id="cp-cal-notes-modal-title"><?php echo esc_html( $is_ph ? __( 'Session note', 'mankai-crm' ) : __( 'Appointment note', 'mankai-crm' ) ); ?></h3>
					<button type="button" class="cp-cal-modal__close cp-shell-popup__close" id="cp-cal-notes-modal-close" aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
				</div>
				<div class="cp-cal-modal__body cp-shell-popup__body">
					<div class="cp-cal-form-row">
						<label for="cp-cal-notes-modal-field"><?php echo esc_html__( 'Team-only (not sent to the client)', 'mankai-crm' ); ?></label>
						<textarea id="cp-cal-notes-modal-field" rows="8" autocomplete="off" placeholder="<?php echo esc_attr( $is_ph ? __( 'Shoot prep, parking, gear, family names…', 'mankai-crm' ) : __( 'Agenda, access, parking, follow-ups…', 'mankai-crm' ) ); ?>"></textarea>
					</div>
				</div>
				<div class="cp-cal-modal__footer cp-cal-modal__footer--dual cp-shell-popup__footer">
					<button type="button" class="crm-btn crm-btn--secondary" id="cp-cal-notes-modal-cancel"><?php echo esc_html__( 'Cancel', 'mankai-crm' ); ?></button>
					<button type="button" class="crm-btn crm-btn--success" id="cp-cal-notes-modal-save" data-cp-shortcut-save><?php echo esc_html__( 'Save', 'mankai-crm' ); ?></button>
				</div>
			</div>
		</div>

		<!-- Stacked layer over session detail (photographer): questionnaire, contract, retainer, balance -->
		<div class="cp-cal-layer cp-shell-staff-overlay" id="cp-cal-layer" aria-hidden="true">
			<div class="cp-cal-layer__backdrop" id="cp-cal-layer-backdrop" aria-hidden="true"></div>
			<div class="cp-cal-layer__panel" id="cp-cal-layer-panel" role="dialog" aria-modal="true" aria-labelledby="cp-cal-layer-title">
				<div class="cp-cal-layer__header">
					<button type="button" class="cp-cal-layer__close" id="cp-cal-layer-close" aria-label="<?php echo esc_attr__( 'Back', 'mankai-crm' ); ?>"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="15 18 9 12 15 6"/></svg></button>
					<div class="cp-cal-layer__head-main">
						<h4 class="cp-cal-layer__title" id="cp-cal-layer-title"></h4>
						<p class="cp-cal-layer__subtitle" id="cp-cal-layer-subtitle" hidden></p>
					</div>
				</div>
				<div class="cp-cal-layer__body cp-cal-layer__scroll" id="cp-cal-layer-body"></div>
			</div>
		</div>
	<?php
}
