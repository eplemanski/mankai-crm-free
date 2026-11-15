<?php
/**
 * AJAX: load compact entity panels (session quick actions) and inline notes save.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_portal_entity_panel_html', 'mankai_portal_ajax_entity_panel_html' );
add_action( 'wp_ajax_mankai_portal_save_internal_notes', 'mankai_portal_ajax_save_internal_notes' );
add_action( 'wp_ajax_mankai_portal_attach_session_questionnaire', 'mankai_portal_ajax_attach_session_questionnaire' );

/**
 * Admin URL to return to after saving an expense from the session slide panel.
 *
 * @param string $entity_type 'session'.
 * @param int    $entity_id   Post ID.
 * @return string
 */
function mankai_portal_entity_panel_expense_return_url( $entity_type, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( $entity_id <= 0 ) {
		return '';
	}
	$entity_type = sanitize_key( (string) $entity_type );
	if ( 'session' === $entity_type ) {
		$ctx = function_exists( 'mankai_portal_sessions_list_context_query' ) ? mankai_portal_sessions_list_context_query() : array();
		if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
			return mankai_admin_portal_url( 'sessions', array_merge( $ctx, array( 'cp_session_id' => $entity_id ) ) );
		}
		return add_query_arg(
			array_merge(
				$ctx,
				array(
					'page'          => 'cp-ledger-portal-sessions',
					'cp_session_id' => $entity_id,
				)
			),
			admin_url( 'admin.php' )
		);
	}
	return '';
}

/**
 * Expense form markup for entity slide panel (session).
 *
 * @param string $entity_type 'session'.
 * @param int    $entity_id   Post ID.
 */
function mankai_portal_entity_panel_render_expense_form( $entity_type, $entity_id ) {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) || ! function_exists( 'mankai_portal_admin_expenses_render_form' ) || ! function_exists( 'mankai_portal_admin_expenses_query_invoice_accounts' ) ) {
		return;
	}
	$entity_id = absint( $entity_id );
	if ( $entity_id <= 0 ) {
		return;
	}

	$account_posts   = mankai_portal_admin_expenses_query_invoice_accounts( -1, array( 'fields' => 'all' ) );
	$account_choices = function_exists( 'mankai_portal_admin_expenses_account_choice_labels_from_posts' )
		? mankai_portal_admin_expenses_account_choice_labels_from_posts( $account_posts )
		: array();

	$return_url = mankai_portal_entity_panel_expense_return_url( $entity_type, $entity_id );
	if ( ! $return_url ) {
		return;
	}

	mankai_portal_admin_expenses_render_form(
		0,
		$entity_id,
		$return_url,
		$account_choices,
		array(
			'layout'        => 'entity_panel',
			'return_url'    => $return_url,
			'account_posts' => $account_posts,
			'entity_type'   => $entity_type,
			'entity_id'     => $entity_id,
		)
	);
}

/**
 * Print the attach panel's script file with its data. The panel is HTML fetched into the page, so the
 * workspace runs the script each time the panel opens; it prints inline, so it runs at that moment (an
 * external file loads late: a panel reopened meanwhile would get the script twice and attach twice).
 *
 * @param string $rid Element id of the panel's root.
 * @return void
 */
function mankai_portal_print_session_questionnaire_attach_script( $rid ) {
	mankai_portal_print_script_file_inline(
		'cp-session-questionnaire-attach',
		'assets/js/session-questionnaire-attach.js',
		array(
			'cpSessionQAttach' => array(
				'rootId'       => $rid,
				'pick'         => __( 'Please choose a questionnaire.', 'mankai-crm' ),
				'attachFailed' => __( 'Could not attach.', 'mankai-crm' ),
				'network'      => __( 'Network error.', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Slide-over UI: attach a session-type questionnaire to a session.
 *
 * @param int $session_id Session post ID.
 */
function mankai_portal_render_session_questionnaire_attach_panel( int $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		echo '<p class="description">' . esc_html__( 'Invalid session.', 'mankai-crm' ) . '</p>';
		return;
	}

	$choices = function_exists( 'mankai_fb_list_session_type_questionnaire_form_choices' ) ? mankai_fb_list_session_type_questionnaire_form_choices() : array();
	$nonce   = wp_create_nonce( 'mankai_portal_attach_session_q_' . $session_id );
	$ajax_u  = admin_url( 'admin-ajax.php' );
	$rid     = 'cp-sv-q-attach-' . (string) $session_id;
	$stype   = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	$pre_fid = '';
	foreach ( $choices as $c ) {
		if ( $stype && (string) ( $c['session_type_key'] ?? '' ) === $stype ) {
			$pre_fid = (string) ( $c['form_id'] ?? '' );
			break;
		}
	}

	$forms_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'forms' )
		: admin_url( 'admin.php?page=cp-ledger-portal-forms' );

	echo '<div id="' . esc_attr( $rid ) . '" class="cp-sv-q-attach-root" data-cp-attach-ajax="' . esc_url( $ajax_u ) . '">';

	if ( empty( $choices ) ) {
		echo '<p class="cp-ep-panel-lede cp-ep-questionnaire-panel__lead">' . esc_html__( 'Set up a questionnaire first, then attach it here.', 'mankai-crm' ) . '</p>';
		echo '<div class="cp-sv-q-attach-empty" role="status">';
		echo '<ol class="cp-sv-q-attach-steps">';
		echo '<li class="cp-sv-q-attach-step">';
		echo '<span class="cp-sv-q-attach-step__num cp-sv-q-attach-step__num--1" aria-hidden="true">1</span>';
		echo '<span class="cp-sv-q-attach-step__body">';
		echo '<span class="cp-sv-q-attach-step__title">' . esc_html__( 'Create or pick a form', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-sv-q-attach-step__hint">' . esc_html__( 'Under Forms.', 'mankai-crm' ) . '</span>';
		echo '</span></li>';
		echo '<li class="cp-sv-q-attach-step">';
		echo '<span class="cp-sv-q-attach-step__num cp-sv-q-attach-step__num--2" aria-hidden="true">2</span>';
		echo '<span class="cp-sv-q-attach-step__body">';
		echo '<span class="cp-sv-q-attach-step__title">' . esc_html__( 'Assign it on a session type', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-sv-q-attach-step__hint">' . esc_html__( 'Edit the type and choose that form.', 'mankai-crm' ) . '</span>';
		echo '</span></li>';
		echo '<li class="cp-sv-q-attach-step">';
		echo '<span class="cp-sv-q-attach-step__num cp-sv-q-attach-step__num--3" aria-hidden="true">3</span>';
		echo '<span class="cp-sv-q-attach-step__body">';
		echo '<span class="cp-sv-q-attach-step__title">' . esc_html__( 'Come back and attach', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-sv-q-attach-step__hint">' . esc_html__( 'It will show up in this panel.', 'mankai-crm' ) . '</span>';
		echo '</span></li>';
		echo '</ol>';
		echo '</div>';
		echo '<div class="cp-sv-q-attach-empty__actions cp-pu-form-actions cp-ep-panel-footer">';
		echo '<a class="crm-btn crm-btn--primary" href="' . esc_url( $forms_url ) . '">' . esc_html__( 'Open Forms to start', 'mankai-crm' ) . ' <span aria-hidden="true">&rarr;</span></a>';
		echo '</div>';
		echo '</div>';
		return;
	}

	echo '<p class="cp-ep-panel-lede cp-ep-questionnaire-panel__lead">' . esc_html__( 'Link a questionnaire so your client can complete it in the portal.', 'mankai-crm' ) . '</p>';

	echo '<div class="cp-sv-q-attach-picker">';
	echo '<input id="' . esc_attr( $rid ) . '-search" class="cp-sv-q-attach-search" type="search" placeholder="' . esc_attr__( 'Search questionnaires…', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Search questionnaires', 'mankai-crm' ) . '" />';
	echo '<div class="cp-sv-q-attach-list" role="radiogroup" aria-label="' . esc_attr__( 'Questionnaires', 'mankai-crm' ) . '">';
	foreach ( $choices as $i => $c ) {
		$fid   = (string) ( $c['form_id'] ?? '' );
		$title = (string) ( $c['title'] ?? '' );
		$hint  = (string) ( $c['session_type_label'] ?? '' );
		if ( '' === $title ) {
			$lab  = (string) ( $c['label'] ?? $fid );
			$dash = strpos( $lab, ' - ' );
			if ( false !== $dash ) {
				$hint  = '' !== $hint ? $hint : substr( $lab, 0, $dash );
				$title = substr( $lab, $dash + 3 );
			} else {
				$title = $lab;
			}
		}
		$hay = strtolower( trim( $title . ' ' . $hint . ' ' . (string) ( $c['label'] ?? '' ) . ' ' . $fid ) );
		$oid = $rid . '-opt-' . (string) $i;
		echo '<label class="cp-sv-q-attach-opt" for="' . esc_attr( $oid ) . '" data-search="' . esc_attr( $hay ) . '">';
		echo '<input id="' . esc_attr( $oid ) . '" class="cp-sv-q-attach-opt__input" type="radio" name="' . esc_attr( $rid ) . '-form" value="' . esc_attr( $fid ) . '"' . checked( $fid === $pre_fid, true, false ) . ' />';
		echo '<span class="cp-sv-q-attach-opt__mark" aria-hidden="true"></span>';
		echo '<span class="cp-sv-q-attach-opt__body">';
		echo '<span class="cp-sv-q-attach-opt__title">' . esc_html( $title ) . '</span>';
		if ( $hint && strcasecmp( $hint, $title ) !== 0 ) {
			echo '<span class="cp-sv-q-attach-opt__hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</span></label>';
	}
	echo '</div>';
	echo '<p class="cp-sv-q-attach-none" hidden>' . esc_html__( 'No questionnaires match.', 'mankai-crm' ) . '</p>';
	echo '</div>';

	echo '<p class="cp-sv-q-attach-msg description" role="status" aria-live="polite"></p>';
	echo '<div class="cp-sv-q-attach-actions cp-pu-form-actions cp-ep-panel-footer">';
	echo '<button type="button" class="crm-btn crm-btn--primary cp-sv-q-attach-submit" data-session-id="' . esc_attr( (string) $session_id ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html__( 'Attach to session', 'mankai-crm' ) . '</button>';
	echo '</div>';

	mankai_portal_print_session_questionnaire_attach_script( $rid );

	echo '</div>';
}

/**
 * AJAX: save _mankai_questionnaire_form_id on a session (admin) and email it to the client
 * (questionnaire_sent, once per questionnaire: shared/questionnaire-emails.php).
 */
function mankai_portal_ajax_attach_session_questionnaire() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}

	$session_id = absint( wp_unslash( $_POST['session_id'] ?? 0 ) );
	$form_id    = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['form_id'] ) ) : '';
	$nonce_in   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';

	if ( ! $session_id || ! wp_verify_nonce( $nonce_in, 'mankai_portal_attach_session_q_' . $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid session.', 'mankai-crm' ) ) );
	}

	$existing = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( '' !== $existing && '0' !== $existing ) {
		wp_send_json_error( array( 'message' => __( 'This session already has a questionnaire attached.', 'mankai-crm' ) ) );
	}

	$answers = function_exists( 'mankai_fb_get_questionnaire_answers' ) ? mankai_fb_get_questionnaire_answers( $session_id ) : array();
	if ( ! empty( $answers ) ) {
		wp_send_json_error( array( 'message' => __( 'Cannot attach a different form while answers are on file.', 'mankai-crm' ) ) );
	}

	if ( ! function_exists( 'mankai_fb_is_valid_session_questionnaire_form_id' ) || ! mankai_fb_is_valid_session_questionnaire_form_id( $form_id ) ) {
		wp_send_json_error( array( 'message' => __( 'That form is not available. Check session type settings.', 'mankai-crm' ) ) );
	}

	update_post_meta( $session_id, '_mankai_questionnaire_form_id', $form_id );
	if ( function_exists( 'mankai_portal_questionnaire_send_to_client' ) ) {
		mankai_portal_questionnaire_send_to_client( $session_id );
	}

	wp_send_json_success( array( 'message' => __( 'Questionnaire attached.', 'mankai-crm' ) ) );
}

/**
 * Load lazy staff bodies this slide-over needs.
 *
 * An admin-ajax request is a fresh boot. Route fats (sessions-page, edit-panels, …) are
 * not on the request unless we pull them in — same contract as workspace-ajax.
 *
 * @param string $entity_type session|lead|user|print_order.
 * @param string $panel       Panel key.
 */
function mankai_portal_entity_panel_lazy_require( $entity_type, $panel ) {
	$entity_type = sanitize_key( (string) $entity_type );
	$panel       = sanitize_key( (string) $panel );

	$route = '';
	if ( 'session' === $entity_type ) {
		$route = 'sessions';
	} elseif ( 'lead' === $entity_type ) {
		$route = 'leads';
	} elseif ( 'user' === $entity_type ) {
		$route = 'users';
	} elseif ( 'print_order' === $entity_type ) {
		$route = 'print-orders';
	}

	if ( $route && function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( $route );
	}

	if ( ! function_exists( 'mankai_portal_lazy_require' ) ) {
		return;
	}

	// These fats are registered on other staff routes, not the entity's.
	if ( 'deliver_gallery' === $panel ) {
		mankai_portal_lazy_require( 'features/galleries/renderer.php' );
	}
	if ( in_array( $panel, array( 'tracking', 'shipping', 'problem' ), true ) ) {
		mankai_portal_lazy_require( 'features/print-orders/edit-panels.php' );
	}
	if ( 'questionnaire' === $panel ) {
		mankai_portal_lazy_require( 'features/forms/form-builder-page.php' );
	}
}

/**
 * A print order's side panel (the caller checked the panel is allowed and the order is one): internal notes,
 * tracking, shipping address or the problem note. The browser-drawn print orders screen asks for the same panels
 * (src/app/resources/print-orders.php).
 *
 * @param int    $order_id Order post ID.
 * @param string $panel    notes | tracking | shipping | problem.
 * @return void
 */
function mankai_portal_entity_panel_render_print_order( $order_id, $panel ) {
	$renderers = array(
		'tracking' => 'mankai_portal_admin_print_order_render_tracking_panel',
		'shipping' => 'mankai_portal_admin_print_order_render_shipping_panel',
		'problem'  => 'mankai_portal_admin_print_order_render_problem_panel',
	);
	if ( 'notes' === $panel ) {
		mankai_portal_render_entity_internal_notes_panel( 'print_order', $order_id );
	} elseif ( isset( $renderers[ $panel ] ) && function_exists( $renderers[ $panel ] ) ) {
		call_user_func( $renderers[ $panel ], $order_id );
	}
}

/**
 * A session's questionnaire panel: the attach picker while no form is linked,
 * then the client's answers.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_entity_panel_render_session_questionnaire( $session_id ) {
	$q_ref_sess = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	$q_can_view = function_exists( 'mankai_fb_current_user_can_view_questionnaire_answers' )
		? mankai_fb_current_user_can_view_questionnaire_answers( $session_id )
		: false;
	if ( '' === $q_ref_sess || '0' === $q_ref_sess ) {
		$q_panel_title = __( 'Attach questionnaire', 'mankai-crm' );
	} else {
		$q_panel_title = __( 'Questionnaire', 'mankai-crm' );
	}
	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--questionnaire">';
	echo '<div class="cp-ep-questionnaire-panel">';
	echo '<header class="cp-ep-questionnaire-panel__header">';
	echo '<h2 class="cp-ep-questionnaire-panel__title">' . esc_html( $q_panel_title ) . '</h2>';
	echo '</header>';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	if ( '' === $q_ref_sess || '0' === $q_ref_sess ) {
		mankai_portal_render_session_questionnaire_attach_panel( $session_id );
	} elseif ( $q_can_view && function_exists( 'mankai_fb_render_questionnaire_view' ) ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- builder returns escaped HTML.
		echo mankai_fb_render_questionnaire_view( $session_id, true );
	} else {
		echo '<p class="description cp-ep-questionnaire-panel__lead">' . esc_html__( 'You do not have access to this questionnaire, or no responses are on file yet.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
	echo '</div>';
	echo '</div>';
}

/**
 * Return panel HTML for modals / slide-over sidebars.
 *
 * Audit B2-14: mankai_portal_user_can_manage_finance() sits below a bare
 * manage_options gate, so on a default site it is always true here and the
 * `mankai_portal_user_can_manage_finance` filter had no effect on this handler
 * at all. It is consulted properly now for every panel that moves money -
 * the expense form, the manual-payment form and the session value editor -
 * so a site that filters finance access away actually loses them.
 *
 * This can only REMOVE panels from someone who already passed the gate; it
 * never grants a panel to a user who could not reach this handler before.
 * Making the filter widen access is a separate decision: it would hand a
 * delegated bookkeeper every non-finance panel here too (documents, notes,
 * questionnaire answers, galleries, reschedule), which needs a real staff
 * capability rather than a reordering.
 *
 * Hiding the Value panel is not the enforcement point for its writes: every
 * session edit save funnels through mankai_portal_persist_session_edit_from_post()
 * (src/shell/actions.php), which drops the price / deposit / plan / currency /
 * phase-billing keys for the same finance-denied user.
 */
function mankai_portal_ajax_entity_panel_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_entity_panel', 'nonce' );

	$entity_type = sanitize_key( (string) wp_unslash( $_POST['entity_type'] ?? '' ) );
	$entity_id   = absint( wp_unslash( $_POST['entity_id'] ?? 0 ) );
	$panel       = sanitize_key( (string) wp_unslash( $_POST['panel'] ?? '' ) );
	// Optional per-trigger argument (data-cp-panel-arg), e.g. the document
	// instance id for the `document` panel.
	$panel_arg = sanitize_key( (string) wp_unslash( $_POST['panel_arg'] ?? '' ) );

	if ( ! in_array( $panel, mankai_portal_entity_panel_allowed( $entity_type ), true ) || $entity_id <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}

	mankai_portal_entity_panel_lazy_require( $entity_type, $panel );

	ob_start();
	mankai_portal_entity_panel_render( $entity_type, $entity_id, $panel, $panel_arg );
	$html = (string) ob_get_clean();
	if ( '' === trim( $html ) ) {
		wp_send_json_error( array( 'message' => __( 'Nothing to display.', 'mankai-crm' ) ) );
	}

	wp_send_json_success( array( 'html' => $html ) );
}

/**
 * The panels an entity's side panel may show for the person asking (the money panels only for those who may see
 * money). The admin-ajax handler and the browser-drawn sessions screen (src/app/resources/sessions.php) both ask it.
 *
 * @param string $entity_type session|user|lead|print_order.
 * @return string[] Panel keys.
 */
function mankai_portal_entity_panel_allowed( $entity_type ) {
	$allowed = array( 'update', 'payment', 'documents', 'notes' );
	if ( 'session' === $entity_type ) {
		$allowed[] = 'deliver_gallery';
		$allowed[] = 'questionnaire';
		$allowed[] = 'basics';
		$allowed[] = 'reschedule';
		$allowed[] = 'value';
		$allowed[] = 'addons';
		$allowed[] = 'document';
		$allowed[] = 'details';
		$allowed[] = 'package';
		$allowed[] = 'activity';
	}
	if ( 'lead' === $entity_type ) {
		$allowed[] = 'status';
		$allowed[] = 'appointment';
	}
	if ( 'user' === $entity_type ) {
		$allowed[] = 'ratings';
	}
	// Audit B2-14 (see the doc block): the finance filter only ever removes money panels.
	$finance_gate_known = function_exists( 'mankai_portal_user_can_manage_finance' );
	$can_finance        = $finance_gate_known && mankai_portal_user_can_manage_finance();

	if ( 'print_order' === $entity_type ) {
		$allowed = array( 'notes', 'tracking', 'shipping', 'problem' );
	} elseif ( $can_finance ) {
		$allowed[] = 'expense';
	}
	if ( $finance_gate_known && ! $can_finance ) {
		$allowed = array_values( array_diff( $allowed, array( 'payment', 'value' ) ) );
	}
	return $allowed;
}

/**
 * Prints one side panel of an entity (what the handler answers with). The caller has checked the panel is allowed
 * and loaded its files (mankai_portal_entity_panel_lazy_require()).
 *
 * @param string $entity_type session|user|lead|print_order.
 * @param int    $entity_id   Record ID.
 * @param string $panel       Panel key.
 * @param string $panel_arg   The trigger's argument (the `document` panel's document).
 * @return void
 */
function mankai_portal_entity_panel_render( $entity_type, $entity_id, $panel, $panel_arg ) {
	if ( 'session' === $entity_type && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id ) ) {
		mankai_portal_entity_panel_render_session( $entity_id, $panel, $panel_arg );
	} elseif ( 'user' === $entity_type && get_userdata( $entity_id ) ) {
		// Client (WP user) panels - internal notes and chat ratings; email uses the compose iframe client-side.
		if ( 'notes' === $panel ) {
			mankai_portal_render_entity_internal_notes_panel( 'user', $entity_id );
		} elseif ( 'ratings' === $panel && function_exists( 'mankai_conv_csat_render_client_history_panel' ) ) {
			mankai_conv_csat_render_client_history_panel( $entity_id );
		}
	} elseif ( 'lead' === $entity_type && defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === get_post_type( $entity_id ) ) {
		switch ( $panel ) {
			case 'status':
				mankai_portal_render_lead_status_panel( $entity_id );
				break;
			case 'notes':
				mankai_portal_render_lead_notes_panel( $entity_id );
				break;
			case 'appointment':
				mankai_portal_render_lead_appointment_panel( $entity_id );
				break;
		}
	} elseif ( 'print_order' === $entity_type && function_exists( 'mankai_workspace_porders_validate_record' ) && mankai_workspace_porders_validate_record( $entity_id ) ) {
		mankai_portal_entity_panel_render_print_order( $entity_id, $panel );
	}
}

/**
 * Prints one of a session's side panels.
 *
 * @param int    $entity_id Session ID.
 * @param string $panel     Panel key.
 * @param string $panel_arg The trigger's argument (the `document` panel's document).
 * @return void
 */
function mankai_portal_entity_panel_render_session( $entity_id, $panel, $panel_arg ) {
	switch ( $panel ) {
		case 'update':
			if ( function_exists( 'mankai_portal_admin_render_session_update_subpage' ) ) {
				mankai_portal_admin_render_session_update_subpage( $entity_id, true );
			}
			break;
		case 'payment':
			if ( function_exists( 'mankai_portal_admin_session_render_payment_panel' ) ) {
				mankai_portal_admin_session_render_payment_panel( $entity_id );
			}
			break;
		case 'documents':
			if ( function_exists( 'mankai_portal_admin_render_session_documents_panel' ) ) {
				mankai_portal_admin_render_session_documents_panel( $entity_id, true );
			}
			break;
		case 'document':
			// Preview one document from Booking details › Documents. The
			// renderer lives in doc-templates/domain.php (always loaded) and
			// prints its own not-found message for a stale or empty id.
			if ( function_exists( 'mankai_portal_admin_render_session_document_panel' ) ) {
				mankai_portal_admin_render_session_document_panel( $entity_id, $panel_arg );
			}
			break;
		case 'notes':
			mankai_portal_render_entity_internal_notes_panel( 'session', $entity_id );
			break;
		case 'deliver_gallery':
			echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--deliver-gallery">';
			echo '<div class="cp-ep-deliver-gallery-panel">';
			echo '<header class="cp-ep-deliver-gallery-panel__header cp-shell-popup__header">';
			echo '<h2 class="cp-ep-deliver-gallery-panel__title cp-shell-popup__title">' . esc_html__( 'Deliver final gallery', 'mankai-crm' ) . '</h2>';
			echo '</header>';
			echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
			// No lead line: the form says what delivering does (it delivers this gallery in place).
			if ( ! function_exists( 'mankai_portal_admin_render_deliver_gallery_form_inner' ) ) {
				break;
			}
			mankai_portal_admin_render_deliver_gallery_form_inner(
				$entity_id,
				false,
				array( 'entity_panel_embed' => true )
			);
			echo '</div>';
			echo '</div>';
			echo '</div>';
			break;
		case 'questionnaire':
			mankai_portal_entity_panel_render_session_questionnaire( $entity_id );
			break;
		case 'expense':
			mankai_portal_entity_panel_render_expense_form( 'session', $entity_id );
			break;
		case 'basics':
			if ( function_exists( 'mankai_portal_admin_session_render_basics_panel' ) ) {
				mankai_portal_admin_session_render_basics_panel( $entity_id );
			}
			break;
		case 'reschedule':
			if ( function_exists( 'mankai_portal_admin_session_render_reschedule_panel' ) ) {
				mankai_portal_admin_session_render_reschedule_panel( $entity_id );
			}
			break;
		case 'value':
			if ( function_exists( 'mankai_portal_admin_session_render_value_panel' ) ) {
				mankai_portal_admin_session_render_value_panel( $entity_id );
			}
			break;
		case 'addons':
			if ( function_exists( 'mankai_portal_admin_session_render_addons_panel' ) ) {
				mankai_portal_admin_session_render_addons_panel( $entity_id );
			}
			break;
		case 'details':
			if ( function_exists( 'mankai_portal_admin_session_render_details_panel' ) ) {
				mankai_portal_admin_session_render_details_panel( $entity_id );
			}
			break;
		case 'package':
			if ( function_exists( 'mankai_portal_admin_session_render_package_panel' ) ) {
				mankai_portal_admin_session_render_package_panel( $entity_id );
			}
			break;
		case 'activity':
			if ( function_exists( 'mankai_portal_admin_render_session_activity_panel' ) ) {
				mankai_portal_admin_render_session_activity_panel( $entity_id );
			}
			break;
	}
}

/**
 * Save internal notes from the slide-over panel.
 */
function mankai_portal_ajax_save_internal_notes() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
		return;
	}
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( '' === $nonce && isset( $_POST['_wpnonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
	}
	if ( ! wp_verify_nonce( $nonce, 'mankai_portal_internal_notes' ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not save that.', 'mankai-crm' ) ) );
		return;
	}

	$entity_type = sanitize_key( (string) wp_unslash( $_POST['entity_type'] ?? '' ) );
	$entity_id   = absint( wp_unslash( $_POST['entity_id'] ?? 0 ) );
	$notes_raw   = isset( $_POST['notes'] ) ? wp_unslash( (string) $_POST['notes'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per destination below: wp_kses_post() for session notes, sanitize_textarea_field() for client and print-order notes.
	$result      = mankai_portal_save_internal_notes( $entity_type, $entity_id, $notes_raw );
	if ( $result['ok'] ) {
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}
	wp_send_json_error( array( 'message' => $result['message'] ) );
}

/**
 * Saves an entity's internal notes (the side panel's Notes): sessions keep allowed HTML, the others plain text. The
 * admin-ajax handler and the browser-drawn sessions screen (src/app/resources/sessions.php) both call it.
 *
 * @param string $entity_type session|user|lead|print_order.
 * @param int    $entity_id   Record ID.
 * @param string $notes_raw   The notes as typed (unslashed).
 * @return array{ok:bool,message:string}
 */
function mankai_portal_save_internal_notes( $entity_type, $entity_id, $notes_raw ) {
	$entity_type = sanitize_key( (string) $entity_type );
	$entity_id   = absint( $entity_id );
	$notes_raw   = (string) $notes_raw;

	if ( $entity_id <= 0 ) {
		return array(
			'ok'      => false,
			'message' => __( 'Could not find this. It may have been removed.', 'mankai-crm' ),
		);
	}

	if ( 'session' === $entity_type && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id ) ) {
		$sess_notes = function_exists( 'mankai_portal_sanitize_admin_meta_field' )
			? mankai_portal_sanitize_admin_meta_field( 'session_notes', $notes_raw, 'html' )
			: wp_kses_post( $notes_raw );
		update_post_meta( $entity_id, 'mankai_session_notes', wp_slash( $sess_notes ) );
		return array(
			'ok'      => true,
			'message' => __( 'Notes saved.', 'mankai-crm' ),
		);
	}

	// Client (WP user) internal notes - same store as the account edit screen.
	if ( 'user' === $entity_type && get_userdata( $entity_id ) ) {
		$user_notes = sanitize_textarea_field( $notes_raw );
		if ( '' === $user_notes ) {
			delete_user_meta( $entity_id, 'mankai_user_preferences' );
		} else {
			update_user_meta( $entity_id, 'mankai_user_preferences', wp_slash( $user_notes ) );
		}
		return array(
			'ok'      => true,
			'message' => __( 'Notes saved.', 'mankai-crm' ),
		);
	}

	// Lead internal notes: the notes field the lead's own pane shows.
	if ( 'lead' === $entity_type && defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === get_post_type( $entity_id ) && function_exists( 'mankai_fb_update_lead' ) ) {
		mankai_fb_update_lead( $entity_id, array( 'notes' => sanitize_textarea_field( $notes_raw ) ) );
		return array(
			'ok'      => true,
			'message' => __( 'Notes saved.', 'mankai-crm' ),
		);
	}

	// Print order internal notes.
	if ( 'print_order' === $entity_type && function_exists( 'mankai_workspace_porders_validate_record' ) && mankai_workspace_porders_validate_record( $entity_id ) && defined( 'MANKAI_PRINT_ORDER_NOTES_META' ) ) {
		mankai_portal_print_order_save_notes( $entity_id, $notes_raw );
		return array(
			'ok'      => true,
			'message' => __( 'Notes saved.', 'mankai-crm' ),
		);
	}

	return array(
		'ok'      => false,
		'message' => __( 'Could not find this. It may have been removed.', 'mankai-crm' ),
	);
}

/**
 * The notes editor's data: what it shows (the stored notes, its words) and what the PHP page's script reads (the
 * record's kind and ID, the save nonce). Null when the record is not there.
 *
 * @param string $entity_type 'session'|'user'|'print_order'.
 * @param int    $entity_id   Post ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_entity_internal_notes_data( $entity_type, $entity_id ) {
	$entity_type = sanitize_key( (string) $entity_type );
	$entity_id   = absint( $entity_id );

	if ( 'session' === $entity_type && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id ) ) {
		$val = (string) get_post_meta( $entity_id, 'mankai_session_notes', true );
		if ( '' === $val ) {
			$val = (string) get_post_meta( $entity_id, 'mankai_internal_notes', true );
		}
	} elseif ( 'user' === $entity_type && get_userdata( $entity_id ) ) {
		$val = get_user_meta( $entity_id, 'mankai_user_preferences', true );
		$val = is_string( $val ) ? $val : '';
	} elseif ( 'print_order' === $entity_type && function_exists( 'mankai_workspace_porders_validate_record' ) && mankai_workspace_porders_validate_record( $entity_id ) && defined( 'MANKAI_PRINT_ORDER_NOTES_META' ) ) {
		$val = (string) get_post_meta( $entity_id, MANKAI_PRINT_ORDER_NOTES_META, true );
	} else {
		return null;
	}
	return array(
		'entity_type' => $entity_type,
		'entity_id'   => $entity_id,
		'nonce'       => wp_create_nonce( 'mankai_portal_internal_notes' ),
		'title'       => __( 'Private notes', 'mankai-crm' ),
		'lede'        => __( 'Private to your team. Clients never see this.', 'mankai-crm' ),
		'label'       => __( 'Notes', 'mankai-crm' ),
		'value'       => $val,
		'placeholder' => 'print_order' === $entity_type
			? __( 'Lab details, replacement history, client conversations…', 'mankai-crm' )
			: __( 'Scheduling, preferences, handoff details…', 'mankai-crm' ),
		'submit'      => __( 'Save notes', 'mankai-crm' ),
	);
}

/**
 * The notes editor's markup, from its data.
 *
 * @param array<string,mixed> $data mankai_portal_entity_internal_notes_data().
 * @return string Escaped markup.
 */
function mankai_portal_render_entity_internal_notes_markup( array $data ) {
	$id    = (string) (int) $data['entity_id'];
	$ta_id = 'cp-inline-notes-' . $id;
	$html  = '<div class="cp-entity-panel-embed cp-entity-panel-embed--notes" data-cp-notes-root data-cp-notes-entity-type="' . esc_attr( (string) $data['entity_type'] ) . '" data-cp-notes-entity-id="' . esc_attr( $id ) . '" data-cp-notes-nonce="' . esc_attr( (string) $data['nonce'] ) . '">';
	$html .= '<div class="cp-ep-notes-panel">';
	$html .= '<header class="cp-ep-notes-panel__header">';
	$html .= '<h2 class="cp-ep-notes-panel__title">' . esc_html( (string) $data['title'] ) . '</h2>';
	$html .= '</header>';
	$html .= '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	$html .= '<p class="cp-ep-panel-lede cp-ep-notes-panel__lead">' . esc_html( (string) $data['lede'] ) . '</p>';
	$html .= '<div class="cp-ep-field cp-ep-notes-panel__field">';
	$html .= '<label class="cp-ep-field__label" for="' . esc_attr( $ta_id ) . '">' . esc_html( (string) $data['label'] ) . '</label>';
	$html .= '<textarea id="' . esc_attr( $ta_id ) . '" class="cp-inline-notes-field cp-ep-input cp-ep-textarea" rows="8" placeholder="' . esc_attr( (string) $data['placeholder'] ) . '">' . esc_textarea( (string) $data['value'] ) . '</textarea>';
	$html .= '</div>';
	$html .= '<p class="cp-inline-notes-msg cp-ep-notes-panel__msg" aria-live="polite"></p>';
	$html .= '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	$html .= '<button type="button" class="crm-btn crm-btn--success cp-inline-notes-save" data-cp-shortcut-save>' . esc_html( (string) $data['submit'] ) . '</button>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';
	return $html . '</div>';
}

/**
 * Notes editor markup (saved via AJAX). A print order's editor is a part of its view (kind porder-panel-notes): a
 * screen that draws it itself gets its data and a placeholder.
 *
 * @param string $entity_type 'session'|'user'|'print_order'.
 * @param int    $entity_id   Post ID.
 */
function mankai_portal_render_entity_internal_notes_panel( $entity_type, $entity_id ) {
	$data = mankai_portal_entity_internal_notes_data( $entity_type, $entity_id );
	if ( null === $data ) {
		echo '<p class="description">' . esc_html__( 'Could not find this. It may have been removed.', 'mankai-crm' ) . '</p>';
		return;
	}
	$render = 'mankai_portal_render_entity_internal_notes_markup';
	if ( 'print_order' === $data['entity_type'] && function_exists( 'mankai_workspace_porders_view_part' ) ) {
		echo mankai_workspace_porders_view_part( 'porder-panel-notes', $data, $render ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
		return;
	}
	echo call_user_func( $render, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Lead status panel (native POST form; the users-route dispatcher saves + PRG).
 *
 * @param int $lead_id Lead post ID.
 */
function mankai_portal_render_lead_status_panel( $lead_id ) {
	$lead_id = absint( $lead_id );
	$status  = sanitize_key( (string) get_post_meta( $lead_id, 'mankai_lead_status', true ) );
	if ( '' === $status ) {
		$status = 'new';
	}
	$action = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) )
		: admin_url( 'admin.php?page=cp-ledger-portal-leads&cp_view_lead=' . $lead_id );

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--lead-status">';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	echo '<form method="post" action="' . esc_url( $action ) . '" class="cp-lead-status-panel-form">';
	wp_nonce_field( 'mankai_lead_status', '_wpnonce' );
	echo '<input type="hidden" name="cp_lead_id" value="' . esc_attr( (string) $lead_id ) . '" />';
	echo '<input type="hidden" name="cp_lead_status_update" value="1" />';
	echo '<p class="cp-ep-panel-lede">' . esc_html__( 'Choose the stage that matches where this lead is now.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-lead-status-select">' . esc_html__( 'Status', 'mankai-crm' ) . '</label>';
	echo '<select name="cp_new_status" id="cp-lead-status-select" class="cp-ep-input">';
	if ( defined( 'MANKAI_LEAD_STATUSES' ) ) {
		foreach ( MANKAI_LEAD_STATUSES as $sk => $sl ) {
			echo '<option value="' . esc_attr( $sk ) . '"' . selected( $status, $sk, false ) . '>' . esc_html( $sl ) . '</option>';
		}
	}
	echo '</select></div>';
	echo '<div class="cp-pu-form-actions cp-ep-panel-footer cp-lead-form-actions">';
	echo '<button type="submit" class="crm-btn crm-btn--success">' . esc_html__( 'Save status', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</form>';
	echo '</div>';
	echo '</div>';
}

/**
 * Lead internal-notes panel (native POST form; saved by the users-route dispatcher).
 *
 * @param int $lead_id Lead post ID.
 */
function mankai_portal_render_lead_notes_panel( $lead_id ) {
	$lead_id = absint( $lead_id );
	$notes   = (string) get_post_meta( $lead_id, 'mankai_notes', true );
	$action  = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) )
		: admin_url( 'admin.php?page=cp-ledger-portal-leads&cp_view_lead=' . $lead_id );

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--notes">';
	echo '<div class="cp-ep-notes-panel">';
	echo '<header class="cp-ep-notes-panel__header">';
	echo '<h2 class="cp-ep-notes-panel__title">' . esc_html__( 'Private notes', 'mankai-crm' ) . '</h2>';
	echo '</header>';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	echo '<p class="cp-ep-panel-lede cp-ep-notes-panel__lead">' . esc_html__( 'Private to your team. Clients never see this.', 'mankai-crm' ) . '</p>';
	echo '<form method="post" action="' . esc_url( $action ) . '" class="cp-lead-notes-panel-form">';
	wp_nonce_field( 'mankai_lead_notes', '_wpnonce' );
	echo '<input type="hidden" name="cp_lead_id" value="' . esc_attr( (string) $lead_id ) . '" />';
	echo '<div class="cp-ep-field cp-ep-notes-panel__field">';
	echo '<label class="cp-ep-field__label" for="cp-lead-notes-ta">' . esc_html__( 'Notes', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-lead-notes-ta" name="mankai_lead_notes" class="cp-ep-input cp-ep-textarea" rows="8" placeholder="' . esc_attr__( 'Internal notes about this lead…', 'mankai-crm' ) . '">' . esc_textarea( $notes ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	echo '<button type="submit" name="cp_lead_save_notes" value="1" class="crm-btn crm-btn--success">' . esc_html__( 'Save notes', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</form>';
	echo '</div>';
	echo '</div>';
	echo '</div>';
}

/**
 * Lead appointment panel (native POST form; leads-page handler saves + redirects).
 *
 * @param int $lead_id Lead post ID.
 */
function mankai_portal_render_lead_appointment_panel( $lead_id ) {
	$lead_id = absint( $lead_id );
	$email   = sanitize_email( (string) get_post_meta( $lead_id, 'mankai_client_email', true ) );
	$notes   = (string) get_post_meta( $lead_id, 'mankai_notes', true );

	$appt_date = (string) get_post_meta( $lead_id, 'mankai_appointment_date', true );
	$appt_time = trim( (string) get_post_meta( $lead_id, 'mankai_appointment_time', true ) );
	$appt_dur  = absint( get_post_meta( $lead_id, 'mankai_appointment_duration', true ) );
	if ( $appt_dur < 1 ) {
		$appt_dur = 60;
	}
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $appt_time ) ) {
		$appt_time = '09:00';
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $appt_date ) ) {
		$appt_date = current_time( 'Y-m-d' );
	}

	$action = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array( 'cp_view_lead' => $lead_id ) )
		: admin_url( 'admin.php?page=cp-ledger-portal-leads&cp_view_lead=' . $lead_id );

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--lead-appt">';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	echo '<form method="post" action="' . esc_url( $action ) . '" class="cp-lead-appt-panel-form">';
	wp_nonce_field( 'mankai_lead_appointment_save', '_wpnonce' );
	echo '<input type="hidden" name="mankai_lead_appointment_save" value="1" />';
	echo '<input type="hidden" name="cp_lead_id" value="' . esc_attr( (string) $lead_id ) . '" />';
	echo '<input type="hidden" name="cp_appointment_return" value="lead_detail" />';
	echo '<div class="crm-field">';
	echo '<label class="crm-field__label" for="cp-lead-appt-email">' . esc_html__( 'Client email', 'mankai-crm' ) . '</label>';
	echo '<input type="email" id="cp-lead-appt-email" name="client_email" value="' . esc_attr( $email ) . '" required autocomplete="email" readonly />';
	echo '<p class="cp-lead-field-hint">' . esc_html__( 'Saving creates or links a client account and sends this appointment by email (same as the full appointment editor).', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '<div class="cp-lead-appt-grid">';
	echo '<div class="crm-field"><label class="crm-field__label" for="cp-lead-appt-date">' . esc_html__( 'Date', 'mankai-crm' ) . '</label>';
	echo '<input type="date" id="cp-lead-appt-date" name="appointment_date" value="' . esc_attr( $appt_date ) . '" required /></div>';
	echo '<div class="crm-field"><label class="crm-field__label" for="cp-lead-appt-time">' . esc_html__( 'Start time', 'mankai-crm' ) . '</label>';
	echo '<input type="time" id="cp-lead-appt-time" name="appointment_time" value="' . esc_attr( $appt_time ) . '" /></div>';
	echo '</div>';
	echo '<div class="crm-field"><label class="crm-field__label" for="cp-lead-appt-duration">' . esc_html__( 'Duration (minutes)', 'mankai-crm' ) . '</label>';
	echo '<input type="number" id="cp-lead-appt-duration" name="appointment_duration" value="' . esc_attr( (string) $appt_dur ) . '" min="15" max="1440" step="5" inputmode="numeric" /></div>';
	echo '<div class="crm-field"><label class="crm-field__label" for="cp-lead-appt-notes">' . esc_html__( 'Notes', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-lead-appt-notes" name="cp_appointment_notes" rows="4" placeholder="' . esc_attr__( 'Optional - visible on the calendar detail panel', 'mankai-crm' ) . '">' . esc_textarea( $notes ) . '</textarea></div>';
	echo '<p class="cp-lead-form-actions"><button type="submit" class="crm-btn crm-btn--success">' . esc_html__( 'Save appointment', 'mankai-crm' ) . '</button></p>';
	echo '</form>';
	echo '</div>';
	echo '</div>';
}

/*
 * Removed (audit B4-07): cp_portal_ajax_bookkeeping_payment_form_html() and its
 * wp_ajax_cp_portal_bookkeeping_payment_form_html registration. It belonged to the
 * removed Bookkeeping page slide-over. Checks run before deleting: the action name
 * appeared only in its own add_action; no .js/.mjs/.html anywhere posts it; no test,
 * template, WP-CLI command or lazy-staff-map entry names either symbol; and its gate
 * nonce 'cp_portal_bookkeeping_panel' is never issued by wp_create_nonce/wp_nonce_field,
 * so check_ajax_referer() could only ever have died. It rendered a form and wrote
 * nothing. cp_portal_render_admin_manual_payment_native_form() stays - it has live
 * callers; only its 'bookkeeping_panel' option is now unused.
 */
