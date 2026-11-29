<?php
/**
 * Session update form (photographer mode) - same pipeline as project updates (activity log: manual_update).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the admin form for adding an update to a session.
 *
 * @param int   $selected_session_id Selected session post ID.
 * @param array $args                Optional. The embed flag renders the compact form.
 * @return string Form markup, or a not-found notice when the session is invalid.
 */
function mankai_portal_render_admin_session_update_native_form( $selected_session_id = 0, $args = array() ) {
	$args                = wp_parse_args( (array) $args, array( 'embed' => false ) );
	$embed               = ! empty( $args['embed'] );
	$selected_session_id = absint( $selected_session_id );
	if ( ! $selected_session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $selected_session_id ) ) {
		return '<div class="crm-empty crm-empty--ap-list" role="alert">'
			. '<p class="crm-empty__title">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>'
			. '<p class="crm-empty__text">' . esc_html__( 'Check the link or pick another session.', 'mankai-crm' ) . '</p>'
			. '</div>';
	}

	$status_options = function_exists( 'mankai_get_session_status_options' )
		? mankai_get_session_status_options()
		: array(
			'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
			'booked'          => __( 'Booked', 'mankai-crm' ),
			'shoot_completed' => __( 'Shoot completed', 'mankai-crm' ),
			'delivered'       => __( 'Delivered', 'mankai-crm' ),
			'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
			'no_show'         => __( 'No-show', 'mankai-crm' ),
		);

	$summary_session_title = (string) get_the_title( $selected_session_id );
	if ( '' === trim( $summary_session_title ) ) {
		$summary_session_title = sprintf( /* translators: %d: session ID */ __( 'Session #%d', 'mankai-crm' ), $selected_session_id );
	}
	$summary_client_id    = (int) get_post_meta( $selected_session_id, 'mankai_client_user_id', true );
	$summary_client       = $summary_client_id ? get_user_by( 'id', $summary_client_id ) : null;
	$summary_client_label = $summary_client ? (string) $summary_client->display_name : ( $summary_client_id ? sprintf( /* translators: %d: user ID */ __( 'User #%d', 'mankai-crm' ), $summary_client_id ) : __( '-', 'mankai-crm' ) );
	$summary_status_key   = sanitize_key( (string) get_post_meta( $selected_session_id, 'mankai_session_status', true ) ) ? sanitize_key( (string) get_post_meta( $selected_session_id, 'mankai_session_status', true ) ) : 'booked';
	$summary_status_label = mankai_get_session_status_label( $summary_status_key );
	$summary_status_slug  = preg_replace( '/[^a-z0-9_\-]/', '', $summary_status_key );
	if ( '' === $summary_status_slug ) {
		$summary_status_slug = 'booked';
	}

	if ( $embed ) {
		ob_start();
		?>
	<div class="cp-pu-native-form cp-pu-native-form--embed">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-pu-native-form__form cp-ep-panel-stack">
		<?php wp_nonce_field( 'mankai_portal_admin_add_session_update_native', 'cp_portal_admin_session_update_native_nonce' ); ?>
		<input type="hidden" name="action" value="mankai_portal_admin_add_session_update_native" />
		<input type="hidden" name="session_id" value="<?php echo esc_attr( (string) $selected_session_id ); ?>" />

		<p class="cp-ep-panel-lede"><?php esc_html_e( 'Share a progress note your client can see in their portal.', 'mankai-crm' ); ?></p>

		<div class="cp-ep-field cp-ep-field--split">
			<div class="cp-ep-field--split__cell cp-ep-field--date">
				<label class="cp-ep-field__label" for="cp-admin-native-session-update-date"><?php esc_html_e( 'Update date', 'mankai-crm' ); ?></label>
				<span class="cp-pu-ios-shell cp-pu-ios-shell--date cp-ep-field__control">
					<input id="cp-admin-native-session-update-date" class="cp-ep-input" type="date" name="update_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" title="<?php echo esc_attr__( 'Date shown on the client update', 'mankai-crm' ); ?>" />
				</span>
			</div>
			<div class="cp-ep-field--split__cell">
				<label class="cp-ep-field__label" for="cp-admin-native-session-update-title"><?php esc_html_e( 'Title', 'mankai-crm' ); ?></label>
				<input id="cp-admin-native-session-update-title" class="cp-ep-input" type="text" name="update_title" placeholder="<?php echo esc_attr__( 'e.g. Editing in progress', 'mankai-crm' ); ?>" />
			</div>
		</div>
		<div class="cp-ep-field">
			<label class="cp-ep-field__label" for="cp-admin-native-session-update-message"><?php esc_html_e( 'Message', 'mankai-crm' ); ?></label>
			<textarea id="cp-admin-native-session-update-message" class="cp-ep-input cp-ep-textarea" rows="4" name="update_message" placeholder="<?php echo esc_attr__( 'What should your client know? Include next steps or highlights.', 'mankai-crm' ); ?>"></textarea>
		</div>
		<div class="cp-ep-field cp-ep-field--split">
			<div class="cp-ep-field--split__cell">
				<label class="cp-ep-field__label" for="cp-admin-native-session-update-progress"><?php esc_html_e( 'Progress %', 'mankai-crm' ); ?></label>
				<input id="cp-admin-native-session-update-progress" class="cp-ep-input" type="number" min="0" max="100" step="1" name="update_progress" placeholder="<?php echo esc_attr__( '0-100', 'mankai-crm' ); ?>" inputmode="numeric" />
			</div>
			<div class="cp-ep-field--split__cell">
				<label class="cp-ep-field__label" for="cp-admin-native-session-update-status"><?php esc_html_e( 'Status change', 'mankai-crm' ); ?></label>
				<select id="cp-admin-native-session-update-status" class="cp-ep-input" name="session_status_change">
					<option value=""><?php esc_html_e( 'No change', 'mankai-crm' ); ?></option>
					<?php foreach ( $status_options as $status_value => $status_label ) : ?>
						<option value="<?php echo esc_attr( (string) $status_value ); ?>"><?php echo esc_html( (string) $status_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php
		if ( function_exists( 'mankai_portal_render_journey_waive_fieldset' ) ) {
			echo mankai_portal_render_journey_waive_fieldset( $selected_session_id, 'session' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_portal_render_journey_waive_fieldset() escapes every value it puts in.
		}
		?>
		<div class="cp-pu-form-actions cp-ep-panel-footer">
			<button type="submit" class="crm-btn crm-btn--primary"><?php esc_html_e( 'Add Update', 'mankai-crm' ); ?></button>
		</div>
	</form>
	</div>
		<?php
		return (string) ob_get_clean();
	}

	ob_start();
	?>
	<div class="cp-pu-native-form">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-pu-native-form__form">
		<?php wp_nonce_field( 'mankai_portal_admin_add_session_update_native', 'cp_portal_admin_session_update_native_nonce' ); ?>
		<input type="hidden" name="action" value="mankai_portal_admin_add_session_update_native" />
		<input type="hidden" name="session_id" value="<?php echo esc_attr( (string) $selected_session_id ); ?>" />

		<div class="cp-pu-summary-card">
			<h2 class="cp-pu-summary-card__title"><?php echo esc_html__( 'Session summary', 'mankai-crm' ); ?></h2>
			<div class="cp-pu-summary-card__grid">
				<div class="cp-pu-stat">
					<span class="cp-pu-stat__label"><?php echo esc_html__( 'ID', 'mankai-crm' ); ?></span>
					<span class="cp-pu-stat__value"><?php echo esc_html( (string) $selected_session_id ); ?></span>
				</div>
				<div class="cp-pu-stat">
					<span class="cp-pu-stat__label"><?php echo esc_html__( 'Session', 'mankai-crm' ); ?></span>
					<span class="cp-pu-stat__value"><?php echo esc_html( $summary_session_title ); ?></span>
				</div>
				<div class="cp-pu-stat">
					<span class="cp-pu-stat__label"><?php echo esc_html__( 'Client', 'mankai-crm' ); ?></span>
					<span class="cp-pu-stat__value"><?php echo esc_html( $summary_client_label ); ?></span>
				</div>
				<div class="cp-pu-stat">
					<span class="cp-pu-stat__label"><?php echo esc_html__( 'Status', 'mankai-crm' ); ?></span>
					<span class="cp-pu-stat__value"><span class="cp-admin-status cp-admin-status--<?php echo esc_attr( $summary_status_slug ); ?>"><?php echo esc_html( (string) $summary_status_label ); ?></span></span>
				</div>
			</div>
		</div>

		<div class="cp-pu-fields-card">
		<h3 class="cp-pu-card-heading"><?php echo esc_html__( 'Update details', 'mankai-crm' ); ?></h3>
		<table class="form-table cp-admin-form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cp-admin-native-session-update-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label></th>
				<td><span class="cp-pu-ios-shell cp-pu-ios-shell--date"><input id="cp-admin-native-session-update-date" type="date" name="update_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" placeholder="<?php echo esc_attr__( 'yyyy-mm-dd', 'mankai-crm' ); ?>" /></span></td>
			</tr>
			<tr>
				<th scope="row"><label for="cp-admin-native-session-update-title"><?php esc_html_e( 'Title', 'mankai-crm' ); ?></label></th>
				<td><input id="cp-admin-native-session-update-title" type="text" class="regular-text" name="update_title" placeholder="<?php echo esc_attr__( 'Session update', 'mankai-crm' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="cp-admin-native-session-update-message"><?php esc_html_e( 'Message', 'mankai-crm' ); ?></label></th>
				<td><textarea id="cp-admin-native-session-update-message" class="large-text" rows="6" name="update_message"></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="cp-admin-native-session-update-progress"><?php esc_html_e( 'Progress', 'mankai-crm' ); ?></label></th>
				<td><input id="cp-admin-native-session-update-progress" type="number" min="0" max="100" step="1" name="update_progress" placeholder="<?php echo esc_attr__( 'Optional', 'mankai-crm' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="cp-admin-native-session-update-status"><?php esc_html_e( 'Status change', 'mankai-crm' ); ?></label></th>
				<td>
					<select id="cp-admin-native-session-update-status" name="session_status_change">
						<option value=""><?php esc_html_e( 'No change', 'mankai-crm' ); ?></option>
						<?php foreach ( $status_options as $status_value => $status_label ) : ?>
							<option value="<?php echo esc_attr( (string) $status_value ); ?>"><?php echo esc_html( (string) $status_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description cp-pu-fields-card__hint"><?php esc_html_e( 'Optional. Leave as "No change" to keep the current session status.', 'mankai-crm' ); ?></p>
				</td>
			</tr>
		</table>
		<div class="cp-pu-form-actions">
			<button type="submit" class="crm-btn crm-btn--primary"><?php esc_html_e( 'Add Update', 'mankai-crm' ); ?></button>
		</div>
		</div>
	</form>
	</div>
	<?php

	return (string) ob_get_clean();
}

/**
 * Admin-post handler for session updates.
 */
function mankai_portal_handle_admin_add_session_update_native() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}

	check_admin_referer( 'mankai_portal_admin_add_session_update_native', 'cp_portal_admin_session_update_native_nonce' );

	$session_id = absint( (string) wp_unslash( $_POST['session_id'] ?? '0' ) );
	if ( ! $session_id || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		mankai_portal_redirect_after_session_update( 0, 'session_update_error_invalid_session' );
	}

	$data = array(
		'date'     => sanitize_text_field( (string) wp_unslash( $_POST['update_date'] ?? '' ) ),
		'title'    => sanitize_text_field( (string) wp_unslash( $_POST['update_title'] ?? '' ) ),
		'message'  => wp_kses_post( wp_unslash( $_POST['update_message'] ?? '' ) ), // Rich text, stored through wp_kses_post() by mankai_portal_append_project_update_row().
		'progress' => sanitize_text_field( (string) wp_unslash( $_POST['update_progress'] ?? '' ) ),
	);

	$has_update_payload = ( '' !== trim( (string) $data['title'] ) ) || ( '' !== trim( wp_strip_all_tags( (string) $data['message'] ) ) ) || ( '' !== trim( (string) $data['progress'] ) );

	$session_meta_updated = false;

	$status_change = sanitize_key( (string) wp_unslash( $_POST['session_status_change'] ?? '' ) );
	$status_change = function_exists( 'mankai_portal_normalize_session_status_slug' )
		? mankai_portal_normalize_session_status_slug( $status_change )
		: $status_change;
	$current_raw   = (string) get_post_meta( $session_id, 'mankai_session_status', true );
	$current_cmp   = mankai_portal_normalize_session_status_slug( $current_raw );
	if ( '' === $current_cmp ) {
		$current_cmp = 'booked';
	}
	if ( '' !== $status_change
		&& mankai_portal_validate_session_status_transition( mankai_portal_normalize_session_status_slug( $current_raw ), $status_change )
		&& $status_change !== $current_cmp
	) {
		update_post_meta( $session_id, 'mankai_session_status', $status_change );
		$session_meta_updated = true;
		do_action( 'mankai_portal_session_status_changed', $session_id, $status_change );
	}

	if ( function_exists( 'mankai_portal_journey_save_waived_from_post' ) && mankai_portal_journey_save_waived_from_post( $session_id ) ) {
		$session_meta_updated = true;
	}

	$update_added = false;
	$update_error = '';
	if ( $has_update_payload ) {
		$result = mankai_portal_append_project_update_row(
			$session_id,
			$data,
			array(
				'source'  => 'admin-native-session-form',
				'user_id' => get_current_user_id(),
			)
		);

		if ( ! empty( $result['ok'] ) ) {
			$update_added = true;
		} else {
			$update_error = (string) ( $result['error'] ?? '' );
		}
	}

	if ( '' !== $update_error ) {
		$notice_key = ( 'empty_update' === $update_error ) ? 'session_update_error_empty' : 'session_update_error_invalid_session';
	} elseif ( $update_added ) {
		$notice_key = 'session_update_added';
	} elseif ( $session_meta_updated ) {
		$notice_key = 'session_meta_updated';
	} else {
		$notice_key = 'session_update_error_empty';
	}

	mankai_portal_redirect_after_session_update( $session_id, $notice_key );
}

/**
 * Redirects to the sessions list with a notice after a session update.
 *
 * @param int    $session_id Session ID (may be 0 on hard failure).
 * @param string $notice_key Notice key.
 */
function mankai_portal_redirect_after_session_update( $session_id, $notice_key ) {
	$session_id  = absint( $session_id );
	$notice_key  = sanitize_key( (string) $notice_key );
	$query_extra = array( 'cp_native_notice' => $notice_key );
	if ( $session_id > 0 ) {
		$query_extra['cp_session_post_update'] = $session_id;
	}

	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		wp_safe_redirect( mankai_admin_portal_url( 'sessions', $query_extra ) );
		exit;
	}

	wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'mankai-crm-menu-sessions' ), $query_extra ), admin_url( 'admin.php' ) ) );
	exit;
}
