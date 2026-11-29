<?php
/**
 * The lead profile's sections: what mankai_portal_admin_render_lead_detail() (leads-page.php) prints, in order.
 * The side panel's form templates start and end at a PHP tag of the page, so their markup and the whitespace
 * between the tags are exactly the page's: keep their first and last lines as they are.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the empty state for an ID that is not a lead: it may have been removed, or the link is out of date.
 *
 * @param string $back_url The leads list URL.
 */
function mankai_portal_admin_render_lead_detail_not_found( $back_url ) {
	echo '<div class="wrap admin-page-layout">';
	echo '<div class="crm-empty crm-empty--ap-list" role="alert">';
	echo '<span class="dashicons dashicons-search crm-empty__icon-dash" aria-hidden="true"></span>';
	echo '<p class="crm-empty__title">' . esc_html__( 'We couldn’t find that lead', 'mankai-crm' ) . '</p>';
	echo '<p class="crm-empty__text">' . esc_html__( 'It may have been removed or the link is out of date. Go back to the list and open the lead again.', 'mankai-crm' ) . '</p>';
	echo '<a href="' . esc_url( $back_url ) . '" class="crm-btn crm-btn--secondary crm-empty__cta">' . esc_html__( '← Back to Leads', 'mankai-crm' ) . '</a>';
	echo '</div></div>';
}

/**
 * Prints the notices an appointment save leaves on the URL: saved (and the client notified), or its error.
 */
function mankai_portal_admin_render_lead_detail_notices() {
	if ( ! empty( $_GET['cp_appt_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
		$saved_msg = __( 'Appointment saved.', 'mankai-crm' );
		if ( ! empty( $_GET['cp_appt_notify'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
			$saved_msg .= ' ' . __( 'The client was notified by email.', 'mankai-crm' );
		}
		echo '<div class="notice notice-success is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--success" role="status"><p>' . esc_html( $saved_msg ) . '</p></div>';
	}
	if ( ! empty( $_GET['cp_appt_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
		echo '<div class="notice notice-error is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--error" role="alert"><p>' . esc_html( mankai_portal_appointment_error_text( urldecode( sanitize_text_field( wp_unslash( $_GET['cp_appt_err'] ) ) ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
	}
}

/**
 * Prints the overview card: avatar, name and status, email, phone and submitted date, where the lead came from,
 * its internal notes and the contact row.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead.
 * @param array<string, mixed> $view    The profile data (mankai_portal_admin_lead_detail_view()).
 */
function mankai_portal_admin_render_lead_detail_overview( int $lead_id, array $lead, array $view ) {
	$facts              = mankai_portal_admin_lead_detail_overview_facts( $lead_id, $lead, $view['answers'], $view['form_id'] );
	$source_display     = $facts['source_display'];
	$lead_phone_raw     = $facts['lead_phone_raw'];
	$lead_submitted_fmt = $facts['lead_submitted_fmt'];
	$lead_uid           = $view['lead_uid'];
	$title_name         = $view['title_name'];
	$status             = $view['status'];
	$lead_status_label  = $view['lead_status_label'];
	$lead_email_raw     = $view['lead_email_raw'];
	$notes_raw          = $view['notes_raw'];

	echo '<div class="crm-card cp-up-user-card"><div class="crm-card__body cp-lead-profile__overview-body">';
	echo '<div class="cp-up-user-card__top">';
	echo '<div class="cp-up-user-avatar-wrap">';
	if ( $lead_uid > 0 && function_exists( 'mankai_ui_person_avatar' ) ) {
		echo mankai_ui_person_avatar( $lead_uid, $title_name, 'xl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html().
	} elseif ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
		echo mankai_ui_person_avatar_html( $title_name, $title_name . ( $lead_email_raw ? '#' . $lead_email_raw : '' ), 'xl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html().
	}
	echo '</div>';
	echo '<div class="cp-up-user-card__main">';
	echo '<div class="cp-up-profile__name-row">';
	echo '<h1 class="crm-page-head__title">' . esc_html( $title_name ) . '</h1>';
	$lead_status_colors = array(
		'new'       => '#0f172a',
		'contacted' => '#1d4ed8',
		'qualified' => '#a16207',
		'quoted'    => '#0f172a',
		'converted' => '#16a34a',
		'archived'  => '#64748b',
	);
	$lead_status_color  = $lead_status_colors[ $status ] ?? '#0f172a';
	echo '<span class="cp-up-story__status cp-lead-profile__status-pill" style="background:' . esc_attr( $lead_status_color ) . ';">' . esc_html( $lead_status_label ) . '</span>';
	echo '</div>';
	echo '<p class="cp-up-user-meta-line">';
	if ( $lead_email_raw ) {
		echo '<a href="mailto:' . esc_attr( $lead_email_raw ) . '">' . esc_html( $lead_email_raw ) . '</a>';
		echo '<span class="cp-up-user-meta-sep" aria-hidden="true">|</span>';
	}
	if ( '' !== $lead_phone_raw ) {
		$phone_disp = function_exists( 'mankai_portal_admin_format_phone_for_display' )
			? mankai_portal_admin_format_phone_for_display( $lead_phone_raw )
			: $lead_phone_raw;
		echo '<span>' . esc_html( $phone_disp ) . '</span>';
		echo '<span class="cp-up-user-meta-sep" aria-hidden="true">|</span>';
	}
	echo '<span>' . esc_html__( 'Submitted:', 'mankai-crm' ) . ' ' . esc_html( $lead_submitted_fmt ) . '</span>';
	echo '</p>';
	echo '</div>';
	echo '<div class="cp-up-user-snap" aria-label="' . esc_attr__( 'Lead summary', 'mankai-crm' ) . '">';
	echo '<div class="cp-up-user-snap__row">';
	echo '<span class="cp-up-user-snap__label">' . esc_html__( 'Source', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-up-user-snap__val">' . esc_html( $source_display ) . '</span>';
	echo '</div>';
	echo '</div>';
	echo '</div>';
	$notes_trim = trim( $notes_raw );
	echo '<div class="cp-up-user-notes-row' . ( '' === $notes_trim ? ' cp-up-user-notes-row--empty' : '' ) . '">';
	echo '<span class="cp-up-user-notes-label">' . esc_html__( 'Internal notes', 'mankai-crm' ) . '</span>';
	echo '<div class="cp-up-user-notes-text">';
	if ( '' !== $notes_trim ) {
		echo nl2br( esc_html( $notes_raw ) );
	} else {
		echo '<span class="cp-up-user-notes-empty">' . esc_html__( 'None yet.', 'mankai-crm' ) . '</span>';
	}
	echo '</div>';
	echo '</div>';
	if ( function_exists( 'mankai_crm_ux_render_contact_row' ) ) {
		mankai_crm_ux_render_contact_row( $lead_email_raw, $lead_uid, $title_name );
	}
	echo '</div></div>';
}

/**
 * Prints the Contact form card with the lead's answers, when any answer has something to show.
 *
 * @param array<string, mixed> $answers Form answers (field ID => value).
 * @param int                  $form_id Intake form post ID (0 when none).
 */
function mankai_portal_admin_render_lead_detail_answers( array $answers, int $form_id ) {
	$rows = mankai_portal_admin_lead_detail_answer_rows( $answers, $form_id );

	if ( ! empty( $rows ) ) {
		echo '<div class="crm-card cp-lead-contact-form">';
		echo '<div class="crm-card__header">';
		echo '<h3 class="crm-card__title">' . esc_html__( 'Contact form', 'mankai-crm' ) . '</h3>';
		echo '<p class="cp-lead-contact-form__hint">' . esc_html__( 'What they submitted on your intake form.', 'mankai-crm' ) . '</p>';
		echo '</div>';
		echo '<div class="crm-card__body">';
		echo '<dl class="cp-lead-cf">';
		foreach ( $rows as $row ) {
			echo '<div class="cp-lead-cf__row">';
			echo '<dt class="cp-lead-cf__label">' . esc_html( $row['label'] ) . '</dt>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- file tiles and formatters return escaped HTML.
			echo '<dd class="cp-lead-cf__val">' . ( isset( $row['html'] ) ? $row['html'] : esc_html( $row['value'] ) ) . '</dd>';
			echo '</div>';
		}
		echo '</dl>';
		echo '</div></div>';
	}
}

/**
 * Prints the classic profile's slide-in side panel: its root (the page script fills it), the form templates it
 * opens and the script that runs it.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $view    The profile data (mankai_portal_admin_lead_detail_view()).
 */
function mankai_portal_admin_render_lead_detail_side_panel( int $lead_id, array $view ) {
	echo '<div class="cp-lead-profile__panel-root">';
	echo '<div class="cp-sv-side-panel-backdrop" id="cp-lead-side-panel-backdrop" aria-hidden="true"></div>';
	echo '<aside class="cp-sv-side-panel" id="cp-lead-side-panel" aria-hidden="true" aria-labelledby="cp-lead-side-panel-title">';
	echo '<div class="cp-sv-side-panel__header">';
	echo '<h2 class="cp-sv-side-panel__title" id="cp-lead-side-panel-title"></h2>';
	echo '<button type="button" class="cp-sv-side-panel__close" id="cp-lead-side-panel-close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</div>';
	echo '<div class="cp-sv-side-panel__body" id="cp-lead-side-panel-body"></div>';
	echo '</aside>';
	echo '</div>';
	mankai_portal_admin_render_lead_detail_panel_templates( $lead_id, $view );

	mankai_portal_print_script_file(
		'mankai-lead-profile',
		'assets/js/lead-profile.js',
		array(
			'mankaiLeadProfile' => array(
				'i18n' => array(
					'statusTitle'      => __( 'Update status', 'mankai-crm' ),
					'notesTitle'       => __( 'Internal notes', 'mankai-crm' ),
					'composeTitle'     => __( 'Compose email', 'mankai-crm' ),
					'emailTitle'       => __( 'Email this person', 'mankai-crm' ),
					'appointmentTitle' => __( 'Create appointment', 'mankai-crm' ),
				),
			),
		)
	);
}

/**
 * Prints the side panel's form templates: status, internal notes and, for a lead with no account and a valid
 * email, the appointment form. The markup and the whitespace around it are the page's, byte for byte.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $view    The profile data (mankai_portal_admin_lead_detail_view()).
 */
function mankai_portal_admin_render_lead_detail_panel_templates( int $lead_id, array $view ) {
	$lead_self_url       = $view['lead_self_url'];
	$status              = $view['status'];
	$notes_raw           = $view['notes_raw'];
	$lead_has_no_account = $view['lead_has_no_account'];
	$lead_email_raw      = $view['lead_email_raw'];
	$appt_date_pref      = $view['appt_date_pref'];
	$appt_time_pref      = $view['appt_time_pref'];
	$appt_dur_pref       = $view['appt_dur_pref'];
	?>

	<template id="cp-lead-status-form-template">
		<form method="post" action="<?php echo esc_url( $lead_self_url ); ?>" class="cp-lead-status-panel-form">
			<?php wp_nonce_field( 'mankai_lead_status', '_wpnonce' ); ?>
			<input type="hidden" name="cp_lead_id" value="<?php echo esc_attr( (string) $lead_id ); ?>" />
			<input type="hidden" name="cp_lead_status_update" value="1" />
			<p class="cp-ep-panel-lede"><?php esc_html_e( 'Choose the stage that matches where this lead is now.', 'mankai-crm' ); ?></p>
			<div class="cp-ep-field">
				<label class="cp-ep-field__label" for="cp-lead-status-select"><?php esc_html_e( 'Status', 'mankai-crm' ); ?></label>
				<select name="cp_new_status" id="cp-lead-status-select" class="cp-ep-input">
					<?php foreach ( mankai_fb_lead_status_labels() as $sk => $sl ) : ?>
					<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $status, $sk ); ?>><?php echo esc_html( $sl ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<p class="cp-lead-form-actions">
				<button type="submit" class="crm-btn crm-btn--success"><?php esc_html_e( 'Save status', 'mankai-crm' ); ?></button>
			</p>
		</form>
	</template>

	<template id="cp-lead-notes-form-template">
		<form method="post" action="<?php echo esc_url( $lead_self_url ); ?>" class="cp-lead-notes-panel-form">
			<?php wp_nonce_field( 'mankai_lead_notes', '_wpnonce' ); ?>
			<input type="hidden" name="cp_lead_id" value="<?php echo esc_attr( (string) $lead_id ); ?>" />
			<div class="crm-field">
				<label class="crm-field__label" for="cp-lead-notes-ta"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
				<textarea id="cp-lead-notes-ta" name="mankai_lead_notes" rows="10" placeholder="<?php echo esc_attr__( 'Internal notes about this lead…', 'mankai-crm' ); ?>"><?php echo esc_textarea( $notes_raw ); ?></textarea>
			</div>
			<p class="cp-lead-form-actions">
				<button type="submit" name="cp_lead_save_notes" value="1" class="crm-btn crm-btn--success"><?php esc_html_e( 'Save notes', 'mankai-crm' ); ?></button>
			</p>
		</form>
	</template>

	<?php if ( $lead_has_no_account && is_email( $lead_email_raw ) ) : ?>
	<template id="cp-lead-appt-form-template">
		<form method="post" action="<?php echo esc_url( $lead_self_url ); ?>" class="cp-lead-appt-panel-form">
			<?php wp_nonce_field( 'mankai_lead_appointment_save', '_wpnonce' ); ?>
			<input type="hidden" name="mankai_lead_appointment_save" value="1" />
			<input type="hidden" name="cp_lead_id" value="<?php echo esc_attr( (string) $lead_id ); ?>" />
			<input type="hidden" name="cp_appointment_return" value="lead_detail" />
			<div class="crm-field">
				<label class="crm-field__label" for="cp-lead-appt-email"><?php esc_html_e( 'Client email', 'mankai-crm' ); ?></label>
				<input type="email" id="cp-lead-appt-email" name="client_email" value="<?php echo esc_attr( $lead_email_raw ); ?>" required autocomplete="email" readonly />
				<p class="cp-lead-field-hint"><?php esc_html_e( 'Saving creates or links a client account and sends this appointment by email (same as the full appointment editor).', 'mankai-crm' ); ?></p>
			</div>
			<div class="cp-lead-appt-grid">
				<div class="crm-field">
					<label class="crm-field__label" for="cp-lead-appt-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label>
					<input type="date" id="cp-lead-appt-date" name="appointment_date" value="<?php echo esc_attr( $appt_date_pref ); ?>" required />
				</div>
				<div class="crm-field">
					<label class="crm-field__label" for="cp-lead-appt-time"><?php esc_html_e( 'Start time', 'mankai-crm' ); ?></label>
					<input type="time" id="cp-lead-appt-time" name="appointment_time" value="<?php echo esc_attr( $appt_time_pref ); ?>" />
				</div>
			</div>
			<div class="crm-field">
				<label class="crm-field__label" for="cp-lead-appt-duration"><?php esc_html_e( 'Duration (minutes)', 'mankai-crm' ); ?></label>
				<input type="number" id="cp-lead-appt-duration" name="appointment_duration" value="<?php echo esc_attr( (string) $appt_dur_pref ); ?>" min="15" max="1440" step="5" inputmode="numeric" />
			</div>
			<div class="crm-field">
				<label class="crm-field__label" for="cp-lead-appt-notes"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></label>
				<textarea id="cp-lead-appt-notes" name="cp_appointment_notes" rows="4" placeholder="<?php echo esc_attr__( 'Optional - visible on the calendar detail panel', 'mankai-crm' ); ?>"><?php echo esc_textarea( $notes_raw ); ?></textarea>
			</div>
			<p class="cp-lead-form-actions">
				<button type="submit" class="crm-btn crm-btn--success"><?php esc_html_e( 'Save appointment', 'mankai-crm' ); ?></button>
			</p>
		</form>
	</template>
	<?php endif; ?>

	<?php
}
