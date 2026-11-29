<?php
/**
 * A session's Documents page (?cp_doc_manage=) and its side-panel twin (Booking details > Documents > Send):
 * send a document template to the session's client, after a confirm that says what the client gets, and,
 * on the page, the documents the session already has, each with whether it is signed.
 *
 * Moved out of sessions-page.php (over the size limit). Styles: assets/css/surfaces/sessions-documents.css.
 * Script: assets/js/session-doc-send.js; the send itself is mankai_portal_ajax_doc_send_to_project()
 * (src/features/doc-templates/domain.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the session document sending screen as a page or an embedded panel.
 *
 * @param int  $session_id Session post ID.
 * @param bool $embed      Whether to render inside an entity panel.
 * @return void
 */
function mankai_portal_admin_render_session_documents_panel( $session_id, $embed = false ) {
	$session_id = absint( $session_id );
	$templates  = function_exists( 'mankai_portal_doc_get_templates' ) ? mankai_portal_doc_get_templates() : array();
	$hub_url    = mankai_portal_session_documents_templates_url( $session_id );

	mankai_portal_sessions_admin_print_inline_i18n_script();

	if ( ! $embed ) {
		mankai_portal_session_documents_page_open( $session_id, $hub_url, ! empty( $templates ) );
	} else {
		echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--documents">';
		echo '<div class="cp-ep-documents-panel">';
		echo '<header class="cp-ep-documents-panel__header">';
		echo '<h2 class="cp-ep-documents-panel__title">' . esc_html__( 'Documents', 'mankai-crm' ) . '</h2>';
		echo '</header>';
		if ( ! empty( $templates ) ) {
			echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
		}
	}

	if ( ! empty( $templates ) ) {
		mankai_portal_session_documents_send_card( $session_id, $templates, $embed );
	} elseif ( $embed ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html__( 'Create a template first, then send it from here.', 'mankai-crm' ) . '</p>';
		echo '<div class="cp-sv-q-attach-empty__actions cp-pu-form-actions cp-ep-panel-footer">';
		echo '<a class="crm-btn crm-btn--primary" href="' . esc_url( $hub_url ) . '">' . esc_html__( 'Browse templates', 'mankai-crm' ) . '</a>';
		echo '</div>';
	}

	if ( ! $embed ) {
		mankai_portal_session_documents_sent_card( $session_id );
		echo '</div>'; // .cp-doc-manage-page__stack
		echo '</div>'; // .wrap
		return;
	}
	if ( ! empty( $templates ) ) {
		echo '</div>'; // .cp-pu-update-shell--embed
	}
	echo '</div>'; // .cp-ep-documents-panel
	echo '</div>'; // .cp-entity-panel-embed--documents
}

/**
 * Where a session's document templates are browsed, with the session carried along.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_session_documents_templates_url( $session_id ) {
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'doc-templates', array( 'cp_doc_entity' => $session_id ) );
	}
	return add_query_arg(
		array(
			'page'          => 'mankai-crm-menu-doc-templates',
			'cp_doc_entity' => $session_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * The Documents page's top: Close back to the session, the title, and the session, its client and its
 * status, each under its own label.
 *
 * @param int    $session_id    Session post ID.
 * @param string $hub_url       Templates page.
 * @param bool   $has_templates Whether any template exists.
 * @return void
 */
function mankai_portal_session_documents_page_open( $session_id, $hub_url, $has_templates ) {
	$title    = (string) get_the_title( $session_id );
	$list_ctx = mankai_portal_sessions_list_context_query();
	$view_url = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_session_id' => $session_id ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short query.

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-documents-page cp-doc-manage-page">';
	$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
		&& mankai_admin_portal_register_close_command_bar( $view_url, __( 'Documents', 'mankai-crm' ), 'session-documents' );
	if ( ! $portal_close ) {
		mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $view_url );
	}
	if ( $has_templates ) {
		echo '<p class="cp-doc-page-head__extra-links cp-doc-manage-page__extra-links">';
		echo '<a href="' . esc_url( $hub_url ) . '" class="crm-link-action">' . esc_html__( 'Browse templates', 'mankai-crm' ) . '</a>';
		echo '</p>';
	}
	echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head cp-doc-page-head">';
	echo '<div class="cp-ap-list-title-stack">';
	echo '<h1 class="crm-page-head__title cp-doc-page-head__title">' . esc_html__( 'Documents', 'mankai-crm' ) . '</h1>';
	echo '<p class="crm-page-head__subtitle cp-doc-page-head__subtitle"><span class="cp-doc-page-head__subtitle-label">' . esc_html__( 'Managing documents for', 'mankai-crm' ) . '</span> ';
	echo '<span class="cp-doc-page-head__entity-name">' . esc_html( $title ) . '</span></p>';
	echo '</div></div>';
	echo '<div class="cp-doc-manage-page__stack">';
	mankai_portal_session_documents_meta_card( $session_id, $title );
}

/**
 * The session, its client and its status, each value under its own label; the status as the session's
 * own pill (cp-admin-status--<variant>, as the session page shows it).
 *
 * @param int    $session_id Session post ID.
 * @param string $title      Session title.
 * @return void
 */
function mankai_portal_session_documents_meta_card( $session_id, $title ) {
	$client_id  = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$client     = $client_id ? get_user_by( 'id', $client_id ) : null;
	$raw_status = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	$raw_status = '' !== $raw_status ? $raw_status : 'booked';
	$variant    = function_exists( 'mankai_session_status_to_v2_variant' ) ? mankai_session_status_to_v2_variant( $raw_status ) : 'neutral';
	$items      = array(
		__( 'Session', 'mankai-crm' ) => '<strong>' . esc_html( $title ) . '</strong> <code class="cp-doc-manage-meta-item__code">#' . esc_html( (string) $session_id ) . '</code>',
		__( 'Client', 'mankai-crm' )  => $client ? '<strong>' . esc_html( $client->display_name ) . '</strong>' : esc_html__( 'No client yet', 'mankai-crm' ),
		__( 'Status', 'mankai-crm' )  => '<span class="cp-admin-status cp-admin-status--' . esc_attr( $variant ) . '">' . esc_html( mankai_get_session_status_label( $raw_status ) ) . '</span>',
	);
	echo '<div class="crm-card cp-doc-manage-meta-card">';
	echo '<dl class="cp-doc-manage-meta-strip" aria-label="' . esc_attr__( 'Session summary', 'mankai-crm' ) . '">';
	foreach ( $items as $label => $value_html ) {
		echo '<div class="cp-doc-manage-meta-item"><dt class="cp-doc-manage-meta-item__label">' . esc_html( $label ) . '</dt>';
		echo '<dd class="cp-doc-manage-meta-item__value">' . wp_kses_post( $value_html ) . '</dd></div>';
	}
	echo '</dl></div>';
}

/**
 * What sending tells the client, for the confirm shown before Send: they get an email with a link to read
 * and sign it, or why nobody is emailed (no client yet, or the "New document" email is turned off).
 *
 * @param int $session_id Session post ID.
 * @return string Plain text.
 */
function mankai_portal_session_documents_send_note( $session_id ) {
	$client_id = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	$client    = $client_id ? get_user_by( 'id', $client_id ) : null;
	if ( ! $client ) {
		return __( 'This session has no client yet, so nobody is emailed. The document waits on the session.', 'mankai-crm' );
	}
	$on = true;
	if ( function_exists( 'mankai_portal_email_events_get_event_config' ) && function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$cfg = mankai_portal_email_events_get_event_config( 'new_document_available', mankai_portal_email_events_get_config() );
		$on  = ! empty( $cfg['enabled'] );
	}
	return $on
		/* translators: %s: the client's name */
		? sprintf( __( '%s gets an email with a link to read and sign it in their client portal.', 'mankai-crm' ), $client->display_name )
		/* translators: %s: the client's name */
		: sprintf( __( '%s can read and sign it in their client portal. No email goes out: the New document email is turned off.', 'mankai-crm' ), $client->display_name );
}

/**
 * The Send card: the template picker and Send, which asks first (assets/js/session-doc-send.js).
 *
 * @param int                            $session_id Session post ID.
 * @param array<int,array<string,mixed>> $templates  Template rows.
 * @param bool                           $embed      Inside the side panel.
 * @return void
 */
function mankai_portal_session_documents_send_card( $session_id, array $templates, $embed ) {
	$categories = function_exists( 'mankai_portal_doc_get_categories' ) ? mankai_portal_doc_get_categories() : array();
	echo '<div class="' . esc_attr( 'crm-card cp-doc-send-card' . ( $embed ? ' crm-card--embed-no-header cp-doc-send-card--embed' : '' ) ) . '">';
	if ( ! $embed ) {
		echo '<div class="crm-card__header"><h2 class="crm-card__title">' . esc_html__( 'Send a document to the client', 'mankai-crm' ) . '</h2></div>';
	}
	echo '<form id="cp-doc-send-form" class="cp-portal-doc-send-form' . ( $embed ? ' cp-ep-panel-stack' : '' ) . '">';
	echo '<input type="hidden" name="_nonce" value="' . esc_attr( wp_create_nonce( 'mankai_portal_doc_templates' ) ) . '" />';
	echo '<input type="hidden" name="project_id" value="' . esc_attr( (string) $session_id ) . '" />';
	if ( $embed ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html__( 'Send a contract or form your client can open in their portal.', 'mankai-crm' ) . '</p>';
		mankai_portal_render_doc_send_template_picker( $templates, $categories );
	} else {
		echo '<div class="cp-doc-send-field">';
		echo '<label for="cp-doc-template-select" class="cp-doc-send-field__label">' . esc_html__( 'Template', 'mankai-crm' ) . '</label>';
		echo '<select id="cp-doc-template-select" name="template_id" required class="cp-doc-send-field__select">';
		echo '<option value="">' . esc_html__( 'Select template…', 'mankai-crm' ) . '</option>';
		foreach ( $templates as $tpl ) {
			$title = (string) ( $tpl['title'] ?? __( '(Untitled)', 'mankai-crm' ) );
			$cat   = ( ! empty( $tpl['category'] ) && isset( $categories[ $tpl['category'] ] ) ) ? ' (' . $categories[ $tpl['category'] ] . ')' : '';
			echo '<option value="' . esc_attr( $tpl['id'] ) . '" data-title="' . esc_attr( $title ) . '">' . esc_html( $title . $cat ) . '</option>';
		}
		echo '</select>';
		echo '</div>';
	}
	echo '<div class="cp-doc-send-actions' . ( $embed ? ' cp-pu-form-actions cp-ep-panel-footer' : '' ) . '">';
	echo '<button type="submit" class="crm-btn crm-btn--primary">' . esc_html__( 'Send document', 'mankai-crm' ) . '</button>';
	echo '<span id="cp-doc-send-msg" class="cp-doc-send-msg" role="status"></span>';
	echo '</div>';
	echo '</form>';
	mankai_portal_print_script_file_inline(
		'mankai-session-doc-send',
		'assets/js/session-doc-send.js',
		array(
			'mankaiSessionDocSend' => array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'pickTemplate' => __( 'Please choose a template.', 'mankai-crm' ),
				/* translators: %s: the document's title */
				'confirmTitle' => __( 'Send “%s”?', 'mankai-crm' ),
				'confirmNote'  => mankai_portal_session_documents_send_note( $session_id ),
				'confirmOk'    => __( 'Send document', 'mankai-crm' ),
			),
		)
	);
	echo '</div>';
}

/**
 * The documents this session already has, newest first, each with when it was sent and whether it is
 * signed, linking to its page; or a line saying there are none yet.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_session_documents_sent_card( $session_id ) {
	$docs = function_exists( 'mankai_portal_doc_get_session_documents' ) ? mankai_portal_doc_get_session_documents( $session_id ) : array();
	$rows = array();
	foreach ( $docs as $doc ) {
		$rows[] = mankai_portal_doc_staff_view_fields( $session_id, $doc );
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			return $b['sent_ts'] <=> $a['sent_ts'];
		}
	);
	echo '<div class="crm-card cp-doc-sent-card">';
	echo '<div class="crm-card__header"><h2 class="crm-card__title">' . esc_html__( 'Sent to the client', 'mankai-crm' ) . '</h2></div>';
	if ( ! $rows ) {
		echo '<p class="cp-doc-sent-card__empty">' . esc_html__( 'Nothing has been sent for this session yet.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	echo '<ul class="cp-doc-sent-list">';
	foreach ( $rows as $row ) {
		$url = mankai_portal_doc_get_admin_view_url( $session_id, $row['id'] );
		/* translators: %s: date the document was sent */
		$sent = '' !== $row['sent_date'] ? sprintf( __( 'Sent %s', 'mankai-crm' ), $row['sent_date'] ) : '';
		echo '<li class="cp-doc-sent-list__row">';
		echo '<a class="cp-doc-sent-list__title" href="' . esc_url( $url ) . '">' . esc_html( $row['title'] ) . '</a>';
		echo '<span class="cp-doc-sent-list__when">' . esc_html( $sent ) . '</span>';
		echo $row['signed'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both branches are escaped here.
			/* translators: %s: date the document was signed */
			? '<span class="cp-admin-status cp-admin-status--success">' . esc_html( '' !== $row['signed_date'] ? sprintf( __( 'Signed %s', 'mankai-crm' ), $row['signed_date'] ) : __( 'Signed', 'mankai-crm' ) ) . '</span>'
			: '<span class="cp-admin-status cp-admin-status--warning">' . esc_html__( 'Waiting for signature', 'mankai-crm' ) . '</span>';
		echo '</li>';
	}
	echo '</ul></div>';
}
